<?php
/**
 * Admin screen header: kit root, brand, theme toggle, tabs and notices.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/header.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type string     $tab     Current tab.
 *     @type array      $tabs    Tabs: id => label, template.
 *     @type array|null $notice  Notice: type, message.
 *     @type string     $version Plugin version.
 * }
 */

use Beziworld\TableRateShipping\Admin\AdminPage;
use Beziworld\TableRateShipping\Support\View;

defined( 'ABSPATH' ) || exit;

$bwts_notice = $args['notice'];
?>
<div class="wrap bwts-wrap">
<div class="bw-ui bw-ui--wp bwts" data-bw-theme="dark" data-bw-theme-key="bwts-theme">
<?php
wp_print_inline_script_tag( '(function(r){try{var t=window.localStorage.getItem("bwts-theme");if(t==="dark"||t==="light"||t==="auto"){r.setAttribute("data-bw-theme",t);}}catch(e){}}(document.currentScript.parentNode));' );
?>
	<header class="bw-header">
		<div class="bw-header__brand">
			<?php echo wp_kses( View::logo(), View::svg_tags() ); ?>
			<div>
				<p class="bw-header__title"><?php esc_html_e( 'Conditional Shipping Rules', 'beziworld-conditional-shipping-rules' ); ?></p>
				<div class="bw-header__meta"><span class="bw-badge bw-badge--info">v<?php echo esc_html( (string) $args['version'] ); ?></span></div>
			</div>
		</div>
		<div class="bw-header__actions">
			<?php
			printf(
				'<button type="button" class="bw-btn bw-btn--sm bw-btn--tool bw-theme-toggle" data-label="%1$s" data-label-dark="%2$s" data-label-light="%3$s" data-label-auto="%4$s" aria-label="%5$s" title="%5$s"><svg class="bw-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 3v18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="bw-btn__label">%5$s</span></button>',
				/* translators: %s: theme name (Dark, Light or Auto). */
				esc_attr__( 'Theme: %s', 'beziworld-conditional-shipping-rules' ),
				esc_attr__( 'Dark', 'beziworld-conditional-shipping-rules' ),
				esc_attr__( 'Light', 'beziworld-conditional-shipping-rules' ),
				esc_attr__( 'Auto', 'beziworld-conditional-shipping-rules' ),
				/* translators: %s: theme name (Dark, Light or Auto). */
				esc_attr( sprintf( __( 'Theme: %s', 'beziworld-conditional-shipping-rules' ), __( 'Dark', 'beziworld-conditional-shipping-rules' ) ) )
			);
			?>
		</div>
	</header>

	<nav class="bw-tabs" aria-label="<?php esc_attr_e( 'Conditional Shipping Rules sections', 'beziworld-conditional-shipping-rules' ); ?>">
		<?php foreach ( $args['tabs'] as $bwts_id => $bwts_tab ) : ?>
			<?php
			if ( ! empty( $bwts_tab['hidden'] ) ) {
				continue;
			}
			?>
			<a class="bw-tab" href="<?php echo esc_url( AdminPage::url( (string) $bwts_id, 'editor' === $bwts_id && isset( $bwts_tab['instance'] ) ? array( 'instance' => (int) $bwts_tab['instance'] ) : array() ) ); ?>"<?php echo $bwts_id === $args['tab'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( (string) $bwts_tab['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>

	<h1 class="bw-sr-only"><?php echo esc_html( (string) ( $args['tabs'][ $args['tab'] ]['label'] ?? '' ) ); ?></h1>
	<hr class="wp-header-end">
	<?php if ( is_array( $bwts_notice ) ) : ?>
		<div class="bw-notice bw-notice--<?php echo esc_attr( (string) $bwts_notice['type'] ); ?>" role="<?php echo 'error' === $bwts_notice['type'] ? 'alert' : 'status'; ?>">
			<div class="bw-notice__body">
				<p><?php echo esc_html( (string) $bwts_notice['message'] ); ?></p>
				<?php if ( ! empty( $bwts_notice['details'] ) ) : ?>
					<ul class="bwts-notice-details">
						<?php foreach ( (array) $bwts_notice['details'] as $bwts_detail ) : ?>
							<li><?php echo esc_html( (string) $bwts_detail ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
	<div class="bw-body bwts-body bwts-tab-<?php echo esc_attr( (string) $args['tab'] ); ?>">
