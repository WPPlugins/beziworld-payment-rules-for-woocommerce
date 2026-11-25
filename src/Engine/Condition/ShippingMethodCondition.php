<?php
/**
 * Chosen shipping method.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Chosen shipping method, by method type ("flat_rate") or exact rate ("flat_rate:3").
 *
 * With several packages, "match any" holds when one package uses a listed
 * method and "match all" when every package does. A cart that ships nothing
 * uses no method, so "is none of" holds for it. Before the customer chose a
 * method the condition never holds.
 */
final class ShippingMethodCondition implements ConditionInterface {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'shipping_method';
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
		return 'shipping';
	}

	/**
	 * Whether the chosen methods match.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		$values   = array_map( 'strval', (array) ( $condition['value'] ?? array() ) );
		$negative = 'not_in' === ( $condition['operator'] ?? 'in' );

		if ( ! $context->needs_shipping ) {
			return $negative;
		}
		if ( ! $context->shipping_known() ) {
			return false;
		}

		$hits = 0;
		foreach ( $context->shipping_rates as $rate ) {
			if ( in_array( $rate['id'], $values, true ) || in_array( $rate['type'], $values, true ) ) {
				++$hits;
			}
		}
		$positive = 'all' === ( $condition['match'] ?? 'any' ) ? $hits === count( $context->shipping_rates ) : $hits > 0;

		return $negative ? ! $positive : $positive;
	}
}
