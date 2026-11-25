<?php
/**
 * Classic checkout assets.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the classic checkout bridge on the shortcode checkout only.
 *
 * Page builders such as Elementor render the classic checkout, so they are
 * covered by the same script.
 */
final class ClassicCheckout {

	/**
	 * Registers the hook.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueues the script on the checkout page.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-pay' ) || is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}
		// The block checkout has its own bridge (assets/js/blocks-checkout.js).
		if ( function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', (int) wc_get_page_id( 'checkout' ) ) ) {
			return;
		}

		wp_enqueue_script(
			'bwpr-classic-checkout',
			BWPR_URL . 'assets/js/classic-checkout.js',
			array( 'jquery', 'wc-checkout' ),
			BWPR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$fields = array_values(
			array_filter(
				Business::field_names(),
				static function ( string $field ): bool {
					return false === strpos( $field, '/' );
				}
			)
		);

		wp_add_inline_script(
			'bwpr-classic-checkout',
			'window.bwprClassic = ' . wp_json_encode( array( 'businessFields' => $fields ) ) . ';',
			'before'
		);
	}
}
