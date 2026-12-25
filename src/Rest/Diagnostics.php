<?php
/**
 * Configuration checks.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Rest;

use Beziworld\PaymentRules\Integration\BlocksIntegration;
use Beziworld\PaymentRules\Integration\Gateways;
use Beziworld\PaymentRules\Storage\Matrix;
use Beziworld\PaymentRules\Storage\Rules;
use Beziworld\PaymentRules\Storage\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Finds rules that cannot work as the merchant expects.
 */
final class Diagnostics {

	/**
	 * Gateways known to add express buttons under client names the plugin cannot predict.
	 */
	public const EXPRESS_GATEWAYS = array(
		'ppcp-gateway'             => 'PayPal Payments',
		'square_credit_card'       => 'Square',
		'amazon_payments_advanced' => 'Amazon Pay',
		'klarna_payments'          => 'Klarna',
	);

	/**
	 * Runs every check.
	 *
	 * @return array<int, array{level: string, code: string, message: string, rule: string}>
	 */
	public static function run(): array {
		$issues    = array();
		$installed = Gateways::installed();
		$enabled   = Gateways::enabled();
		$types     = Settings::gateway_types( array_keys( $installed ) );
		$restrict  = (bool) Settings::get( 'restriction_enabled' );
		$blocked   = (array) Settings::get( 'restricted_types' );
		$rates     = self::shipping_rate_ids();

		foreach ( Rules::all() as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			$id   = (string) $rule['id'];
			$name = (string) $rule['name'];

			foreach ( (array) $rule['actions'] as $action ) {
				foreach ( (array) ( $action['gateways'] ?? array() ) as $gateway ) {
					if ( ! isset( $installed[ $gateway ] ) ) {
						/* translators: 1: rule name, 2: payment method id. */
						$issues[] = self::issue( 'error', 'missing_gateway', sprintf( __( 'Rule "%1$s" uses the payment method "%2$s", which is not installed.', 'beziworld-payment-rules-for-woocommerce' ), $name, $gateway ), $id );
					} elseif ( ! isset( $enabled[ $gateway ] ) ) {
						/* translators: 1: rule name, 2: payment method id. */
						$issues[] = self::issue( 'info', 'disabled_gateway', sprintf( __( 'Rule "%1$s" uses the payment method "%2$s", which is disabled in WooCommerce.', 'beziworld-payment-rules-for-woocommerce' ), $name, $gateway ), $id );
					}
					if ( 'fee' === ( $action['type'] ?? '' ) && $restrict && self::charges_fee( $action ) ) {
						$type = $types[ $gateway ] ?? '';
						if ( '' === $type || in_array( $type, $blocked, true ) ) {
							/* translators: 1: rule name, 2: payment method id. */
							$issues[] = self::issue( 'warn', 'restricted_fee', sprintf( __( 'Rule "%1$s" adds a fee for "%2$s", which consumers will not be charged because of the surcharge restriction.', 'beziworld-payment-rules-for-woocommerce' ), $name, $gateway ), $id );
						}
					}
				}
				if ( 'show_only' === ( $action['type'] ?? '' ) && '' === (string) Settings::get( 'fallback_gateway' ) ) {
					/* translators: %s: rule name. */
					$issues[] = self::issue( 'info', 'no_fallback', sprintf( __( 'Rule "%s" shows only some payment methods and no fallback is set. If none of them is available, the customer cannot pay.', 'beziworld-payment-rules-for-woocommerce' ), $name ), $id );
				}
			}

			foreach ( (array) $rule['groups'] as $group ) {
				foreach ( (array) $group as $condition ) {
					if ( 'shipping_method' !== ( $condition['type'] ?? '' ) ) {
						continue;
					}
					foreach ( (array) ( $condition['value'] ?? array() ) as $value ) {
						if ( false !== strpos( (string) $value, ':' ) && ! in_array( (string) $value, $rates, true ) ) {
							/* translators: 1: rule name, 2: shipping rate id. */
							$issues[] = self::issue( 'warn', 'missing_shipping', sprintf( __( 'Rule "%1$s" uses the shipping method "%2$s", which no longer exists.', 'beziworld-payment-rules-for-woocommerce' ), $name, $value ), $id );
						}
					}
				}
			}
		}

		foreach ( Matrix::get()['cells'] as $shipping => $hidden ) {
			if ( array() !== $enabled && array() === array_diff( array_keys( $enabled ), $hidden ) ) {
				/* translators: %s: shipping method. */
				$issues[] = self::issue( 'error', 'matrix_hides_all', sprintf( __( 'The quick matrix hides every payment method for "%s".', 'beziworld-payment-rules-for-woocommerce' ), $shipping ), 'matrix' );
			}
		}

		$mapped = array_merge( BlocksIntegration::EXPRESS_DEFAULTS, (array) Settings::get( 'express_names' ) );
		foreach ( $mapped as $client => $gateway ) {
			if ( ! isset( $installed[ $gateway ] ) && isset( ( (array) Settings::get( 'express_names' ) )[ $client ] ) ) {
				/* translators: 1: express button name, 2: payment method id. */
				$issues[] = self::issue( 'warn', 'express_missing_gateway', sprintf( __( 'The express button "%1$s" is mapped to "%2$s", which is not installed.', 'beziworld-payment-rules-for-woocommerce' ), $client, $gateway ), 'settings' );
			}
		}
		foreach ( self::EXPRESS_GATEWAYS as $gateway => $label ) {
			if ( isset( $enabled[ $gateway ] ) && ! in_array( $gateway, array_values( (array) Settings::get( 'express_names' ) ), true ) ) {
				/* translators: %s: payment plugin name. */
				$issues[] = self::issue( 'warn', 'express_unmapped', sprintf( __( '%s may show express buttons in the block checkout under its own names. Map them to their payment method under Settings > Express buttons, so they follow the same rules.', 'beziworld-payment-rules-for-woocommerce' ), $label ), 'settings' );
			}
		}

		/**
		 * Filters the configuration issues shown in the admin.
		 *
		 * @param array<int, array<string, string>> $issues Issues.
		 */
		return array_values( (array) apply_filters( 'bwpr_diagnostics', $issues ) );
	}

	/**
	 * Whether a fee action can add a fee, and not only a discount.
	 *
	 * @param array<string, mixed> $action Fee action.
	 */
	private static function charges_fee( array $action ): bool {
		if ( 'tiered' !== ( $action['mode'] ?? '' ) ) {
			return (float) ( $action['amount'] ?? 0 ) > 0;
		}
		foreach ( (array) ( $action['tiers'] ?? array() ) as $tier ) {
			if ( (float) ( $tier['amount'] ?? 0 ) > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One issue.
	 *
	 * @param string $level   error, warn or info.
	 * @param string $code    Machine code.
	 * @param string $message Message.
	 * @param string $rule    Rule id or "matrix".
	 * @return array{level: string, code: string, message: string, rule: string}
	 */
	private static function issue( string $level, string $code, string $message, string $rule ): array {
		return array(
			'level'   => $level,
			'code'    => $code,
			'message' => $message,
			'rule'    => $rule,
		);
	}

	/**
	 * Existing shipping rate ids such as "flat_rate:3".
	 *
	 * @return array<int, string>
	 */
	private static function shipping_rate_ids(): array {
		$ids   = array();
		$zones = \WC_Shipping_Zones::get_zones();
		$all   = array();
		foreach ( $zones as $data ) {
			$all[] = new \WC_Shipping_Zone( (int) $data['id'] );
		}
		$all[] = new \WC_Shipping_Zone( 0 );
		foreach ( $all as $zone ) {
			foreach ( $zone->get_shipping_methods( false ) as $method ) {
				$ids[] = $method->id . ':' . $method->get_instance_id();
			}
		}
		return $ids;
	}
}
