<?php
/**
 * Payment methods list used by the shortcode, the block and the Elementor widget.
 *
 * Override this template by copying it to
 * yourtheme/beziworld-payment-rules/payment-methods.php.
 *
 * @package Beziworld\PaymentRules
 * @version 1.0.0
 *
 * @var array{title: string, show_descriptions: bool, show_icons: bool, methods: array<int, array{id: string, title: string, description: string, icon: string, available: bool, badge: string, notice: string}>} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bwpr-methods">
	<?php if ( '' !== $args['title'] ) : ?>
		<p class="bwpr-methods__title"><?php echo esc_html( $args['title'] ); ?></p>
	<?php endif; ?>
	<ul class="bwpr-methods__list">
		<?php foreach ( $args['methods'] as $bwpr_method ) : ?>
			<li class="bwpr-methods__item bwpr-methods__item--<?php echo esc_attr( sanitize_html_class( $bwpr_method['id'] ) ); ?><?php echo $bwpr_method['available'] ? '' : ' bwpr-methods__item--unavailable'; ?>">
				<?php if ( $args['show_icons'] && '' !== $bwpr_method['icon'] ) : ?>
					<span class="bwpr-methods__icon"><?php echo wp_kses_post( $bwpr_method['icon'] ); ?></span>
				<?php endif; ?>
				<span class="bwpr-methods__name"><?php echo esc_html( $bwpr_method['title'] ); ?></span>
				<?php if ( '' !== $bwpr_method['badge'] ) : ?>
					<span class="bwpr-badge"><?php echo esc_html( $bwpr_method['badge'] ); ?></span>
				<?php endif; ?>
				<?php if ( $args['show_descriptions'] && '' !== $bwpr_method['description'] ) : ?>
					<span class="bwpr-methods__description"><?php echo esc_html( $bwpr_method['description'] ); ?></span>
				<?php endif; ?>
				<?php if ( ! $bwpr_method['available'] ) : ?>
					<span class="bwpr-methods__reason"><?php echo esc_html( '' !== $bwpr_method['notice'] ? $bwpr_method['notice'] : __( 'Not available for this order', 'beziworld-payment-rules-for-woocommerce' ) ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
