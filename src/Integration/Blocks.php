<?php
/**
 * Block checkout integration.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Storage\Revision;

defined( 'ABSPATH' ) || exit;

/**
 * Store API data and the checkout block script.
 *
 * The server publishes its decision in the cart response; the script only
 * reads it. No rule logic exists in JavaScript, so the block can never show a
 * gateway the server would refuse, and express buttons (Apple Pay, Google
 * Pay) follow the same decision as the regular payment list.
 */
final class Blocks {

	public const NAMESPACE_KEY = 'bwpr';

	/**
	 * Registers the Store API extension and the block integration.
	 */
	public static function register(): void {
		// WooCommerce may have loaded its blocks before this plugin booted.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::extend_store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( self::class, 'extend_store_api' ) );
		}
		add_action( 'woocommerce_blocks_checkout_block_registration', array( self::class, 'register_integration' ) );
		add_action( 'woocommerce_blocks_cart_block_registration', array( self::class, 'register_integration' ) );
	}

	/**
	 * Registers the bridge script with the checkout or cart block.
	 *
	 * The cart block shows express payment buttons too, so the same rules
	 * apply there. The mini-cart block has no payment methods.
	 *
	 * @param mixed $registry Integration registry.
	 */
	public static function register_integration( $registry ): void {
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' ) || ! interface_exists( 'Automattic\\WooCommerce\\Blocks\\Integrations\\IntegrationInterface' ) ) {
			return;
		}
		if ( method_exists( $registry, 'is_registered' ) && $registry->is_registered( 'bwpr-blocks' ) ) {
			return;
		}
		$registry->register( new BlocksIntegration() );
	}

	/**
	 * Adds the decision to the cart response and the payment method update callback.
	 */
	public static function extend_store_api(): void {
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) && class_exists( 'Automattic\\WooCommerce\\StoreApi\\Schemas\\V1\\CartSchema' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
					'namespace'       => self::NAMESPACE_KEY,
					'data_callback'   => array( self::class, 'cart_data' ),
					'schema_callback' => array( self::class, 'cart_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}

		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) && class_exists( 'Automattic\\WooCommerce\\StoreApi\\Schemas\\V1\\CheckoutSchema' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
					'namespace'       => self::NAMESPACE_KEY,
					'schema_callback' => array( self::class, 'checkout_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}

		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => self::NAMESPACE_KEY,
					'callback'  => array( self::class, 'update_callback' ),
				)
			);
		}
	}

	/**
	 * Cart response data: gateways the rules allow for this cart.
	 *
	 * @return array{allowed: array<int, string>, revision: int}
	 */
	public static function cart_data(): array {
		$allowed = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$allowed = array_map( 'strval', array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) );
		}
		return array(
			'allowed'   => $allowed,
			'revision'  => Revision::current(),
			'fee_state' => FeeApplier::state(),
		);
	}

	/**
	 * Schema of the data the checkout block posts with the order.
	 *
	 * @return array<string, mixed>
	 */
	public static function checkout_schema(): array {
		return array(
			'fee_state' => array(
				'description' => __( 'Payment fee the customer was shown: payment method and fee total.', 'beziworld-payment-rules-for-woocommerce' ),
				'type'        => array( 'string', 'null' ),
				'context'     => array( 'view', 'edit' ),
			),
		);
	}

	/**
	 * Schema of the cart response data.
	 *
	 * @return array<string, mixed>
	 */
	public static function cart_schema(): array {
		return array(
			'allowed'  => array(
				'description' => __( 'Payment methods allowed by the payment rules for this cart.', 'beziworld-payment-rules-for-woocommerce' ),
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'revision'  => array(
				'description' => __( 'Revision of the payment rules configuration.', 'beziworld-payment-rules-for-woocommerce' ),
				'type'        => 'integer',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'fee_state' => array(
				'description' => __( 'Payment fee in these totals: payment method and fee total.', 'beziworld-payment-rules-for-woocommerce' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Called through extensionCartUpdate when the customer selects a payment method.
	 *
	 * WooCommerce recalculates and returns the cart after this callback.
	 *
	 * @param mixed $data Data sent by the script.
	 */
	public static function update_callback( $data ): void {
		ContextFactory::set_express( false );
		if ( is_array( $data ) && isset( $data['payment_method'] ) && is_string( $data['payment_method'] ) ) {
			ContextFactory::remember_gateway( sanitize_text_field( $data['payment_method'] ) );
		}
	}
}
