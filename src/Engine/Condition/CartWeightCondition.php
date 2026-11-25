<?php
/**
 * Total weight of the cart in the store weight unit.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Total weight of the cart in the store weight unit.
 */
final class CartWeightCondition extends NumberCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'cart_weight';
	}

	/**
	 * Measured value.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	protected function measure( array $condition, Context $context ): ?float {
		unset( $condition );
		return $context->weight;
	}
}
