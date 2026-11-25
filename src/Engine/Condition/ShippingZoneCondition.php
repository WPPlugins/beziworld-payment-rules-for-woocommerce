<?php
/**
 * Shipping zone of the destination.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping zone of the destination; a cart that ships nothing is in no zone.
 */
final class ShippingZoneCondition implements ConditionInterface {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'shipping_zone';
	}

	/**
	 * Kind of the condition.
	 */
	public function kind(): string {
		return 'set';
	}

	/**
	 * Format of the stored values.
	 */
	public function value_format(): string {
		return 'int';
	}

	/**
	 * Whether a package is in a listed zone.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		$negative = 'not_in' === ( $condition['operator'] ?? 'in' );
		if ( ! $context->needs_shipping ) {
			return $negative;
		}
		if ( null === $context->zone_ids || array() === $context->zone_ids ) {
			return false;
		}
		$values = array_map( 'intval', (array) ( $condition['value'] ?? array() ) );
		$hit    = array() !== array_intersect( $context->zone_ids, $values );
		return $negative ? ! $hit : $hit;
	}
}
