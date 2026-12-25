<?php
/**
 * Validation and sanitisation of everything the admin can save.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Storage;

use Beziworld\PaymentRules\Compliance\SurchargePolicy;
use Beziworld\PaymentRules\Engine\ActionTypes;
use Beziworld\PaymentRules\Engine\Condition\ConditionRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Turns untrusted input into the stored shape.
 *
 * The REST controller validates the JSON shape first; this class is the
 * second, authoritative pass. It never trusts the admin client: every id is
 * reduced to a safe character set, every amount goes through
 * wc_format_decimal and every text through sanitize_text_field.
 */
final class Sanitizer {

	public const MAX_RULES      = 200;
	public const MAX_GROUPS     = 10;
	public const MAX_CONDITIONS = 20;
	public const MAX_ACTIONS    = 15;
	public const MAX_VALUES     = 500;
	public const MAX_TIERS      = 20;

	public const SET_OPERATORS    = array( 'in', 'not_in' );
	public const NUMBER_OPERATORS = array( 'gte', 'gt', 'lte', 'lt', 'between' );
	public const FEE_MODES        = array( 'fixed', 'percent', 'per_item', 'tiered' );

	/**
	 * Sanitises one rule.
	 *
	 * @param array<string, mixed> $raw Raw rule.
	 * @return array{rule: array<string, mixed>, errors: array<int, string>}
	 */
	public static function rule( array $raw ): array {
		$errors = array();
		$id     = isset( $raw['id'] ) ? self::id( (string) $raw['id'] ) : '';
		if ( '' === $id || 0 === strpos( $id, 'm:' ) ) {
			$id = 'r' . substr( md5( uniqid( '', true ) ), 0, 12 );
		}

		$rule = array(
			'id'       => $id,
			'name'     => self::text( $raw['name'] ?? '', 120 ),
			'enabled'  => ! empty( $raw['enabled'] ),
			'priority' => isset( $raw['priority'] ) ? max( -10000, min( 10000, (int) $raw['priority'] ) ) : 10,
			'stop'     => ! empty( $raw['stop'] ),
			'groups'   => array(),
			'actions'  => array(),
		);

		if ( '' === $rule['name'] ) {
			$rule['name'] = __( 'Untitled rule', 'beziworld-payment-rules-for-woocommerce' );
		}

		$groups = isset( $raw['groups'] ) && is_array( $raw['groups'] ) ? array_slice( array_values( $raw['groups'] ), 0, self::MAX_GROUPS ) : array();
		foreach ( $groups as $group ) {
			$clean = array();
			foreach ( array_slice( array_values( (array) $group ), 0, self::MAX_CONDITIONS ) as $condition ) {
				if ( ! is_array( $condition ) ) {
					continue;
				}
				$sanitized = self::condition( $condition );
				if ( null === $sanitized ) {
					$errors[] = __( 'A condition of an unknown type was removed.', 'beziworld-payment-rules-for-woocommerce' );
					continue;
				}
				$clean[] = $sanitized;
			}
			if ( array() !== $clean ) {
				$rule['groups'][] = $clean;
			}
		}

		$actions = isset( $raw['actions'] ) && is_array( $raw['actions'] ) ? array_slice( array_values( $raw['actions'] ), 0, self::MAX_ACTIONS ) : array();
		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) ) {
				continue;
			}
			$sanitized = self::action( $action, $errors );
			if ( null !== $sanitized ) {
				$rule['actions'][] = $sanitized;
			}
		}

		if ( array() === $rule['actions'] ) {
			$errors[] = __( 'A rule needs at least one action.', 'beziworld-payment-rules-for-woocommerce' );
		}

		/**
		 * Filters a sanitised rule before it is stored.
		 *
		 * @param array<string, mixed> $rule Sanitised rule.
		 * @param array<string, mixed> $raw  Raw input.
		 */
		$rule = (array) apply_filters( 'bwpr_sanitize_rule', $rule, $raw );

		return array(
			'rule'   => $rule,
			'errors' => $errors,
		);
	}

	/**
	 * Sanitises one condition, or returns null for an unknown type.
	 *
	 * @param array<string, mixed> $raw Raw condition.
	 * @return array<string, mixed>|null
	 */
	public static function condition( array $raw ): ?array {
		$type     = isset( $raw['type'] ) ? (string) $raw['type'] : '';
		$instance = ConditionRegistry::get( $type );
		if ( null === $instance ) {
			return null;
		}

		switch ( $instance->kind() ) {
			case 'number':
				$operator  = in_array( $raw['operator'] ?? '', self::NUMBER_OPERATORS, true ) ? (string) $raw['operator'] : 'gte';
				$condition = array(
					'type'     => $type,
					'operator' => $operator,
					'value'    => self::decimal( $raw['value'] ?? '' ),
					'value2'   => 'between' === $operator ? self::decimal( $raw['value2'] ?? '' ) : '',
				);
				if ( 'cart_total' === $type ) {
					$condition['base'] = self::base( $raw['base'] ?? array() );
				}
				break;
			case 'bool':
				$condition = array(
					'type'  => $type,
					'value' => ! empty( $raw['value'] ),
				);
				break;
			case 'time':
				$condition = array(
					'type'   => $type,
					'value'  => self::time( $raw['value'] ?? '' ),
					'value2' => self::time( $raw['value2'] ?? '' ),
				);
				break;
			case 'date':
				$condition = array(
					'type'   => $type,
					'value'  => self::date( $raw['value'] ?? '' ),
					'value2' => self::date( $raw['value2'] ?? '' ),
				);
				break;
			default:
				$values = array();
				foreach ( array_slice( (array) ( $raw['value'] ?? array() ), 0, self::MAX_VALUES ) as $value ) {
					$value = self::format_value( $value, $instance->value_format() );
					if ( '' !== $value ) {
						$values[] = $value;
					}
				}
				$condition = array(
					'type'     => $type,
					'operator' => in_array( $raw['operator'] ?? '', self::SET_OPERATORS, true ) ? (string) $raw['operator'] : 'in',
					'value'    => array_values( array_unique( $values ) ),
					'match'    => 'all' === ( $raw['match'] ?? 'any' ) ? 'all' : 'any',
				);
		}

		/**
		 * Filters a sanitised condition.
		 *
		 * @param array<string, mixed> $condition Sanitised condition.
		 * @param array<string, mixed> $raw       Raw input.
		 */
		return (array) apply_filters( 'bwpr_sanitize_condition', $condition, $raw );
	}

	/**
	 * Sanitises one action, or returns null for an unusable one.
	 *
	 * @param array<string, mixed> $raw    Raw action.
	 * @param array<int, string>   $errors Collected errors.
	 * @return array<string, mixed>|null
	 */
	public static function action( array $raw, array &$errors ): ?array {
		$type  = isset( $raw['type'] ) ? (string) $raw['type'] : '';
		$types = ActionTypes::all();
		if ( ! isset( $types[ $type ] ) ) {
			$errors[] = __( 'An action of an unknown type was removed.', 'beziworld-payment-rules-for-woocommerce' );
			return null;
		}

		if ( null !== $types[ $type ]['sanitize'] ) {
			$custom = call_user_func( $types[ $type ]['sanitize'], $raw );
			return is_array( $custom ) ? array_merge( $custom, array( 'type' => $type ) ) : null;
		}

		$gateways = self::gateway_list( $raw['gateways'] ?? array() );
		if ( array() === $gateways ) {
			$errors[] = __( 'An action without payment methods was removed.', 'beziworld-payment-rules-for-woocommerce' );
			return null;
		}

		$action = array(
			'type'     => $type,
			'gateways' => $gateways,
		);

		switch ( $type ) {
			case 'hide':
			case 'show_only':
			case 'disable':
				$action['notice'] = self::text( $raw['notice'] ?? '', 200 );
				break;

			case 'limit':
				$action['min']    = self::decimal( $raw['min'] ?? '' );
				$action['max']    = self::decimal( $raw['max'] ?? '' );
				$action['base']   = self::base( $raw['base'] ?? array() );
				$action['notice'] = self::text( $raw['notice'] ?? '', 200 );
				if ( '' === $action['min'] && '' === $action['max'] ) {
					$errors[] = __( 'An amount limit needs a minimum or a maximum.', 'beziworld-payment-rules-for-woocommerce' );
					return null;
				}
				if ( '' !== $action['min'] && '' !== $action['max'] && (float) $action['min'] > (float) $action['max'] ) {
					$errors[] = __( 'The minimum of an amount limit is higher than its maximum.', 'beziworld-payment-rules-for-woocommerce' );
					return null;
				}
				break;

			case 'highlight':
				$action['badge'] = self::text( $raw['badge'] ?? '', 40 );
				if ( '' === $action['badge'] ) {
					$action['badge'] = __( 'Recommended', 'beziworld-payment-rules-for-woocommerce' );
				}
				break;

			case 'position':
				$action['position'] = max( 0, min( 100, (int) ( $raw['position'] ?? 0 ) ) );
				break;

			case 'rename':
				$action['title']       = self::text( $raw['title'] ?? '', 80 );
				$action['description'] = self::text( $raw['description'] ?? '', 300 );
				if ( '' === $action['title'] && '' === $action['description'] ) {
					$errors[] = __( 'A rename action needs a title or a description.', 'beziworld-payment-rules-for-woocommerce' );
					return null;
				}
				break;

			case 'fee':
				$action['mode']             = in_array( $raw['mode'] ?? 'fixed', self::FEE_MODES, true ) ? (string) $raw['mode'] : 'fixed';
				$action['amount']           = self::decimal( $raw['amount'] ?? '', true );
				$action['min']              = self::decimal( $raw['min'] ?? '' );
				$action['max']              = self::decimal( $raw['max'] ?? '' );
				$action['base']             = self::base( $raw['base'] ?? array() );
				$action['taxable']          = ! empty( $raw['taxable'] );
				$action['tax_mode']         = 'cart' === ( $raw['tax_mode'] ?? 'class' ) ? 'cart' : 'class';
				$action['tax_class']        = isset( $raw['tax_class'] ) ? sanitize_title( (string) $raw['tax_class'] ) : '';
				$action['label']            = self::text( $raw['label'] ?? '', 80 );
				$action['tiers']            = self::tiers( $raw['tiers'] ?? array() );
				$action['currency_amounts'] = self::currency_amounts( $raw['currency_amounts'] ?? array() );

				if ( 'tiered' === $action['mode'] ) {
					if ( array() === $action['tiers'] ) {
						$errors[] = __( 'A tiered fee needs at least one tier.', 'beziworld-payment-rules-for-woocommerce' );
						return null;
					}
				} elseif ( '' === $action['amount'] || 0.0 === (float) $action['amount'] ) {
					$errors[] = __( 'A fee or discount needs a non-zero amount.', 'beziworld-payment-rules-for-woocommerce' );
					return null;
				}
				// The label of a tiered fee without a text is chosen with the tier, when the fee is charged.
				if ( '' === $action['label'] && 'tiered' !== $action['mode'] ) {
					$action['label'] = (float) $action['amount'] < 0
						? __( 'Payment discount', 'beziworld-payment-rules-for-woocommerce' )
						: __( 'Payment fee', 'beziworld-payment-rules-for-woocommerce' );
				}
				break;
		}

		/**
		 * Filters a sanitised action.
		 *
		 * @param array<string, mixed> $action Sanitised action.
		 * @param array<string, mixed> $raw    Raw input.
		 */
		return (array) apply_filters( 'bwpr_sanitize_action', $action, $raw );
	}

	/**
	 * Sanitises the quick matrix: shipping key => hidden gateway ids.
	 *
	 * @param mixed $raw Raw matrix.
	 * @return array{schema_version: int, cells: array<string, array<int, string>>}
	 */
	public static function matrix( $raw ): array {
		$cells = is_array( $raw ) && isset( $raw['cells'] ) && is_array( $raw['cells'] ) ? $raw['cells'] : array();
		$clean = array();
		foreach ( $cells as $shipping => $gateways ) {
			$key = self::shipping_id( (string) $shipping );
			if ( '' === $key ) {
				continue;
			}
			$list = self::gateway_list( $gateways );
			if ( array() !== $list ) {
				$clean[ $key ] = $list;
			}
		}
		return array(
			'schema_version' => 1,
			'cells'          => $clean,
		);
	}

	/**
	 * Sanitises the settings screen.
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 * @return array<string, mixed>
	 */
	public static function settings( array $raw ): array {
		$defaults = Settings::defaults();

		$types = array();
		foreach ( (array) ( $raw['gateway_types'] ?? array() ) as $gateway => $type ) {
			$gateway = self::id( (string) $gateway );
			if ( '' !== $gateway && in_array( $type, SurchargePolicy::TYPES, true ) ) {
				$types[ $gateway ] = (string) $type;
			}
		}

		$caps = array();
		foreach ( (array) ( $raw['fee_caps'] ?? array() ) as $gateway => $cap ) {
			$gateway = self::id( (string) $gateway );
			$cap     = self::decimal( $cap );
			if ( '' !== $gateway && '' !== $cap ) {
				$caps[ $gateway ] = $cap;
			}
		}

		$restricted = array_values( array_intersect( (array) ( $raw['restricted_types'] ?? $defaults['restricted_types'] ), SurchargePolicy::TYPES ) );

		$fields = array();
		foreach ( (array) ( $raw['vat_fields'] ?? $defaults['vat_fields'] ) as $field ) {
			$field = (string) preg_replace( '/[^A-Za-z0-9_\-\/]/', '', (string) $field );
			if ( '' !== $field ) {
				$fields[] = substr( $field, 0, 100 );
			}
		}

		$names = array();
		foreach ( (array) ( $raw['express_names'] ?? array() ) as $client => $gateway ) {
			$client  = self::id( (string) $client );
			$gateway = self::id( (string) $gateway );
			if ( '' !== $client && '' !== $gateway ) {
				$names[ $client ] = $gateway;
			}
		}

		$settings = array(
			'fallback_gateway'        => self::id( (string) ( $raw['fallback_gateway'] ?? '' ) ),
			'fallback_overrides_deny' => ! empty( $raw['fallback_overrides_deny'] ),
			'no_methods_message'      => self::text( $raw['no_methods_message'] ?? '', 300 ),
			'restriction_enabled'     => ! empty( $raw['restriction_enabled'] ),
			'gateway_types'           => $types,
			'restricted_types'        => $restricted,
			'fee_caps'                => $caps,
			'validate_vat'            => array_key_exists( 'validate_vat', $raw ) ? ! empty( $raw['validate_vat'] ) : $defaults['validate_vat'],
			'vat_fields'              => array_values( array_unique( array_slice( $fields, 0, 20 ) ) ),
			'show_unavailable'        => ! empty( $raw['show_unavailable'] ),
			'unavailable_title'       => self::text( $raw['unavailable_title'] ?? '', 120 ),
			'show_fee_in_title'       => ! empty( $raw['show_fee_in_title'] ),
			'show_block_notes'        => array_key_exists( 'show_block_notes', $raw ) ? ! empty( $raw['show_block_notes'] ) : $defaults['show_block_notes'],
			'express_names'           => $names,
			'debug'                   => ! empty( $raw['debug'] ),
			'keep_data'               => ! empty( $raw['keep_data'] ),
		);

		/**
		 * Filters sanitised settings before they are stored.
		 *
		 * @param array<string, mixed> $settings Sanitised settings.
		 * @param array<string, mixed> $raw      Raw input.
		 */
		return (array) apply_filters( 'bwpr_sanitize_settings', $settings, $raw );
	}

	/**
	 * Amount base options.
	 *
	 * @param mixed $raw Raw options.
	 * @return array{discounts: string, tax: string, shipping: string}
	 */
	public static function base( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'discounts' => 'before' === ( $raw['discounts'] ?? 'after' ) ? 'before' : 'after',
			'tax'       => 'excl' === ( $raw['tax'] ?? 'incl' ) ? 'excl' : 'incl',
			'shipping'  => 'incl' === ( $raw['shipping'] ?? 'excl' ) ? 'incl' : 'excl',
		);
	}

	/**
	 * Tiers of a tiered fee, sorted by threshold.
	 *
	 * @param mixed $raw Raw tiers.
	 * @return array<int, array{from: string, amount: string, mode: string}>
	 */
	public static function tiers( $raw ): array {
		$tiers = array();
		foreach ( array_slice( (array) $raw, 0, self::MAX_TIERS ) as $tier ) {
			if ( ! is_array( $tier ) ) {
				continue;
			}
			$from   = self::decimal( $tier['from'] ?? '0' );
			$amount = self::decimal( $tier['amount'] ?? '', true );
			if ( '' === $amount ) {
				continue;
			}
			$tiers[] = array(
				'from'   => '' === $from ? '0' : $from,
				'amount' => $amount,
				'mode'   => 'percent' === ( $tier['mode'] ?? 'fixed' ) ? 'percent' : 'fixed',
			);
		}
		usort(
			$tiers,
			static function ( array $a, array $b ): int {
				return (float) $a['from'] <=> (float) $b['from'];
			}
		);
		return $tiers;
	}

	/**
	 * Fixed amounts per currency code.
	 *
	 * @param mixed $raw Raw map.
	 * @return array<string, string>
	 */
	public static function currency_amounts( $raw ): array {
		$map = array();
		foreach ( (array) $raw as $code => $amount ) {
			$code   = strtoupper( (string) preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
			$amount = self::decimal( $amount, true );
			if ( 3 === strlen( $code ) && '' !== $amount ) {
				$map[ $code ] = $amount;
			}
		}
		return $map;
	}

	/**
	 * Gateway id list.
	 *
	 * @param mixed $raw Raw list.
	 * @return array<int, string>
	 */
	public static function gateway_list( $raw ): array {
		$list = array();
		foreach ( (array) $raw as $gateway ) {
			$gateway = self::id( (string) $gateway );
			if ( '' !== $gateway ) {
				$list[] = $gateway;
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Formats one set value.
	 *
	 * @param mixed  $value  Raw value.
	 * @param string $format One of id, int, code, lower, shipping, text.
	 */
	public static function format_value( $value, string $format ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		switch ( $format ) {
			case 'int':
				return ctype_digit( $value ) ? (string) absint( $value ) : '';
			case 'code':
				return strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $value ), 0, 10 ) );
			case 'lower':
				return strtolower( substr( (string) preg_replace( '/[^A-Za-z0-9_\-\*\.]/', '', $value ), 0, 100 ) );
			case 'shipping':
				return self::shipping_id( $value );
			case 'text':
				return self::text( $value, 100 );
			default:
				return self::id( $value );
		}
	}

	/**
	 * Identifier with a safe character set.
	 *
	 * @param string $value Raw id.
	 */
	public static function id( string $value ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9_\-:]/', '', $value ), 0, 100 );
	}

	/**
	 * Shipping method type or rate id such as "flat_rate:3".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function shipping_id( $value ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9_\-:]/', '', (string) $value ), 0, 100 );
	}

	/**
	 * Two letter country code.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function country( $value ): string {
		$value = strtoupper( (string) preg_replace( '/[^A-Za-z]/', '', (string) $value ) );
		return 2 === strlen( $value ) ? $value : '';
	}

	/**
	 * Time as H:i, or an empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function time( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $matches ) ) {
			return sprintf( '%02d:%02d', (int) $matches[1], (int) $matches[2] );
		}
		return '';
	}

	/**
	 * Date as Y-m-d, or an empty string.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function date( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches ) && checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Decimal string or empty string.
	 *
	 * @param mixed $value    Raw value.
	 * @param bool  $negative Whether a negative value is allowed.
	 */
	public static function decimal( $value, bool $negative = false ): string {
		if ( is_array( $value ) || null === $value || '' === trim( (string) $value ) ) {
			return '';
		}
		$formatted = (string) wc_format_decimal( str_replace( ',', '.', (string) $value ) );
		if ( '' === $formatted || ! is_numeric( $formatted ) ) {
			return '';
		}
		if ( ! $negative && (float) $formatted < 0 ) {
			return '';
		}
		return $formatted;
	}

	/**
	 * Plain text with a length limit.
	 *
	 * @param mixed $value Raw text.
	 * @param int   $max   Maximum length.
	 */
	public static function text( $value, int $max ): string {
		$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}
}
