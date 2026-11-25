<?php
/**
 * Surcharge restriction for consumer payments.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Compliance;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a positive fee may be charged for a payment method.
 *
 * Several jurisdictions forbid or cap surcharges on consumer payments, most
 * notably for payment cards and credit transfers. The merchant classifies
 * every gateway; a gateway that has not been classified is treated as
 * restricted, so a new gateway can never start charging consumers by
 * accident. Discounts (negative fees) are always allowed, and a business
 * customer identified by a VAT or tax number is not restricted. This is a
 * safety net configured by the merchant, not legal advice.
 */
final class SurchargePolicy {

	public const TYPES = array( 'card', 'transfer', 'blik', 'cod', 'deferred', 'wallet', 'other' );

	/**
	 * Types restricted for consumers when the restriction mode is on.
	 */
	public const DEFAULT_RESTRICTED = array( 'card', 'transfer', 'blik', 'wallet' );

	/**
	 * Restriction settings.
	 *
	 * @var array{enabled: bool, types: array<string, string>, restricted: array<int, string>, caps: array<string, float>}
	 */
	private $settings;

	/**
	 * Creates the policy.
	 *
	 * @param array<string, mixed> $settings Keys: enabled, types (gateway => type), restricted (types), caps (gateway => max amount).
	 */
	public function __construct( array $settings ) {
		$this->settings = array(
			'enabled'    => ! empty( $settings['enabled'] ),
			'types'      => isset( $settings['types'] ) && is_array( $settings['types'] ) ? $settings['types'] : array(),
			'restricted' => isset( $settings['restricted'] ) && is_array( $settings['restricted'] ) ? array_values( $settings['restricted'] ) : self::DEFAULT_RESTRICTED,
			'caps'       => isset( $settings['caps'] ) && is_array( $settings['caps'] ) ? $settings['caps'] : array(),
		);
	}

	/**
	 * Applies the policy to one fee amount.
	 *
	 * The maximum fee of a gateway is set in the store currency, converted
	 * with the rate of the active currency, and limits the sum of all positive
	 * fees for that gateway, not each fee separately.
	 *
	 * @param string $gateway     Gateway id.
	 * @param float  $amount      Proposed amount in the active currency; negative values are discounts.
	 * @param bool   $is_business Whether the customer is a business.
	 * @param float  $rate        Rate from the store currency to the active currency.
	 * @param float  $charged     Positive fees already charged for this gateway in the same order.
	 * @return array{amount: float, reason: string} Reason is empty when the amount passes unchanged.
	 */
	public function apply( string $gateway, float $amount, bool $is_business, float $rate = 1.0, float $charged = 0.0 ): array {
		if ( $amount <= 0.0 ) {
			return array(
				'amount' => $amount,
				'reason' => '',
			);
		}

		if ( $this->settings['enabled'] && ! $is_business ) {
			$type = $this->type_of( $gateway );
			if ( '' === $type ) {
				return array(
					'amount' => 0.0,
					'reason' => 'unclassified',
				);
			}
			if ( in_array( $type, $this->settings['restricted'], true ) ) {
				return array(
					'amount' => 0.0,
					'reason' => 'restricted_type',
				);
			}
		}

		if ( isset( $this->settings['caps'][ $gateway ] ) && '' !== (string) $this->settings['caps'][ $gateway ] ) {
			$cap       = (float) $this->settings['caps'][ $gateway ] * ( $rate > 0 ? $rate : 1.0 );
			$remaining = max( 0.0, $cap - max( 0.0, $charged ) );
			if ( $amount > $remaining ) {
				return array(
					'amount' => $remaining,
					'reason' => 'capped',
				);
			}
		}

		return array(
			'amount' => $amount,
			'reason' => '',
		);
	}

	/**
	 * Merchant classification of a gateway, or an empty string.
	 *
	 * @param string $gateway Gateway id.
	 */
	public function type_of( string $gateway ): string {
		$type = isset( $this->settings['types'][ $gateway ] ) ? (string) $this->settings['types'][ $gateway ] : '';
		return in_array( $type, self::TYPES, true ) ? $type : '';
	}
}
