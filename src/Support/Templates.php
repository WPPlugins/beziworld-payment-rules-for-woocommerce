<?php
/**
 * Overridable front-end templates.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Loads templates the same way WooCommerce does.
 *
 * A theme overrides a template by copying it from
 * wp-content/plugins/beziworld-payment-rules-for-woocommerce/templates/ to
 * wp-content/themes/your-theme/beziworld-payment-rules/ and editing the copy.
 */
final class Templates {

	/**
	 * Absolute path of a template, theme copy first.
	 *
	 * @param string $name Template path relative to the templates directory.
	 */
	public static function locate( string $name ): string {
		$name = ltrim( str_replace( '..', '', $name ), '/' );

		/**
		 * Filters the theme directory that may contain template overrides.
		 *
		 * @param string $path Directory name inside the theme.
		 */
		$theme_dir = trailingslashit( (string) apply_filters( 'bwpr_template_path', 'beziworld-payment-rules/' ) );
		$found     = locate_template( array( $theme_dir . $name ) );
		if ( '' === $found ) {
			$found = BWPR_DIR . 'templates/' . $name;
		}

		/**
		 * Filters the template file used for rendering.
		 *
		 * @param string $found Absolute path.
		 * @param string $name  Template name.
		 */
		return (string) apply_filters( 'bwpr_locate_template', $found, $name );
	}

	/**
	 * Renders a template with variables.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Variables available in the template as $args.
	 */
	public static function render( string $name, array $args = array() ): void {
		$file = self::locate( $name );
		if ( ! is_readable( $file ) ) {
			return;
		}
		( static function ( string $bwpr_template_file, array $args ): void {
			include $bwpr_template_file;
		} )( $file, $args );
	}
}
