<?php
/**
 * Description and delivery time below a table rate in the classic cart and checkout.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/front/rate-details.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type WC_Shipping_Rate $rate          Rate.
 *     @type string           $description   Description (limited HTML).
 *     @type string           $delivery_time Delivery time text.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bwts-rate-details">
	<?php if ( '' !== $args['description'] ) : ?>
		<span class="bwts-rate-details__description"><?php echo wp_kses_post( (string) $args['description'] ); ?></span>
	<?php endif; ?>
	<?php if ( '' !== $args['delivery_time'] ) : ?>
		<span class="bwts-rate-details__time"><?php echo esc_html( (string) $args['delivery_time'] ); ?></span>
	<?php endif; ?>
</div>
