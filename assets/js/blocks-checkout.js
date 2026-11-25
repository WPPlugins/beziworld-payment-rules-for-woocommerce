/**
 * Beziworld Payment Rules: cart and checkout block bridge.
 *
 * The server decides which payment methods are allowed and publishes the
 * decision in the Store API cart response (extensions.bwpr). This script only
 * reads that decision. When it is missing, every method stays visible and the
 * server still checks the order when it is placed.
 *
 * On the checkout page it also:
 * - marks Store API requests, so the server adds the payment fee to the
 *   totals shown in the checkout (never in the cart or mini-cart);
 * - reports the active payment method, including the default selection,
 *   and keeps Place Order disabled until the recalculated totals arrive;
 * - sends back the fee fingerprint of the totals on screen with the order,
 *   so the server refuses an order whose fee differs from what was shown.
 */
( function () {
	'use strict';

	var wp = window.wp || {};
	var wc = window.wc || {};
	var registry = wc.wcBlocksRegistry;
	var blocksCheckout = wc.blocksCheckout;
	var settings = wc.wcSettings && wc.wcSettings.getSetting ? wc.wcSettings.getSetting( 'bwpr-blocks_data', {} ) : {};
	var namespace = settings.namespace || 'bwpr';
	var names = settings.names || {};

	function bwprData( cart ) {
		var extensions = cart && cart.extensions;
		return extensions && extensions[ namespace ] ? extensions[ namespace ] : null;
	}

	function decision( arg ) {
		var data = bwprData( arg && arg.cart );
		return data && Array.isArray( data.allowed ) ? data.allowed : null;
	}

	if ( registry && typeof registry.registerPaymentMethodExtensionCallbacks === 'function' ) {
		var callbacks = {};
		Object.keys( names ).forEach( function ( clientName ) {
			var gatewayId = names[ clientName ];
			callbacks[ clientName ] = function ( arg ) {
				var allowed = decision( arg );
				return allowed === null ? true : allowed.indexOf( gatewayId ) !== -1;
			};
		} );
		registry.registerPaymentMethodExtensionCallbacks( namespace, callbacks );
	}

	function onCheckoutPage() {
		return !! document.querySelector( '.wp-block-woocommerce-checkout, [data-block-name="woocommerce/checkout"]' );
	}

	// Store API requests from the checkout page carry a marker for the fee calculation.
	if ( wp.apiFetch && typeof wp.apiFetch.use === 'function' ) {
		wp.apiFetch.use( function ( options, next ) {
			var target = String( options.path || options.url || '' );
			if ( target.indexOf( '/wc/store' ) !== -1 && onCheckoutPage() ) {
				options.headers = Object.assign( {}, options.headers || {}, { 'X-BWPR-Checkout': '1' } );
			}
			return next( options );
		} );
	}

	if ( ! wp.data || typeof wp.data.subscribe !== 'function' || typeof wp.data.select !== 'function' ) {
		return;
	}

	var lastMethod = null;
	var lastState = null;
	var hadError = false;
	// Store dispatches made below notify subscribers synchronously; this flag prevents re-entrant handling.
	var handling = false;

	function sync( slug ) {
		if ( ! blocksCheckout || typeof blocksCheckout.extensionCartUpdate !== 'function' ) {
			return;
		}
		var update = function () {
			return blocksCheckout.extensionCartUpdate( {
				namespace: namespace,
				data: { payment_method: names[ slug ] || slug },
			} );
		};
		var checkout = wp.data.dispatch( 'wc/store/checkout' );
		// disableCheckoutFor( callback ) runs the callback and keeps Place Order disabled until its promise settles (WooCommerce 9.9+).
		if ( checkout && typeof checkout.disableCheckoutFor === 'function' ) {
			checkout.disableCheckoutFor( update );
		} else {
			update();
		}
	}

	wp.data.subscribe( function () {
		if ( handling || ! onCheckoutPage() ) {
			return;
		}
		handling = true;
		try {
			handleStoreChange();
		} finally {
			handling = false;
		}
	} );

	/**
	 * Reacts to a change in the checkout stores: reports the active payment
	 * method, forwards the fee fingerprint and recalculates after a refused order.
	 */
	function handleStoreChange() {
		var payment = wp.data.select( 'wc/store/payment' );
		var cartStore = wp.data.select( 'wc/store/cart' );
		var checkoutStore = wp.data.select( 'wc/store/checkout' );
		var checkoutActions = wp.data.dispatch( 'wc/store/checkout' );
		if ( ! payment || ! cartStore || ! checkoutStore ) {
			return;
		}

		// The block fires no event for the default selection, so watch the store instead.
		var method = typeof payment.getActivePaymentMethod === 'function' ? payment.getActivePaymentMethod() : '';
		if ( method && method !== lastMethod ) {
			lastMethod = method;
			sync( method );
		}

		// Send the fee fingerprint of the totals on screen with the order.
		var data = bwprData( typeof cartStore.getCartData === 'function' ? cartStore.getCartData() : null );
		var state = data && typeof data.fee_state === 'string' ? data.fee_state : null;
		if ( state !== null && state !== lastState && checkoutActions && typeof checkoutActions.setExtensionData === 'function' ) {
			lastState = state;
			checkoutActions.setExtensionData( namespace, { fee_state: state } );
		}

		// After a refused order, recalculate so the totals and the fingerprint are current.
		var hasError = typeof checkoutStore.hasError === 'function' ? checkoutStore.hasError() : false;
		var errorStarted = hasError && ! hadError;
		hadError = hasError;
		if ( errorStarted && lastMethod ) {
			sync( lastMethod );
		}
	}
} )();
