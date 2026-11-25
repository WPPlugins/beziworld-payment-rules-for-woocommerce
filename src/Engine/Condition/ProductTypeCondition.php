<?php
/**
 * Product types in the cart, including virtual and downloadable flags.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Product types in the cart, including virtual and downloadable flags.
 */
final class ProductTypeCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'product_type';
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
		return $context->item_values( 'product_type' );
	}
}
