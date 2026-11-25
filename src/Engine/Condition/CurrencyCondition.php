<?php
/**
 * Active currency.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Active currency.
 */
final class CurrencyCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'currency';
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
		return '' === $context->currency ? null : array( $context->currency );
	}
}
