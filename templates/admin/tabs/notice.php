<?php
/**
 * Free shipping notice tab.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/tabs/notice.php.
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
	<input type="hidden" name="bwts_tab" value="notice">
	<div class="bw-grid">
		<section class="bw-card">
			<span class="bw-eyebrow"><?php esc_html_e( 'Free shipping notice', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'Where customers see how much is missing', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<p class="bw-card__lead"><?php esc_html_e( 'The notice uses the free shipping thresholds of the table rate methods available for the address of the customer. It is computed from the cart on every update and never stored in the session.', 'beziworld-conditional-shipping-rules' ); ?></p>
			<div class="bwts-toggles">
				<?php
				View::toggle( 'settings[notice_enabled]', $bwts_s['notice_enabled'], __( 'Show the free shipping notice', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'settings[notice_cart]', $bwts_s['notice_cart'], __( 'Cart (classic and block)', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'settings[notice_checkout]', $bwts_s['notice_checkout'], __( 'Checkout (classic and block)', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'settings[notice_minicart]', $bwts_s['notice_minicart'], __( 'Mini cart widget', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'settings[notice_added]', $bwts_s['notice_added'], __( 'Message after adding a product to the cart', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'settings[notice_bar]', $bwts_s['notice_bar'], __( 'Progress bar', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'settings[notice_button]', $bwts_s['notice_button'], __( '"Continue shopping" link', 'beziworld-conditional-shipping-rules' ) );
				?>
			</div>
		</section>
		<section class="bw-card">
			<span class="bw-eyebrow"><?php esc_html_e( 'Texts', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'Your own wording', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<p class="bw-card__lead"><?php esc_html_e( 'Leave empty to use the built-in texts, which follow the language of the store and the customer. Placeholders: {remaining}, {threshold}, {method}.', 'beziworld-conditional-shipping-rules' ); ?></p>
			<div class="bw-fields">
				<?php
				View::input( 'settings[notice_text]', (string) $bwts_s['notice_text'], __( 'While below the threshold', 'beziworld-conditional-shipping-rules' ), '', array( 'wrap' => 'bw-field--wide', 'placeholder' => __( 'Add {remaining} more to get free shipping.', 'beziworld-conditional-shipping-rules' ) ) );
				View::input( 'settings[notice_reached]', (string) $bwts_s['notice_reached'], __( 'When free shipping is reached', 'beziworld-conditional-shipping-rules' ), '', array( 'wrap' => 'bw-field--wide', 'placeholder' => __( 'Your order ships free.', 'beziworld-conditional-shipping-rules' ) ) );
				?>
			</div>
			<div class="bwts-preview" aria-hidden="true">
				<div class="bwts-preview__notice">
					<p>
						<?php
						/* translators: 1: missing amount, 2: shipping method name. */
						echo esc_html( sprintf( __( 'Add %1$s more to your cart to get free shipping with %2$s.', 'beziworld-conditional-shipping-rules' ), \Beziworld\TableRateShipping\Front\FreeShippingNotice::price( 25 ), __( 'Courier', 'beziworld-conditional-shipping-rules' ) ) );
						?>
					</p>
					<div class="bwts-preview__bar"><span style="width:75%"></span></div>
				</div>
			</div>
		</section>
	</div>
	<div class="bw-savebar">
		<button type="submit" class="bw-btn bw-btn--primary"><?php esc_html_e( 'Save settings', 'beziworld-conditional-shipping-rules' ); ?></button>
	</div>
</form>
