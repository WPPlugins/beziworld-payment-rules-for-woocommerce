<?php
/**
 * WPGraphQL integration.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Rest\Controller;
use Beziworld\PaymentRules\Storage\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes the decision for the current cart and the rule management to
 * headless stores built on WPGraphQL (and WooGraphQL).
 *
 * Reading the decision is public, the same as the Store API cart extension.
 * Reading or changing the configuration needs manage_woocommerce.
 */
final class GraphQL {

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'graphql_register_types', array( self::class, 'types' ) );
	}

	/**
	 * Registers types, fields and mutations.
	 */
	public static function types(): void {
		if ( ! function_exists( 'register_graphql_object_type' ) ) {
			return;
		}

		register_graphql_object_type(
			'BwprPaymentDecision',
			array(
				'description' => __( 'Payment methods and fees the payment rules give the current cart.', 'beziworld-payment-rules-for-woocommerce' ),
				'fields'      => array(
					'allowed'  => array(
						'type'        => array( 'list_of' => 'String' ),
						'description' => __( 'Payment method ids the customer can use.', 'beziworld-payment-rules-for-woocommerce' ),
					),
					'disabled' => array(
						'type'        => array( 'list_of' => 'String' ),
						'description' => __( 'Payment method ids shown but not selectable.', 'beziworld-payment-rules-for-woocommerce' ),
					),
					'default'  => array(
						'type'        => 'String',
						'description' => __( 'Payment method to preselect.', 'beziworld-payment-rules-for-woocommerce' ),
					),
					'feeTotal' => array(
						'type'        => 'Float',
						'description' => __( 'Total of the payment fees for the chosen method.', 'beziworld-payment-rules-for-woocommerce' ),
					),
					'revision' => array(
						'type'        => 'Int',
						'description' => __( 'Configuration revision used for the decision.', 'beziworld-payment-rules-for-woocommerce' ),
					),
				),
			)
		);

		register_graphql_field(
			'RootQuery',
			'bwprPaymentDecision',
			array(
				'type'        => 'BwprPaymentDecision',
				'description' => __( 'Payment rules decision for the current session cart.', 'beziworld-payment-rules-for-woocommerce' ),
				'resolve'     => array( self::class, 'decision' ),
			)
		);

		register_graphql_field(
			'RootQuery',
			'bwprConfiguration',
			array(
				'type'        => 'String',
				'description' => __( 'Rules, matrix and settings as JSON. Requires the manage_woocommerce capability.', 'beziworld-payment-rules-for-woocommerce' ),
				'resolve'     => array( self::class, 'configuration' ),
			)
		);

		if ( function_exists( 'register_graphql_mutation' ) ) {
			register_graphql_mutation(
				'bwprImportConfiguration',
				array(
					'inputFields'         => array(
						'json'     => array(
							'type'        => array( 'non_null' => 'String' ),
							'description' => __( 'Export JSON as produced by bwprConfiguration.', 'beziworld-payment-rules-for-woocommerce' ),
						),
						'revision' => array(
							'type'        => array( 'non_null' => 'Int' ),
							'description' => __( 'Revision the change is based on. Stale revisions are rejected.', 'beziworld-payment-rules-for-woocommerce' ),
						),
					),
					'outputFields'        => array(
						'revision' => array( 'type' => 'Int' ),
						'warnings' => array( 'type' => array( 'list_of' => 'String' ) ),
					),
					'mutateAndGetPayload' => array( self::class, 'import' ),
				)
			);
		}
	}

	/**
	 * Resolves the cart decision.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function decision(): ?array {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}
		if ( null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart instanceof \WC_Cart ) {
			return null;
		}
		WC()->cart->calculate_totals();
		$context = ContextFactory::from_cart( WC()->cart );
		if ( null === $context ) {
			return null;
		}
		$result = Decisions::evaluate( $context, Gateways::raw_available_ids() );
		return array(
			'allowed'  => $result->allowed,
			'disabled' => array_keys( $result->disabled ),
			'default'  => $result->default,
			'feeTotal' => $result->fee_total( wc_get_price_decimals() ),
			'revision' => Rules::revision(),
		);
	}

	/**
	 * Resolves the configuration export.
	 *
	 * @throws \GraphQL\Error\UserError When the user may not manage WooCommerce.
	 */
	public static function configuration(): string {
		self::authorize();
		return (string) wp_json_encode( Controller::export()->get_data() );
	}

	/**
	 * Imports a configuration.
	 *
	 * @param mixed $input Mutation input.
	 * @return array{revision: int, warnings: array<int, string>}
	 * @throws \GraphQL\Error\UserError When the user may not manage WooCommerce or the input is invalid.
	 */
	public static function import( $input ): array {
		self::authorize();
		$input = is_array( $input ) ? $input : array();
		$data  = json_decode( (string) ( $input['json'] ?? '' ), true );
		if ( ! is_array( $data ) ) {
			throw new \GraphQL\Error\UserError( esc_html__( 'The configuration is not valid JSON.', 'beziworld-payment-rules-for-woocommerce' ) );
		}
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param( 'data', $data );
		if ( ! isset( $input['revision'] ) ) {
			throw new \GraphQL\Error\UserError( esc_html__( 'The revision the change is based on is required.', 'beziworld-payment-rules-for-woocommerce' ) );
		}
		$request->set_param( 'revision', (int) $input['revision'] );
		$response = Controller::import( $request );
		if ( is_wp_error( $response ) ) {
			throw new \GraphQL\Error\UserError( esc_html( $response->get_error_message() ) );
		}
		$payload = (array) $response->get_data();
		return array(
			'revision' => (int) $payload['revision'],
			'warnings' => array_map( 'strval', (array) $payload['warnings'] ),
		);
	}

	/**
	 * Requires the manage_woocommerce capability.
	 *
	 * @throws \GraphQL\Error\UserError When the user may not manage WooCommerce.
	 */
	private static function authorize(): void {
		if ( ! Controller::can_manage() ) {
			throw new \GraphQL\Error\UserError( esc_html__( 'You are not allowed to manage payment rules.', 'beziworld-payment-rules-for-woocommerce' ) );
		}
	}
}
