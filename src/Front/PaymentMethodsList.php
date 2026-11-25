<?php
/**
 * Payment methods list for pages, blocks and page builders.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Front;

use Beziworld\PaymentRules\Decisions;
use Beziworld\PaymentRules\Integration\ContextFactory;
use Beziworld\PaymentRules\Integration\Gateways;
use Beziworld\PaymentRules\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Shows which payment methods the current cart can use.
 *
 * The same renderer serves the [bwpr_payment_methods] shortcode, the block
 * and the Elementor widget, so a theme overrides all three by copying
 * templates/payment-methods.php into yourtheme/beziworld-payment-rules/.
 */
final class PaymentMethodsList {

	public const SHORTCODE = 'bwpr_payment_methods';

	/**
	 * Registers the shortcode.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Default attributes.
	 *
	 * @return array{title: string, show_unavailable: bool, show_descriptions: bool, show_icons: bool}
	 */
	public static function defaults(): array {
		return array(
			'title'             => __( 'Payment methods', 'beziworld-payment-rules-for-woocommerce' ),
			'show_unavailable'  => true,
			'show_descriptions' => false,
			'show_icons'        => true,
		);
	}

	/**
	 * Shortcode handler.
	 *
	 * @param mixed $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'title'             => self::defaults()['title'],
				'show_unavailable'  => 'yes',
				'show_descriptions' => 'no',
				'show_icons'        => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return self::render(
			array(
				'title'             => (string) $atts['title'],
				'show_unavailable'  => self::flag( $atts['show_unavailable'] ),
				'show_descriptions' => self::flag( $atts['show_descriptions'] ),
				'show_icons'        => self::flag( $atts['show_icons'] ),
			)
		);
	}

	/**
	 * Renders the list.
	 *
	 * @param array<string, mixed> $options Options, see defaults().
	 */
	public static function render( array $options ): string {
		$options = array_merge( self::defaults(), $options );
		$methods = self::methods( (bool) $options['show_unavailable'] );
		if ( array() === $methods ) {
			return '';
		}

		self::enqueue_styles();

		ob_start();
		Templates::render(
			'payment-methods.php',
			array(
				'title'             => sanitize_text_field( (string) $options['title'] ),
				'show_descriptions' => (bool) $options['show_descriptions'],
				'show_icons'        => (bool) $options['show_icons'],
				'methods'           => $methods,
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Payment methods with their state for the current cart.
	 *
	 * @param bool $with_unavailable Include methods the rules removed.
	 * @return array<int, array{id: string, title: string, description: string, icon: string, available: bool, badge: string, notice: string}>
	 */
	public static function methods( bool $with_unavailable ): array {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}

		$gateways = WC()->payment_gateways()->payment_gateways();
		$enabled  = array_keys( Gateways::enabled() );
		$result   = null;
		$context  = ( WC()->cart instanceof \WC_Cart && ! WC()->cart->is_empty() ) ? ContextFactory::from_cart( WC()->cart ) : null;
		if ( null !== $context && ! Decisions::bypassed() ) {
			$result = Decisions::evaluate( $context, $enabled, false );
		}

		$methods = array();
		foreach ( $enabled as $id ) {
			$gateway   = $gateways[ $id ];
			$available = null === $result || in_array( $id, $result->allowed, true );
			$notice    = '';
			if ( null !== $result && isset( $result->disabled[ $id ] ) ) {
				$available = false;
				$notice    = (string) $result->disabled[ $id ];
			} elseif ( null !== $result && isset( $result->removed[ $id ] ) ) {
				$notice = (string) $result->removed[ $id ]['notice'];
			}
			if ( ! $available && ! $with_unavailable ) {
				continue;
			}
			$title     = null !== $result && isset( $result->titles[ $id ] ) ? $result->titles[ $id ] : (string) $gateway->get_title();
			$methods[] = array(
				'id'          => (string) $id,
				'title'       => wp_strip_all_tags( $title ),
				'description' => wp_strip_all_tags( (string) $gateway->get_description() ),
				'icon'        => (string) $gateway->get_icon(),
				'available'   => $available,
				'badge'       => null !== $result ? (string) ( $result->badges[ $id ] ?? '' ) : '',
				'notice'      => $notice,
			);
		}

		/**
		 * Filters the payment methods shown by the shortcode, block and widget.
		 *
		 * @param array<int, array<string, mixed>> $methods Methods.
		 */
		return (array) apply_filters( 'bwpr_payment_methods_list', $methods );
	}

	/**
	 * Loads the front stylesheet.
	 */
	private static function enqueue_styles(): void {
		/** This filter is documented in src/Integration/UnavailableMethods.php */
		if ( apply_filters( 'bwpr_enqueue_frontend_styles', true ) ) {
			wp_enqueue_style( 'bwpr-checkout', BWPR_URL . 'assets/css/checkout.css', array(), BWPR_VERSION );
		}
	}

	/**
	 * Reads a yes/no attribute.
	 *
	 * @param mixed $value Attribute value.
	 */
	private static function flag( $value ): bool {
		return in_array( strtolower( (string) $value ), array( '1', 'yes', 'true', 'on' ), true );
	}
}
