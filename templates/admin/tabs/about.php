<?php
/**
 * "About the author" tab.
 *
 * A plain informational screen. It makes no external requests and unlocks
 * nothing; the bank details are shown only for voluntary support.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/tabs/about.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args Template variables; about holds the author details.
 */

defined( 'ABSPATH' ) || exit;

$bwts_about = (array) $args['about'];
$bwts_name  = __( 'Beziworld Conditional Shipping Rules for WooCommerce', 'beziworld-conditional-shipping-rules' );
?>
<p class="bw-card__lead">
	<?php
	/* translators: %s: plugin name. */
	echo esc_html( sprintf( __( '%s is designed, built and maintained by Beziworld, a software studio from Poland.', 'beziworld-conditional-shipping-rules' ), $bwts_name ) );
	?>
</p>
<div class="bwts-about-grid">
	<section class="bw-card">
		<h2 class="bw-card__title"><?php esc_html_e( 'Author', 'beziworld-conditional-shipping-rules' ); ?></h2>
		<address class="bwts-about-address">
			<strong><?php echo esc_html( (string) $bwts_about['company'] ); ?></strong><br>
			<?php echo esc_html( (string) $bwts_about['address'] ); ?><br>
			<?php echo esc_html( (string) $bwts_about['ids'] ); ?><br>
			<a href="<?php echo esc_url( 'mailto:' . $bwts_about['email'] ); ?>"><?php echo esc_html( (string) $bwts_about['email'] ); ?></a>
		</address>
		<p class="bw-row">
			<a class="bw-btn" href="<?php echo esc_url( (string) $bwts_about['site'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Visit beziworld.eu', 'beziworld-conditional-shipping-rules' ); ?></a>
			<a class="bw-btn" href="<?php echo esc_url( (string) $bwts_about['product'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin page', 'beziworld-conditional-shipping-rules' ); ?></a>
		</p>
	</section>
	<section class="bw-card">
		<h2 class="bw-card__title"><?php esc_html_e( 'Support the development', 'beziworld-conditional-shipping-rules' ); ?></h2>
		<p><?php esc_html_e( 'The plugin is free and stays free. If it saves you time, you can support its further development with a voluntary bank transfer. It is entirely optional and does not unlock any features.', 'beziworld-conditional-shipping-rules' ); ?></p>
		<dl class="bwts-about-bank">
			<dt><?php esc_html_e( 'Recipient', 'beziworld-conditional-shipping-rules' ); ?></dt>
			<dd><?php echo esc_html( (string) $bwts_about['recipient'] ); ?></dd>
			<dt><?php esc_html_e( 'Account number', 'beziworld-conditional-shipping-rules' ); ?></dt>
			<dd><code><?php echo esc_html( (string) $bwts_about['account'] ); ?></code> <button type="button" class="bw-btn bw-btn--sm" data-copy="<?php echo esc_attr( str_replace( ' ', '', (string) $bwts_about['account'] ) ); ?>" data-done="<?php esc_attr_e( 'Copied', 'beziworld-conditional-shipping-rules' ); ?>" hidden><?php esc_html_e( 'Copy', 'beziworld-conditional-shipping-rules' ); ?></button></dd>
			<dt><?php esc_html_e( 'IBAN / SWIFT (transfers from abroad)', 'beziworld-conditional-shipping-rules' ); ?></dt>
			<dd><code><?php echo esc_html( (string) $bwts_about['iban'] ); ?></code> &middot; <code><?php echo esc_html( (string) $bwts_about['swift'] ); ?></code></dd>
			<dt><?php esc_html_e( 'Transfer title', 'beziworld-conditional-shipping-rules' ); ?></dt>
			<dd>
				<?php
				/* translators: %s: plugin name. */
				echo esc_html( sprintf( __( 'Support for %s', 'beziworld-conditional-shipping-rules' ), $bwts_name ) );
				?>
			</dd>
		</dl>
		<p class="bwts-muted"><?php esc_html_e( 'Thank you. Every contribution goes into maintenance, compatibility updates and new features.', 'beziworld-conditional-shipping-rules' ); ?></p>
	</section>
</div>
