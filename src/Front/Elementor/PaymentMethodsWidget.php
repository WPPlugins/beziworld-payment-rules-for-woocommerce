<?php
/**
 * Elementor widget.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Front\Elementor;

use Beziworld\PaymentRules\Front\PaymentMethodsList;

defined( 'ABSPATH' ) || exit;

/**
 * "Payment methods" widget for Elementor.
 *
 * Loaded only after Elementor registered its widgets base class.
 */
final class PaymentMethodsWidget extends \Elementor\Widget_Base {

	/**
	 * Widget name.
	 */
	public function get_name() {
		return 'bwpr_payment_methods';
	}

	/**
	 * Widget title.
	 */
	public function get_title() {
		return __( 'Payment methods', 'beziworld-payment-rules-for-woocommerce' );
	}

	/**
	 * Widget icon.
	 */
	public function get_icon() {
		return 'eicon-cart-medium';
	}

	/**
	 * Widget categories.
	 *
	 * @return array<int, string>
	 */
	public function get_categories() {
		return array( 'woocommerce-elements', 'general' );
	}

	/**
	 * Search keywords.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords() {
		return array( 'payment', 'gateway', 'checkout', 'woocommerce' );
	}

	/**
	 * Widget controls.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'bwpr_content',
			array( 'label' => __( 'Settings', 'beziworld-payment-rules-for-woocommerce' ) )
		);
		$this->add_control(
			'title',
			array(
				'label'   => __( 'Heading', 'beziworld-payment-rules-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Payment methods', 'beziworld-payment-rules-for-woocommerce' ),
			)
		);
		foreach ( array(
			'show_unavailable'  => array( __( 'Show unavailable methods', 'beziworld-payment-rules-for-woocommerce' ), 'yes' ),
			'show_descriptions' => array( __( 'Show descriptions', 'beziworld-payment-rules-for-woocommerce' ), '' ),
			'show_icons'        => array( __( 'Show icons', 'beziworld-payment-rules-for-woocommerce' ), 'yes' ),
		) as $key => $control ) {
			$this->add_control(
				$key,
				array(
					'label'        => $control[0],
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => $control[1],
				)
			);
		}
		$this->end_controls_section();
	}

	/**
	 * Front-end output.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$html     = PaymentMethodsList::render(
			array(
				'title'             => (string) ( $settings['title'] ?? '' ),
				'show_unavailable'  => 'yes' === ( $settings['show_unavailable'] ?? '' ),
				'show_descriptions' => 'yes' === ( $settings['show_descriptions'] ?? '' ),
				'show_icons'        => 'yes' === ( $settings['show_icons'] ?? '' ),
			)
		);
		echo wp_kses_post( $html );
	}
}
