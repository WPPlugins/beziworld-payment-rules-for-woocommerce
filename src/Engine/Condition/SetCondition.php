<?php
/**
 * Base class for conditions comparing a set of values.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * "Is one of" / "is none of" over the values a context provides.
 *
 * With "match any" the condition holds when the context contains at least
 * one listed value; with "match all" it must contain every listed value.
 */
abstract class SetCondition implements ConditionInterface {

	/**
	 * Values of the context, or null when they are unknown.
	 *
	 * @param Context $context Context.
	 * @return array<int, string>|null
	 */
	abstract protected function input( Context $context ): ?array;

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
		return 'id';
	}

	/**
	 * Compares the context values with the listed values.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		$input = $this->input( $context );
		if ( null === $input ) {
			return false;
		}
		$values = array_values( array_map( array( $this, 'normalize' ), array_map( 'strval', (array) ( $condition['value'] ?? array() ) ) ) );
		$input  = array_values( array_map( array( $this, 'normalize' ), $input ) );

		if ( 'all' === ( $condition['match'] ?? 'any' ) ) {
			$hit = array() !== $values && array() === array_diff( $values, $input );
		} else {
			$hit = array() !== array_intersect( $input, $values );
		}

		return 'not_in' === ( $condition['operator'] ?? 'in' ) ? ! $hit : $hit;
	}

	/**
	 * Normalises a value before comparison.
	 *
	 * @param string $value Value.
	 */
	protected function normalize( string $value ): string {
		return 'code' === $this->value_format() ? strtoupper( $value ) : ( 'lower' === $this->value_format() ? strtolower( $value ) : $value );
	}
}
