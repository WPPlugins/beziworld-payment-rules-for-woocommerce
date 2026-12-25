<?php
/**
 * Request classification.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Tells which surface the current request belongs to.
 */
final class Request {

	/**
	 * REST route of the current request, or an empty string.
	 */
	public static function rest_route(): string {
		global $wp;
		if ( function_exists( 'wp_is_serving_rest_request' ) && ! wp_is_serving_rest_request() ) {
			return '';
		}
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return '';
		}
		$route = ( $wp instanceof \WP ) && isset( $wp->query_vars['rest_route'] ) ? (string) $wp->query_vars['rest_route'] : '';
		return '/' . ltrim( $route, '/' );
	}

	/**
	 * Whether this is a REST request outside the Store API.
	 */
	public static function is_foreign_rest(): bool {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}
		return ! self::is_store_api();
	}

	/**
	 * Whether this is a Store API request.
	 */
	public static function is_store_api(): bool {
		return 0 === strpos( self::rest_route(), '/wc/store' );
	}

	/**
	 * Order id of a Store API order-pay request (POST /checkout/{id}), or 0.
	 */
	public static function store_api_order_id(): int {
		if ( preg_match( '#^/wc/store(?:/v\d+)?/checkout/(\d+)#', self::rest_route(), $matches ) ) {
			return (int) $matches[1];
		}
		return 0;
	}

	/**
	 * Header the checkout block bridge adds to Store API requests sent from the checkout page.
	 */
	public const CHECKOUT_HEADER = 'HTTP_X_BWPR_CHECKOUT';

	/**
	 * Classic checkout AJAX endpoints that render or place the checkout.
	 */
	private const CHECKOUT_AJAX = array( 'update_order_review', 'checkout' );

	/**
	 * Whether payment fees may be calculated in this request.
	 *
	 * Allowed: the classic checkout page and its AJAX refresh and placement,
	 * the Store API checkout routes (including order payment), and Store API
	 * cart requests sent by the checkout block (marked by the bridge script, or
	 * the bwpr extension update). The cart page, the cart and mini-cart blocks
	 * and every other surface never show a payment fee, because the customer
	 * has not chosen a payment method there.
	 */
	public static function is_checkout_context(): bool {
		if ( self::is_store_api() ) {
			$route = self::rest_route();
			if ( preg_match( '#^/wc/store(?:/v\d+)?/checkout(?:/\d+)?/?$#', $route ) ) {
				return true;
			}
			if ( preg_match( '#^/wc/store(?:/v\d+)?/cart/extensions/?$#', $route ) ) {
				return true;
			}
			return self::from_checkout_block();
		}
		if ( self::is_checkout_ajax() ) {
			return true;
		}
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		return function_exists( 'is_checkout' ) && is_checkout();
	}

	/**
	 * Whether the request is one of the classic checkout AJAX endpoints.
	 */
	public static function is_checkout_ajax(): bool {
		// Read-only routing information set by WooCommerce for wc-ajax requests.
		$action = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( $_GET['wc-ajax'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $action, self::CHECKOUT_AJAX, true );
	}

	/**
	 * Whether the current page renders the checkout block.
	 *
	 * The classic checkout endpoints and the order-pay page always use the
	 * classic templates, even when the checkout page contains the block.
	 */
	public static function is_block_checkout_page(): bool {
		if ( self::is_checkout_ajax() || wp_doing_ajax() || absint( get_query_var( 'order-pay' ) ) > 0 ) {
			return false;
		}
		$page = (int) get_queried_object_id();
		return has_block( 'woocommerce/checkout', $page > 0 ? $page : (int) wc_get_page_id( 'checkout' ) );
	}

	/**
	 * Whether a Store API request was sent by the checkout block on the checkout page.
	 */
	public static function from_checkout_block(): bool {
		return isset( $_SERVER[ self::CHECKOUT_HEADER ] ) && '1' === sanitize_text_field( wp_unslash( $_SERVER[ self::CHECKOUT_HEADER ] ) );
	}

	/**
	 * Whether the plugin should decide payment methods in this request.
	 *
	 * A positive list: the checkout and order-pay pages, the classic checkout
	 * AJAX endpoints and the Store API. Action Scheduler runs, cron, admin-ajax
	 * requests, other REST routes and the admin never get a decision, so other
	 * plugins listing gateways for their own purposes see them unchanged.
	 */
	public static function is_decision_context(): bool {
		if ( wp_doing_cron() || did_action( 'action_scheduler_before_execute' ) ) {
			return false;
		}
		if ( absint( get_query_var( 'order-pay' ) ) > 0 ) {
			return true;
		}
		if ( self::is_store_api() ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( wp_doing_ajax() ) {
			return self::is_checkout_ajax();
		}
		if ( is_admin() ) {
			return false;
		}
		return function_exists( 'is_checkout' ) && is_checkout();
	}
}
