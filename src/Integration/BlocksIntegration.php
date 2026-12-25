<?php
/**
 * Checkout block script registration.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Integration;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;
use Beziworld\PaymentRules\Storage\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Loads assets/js/blocks-checkout.js in the cart and checkout blocks.
 */
final class BlocksIntegration implements IntegrationInterface {

	/**
	 * Known express button client names and the gateway they pay through.
	 *
	 * Stripe registers "express_checkout" (and "payment_request" in older
	 * versions), WooPayments "woocommerce_payments_express_checkout". Other
	 * express buttons are mapped in the settings or with the
	 * bwpr_blocks_payment_method_names filter.
	 */
	public const EXPRESS_DEFAULTS = array(
		'express_checkout'                     => 'stripe',
		'payment_request'                      => 'stripe',
		'woocommerce_payments_express_checkout' => 'woocommerce_payments',
	);

	/**
	 * Integration name.
	 */
	public function get_name() {
		return 'bwpr-blocks';
	}

	/**
	 * Registers the script.
	 */
	public function initialize() {
		wp_register_script(
			'bwpr-blocks',
			BWPR_URL . 'assets/js/blocks-checkout.js',
			array( 'wc-blocks-registry', 'wc-blocks-checkout', 'wc-blocks-data-store', 'wc-settings', 'wp-api-fetch', 'wp-data', 'wp-element' ),
			BWPR_VERSION,
			array( 'in_footer' => true )
		);
	}

	/**
	 * Front-end script handles.
	 *
	 * @return array<int, string>
	 */
	public function get_script_handles() {
		return array( 'bwpr-blocks' );
	}

	/**
	 * Editor script handles.
	 *
	 * @return array<int, string>
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Data for the script: client payment method names mapped to gateway ids.
	 *
	 * @return array<string, mixed>
	 */
	public function get_script_data() {
		$names = array();
		foreach ( array_keys( Gateways::installed() ) as $id ) {
			$names[ $id ] = $id;
		}
		foreach ( self::EXPRESS_DEFAULTS as $client => $gateway ) {
			if ( isset( $names[ $gateway ] ) ) {
				$names[ $client ] = $gateway;
			}
		}
		foreach ( (array) Settings::get( 'express_names' ) as $client => $gateway ) {
			$names[ (string) $client ] = (string) $gateway;
		}

		/**
		 * Filters the block payment method names mapped to gateway ids.
		 *
		 * Express buttons often register under their own client name while
		 * paying through a card gateway; map such names to that gateway id so
		 * they follow the same rules.
		 *
		 * @param array<string, string> $names Client name => gateway id.
		 */
		$names = (array) apply_filters( 'bwpr_blocks_payment_method_names', $names );

		return array(
			'namespace' => Blocks::NAMESPACE_KEY,
			'names'     => $names,
			'label'     => __( 'About the payment methods', 'beziworld-payment-rules-for-woocommerce' ),
		);
	}
}
