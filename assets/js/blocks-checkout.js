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
 *   so the server refuses an order whose fee differs from what was shown;
 * - shows the badges, fees, titles, descriptions and reasons set by the rules
 *   in a panel of the payment step, because WooCommerce Blocks has no public
 *   way to change the items of the payment list itself.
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

	/**
	 * Notes of the payment rules in the payment step.
	 *
	 * All texts come from the server as plain text and are rendered as text nodes.
	 */
	function PaymentNotes() {
		var h = wp.element.createElement;
		var notes = wp.data.useSelect( function ( select ) {
			var store = select( 'wc/store/cart' );
			var data = bwprData( store && typeof store.getCartData === 'function' ? store.getCartData() : null );
			return data && data.notes ? data.notes : null;
		}, [] );
		var methods = notes && Array.isArray( notes.methods ) ? notes.methods : [];
		var unavailable = notes && Array.isArray( notes.unavailable ) ? notes.unavailable : [];
		if ( ! methods.length && ! unavailable.length ) {
			return null;
		}

		return h(
			'div',
			{ className: 'bwpr-notes', role: 'group', 'aria-label': settings.label || undefined },
			methods.length
				? h(
						'ul',
						{ className: 'bwpr-notes__list' },
						methods.map( function ( note ) {
							return h(
								'li',
								{ key: note.id, className: 'bwpr-notes__item' },
								h( 'span', { className: 'bwpr-notes__name' }, note.name ),
								note.badge ? h( 'span', { className: 'bwpr-badge' }, note.badge ) : null,
								note.fee ? h( 'span', { className: 'bwpr-fee-hint' }, note.fee ) : null,
								note.title || note.description
									? h(
											'span',
											{ className: 'bwpr-notes__text' },
											note.title ? h( 'strong', null, note.title ) : null,
											note.title && note.description ? ' ' : null,
											note.description || null
									  )
									: null
							);
						} )
				  )
				: null,
			unavailable.length
				? h(
						'div',
						{ className: 'bwpr-unavailable' },
						h( 'p', { className: 'bwpr-unavailable__title' }, notes.heading ),
						h(
							'ul',
							{ className: 'bwpr-unavailable__list' },
							unavailable.map( function ( method ) {
								return h(
									'li',
									{ key: method.id, className: 'bwpr-unavailable__item' },
									h( 'span', { className: 'bwpr-unavailable__name' }, method.title ),
									method.notice ? h( 'span', { className: 'bwpr-unavailable__reason' }, method.notice ) : null
								);
							} )
						)
				  )
				: null
		);
	}

	if ( blocksCheckout && typeof blocksCheckout.registerCheckoutBlock === 'function' && wp.element && wp.data && typeof wp.data.useSelect === 'function' ) {
		blocksCheckout.registerCheckoutBlock( {
			metadata: {
				name: 'beziworld-payment-rules/payment-notes',
				parent: [ 'woocommerce/checkout-payment-block' ],
				// A locked inner block is rendered without being added to the page content.
				attributes: { lock: { type: 'object', default: { remove: true, move: true } } },
			},
			component: PaymentNotes,
		} );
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
