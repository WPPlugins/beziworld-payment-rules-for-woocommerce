/**
 * Beziworld Payment Rules: classic checkout bridge.
 *
 * WooCommerce does not refresh the order review when the payment method
 * changes, so a payment fee would only appear after another field changed.
 * This script asks for a refresh when the payment method or a VAT field
 * changes, and keeps Place Order disabled until the refreshed review arrives.
 *
 * It also greys out payment methods a rule disabled, shows the reason below
 * them and moves the selection to the first method that can be used.
 */
( function ( $ ) {
	'use strict';

	if ( ! $ ) {
		return;
	}

	var data = window.bwprClassic || {};
	var fields = Array.isArray( data.businessFields ) ? data.businessFields : [];
	var $body = $( document.body );
	var pending = false;

	function refresh() {
		pending = true;
		$( '#place_order' ).prop( 'disabled', true );
		$body.trigger( 'update_checkout' );
	}

	function applyDisabled() {
		var $state = $( '.bwpr-state' ).last();
		var disabled = {};
		try {
			disabled = JSON.parse( $state.attr( 'data-disabled' ) || '{}' ) || {};
		} catch ( e ) {
			disabled = {};
		}

		Object.keys( disabled ).forEach( function ( id ) {
			var $input = $( 'input[name="payment_method"]' ).filter( function () {
				return this.value === id;
			} );
			if ( ! $input.length ) {
				return;
			}
			var $item = $input.closest( 'li' );
			$input.prop( 'disabled', true ).prop( 'checked', false );
			$item.addClass( 'bwpr-disabled' ).attr( 'aria-disabled', 'true' );
			$item.find( '.payment_box' ).hide();
			if ( disabled[ id ] && ! $item.find( '.bwpr-disabled-notice' ).length ) {
				$( '<p class="bwpr-disabled-notice" />' ).text( disabled[ id ] ).appendTo( $item );
			}
		} );

		var $checked = $( 'input[name="payment_method"]:checked' );
		if ( ! $checked.length ) {
			var $first = $( 'input[name="payment_method"]' ).not( ':disabled' ).first();
			if ( $first.length ) {
				$first.prop( 'checked', true ).trigger( 'click' );
			}
		}
	}

	$body.on( 'payment_method_selected', refresh );

	if ( fields.length ) {
		var selector = fields
			.filter( function ( field ) {
				return /^[A-Za-z0-9_\-]+$/.test( field );
			} )
			.map( function ( field ) {
				return '#' + field;
			} )
			.join( ',' );
		if ( selector ) {
			$( document ).on( 'change', selector, refresh );
		}
	}

	$body.on( 'updated_checkout', applyDisabled );

	$body.on( 'updated_checkout checkout_error', function () {
		if ( pending ) {
			pending = false;
			$( '#place_order' ).prop( 'disabled', false );
		}
	} );

	$( applyDisabled );
} )( window.jQuery );
