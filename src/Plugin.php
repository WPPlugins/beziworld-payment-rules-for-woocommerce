<?php
/**
 * Plugin bootstrap.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules;

use Beziworld\PaymentRules\Admin\AdminPage;
use Beziworld\PaymentRules\Cli\Command;
use Beziworld\PaymentRules\Front\Block;
use Beziworld\PaymentRules\Front\Elementor\Loader as ElementorLoader;
use Beziworld\PaymentRules\Front\PaymentMethodsList;
use Beziworld\PaymentRules\Install\Installer;
use Beziworld\PaymentRules\Integration\Blocks;
use Beziworld\PaymentRules\Integration\ClassicCheckout;
use Beziworld\PaymentRules\Integration\CustomerHistory;
use Beziworld\PaymentRules\Integration\FeeApplier;
use Beziworld\PaymentRules\Integration\FeePreview;
use Beziworld\PaymentRules\Integration\GatewayFilter;
use Beziworld\PaymentRules\Integration\GraphQL;
use Beziworld\PaymentRules\Integration\OrderRecorder;
use Beziworld\PaymentRules\Integration\Placement;
use Beziworld\PaymentRules\Integration\Presentation;
use Beziworld\PaymentRules\Integration\UnavailableMethods;
use Beziworld\PaymentRules\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress and WooCommerce.
 */
final class Plugin {

	/**
	 * Boots the plugin once WooCommerce is loaded.
	 */
	public static function boot(): void {
		add_filter( 'lang_dir_for_domain', array( self::class, 'bundled_languages' ), 10, 3 );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_woocommerce_notice' ) );
			return;
		}

		Installer::maybe_upgrade();

		GatewayFilter::register();
		FeeApplier::register();
		OrderRecorder::register();
		Placement::register();
		ClassicCheckout::register();
		Presentation::register();
		FeePreview::register();
		CustomerHistory::register();
		UnavailableMethods::register();
		Blocks::register();
		Controller::register();
		PaymentMethodsList::register();
		Block::register();
		ElementorLoader::register();
		GraphQL::register();
		Command::register();

		if ( is_admin() ) {
			AdminPage::register();
		}
	}

	/**
	 * Uses the translations shipped in languages/ when WordPress has none
	 * for the current locale in wp-content/languages/plugins/.
	 *
	 * @param mixed  $path   Directory WordPress found, or false.
	 * @param string $domain Text domain.
	 * @param string $locale Locale.
	 * @return mixed
	 */
	public static function bundled_languages( $path, $domain, $locale ) {
		if ( 'beziworld-payment-rules-for-woocommerce' !== $domain || ( is_string( $path ) && '' !== $path ) ) {
			return $path;
		}
		$dir = BWPR_DIR . 'languages/';
		return is_readable( $dir . 'beziworld-payment-rules-for-woocommerce-' . $locale . '.mo' ) ? $dir : $path;
	}

	/**
	 * Notice shown when WooCommerce is not active.
	 */
	public static function missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Beziworld - Payment Rules for WooCommerce needs WooCommerce to be installed and active.', 'beziworld-payment-rules-for-woocommerce' )
		);
	}
}
