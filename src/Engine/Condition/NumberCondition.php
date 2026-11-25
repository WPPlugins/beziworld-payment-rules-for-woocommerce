<?php
/**
 * Base class for numeric conditions.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * At least, more than, at most, less than and between.
 */
abstract class NumberCondition implements ConditionInterface {

	/**
	 * Measured value, or null when unknown.
	 *
	 * @param array<string, mixed> $condition Condition (for options such as the amount base).
	 * @param Context              $context   Context.
	 */
	abstract protected function measure( array $condition, Context $context ): ?float;

	/**
	 * Kind of the condition.
	 */
	public function kind(): string {
		return 'number';
	}

	/**
	 * Values are numbers.
	 */
	public function value_format(): string {
		return 'number';
	}

	/**
	 * Whether the threshold is money in the base currency.
	 */
	protected function is_money(): bool {
		return false;
	}

	/**
	 * Compares the measured value with the thresholds.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		$measured = $this->measure( $condition, $context );
		$value    = isset( $condition['value'] ) && '' !== $condition['value'] ? (float) $condition['value'] : null;
		$value2   = isset( $condition['value2'] ) && '' !== $condition['value2'] ? (float) $condition['value2'] : null;
		if ( null === $measured || null === $value ) {
			return false;
		}
		if ( $this->is_money() ) {
			$value    = round( $context->convert( $value ), $context->decimals );
			$value2   = null === $value2 ? null : round( $context->convert( $value2 ), $context->decimals );
			$measured = round( $measured, $context->decimals );
		}

		switch ( $condition['operator'] ?? 'gte' ) {
			case 'gt':
				return $measured > $value;
			case 'lte':
				return $measured <= $value;
			case 'lt':
				return $measured < $value;
			case 'between':
				return null !== $value2 && $measured >= min( $value, $value2 ) && $measured <= max( $value, $value2 );
			case 'gte':
			default:
				return $measured >= $value;
		}
	}
}
