<?php
/**
 * Lists payment methods hidden for the current order.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Engine\Result;
use Beziworld\PaymentRules\Storage\Settings;
use Beziworld\PaymentRules\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Explanation below the payment methods of the classic checkout and the order-pay page.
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
		add_action( 'woocommerce_pay_order_before_submit', array( self::class, 'render_order_pay' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'styles' ) );
	}

	/**
	 * Renders the list inside the refreshed payment section.
	 */
	public static function render(): void {
		$result = Decisions::last_cart();
		if ( null !== $result && Settings::get( 'show_unavailable' ) ) {
			// Disabled gateways are shown in the list itself, greyed out with their reason.
			self::output( self::methods( $result, false, true ) );
		}
	}

	/**
	 * Renders the list on the order-pay page.
	 *
	 * Methods disabled by a rule are always named there with their reason,
	 * because they cannot be part of the payment list.
	 */
	public static function render_order_pay(): void {
		$result = GatewayFilter::order_result();
		if ( null !== $result ) {
			self::output( self::methods( $result, true, (bool) Settings::get( 'show_unavailable' ) ) );
		}
	}

	/**
	 * Enabled payment methods the rules removed, with the reason for the customer.
	 *
	 * @param Result $result        Evaluation result.
	 * @param bool   $with_disabled Include methods a rule shows as unavailable.
	 * @param bool   $with_removed  Include methods removed in any other way.
	 * @return array<int, array{id: string, title: string, notice: string}>
	 */
	public static function methods( Result $result, bool $with_disabled, bool $with_removed ): array {
		if ( array() === $result->removed ) {
			return array();
		}
		// Plain gateway titles, without the badge and the fee of the payment list.
		$titles = (array) Decisions::without_rules( array( Gateways::class, 'enabled' ) );

		$methods = array();
		foreach ( $result->removed as $id => $removal ) {
			if ( ! isset( $titles[ $id ] ) || ! ( 'disable' === $removal['stage'] ? $with_disabled : $with_removed ) ) {
				continue;
			}
			$methods[] = array(
				'id'     => (string) $id,
				'title'  => $result->titles[ $id ] ?? $titles[ $id ],
				'notice' => (string) $removal['notice'],
			);
		}
		return $methods;
	}

	/**
	 * Heading of the list.
	 */
	public static function heading(): string {
		$title = (string) Settings::get( 'unavailable_title' );
		return '' !== $title ? $title : __( 'Not available for this order', 'beziworld-payment-rules-for-woocommerce' );
	}

	/**
	 * Prints the overridable template.
	 *
	 * @param array<int, array{id: string, title: string, notice: string}> $methods Methods.
	 */
	private static function output( array $methods ): void {
		Templates::render(
			'checkout/unavailable-methods.php',
			array(
				'title'   => self::heading(),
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
