<?php
/**
 * Total quantity of products in the cart.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Total quantity of products in the cart.
 */
final class CartQuantityCondition extends NumberCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'cart_quantity';
	}

	/**
	 * Measured value.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	protected function measure( array $condition, Context $context ): ?float {
		unset( $condition );
		return (float) $context->quantity();
	}
}
