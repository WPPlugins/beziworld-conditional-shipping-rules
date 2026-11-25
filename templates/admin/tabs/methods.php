<?php
/**
 * Methods tab: every table rate method of every zone.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/tabs/methods.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type array $instances Instances (MethodRepository::instances()).
 *     @type array $zones     Zone id => name.
 * }
 */

use Beziworld\TableRateShipping\Admin\AdminPage;
use Beziworld\TableRateShipping\Shipping\MethodConfig;
use Beziworld\TableRateShipping\Support\View;

defined( 'ABSPATH' ) || exit;

$bwts_instances = (array) $args['instances'];
$bwts_modes     = MethodConfig::calculations();
?>
<section class="bw-card">
	<div class="bw-card__head">
		<div>
			<span class="bw-eyebrow"><?php esc_html_e( 'Shipping methods', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'Table rate methods in your shipping zones', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<p class="bw-card__lead"><?php esc_html_e( 'Every zone can hold any number of table rate methods, for example a courier and a pallet service. Each method has its own rule table, free shipping threshold and texts for customers.', 'beziworld-conditional-shipping-rules' ); ?></p>
		</div>
	</div>

	<?php if ( empty( $bwts_instances ) ) : ?>
		<div class="bw-empty">
			<p class="bw-empty__title"><?php esc_html_e( 'No table rate methods yet', 'beziworld-conditional-shipping-rules' ); ?></p>
			<p><?php esc_html_e( 'Choose a shipping zone below to add the first method. It starts with example weight rules you can adjust.', 'beziworld-conditional-shipping-rules' ); ?></p>
		</div>
	<?php else : ?>
		<div class="bw-table-wrap">
			<table class="bw-table bwts-methods">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Method', 'beziworld-conditional-shipping-rules' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Zone', 'beziworld-conditional-shipping-rules' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'beziworld-conditional-shipping-rules' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Rules', 'beziworld-conditional-shipping-rules' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Free from', 'beziworld-conditional-shipping-rules' ); ?></th>
						<th scope="col" class="bwts-col-actions"><?php esc_html_e( 'Actions', 'beziworld-conditional-shipping-rules' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $bwts_instances as $bwts_item ) : ?>
					<?php
					$bwts_config = (array) $bwts_item['config'];
					$bwts_id     = (int) $bwts_item['instance_id'];
					?>
					<tr>
						<td>
							<a class="bwts-method-name" href="<?php echo esc_url( AdminPage::url( 'editor', array( 'instance' => $bwts_id ) ) ); ?>"><?php echo esc_html( (string) $bwts_config['title'] ); ?></a>
							<div class="bwts-muted"><?php echo esc_html( (string) ( $bwts_modes[ $bwts_config['calculation'] ] ?? '' ) ); ?> &middot; #<?php echo esc_html( (string) $bwts_id ); ?></div>
						</td>
						<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . (int) $bwts_item['zone_id'] ) ); ?>"><?php echo esc_html( (string) $bwts_item['zone_name'] ); ?></a></td>
						<td><?php echo wp_kses_post( View::badge( $bwts_item['enabled'] ? 'enabled' : 'disabled' ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( count( (array) $bwts_config['rules'] ) ) ); ?></td>
						<td><?php echo '' === (string) $bwts_config['free_threshold'] ? '<span class="bwts-muted">-</span>' : wp_kses_post( wc_price( (float) $bwts_config['free_threshold'] ) ); ?></td>
						<td class="bwts-col-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bwts-row-actions">
								<?php wp_nonce_field( 'bwts_method_action' ); ?>
								<input type="hidden" name="action" value="bwts_method_action">
								<input type="hidden" name="instance_id" value="<?php echo esc_attr( (string) $bwts_id ); ?>">
								<a class="bw-btn bw-btn--sm bw-btn--primary" href="<?php echo esc_url( AdminPage::url( 'editor', array( 'instance' => $bwts_id ) ) ); ?>"><?php echo wp_kses( View::icon( 'edit' ), View::svg_tags() ); ?><?php esc_html_e( 'Edit rules', 'beziworld-conditional-shipping-rules' ); ?></a>
								<button type="submit" class="bw-btn bw-btn--sm bw-btn--icon" name="do" value="duplicate" title="<?php esc_attr_e( 'Duplicate', 'beziworld-conditional-shipping-rules' ); ?>" aria-label="<?php esc_attr_e( 'Duplicate', 'beziworld-conditional-shipping-rules' ); ?>"><?php echo wp_kses( View::icon( 'copy' ), View::svg_tags() ); ?></button>
								<a class="bw-btn bw-btn--sm bw-btn--icon" href="<?php echo esc_url( AdminPage::action_url( 'export', array( 'instances' => $bwts_id ) ) ); ?>" title="<?php esc_attr_e( 'Export (JSON)', 'beziworld-conditional-shipping-rules' ); ?>" aria-label="<?php esc_attr_e( 'Export (JSON)', 'beziworld-conditional-shipping-rules' ); ?>"><?php echo wp_kses( View::icon( 'download' ), View::svg_tags() ); ?></a>
								<?php if ( $bwts_item['enabled'] ) : ?>
									<button type="submit" class="bw-btn bw-btn--sm bw-btn--icon" name="do" value="disable" title="<?php esc_attr_e( 'Disable', 'beziworld-conditional-shipping-rules' ); ?>" aria-label="<?php esc_attr_e( 'Disable', 'beziworld-conditional-shipping-rules' ); ?>"><?php echo wp_kses( View::icon( 'pause' ), View::svg_tags() ); ?></button>
								<?php else : ?>
									<button type="submit" class="bw-btn bw-btn--sm bw-btn--icon" name="do" value="enable" title="<?php esc_attr_e( 'Enable', 'beziworld-conditional-shipping-rules' ); ?>" aria-label="<?php esc_attr_e( 'Enable', 'beziworld-conditional-shipping-rules' ); ?>"><?php echo wp_kses( View::icon( 'play' ), View::svg_tags() ); ?></button>
								<?php endif; ?>
								<button type="submit" class="bw-btn bw-btn--sm bw-btn--icon bw-btn--danger" name="do" value="delete" data-confirm="<?php esc_attr_e( 'Delete this shipping method and its rules?', 'beziworld-conditional-shipping-rules' ); ?>" title="<?php esc_attr_e( 'Delete', 'beziworld-conditional-shipping-rules' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'beziworld-conditional-shipping-rules' ); ?>"><?php echo wp_kses( View::icon( 'trash' ), View::svg_tags() ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<div class="bw-grid bwts-methods-extra">
	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'New method', 'beziworld-conditional-shipping-rules' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Add a table rate method to a zone', 'beziworld-conditional-shipping-rules' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bwts_add_method' ); ?>
			<input type="hidden" name="action" value="bwts_add_method">
			<div class="bw-fields">
				<?php
				View::select( 'zone_id', (array) $args['zones'], '', __( 'Shipping zone', 'beziworld-conditional-shipping-rules' ) );
				View::input( 'title', __( 'Courier', 'beziworld-conditional-shipping-rules' ), __( 'Method title', 'beziworld-conditional-shipping-rules' ) );
				?>
			</div>
			<p class="bwts-gap"><button type="submit" class="bw-btn bw-btn--primary"><?php echo wp_kses( View::icon( 'plus' ), View::svg_tags() ); ?><?php esc_html_e( 'Add method', 'beziworld-conditional-shipping-rules' ); ?></button></p>
		</form>
		<p class="bwts-muted"><?php esc_html_e( 'You can also add "Table rate (Beziworld)" on the WooCommerce shipping zone screen; its settings window links here.', 'beziworld-conditional-shipping-rules' ); ?></p>
	</section>
	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Automation', 'beziworld-conditional-shipping-rules' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'WP-CLI and REST API', 'beziworld-conditional-shipping-rules' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'Manage and test methods from scripts and deployments:', 'beziworld-conditional-shipping-rules' ); ?></p>
		<pre class="bwts-code">wp bwts list
wp bwts simulate &lt;instance&gt; --products=12:2 --country=PL --postcode=30-001
wp bwts export [&lt;instance&gt;...] [--format=csv] [--save]
wp bwts import &lt;file&gt; [--zone=&lt;id&gt;|--replace=&lt;instance&gt;]
wp bwts migrate [--dry-run]
REST: /wp-json/bwts/v1/methods</pre>
	</section>
</div>
