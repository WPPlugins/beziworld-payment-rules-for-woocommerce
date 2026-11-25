/**
 * Editor side of the "Payment methods" block.
 *
 * Written without a build step: the preview is rendered by the server
 * through ServerSideRender, so the editor shows exactly what visitors see.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'beziworld-payment-rules/payment-methods', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;

			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'beziworld-payment-rules-for-woocommerce' ) },
						el( TextControl, {
							label: __( 'Heading', 'beziworld-payment-rules-for-woocommerce' ),
							value: a.title,
							placeholder: __( 'Payment methods', 'beziworld-payment-rules-for-woocommerce' ),
							onChange: function ( v ) { set( { title: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show unavailable methods', 'beziworld-payment-rules-for-woocommerce' ),
							checked: a.showUnavailable,
							onChange: function ( v ) { set( { showUnavailable: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show descriptions', 'beziworld-payment-rules-for-woocommerce' ),
							checked: a.showDescriptions,
							onChange: function ( v ) { set( { showDescriptions: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Show icons', 'beziworld-payment-rules-for-woocommerce' ),
							checked: a.showIcons,
							onChange: function ( v ) { set( { showIcons: v } ); }
						} )
					)
				),
				el( ServerSideRender, {
					block: 'beziworld-payment-rules/payment-methods',
					attributes: a,
					EmptyResponsePlaceholder: function () {
						return el( 'p', null, __( 'No payment methods are enabled in WooCommerce.', 'beziworld-payment-rules-for-woocommerce' ) );
					}
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
