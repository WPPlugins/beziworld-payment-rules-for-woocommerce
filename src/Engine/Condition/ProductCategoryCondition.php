<?php
/**
 * Product categories in the cart.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Product categories in the cart.
 */
final class ProductCategoryCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'product_category';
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
		return $context->item_values( 'categories' );
	}
}
