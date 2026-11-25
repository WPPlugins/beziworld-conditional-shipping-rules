<?php
/**
 * REST API.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Rest;

use Beziworld\TableRateShipping\Plugin;
use Beziworld\TableRateShipping\Settings\Settings;
use Beziworld\TableRateShipping\Shipping\Simulator;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/bwts/v1. Every route requires the capability of
 * the plugin (manage_woocommerce by default).
 */
class Controller {

	public const NAMESPACE_ROUTE = 'bwts/v1';

	/**
	 * Registers the routes on rest_api_init.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public static function can(): bool {
		return current_user_can( Plugin::capability() );
	}

	/**
	 * Route definitions.
	 */
	public static function routes(): void {
		$id = array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/methods',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'list_methods' ),
					'permission_callback' => array( self::class, 'can' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'create_method' ),
					'permission_callback' => array( self::class, 'can' ),
					'args'                => array(
						'zone_id' => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'config'  => array(
							'type'    => 'object',
							'default' => array(),
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/methods/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_method' ),
					'permission_callback' => array( self::class, 'can' ),
					'args'                => $id,
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( self::class, 'update_method' ),
					'permission_callback' => array( self::class, 'can' ),
					'args'                => array_merge(
						$id,
						array(
							'config' => array(
								'type'     => 'object',
								'required' => true,
							),
						)
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( self::class, 'delete_method' ),
					'permission_callback' => array( self::class, 'can' ),
					'args'                => $id,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/methods/(?P<id>\d+)/simulate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'simulate' ),
				'permission_callback' => array( self::class, 'can' ),
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/export',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'export' ),
				'permission_callback' => array( self::class, 'can' ),
				'args'                => array(
					'instances' => array(
						'type'    => 'string',
						'default' => '',
					),
					'format'    => array(
						'type'    => 'string',
						'enum'    => array( 'json', 'csv' ),
						'default' => 'json',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/import',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'import' ),
				'permission_callback' => array( self::class, 'can' ),
				'args'                => array(
					'content' => array(
						'type'     => 'string',
						'required' => true,
					),
					'target'  => array(
						'type'    => 'string',
						'enum'    => array( 'replace', 'zone', 'original' ),
						'default' => 'zone',
					),
					'id'      => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'enabled' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/conditions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'conditions' ),
				'permission_callback' => array( self::class, 'can' ),
			)
		);
		register_rest_route(
			self::NAMESPACE_ROUTE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_settings' ),
					'permission_callback' => array( self::class, 'can' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( self::class, 'update_settings' ),
					'permission_callback' => array( self::class, 'can' ),
				),
			)
		);
	}

	/**
	 * Summary of an instance.
	 *
	 * @param array<string, mixed> $instance Instance from the repository.
	 * @return array<string, mixed>
	 */
	public static function summary( array $instance ): array {
		$config = (array) $instance['config'];
		return array(
			'instance_id'    => (int) $instance['instance_id'],
			'zone_id'        => (int) $instance['zone_id'],
			'zone_name'      => (string) $instance['zone_name'],
			'enabled'        => (bool) $instance['enabled'],
			'title'          => (string) $config['title'],
			'rules'          => count( (array) $config['rules'] ),
			'calculation'    => (string) $config['calculation'],
			'free_threshold' => (string) $config['free_threshold'],
		);
	}

	/**
	 * GET /methods.
	 *
	 * @return \WP_REST_Response
	 */
	public static function list_methods(): \WP_REST_Response {
		return rest_ensure_response( array_values( array_map( array( self::class, 'summary' ), bwts()->methods()->instances() ) ) );
	}

	/**
	 * POST /methods.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_method( \WP_REST_Request $request ) {
		$config = (array) $request->get_param( 'config' );
		if ( empty( $config['rules'] ) ) {
			$config['rules'] = \Beziworld\TableRateShipping\Shipping\MethodConfig::starter_rules();
		}
		$id = bwts()->methods()->create( (int) $request->get_param( 'zone_id' ), $config, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return rest_ensure_response( self::method_out( (int) $id ) );
	}

	/**
	 * Full instance or a 404 error.
	 *
	 * @param int $id Instance id.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function method_out( int $id ) {
		$found = bwts()->methods()->find( $id );
		if ( null === $found ) {
			return new \WP_Error( 'bwts_not_found', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ), array( 'status' => 404 ) );
		}
		return array_merge( self::summary( $found ), array( 'config' => $found['config'] ) );
	}

	/**
	 * GET /methods/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_method( \WP_REST_Request $request ) {
		$out = self::method_out( (int) $request->get_param( 'id' ) );
		return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
	}

	/**
	 * PUT /methods/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_method( \WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( null === bwts()->methods()->find( $id ) ) {
			return new \WP_Error( 'bwts_not_found', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ), array( 'status' => 404 ) );
		}
		bwts()->methods()->save( $id, (array) $request->get_param( 'config' ) );
		return rest_ensure_response( self::method_out( $id ) );
	}

	/**
	 * DELETE /methods/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_method( \WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( null === bwts()->methods()->find( $id ) ) {
			return new \WP_Error( 'bwts_not_found', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( array( 'deleted' => bwts()->methods()->delete( $id ) ) );
	}

	/**
	 * POST /methods/{id}/simulate. Body: items [{product_id|sku, quantity}],
	 * country, state, postcode, city, coupons, roles, optional unsaved config.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function simulate( \WP_REST_Request $request ) {
		$id    = (int) $request->get_param( 'id' );
		$found = bwts()->methods()->find( $id );
		if ( null === $found ) {
			return new \WP_Error( 'bwts_not_found', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ), array( 'status' => 404 ) );
		}
		$config  = is_array( $request->get_param( 'config' ) ) ? (array) $request->get_param( 'config' ) : (array) $found['config'];
		$items   = array();
		foreach ( (array) $request->get_param( 'items' ) as $item ) {
			if ( is_array( $item ) ) {
				$items[] = array(
					'product_id' => absint( $item['product_id'] ?? 0 ),
					'sku'        => sanitize_text_field( (string) ( $item['sku'] ?? '' ) ),
					'quantity'   => max( 1, (float) ( $item['quantity'] ?? 1 ) ),
				);
			}
		}
		if ( empty( $items ) ) {
			return new \WP_Error( 'bwts_no_items', __( 'Add at least one product to test the method.', 'beziworld-conditional-shipping-rules' ), array( 'status' => 400 ) );
		}
		$coupons = array_map( 'sanitize_text_field', array_map( 'strval', (array) $request->get_param( 'coupons' ) ) );
		$roles   = array_map( 'sanitize_key', array_map( 'strval', (array) $request->get_param( 'roles' ) ) );
		$package = Simulator::package(
			$items,
			array(
				'country'  => (string) $request->get_param( 'country' ),
				'state'    => (string) $request->get_param( 'state' ),
				'postcode' => (string) $request->get_param( 'postcode' ),
				'city'     => (string) $request->get_param( 'city' ),
			),
			$coupons
		);
		if ( empty( $package['contents'] ) ) {
			return new \WP_Error( 'bwts_no_items', __( 'None of the products was found.', 'beziworld-conditional-shipping-rules' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( Simulator::run( $config, $package, array_filter( $roles ), $id ) );
	}

	/**
	 * GET /export.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function export( \WP_REST_Request $request ): \WP_REST_Response {
		$ids = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'instances' ) ) ) );
		if ( 'csv' === $request->get_param( 'format' ) ) {
			return rest_ensure_response( array( 'csv' => bwts()->transfer()->export_csv( $ids ) ) );
		}
		return rest_ensure_response( bwts()->transfer()->export( $ids ) );
	}

	/**
	 * POST /import.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function import( \WP_REST_Request $request ) {
		$transfer = bwts()->transfer();
		$parsed   = $transfer->parse( (string) $request->get_param( 'content' ) );
		if ( is_wp_error( $parsed ) ) {
			$parsed->add_data( array( 'status' => 400 ) );
			return $parsed;
		}
		$written = $transfer->apply( $parsed, (string) $request->get_param( 'target' ), (int) $request->get_param( 'id' ), (bool) $request->get_param( 'enabled' ) );
		if ( is_wp_error( $written ) ) {
			$written->add_data( array( 'status' => 400 ) );
			return $written;
		}
		return rest_ensure_response(
			array(
				'instances' => $written,
				'warnings'  => $transfer->warnings(),
			)
		);
	}

	/**
	 * GET /conditions.
	 *
	 * @return \WP_REST_Response
	 */
	public static function conditions(): \WP_REST_Response {
		$out = array();
		foreach ( bwts()->conditions()->all() as $id => $condition ) {
			$out[] = array(
				'id'     => $id,
				'label'  => $condition->label(),
				'group'  => $condition->group(),
				'fields' => $condition->fields(),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * GET /settings.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_settings(): \WP_REST_Response {
		return rest_ensure_response( Settings::all() );
	}

	/**
	 * PUT /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_json_params();
		return rest_ensure_response( Settings::save( is_array( $params ) ? $params : (array) $request->get_params() ) );
	}
}
