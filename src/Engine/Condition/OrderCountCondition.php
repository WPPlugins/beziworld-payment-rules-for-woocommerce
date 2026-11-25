<?php
/**
 * Number of earlier paid orders of the customer.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Number of earlier paid orders of the customer.
 */
final class OrderCountCondition extends NumberCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'customer_order_count';
	}

	/**
	 * Measured value.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	protected function measure( array $condition, Context $context ): ?float {
		unset( $condition );
		return null === $context->order_count ? null : (float) $context->order_count;
	}
}
