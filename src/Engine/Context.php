<?php
/**
 * Immutable description of the purchase a decision is made for.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the evaluator may look at, gathered once by a context factory.
 *
 * The evaluator never reads WooCommerce globals: the cart, an order or a
 * simulated basket from the admin preview are all reduced to this object.
 * A value that is not known (no address yet, no shipping chosen, a customer
 * statistic that was not loaded) is null, so conditions can tell "unknown"
 * apart from "empty". Extensions may attach their own facts in $extra.
 */
final class Context {

	public const TYPE_CART  = 'cart';
	public const TYPE_ORDER = 'order';

	/**
	 * Context type, one of the TYPE_* constants.
	 *
	 * @var string
	 */
	public $type;

	/**
	 * Chosen shipping rates, one entry per package, null when a package has no valid choice yet.
	 *
	 * @var array<int, array{type: string, id: string}|null>
	 */
	public $shipping_rates = array();

	/**
	 * Whether the purchase needs shipping at all.
	 *
	 * @var bool
	 */
	public $needs_shipping = false;

	/**
	 * Shipping zone ids, one per package, or null when not resolved.
	 *
	 * @var array<int, int>|null
	 */
	public $zone_ids = null;

	/**
	 * Billing country code or null when unknown.
	 *
	 * @var string|null
	 */
	public $billing_country = null;

	/**
	 * Shipping country code or null when unknown.
	 *
	 * @var string|null
	 */
	public $shipping_country = null;

	/**
	 * Monetary components in the active currency, never including fees added by this plugin.
	 *
	 * Keys: subtotal, subtotal_tax, contents_total, contents_tax, shipping_total, shipping_tax.
	 *
	 * @var array<string, float>
	 */
	public $amounts = array();

	/**
	 * Line items: product_id, variation_id, quantity, line_total, categories, tags, shipping_class, product_type, virtual, downloadable, stock_status.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $items = array();

	/**
	 * Tax class shared by the products, used by fees taxed like the products.
	 *
	 * An empty string is the standard class; null means no product is taxable.
	 *
	 * @var string|null
	 */
	public $products_tax_class = '';

	/**
	 * Total weight of the items, in the store weight unit.
	 *
	 * @var float
	 */
	public $weight = 0.0;

	/**
	 * Applied coupon codes, lowercase.
	 *
	 * @var array<int, string>
	 */
	public $coupons = array();

	/**
	 * Whether the customer is logged in.
	 *
	 * @var bool
	 */
	public $logged_in = false;

	/**
	 * Roles of the customer; "guest" for visitors.
	 *
	 * @var array<int, string>
	 */
	public $roles = array();

	/**
	 * Number of earlier orders of the customer, or null when not loaded.
	 *
	 * The order being placed or paid is never included.
	 *
	 * @var int|null
	 */
	public $order_count = null;

	/**
	 * Amount the customer spent so far, or null when not loaded.
	 *
	 * @var float|null
	 */
	public $total_spent = null;

	/**
	 * Payment gateway the customer explicitly selected, or null.
	 *
	 * @var string|null
	 */
	public $chosen_gateway = null;

	/**
	 * Whether the customer is a business (a VAT or tax number was provided).
	 *
	 * @var bool
	 */
	public $is_business = false;

	/**
	 * Whether the payment runs through an express wallet button.
	 *
	 * @var bool
	 */
	public $is_express = false;

	/**
	 * Active currency code.
	 *
	 * @var string
	 */
	public $currency = '';

	/**
	 * Exchange rate from the store base currency to the active currency.
	 *
	 * @var float
	 */
	public $currency_rate = 1.0;

	/**
	 * Active language code, or null when no translation plugin reports one.
	 *
	 * @var string|null
	 */
	public $language = null;

	/**
	 * Local time of the store: dow (1 Monday to 7 Sunday), time (H:i), date (Y-m-d).
	 *
	 * @var array{dow: int, time: string, date: string}|null
	 */
	public $now = null;

	/**
	 * Number of decimals used for money in the store.
	 *
	 * @var int
	 */
	public $decimals = 2;

	/**
	 * Facts added by extensions.
	 *
	 * @var array<string, mixed>
	 */
	public $extra = array();

	/**
	 * Builds the context from a plain array; missing keys get safe defaults.
	 *
	 * @param array<string, mixed> $data Context values.
	 */
	public function __construct( array $data ) {
		$this->type             = isset( $data['type'] ) ? (string) $data['type'] : self::TYPE_CART;
		$this->needs_shipping   = ! empty( $data['needs_shipping'] );
		$this->zone_ids         = isset( $data['zone_ids'] ) && is_array( $data['zone_ids'] ) ? array_map( 'intval', $data['zone_ids'] ) : null;
		$this->billing_country  = self::code( $data['billing_country'] ?? null );
		$this->shipping_country = self::code( $data['shipping_country'] ?? null );
		$this->chosen_gateway   = isset( $data['chosen_gateway'] ) && '' !== (string) $data['chosen_gateway'] ? (string) $data['chosen_gateway'] : null;
		$this->is_business      = ! empty( $data['is_business'] );
		$this->is_express       = ! empty( $data['is_express'] );
		$this->decimals         = isset( $data['decimals'] ) ? max( 0, (int) $data['decimals'] ) : 2;
		$this->weight           = isset( $data['weight'] ) ? (float) $data['weight'] : 0.0;
		$this->logged_in        = ! empty( $data['logged_in'] );
		$this->roles            = isset( $data['roles'] ) ? array_values( array_map( 'strval', (array) $data['roles'] ) ) : array();
		$this->order_count      = isset( $data['order_count'] ) ? (int) $data['order_count'] : null;
		$this->total_spent      = isset( $data['total_spent'] ) ? (float) $data['total_spent'] : null;
		// A missing fact means the standard class; an explicit null means nothing is taxable.
		$this->products_tax_class = array_key_exists( 'products_tax_class', $data ) && ( null === $data['products_tax_class'] || is_string( $data['products_tax_class'] ) ) ? $data['products_tax_class'] : '';

		$this->currency         = isset( $data['currency'] ) ? strtoupper( (string) $data['currency'] ) : '';
		$this->currency_rate    = isset( $data['currency_rate'] ) && (float) $data['currency_rate'] > 0 ? (float) $data['currency_rate'] : 1.0;
		$this->language         = isset( $data['language'] ) && '' !== (string) $data['language'] ? strtolower( (string) $data['language'] ) : null;
		$this->now              = isset( $data['now'] ) && is_array( $data['now'] ) ? $data['now'] : null;
		$this->extra            = isset( $data['extra'] ) && is_array( $data['extra'] ) ? $data['extra'] : array();

		$this->coupons = array();
		foreach ( (array) ( $data['coupons'] ?? array() ) as $code ) {
			$this->coupons[] = strtolower( (string) $code );
		}

		$amounts = isset( $data['amounts'] ) && is_array( $data['amounts'] ) ? $data['amounts'] : array();
		foreach ( array( 'subtotal', 'subtotal_tax', 'contents_total', 'contents_tax', 'shipping_total', 'shipping_tax' ) as $key ) {
			$this->amounts[ $key ] = isset( $amounts[ $key ] ) ? (float) $amounts[ $key ] : 0.0;
		}

		foreach ( (array) ( $data['shipping_rates'] ?? array() ) as $rate ) {
			$this->shipping_rates[] = self::normalize_rate( $rate );
		}

		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) ) {
				$this->items[] = self::normalize_item( $item );
			}
		}
	}

	/**
	 * Turns a rate id such as "flat_rate:3" into its method type and full id.
	 *
	 * Local pickup from the block checkout ("pickup_location:N") is reported
	 * as the "local_pickup" type so one rule covers both checkouts.
	 *
	 * @param mixed $rate Rate id or null.
	 * @return array{type: string, id: string}|null
	 */
	public static function normalize_rate( $rate ): ?array {
		if ( ! is_string( $rate ) || '' === $rate ) {
			return null;
		}
		$parts = explode( ':', $rate, 2 );
		$type  = 'pickup_location' === $parts[0] ? 'local_pickup' : $parts[0];
		return array(
			'type' => $type,
			'id'   => $rate,
		);
	}

	/**
	 * Whether every package that needs shipping has a valid chosen rate.
	 */
	public function shipping_known(): bool {
		if ( ! $this->needs_shipping ) {
			return true;
		}
		if ( array() === $this->shipping_rates ) {
			return false;
		}
		foreach ( $this->shipping_rates as $rate ) {
			if ( null === $rate ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Amount used as the base for conditions, limits and percentage fees.
	 *
	 * @param array<string, string> $options Keys: discounts (before|after), tax (incl|excl), shipping (incl|excl).
	 */
	public function base_amount( array $options ): float {
		$before = isset( $options['discounts'] ) && 'before' === $options['discounts'];
		$tax    = ! isset( $options['tax'] ) || 'incl' === $options['tax'];
		$ship   = isset( $options['shipping'] ) && 'incl' === $options['shipping'];

		$amount = $before ? $this->amounts['subtotal'] : $this->amounts['contents_total'];
		if ( $tax ) {
			$amount += $before ? $this->amounts['subtotal_tax'] : $this->amounts['contents_tax'];
		}
		if ( $ship ) {
			$amount += $this->amounts['shipping_total'];
			if ( $tax ) {
				$amount += $this->amounts['shipping_tax'];
			}
		}
		return $amount;
	}

	/**
	 * Total quantity of the items.
	 */
	public function quantity(): int {
		$total = 0;
		foreach ( $this->items as $item ) {
			$total += (int) $item['quantity'];
		}
		return $total;
	}

	/**
	 * Distinct values of one item attribute across the cart.
	 *
	 * @param string $key Item key: product_id, categories, tags, shipping_class, product_type, stock_status.
	 * @return array<int, string>
	 */
	public function item_values( string $key ): array {
		$values = array();
		foreach ( $this->items as $item ) {
			if ( 'product_id' === $key ) {
				$values[] = (string) $item['product_id'];
				if ( $item['variation_id'] > 0 ) {
					$values[] = (string) $item['variation_id'];
				}
				continue;
			}
			foreach ( (array) ( $item[ $key ] ?? array() ) as $value ) {
				$values[] = (string) $value;
			}
		}
		return array_values( array_unique( $values ) );
	}

	/**
	 * Converts an amount from the store base currency to the active currency.
	 *
	 * @param float $amount Amount in the base currency.
	 */
	public function convert( float $amount ): float {
		return $amount * $this->currency_rate;
	}

	/**
	 * Stable signature of everything a decision depends on.
	 */
	public function signature(): string {
		return md5( (string) serialize( get_object_vars( $this ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hashing only, never unserialised.
	}

	/**
	 * Normalises one line item.
	 *
	 * @param array<string, mixed> $item Raw item.
	 * @return array<string, mixed>
	 */
	private static function normalize_item( array $item ): array {
		$type = isset( $item['product_type'] ) ? (array) $item['product_type'] : array();
		if ( ! empty( $item['virtual'] ) ) {
			$type[] = 'virtual';
		}
		if ( ! empty( $item['downloadable'] ) ) {
			$type[] = 'downloadable';
		}
		return array(
			'product_id'     => isset( $item['product_id'] ) ? (int) $item['product_id'] : 0,
			'variation_id'   => isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0,
			'quantity'       => isset( $item['quantity'] ) ? (float) $item['quantity'] : 0,
			'line_total'     => isset( $item['line_total'] ) ? (float) $item['line_total'] : 0.0,
			'categories'     => array_map( 'strval', (array) ( $item['categories'] ?? array() ) ),
			'tags'           => array_map( 'strval', (array) ( $item['tags'] ?? array() ) ),
			'shipping_class' => array_map( 'strval', (array) ( $item['shipping_class'] ?? array() ) ),
			'product_type'   => array_values( array_unique( array_map( 'strval', $type ) ) ),
			'stock_status'   => array_map( 'strval', (array) ( $item['stock_status'] ?? array() ) ),
		);
	}

	/**
	 * Normalises a code; empty values mean "unknown".
	 *
	 * @param mixed $value Raw value.
	 */
	private static function code( $value ): ?string {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}
		return strtoupper( $value );
	}
}
