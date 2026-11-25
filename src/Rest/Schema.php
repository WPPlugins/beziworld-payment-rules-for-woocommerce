<?php
/**
 * Choices offered by the rule editor.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Rest;

use Beziworld\PaymentRules\Compliance\SurchargePolicy;
use Beziworld\PaymentRules\Engine\ActionTypes;
use Beziworld\PaymentRules\Engine\Condition\ConditionRegistry;
use Beziworld\PaymentRules\Integration\Gateways;
use Beziworld\PaymentRules\Storage\Settings;
use Beziworld\PaymentRules\Support\Environment;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the admin needs to build rules, in one response.
 */
final class Schema {

	/**
	 * Builds the schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function build(): array {
		$installed = Gateways::installed();
		$enabled   = Gateways::enabled();
		$types     = Settings::gateway_types( array_keys( $installed ) );

		$gateways = array();
		foreach ( $installed as $id => $title ) {
			$gateways[] = array(
				'id'      => $id,
				'title'   => $enabled[ $id ] ?? $title,
				'enabled' => isset( $enabled[ $id ] ),
				'type'    => $types[ $id ],
				'guessed' => Settings::guess_type( $id ),
			);
		}

		$methods   = array();
		$instances = array();
		$zones     = array();
		foreach ( self::all_zones() as $zone ) {
			$zones[] = array(
				'id'   => $zone->get_id(),
				'name' => wp_strip_all_tags( (string) $zone->get_zone_name() ),
			);
			foreach ( $zone->get_shipping_methods( false ) as $method ) {
				$type             = (string) $method->id;
				$methods[ $type ] = wp_strip_all_tags( (string) $method->get_method_title() );
				$instances[]      = array(
					'id'      => $type . ':' . $method->get_instance_id(),
					'type'    => $type,
					'title'   => wp_strip_all_tags( (string) $method->get_title() ),
					'zone'    => wp_strip_all_tags( (string) $zone->get_zone_name() ),
					'enabled' => 'yes' === $method->enabled,
				);
			}
		}
		if ( ! isset( $methods['local_pickup'] ) ) {
			$methods['local_pickup'] = __( 'Local pickup', 'beziworld-payment-rules-for-woocommerce' );
		}

		$conditions = array();
		foreach ( ConditionRegistry::all() as $type => $condition ) {
			$conditions[] = array(
				'type'   => $type,
				'kind'   => $condition->kind(),
				'format' => $condition->value_format(),
			);
		}

		$actions = array();
		foreach ( ActionTypes::all() as $type => $definition ) {
			$actions[] = array(
				'type'  => $type,
				'stage' => $definition['stage'],
			);
		}

		$roles = array( 'guest' => __( 'Guest (not logged in)', 'beziworld-payment-rules-for-woocommerce' ) );
		foreach ( wp_roles()->get_names() as $key => $name ) {
			$roles[ $key ] = translate_user_role( $name );
		}

		$product_types = array();
		foreach ( wc_get_product_types() as $key => $label ) {
			$product_types[ $key ] = wp_strip_all_tags( (string) $label );
		}
		$product_types['variation']    = __( 'Variation', 'beziworld-payment-rules-for-woocommerce' );
		$product_types['virtual']      = __( 'Virtual', 'beziworld-payment-rules-for-woocommerce' );
		$product_types['downloadable'] = __( 'Downloadable', 'beziworld-payment-rules-for-woocommerce' );

		$stock                = wc_get_product_stock_status_options();
		$stock['backordered'] = __( 'Ordered beyond stock', 'beziworld-payment-rules-for-woocommerce' );

		/**
		 * Filters the languages offered by the language condition: code => name.
		 *
		 * @param array<string, string> $languages Languages.
		 */
		$languages = (array) apply_filters( 'bwpr_languages', self::languages() );

		$schema = array(
			'gateways'          => $gateways,
			'shipping_methods'  => self::pairs( $methods ),
			'shipping_rates'    => $instances,
			'zones'             => $zones,
			'countries'         => WC()->countries ? WC()->countries->get_countries() : array(),
			'tax_classes'       => self::tax_classes(),
			'product_categories' => self::terms( 'product_cat' ),
			'product_tags'      => self::terms( 'product_tag' ),
			'shipping_classes'  => self::terms( 'product_shipping_class' ),
			'roles'             => $roles,
			'product_types'     => $product_types,
			'stock_statuses'    => $stock,
			'currencies'        => get_woocommerce_currencies(),
			'languages'         => $languages,
			'gateway_types'     => SurchargePolicy::TYPES,
			'conditions'        => $conditions,
			'actions'           => $actions,
			'currency'          => Environment::base_currency(),
			'currency_symbol'   => html_entity_decode( get_woocommerce_currency_symbol( Environment::base_currency() ), ENT_QUOTES, 'UTF-8' ),
			'decimals'          => wc_get_price_decimals(),
			'decimal_separator' => wc_get_price_decimal_separator(),
			'thousand_separator' => wc_get_price_thousand_separator(),
			'currency_position' => (string) get_option( 'woocommerce_currency_pos', 'left' ),
			'weight_unit'       => (string) get_option( 'woocommerce_weight_unit', 'kg' ),
			'base_country'      => WC()->countries ? WC()->countries->get_base_country() : '',
		);

		/**
		 * Filters the schema sent to the admin application.
		 *
		 * @param array<string, mixed> $schema Schema.
		 */
		return (array) apply_filters( 'bwpr_admin_schema', $schema );
	}

	/**
	 * Terms of a taxonomy as id/name pairs.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, array{id: int, name: string}>
	 */
	private static function terms( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 500,
			)
		);
		$list  = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( $term instanceof \WP_Term ) {
					$list[] = array(
						'id'   => (int) $term->term_id,
						'name' => wp_strip_all_tags( $term->name ),
					);
				}
			}
		}
		return $list;
	}

	/**
	 * Tax classes, standard first.
	 *
	 * @return array<int, array{slug: string, name: string}>
	 */
	private static function tax_classes(): array {
		$classes = array(
			array(
				'slug' => '',
				'name' => __( 'Standard rate', 'beziworld-payment-rules-for-woocommerce' ),
			),
		);
		foreach ( \WC_Tax::get_tax_classes() as $name ) {
			$classes[] = array(
				'slug' => sanitize_title( $name ),
				'name' => $name,
			);
		}
		return $classes;
	}

	/**
	 * Languages from WPML or Polylang.
	 *
	 * @return array<string, string>
	 */
	private static function languages(): array {
		$languages = array();
		if ( has_filter( 'wpml_active_languages' ) ) {
			foreach ( (array) apply_filters( 'wpml_active_languages', null ) as $code => $language ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API.
				$languages[ strtolower( (string) $code ) ] = is_array( $language ) && isset( $language['native_name'] ) ? (string) $language['native_name'] : (string) $code;
			}
		} elseif ( function_exists( 'pll_languages_list' ) ) {
			$codes = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			$names = (array) pll_languages_list( array( 'fields' => 'name' ) );
			foreach ( $codes as $index => $code ) {
				$languages[ strtolower( (string) $code ) ] = (string) ( $names[ $index ] ?? $code );
			}
		}
		return $languages;
	}

	/**
	 * Associative array as id/title pairs.
	 *
	 * @param array<string, string> $map Map.
	 * @return array<int, array{id: string, title: string}>
	 */
	private static function pairs( array $map ): array {
		$list = array();
		foreach ( $map as $id => $title ) {
			$list[] = array(
				'id'    => (string) $id,
				'title' => $title,
			);
		}
		return $list;
	}

	/**
	 * All shipping zones including "Locations not covered".
	 *
	 * @return array<int, \WC_Shipping_Zone>
	 */
	private static function all_zones(): array {
		$zones = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$zones[] = new \WC_Shipping_Zone( (int) $data['id'] );
		}
		$zones[] = new \WC_Shipping_Zone( 0 );
		return $zones;
	}
}
