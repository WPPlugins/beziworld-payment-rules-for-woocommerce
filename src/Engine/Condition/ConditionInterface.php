<?php
/**
 * Contract of a rule condition.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * A condition type, registered through the bwpr_condition_types filter.
 *
 * An extension adds a new type, or replaces a built-in one, by returning
 * its class from that filter. The stored condition is a plain array with at
 * least "type"; its other keys depend on the kind:
 *
 * - set:    operator (in|not_in), value (list), match (any|all)
 * - number: operator (gte|gt|lte|lt|between), value, value2, base
 * - bool:   value (true|false)
 * - time:   value (H:i), value2 (H:i)
 * - date:   value (Y-m-d), value2 (Y-m-d)
 */
interface ConditionInterface {

	/**
	 * Unique type key stored in rules.
	 */
	public function type(): string;

	/**
	 * Kind of value: set, number, bool, time or date.
	 */
	public function kind(): string;

	/**
	 * Format of the values of a set condition: id, int, code, lower or text.
	 */
	public function value_format(): string;

	/**
	 * Whether the condition holds. Unknown input must return false.
	 *
	 * @param array<string, mixed> $condition Sanitised condition.
	 * @param Context              $context   Purchase context.
	 */
	public function matches( array $condition, Context $context ): bool;
}
