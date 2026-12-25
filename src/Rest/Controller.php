<?php
/**
 * Admin REST API.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Rest;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Engine\Context;
use Beziworld\PaymentRules\Integration\ContextFactory;
use Beziworld\PaymentRules\Integration\Gateways;
use Beziworld\PaymentRules\Storage\Matrix;
use Beziworld\PaymentRules\Storage\Rules;
use Beziworld\PaymentRules\Storage\Sanitizer;
use Beziworld\PaymentRules\Storage\Settings;
use Beziworld\PaymentRules\Storage\Stats;
use Beziworld\PaymentRules\Support\Environment;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under beziworld-payment-rules/v1; every route requires manage_woocommerce.
 */
final class Controller {

	public const NAMESPACE_ROUTE = 'beziworld-payment-rules/v1';

	/**
	 * Registers the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Route definitions.
	 */
	public static function routes(): void {
		$permission = array( self::class, 'can_manage' );

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/rules',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_rules' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( self::class, 'put_rules' ),
					'permission_callback' => $permission,
					'args'                => array(
						'revision' => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 0,
						),
						'rules'    => array(
							'type'     => 'array',
							'required' => true,
							'maxItems' => Sanitizer::MAX_RULES,
							'items'    => array( 'type' => 'object' ),
						),
					),
				),
			)
		);

		self::simple_route( '/matrix', 'get_matrix', 'put_matrix', array( 'cells' => array( 'type' => 'object', 'required' => true ) ) );
		self::simple_route( '/settings', 'get_settings', 'put_settings', array( 'settings' => array( 'type' => 'object', 'required' => true ) ) );

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/schema',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_schema' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/products',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_products' ),
				'permission_callback' => $permission,
				'args'                => array(
					'search'  => array(
						'type'      => 'string',
						'maxLength' => 100,
					),
					'include' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => $permission,
				'args'                => array(
					'basket' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/diagnostics',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'diagnostics' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/report',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'report' ),
				'permission_callback' => $permission,
				'args'                => array(
					'days' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => Stats::MAX_DAYS,
						'default' => 30,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/export',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'export' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'import' ),
				'permission_callback' => $permission,
				'args'                => array(
					'data'     => array(
						'type'     => 'object',
						'required' => true,
					),
					'revision' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 0,
					),
				),
			)
		);

		/**
		 * Fires after the plugin registered its REST routes, so extensions can add their own under the same namespace.
		 *
		 * @param string $namespace REST namespace.
		 */
		do_action( 'bwpr_rest_routes', self::NAMESPACE_ROUTE );
	}

	/**
	 * Only shop managers and administrators may read or change the configuration.
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * GET /rules.
	 */
	public static function get_rules(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'revision' => Rules::revision(),
				'rules'    => Rules::all(),
			)
		);
	}

	/**
	 * PUT /rules: replaces the list when the revision matches.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function put_rules( \WP_REST_Request $request ) {
		$saved = self::save_rules( (array) $request->get_param( 'rules' ), (int) $request->get_param( 'revision' ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return new \WP_REST_Response(
			array(
				'revision' => $saved['revision'],
				'rules'    => Rules::all(),
				'warnings' => $saved['warnings'],
			)
		);
	}

	/**
	 * GET /matrix.
	 */
	public static function get_matrix(): \WP_REST_Response {
		return new \WP_REST_Response( Matrix::get() );
	}

	/**
	 * PUT /matrix.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function put_matrix( \WP_REST_Request $request ): \WP_REST_Response {
		Matrix::save( Sanitizer::matrix( array( 'cells' => (array) $request->get_param( 'cells' ) ) ) );
		Decisions::flush();
		return new \WP_REST_Response( Matrix::get() );
	}

	/**
	 * GET /settings.
	 */
	public static function get_settings(): \WP_REST_Response {
		return new \WP_REST_Response( Settings::all() );
	}

	/**
	 * PUT /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function put_settings( \WP_REST_Request $request ): \WP_REST_Response {
		Settings::save( Sanitizer::settings( (array) $request->get_param( 'settings' ) ) );
		Decisions::flush();
		return new \WP_REST_Response( Settings::all() );
	}

	/**
	 * GET /schema: everything the editor needs to offer choices.
	 */
	public static function get_schema(): \WP_REST_Response {
		return new \WP_REST_Response( Schema::build() );
	}

	/**
	 * GET /products: product search for the product condition.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function get_products( \WP_REST_Request $request ): \WP_REST_Response {
		$args = array(
			'limit'   => 20,
			'status'  => array( 'publish', 'private' ),
			'type'    => array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) ),
			'orderby' => 'title',
			'order'   => 'ASC',
			'return'  => 'objects',
		);
		$include = array_filter( array_map( 'absint', (array) $request->get_param( 'include' ) ) );
		if ( array() !== $include ) {
			$args['include'] = array_slice( $include, 0, 100 );
			$args['limit']   = count( $args['include'] );
		} else {
			$args['s'] = sanitize_text_field( (string) $request->get_param( 'search' ) );
		}

		$items = array();
		foreach ( wc_get_products( $args ) as $product ) {
			if ( $product instanceof \WC_Product ) {
				$items[] = array(
					'id'   => $product->get_id(),
					'name' => wp_strip_all_tags( $product->get_formatted_name() ),
				);
			}
		}
		return new \WP_REST_Response( $items );
	}

	/**
	 * POST /preview: decision for a simulated basket.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function preview( \WP_REST_Request $request ): \WP_REST_Response {
		$basket         = (array) $request->get_param( 'basket' );
		$rate           = Sanitizer::shipping_id( (string) ( $basket['shipping_rate'] ?? '' ) );
		$needs_shipping = ! array_key_exists( 'needs_shipping', $basket ) || ! empty( $basket['needs_shipping'] );
		$zone           = isset( $basket['zone_id'] ) && '' !== $basket['zone_id'] ? absint( $basket['zone_id'] ) : null;
		$total          = (float) Sanitizer::decimal( $basket['cart_total'] ?? '0' );
		$shipping       = (float) Sanitizer::decimal( $basket['shipping_total'] ?? '0' );
		$gateway        = Sanitizer::id( (string) ( $basket['gateway'] ?? '' ) );
		$quantity       = max( 1, absint( $basket['quantity'] ?? 1 ) );
		$products       = array_filter( array_map( 'absint', (array) ( $basket['products'] ?? array() ) ) );

		$items       = array();
		$tax_classes = array();
		foreach ( array_slice( $products, 0, 20 ) as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product instanceof \WC_Product ) {
				if ( $product->is_taxable() ) {
					$tax_classes[] = (string) $product->get_tax_class();
				}
				$parent  = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
				$parent  = $parent instanceof \WC_Product ? $parent : $product;
				$items[] = array(
					'product_id'     => $parent->get_id(),
					'variation_id'   => $product->get_parent_id() ? $product->get_id() : 0,
					'quantity'       => $quantity,
					'categories'     => $parent->get_category_ids(),
					'tags'           => $parent->get_tag_ids(),
					'shipping_class' => array( $product->get_shipping_class_id() ),
					'product_type'   => array( $product->get_type(), $parent->get_type() ),
					'virtual'        => $product->is_virtual(),
					'downloadable'   => $product->is_downloadable(),
					'stock_status'   => array( $product->get_stock_status() ),
				);
			}
		}

		$roles = array_values( array_filter( array_map( 'sanitize_key', (array) ( $basket['roles'] ?? array() ) ) ) );

		$context = new Context(
			array(
				'type'               => Context::TYPE_CART,
				'shipping_rates'     => $needs_shipping ? array( '' !== $rate ? $rate : null ) : array(),
				'needs_shipping'     => $needs_shipping,
				'zone_ids'           => null !== $zone ? array( $zone ) : null,
				'billing_country'    => Sanitizer::country( $basket['billing_country'] ?? '' ),
				'shipping_country'   => Sanitizer::country( $basket['shipping_country'] ?? '' ),
				'amounts'            => array(
					'subtotal'       => $total,
					'contents_total' => $total,
					'shipping_total' => $shipping,
				),
				'items'              => $items,
				'weight'             => (float) Sanitizer::decimal( $basket['weight'] ?? '0' ),
				'coupons'            => array_filter( array_map( 'wc_format_coupon_code', (array) ( $basket['coupons'] ?? array() ) ) ),
				'logged_in'          => ! empty( $basket['logged_in'] ),
				'roles'              => $roles,
				'order_count'        => isset( $basket['order_count'] ) && '' !== $basket['order_count'] ? absint( $basket['order_count'] ) : null,
				'chosen_gateway'     => '' !== $gateway ? $gateway : null,
				'is_business'        => ! empty( $basket['is_business'] ),
				'is_express'         => ! empty( $basket['is_express'] ),
				'products_tax_class' => array() === $items ? '' : ContextFactory::dominant_tax_class( $tax_classes ),
				'currency'           => Environment::base_currency(),
				'language'           => Sanitizer::format_value( $basket['language'] ?? '', 'lower' ),
				'now'                => Environment::now(),
				'decimals'           => wc_get_price_decimals(),
			)
		);

		$available = array_map( 'strval', array_keys( Gateways::enabled() ) );
		$result = Decisions::evaluate( $context, $available, false );

		return new \WP_REST_Response(
			array(
				'result'     => $result->to_array(),
				'fee_total'  => $result->fee_total( wc_get_price_decimals() ),
				'rule_names' => self::rule_names(),
			)
		);
	}

	/**
	 * GET /diagnostics: configuration problems worth fixing.
	 */
	public static function diagnostics(): \WP_REST_Response {
		return new \WP_REST_Response( Diagnostics::run() );
	}

	/**
	 * GET /report: counters for the last days.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function report( \WP_REST_Request $request ): \WP_REST_Response {
		$summary               = Stats::summary( (int) $request->get_param( 'days' ) );
		$summary['rule_names'] = self::rule_names();
		$summary['currency']   = Environment::base_currency();
		return new \WP_REST_Response( $summary );
	}

	/**
	 * GET /export: the whole configuration as JSON.
	 */
	public static function export(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'plugin'      => 'beziworld-payment-rules',
				'version'     => BWPR_VERSION,
				'exported_at' => gmdate( 'c' ),
				'rules'       => Rules::all(),
				'matrix'      => Matrix::get(),
				'settings'    => Settings::all(),
			)
		);
	}

	/**
	 * POST /import: replaces the configuration with an export.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function import( \WP_REST_Request $request ) {
		$data = (array) $request->get_param( 'data' );
		if ( 'beziworld-payment-rules' !== ( $data['plugin'] ?? '' ) ) {
			return new \WP_Error( 'bwpr_import_invalid', __( 'This file is not a Beziworld Payment Rules export.', 'beziworld-payment-rules-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$saved = self::save_rules( (array) ( $data['rules'] ?? array() ), (int) $request->get_param( 'revision' ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( isset( $data['matrix'] ) && is_array( $data['matrix'] ) ) {
			Matrix::save( Sanitizer::matrix( $data['matrix'] ) );
		}
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			Settings::save( Sanitizer::settings( $data['settings'] ) );
		}
		Decisions::flush();

		return new \WP_REST_Response(
			array(
				'revision' => $saved['revision'],
				'warnings' => $saved['warnings'],
			)
		);
	}

	/**
	 * Sanitises and saves a rule list.
	 *
	 * @param array<int, mixed> $raw_rules Raw rules.
	 * @param int               $revision  Expected revision.
	 * @return array{revision: int, warnings: array<int, string>}|\WP_Error
	 */
	private static function save_rules( array $raw_rules, int $revision ) {
		$clean  = array();
		$errors = array();
		foreach ( array_slice( $raw_rules, 0, Sanitizer::MAX_RULES ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$sanitized = Sanitizer::rule( $raw );
			$clean[]   = $sanitized['rule'];
			$errors    = array_merge( $errors, $sanitized['errors'] );
		}

		$ids = array_column( $clean, 'id' );
		if ( count( $ids ) !== count( array_unique( $ids ) ) ) {
			return new \WP_Error( 'bwpr_duplicate_id', __( 'Two rules have the same id.', 'beziworld-payment-rules-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$saved = Rules::replace( $clean, $revision );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		Decisions::flush();

		return array(
			'revision' => (int) $saved,
			'warnings' => array_values( array_unique( $errors ) ),
		);
	}

	/**
	 * Rule names by id, including the quick matrix.
	 *
	 * @return array<string, string>
	 */
	private static function rule_names(): array {
		$names = array();
		foreach ( Matrix::as_rules() as $rule ) {
			$names[ (string) $rule['id'] ] = __( 'Quick matrix', 'beziworld-payment-rules-for-woocommerce' );
		}
		foreach ( Rules::all() as $rule ) {
			$names[ (string) $rule['id'] ] = (string) $rule['name'];
		}
		return $names;
	}

	/**
	 * Registers a GET and PUT route pair.
	 *
	 * @param string               $path Route path.
	 * @param string               $get  GET callback method.
	 * @param string               $put  PUT callback method.
	 * @param array<string, mixed> $args PUT arguments.
	 */
	private static function simple_route( string $path, string $get, string $put, array $args ): void {
		register_rest_route(
			self::NAMESPACE_ROUTE,
			$path,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, $get ),
					'permission_callback' => array( self::class, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( self::class, $put ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => $args,
				),
			)
		);
	}
}
