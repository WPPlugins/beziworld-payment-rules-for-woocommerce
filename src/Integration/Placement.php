<?php
/**
 * Verification at order placement.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the decision again when the order is placed, and refuses instead of repricing.
 *
 * The block checkout and the classic checkout both have short windows in
 * which the customer can place an order while the totals on screen are still
 * being refreshed. If the gateway is not allowed, or the payment fee differs
 * from what the customer saw, the order is refused with a message asking the
 * customer to review it. The amount is never changed silently.
 */
final class Placement {

	/**
	 * Fee fingerprint the checkout block posted with the order, or null when absent.
	 *
	 * @var string|null
	 */
	private static $posted_state = null;

	/**
	 * Registers the hooks for both checkouts.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'classic_posted_data' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'classic_validate' ), 20, 2 );
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'classic_fee_state_field' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( self::class, 'classic_review' ) );

		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( self::class, 'store_api_sync' ), 10, 2 );
		// WooCommerce 10.8 and later: PATCH /checkout updates the session without a draft order.
		add_action( 'woocommerce_store_api_checkout_update_draft', array( self::class, 'store_api_draft' ) );
		// Earlier versions: PATCH /checkout updates a draft order and fires this action.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'store_api_order_update' ), 10, 2 );

		if ( self::wc_at_least( '9.9' ) ) {
			add_action( 'woocommerce_checkout_validate_order_before_payment', array( self::class, 'store_api_validate' ), 10, 2 );
		} else {
			add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'store_api_validate_legacy' ) );
		}
	}

	/**
	 * Classic checkout: the posted gateway and VAT fields are the customer's choice.
	 *
	 * @param mixed $data Posted checkout data.
	 * @return mixed
	 */
	public static function classic_posted_data( $data ) {
		// WooCommerce verified the checkout nonce in WC_Checkout::process_checkout() before this filter runs.
		if ( ! isset( $_POST['bwpr_fee_state'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// No review was shown with this request (express wallets, themes without the hook): charge no payment fee.
			FeeApplier::suppress();
		}
		ContextFactory::set_express( false );
		if ( is_array( $data ) ) {
			if ( ! empty( $data['payment_method'] ) ) {
				ContextFactory::remember_gateway( (string) $data['payment_method'] );
			}
			Business::remember( Business::from_fields( $data ) );
		}
		return $data;
	}

	/**
	 * Classic checkout: the review refresh carries the selected gateway and VAT fields.
	 *
	 * @param mixed $post_data Serialised checkout form.
	 */
	public static function classic_review( $post_data ): void {
		ContextFactory::set_express( false );
		if ( ! is_string( $post_data ) || '' === $post_data ) {
			return;
		}
		$fields = array();
		parse_str( $post_data, $fields );
		if ( ! empty( $fields['payment_method'] ) && is_string( $fields['payment_method'] ) ) {
			ContextFactory::remember_gateway( sanitize_text_field( wp_unslash( $fields['payment_method'] ) ) );
		}
		Business::remember( Business::from_fields( wc_clean( wp_unslash( $fields ) ) ) );
	}

	/**
	 * Classic checkout: fingerprint of the fee shown in the order review.
	 */
	public static function classic_fee_state_field(): void {
		printf( '<input type="hidden" name="bwpr_fee_state" value="%s" />', esc_attr( FeeApplier::state() ) );
	}

	/**
	 * Classic checkout: refuse a gateway the rules do not allow, or a fee that changed.
	 *
	 * @param mixed $data   Posted data.
	 * @param mixed $errors Error collector.
	 */
	public static function classic_validate( $data, $errors ): void {
		if ( ! $errors instanceof \WP_Error || ! is_array( $data ) || ! WC()->cart || ! WC()->cart->needs_payment() ) {
			return;
		}
		$gateway = isset( $data['payment_method'] ) ? (string) $data['payment_method'] : '';
		if ( '' === $gateway ) {
			return;
		}

		$context = ContextFactory::from_cart();
		if ( null === $context ) {
			return;
		}
		$result = Decisions::evaluate( $context, Gateways::raw_available_ids() );
		if ( ! in_array( $gateway, $result->allowed, true ) ) {
			$errors->add( 'bwpr_gateway_not_allowed', self::message_gateway() );
			return;
		}

		if ( FeeApplier::is_suppressed() ) {
			return;
		}
		// WooCommerce verified the checkout nonce in WC_Checkout::process_checkout() before this hook runs.
		$shown   = isset( $_POST['bwpr_fee_state'] ) ? sanitize_text_field( wp_unslash( $_POST['bwpr_fee_state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$applied = FeeApplier::applied();
		$charged = null !== $applied ? $applied->fee_total( wc_get_price_decimals() ) : 0.0;
		if ( ! FeeApplier::matches( $shown, $gateway, $charged ) ) {
			WC()->session->set( 'refresh_totals', true );
			$errors->add( 'bwpr_fee_changed', self::message_fee() );
		}
	}

	/**
	 * Store API: save the posted gateway before WooCommerce calculates the totals.
	 *
	 * WooCommerce calculates the totals of POST /checkout before it stores the
	 * payment method, so without this the fee would belong to the previously
	 * selected gateway.
	 *
	 * @param mixed $customer Customer.
	 * @param mixed $request  Request.
	 */
	public static function store_api_sync( $customer, $request ): void {
		unset( $customer );
		if ( ! $request instanceof \WP_REST_Request || ! WC()->session ) {
			return;
		}
		$gateway = $request->get_param( 'payment_method' );
		if ( is_string( $gateway ) && '' !== $gateway ) {
			ContextFactory::remember_gateway( sanitize_text_field( $gateway ) );
		}
		ContextFactory::set_express( self::is_express( $request ) );

		$extensions         = $request->get_param( 'extensions' );
		$state              = is_array( $extensions ) && isset( $extensions[ Blocks::NAMESPACE_KEY ]['fee_state'] ) ? $extensions[ Blocks::NAMESPACE_KEY ]['fee_state'] : null;
		self::$posted_state = is_string( $state ) && '' !== $state ? sanitize_text_field( $state ) : null;
		if ( null === self::$posted_state ) {
			// The client did not report the fee it displayed: charge no payment fee for this order.
			FeeApplier::suppress();
		}
	}

	/**
	 * Store API before WooCommerce 10.8: PATCH /checkout carries the selected gateway.
	 *
	 * @param mixed $order   Draft order.
	 * @param mixed $request Request.
	 */
	public static function store_api_order_update( $order, $request ): void {
		unset( $order );
		if ( $request instanceof \WP_REST_Request && 'PATCH' === $request->get_method() ) {
			self::store_api_draft( $request );
		}
	}

	/**
	 * Fee fingerprint posted with the Store API order, or null.
	 */
	public static function posted_state(): ?string {
		return self::$posted_state;
	}

	/**
	 * Store API: the checkout block reports the selected gateway with its draft updates.
	 *
	 * @param mixed $request Request.
	 */
	public static function store_api_draft( $request ): void {
		if ( ! $request instanceof \WP_REST_Request ) {
			return;
		}
		ContextFactory::set_express( false );
		$gateway = $request->get_param( 'payment_method' );
		if ( is_string( $gateway ) && '' !== $gateway ) {
			ContextFactory::remember_gateway( sanitize_text_field( $gateway ) );
		}
	}

	/**
	 * Store API: verify the order before payment (WooCommerce 9.9 and later).
	 *
	 * @param mixed $order  Order.
	 * @param mixed $errors Error collector.
	 */
	public static function store_api_validate( $order, $errors ): void {
		if ( ! $order instanceof \WC_Order || ! $errors instanceof \WP_Error ) {
			return;
		}
		foreach ( self::verify_order( $order ) as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	/**
	 * Store API: verify the order before payment (older WooCommerce).
	 *
	 * @param mixed $order Order.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the order fails the rules.
	 */
	public static function store_api_validate_legacy( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		foreach ( self::verify_order( $order ) as $code => $message ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( esc_html( $code ), esc_html( $message ), 400 );
		}
	}

	/**
	 * Errors for an order about to be paid.
	 *
	 * New checkout: the gateway must be allowed, and the fee charged must be
	 * the fee the customer was shown, compared through the fingerprint the
	 * checkout block posted. Without a fingerprint no fee was added (see
	 * store_api_sync()), so an order that still carries one is refused.
	 *
	 * Paying an existing order: the gateway must be allowed, and the fee the
	 * rules give that gateway must equal the fee already on the order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<string, string>
	 */
	public static function verify_order( \WC_Order $order ): array {
		$gateway = (string) $order->get_payment_method();
		if ( '' === $gateway || ! $order->needs_payment() ) {
			return array();
		}

		$context = ContextFactory::from_order( $order, $gateway, ContextFactory::is_express() );
		$result  = Decisions::evaluate( $context, Gateways::raw_available_ids() );

		if ( ! in_array( $gateway, $result->allowed, true ) ) {
			return array( 'bwpr_gateway_not_allowed' => self::message_gateway() );
		}

		$decimals = wc_get_price_decimals();
		$epsilon  = 0.5 / pow( 10, $decimals );
		$recorded = OrderRecorder::recorded_fee_total( $order );

		if ( Request::store_api_order_id() > 0 ) {
			// The gateway the order was placed with keeps the fee already on the order.
			if ( OrderRecorder::placed_gateway( $order ) === $gateway ) {
				return array();
			}
			if ( abs( $result->fee_total( $decimals ) - $recorded ) >= $epsilon ) {
				return array( 'bwpr_fee_changed' => self::message_fee() );
			}
			return array();
		}

		if ( null === self::$posted_state ) {
			return abs( $recorded ) < $epsilon ? array() : array( 'bwpr_fee_changed' => self::message_fee() );
		}
		if ( ! FeeApplier::matches( self::$posted_state, $gateway, $recorded ) ) {
			return array( 'bwpr_fee_changed' => self::message_fee() );
		}
		return array();
	}

	/**
	 * Whether a Store API checkout comes from an express wallet button.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private static function is_express( \WP_REST_Request $request ): bool {
		$data = $request->get_param( 'payment_data' );
		if ( ! is_array( $data ) ) {
			return false;
		}
		$keys = array( 'express_payment_type', 'payment_request_type', 'express_checkout_type', 'is-express-checkout' );
		foreach ( $data as $entry ) {
			if ( is_array( $entry ) && isset( $entry['key'], $entry['value'] ) && in_array( $entry['key'], $keys, true ) && '' !== (string) $entry['value'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Message for a gateway that is not allowed.
	 */
	private static function message_gateway(): string {
		return __( 'The selected payment method is not available for this order. Please choose another payment method.', 'beziworld-payment-rules-for-woocommerce' );
	}

	/**
	 * Message for a fee that changed after it was shown.
	 */
	private static function message_fee(): string {
		return __( 'The payment fee for your order has changed. Please review the order total and place the order again.', 'beziworld-payment-rules-for-woocommerce' );
	}

	/**
	 * Whether the running WooCommerce is at least the given version.
	 *
	 * @param string $version Version.
	 */
	private static function wc_at_least( string $version ): bool {
		return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, $version, '>=' );
	}
}
