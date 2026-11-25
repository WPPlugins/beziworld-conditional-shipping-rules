<?php
/**
 * Admin screen footer.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/footer.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args Template variables; about holds the author links.
 */

defined( 'ABSPATH' ) || exit;
?>
	</div>
	<footer class="bw-footer">
		<span><?php esc_html_e( 'Beziworld Conditional Shipping Rules for WooCommerce', 'beziworld-conditional-shipping-rules' ); ?></span>
		<a href="<?php echo esc_url( (string) $args['about']['product'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'beziworld-conditional-shipping-rules' ); ?></a>
		<a href="<?php echo esc_url( (string) $args['about']['support'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'beziworld-conditional-shipping-rules' ); ?></a>
		<a href="<?php echo esc_url( (string) $args['about']['site'] ); ?>" target="_blank" rel="noopener noreferrer">beziworld.eu</a>
	</footer>
</div>
<noscript><p><?php esc_html_e( 'The rule editor and the test calculator need JavaScript.', 'beziworld-conditional-shipping-rules' ); ?></p></noscript>
</div>
