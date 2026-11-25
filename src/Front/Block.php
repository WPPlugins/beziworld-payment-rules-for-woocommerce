<?php
/**
 * "Payment methods" block.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the dynamic block rendered by PaymentMethodsList.
 */
final class Block {

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
	}

	/**
	 * Registers the editor script and the block type.
	 */
	public static function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'bwpr-payment-methods-editor',
			BWPR_URL . 'blocks/payment-methods/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			BWPR_VERSION,
			true
		);
		wp_set_script_translations( 'bwpr-payment-methods-editor', 'beziworld-payment-rules-for-woocommerce', BWPR_DIR . 'languages' );

		register_block_type(
			BWPR_DIR . 'blocks/payment-methods',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * Server rendering.
	 *
	 * @param mixed $attributes Block attributes.
	 */
	public static function render( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$html       = PaymentMethodsList::render(
			array(
				'title'             => '' !== (string) ( $attributes['title'] ?? '' ) ? (string) $attributes['title'] : PaymentMethodsList::defaults()['title'],
				'show_unavailable'  => ! empty( $attributes['showUnavailable'] ),
				'show_descriptions' => ! empty( $attributes['showDescriptions'] ),
				'show_icons'        => ! empty( $attributes['showIcons'] ),
			)
		);
		if ( '' === $html ) {
			return '';
		}
		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}
}
