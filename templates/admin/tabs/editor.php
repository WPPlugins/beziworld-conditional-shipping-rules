<?php
/**
 * Rule editor of one table rate method.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/admin/tabs/editor.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type array|null $instance     Instance with zone and config.
 *     @type array      $calculations Calculation modes.
 *     @type array      $scopes       Calculation scopes.
 *     @type array      $countries    Country code => name.
 *     @type array      $roles        Roles as { v, l }.
 * }
 */

use Beziworld\TableRateShipping\Admin\AdminPage;
use Beziworld\TableRateShipping\Support\View;

defined( 'ABSPATH' ) || exit;

$bwts_instance = $args['instance'];
if ( null === $bwts_instance ) :
	?>
	<section class="bw-card">
		<div class="bw-empty">
			<p class="bw-empty__title"><?php esc_html_e( 'Choose a method to edit', 'beziworld-conditional-shipping-rules' ); ?></p>
			<p><a class="bw-btn bw-btn--primary" href="<?php echo esc_url( AdminPage::url() ); ?>"><?php esc_html_e( 'Shipping methods', 'beziworld-conditional-shipping-rules' ); ?></a></p>
		</div>
	</section>
	<?php
	return;
endif;

$bwts_c     = (array) $bwts_instance['config'];
$bwts_id    = (int) $bwts_instance['instance_id'];
$bwts_money = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bwts-editor" data-bwts-editor>
	<?php wp_nonce_field( 'bwts_save_method' ); ?>
	<input type="hidden" name="action" value="bwts_save_method">
	<input type="hidden" name="instance_id" value="<?php echo esc_attr( (string) $bwts_id ); ?>">
	<input type="hidden" name="rules_json" value="" data-rules-json>

	<section class="bw-card">
		<div class="bw-card__head">
			<div>
				<span class="bw-eyebrow">
					<?php
					/* translators: %s: zone name. */
					echo esc_html( sprintf( __( 'Zone: %s', 'beziworld-conditional-shipping-rules' ), (string) $bwts_instance['zone_name'] ) );
					?>
				</span>
				<h2 class="bw-card__title"><?php esc_html_e( 'Method', 'beziworld-conditional-shipping-rules' ); ?></h2>
			</div>
			<div class="bw-row">
				<input type="hidden" name="enabled" value="0">
				<label class="bw-switch"><input type="checkbox" name="enabled" value="1"<?php checked( ! empty( $bwts_instance['enabled'] ) ); ?>><span class="bw-switch__track" aria-hidden="true"></span><span><?php esc_html_e( 'Enabled', 'beziworld-conditional-shipping-rules' ); ?></span></label>
				<a class="bw-btn bw-btn--sm" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&zone_id=' . (int) $bwts_instance['zone_id'] ) ); ?>"><?php esc_html_e( 'Open the zone', 'beziworld-conditional-shipping-rules' ); ?></a>
			</div>
		</div>
		<div class="bw-fields">
			<?php
			View::input( 'config[title]', (string) $bwts_c['title'], __( 'Method title', 'beziworld-conditional-shipping-rules' ), __( 'Shown to customers next to the price.', 'beziworld-conditional-shipping-rules' ) );
			View::select(
				'config[tax_status]',
				array(
					'taxable' => __( 'Taxable', 'beziworld-conditional-shipping-rules' ),
					'none'    => _x( 'None', 'Tax status', 'beziworld-conditional-shipping-rules' ),
				),
				(string) $bwts_c['tax_status'],
				__( 'Tax status', 'beziworld-conditional-shipping-rules' )
			);
			View::input( 'config[delivery_time]', (string) $bwts_c['delivery_time'], __( 'Delivery time', 'beziworld-conditional-shipping-rules' ), __( 'For example: 1 to 2 business days.', 'beziworld-conditional-shipping-rules' ) );
			View::textarea( 'config[description]', (string) $bwts_c['description'], __( 'Description for customers', 'beziworld-conditional-shipping-rules' ), __( 'Shown below the method in the cart and checkout, classic and block.', 'beziworld-conditional-shipping-rules' ), array( 'rows' => 2 ) );
			?>
		</div>
	</section>

	<section class="bw-card">
		<div class="bw-card__head">
			<div>
				<span class="bw-eyebrow"><?php esc_html_e( 'Rules', 'beziworld-conditional-shipping-rules' ); ?></span>
				<h2 class="bw-card__title"><?php esc_html_e( 'Rule table', 'beziworld-conditional-shipping-rules' ); ?></h2>
				<p class="bw-card__lead"><?php esc_html_e( 'A rule applies when its conditions match the package. Drag rules to change their order, switch them off without deleting them, duplicate them to build tables quickly. Ranges include both ends.', 'beziworld-conditional-shipping-rules' ); ?></p>
			</div>
		</div>
		<div class="bw-fields">
			<?php
			View::select( 'config[calculation]', (array) $args['calculations'], (string) $bwts_c['calculation'], __( 'When several rules match', 'beziworld-conditional-shipping-rules' ) );
			View::select( 'config[scope]', (array) $args['scopes'], (string) $bwts_c['scope'], __( 'Calculate for', 'beziworld-conditional-shipping-rules' ), __( 'Per class and per line add up the cost of every part, like separate shipments.', 'beziworld-conditional-shipping-rules' ) );
			View::select(
				'config[no_match]',
				array(
					'hide' => __( 'Hide the method', 'beziworld-conditional-shipping-rules' ),
					'zero' => __( 'Show it with cost 0 plus the handling fee', 'beziworld-conditional-shipping-rules' ),
				),
				(string) $bwts_c['no_match'],
				__( 'When no rule matches', 'beziworld-conditional-shipping-rules' )
			);
			View::select(
				'config[value_basis]',
				array(
					'after_discount'  => __( 'After discounts', 'beziworld-conditional-shipping-rules' ),
					'before_discount' => __( 'Before discounts', 'beziworld-conditional-shipping-rules' ),
				),
				(string) $bwts_c['value_basis'],
				__( 'Cart value', 'beziworld-conditional-shipping-rules' ),
				__( 'Used by the cart value condition, percentage costs and the free shipping threshold.', 'beziworld-conditional-shipping-rules' )
			);
			View::select(
				'config[value_tax]',
				array(
					'incl' => __( 'Including tax', 'beziworld-conditional-shipping-rules' ),
					'excl' => __( 'Excluding tax', 'beziworld-conditional-shipping-rules' ),
				),
				(string) $bwts_c['value_tax'],
				__( 'Cart value tax', 'beziworld-conditional-shipping-rules' )
			);
			?>
		</div>
		<div class="bwts-rules" data-rules></div>
		<noscript><p class="bw-notice bw-notice--warn"><?php esc_html_e( 'The rule table needs JavaScript. All other settings can be saved without it.', 'beziworld-conditional-shipping-rules' ); ?></p></noscript>
		<p class="bw-row bwts-gap">
			<button type="button" class="bw-btn" data-add-rule><?php echo wp_kses( View::icon( 'plus' ), View::svg_tags() ); ?><?php esc_html_e( 'Add rule', 'beziworld-conditional-shipping-rules' ); ?></button>
			<button type="button" class="bw-btn bw-btn--ghost" data-collapse-all><?php esc_html_e( 'Collapse all', 'beziworld-conditional-shipping-rules' ); ?></button>
			<button type="button" class="bw-btn bw-btn--ghost" data-expand-all><?php esc_html_e( 'Expand all', 'beziworld-conditional-shipping-rules' ); ?></button>
		</p>
	</section>

	<div class="bw-grid">
		<section class="bw-card">
			<span class="bw-eyebrow"><?php esc_html_e( 'Free shipping', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'When the method is free', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<div class="bw-fields">
				<?php
				/* translators: %s: currency symbol. */
				View::input( 'config[free_threshold]', (string) $bwts_c['free_threshold'], sprintf( __( 'Free from cart value (%s)', 'beziworld-conditional-shipping-rules' ), $bwts_money ), __( 'Leave empty for no threshold. Rules that hide the method still apply.', 'beziworld-conditional-shipping-rules' ), array( 'inputmode' => 'decimal' ) );
				View::input( 'config[free_label]', (string) $bwts_c['free_label'], __( 'Title when free', 'beziworld-conditional-shipping-rules' ), __( 'Optional, for example: Free delivery.', 'beziworld-conditional-shipping-rules' ) );
				View::select(
					'config[hide_others]',
					array(
						'no'          => __( 'Keep all methods', 'beziworld-conditional-shipping-rules' ),
						'all'         => __( 'Hide all other methods', 'beziworld-conditional-shipping-rules' ),
						'keep_pickup' => __( 'Hide other methods except local pickup', 'beziworld-conditional-shipping-rules' ),
					),
					(string) $bwts_c['hide_others'],
					__( 'When this method is free', 'beziworld-conditional-shipping-rules' )
				);
				?>
			</div>
			<div class="bwts-toggles">
				<?php
				View::toggle( 'config[free_coupon]', $bwts_c['free_coupon'], __( 'Free with a free shipping coupon', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'config[requires_coupon]', $bwts_c['requires_coupon'], __( 'Show only with a free shipping coupon', 'beziworld-conditional-shipping-rules' ) );
				View::toggle( 'config[notice]', $bwts_c['notice'], __( 'Use this threshold in the free shipping notice', 'beziworld-conditional-shipping-rules' ) );
				?>
			</div>
		</section>

		<section class="bw-card">
			<span class="bw-eyebrow"><?php esc_html_e( 'Final cost', 'beziworld-conditional-shipping-rules' ); ?></span>
			<h2 class="bw-card__title"><?php esc_html_e( 'Fees, limits and rounding', 'beziworld-conditional-shipping-rules' ); ?></h2>
			<div class="bw-fields">
				<?php
				/* translators: %s: currency symbol. */
				View::input( 'config[handling]', (string) $bwts_c['handling'], sprintf( __( 'Handling fee (%s)', 'beziworld-conditional-shipping-rules' ), $bwts_money ), __( 'Added to every calculation.', 'beziworld-conditional-shipping-rules' ), array( 'inputmode' => 'decimal' ) );
				/* translators: %s: currency symbol. */
				View::input( 'config[min_cost]', (string) $bwts_c['min_cost'], sprintf( __( 'Minimum cost (%s)', 'beziworld-conditional-shipping-rules' ), $bwts_money ), '', array( 'inputmode' => 'decimal' ) );
				/* translators: %s: currency symbol. */
				View::input( 'config[max_cost]', (string) $bwts_c['max_cost'], sprintf( __( 'Maximum cost (%s)', 'beziworld-conditional-shipping-rules' ), $bwts_money ), '', array( 'inputmode' => 'decimal' ) );
				View::select(
					'config[rounding]',
					array(
						'none'    => __( 'No rounding', 'beziworld-conditional-shipping-rules' ),
						'up'      => __( 'Round up', 'beziworld-conditional-shipping-rules' ),
						'down'    => __( 'Round down', 'beziworld-conditional-shipping-rules' ),
						'nearest' => __( 'Round to nearest', 'beziworld-conditional-shipping-rules' ),
					),
					(string) $bwts_c['rounding'],
					__( 'Rounding', 'beziworld-conditional-shipping-rules' )
				);
				View::input( 'config[rounding_step]', (string) $bwts_c['rounding_step'], __( 'Rounding step', 'beziworld-conditional-shipping-rules' ), __( 'For example 0.5 or 1.', 'beziworld-conditional-shipping-rules' ), array( 'inputmode' => 'decimal' ) );
				?>
			</div>
			<div class="bwts-toggles">
				<?php View::toggle( 'config[costs_include_tax]', $bwts_c['costs_include_tax'], __( 'Costs entered in the rules include tax', 'beziworld-conditional-shipping-rules' ) ); ?>
			</div>
		</section>
	</div>

	<section class="bw-card bwts-tester" data-tester>
		<span class="bw-eyebrow"><?php esc_html_e( 'Test', 'beziworld-conditional-shipping-rules' ); ?></span>
		<h2 class="bw-card__title"><?php esc_html_e( 'Try the rules before saving', 'beziworld-conditional-shipping-rules' ); ?></h2>
		<p class="bw-card__lead"><?php esc_html_e( 'Calculates the cost of the current, unsaved rules for products and an address and explains every rule. Coupon discounts are not applied to the cart value here; free shipping coupons are recognised.', 'beziworld-conditional-shipping-rules' ); ?></p>
		<div class="bw-fields">
			<?php
			View::input( 'bwts_test_products', '', __( 'Products', 'beziworld-conditional-shipping-rules' ), __( 'Product ids or SKUs with quantity, for example: 12:2, ABC-1', 'beziworld-conditional-shipping-rules' ), array( 'data-test' => 'products', 'wrap' => 'bw-field--wide' ) );
			View::select( 'bwts_test_country', array_merge( array( '' => '-' ), (array) $args['countries'] ), (string) WC()->countries->get_base_country(), __( 'Country', 'beziworld-conditional-shipping-rules' ), '', array( 'data-test' => 'country' ) );
			View::input( 'bwts_test_postcode', '', __( 'Postcode', 'beziworld-conditional-shipping-rules' ), '', array( 'data-test' => 'postcode' ) );
			View::input( 'bwts_test_city', '', __( 'City', 'beziworld-conditional-shipping-rules' ), '', array( 'data-test' => 'city' ) );
			View::input( 'bwts_test_coupons', '', __( 'Coupons', 'beziworld-conditional-shipping-rules' ), '', array( 'data-test' => 'coupons' ) );
			$bwts_roles = array();
			foreach ( (array) $args['roles'] as $bwts_role ) {
				$bwts_roles[ (string) $bwts_role['v'] ] = (string) $bwts_role['l'];
			}
			View::select( 'bwts_test_role', $bwts_roles, 'guest', __( 'Customer role', 'beziworld-conditional-shipping-rules' ), '', array( 'data-test' => 'role' ) );
			?>
		</div>
		<p class="bwts-gap"><button type="button" class="bw-btn" data-run-test><?php echo wp_kses( View::icon( 'flask' ), View::svg_tags() ); ?><?php esc_html_e( 'Calculate', 'beziworld-conditional-shipping-rules' ); ?></button></p>
		<div class="bwts-test-result" data-test-result aria-live="polite"></div>
	</section>

	<div class="bw-savebar">
		<a class="bw-btn bw-btn--ghost" href="<?php echo esc_url( AdminPage::url() ); ?>"><?php echo wp_kses( View::icon( 'back' ), View::svg_tags() ); ?><?php esc_html_e( 'All methods', 'beziworld-conditional-shipping-rules' ); ?></a>
		<a class="bw-btn bw-btn--ghost" href="<?php echo esc_url( AdminPage::action_url( 'export', array( 'instances' => $bwts_id, 'format' => 'csv' ) ) ); ?>"><?php echo wp_kses( View::icon( 'download' ), View::svg_tags() ); ?><?php esc_html_e( 'Rules as CSV', 'beziworld-conditional-shipping-rules' ); ?></a>
		<button type="submit" class="bw-btn bw-btn--primary"><?php esc_html_e( 'Save method', 'beziworld-conditional-shipping-rules' ); ?></button>
	</div>
</form>
