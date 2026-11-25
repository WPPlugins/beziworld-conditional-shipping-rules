<?php
/**
 * Free shipping progress notice in the classic cart, mini cart and checkout.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/front/free-shipping-notice.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type array  $data     Notice data: state, message, percent, bar, button, shop_url, shop_label.
 *     @type string $location cart, mini-cart or checkout.
 * }
 */

defined( 'ABSPATH' ) || exit;

$bwts_data = (array) $args['data'];
?>
<div class="bwts-free-notice bwts-free-notice--<?php echo esc_attr( (string) $bwts_data['state'] ); ?> bwts-free-notice--<?php echo esc_attr( (string) $args['location'] ); ?>" role="status">
	<p class="bwts-free-notice__text"><?php echo esc_html( (string) $bwts_data['message'] ); ?></p>
	<?php if ( ! empty( $bwts_data['bar'] ) ) : ?>
		<div class="bwts-free-notice__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) (int) $bwts_data['percent'] ); ?>">
			<span style="width:<?php echo esc_attr( (string) (int) $bwts_data['percent'] ); ?>%"></span>
		</div>
	<?php endif; ?>
	<?php if ( ! empty( $bwts_data['button'] ) && 'checkout' !== $args['location'] && '' !== (string) $bwts_data['shop_url'] ) : ?>
		<a class="bwts-free-notice__link" href="<?php echo esc_url( (string) $bwts_data['shop_url'] ); ?>"><?php echo esc_html( (string) $bwts_data['shop_label'] ); ?></a>
	<?php endif; ?>
</div>
