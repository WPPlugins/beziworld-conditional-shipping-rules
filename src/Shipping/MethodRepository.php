<?php
/**
 * Storage of the method configurations.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Shipping;

use Beziworld\TableRateShipping\Rules\ConditionRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the configuration of the table rate method instances.
 *
 * The title and tax status live in the WooCommerce option of the instance
 * (woocommerce_bwts_table_rate_<id>_settings), where the zone screen edits
 * them, so WooCommerce stays the single source of truth for zones and
 * instances. The rule table, which can be large, is stored in a separate
 * option (bwts_method_<id>) that is not autoloaded and is read only when
 * shipping is calculated or edited.
 */
class MethodRepository {

	public const CONFIG_PREFIX = 'bwts_method_';

	/**
	 * Conditions.
	 *
	 * @var ConditionRegistry
	 */
	private $conditions;

	/**
	 * Request cache.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $cache = array();

	/**
	 * Constructor.
	 *
	 * @param ConditionRegistry $conditions Conditions.
	 */
	public function __construct( ConditionRegistry $conditions ) {
		$this->conditions = $conditions;
	}

	/**
	 * Option name of an instance.
	 *
	 * @param int $instance_id Instance id.
	 * @return string
	 */
	public static function option( int $instance_id ): string {
		return 'woocommerce_' . TableRateMethod::ID . '_' . $instance_id . '_settings';
	}

	/**
	 * Option name of the rule configuration of an instance.
	 *
	 * @param int $instance_id Instance id.
	 * @return string
	 */
	public static function config_option( int $instance_id ): string {
		return self::CONFIG_PREFIX . $instance_id;
	}

	/**
	 * Configuration of an instance merged with the defaults.
	 *
	 * @param int $instance_id Instance id.
	 * @return array<string, mixed>
	 */
	public function get( int $instance_id ): array {
		if ( isset( $this->cache[ $instance_id ] ) ) {
			return $this->cache[ $instance_id ];
		}
		$stored = get_option( self::option( $instance_id ), array() );
		$stored = is_array( $stored ) ? $stored : array();
		$rules  = get_option( self::config_option( $instance_id ), array() );
		$config = array_merge( MethodConfig::defaults(), is_array( $rules ) ? $rules : array() );
		if ( isset( $stored['title'] ) && '' !== (string) $stored['title'] ) {
			$config['title'] = (string) $stored['title'];
		}
		if ( isset( $stored['tax_status'] ) && in_array( $stored['tax_status'], array( 'taxable', 'none' ), true ) ) {
			$config['tax_status'] = (string) $stored['tax_status'];
		}
		$this->cache[ $instance_id ] = $config;
		return $config;
	}

	/**
	 * Saves a configuration.
	 *
	 * @param int                  $instance_id Instance id.
	 * @param array<string, mixed> $raw         Raw configuration.
	 * @return array<string, mixed> Saved configuration.
	 */
	public function save( int $instance_id, array $raw ): array {
		$config = MethodConfig::sanitize( $raw, $this->conditions );
		$stored = get_option( self::option( $instance_id ), array() );
		$stored = is_array( $stored ) ? $stored : array();

		$stored['title']      = $config['title'];
		$stored['tax_status'] = $config['tax_status'];
		update_option( self::option( $instance_id ), $stored );
		update_option( self::config_option( $instance_id ), $config, false );
		unset( $this->cache[ $instance_id ] );
		self::bump();

		/**
		 * Fires after the configuration of a method instance is saved.
		 *
		 * @param int   $instance_id Instance id.
		 * @param array $config      Saved configuration.
		 */
		do_action( 'bwts/method_saved', $instance_id, $config );
		return $this->get( $instance_id );
	}

	/**
	 * Invalidates the WooCommerce shipping caches (rates stored in the session).
	 */
	public static function bump(): void {
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	/**
	 * Forgets the request cache.
	 */
	public function flush(): void {
		$this->cache = array();
	}

	/**
	 * Zones including "Locations not covered by your other zones".
	 *
	 * @return array<int, \WC_Shipping_Zone>
	 */
	public function zones(): array {
		$zones = array();
		foreach ( \WC_Shipping_Zones::get_zones( 'admin' ) as $data ) {
			$zone = \WC_Shipping_Zones::get_zone( (int) $data['id'] );
			if ( $zone ) {
				$zones[ (int) $data['id'] ] = $zone;
			}
		}
		$zones[0] = new \WC_Shipping_Zone( 0 );
		return $zones;
	}

	/**
	 * Every table rate instance with its zone.
	 *
	 * @return array<int, array<string, mixed>> Instance id => instance_id, zone_id, zone_name, enabled, order, config.
	 */
	public function instances(): array {
		$list = array();
		foreach ( $this->zones() as $zone_id => $zone ) {
			foreach ( $zone->get_shipping_methods( false, 'admin' ) as $method ) {
				if ( TableRateMethod::ID !== $method->id ) {
					continue;
				}
				$id          = (int) $method->instance_id;
				$list[ $id ] = array(
					'instance_id' => $id,
					'zone_id'     => (int) $zone_id,
					'zone_name'   => 0 === (int) $zone_id ? __( 'Locations not covered by your other zones', 'beziworld-conditional-shipping-rules' ) : (string) $zone->get_zone_name(),
					'enabled'     => 'yes' === $method->enabled,
					'order'       => (int) ( $method->method_order ?? 0 ),
					'config'      => $this->get( $id ),
				);
			}
		}
		return $list;
	}

	/**
	 * One instance with its zone.
	 *
	 * @param int $instance_id Instance id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $instance_id ): ?array {
		if ( $instance_id <= 0 ) {
			return null;
		}
		$zone = \WC_Shipping_Zones::get_zone_by( 'instance_id', $instance_id );
		if ( ! $zone ) {
			return null;
		}
		foreach ( $zone->get_shipping_methods( false, 'admin' ) as $method ) {
			if ( (int) $method->instance_id === $instance_id && TableRateMethod::ID === $method->id ) {
				return array(
					'instance_id' => $instance_id,
					'zone_id'     => (int) $zone->get_id(),
					'zone_name'   => 0 === (int) $zone->get_id() ? __( 'Locations not covered by your other zones', 'beziworld-conditional-shipping-rules' ) : (string) $zone->get_zone_name(),
					'enabled'     => 'yes' === $method->enabled,
					'order'       => (int) ( $method->method_order ?? 0 ),
					'config'      => $this->get( $instance_id ),
				);
			}
		}
		return null;
	}

	/**
	 * Adds a new instance to a zone.
	 *
	 * @param int                  $zone_id Zone id, 0 for the rest of the world.
	 * @param array<string, mixed> $config  Raw configuration.
	 * @param bool                 $enabled Whether the method is enabled.
	 * @return int|\WP_Error Instance id.
	 */
	public function create( int $zone_id, array $config, bool $enabled = true ) {
		$zone = 0 === $zone_id ? new \WC_Shipping_Zone( 0 ) : \WC_Shipping_Zones::get_zone( $zone_id );
		if ( ! $zone || ( 0 !== $zone_id && ! $zone->get_id() ) ) {
			return new \WP_Error( 'bwts_zone', __( 'The shipping zone does not exist.', 'beziworld-conditional-shipping-rules' ) );
		}
		$instance_id = (int) $zone->add_shipping_method( TableRateMethod::ID );
		if ( $instance_id <= 0 ) {
			return new \WP_Error( 'bwts_create', __( 'The shipping method could not be added to the zone.', 'beziworld-conditional-shipping-rules' ) );
		}
		$this->save( $instance_id, $config );
		if ( ! $enabled ) {
			$this->set_enabled( $instance_id, false );
		}
		return $instance_id;
	}

	/**
	 * Copies an instance into the same zone; the copy starts disabled.
	 *
	 * @param int $instance_id Instance id.
	 * @return int|\WP_Error New instance id.
	 */
	public function duplicate( int $instance_id ) {
		$found = $this->find( $instance_id );
		if ( null === $found ) {
			return new \WP_Error( 'bwts_missing', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ) );
		}
		$config = $found['config'];
		/* translators: %s: name of the copied method or rule. */
		$config['title'] = sprintf( __( '%s (copy)', 'beziworld-conditional-shipping-rules' ), (string) $config['title'] );
		return $this->create( (int) $found['zone_id'], $config, false );
	}

	/**
	 * Enables or disables an instance.
	 *
	 * @param int  $instance_id Instance id.
	 * @param bool $enabled     State.
	 */
	public function set_enabled( int $instance_id, bool $enabled ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce offers no API for this flag; its REST controller updates the same column.
		$wpdb->update( $wpdb->prefix . 'woocommerce_shipping_zone_methods', array( 'is_enabled' => $enabled ? 1 : 0 ), array( 'instance_id' => $instance_id ) );
		self::bump();
		$zone = \WC_Shipping_Zones::get_zone_by( 'instance_id', $instance_id );
		if ( $zone ) {
			do_action( 'woocommerce_shipping_zone_method_status_toggled', $instance_id, TableRateMethod::ID, $zone->get_id(), $enabled ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core action.
		}
	}

	/**
	 * Deletes an instance.
	 *
	 * @param int $instance_id Instance id.
	 * @return bool
	 */
	public function delete( int $instance_id ): bool {
		$zone = \WC_Shipping_Zones::get_zone_by( 'instance_id', $instance_id );
		if ( ! $zone ) {
			return false;
		}
		$zone->delete_shipping_method( $instance_id );
		delete_option( self::option( $instance_id ) );
		delete_option( self::config_option( $instance_id ) );
		unset( $this->cache[ $instance_id ] );
		self::bump();
		return true;
	}
}
