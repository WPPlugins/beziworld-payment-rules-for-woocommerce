<?php
/**
 * Whether the customer gave a VAT or tax number.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Whether the customer gave a VAT or tax number.
 */
final class BusinessCondition implements ConditionInterface {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'is_business';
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
		return ( ! empty( $condition['value'] ) ) === $context->is_business;
	}
}
