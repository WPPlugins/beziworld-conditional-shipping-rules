<?php
/**
 * Rule debug panel for store managers in the classic cart and checkout.
 *
 * Printed only when debug mode is on and the current user can manage the
 * shipping rules; customers never see it.
 *
 * This template can be overridden by copying it to
 * yourtheme/beziworld-conditional-shipping-rules/front/debug.php.
 *
 * @package Beziworld\TableRateShipping
 *
 * @var array $args {
 *     @type array $entries Debug entries (Debug::entries()).
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bwts-debug">
	<p class="bwts-debug__title"><?php esc_html_e( 'Shipping rules debug (visible only to store managers)', 'beziworld-conditional-shipping-rules' ); ?></p>
	<?php if ( empty( $args['entries'] ) ) : ?>
		<p><?php esc_html_e( 'No table rate method was calculated for this cart. Check that the shipping zone of the address contains an enabled table rate method.', 'beziworld-conditional-shipping-rules' ); ?></p>
	<?php endif; ?>
	<?php foreach ( (array) $args['entries'] as $bwts_entry ) : ?>
		<details class="bwts-debug__method" open>
			<summary>
				<strong><?php echo esc_html( (string) $bwts_entry['title'] ); ?></strong>
				<?php if ( $bwts_entry['available'] ) : ?>
					&middot; <?php echo esc_html( (string) $bwts_entry['cost'] ); ?>
				<?php else : ?>
					&middot; <?php esc_html_e( 'not available', 'beziworld-conditional-shipping-rules' ); ?>
				<?php endif; ?>
			</summary>
			<?php if ( '' !== $bwts_entry['reason'] ) : ?>
				<p><?php echo esc_html( (string) $bwts_entry['reason'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $bwts_entry['free'] ) : ?>
				<p><?php echo esc_html( (string) $bwts_entry['free'] ); ?></p>
			<?php endif; ?>
			<ul class="bwts-debug__facts">
				<?php foreach ( (array) $bwts_entry['summary'] as $bwts_label => $bwts_value ) : ?>
					<li><?php echo esc_html( (string) $bwts_label ); ?>: <strong><?php echo esc_html( '' === (string) $bwts_value ? '-' : (string) $bwts_value ); ?></strong></li>
				<?php endforeach; ?>
			</ul>
			<?php foreach ( (array) $bwts_entry['parts'] as $bwts_part ) : ?>
				<?php if ( '' !== $bwts_part['label'] ) : ?>
					<p class="bwts-debug__part"><?php echo esc_html( (string) $bwts_part['label'] ); ?>: <?php echo esc_html( (string) $bwts_part['cost'] ); ?></p>
				<?php endif; ?>
				<ol class="bwts-debug__rules">
					<?php foreach ( (array) $bwts_part['rules'] as $bwts_rule ) : ?>
						<li>
							<?php
							/* translators: %d: rule number. */
							echo esc_html( '' !== $bwts_rule['label'] ? $bwts_rule['label'] : sprintf( __( 'Rule %d', 'beziworld-conditional-shipping-rules' ), (int) $bwts_rule['index'] ) );
							?>
							: <em><?php echo esc_html( (string) $bwts_rule['status'] ); ?></em>
							<?php if ( '' !== $bwts_rule['cost'] ) : ?>
								(<?php echo esc_html( (string) $bwts_rule['cost'] ); ?>)
							<?php endif; ?>
							<?php if ( ! empty( $bwts_rule['conditions'] ) ) : ?>
								<ul>
									<?php foreach ( (array) $bwts_rule['conditions'] as $bwts_condition ) : ?>
										<li><?php echo $bwts_condition['ok'] ? '&#10003;' : '&#10007;'; ?> <?php echo esc_html( (string) $bwts_condition['label'] ); ?><?php echo '' !== $bwts_condition['observed'] ? ': ' . esc_html( (string) $bwts_condition['observed'] ) : ''; ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endforeach; ?>
		</details>
	<?php endforeach; ?>
</div>
