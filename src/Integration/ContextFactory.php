<?php
/**
 * Builds evaluation contexts from WooCommerce objects.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Engine\Context;
use Beziworld\PaymentRules\Support\Environment;

defined( 'ABSPATH' ) || exit;

/**
 * The only place that reads the cart, the session and orders.
 *
 * Expensive facts (shipping zones, customer statistics) are loaded only
 * when an enabled rule uses the matching condition.
 */
final class ContextFactory {

	public const SESSION_EXPLICIT = 'bwpr_explicit_gateway';

	/**
	 * Whether the current request pays through an express wallet button.
	 *
	 * Request scoped on purpose: an express attempt must never leave a flag
	 * behind that would waive the fee of a later regular checkout.
	 *
	 * @var bool
	 */
	private static $express = false;

	/**
	 * Marks the current request as an express payment, or not.
	 *
	 * @param bool $express Whether the request comes from an express button.
	 */
	public static function set_express( bool $express ): void {
		self::$express = $express;
	}

	/**
	 * Whether the current request comes from an express button.
	 */
	public static function is_express(): bool {
		return self::$express;
	}

	/**
	 * Context for the current cart, or null when there is no cart.
	 *
	 * @param \WC_Cart|null $cart Cart; defaults to WC()->cart.
	 */
	public static function from_cart( ?\WC_Cart $cart = null ): ?Context {
		$cart    = $cart ? $cart : ( WC()->cart ?? null );
		$session = WC()->session ?? null;
		if ( ! $cart instanceof \WC_Cart || ! $session ) {
			return null;
		}

		$needs_shipping = $cart->needs_shipping();
		$chosen         = (array) $session->get( 'chosen_shipping_methods', array() );
		$packages       = WC()->shipping() ? (array) WC()->shipping()->get_packages() : array();
		$rates          = array();
		$zones          = array();
		$zones_needed   = Decisions::uses_condition( 'shipping_zone' );

		if ( $needs_shipping ) {
			foreach ( $packages as $index => $package ) {
				$choice = isset( $chosen[ $index ] ) ? (string) $chosen[ $index ] : '';
				// A stale choice that is no longer offered for this package counts as unknown.
				$rates[] = ( '' !== $choice && isset( $package['rates'][ $choice ] ) ) ? $choice : null;
				if ( $zones_needed && ! empty( $package['destination']['country'] ) ) {
					$zones[] = \WC_Shipping_Zones::get_zone_matching_package( $package )->get_id();
				}
			}
		}

		$items       = array();
		$tax_classes = array();
		foreach ( $cart->get_cart() as $line ) {
			if ( isset( $line['data'] ) && $line['data'] instanceof \WC_Product ) {
				if ( $line['data']->is_taxable() ) {
					$tax_classes[] = (string) $line['data']->get_tax_class();
				}
				$items[] = self::item( $line['data'], (int) $line['product_id'], (int) ( $line['variation_id'] ?? 0 ), (float) $line['quantity'], (float) ( $line['line_total'] ?? 0 ) );
			}
		}

		$customer = WC()->customer;
		$user_id  = get_current_user_id();

		return self::finish(
			array(
				'type'             => Context::TYPE_CART,
				'shipping_rates'   => $rates,
				'needs_shipping'   => $needs_shipping,
				'zone_ids'         => ( $zones_needed && array() !== $zones ) ? $zones : null,
				'billing_country'  => $customer ? $customer->get_billing_country() : '',
				'shipping_country' => $customer ? $customer->get_shipping_country() : '',
				'amounts'          => array(
					'subtotal'       => (float) $cart->get_subtotal(),
					'subtotal_tax'   => (float) $cart->get_subtotal_tax(),
					'contents_total' => (float) $cart->get_cart_contents_total(),
					'contents_tax'   => (float) $cart->get_cart_contents_tax(),
					'shipping_total' => (float) $cart->get_shipping_total(),
					'shipping_tax'   => (float) $cart->get_shipping_tax(),
				),
				'items'            => $items,
				'weight'           => (float) $cart->get_cart_contents_weight(),
				'coupons'          => $cart->get_applied_coupons(),
				'chosen_gateway'   => self::explicit_gateway(),
				'is_business'      => Business::from_cart(),
				'is_express'       => self::$express,
				'products_tax_class' => self::dominant_tax_class( $tax_classes ),
			),
			$user_id,
			Decisions::uses_condition( 'customer_order_count' ) ? CustomerHistory::order_in_progress() : 0
		);
	}

	/**
	 * Context for an existing order (order-pay page, Store API order payment, placement checks).
	 *
	 * @param \WC_Order   $order   Order.
	 * @param string|null $gateway Gateway to evaluate fees for.
	 * @param bool        $express Whether the payment runs through an express wallet.
	 */
	public static function from_order( \WC_Order $order, ?string $gateway, bool $express = false ): Context {
		$rates = array();
		foreach ( $order->get_shipping_methods() as $shipping ) {
			$method      = (string) $shipping->get_method_id();
			$instance_id = (string) $shipping->get_instance_id();
			$rates[]     = '' !== $instance_id ? $method . ':' . $instance_id : $method;
		}

		$needs_shipping = array() !== $rates;
		$zones          = array();
		if ( $needs_shipping && Decisions::uses_condition( 'shipping_zone' ) && '' !== $order->get_shipping_country() ) {
			$zones[] = \WC_Shipping_Zones::get_zone_matching_package(
				array(
					'destination' => array(
						'country'  => $order->get_shipping_country(),
						'state'    => $order->get_shipping_state(),
						'postcode' => $order->get_shipping_postcode(),
					),
				)
			)->get_id();
		}

		$items        = array();
		$weight       = 0.0;
		$subtotal_tax = 0.0;
		$contents_tax = 0.0;
		$tax_classes  = array();
		foreach ( $order->get_items() as $line ) {
			if ( ! $line instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$subtotal_tax += (float) $line->get_subtotal_tax();
			// Product lines only: the order cart tax would also include the tax of fee lines.
			$contents_tax += (float) $line->get_total_tax();
			if ( 'taxable' === $line->get_tax_status() ) {
				$tax_classes[] = (string) $line->get_tax_class();
			}
			$product = $line->get_product();
			if ( $product instanceof \WC_Product ) {
				$items[] = self::item( $product, (int) $line->get_product_id(), (int) $line->get_variation_id(), (float) $line->get_quantity(), (float) $line->get_total() );
				$weight += (float) $product->get_weight() * (float) $line->get_quantity();
			}
		}

		return self::finish(
			array(
				'type'             => Context::TYPE_ORDER,
				'shipping_rates'   => $rates,
				'needs_shipping'   => $needs_shipping,
				'zone_ids'         => array() !== $zones ? $zones : null,
				'billing_country'  => $order->get_billing_country(),
				'shipping_country' => $needs_shipping ? $order->get_shipping_country() : '',
				'amounts'          => array(
					'subtotal'       => (float) $order->get_subtotal(),
					'subtotal_tax'   => $subtotal_tax,
					'contents_total' => (float) $order->get_subtotal() - (float) $order->get_discount_total(),
					'contents_tax'   => $contents_tax,
					'shipping_total' => (float) $order->get_shipping_total(),
					'shipping_tax'   => (float) $order->get_shipping_tax(),
				),
				'items'            => $items,
				'weight'           => $weight,
				'coupons'          => $order->get_coupon_codes(),
				'chosen_gateway'   => $gateway,
				'is_business'      => Business::from_object( $order ),
				'is_express'       => $express,
				'products_tax_class' => self::dominant_tax_class( $tax_classes ),
			),
			(int) $order->get_customer_id(),
			(int) $order->get_id(),
			$order->get_currency()
		);
	}

	/**
	 * Gateway the customer explicitly chose during checkout, or null.
	 *
	 * The session keeps a default gateway even before the checkout is opened;
	 * fees are only calculated once the checkout itself reported the choice.
	 */
	public static function explicit_gateway(): ?string {
		$session = WC()->session ?? null;
		if ( ! $session ) {
			return null;
		}
		$chosen   = (string) $session->get( 'chosen_payment_method', '' );
		$explicit = (string) $session->get( self::SESSION_EXPLICIT, '' );
		return ( '' !== $chosen && $chosen === $explicit ) ? $chosen : null;
	}

	/**
	 * Records the gateway the customer chose in the checkout.
	 *
	 * @param string $gateway Gateway id; only installed gateways are accepted.
	 */
	public static function remember_gateway( string $gateway ): bool {
		$session = WC()->session ?? null;
		if ( ! $session || '' === $gateway || ! Gateways::exists( $gateway ) ) {
			return false;
		}
		$session->set( 'chosen_payment_method', $gateway );
		$session->set( self::SESSION_EXPLICIT, $gateway );
		return true;
	}

	/**
	 * Tax class for a fee taxed like the products.
	 *
	 * The choice is the one WooCommerce makes for shipping taxed "based on cart
	 * items": the standard class when any product uses it, otherwise the first
	 * class in the order of the tax settings.
	 *
	 * @param array<int, string> $classes Tax classes of the taxable products.
	 * @return string|null Null when no product is taxable.
	 */
	public static function dominant_tax_class( array $classes ): ?string {
		if ( array() === $classes ) {
			return null;
		}
		if ( in_array( '', $classes, true ) ) {
			return '';
		}
		foreach ( \WC_Tax::get_tax_class_slugs() as $slug ) {
			if ( in_array( $slug, $classes, true ) ) {
				return (string) $slug;
			}
		}
		return '';
	}

	/**
	 * Adds customer, currency, language and time facts and builds the context.
	 *
	 * @param array<string, mixed> $data     Collected facts.
	 * @param int                  $user_id  Customer user id, 0 for guests.
	 * @param int                  $order_id Order being placed or paid, 0 when there is none yet.
	 * @param string               $currency Currency of an existing order, empty for the cart.
	 */
	private static function finish( array $data, int $user_id, int $order_id, string $currency = '' ): Context {
		$roles = array();
		if ( $user_id > 0 ) {
			$user  = get_userdata( $user_id );
			$roles = $user instanceof \WP_User ? array_values( $user->roles ) : array();
		}

		$data['logged_in']     = $user_id > 0;
		$data['roles']         = $roles;
		$data['currency']      = '' !== $currency ? $currency : Environment::currency();
		$data['currency_rate'] = '' !== $currency && $currency === Environment::base_currency() ? 1.0 : Environment::currency_rate();
		$data['language']      = Environment::language();
		$data['now']           = Environment::now();
		$data['decimals']      = wc_get_price_decimals();

		if ( $user_id > 0 && Decisions::uses_condition( 'customer_order_count' ) ) {
			$data['order_count'] = CustomerHistory::order_count( $user_id, $order_id );
		}
		if ( $user_id > 0 && Decisions::uses_condition( 'customer_total_spent' ) ) {
			$data['total_spent'] = (float) wc_get_customer_total_spent( $user_id );
		}

		/**
		 * Filters the facts before the evaluation context is built.
		 *
		 * Extensions may add their own facts under "extra".
		 *
		 * @param array<string, mixed> $data    Context facts.
		 * @param int                  $user_id Customer user id.
		 */
		$data = (array) apply_filters( 'bwpr_context_data', $data, $user_id );

		return new Context( $data );
	}

	/**
	 * Facts about one line item.
	 *
	 * @param \WC_Product $product      Product or variation in the line.
	 * @param int         $product_id   Parent product id.
	 * @param int         $variation_id Variation id or 0.
	 * @param float       $quantity     Quantity.
	 * @param float       $line_total   Line total after discounts.
	 * @return array<string, mixed>
	 */
	private static function item( \WC_Product $product, int $product_id, int $variation_id, float $quantity, float $line_total ): array {
		$parent = $variation_id > 0 ? wc_get_product( $product_id ) : $product;
		$parent = $parent instanceof \WC_Product ? $parent : $product;

		$stock = array( (string) $product->get_stock_status() );
		if ( $product->managing_stock() && $product->backorders_allowed() && $product->is_on_backorder( (int) $quantity ) ) {
			$stock[] = 'backordered';
		}

		return array(
			'product_id'     => $product_id,
			'variation_id'   => $variation_id,
			'quantity'       => $quantity,
			'line_total'     => $line_total,
			'categories'     => $parent->get_category_ids(),
			'tags'           => $parent->get_tag_ids(),
			'shipping_class' => array( (int) $product->get_shipping_class_id() ),
			'product_type'   => array_unique( array( (string) $product->get_type(), (string) $parent->get_type() ) ),
			'virtual'        => $product->is_virtual(),
			'downloadable'   => $product->is_downloadable(),
			'stock_status'   => $stock,
		);
	}
}
