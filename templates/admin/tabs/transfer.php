<?php
/**
 * Import and export tab, including the Flexible Shipping migration.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/tabs/transfer.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type array $instances Instances.
 *     @type array $zones     Zone id => name.
 *     @type array $fs        Detected Flexible Shipping methods.
 * }
 */

use Beziworld\TableRateShipping\Admin\AdminPage;
use Beziworld\TableRateShipping\Support\View;

defined( 'ABSPATH' ) || exit;

$bwts_methods = array();
foreach ( (array) $args['instances'] as $bwts_item ) {
	$bwts_methods[ (string) $bwts_item['instance_id'] ] = $bwts_item['config']['title'] . ' (' . $bwts_item['zone_name'] . ')';
}
?>
<div class="bw-grid">
	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Export', 'beziworld-conditional-shipping-rules' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Download methods and rules', 'beziworld-conditional-shipping-rules' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'JSON keeps every setting of the methods with their zones, for backups and moving between stores. CSV holds the rules, one per row, for spreadsheets.', 'beziworld-conditional-shipping-rules' ); ?></p>
		<p class="bw-row">
			<a class="bw-btn bw-btn--primary" href="<?php echo esc_url( AdminPage::action_url( 'export' ) ); ?>"><?php echo wp_kses( View::icon( 'download' ), View::svg_tags() ); ?><?php esc_html_e( 'All methods (JSON)', 'beziworld-conditional-shipping-rules' ); ?></a>
			<a class="bw-btn" href="<?php echo esc_url( AdminPage::action_url( 'export', array( 'format' => 'csv' ) ) ); ?>"><?php echo wp_kses( View::icon( 'download' ), View::svg_tags() ); ?><?php esc_html_e( 'All rules (CSV)', 'beziworld-conditional-shipping-rules' ); ?></a>
		</p>
	</section>

	<section class="bw-card">
		<span class="bw-eyebrow"><?php esc_html_e( 'Import', 'beziworld-conditional-shipping-rules' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Upload or paste a file', 'beziworld-conditional-shipping-rules' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'Accepts the JSON and CSV files of this plugin and the Flexible Shipping formats: the rules table JSON from its Export or Copy button, its method JSON export and its CSV.', 'beziworld-conditional-shipping-rules' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="bwts-import">
			<?php wp_nonce_field( 'bwts_import' ); ?>
			<input type="hidden" name="action" value="bwts_import">
			<div class="bw-fields">
				<div class="bw-field bw-field--wide">
					<span class="bw-field__label"><?php esc_html_e( 'File', 'beziworld-conditional-shipping-rules' ); ?></span>
					<span class="bwts-file">
						<input type="file" id="bwts-file" name="bwts_file" accept=".json,.csv,application/json,text/csv" class="bwts-file__input">
						<label for="bwts-file" class="bw-btn bwts-file__button"><?php echo wp_kses( View::icon( 'list' ), View::svg_tags() ); ?><?php esc_html_e( 'Choose a JSON or CSV file', 'beziworld-conditional-shipping-rules' ); ?></label>
						<span class="bwts-file__name" data-file-name><?php esc_html_e( 'No file chosen', 'beziworld-conditional-shipping-rules' ); ?></span>
					</span>
				</div>
				<?php
				View::textarea( 'bwts_paste', '', __( 'Or paste the content', 'beziworld-conditional-shipping-rules' ), '', array( 'rows' => 4, 'class' => 'bw-mono' ) );
				View::select(
					'target',
					array(
						'zone'     => __( 'Add as new methods to a zone', 'beziworld-conditional-shipping-rules' ),
						'original' => __( 'Add to the zones named in the export', 'beziworld-conditional-shipping-rules' ),
						'replace'  => __( 'Replace the settings of an existing method', 'beziworld-conditional-shipping-rules' ),
					),
					'zone',
					__( 'Import as', 'beziworld-conditional-shipping-rules' )
				);
				View::select( 'zone_id', (array) $args['zones'], '', __( 'Zone', 'beziworld-conditional-shipping-rules' ), '', array( 'show' => 'target=zone' ) );
				if ( $bwts_methods ) {
					View::select( 'instance_id', $bwts_methods, '', __( 'Method', 'beziworld-conditional-shipping-rules' ), '', array( 'show' => 'target=replace' ) );
				}
				?>
			</div>
			<div class="bwts-toggles bwts-gap">
				<?php View::toggle( 'enabled', false, __( 'Enable new methods right away', 'beziworld-conditional-shipping-rules' ) ); ?>
			</div>
			<p class="bwts-gap"><button type="submit" class="bw-btn bw-btn--primary"><?php echo wp_kses( View::icon( 'upload' ), View::svg_tags() ); ?><?php esc_html_e( 'Import', 'beziworld-conditional-shipping-rules' ); ?></button></p>
		</form>
	</section>
</div>

<section class="bw-card">
	<span class="bw-eyebrow"><?php esc_html_e( 'Migration', 'beziworld-conditional-shipping-rules' ); ?></span>
	<h2 class="bw-card__title"><?php esc_html_e( 'Move from Flexible Shipping', 'beziworld-conditional-shipping-rules' ); ?></h2>
	<p class="bw-card__lead"><?php esc_html_e( 'Copies Flexible Shipping methods of your zones, with their rules, free shipping threshold and limits, into table rate methods in the same zones. Flexible Shipping does not need to be active. The copies start disabled, so you can compare both in the cart before switching; nothing in Flexible Shipping is changed.', 'beziworld-conditional-shipping-rules' ); ?></p>
	<?php if ( empty( $args['fs'] ) ) : ?>
		<div class="bw-empty">
			<p class="bw-empty__title"><?php esc_html_e( 'No Flexible Shipping methods found', 'beziworld-conditional-shipping-rules' ); ?></p>
			<p><?php esc_html_e( 'If your rules are in another store, export them there with the Export button of the Flexible Shipping rules table and import the file above.', 'beziworld-conditional-shipping-rules' ); ?></p>
		</div>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'bwts_migrate' ); ?>
			<input type="hidden" name="action" value="bwts_migrate">
			<div class="bw-table-wrap">
				<table class="bw-table">
					<thead>
						<tr>
							<th scope="col"><span class="bw-sr-only"><?php esc_html_e( 'Copy', 'beziworld-conditional-shipping-rules' ); ?></span></th>
							<th scope="col"><?php esc_html_e( 'Method', 'beziworld-conditional-shipping-rules' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Zone', 'beziworld-conditional-shipping-rules' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rules', 'beziworld-conditional-shipping-rules' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( (array) $args['fs'] as $bwts_fs ) : ?>
							<tr>
								<td><input type="checkbox" name="keys[]" value="<?php echo esc_attr( (string) $bwts_fs['key'] ); ?>" checked aria-label="<?php echo esc_attr( (string) $bwts_fs['title'] ); ?>"></td>
								<td><?php echo esc_html( (string) $bwts_fs['title'] ); ?></td>
								<td><?php echo esc_html( (string) $bwts_fs['zone_name'] ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $bwts_fs['rules'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="bwts-toggles bwts-gap">
				<?php View::toggle( 'enabled', false, __( 'Enable the copies right away', 'beziworld-conditional-shipping-rules' ) ); ?>
			</div>
			<p class="bwts-gap"><button type="submit" class="bw-btn bw-btn--primary"><?php esc_html_e( 'Copy the selected methods', 'beziworld-conditional-shipping-rules' ); ?></button></p>
		</form>
	<?php endif; ?>
</section>
