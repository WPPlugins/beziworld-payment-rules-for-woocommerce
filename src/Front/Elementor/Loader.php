<?php
/**
 * Elementor integration.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Front\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the widget when Elementor is active.
 */
final class Loader {

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'elementor/widgets/register', array( self::class, 'widgets' ) );
	}

	/**
	 * Adds the widget.
	 *
	 * @param mixed $manager Elementor widgets manager.
	 */
	public static function widgets( $manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) || ! is_object( $manager ) || ! method_exists( $manager, 'register' ) ) {
			return;
		}
		$manager->register( new PaymentMethodsWidget() );
	}
}
