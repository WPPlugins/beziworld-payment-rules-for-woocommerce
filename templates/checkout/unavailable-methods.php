<?php
/**
 * Payment methods that are not available for this order.
 *
 * Shown below the payment methods of the classic checkout when "Show unavailable
 * payment methods" is switched on, and on the order-pay page also for payment
 * methods a rule shows as unavailable.
 *
 * Override this template by copying it to
 * yourtheme/beziworld-payment-rules/checkout/unavailable-methods.php.
 *
 * @package Beziworld\PaymentRules
 * @version 1.1.0
 *
 * @var array{title: string, methods: array<int, array{id: string, title: string, notice: string}>} $args
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $args['methods'] ) ) {
	return;
}
?>
<div class="bwpr-unavailable" role="note">
	<p class="bwpr-unavailable__title"><?php echo esc_html( $args['title'] ); ?></p>
	<ul class="bwpr-unavailable__list">
		<?php foreach ( $args['methods'] as $bwpr_method ) : ?>
			<li class="bwpr-unavailable__item bwpr-unavailable__item--<?php echo esc_attr( sanitize_html_class( $bwpr_method['id'] ) ); ?>">
				<span class="bwpr-unavailable__name"><?php echo esc_html( $bwpr_method['title'] ); ?></span>
				<?php if ( '' !== $bwpr_method['notice'] ) : ?>
					<span class="bwpr-unavailable__reason"><?php echo esc_html( $bwpr_method['notice'] ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
