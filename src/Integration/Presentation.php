<?php
/**
 * Titles, badges, descriptions and disabled gateways in the classic checkout.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Engine\Context;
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
	 * Cart context of this request, memoised for the fee hints.
	 *
	 * @var Context|null|false False until it is built.
	 */
	private static $context = false;

	/**
	 * Gateways WooCommerce offers before the rules, memoised for the fee hints.
	 *
	 * @var array<int, string>|null
	 */
	private static $available = null;

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_gateway_title', array( self::class, 'title' ), 20, 2 );
		add_filter( 'woocommerce_gateway_description', array( self::class, 'description' ), 20, 2 );
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'state' ), 6 );
		add_action( 'woocommerce_after_calculate_totals', array( self::class, 'forget' ) );
	}

	/**
	 * Forgets the memoised context after the totals changed.
	 */
	public static function forget(): void {
		self::$context   = false;
		self::$available = null;
	}

	/**
	 * Whether the classic checkout payment list is being rendered.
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
		return ! is_wc_endpoint_url( 'order-received' );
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
			$fee = self::fee_preview( $id );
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

	/**
	 * Fee the customer would pay with a gateway, for the title hint.
	 *
	 * @param string $id Gateway id.
	 */
	private static function fee_preview( string $id ): float {
		if ( false === self::$context ) {
			self::$context   = ContextFactory::from_cart();
			self::$available = Gateways::raw_available_ids();
		}
		if ( ! self::$context instanceof Context ) {
			return 0.0;
		}
		$context                 = clone self::$context;
		$context->chosen_gateway = $id;
		return Decisions::evaluate( $context, (array) self::$available, false )->fee_total( wc_get_price_decimals() );
	}
}
