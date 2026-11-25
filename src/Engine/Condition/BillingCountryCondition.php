<?php
/**
 * Billing country of the customer.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Billing country of the customer.
 */
final class BillingCountryCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'billing_country';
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
		return null === $context->billing_country ? null : array( $context->billing_country );
	}
}
