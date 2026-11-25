<?php
/**
 * Coupons applied to the cart.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Coupons applied to the cart; "*" stands for any coupon.
 */
final class CouponCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'coupon';
	}

	/**
	 * Format of the stored values.
	 */
	public function value_format(): string {
		return 'lower';
	}

	/**
	 * Applied coupon codes.
	 *
	 * @param Context $context Context.
	 * @return array<int, string>|null
	 */
	protected function input( Context $context ): ?array {
		return $context->coupons;
	}

	/**
	 * Supports "*" as "any coupon".
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public function matches( array $condition, Context $context ): bool {
		if ( in_array( '*', array_map( 'strval', (array) ( $condition['value'] ?? array() ) ), true ) ) {
			$hit = array() !== $context->coupons;
			return 'not_in' === ( $condition['operator'] ?? 'in' ) ? ! $hit : $hit;
		}
		return parent::matches( $condition, $context );
	}
}
