<?php
/**
 * Plugin Name:          Beziworld - Payment Rules
 * Plugin URI:           https://beziworld.eu/projekty/payment-rules
 * Description:          Conditional payment methods for WooCommerce: show, hide, limit, sort and add fees or discounts by shipping, country, cart, products and customer. Classic and block checkout.
 * Version:              1.1.0
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Beziworld
 * Author URI:           https://beziworld.eu/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          beziworld-payment-rules-for-woocommerce
 * Domain Path:          /languages
 * WC requires at least: 8.6
 * WC tested up to:      11.4
 *
 * @package Beziworld\PaymentRules
 */

defined( 'ABSPATH' ) || exit;

define( 'BWPR_VERSION', '1.1.0' );
define( 'BWPR_FILE', __FILE__ );
define( 'BWPR_DIR', plugin_dir_path( __FILE__ ) );
define( 'BWPR_URL', plugin_dir_url( __FILE__ ) );

require_once BWPR_DIR . 'src/Support/Autoloader.php';
\Beziworld\PaymentRules\Support\Autoloader::register( 'Beziworld\\PaymentRules\\', BWPR_DIR . 'src/' );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BWPR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BWPR_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( \Beziworld\PaymentRules\Install\Installer::class, 'activate' ) );

add_action( 'plugins_loaded', array( \Beziworld\PaymentRules\Plugin::class, 'boot' ), 20 );
