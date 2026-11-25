<?php
/**
 * Lists payment methods hidden for the current order.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Storage\Settings;
use Beziworld\PaymentRules\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Optional explanation below the classic checkout payment methods.
 *
 * Works with any theme, with or without a page builder. The markup comes
 * from an overridable template and the styles can be turned off.
 */
final class UnavailableMethods {

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'render' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles' ) );
	}

	/**
	 * Renders the list inside the refreshed payment section.
	 */
	public static function render(): void {
		if ( ! Settings::get( 'show_unavailable' ) ) {
			return;
		}
		$result = Decisions::last_cart();
		if ( null === $result || array() === $result->removed ) {
			return;
		}

		$titles  = Gateways::enabled();
		$methods = array();
		foreach ( $result->removed as $id => $removal ) {
			// Disabled gateways are shown in the list itself, greyed out with their reason.
			if ( ! isset( $titles[ $id ] ) || 'disable' === $removal['stage'] ) {
				continue;
			}
			$methods[] = array(
				'id'     => (string) $id,
				'title'  => $titles[ $id ],
				'notice' => (string) $removal['notice'],
			);
		}

		$title = (string) Settings::get( 'unavailable_title' );
		Templates::render(
			'checkout/unavailable-methods.php',
			array(
				'title'   => '' !== $title ? $title : __( 'Not available for this order', 'beziworld-payment-rules-for-woocommerce' ),
				'methods' => $methods,
			)
		);
	}

	/**
	 * Enqueues the small stylesheet on the classic checkout.
	 */
	public static function styles(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}
		/**
		 * Filters whether the plugin's checkout stylesheet is loaded.
		 *
		 * @param bool $enqueue True to load assets/css/checkout.css.
		 */
		if ( ! apply_filters( 'bwpr_enqueue_frontend_styles', true ) ) {
			return;
		}
		wp_enqueue_style( 'bwpr-checkout', BWPR_URL . 'assets/css/checkout.css', array(), BWPR_VERSION );
	}
}
