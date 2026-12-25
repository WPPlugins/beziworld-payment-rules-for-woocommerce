<?php
/**
 * Fee a customer would pay with a payment method that is not chosen yet.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Previews the fee or discount of every payment method in the list.
 *
 * The amount follows the "Display prices during cart and checkout" setting of
 * WooCommerce, so a store that shows gross prices also shows the gross fee,
 * the same as in the totals after the customer chooses the method.
 */
final class FeePreview {

	/**
	 * Cart context of this request, memoised for all payment methods.
	 *
	 * @var Context|null|false False until it is built.
	 */
	private static $context = false;

	/**
	 * Gateways WooCommerce offers before the rules.
	 *
	 * @var array<int, string>
	 */
	private static $available = array();

	/**
	 * Registers the hook.
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_calculate_totals', array( self::class, 'forget' ) );
	}

	/**
	 * Forgets the memoised context after the totals changed.
	 */
	public static function forget(): void {
		self::$context   = false;
		self::$available = array();
	}

	/**
	 * Fee or discount for a payment method, as displayed in the cart totals.
	 *
	 * @param string $id Gateway id.
	 */
	public static function amount( string $id ): float {
		if ( false === self::$context ) {
			self::$context   = ContextFactory::from_cart();
			self::$available = Gateways::raw_available_ids();
		}
		if ( ! self::$context instanceof Context ) {
			return 0.0;
		}
		$context                 = clone self::$context;
		$context->chosen_gateway = $id;

		$total = 0.0;
		foreach ( Decisions::evaluate( $context, self::$available, false )->fees as $fee ) {
			$total += (float) $fee['amount'];
			if ( WC()->cart->display_prices_including_tax() ) {
				$total += self::tax( (float) $fee['amount'], ! empty( $fee['taxable'] ), (string) $fee['tax_class'] );
			}
		}
		return round( $total, wc_get_price_decimals() );
	}

	/**
	 * Fee as text, for example "+6.15 zł", or an empty string without a fee.
	 *
	 * @param string $id Gateway id.
	 */
	public static function text( string $id ): string {
		$amount = self::amount( $id );
		if ( 0.0 === $amount ) {
			return '';
		}
		return ( $amount > 0 ? '+' : '' ) . html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Tax WooCommerce will add to a fee.
	 *
	 * The rules are those of WC_Cart_Totals: a positive fee uses its own tax
	 * class when it is taxable, a discount is split over the products.
	 *
	 * @param float  $amount    Net amount.
	 * @param bool   $taxable   Whether the fee is taxable.
	 * @param string $tax_class Tax class.
	 */
	private static function tax( float $amount, bool $taxable, string $tax_class ): float {
		$customer = WC()->customer;
		if ( ! wc_tax_enabled() || ( $customer && $customer->get_is_vat_exempt() ) ) {
			return 0.0;
		}
		if ( $amount >= 0 ) {
			return $taxable ? array_sum( \WC_Tax::calc_tax( $amount, \WC_Tax::get_rates( $tax_class, $customer ) ) ) : 0.0;
		}

		$costs = array();
		$total = 0.0;
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( ! isset( $line['data'] ) || ! $line['data'] instanceof \WC_Product ) {
				continue;
			}
			$cost   = (float) ( $line['line_total'] ?? 0 );
			$total += $cost;
			if ( $line['data']->is_taxable() ) {
				$class           = (string) $line['data']->get_tax_class();
				$costs[ $class ] = ( $costs[ $class ] ?? 0.0 ) + $cost;
			}
		}
		$tax = 0.0;
		if ( $total > 0 ) {
			foreach ( $costs as $class => $cost ) {
				$tax += array_sum( \WC_Tax::calc_tax( $amount * $cost / $total, \WC_Tax::get_rates( (string) $class ) ) );
			}
		}
		return $tax;
	}
}
