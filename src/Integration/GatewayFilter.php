<?php
/**
 * Filters the payment gateways offered to the customer.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Engine\Context;
use Beziworld\PaymentRules\Engine\Result;
use Beziworld\PaymentRules\Storage\Settings;
use Beziworld\PaymentRules\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the rules to woocommerce_available_payment_gateways.
 *
 * The same filter feeds the classic checkout, the Store API (block checkout
 * payment list and order placement) and the order-pay page, so one decision
 * drives every surface. Contexts that are not a customer paying (wp-admin,
 * cron, foreign REST routes, adding a saved payment method, subscription
 * renewals and payment method changes) are left untouched.
 */
final class GatewayFilter {

	/**
	 * Result for the order being paid on the order-pay page of this request.
	 *
	 * @var Result|null
	 */
	private static $order_result = null;

	/**
	 * Registers the filters.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_available_payment_gateways', array( self::class, 'filter' ), 100 );
		add_filter( 'woocommerce_no_available_payment_methods_message', array( self::class, 'no_methods_message' ) );
	}

	/**
	 * Removes, orders and preselects gateways according to the rules.
	 *
	 * @param mixed $gateways Gateways keyed by id.
	 * @return mixed
	 */
	public static function filter( $gateways ) {
		if ( ! is_array( $gateways ) || array() === $gateways || Decisions::bypassed() || Decisions::busy() ) {
			return $gateways;
		}

		$order   = null;
		$context = self::context( $order );
		if ( null === $context ) {
			return $gateways;
		}

		$available = array_map( 'strval', array_keys( $gateways ) );
		$result    = Decisions::evaluate( $context, $available );
		$allowed   = $result->allowed;

		if ( $order instanceof \WC_Order ) {
			$allowed            = self::fee_equivalent( $order, $allowed, $available );
			self::$order_result = $result;
		}

		/*
		 * The classic checkout shows disabled gateways greyed out with their
		 * reason. When an existing order is paid, WooCommerce accepts every
		 * gateway in this list and runs no checkout validation, so a disabled
		 * gateway is never added there; its reason is printed below the list.
		 */
		$display = $allowed;
		if ( null === $order && Presentation::is_classic_display() ) {
			foreach ( array_keys( $result->disabled ) as $id ) {
				if ( in_array( $id, $available, true ) && ! in_array( $id, $display, true ) ) {
					$display[] = $id;
				}
			}
		}

		/**
		 * Filters the gateway ids offered to the customer, in display order.
		 *
		 * @param array<int, string>                $display  Gateway ids.
		 * @param \Beziworld\PaymentRules\Engine\Result $result Evaluation result.
		 * @param Context                           $context  Context.
		 */
		$display = array_values( array_map( 'strval', (array) apply_filters( 'bwpr_allowed_gateways', $display, $result, $context ) ) );

		$filtered = array();
		foreach ( $display as $id ) {
			if ( isset( $gateways[ $id ] ) ) {
				$filtered[ $id ] = $gateways[ $id ];
			}
		}

		self::preselect( $context, $result->default, $allowed );

		return $filtered;
	}

	/**
	 * Result for the order being paid in this request, or null.
	 */
	public static function order_result(): ?Result {
		return self::$order_result;
	}

	/**
	 * Replaces the "no payment methods" text when the merchant set one.
	 *
	 * @param mixed $message Default message.
	 * @return mixed
	 */
	public static function no_methods_message( $message ) {
		$custom = (string) Settings::get( 'no_methods_message' );
		return '' !== $custom ? esc_html( $custom ) : $message;
	}

	/**
	 * Context for the current request, or null to leave the list untouched.
	 *
	 * @param \WC_Order|null $order Receives the order on order-pay requests.
	 */
	private static function context( ?\WC_Order &$order ): ?Context {
		if ( ! Request::is_decision_context() ) {
			return null;
		}

		$order_id = Request::store_api_order_id();
		if ( 0 === $order_id && ! Request::is_store_api() ) {
			$order_id = absint( get_query_var( 'order-pay' ) );
		}
		if ( $order_id > 0 ) {
			$candidate = wc_get_order( $order_id );
			if ( ! $candidate instanceof \WC_Order || self::is_subscription( $candidate ) ) {
				return null;
			}
			$order = $candidate;
			return ContextFactory::from_order( $candidate, null );
		}

		if ( function_exists( 'is_add_payment_method_page' ) && is_add_payment_method_page() ) {
			return null;
		}
		if ( function_exists( 'wcs_cart_contains_renewal' ) && wcs_cart_contains_renewal() ) {
			return null;
		}

		return ContextFactory::from_cart();
	}

	/**
	 * Preselects the default gateway while the customer has not chosen one.
	 *
	 * @param Context            $context Context.
	 * @param string|null        $default Default gateway from the rules.
	 * @param array<int, string> $allowed Allowed gateways.
	 */
	private static function preselect( Context $context, ?string $default, array $allowed ): void {
		if ( Context::TYPE_CART !== $context->type || null === $default || null !== $context->chosen_gateway || ! WC()->session ) {
			return;
		}
		if ( ! Request::is_checkout_context() || ! in_array( $default, $allowed, true ) ) {
			return;
		}
		if ( WC()->session->get( 'chosen_payment_method' ) !== $default ) {
			WC()->session->set( 'chosen_payment_method', $default );
		}
	}

	/**
	 * On order-pay, keeps only gateways whose fee equals the fee already on the order.
	 *
	 * Switching to a gateway with a different fee would change the amount
	 * the customer is about to pay without showing it, so such gateways are
	 * not offered on that page.
	 *
	 * @param \WC_Order          $order     Order being paid.
	 * @param array<int, string> $allowed   Gateways allowed by the rules.
	 * @param array<int, string> $available Gateways available before the rules.
	 * @return array<int, string>
	 */
	private static function fee_equivalent( \WC_Order $order, array $allowed, array $available ): array {
		$recorded = OrderRecorder::recorded_fee_total( $order );
		$epsilon  = 0.5 / pow( 10, wc_get_price_decimals() );
		$kept     = array();
		$placed   = OrderRecorder::placed_gateway( $order );
		foreach ( $allowed as $gateway ) {
			// The gateway the order was placed with keeps the fee already on the order.
			if ( $gateway === $placed ) {
				$kept[] = $gateway;
				continue;
			}
			$expected = Decisions::evaluate( ContextFactory::from_order( $order, $gateway ), $available )->fee_total( wc_get_price_decimals() );
			if ( abs( $expected - $recorded ) < $epsilon ) {
				$kept[] = $gateway;
			}
		}
		return $kept;
	}

	/**
	 * Whether the object is a subscription, which this plugin never re-prices.
	 *
	 * @param \WC_Order $order Order.
	 */
	private static function is_subscription( \WC_Order $order ): bool {
		return function_exists( 'wcs_is_subscription' ) && wcs_is_subscription( $order );
	}
}
