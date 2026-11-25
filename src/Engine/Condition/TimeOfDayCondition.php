<?php
/**
 * Time of day in the store time zone.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Time of day in the store time zone; a range may cross midnight (22:00 to 06:00).
 */
final class TimeOfDayCondition implements ConditionInterface {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'time_of_day';
	}

	/**
	 * Kind of the condition.
	 */
	public function kind(): string {
		return 'time';
	}

	/**
	 * Values are H:i times.
	 */
	public function value_format(): string {
		return 'time';
	}

	/**
	 * Whether the current time is within the range, start included, end excluded.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		$from = (string) ( $condition['value'] ?? '' );
		$to   = (string) ( $condition['value2'] ?? '' );
		if ( null === $context->now || '' === $from || '' === $to ) {
			return false;
		}
		$now = (string) $context->now['time'];
		if ( $from <= $to ) {
			return $now >= $from && $now < $to;
		}
		return $now >= $from || $now < $to;
	}
}
