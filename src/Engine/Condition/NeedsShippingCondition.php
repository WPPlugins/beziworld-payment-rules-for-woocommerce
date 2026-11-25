<?php
/**
 * Whether something in the cart is shipped.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Whether something in the cart is shipped.
 */
final class NeedsShippingCondition implements ConditionInterface {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'needs_shipping';
	}

	/**
	 * Kind of the condition.
	 */
	public function kind(): string {
		return 'bool';
	}

	/**
	 * Values are true or false.
	 */
	public function value_format(): string {
		return 'bool';
	}

	/**
	 * Whether the fact equals the expected value.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		return ( ! empty( $condition['value'] ) ) === $context->needs_shipping;
	}
}
