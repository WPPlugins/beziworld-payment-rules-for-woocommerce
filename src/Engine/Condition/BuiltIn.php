<?php
/**
 * Built-in condition types.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

defined( 'ABSPATH' ) || exit;

/**
 * Type key => class of every condition shipped with the plugin.
 */
final class BuiltIn {

	/**
	 * Built-in condition classes.
	 *
	 * @return array<string, class-string<ConditionInterface>>
	 */
	public static function classes(): array {
		return array(
			'shipping_method'      => ShippingMethodCondition::class,
			'shipping_zone'        => ShippingZoneCondition::class,
			'billing_country'      => BillingCountryCondition::class,
			'shipping_country'     => ShippingCountryCondition::class,
			'needs_shipping'       => NeedsShippingCondition::class,
			'cart_total'           => CartTotalCondition::class,
			'cart_quantity'        => CartQuantityCondition::class,
			'cart_weight'          => CartWeightCondition::class,
			'product'              => ProductCondition::class,
			'product_category'     => ProductCategoryCondition::class,
			'product_tag'          => ProductTagCondition::class,
			'shipping_class'       => ShippingClassCondition::class,
			'product_type'         => ProductTypeCondition::class,
			'stock_status'         => StockStatusCondition::class,
			'coupon'               => CouponCondition::class,
			'customer_logged_in'   => LoggedInCondition::class,
			'customer_role'        => CustomerRoleCondition::class,
			'customer_order_count' => OrderCountCondition::class,
			'customer_total_spent' => TotalSpentCondition::class,
			'is_business'          => BusinessCondition::class,
			'currency'             => CurrencyCondition::class,
			'language'             => LanguageCondition::class,
			'day_of_week'          => DayOfWeekCondition::class,
			'time_of_day'          => TimeOfDayCondition::class,
			'date_range'           => DateRangeCondition::class,
		);
	}
}
