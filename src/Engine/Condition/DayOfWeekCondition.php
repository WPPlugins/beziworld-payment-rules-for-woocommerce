<?php
/**
 * Day of the week in the store time zone (1 Monday to 7 Sunday).
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Day of the week in the store time zone (1 Monday to 7 Sunday).
 */
final class DayOfWeekCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'day_of_week';
	}

	/**
	 * Format of the stored values.
	 */
	public function value_format(): string {
		return 'int';
	}

	/**
	 * Values of the context.
	 *
	 * @param Context $context Context.
	 * @return array<int, string>|null
	 */
	protected function input( Context $context ): ?array {
		return null === $context->now ? null : array( (string) $context->now['dow'] );
	}
}
