<?php
/**
 * Block integration of the storefront script.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Blocks;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the script that renders the free shipping notice and the debug
 * view in the cart and checkout blocks.
 */
class Integration implements IntegrationInterface {

	/**
	 * Integration name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bwts';
	}

	/**
	 * Registers the script.
	 */
	public function initialize() {
		wp_register_script(
			StoreApi::SCRIPT,
			BWTS_URL . 'assets/front/blocks.js',
			array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-i18n', 'wc-blocks-checkout' ),
			BWTS_VERSION,
			true
		);
		wp_set_script_translations( StoreApi::SCRIPT, 'beziworld-conditional-shipping-rules', BWTS_DIR . 'languages' );
		wp_register_style( 'bwts-front', BWTS_URL . 'assets/front/front.css', array(), BWTS_VERSION );
		wp_enqueue_style( 'bwts-front' );
	}

	/**
	 * Script handles for the storefront.
	 *
	 * @return array<int, string>
	 */
	public function get_script_handles() {
		return array( StoreApi::SCRIPT );
	}

	/**
	 * Script handles for the editor.
	 *
	 * @return array<int, string>
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Data passed to the script.
	 *
	 * @return array<string, mixed>
	 */
	public function get_script_data() {
		return array();
	}
}
