<?php
/**
 * Block checkout integration.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Storage\Revision;
use Beziworld\PaymentRules\Storage\Settings;
use Beziworld\PaymentRules\Support\Request;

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
		// Runs before WooCommerce adds the order of the gateways for the page, which keeps an order already set.
		add_action( 'woocommerce_blocks_checkout_enqueue_data', array( self::class, 'sort_order' ), 5 );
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
	 * @return array<string, mixed>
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
			'notes'     => self::notes(),
		);
	}

	/**
	 * Texts of the rules for the payment step of the checkout block.
	 *
	 * The payment list of the block is built by the gateways and offers no way
	 * to change a title, add a badge or keep an unavailable method, so the bridge
	 * script shows these texts in a panel below the list.
	 *
	 * @return array{methods: array<int, array<string, string>>, heading: string, unavailable: array<int, array{id: string, title: string, notice: string}>}
	 */
	public static function notes(): array {
		$notes  = array(
			'methods'     => array(),
			'heading'     => '',
			'unavailable' => array(),
		);
		$result = Decisions::last_cart();
		if ( null === $result || ! Settings::get( 'show_block_notes' ) || ! Request::is_checkout_context() ) {
			return $notes;
		}

		$titles = (array) Decisions::without_rules( array( Gateways::class, 'enabled' ) );
		foreach ( $result->allowed as $id ) {
			$note = array(
				'badge'       => (string) ( $result->badges[ $id ] ?? '' ),
				'fee'         => Settings::get( 'show_fee_in_title' ) ? FeePreview::text( $id ) : '',
				'title'       => (string) ( $result->titles[ $id ] ?? '' ),
				'description' => (string) ( $result->descriptions[ $id ] ?? '' ),
			);
			if ( isset( $titles[ $id ] ) && '' !== implode( '', $note ) ) {
				$notes['methods'][] = array_merge(
					array(
						'id'   => $id,
						'name' => $titles[ $id ],
					),
					$note
				);
			}
		}

		$notes['unavailable'] = UnavailableMethods::methods( $result, true, (bool) Settings::get( 'show_unavailable' ) );
		if ( array() !== $notes['unavailable'] ) {
			$notes['heading'] = UnavailableMethods::heading();
		}

		/**
		 * Filters the texts shown in the payment step of the checkout block.
		 *
		 * @param array<string, mixed>                  $notes  Keys: methods, heading, unavailable. All texts are plain text.
		 * @param \Beziworld\PaymentRules\Engine\Result $result Evaluation result.
		 */
		return (array) apply_filters( 'bwpr_block_checkout_notes', $notes, $result );
	}

	/**
	 * Passes the order of the payment methods to the checkout block.
	 *
	 * The block reads the order once, when the page opens.
	 */
	public static function sort_order(): void {
		$class = 'Automattic\\WooCommerce\\Blocks\\Assets\\AssetDataRegistry';
		if ( is_admin() || ! class_exists( $class ) || ! class_exists( 'Automattic\\WooCommerce\\Blocks\\Package' ) || ! WC()->payment_gateways() ) {
			return;
		}
		WC()->payment_gateways()->get_available_payment_gateways();
		$result = Decisions::last_cart();
		if ( null === $result || array() === $result->positions ) {
			return;
		}
		$enabled = array_map( 'strval', array_keys( Gateways::enabled() ) );
		try {
			$registry = \Automattic\WooCommerce\Blocks\Package::container()->get( $class );
			if ( ! $registry->exists( 'paymentMethodSortOrder' ) ) {
				$registry->add( 'paymentMethodSortOrder', array_values( array_unique( array_merge( $result->allowed, $enabled ) ) ) );
			}
		} catch ( \Throwable $e ) {
			// The block keeps the order from the WooCommerce settings.
			return;
		}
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
			'notes'     => array(
				'description' => __( 'Texts of the payment rules shown in the payment step: badges, fees, titles, descriptions and unavailable methods.', 'beziworld-payment-rules-for-woocommerce' ),
				'type'        => 'object',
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
