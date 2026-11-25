<?php
/**
 * Shipping country; unknown when nothing is shipped.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping country; unknown when nothing is shipped.
 */
final class ShippingCountryCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'shipping_country';
	}

	/**
	 * Format of the stored values.
	 */
	public function value_format(): string {
		return 'code';
	}

	/**
	 * Values of the context.
	 *
	 * @param Context $context Context.
	 * @return array<int, string>|null
	 */
	protected function input( Context $context ): ?array {
		return ( ! $context->needs_shipping || null === $context->shipping_country ) ? null : array( $context->shipping_country );
	}
}
