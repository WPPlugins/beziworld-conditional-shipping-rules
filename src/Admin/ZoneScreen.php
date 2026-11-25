<?php
/**
 * Links on the WooCommerce shipping zone screen.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Admin;

use Beziworld\TableRateShipping\Plugin;
use Beziworld\TableRateShipping\Shipping\TableRateMethod;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the table rate methods of a zone below its method table, each with
 * a direct link to the rule editor.
 */
class ZoneScreen {

	/**
	 * Registers the hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_shipping_zone_after_methods_table', array( self::class, 'render' ) );
	}

	/**
	 * Prints the box.
	 *
	 * @param mixed $zone Zone.
	 */
	public static function render( $zone ): void {
		if ( ! $zone instanceof \WC_Shipping_Zone || ! current_user_can( Plugin::capability() ) ) {
			return;
		}
		$methods = array();
		foreach ( $zone->get_shipping_methods( false, 'admin' ) as $method ) {
			if ( TableRateMethod::ID === $method->id ) {
				$methods[] = $method;
			}
		}
		echo '<div class="bwts-zone-box" style="margin:12px 0;padding:12px 16px;border:1px solid #c3c4c7;border-left:4px solid #14824d;background:#fff">';
		echo '<p style="margin:0 0 8px"><strong>' . esc_html__( 'Table rate (Beziworld)', 'beziworld-conditional-shipping-rules' ) . '</strong></p>';
		if ( empty( $methods ) ) {
			echo '<p style="margin:0">' . esc_html__( 'Add the method "Table rate (Beziworld)" to this zone, save, then open its rule editor from here or from the method settings.', 'beziworld-conditional-shipping-rules' ) . '</p>';
		} else {
			echo '<ul style="margin:0">';
			foreach ( $methods as $method ) {
				$config = bwts()->methods()->get( (int) $method->instance_id );
				$count  = count( (array) $config['rules'] );
				echo '<li>' . esc_html( (string) $config['title'] ) . ' &middot; ';
				/* translators: %d: number of rules. */
				echo esc_html( sprintf( _n( '%d rule', '%d rules', $count, 'beziworld-conditional-shipping-rules' ), $count ) );
				echo ' &middot; <a href="' . esc_url( AdminPage::url( 'editor', array( 'instance' => (int) $method->instance_id ) ) ) . '">' . esc_html__( 'Open the rule editor', 'beziworld-conditional-shipping-rules' ) . '</a></li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}
}
