<?php
/**
 * Plugin settings.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Storage;

use Beziworld\PaymentRules\Compliance\SurchargePolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the bwpr_settings option.
 */
final class Settings {

	public const OPTION = 'bwpr_settings';

	/**
	 * Settings cached for the request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'fallback_gateway'        => '',
			'fallback_overrides_deny' => false,
			'no_methods_message'      => '',
			'restriction_enabled'     => true,
			'gateway_types'           => array(),
			'restricted_types'        => SurchargePolicy::DEFAULT_RESTRICTED,
			'fee_caps'                => array(),
			'vat_fields'              => array( 'billing_vat', 'billing_nip', 'billing_vat_number', 'billing_tax_id', 'vat_number' ),
			'validate_vat'            => true,
			'show_unavailable'        => false,
			'unavailable_title'       => '',
			'show_fee_in_title'       => false,
			'show_block_notes'        => true,
			'express_names'           => array(),
			'debug'                   => false,
			'keep_data'               => true,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Saves sanitised settings and bumps the revision.
	 *
	 * @param array<string, mixed> $settings Sanitised settings.
	 */
	public static function save( array $settings ): void {
		$merged = array_merge( self::defaults(), $settings );
		update_option( self::OPTION, $merged, false );
		self::$cache = $merged;
		Revision::bump();

		/**
		 * Fires after the settings were saved.
		 *
		 * @param array<string, mixed> $merged Saved settings.
		 */
		do_action( 'bwpr_settings_saved', $merged );
	}

	/**
	 * Gateway types: merchant choices over built-in guesses.
	 *
	 * @param array<int, string> $gateway_ids Known gateway ids.
	 * @return array<string, string>
	 */
	public static function gateway_types( array $gateway_ids ): array {
		$types  = array();
		$stored = (array) self::get( 'gateway_types' );
		foreach ( $gateway_ids as $id ) {
			$types[ $id ] = isset( $stored[ $id ] ) && in_array( $stored[ $id ], SurchargePolicy::TYPES, true )
				? (string) $stored[ $id ]
				: self::guess_type( $id );
		}
		return $types;
	}

	/**
	 * Built-in guess for well-known gateways; empty when unknown.
	 *
	 * @param string $id Gateway id.
	 */
	public static function guess_type( string $id ): string {
		$id    = strtolower( $id );
		$exact = array(
			'cod'                  => 'cod',
			'bacs'                 => 'transfer',
			'cheque'               => 'other',
			'woocommerce_payments' => 'card',
			'stripe'               => 'card',
			'ppcp-gateway'         => 'wallet',
			'paypal'               => 'wallet',
		);
		if ( isset( $exact[ $id ] ) ) {
			return $exact[ $id ];
		}
		if ( false !== strpos( $id, 'blik' ) ) {
			return 'blik';
		}
		foreach ( array( 'przelewy24', 'p24', 'payu', 'tpay', 'paynow', 'autopay', 'bluemedia', 'imoje' ) as $needle ) {
			if ( false !== strpos( $id, $needle ) ) {
				return 'transfer';
			}
		}
		foreach ( array( 'stripe', 'card' ) as $needle ) {
			if ( false !== strpos( $id, $needle ) ) {
				return 'card';
			}
		}
		return '';
	}

	/**
	 * Forgets the request cache, for example after a test changed the option.
	 */
	public static function flush(): void {
		self::$cache = null;
	}
}
