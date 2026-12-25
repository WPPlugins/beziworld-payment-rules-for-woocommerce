<?php
/**
 * Format check of VAT and tax numbers.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Compliance;

defined( 'ABSPATH' ) || exit;

/**
 * Tells a plausible business identifier from any other text.
 *
 * A filled field is not proof of a business: "none", "-" or a phone number
 * would lift the surcharge restriction for a consumer. The check is local: the
 * control digit for Polish numbers and the official structure for numbers with
 * an EU country prefix. It does not tell whether the number is registered.
 */
final class VatNumber {

	/**
	 * Structure of the EU VAT numbers after the country prefix.
	 */
	private const EU_FORMATS = array(
		'AT' => 'U\d{8}',
		'BE' => '[01]\d{9}',
		'BG' => '\d{9,10}',
		'CY' => '\d{8}[A-Z]',
		'CZ' => '\d{8,10}',
		'DE' => '\d{9}',
		'DK' => '\d{8}',
		'EE' => '\d{9}',
		'EL' => '\d{9}',
		'ES' => '[A-Z0-9]\d{7}[A-Z0-9]',
		'FI' => '\d{8}',
		'FR' => '[A-HJ-NP-Z0-9]{2}\d{9}',
		'GR' => '\d{9}',
		'HR' => '\d{11}',
		'HU' => '\d{8}',
		'IE' => '\d[A-Z0-9+*]\d{5}[A-Z]{1,2}',
		'IT' => '\d{11}',
		'LT' => '(?:\d{9}|\d{12})',
		'LU' => '\d{8}',
		'LV' => '\d{11}',
		'MT' => '\d{8}',
		'NL' => '[A-Z0-9+*]{10}\d{2}',
		'PT' => '\d{9}',
		'RO' => '\d{2,10}',
		'SE' => '\d{12}',
		'SI' => '\d{8}',
		'SK' => '\d{10}',
		'XI' => '(?:\d{9}|\d{12}|GD\d{3}|HA\d{3})',
	);

	/**
	 * Whether a value looks like a VAT or tax number.
	 *
	 * @param string $value   Value of the field.
	 * @param string $country Billing country code, empty when unknown.
	 */
	public static function is_plausible( string $value, string $country = '' ): bool {
		$number  = strtoupper( (string) preg_replace( '/[\s.\-\/]+/', '', $value ) );
		$country = strtoupper( $country );

		if ( preg_match( '/^PL(\d{10})$/', $number, $matches ) ) {
			return self::is_nip( $matches[1] );
		}
		$prefix = substr( $number, 0, 2 );
		if ( isset( self::EU_FORMATS[ $prefix ] ) && 1 === preg_match( '/^' . self::EU_FORMATS[ $prefix ] . '$/', substr( $number, 2 ) ) ) {
			return ! self::is_repeated( substr( $number, 2 ) );
		}
		if ( 'PL' === $country || ( '' === $country && 1 === preg_match( '/^\d{10}$/', $number ) ) ) {
			return self::is_nip( $number );
		}

		// National numbers without a prefix differ by country: a run of letters and digits with enough digits in it.
		return 1 === preg_match( '/^[A-Z0-9]{7,20}$/', $number )
			&& strlen( (string) preg_replace( '/\D/', '', $number ) ) >= 6
			&& ! self::is_repeated( $number );
	}

	/**
	 * Control digit of a Polish NIP.
	 *
	 * @param string $number Ten digits.
	 */
	public static function is_nip( string $number ): bool {
		if ( 1 !== preg_match( '/^\d{10}$/', $number ) || self::is_repeated( $number ) ) {
			return false;
		}
		$sum = 0;
		foreach ( array( 6, 5, 7, 2, 3, 4, 5, 6, 7 ) as $index => $weight ) {
			$sum += $weight * (int) $number[ $index ];
		}
		return $sum % 11 === (int) $number[9];
	}

	/**
	 * Whether the value is one character repeated, such as "0000000000".
	 *
	 * @param string $value Value.
	 */
	private static function is_repeated( string $value ): bool {
		return '' !== $value && '' === trim( $value, $value[0] );
	}
}
