<?php
/**
 * Adds payment fees and discounts to the cart.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Engine\Result;
use Beziworld\PaymentRules\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks woocommerce_cart_calculate_fees.
 *
 * Fees are added only in the checkout (classic page, its AJAX refresh and
 * the Store API) and only for a gateway the customer chose there. Amounts are
 * net; WooCommerce adds tax when the fee is taxable. Each fee has a stable id
 * derived from its rule, so renaming the label never breaks the link between
 * a fee line and the rule that produced it.
 */
final class FeeApplier {

	/**
	 * Result of the last fee calculation in this request.
	 *
	 * @var Result|null
	 */
	private static $applied = null;

	/**
	 * Gateway the last calculation was made for.
	 *
	 * @var string
	 */
	private static $gateway = '';

	/**
	 * Set when this request must not add any payment fee.
	 *
	 * @var bool
	 */
	private static $suppressed = false;

	/**
	 * Registers the hook.
	 */
	public static function register(): void {
		add_action( 'woocommerce_cart_calculate_fees', array( self::class, 'apply' ), 20 );
	}

	/**
	 * Adds the fees for the chosen gateway.
	 *
	 * @param mixed $cart Cart being calculated.
	 */
	public static function apply( $cart ): void {
		self::$applied = null;
		self::$gateway = '';

		if ( ! $cart instanceof \WC_Cart || ( is_admin() && ! wp_doing_ajax() ) || Decisions::busy() ) {
			return;
		}
		// Subscriptions recurring carts: fees are never copied into renewals.
		if ( ! empty( $cart->recurring_cart_key ) ) {
			return;
		}
		if ( self::$suppressed || ! Request::is_checkout_context() ) {
			return;
		}

		$context = ContextFactory::from_cart( $cart );
		if ( null === $context || null === $context->chosen_gateway ) {
			return;
		}

		$result        = Decisions::evaluate( $context, Gateways::raw_available_ids() );
		self::$applied = $result;
		self::$gateway = $context->chosen_gateway;

		foreach ( $result->fees as $fee ) {
			$cart->fees_api()->add_fee(
				array(
					'id'        => $fee['id'],
					'name'      => $fee['label'],
					'amount'    => $fee['amount'],
					'taxable'   => $fee['taxable'],
					'tax_class' => $fee['tax_class'],
				)
			);
		}
	}

	/**
	 * Result of the last calculation, if any.
	 */
	public static function applied(): ?Result {
		return self::$applied;
	}

	/**
	 * Stops this request from adding payment fees.
	 *
	 * Used when a placement request does not carry the fee the customer was
	 * shown (express wallets, themes without the review hook, Store API
	 * clients without the bridge script): the customer is never charged a fee
	 * that was not displayed.
	 *
	 * @param bool $suppressed Whether fees are suppressed.
	 */
	public static function suppress( bool $suppressed = true ): void {
		self::$suppressed = $suppressed;
	}

	/**
	 * Whether fees are suppressed in this request.
	 */
	public static function is_suppressed(): bool {
		return self::$suppressed;
	}

	/**
	 * Fingerprint of the fee the customer was shown: "gateway|total", or "none".
	 */
	public static function state(): string {
		if ( null === self::$applied || '' === self::$gateway ) {
			return 'none';
		}
		return self::fingerprint( self::$gateway, self::$applied->fee_total( wc_get_price_decimals() ) );
	}

	/**
	 * Fingerprint for a gateway and a fee total.
	 *
	 * @param string $gateway Gateway id.
	 * @param float  $total   Fee total.
	 */
	public static function fingerprint( string $gateway, float $total ): string {
		return $gateway . '|' . number_format( $total, wc_get_price_decimals(), '.', '' );
	}

	/**
	 * Whether the fee the customer was shown matches the fee to be charged.
	 *
	 * The fingerprints match, or no fee is charged and the customer was shown
	 * no fee either (for example before any gateway was synchronised).
	 *
	 * @param string $shown    Fingerprint the customer saw.
	 * @param string $gateway  Gateway of the order.
	 * @param float  $expected Fee total that will be charged.
	 */
	public static function matches( string $shown, string $gateway, float $expected ): bool {
		$decimals = wc_get_price_decimals();
		if ( $shown === self::fingerprint( $gateway, $expected ) ) {
			return true;
		}
		$shown_total = 'none' === $shown ? 0.0 : ( false !== strpos( $shown, '|' ) ? (float) substr( (string) strrchr( $shown, '|' ), 1 ) : null );
		if ( null === $shown_total ) {
			return false;
		}
		$epsilon = 0.5 / pow( 10, $decimals );
		return abs( $expected ) < $epsilon && abs( $shown_total ) < $epsilon;
	}

	/**
	 * Rule id for a cart fee id produced by this plugin.
	 *
	 * @param string $fee_id Cart fee id.
	 */
	public static function rule_for_fee( string $fee_id ): string {
		if ( null === self::$applied ) {
			return '';
		}
		foreach ( self::$applied->fees as $fee ) {
			if ( $fee['id'] === $fee_id ) {
				return $fee['rule'];
			}
		}
		return '';
	}
}
