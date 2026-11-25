<?php
/**
 * Admin screen.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Admin;

use Beziworld\PaymentRules\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce > Payment rules, rendered by assets/admin/app.js.
 */
final class AdminPage {

	public const SLUG = 'bwpr-payment-rules';

	/**
	 * Author details shown on the "About the author" tab. Shown only, never sent anywhere.
	 */
	private const ABOUT = array(
		'company'   => 'Beziworld Kamil Ćwiertnia',
		'address'   => 'Mucharz 243, 34-106 Mucharz',
		'ids'       => 'NIP: 9452194786 · Regon: 364457565',
		'email'     => 'biuro@beziworld.eu',
		'site'      => 'https://beziworld.eu/',
		'product'   => 'https://beziworld.eu/projekty/payment-rules',
		'recipient' => 'Beziworld Kamil Ćwiertnia',
		'account'   => '81 1020 1433 0000 1902 0168 0610',
		'iban'      => 'PL81 1020 1433 0000 1902 0168 0610',
		'swift'     => 'BPKOPLPW',
		'title'     => 'Wsparcie Beziworld - Payment Rules',
	);

	/**
	 * Hook suffix of the screen.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Registers the menu entry, assets and the plugins list link.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BWPR_FILE ), array( self::class, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
	}

	/**
	 * "About the author" link in the plugin row on the Plugins screen.
	 *
	 * @param mixed $meta Row meta links.
	 * @param mixed $file Plugin file.
	 * @return mixed
	 */
	public static function row_meta( $meta, $file ) {
		if ( ! is_array( $meta ) || plugin_basename( BWPR_FILE ) !== $file || ! current_user_can( 'manage_woocommerce' ) ) {
			return $meta;
		}
		$meta[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::about_url() ),
			esc_html__( 'About the author', 'beziworld-payment-rules-for-woocommerce' )
		);
		return $meta;
	}

	/**
	 * Address of the "About the author" tab.
	 */
	public static function about_url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG . '&tab=about' );
	}

	/**
	 * Author details for the "About the author" tab.
	 *
	 * @return array<string, string>
	 */
	public static function about(): array {
		return self::ABOUT;
	}

	/**
	 * Adds the submenu under WooCommerce.
	 */
	public static function menu(): void {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'Payment rules', 'beziworld-payment-rules-for-woocommerce' ),
			__( 'Payment rules', 'beziworld-payment-rules-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( self::class, 'render' )
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Settings link in the plugins list.
	 *
	 * @param mixed $links Existing links.
	 * @return mixed
	 */
	public static function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
				esc_html__( 'Settings', 'beziworld-payment-rules-for-woocommerce' )
			)
		);
		return $links;
	}

	/**
	 * Loads the screen assets on the plugin screen only.
	 *
	 * @param mixed $hook Current admin hook suffix.
	 */
	public static function assets( $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}

		wp_enqueue_style( 'bwpr-admin-ui', BWPR_URL . 'assets/admin/beziworld-admin-ui.css', array(), BWPR_VERSION );
		wp_enqueue_style( 'bwpr-admin', BWPR_URL . 'assets/admin/app.css', array( 'bwpr-admin-ui' ), BWPR_VERSION );

		wp_enqueue_script(
			'bwpr-admin',
			BWPR_URL . 'assets/admin/app.js',
			array( 'wp-element', 'wp-api-fetch', 'wp-i18n', 'wp-hooks' ),
			BWPR_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( 'bwpr-admin', 'beziworld-payment-rules-for-woocommerce', BWPR_DIR . 'languages' );

		wp_add_inline_script(
			'bwpr-admin',
			'window.bwprAdmin = ' . wp_json_encode(
				array(
					'restPath' => '/' . Controller::NAMESPACE_ROUTE,
					'version'  => BWPR_VERSION,
					'about'    => self::ABOUT,
					'links'    => array(
						'site'    => 'https://beziworld.eu/',
						'product' => 'https://beziworld.eu/projekty/payment-rules',
						'support' => 'https://beziworld.eu/#kontakt',
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Mount point for the admin application.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage payment rules.', 'beziworld-payment-rules-for-woocommerce' ) );
		}
		echo '<div class="wrap bwpr-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Payment rules', 'beziworld-payment-rules-for-woocommerce' ) . '</h1>';
		echo '<div class="bw-ui" data-bw-theme="dark"><div class="bw-wp-notices"><hr class="wp-header-end"></div><div id="bwpr-app"><p class="bw-loading">' . esc_html__( 'Loading payment rules...', 'beziworld-payment-rules-for-woocommerce' ) . '</p></div></div>';
		echo '<noscript><p>' . esc_html__( 'Payment rules need JavaScript to be enabled in your browser.', 'beziworld-payment-rules-for-woocommerce' ) . '</p></noscript></div>';
	}
}
