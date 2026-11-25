<?php
/**
 * Active language reported by WPML or Polylang.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Active language reported by WPML or Polylang.
 */
final class LanguageCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'language';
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
		return null === $context->language ? null : array( $context->language );
	}
}
