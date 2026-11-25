<?php
/**
 * Currency, language and store time.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Facts about the request that come from other plugins or the site settings.
 *
 * Amounts in rules are entered in the store base currency. When a currency
 * switcher shows prices in another currency, the rate below converts them;
 * fixed fees may also set an exact amount per currency. Supported switchers:
 * WPML WooCommerce Multilingual, CURCY, Aelia Currency Switcher and WOOCS.
 * Any other switcher can provide the rate through the bwpr_currency_rate filter.
 */
final class Environment {

	/**
	 * Active currency code.
	 */
	public static function currency(): string {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}

	/**
	 * Store base currency code.
	 */
	public static function base_currency(): string {
		return (string) get_option( 'woocommerce_currency', self::currency() );
	}

	/**
	 * Rate from the base currency to the active currency.
	 */
	public static function currency_rate(): float {
		$active = self::currency();
		$base   = self::base_currency();
		$rate   = 1.0;

		if ( '' !== $active && $active !== $base ) {
			$rate = self::detect_rate( $base, $active );
		}

		/**
		 * Filters the rate from the store base currency to the active currency.
		 *
		 * @param float  $rate   Detected rate (1 when unknown).
		 * @param string $base   Base currency.
		 * @param string $active Active currency.
		 */
		$rate = (float) apply_filters( 'bwpr_currency_rate', $rate, $base, $active );

		return $rate > 0 ? $rate : 1.0;
	}

	/**
	 * Active language, or an empty string.
	 */
	public static function language(): string {
		$language = '';
		if ( has_filter( 'wpml_current_language' ) ) {
			$language = (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API.
		} elseif ( function_exists( 'pll_current_language' ) ) {
			$language = (string) pll_current_language();
		}

		/**
		 * Filters the active language code used by the language condition.
		 *
		 * @param string $language Language code or an empty string.
		 */
		return (string) apply_filters( 'bwpr_language', $language );
	}

	/**
	 * Store local time.
	 *
	 * @return array{dow: int, time: string, date: string}
	 */
	public static function now(): array {
		$timestamp = time();
		return array(
			'dow'  => (int) wp_date( 'N', $timestamp ),
			'time' => (string) wp_date( 'H:i', $timestamp ),
			'date' => (string) wp_date( 'Y-m-d', $timestamp ),
		);
	}

	/**
	 * Rate reported by a known currency switcher.
	 *
	 * @param string $base   Base currency.
	 * @param string $active Active currency.
	 */
	private static function detect_rate( string $base, string $active ): float {
		// WPML WooCommerce Multilingual.
		if ( has_filter( 'wcml_raw_price_amount' ) ) {
			$converted = (float) apply_filters( 'wcml_raw_price_amount', 1000, $active ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WCML public API.
			if ( $converted > 0 ) {
				return $converted / 1000;
			}
		}
		// CURCY (WooCommerce Multi Currency).
		if ( function_exists( 'wmc_get_price' ) ) {
			$converted = (float) wmc_get_price( 1000, $active );
			if ( $converted > 0 ) {
				return $converted / 1000;
			}
		}
		// Aelia Currency Switcher.
		if ( has_filter( 'wc_aelia_cs_convert' ) ) {
			$converted = (float) apply_filters( 'wc_aelia_cs_convert', 1000, $base, $active ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Aelia public API.
			if ( $converted > 0 ) {
				return $converted / 1000;
			}
		}
		// WOOCS.
		global $WOOCS; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- WOOCS global name.
		if ( is_object( $WOOCS ) && method_exists( $WOOCS, 'get_currencies' ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
			$currencies = (array) $WOOCS->get_currencies(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
			if ( isset( $currencies[ $active ]['rate'] ) && (float) $currencies[ $active ]['rate'] > 0 ) {
				return (float) $currencies[ $active ]['rate'];
			}
		}
		return 1.0;
	}
}
