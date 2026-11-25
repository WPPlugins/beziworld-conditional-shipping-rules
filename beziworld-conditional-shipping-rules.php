<?php
/**
 * Plugin Name:          Beziworld Conditional Shipping Rules for WooCommerce
 * Plugin URI:           https://beziworld.eu/projekty/conditional-shipping-rules
 * Description:          Table rate and conditional shipping costs for WooCommerce: rules on cart value, weight, items, dimensions, classes, products, categories, coupons, roles, time and postcodes, free shipping progress notice, debug mode, import and export.
 * Version:              1.0.1
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Beziworld
 * Author URI:           https://beziworld.eu/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          beziworld-conditional-shipping-rules
 * Domain Path:          /languages
 * WC requires at least: 8.6
 * WC tested up to:      11.3
 *
 * @package Beziworld\TableRateShipping
 */

defined( 'ABSPATH' ) || exit;

define( 'BWTS_VERSION', '1.0.1' );
define( 'BWTS_FILE', __FILE__ );
define( 'BWTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BWTS_URL', plugin_dir_url( __FILE__ ) );

require_once BWTS_DIR . 'src/Support/Autoloader.php';
\Beziworld\TableRateShipping\Support\Autoloader::register( 'Beziworld\\TableRateShipping\\', BWTS_DIR . 'src/' );
require_once BWTS_DIR . 'src/functions.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BWTS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BWTS_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( \Beziworld\TableRateShipping\Install\Installer::class, 'activate' ) );

add_action( 'plugins_loaded', array( \Beziworld\TableRateShipping\Plugin::class, 'boot' ), 20 );
