<?php
/**
 * Access to WooCommerce payment gateways.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;

defined( 'ABSPATH' ) || exit;

/**
 * Gateway lists with and without this plugin's rules applied.
 */
final class Gateways {

	/**
	 * All installed gateways: id => title.
	 *
	 * @return array<string, string>
	 */
	public static function installed(): array {
		$list = array();
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return $list;
		}
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			$list[ (string) $id ] = wp_strip_all_tags( (string) $gateway->get_method_title() );
		}
		return $list;
	}

	/**
	 * Enabled gateways: id => title, in the store's order.
	 *
	 * @return array<string, string>
	 */
	public static function enabled(): array {
		$list = array();
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return $list;
		}
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( 'yes' === $gateway->enabled ) {
				$title                = (string) $gateway->get_title();
				$list[ (string) $id ] = wp_strip_all_tags( '' !== $title ? $title : (string) $gateway->get_method_title() );
			}
		}
		return $list;
	}

	/**
	 * Whether a gateway id is installed.
	 *
	 * @param string $id Gateway id.
	 */
	public static function exists( string $id ): bool {
		return function_exists( 'WC' ) && WC()->payment_gateways() && isset( WC()->payment_gateways()->payment_gateways()[ $id ] );
	}

	/**
	 * Gateways WooCommerce considers available, before this plugin's rules.
	 *
	 * @return array<int, string>
	 */
	public static function raw_available_ids(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}
		return Decisions::without_rules(
			static function (): array {
				return array_map( 'strval', array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) );
			}
		);
	}
}
