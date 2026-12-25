<?php
/**
 * Titles, badges, descriptions and disabled gateways in the classic checkout.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Storage\Settings;
use Beziworld\PaymentRules\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Presentation is applied only while the payment list is displayed.
 *
 * Gateway titles are also written into orders when an order is placed, so
 * badges and fee hints are never added during placement, in wp-admin or in
 * e-mails; the order keeps the gateway's own title.
 */
final class Presentation {

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_gateway_title', array( self::class, 'title' ), 20, 2 );
		add_filter( 'woocommerce_gateway_description', array( self::class, 'description' ), 20, 2 );
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'state' ), 6 );
	}

	/**
	 * Whether the classic checkout payment list is being rendered.
	 *
	 * The order-pay page is not included: the order already carries its fee, and
	 * WooCommerce copies the gateway title into the order when it is paid.
	 */
	public static function is_classic_display(): bool {
		if ( Decisions::bypassed() || Decisions::busy() ) {
			return false;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		if ( Request::is_store_api() || ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return false;
		}
		if ( 'checkout' === get_query_var( 'wc-ajax' ) ) {
			return false;
		}
		if ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) ) {
			return false;
		}
		// The checkout block reads gateway titles as plain text and has its own notes.
		return ! Request::is_block_checkout_page();
	}

	/**
	 * Title with the rule's replacement, badge and optional fee hint.
	 *
	 * @param mixed $title Gateway title.
	 * @param mixed $id    Gateway id.
	 * @return mixed
	 */
	public static function title( $title, $id = '' ) {
		if ( ! is_string( $title ) || ! self::is_classic_display() ) {
			return $title;
		}
		$id     = (string) $id;
		$result = Decisions::last_cart();
		if ( null === $result ) {
			return $title;
		}

		if ( isset( $result->titles[ $id ] ) ) {
			$title = esc_html( $result->titles[ $id ] );
		}
		if ( Settings::get( 'show_fee_in_title' ) ) {
			$fee = FeePreview::amount( $id );
			if ( 0.0 !== $fee ) {
				$title .= ' <span class="bwpr-fee-hint">(' . ( $fee > 0 ? '+' : '' ) . wp_kses_post( wc_price( $fee ) ) . ')</span>';
			}
		}
		if ( isset( $result->badges[ $id ] ) && '' !== $result->badges[ $id ] ) {
			$title .= ' <span class="bwpr-badge">' . esc_html( $result->badges[ $id ] ) . '</span>';
		}
		return $title;
	}

	/**
	 * Description replaced by a rule.
	 *
	 * @param mixed $description Gateway description.
	 * @param mixed $id          Gateway id.
	 * @return mixed
	 */
	public static function description( $description, $id = '' ) {
		if ( ! self::is_classic_display() ) {
			return $description;
		}
		$result = Decisions::last_cart();
		$id     = (string) $id;
		if ( null !== $result && isset( $result->descriptions[ $id ] ) ) {
			return esc_html( $result->descriptions[ $id ] );
		}
		return $description;
	}

	/**
	 * Disabled gateways and their reasons, read by the classic checkout script.
	 */
	public static function state(): void {
		$result   = Decisions::last_cart();
		$disabled = null !== $result ? $result->disabled : array();
		printf(
			'<div class="bwpr-state" hidden data-disabled="%s"></div>',
			esc_attr( (string) wp_json_encode( (object) $disabled ) )
		);
	}
}
