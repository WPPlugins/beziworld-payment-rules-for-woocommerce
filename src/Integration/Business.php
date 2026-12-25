<?php
/**
 * Business customer detection.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Compliance\VatNumber;
use Beziworld\PaymentRules\Storage\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A customer counts as a business only when a configured field holds a VAT or tax number.
 *
 * A company name alone is not enough: a consumer who types anything into
 * that field must not start paying surcharges. When the signal is missing
 * the customer is treated as a consumer, which is the safe side.
 */
final class Business {

	public const SESSION_KEY = 'bwpr_business';

	/**
	 * Detects a business from posted checkout fields.
	 *
	 * @param array<string, mixed> $fields Field name => value.
	 */
	public static function from_fields( array $fields ): bool {
		$country = isset( $fields['billing_country'] ) && is_string( $fields['billing_country'] ) ? $fields['billing_country'] : '';
		foreach ( self::field_names() as $name ) {
			if ( isset( $fields[ $name ] ) && is_scalar( $fields[ $name ] ) && self::is_valid( (string) $fields[ $name ], $country, $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the value of a VAT field identifies a business.
	 *
	 * @param string $value   Value of the field.
	 * @param string $country Billing country, empty when unknown.
	 * @param string $field   Field name.
	 */
	public static function is_valid( string $value, string $country, string $field = '' ): bool {
		$value = trim( $value );
		if ( '' === $value ) {
			return false;
		}
		$valid = ! Settings::get( 'validate_vat' ) || VatNumber::is_plausible( $value, $country );

		/**
		 * Filters whether a VAT or tax number identifies a business customer.
		 *
		 * The built-in check covers the format only. Return false for a number
		 * that a register such as VIES does not confirm.
		 *
		 * @param bool   $valid   Result of the format check.
		 * @param string $value   Value of the field.
		 * @param string $country Billing country code, empty when unknown.
		 * @param string $field   Field name.
		 */
		return (bool) apply_filters( 'bwpr_is_valid_vat_number', $valid, $value, $country, $field );
	}

	/**
	 * Detects a business for the cart: classic checkout session first, then customer data.
	 */
	public static function from_cart(): bool {
		$session = WC()->session;
		if ( $session && null !== $session->get( self::SESSION_KEY, null ) ) {
			return (bool) $session->get( self::SESSION_KEY );
		}
		$customer = WC()->customer;
		return $customer instanceof \WC_Customer ? self::from_object( $customer ) : false;
	}

	/**
	 * Detects a business from a customer or an order.
	 *
	 * @param \WC_Data $object Customer or order.
	 */
	public static function from_object( \WC_Data $object ): bool {
		$country = is_callable( array( $object, 'get_billing_country' ) ) ? (string) $object->get_billing_country() : '';
		foreach ( self::field_names() as $name ) {
			if ( self::is_valid( self::read( $object, $name ), $country, $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remembers the decision taken from the classic checkout form.
	 *
	 * @param bool $is_business Whether a VAT field holds a valid number.
	 */
	public static function remember( bool $is_business ): void {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, $is_business );
		}
	}

	/**
	 * Configured field names.
	 *
	 * @return array<int, string>
	 */
	public static function field_names(): array {
		/**
		 * Filters the checkout fields whose value marks the customer as a business.
		 *
		 * @param array<int, string> $fields Field names; block checkout fields use their "namespace/name" id.
		 */
		return (array) apply_filters( 'bwpr_business_fields', (array) Settings::get( 'vat_fields' ) );
	}

	/**
	 * Reads a field from a customer or an order.
	 *
	 * @param \WC_Data $object Object.
	 * @param string   $name   Field name.
	 */
	private static function read( \WC_Data $object, string $name ): string {
		if ( false !== strpos( $name, '/' ) ) {
			return self::read_additional_field( $object, $name );
		}
		$getter = 'get_' . $name;
		if ( is_callable( array( $object, $getter ) ) ) {
			$value = $object->{$getter}();
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return (string) $value;
			}
		}
		foreach ( array( $name, '_' . $name ) as $key ) {
			$value = $object->get_meta( $key, true );
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return (string) $value;
			}
		}
		return '';
	}

	/**
	 * Reads a block checkout additional field.
	 *
	 * @param \WC_Data $object Object.
	 * @param string   $name   Field id.
	 */
	private static function read_additional_field( \WC_Data $object, string $name ): string {
		$class = 'Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFields';
		if ( ! function_exists( 'wc_get_container' ) || ! class_exists( $class ) ) {
			return '';
		}
		try {
			$fields = wc_get_container()->get( $class );
			foreach ( array( 'billing', 'other' ) as $group ) {
				$value = $fields->get_field_from_object( $name, $object, $group );
				if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
					return (string) $value;
				}
			}
		} catch ( \Throwable $e ) {
			return '';
		}
		return '';
	}
}
