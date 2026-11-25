<?php
/**
 * Shipping classes of the products in the cart.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping classes of the products in the cart.
 */
final class ShippingClassCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'shipping_class';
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
		return $context->item_values( 'shipping_class' );
	}
}
