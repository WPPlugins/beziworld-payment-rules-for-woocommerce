<?php
/**
 * Cart total with a configurable base; never includes fees added by this plugin.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Cart total with a configurable base; never includes fees added by this plugin.
 */
final class CartTotalCondition extends NumberCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'cart_total';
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
		return $context->base_amount( isset( $condition['base'] ) && is_array( $condition['base'] ) ? $condition['base'] : array() );
	}
}
