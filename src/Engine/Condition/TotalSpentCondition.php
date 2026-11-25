<?php
/**
 * Amount the customer spent in earlier orders.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Amount the customer spent in earlier orders.
 */
final class TotalSpentCondition extends NumberCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'customer_total_spent';
	}

	/**
	 * Thresholds are amounts in the store base currency.
	 */
	protected function is_money(): bool {
		return true;
	}

	/**
	 * Measured value.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	protected function measure( array $condition, Context $context ): ?float {
		unset( $condition );
		return $context->total_spent;
	}
}
