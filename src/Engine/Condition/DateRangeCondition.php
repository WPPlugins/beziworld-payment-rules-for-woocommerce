<?php
/**
 * Date range in the store time zone.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Date range in the store time zone; either end may be left open.
 */
final class DateRangeCondition implements ConditionInterface {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'date_range';
	}

	/**
	 * Kind of the condition.
	 */
	public function kind(): string {
		return 'date';
	}

	/**
	 * Values are Y-m-d dates.
	 */
	public function value_format(): string {
		return 'date';
	}

	/**
	 * Whether today is within the range, both ends included.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		$from = (string) ( $condition['value'] ?? '' );
		$to   = (string) ( $condition['value2'] ?? '' );
		if ( null === $context->now || ( '' === $from && '' === $to ) ) {
			return false;
		}
		$today = (string) $context->now['date'];
		return ( '' === $from || $today >= $from ) && ( '' === $to || $today <= $to );
	}
}
