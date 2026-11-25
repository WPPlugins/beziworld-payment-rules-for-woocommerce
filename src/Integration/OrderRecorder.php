<?php
/**
 * Records decisions on orders.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Storage\Revision;
use Beziworld\PaymentRules\Storage\Stats;
use Beziworld\PaymentRules\Support\Environment;

defined( 'ABSPATH' ) || exit;

/**
 * Stores which rules produced a fee and the configuration revision.
 *
 * Only WooCommerce CRUD methods are used, so the data works with both
 * order storages (HPOS and posts). Order data is a financial record and is
 * never removed by the plugin, not even on uninstall.
 */
final class OrderRecorder {

	public const META_RULE     = '_bwpr_rule_id';
	public const META_GATEWAY  = '_bwpr_gateway';
	public const META_MATCHED  = '_bwpr_matched_rules';
	public const META_REVISION = '_bwpr_revision';
	public const META_COUNTED  = '_bwpr_counted';
	public const META_PLACED   = '_bwpr_placed_gateway';
	public const META_RATE     = '_bwpr_rate';

	/**
	 * Order statuses that count as placed for the report.
	 */
	public const COUNTED_STATUSES = array( 'processing', 'completed', 'on-hold' );

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_create_order_fee_item', array( self::class, 'fee_item' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'order' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'order' ) );
		add_action( 'woocommerce_checkout_order_created', array( self::class, 'placed' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'placed' ) );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'status_changed' ), 10, 4 );
	}

	/**
	 * Remembers the gateway and the currency rate the order was placed with.
	 *
	 * @param mixed $order Order.
	 */
	public static function placed( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$order->update_meta_data( self::META_PLACED, (string) $order->get_payment_method() );
		$order->update_meta_data( self::META_RATE, (string) Environment::currency_rate() );
		$order->save_meta_data();
	}

	/**
	 * Counts an order once it reaches a paid or awaiting-payment status.
	 *
	 * Orders refused by the placement checks stay pending or draft and are
	 * never counted. Counts are approximate: refunds and later cancellations
	 * do not decrease them.
	 *
	 * @param mixed $order_id Order id.
	 * @param mixed $from     Previous status.
	 * @param mixed $to       New status.
	 * @param mixed $order    Order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ): void {
		unset( $order_id, $from );
		if ( $order instanceof \WC_Order && in_array( (string) $to, self::COUNTED_STATUSES, true ) ) {
			self::count( $order );
		}
	}

	/**
	 * Gateway the order was placed with, or its current gateway.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function placed_gateway( \WC_Order $order ): string {
		$placed = (string) $order->get_meta( self::META_PLACED, true );
		if ( '' !== $placed ) {
			return $placed;
		}
		foreach ( $order->get_fees() as $item ) {
			$gateway = (string) $item->get_meta( self::META_GATEWAY, true );
			if ( '' !== $gateway ) {
				return $gateway;
			}
		}
		return (string) $order->get_payment_method();
	}

	/**
	 * Adds an order to the report counters, once per order.
	 *
	 * @param mixed $order Order.
	 */
	public static function count( $order ): void {
		if ( ! $order instanceof \WC_Order || '' !== (string) $order->get_meta( self::META_COUNTED, true ) ) {
			return;
		}
		$stored  = (float) $order->get_meta( self::META_RATE, true );
		$rate    = $stored > 0 ? $stored : 1.0;
		$matched = array_filter( explode( ',', (string) $order->get_meta( self::META_MATCHED, true ) ) );
		Stats::record(
			(string) $order->get_payment_method(),
			(float) $order->get_total() / $rate,
			self::recorded_fee_total( $order ) / $rate,
			$matched,
			gmdate( 'Y-m-d' )
		);
		$order->update_meta_data( self::META_COUNTED, '1' );
		$order->save();

		/**
		 * Fires after the plugin recorded an order.
		 *
		 * @param \WC_Order $order Order.
		 */
		do_action( 'bwpr_order_recorded', $order );
	}

	/**
	 * Tags a fee line created from this plugin's fee.
	 *
	 * @param mixed $item    Fee item.
	 * @param mixed $fee_key Cart fee key.
	 * @param mixed $fee     Cart fee.
	 * @param mixed $order   Order.
	 */
	public static function fee_item( $item, $fee_key, $fee, $order ): void {
		unset( $order );
		$id = is_object( $fee ) && isset( $fee->id ) ? (string) $fee->id : (string) $fee_key;
		if ( ! $item instanceof \WC_Order_Item_Fee || 0 !== strpos( $id, 'bwpr-' ) ) {
			return;
		}
		$rule = FeeApplier::rule_for_fee( $id );
		$item->add_meta_data( self::META_RULE, '' !== $rule ? $rule : $id, true );
		$item->add_meta_data( self::META_GATEWAY, (string) ContextFactory::explicit_gateway(), true );
	}

	/**
	 * Stores the matched rules and the configuration revision on the order.
	 *
	 * @param mixed $order Order being created.
	 */
	public static function order( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$result = Decisions::last_cart();
		if ( null !== $result ) {
			$order->update_meta_data( self::META_MATCHED, implode( ',', $result->matched ) );
		}
		$order->update_meta_data( self::META_REVISION, Revision::current() );
	}

	/**
	 * Total of the fee lines this plugin added to an order.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function recorded_fee_total( \WC_Order $order ): float {
		$total = 0.0;
		foreach ( $order->get_fees() as $item ) {
			if ( '' !== (string) $item->get_meta( self::META_RULE, true ) ) {
				$total += (float) $item->get_total();
			}
		}
		return round( $total, wc_get_price_decimals() );
	}
}
