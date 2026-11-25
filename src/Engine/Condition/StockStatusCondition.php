<?php
/**
 * Stock status of the products in the cart.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Stock status of the products in the cart.
 */
final class StockStatusCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'stock_status';
	}

	/**
	 * Format of the stored values.
	 */
	public function value_format(): string {
		return 'lower';
	}

	/**
	 * Values of the context.
	 *
	 * @param Context $context Context.
	 * @return array<int, string>|null
	 */
	protected function input( Context $context ): ?array {
		return $context->item_values( 'stock_status' );
	}
}
