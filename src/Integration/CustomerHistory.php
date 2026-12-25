<?php
/**
 * Earlier orders of a customer.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * Counts the orders a customer placed before the current one.
 *
 * WooCommerce stores the order before the payment method is verified: the
 * checkout block creates a draft, a failed payment leaves a pending order that
 * is reused, and the order-pay page works on a placed order. The WooCommerce
 * customer order count includes all of them, so a rule for a first order would
 * change its mind between the display of the checkout and the payment.
 */
final class CustomerHistory {

	/**
	 * Counts of this request: "customer|excluded order" => count.
	 *
	 * @var array<string, int>
	 */
	private static $counts = array();

	/**
	 * Order created by the classic checkout in this request, 0 for none.
	 *
	 * @var int
	 */
	private static $created = 0;

	/**
	 * Registers the hooks that drop the counts of the request.
	 */
	public static function register(): void {
		add_action( 'woocommerce_new_order', array( self::class, 'forget' ) );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'forget' ) );
		add_action( 'woocommerce_checkout_order_created', array( self::class, 'remember_created' ), 1 );
	}

	/**
	 * Remembers the order the classic checkout has just created.
	 *
	 * WooCommerce reads the payment methods once more between saving the order
	 * and writing its id to the session, and skips the payment without a message
	 * when the chosen one is missing at that moment.
	 *
	 * @param mixed $order Created order.
	 */
	public static function remember_created( $order ): void {
		if ( $order instanceof \WC_Order ) {
			self::$created = $order->get_id();
		}
	}

	/**
	 * Forgets the counts of this request.
	 */
	public static function forget(): void {
		self::$counts = array();
	}

	/**
	 * Number of orders the customer placed, without the current one.
	 *
	 * Drafts of abandoned checkouts are not orders and are never counted.
	 *
	 * @param int $user_id  Customer user id.
	 * @param int $order_id Order being placed or paid, 0 for none.
	 */
	public static function order_count( int $user_id, int $order_id = 0 ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		$key = $user_id . '|' . $order_id;
		if ( ! isset( self::$counts[ $key ] ) ) {
			/**
			 * Filters the order statuses counted by the "number of previous orders" condition.
			 *
			 * @param array<int, string> $statuses Statuses with the "wc-" prefix; every status except drafts by default.
			 * @param int                $user_id  Customer user id.
			 */
			$statuses = array_values( (array) apply_filters( 'bwpr_counted_order_statuses', array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ), $user_id ) );
			$query    = array() === $statuses ? null : wc_get_orders(
				array(
					'type'        => 'shop_order',
					'customer_id' => $user_id,
					'status'      => $statuses,
					'exclude'     => $order_id > 0 ? array( $order_id ) : array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- One id at most.
					'limit'       => 1,
					'paginate'    => true,
					'return'      => 'ids',
				)
			);

			self::$counts[ $key ] = is_object( $query ) && isset( $query->total ) ? (int) $query->total : 0;
		}
		return self::$counts[ $key ];
	}

	/**
	 * Order the current checkout session is placing, or 0.
	 *
	 * The session keeps the id after the order was paid until the cart is
	 * emptied, so only an order that still waits for its payment qualifies.
	 */
	public static function order_in_progress(): int {
		$session = WC()->session ?? null;
		if ( ! $session ) {
			return 0;
		}
		$candidates = array(
			self::$created,
			absint( $session->get( 'store_api_draft_order', 0 ) ),
			absint( $session->get( 'order_awaiting_payment', 0 ) ),
		);
		foreach ( $candidates as $order_id ) {
			if ( 0 === $order_id ) {
				continue;
			}
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order && $order->has_status( array( 'checkout-draft', 'pending', 'failed' ) ) ) {
				return $order_id;
			}
		}
		return 0;
	}
}
