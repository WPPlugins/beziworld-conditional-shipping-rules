<?php
/**
 * Settings tab.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/tabs/settings.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type array $settings Settings.
 * }
 */

use Beziworld\TableRateShipping\Support\View;

defined( 'ABSPATH' ) || exit;

$bwts_s = (array) $args['settings'];
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'bwts_save_settings' ); ?>
	<input type="hidden" name="action" value="bwts_save_settings">
	<input type="hidden" name="bwts_tab" value="settings">
	<div class="bw-grid">
		<section class="bw-card">
			<span class="bw-eyebrow"><?php esc_html_e( 'Debug mode', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'See why each rule matched', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<p class="bw-card__lead"><?php esc_html_e( 'Shows a panel in the cart and checkout (classic and block) with every rule, every condition and the values they looked at. Only users who can manage the rules see it; customers never do. Rates are recalculated on every request while it is on.', 'beziworld-conditional-shipping-rules' ); ?></p>
			<?php View::toggle( 'settings[debug]', $bwts_s['debug'], __( 'Enable debug mode for store managers', 'beziworld-conditional-shipping-rules' ) ); ?>
		</section>
		<section class="bw-card">
			<span class="bw-eyebrow"><?php esc_html_e( 'Storefront', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'Method details and currencies', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<div class="bwts-toggles">
				<?php View::toggle( 'settings[show_details]', $bwts_s['show_details'], __( 'Show description and delivery time below the method in the classic cart and checkout', 'beziworld-conditional-shipping-rules' ) ); ?>
			</div>
			<div class="bw-fields bwts-gap">
				<?php
				View::select(
					'settings[currency]',
					array(
						'auto' => __( 'Convert with the active currency switcher', 'beziworld-conditional-shipping-rules' ),
						'off'  => __( 'Do not convert', 'beziworld-conditional-shipping-rules' ),
					),
					(string) $bwts_s['currency'],
					__( 'Amounts in other currencies', 'beziworld-conditional-shipping-rules' ),
					__( 'Costs and thresholds are entered in the store currency. WPML WooCommerce Multilingual, Aelia, FOX and CURCY are detected; other switchers can use the bwts/currency_rate filter.', 'beziworld-conditional-shipping-rules' )
				);
				?>
			</div>
		</section>
		<section class="bw-card">
			<span class="bw-eyebrow"><?php esc_html_e( 'Data and uninstall', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'When the plugin is deleted', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<p class="bw-card__lead"><?php esc_html_e( 'Switch this off to also remove the table rate methods from the shipping zones and delete their rules and the settings of the plugin.', 'beziworld-conditional-shipping-rules' ); ?></p>
			<?php View::toggle( 'settings[keep_data]', $bwts_s['keep_data'], __( 'Keep methods and rules when the plugin is deleted', 'beziworld-conditional-shipping-rules' ) ); ?>
		</section>
	</div>
	<div class="bw-savebar">
		<button type="submit" class="bw-btn bw-btn--primary"><?php esc_html_e( 'Save settings', 'beziworld-conditional-shipping-rules' ); ?></button>
	</div>
</form>
