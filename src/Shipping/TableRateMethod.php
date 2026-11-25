<?php
/**
 * The table rate shipping method.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Shipping;

use Beziworld\TableRateShipping\Admin\AdminPage;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce shipping method with a rule table per instance. Any number
 * of instances can be added to every zone; the rules are edited on the
 * Beziworld screen linked from the instance settings.
 */
class TableRateMethod extends \WC_Shipping_Method {

	public const ID = 'bwts_table_rate';

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Instance id.
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );
		$this->id                 = self::ID;
		$this->method_title       = __( 'Table rate (Beziworld)', 'beziworld-conditional-shipping-rules' );
		$this->method_description = __( 'Shipping costs calculated from a table of rules: cart value, weight, items, dimensions, shipping classes, products, categories, coupons, roles, time and postcodes.', 'beziworld-conditional-shipping-rules' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
		$this->init();
	}

	/**
	 * Loads the settings.
	 */
	public function init(): void {
		$this->instance_form_fields = array(
			'title'       => array(
				'title'       => __( 'Method title', 'beziworld-conditional-shipping-rules' ),
				'type'        => 'text',
				'description' => __( 'Name of the method shown to customers.', 'beziworld-conditional-shipping-rules' ),
				'default'     => __( 'Shipping', 'beziworld-conditional-shipping-rules' ),
				'desc_tip'    => true,
			),
			'tax_status'  => array(
				'title'   => __( 'Tax status', 'beziworld-conditional-shipping-rules' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'beziworld-conditional-shipping-rules' ),
					'none'    => _x( 'None', 'Tax status', 'beziworld-conditional-shipping-rules' ),
				),
			),
			'bwts_editor' => array(
				'title' => __( 'Rules', 'beziworld-conditional-shipping-rules' ),
				'type'  => 'bwts_editor',
			),
		);
		$this->init_instance_settings();
		$this->title      = (string) $this->get_option( 'title', __( 'Shipping', 'beziworld-conditional-shipping-rules' ) );
		$this->tax_status = (string) $this->get_option( 'tax_status', 'taxable' );
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Row of the instance settings modal linking to the rule editor.
	 *
	 * @param string               $key  Field key.
	 * @param array<string, mixed> $data Field definition.
	 * @return string
	 */
	public function generate_bwts_editor_html( $key, $data ): string {
		$count = 0;
		if ( $this->instance_id ) {
			$count = count( (array) bwts()->methods()->get( (int) $this->instance_id )['rules'] );
		}
		$url = AdminPage::url( 'editor', array( 'instance' => (int) $this->instance_id ) );
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( (string) $data['title'] ); ?></th>
			<td class="forminp">
				<p>
					<?php
					/* translators: %d: number of rules. */
					echo esc_html( sprintf( _n( '%d rule', '%d rules', $count, 'beziworld-conditional-shipping-rules' ), $count ) );
					?>
				</p>
				<p><a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open the rule editor', 'beziworld-conditional-shipping-rules' ); ?></a></p>
				<p class="description"><?php esc_html_e( 'Rules, free shipping, the description for customers and all other options are edited in the Beziworld rule editor. Save this window first when you added the method just now.', 'beziworld-conditional-shipping-rules' ); ?></p>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The editor link stores nothing.
	 *
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_bwts_editor_field( $key, $value ): string {
		return '';
	}

	/**
	 * Calculates the rate for a package.
	 *
	 * @param array<string, mixed> $package Package.
	 */
	public function calculate_shipping( $package = array() ): void {
		$args = bwts()->rates()->rate_args( $this, (array) $package );
		if ( null === $args ) {
			return;
		}
		$this->add_rate( $args );
		$rate_id = (string) $args['id'];
		if ( isset( $this->rates[ $rate_id ] ) ) {
			$config = bwts()->methods()->get( (int) $this->instance_id );
			$rate   = $this->rates[ $rate_id ];
			if ( method_exists( $rate, 'set_description' ) && '' !== (string) $config['description'] ) {
				$rate->set_description( wp_strip_all_tags( (string) $config['description'] ) );
			}
			if ( method_exists( $rate, 'set_delivery_time' ) && '' !== (string) $config['delivery_time'] ) {
				$rate->set_delivery_time( (string) $config['delivery_time'] );
			}
		}
	}
}
