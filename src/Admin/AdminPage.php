<?php
/**
 * Admin screen.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Admin;

use Beziworld\TableRateShipping\Plugin;
use Beziworld\TableRateShipping\Rest\Controller;
use Beziworld\TableRateShipping\Settings\Settings;
use Beziworld\TableRateShipping\Shipping\MethodConfig;
use Beziworld\TableRateShipping\Support\Templates;
use Beziworld\TableRateShipping\Transfer\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce > Conditional Shipping Rules: one sidebar entry, every screen is a
 * tab. Views are templates in templates/admin/, overridable by the theme.
 */
class AdminPage {

	public const SLUG = 'bwts';

	/**
	 * Author details shown on the "About the author" tab. Shown only, never sent anywhere.
	 */
	private const ABOUT = array(
		'company'   => 'Beziworld Kamil Ćwiertnia',
		'address'   => 'Mucharz 243, 34-106 Mucharz',
		'ids'       => 'NIP: 9452194786 · Regon: 364457565',
		'email'     => 'biuro@beziworld.eu',
		'site'      => 'https://beziworld.eu/',
		'product'   => 'https://beziworld.eu/projekty/conditional-shipping-rules',
		'support'   => 'https://beziworld.eu/#kontakt',
		'recipient' => 'Beziworld Kamil Ćwiertnia',
		'account'   => '81 1020 1433 0000 1902 0168 0610',
		'iban'      => 'PL81 1020 1433 0000 1902 0168 0610',
		'swift'     => 'BPKOPLPW',
	);

	/**
	 * Hook suffix of the screen.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Registers the menu entry, assets, form handlers and plugin links.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BWTS_FILE ), array( self::class, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
		foreach ( array( 'save_method', 'method_action', 'add_method', 'save_settings', 'export', 'import', 'migrate' ) as $action ) {
			add_action( 'admin_post_bwts_' . $action, array( self::class, 'handle_' . $action ) );
		}
	}

	/**
	 * Author details.
	 *
	 * @return array<string, string>
	 */
	public static function about(): array {
		return self::ABOUT;
	}

	/**
	 * Address of a tab.
	 *
	 * @param string               $tab  Tab.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( string $tab = 'methods', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Adds the submenu under WooCommerce.
	 */
	public static function menu(): void {
		$hook       = add_submenu_page(
			'woocommerce',
			__( 'Conditional Shipping Rules', 'beziworld-conditional-shipping-rules' ),
			__( 'Conditional Shipping Rules', 'beziworld-conditional-shipping-rules' ),
			Plugin::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Link in the plugins list.
	 *
	 * @param mixed $links Links.
	 * @return mixed
	 */
	public static function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Shipping methods', 'beziworld-conditional-shipping-rules' ) ) );
		return $links;
	}

	/**
	 * "About the author" link in the plugin row.
	 *
	 * @param mixed $meta Row meta.
	 * @param mixed $file Plugin file.
	 * @return mixed
	 */
	public static function row_meta( $meta, $file ) {
		if ( ! is_array( $meta ) || plugin_basename( BWTS_FILE ) !== $file || ! current_user_can( Plugin::capability() ) ) {
			return $meta;
		}
		$meta[] = sprintf( '<a href="%s">%s</a>', esc_url( self::url( 'about' ) ), esc_html__( 'About the author', 'beziworld-conditional-shipping-rules' ) );
		return $meta;
	}

	/**
	 * Registered tabs.
	 *
	 * @return array<string, array<string, mixed>> Tab id => label, template, hidden.
	 */
	public static function tabs(): array {
		$tabs = array(
			'methods'  => array(
				'label'    => __( 'Shipping methods', 'beziworld-conditional-shipping-rules' ),
				'template' => 'admin/tabs/methods.php',
			),
			'editor'   => array(
				'label'    => __( 'Rule editor', 'beziworld-conditional-shipping-rules' ),
				'template' => 'admin/tabs/editor.php',
				'hidden'   => true,
			),
			'notice'   => array(
				'label'    => __( 'Free shipping notice', 'beziworld-conditional-shipping-rules' ),
				'template' => 'admin/tabs/notice.php',
			),
			'transfer' => array(
				'label'    => __( 'Import and export', 'beziworld-conditional-shipping-rules' ),
				'template' => 'admin/tabs/transfer.php',
			),
			'settings' => array(
				'label'    => __( 'Settings', 'beziworld-conditional-shipping-rules' ),
				'template' => 'admin/tabs/settings.php',
			),
			'about'    => array(
				'label'    => __( 'About the author', 'beziworld-conditional-shipping-rules' ),
				'template' => 'admin/tabs/about.php',
			),
		);

		/**
		 * Filters the tabs of the admin screen. Each tab has a label and a
		 * template (relative to templates/) or a callback printing the content.
		 *
		 * @param array $tabs Tabs.
		 */
		return (array) apply_filters( 'bwts/admin_tabs', $tabs );
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	public static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'methods';
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'methods';
	}

	/**
	 * Instance being edited, from the query string.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function current_instance(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		$id = isset( $_GET['instance'] ) ? absint( $_GET['instance'] ) : 0;
		return $id ? bwts()->methods()->find( $id ) : null;
	}

	/**
	 * Option lists of the editor fields.
	 *
	 * @param array<string, mixed>|null $config Configuration whose selected products need labels.
	 * @return array<string, array<int, array{v: string, l: string}>>
	 */
	public static function sources( ?array $config = null ): array {
		$pairs = static function ( array $map ): array {
			$out = array();
			foreach ( $map as $value => $label ) {
				$out[] = array(
					'v' => (string) $value,
					'l' => (string) $label,
				);
			}
			return $out;
		};

		$classes = array( '0' => __( 'No shipping class', 'beziworld-conditional-shipping-rules' ) );
		foreach ( WC()->shipping()->get_shipping_classes() as $class ) {
			$classes[ (string) $class->term_id ] = (string) $class->name;
		}

		$terms = static function ( string $taxonomy, bool $tree ): array {
			$list = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'number'     => 1000,
					'orderby'    => 'name',
				)
			);
			$out  = array();
			if ( ! is_array( $list ) ) {
				return $out;
			}
			if ( ! $tree ) {
				foreach ( $list as $term ) {
					$out[ (string) $term->term_id ] = (string) $term->name;
				}
				return $out;
			}
			$by_parent = array();
			foreach ( $list as $term ) {
				$by_parent[ (int) $term->parent ][] = $term;
			}
			$walk = static function ( int $parent, string $prefix ) use ( &$walk, $by_parent, &$out ): void {
				foreach ( $by_parent[ $parent ] ?? array() as $term ) {
					$out[ (string) $term->term_id ] = $prefix . $term->name;
					$walk( (int) $term->term_id, $prefix . $term->name . ' > ' );
				}
			};
			$walk( 0, '' );
			return $out;
		};

		$roles = array( 'guest' => __( 'Guest (not logged in)', 'beziworld-conditional-shipping-rules' ) );
		foreach ( wp_roles()->get_names() as $role => $name ) {
			$roles[ (string) $role ] = translate_user_role( (string) $name );
		}

		$days = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$days[ (string) $i ] = (string) wp_date( 'l', strtotime( 'monday this week +' . ( $i - 1 ) . ' days' ) );
		}

		$products = array();
		foreach ( (array) ( $config['rules'] ?? array() ) as $rule ) {
			foreach ( (array) ( $rule['conditions'] ?? array() ) as $condition ) {
				if ( 'product' === ( $condition['type'] ?? '' ) ) {
					foreach ( (array) ( $condition['values'] ?? array() ) as $id ) {
						$product = wc_get_product( (int) $id );
						if ( $product ) {
							$products[ (string) (int) $id ] = wp_strip_all_tags( $product->get_formatted_name() );
						}
					}
				}
			}
		}

		$sources = array(
			'classes'    => $pairs( $classes ),
			'categories' => $pairs( $terms( 'product_cat', true ) ),
			'tags'       => $pairs( $terms( 'product_tag', false ) ),
			'roles'      => $pairs( $roles ),
			'stock'      => $pairs( wc_get_product_stock_status_options() ),
			'days'       => $pairs( $days ),
			'products'   => $pairs( $products ),
		);

		/**
		 * Filters the option lists of the rule editor fields.
		 *
		 * @param array $sources Source => list of { v, l }.
		 */
		return (array) apply_filters( 'bwts/editor_sources', $sources );
	}

	/**
	 * Loads assets on the plugin screen.
	 *
	 * @param mixed $hook Hook suffix.
	 */
	public static function assets( $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'bwts-admin-ui', BWTS_URL . 'assets/admin/beziworld-admin-ui.css', array(), BWTS_VERSION );
		wp_enqueue_script( 'bwts-admin-ui', BWTS_URL . 'assets/admin/beziworld-admin-ui.js', array(), BWTS_VERSION, true );
		wp_enqueue_style( 'bwts-admin', BWTS_URL . 'assets/admin/app.css', array( 'bwts-admin-ui' ), BWTS_VERSION );

		$deps = array( 'wp-api-fetch', 'wp-i18n' );
		$tab  = self::current_tab();
		if ( 'editor' === $tab ) {
			wp_enqueue_style( 'woocommerce_admin_styles' );
			wp_enqueue_script( 'wc-enhanced-select' );
			$deps[] = 'wc-enhanced-select';
		}
		wp_enqueue_script( 'bwts-admin', BWTS_URL . 'assets/admin/app.js', $deps, BWTS_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'bwts-admin', 'beziworld-conditional-shipping-rules', BWTS_DIR . 'languages' );

		$data = array(
			'restPath' => '/' . Controller::NAMESPACE_ROUTE,
			'tab'      => $tab,
		);
		if ( 'editor' === $tab ) {
			$instance   = self::current_instance();
			$conditions = array();
			foreach ( bwts()->conditions()->all() as $id => $condition ) {
				$conditions[] = array(
					'id'     => $id,
					'label'  => $condition->label(),
					'group'  => $condition->group(),
					'fields' => $condition->fields(),
				);
			}
			$data = array_merge(
				$data,
				array(
					'instance'   => null === $instance ? 0 : (int) $instance['instance_id'],
					'rules'      => null === $instance ? array() : array_values( (array) $instance['config']['rules'] ),
					'conditions' => $conditions,
					'groups'     => bwts()->conditions()->groups(),
					'sources'    => self::sources( null === $instance ? null : (array) $instance['config'] ),
					'bases'      => MethodConfig::bases(),
					'actions'    => MethodConfig::actions(),
					'currency'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
					'decimal'    => wc_get_price_decimal_separator(),
				)
			);
		}

		/**
		 * Filters the data passed to the admin script as window.bwtsAdmin.
		 *
		 * @param array $data Data.
		 */
		$data = (array) apply_filters( 'bwts/admin_script_data', $data );
		wp_add_inline_script( 'bwts-admin', 'window.bwtsAdmin = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Prints the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage shipping rules.', 'beziworld-conditional-shipping-rules' ) );
		}
		$tab      = self::current_tab();
		$tabs     = self::tabs();
		$instance = 'editor' === $tab ? self::current_instance() : null;
		if ( null !== $instance ) {
			$tabs['editor']['hidden']   = false;
			$tabs['editor']['instance'] = (int) $instance['instance_id'];
			/* translators: %s: method title. */
			$tabs['editor']['label'] = sprintf( __( 'Edit: %s', 'beziworld-conditional-shipping-rules' ), wp_html_excerpt( (string) $instance['config']['title'], 28, '...' ) );
		}
		$args = array(
			'tab'     => $tab,
			'tabs'    => $tabs,
			'notice'  => self::notice(),
			'about'   => self::ABOUT,
			'version' => BWTS_VERSION,
		);
		Templates::render( 'admin/header.php', $args );

		$args = array_merge( $args, self::tab_args( $tab, $instance ) );
		if ( isset( $tabs[ $tab ]['callback'] ) && is_callable( $tabs[ $tab ]['callback'] ) ) {
			call_user_func( $tabs[ $tab ]['callback'], $args );
		} elseif ( ! empty( $tabs[ $tab ]['template'] ) ) {
			Templates::render( (string) $tabs[ $tab ]['template'], $args );
		}

		/**
		 * Fires after the content of a tab.
		 *
		 * @param string $tab  Tab id.
		 * @param array  $args Template variables.
		 */
		do_action( 'bwts/admin/after_tab', $tab, $args );
		Templates::render( 'admin/footer.php', $args );
	}

	/**
	 * Template variables of a tab.
	 *
	 * @param string                    $tab      Tab.
	 * @param array<string, mixed>|null $instance Edited instance.
	 * @return array<string, mixed>
	 */
	private static function tab_args( string $tab, ?array $instance ): array {
		switch ( $tab ) {
			case 'methods':
				$zones = array();
				foreach ( bwts()->methods()->zones() as $zone_id => $zone ) {
					$zones[ (int) $zone_id ] = 0 === (int) $zone_id ? __( 'Locations not covered by your other zones', 'beziworld-conditional-shipping-rules' ) : (string) $zone->get_zone_name();
				}
				return array(
					'instances' => bwts()->methods()->instances(),
					'zones'     => $zones,
				);
			case 'editor':
				return array(
					'instance'     => $instance,
					'calculations' => MethodConfig::calculations(),
					'scopes'       => MethodConfig::scopes(),
					'countries'    => WC()->countries->get_countries(),
					'roles'        => self::sources()['roles'],
				);
			case 'transfer':
				$zones = array();
				foreach ( bwts()->methods()->zones() as $zone_id => $zone ) {
					$zones[ (int) $zone_id ] = 0 === (int) $zone_id ? __( 'Locations not covered by your other zones', 'beziworld-conditional-shipping-rules' ) : (string) $zone->get_zone_name();
				}
				return array(
					'instances' => bwts()->methods()->instances(),
					'zones'     => $zones,
					'fs'        => bwts()->transfer()->detect_flexible_shipping(),
				);
			case 'notice':
			case 'settings':
				return array( 'settings' => Settings::all() );
			default:
				return array();
		}
	}

	/**
	 * Notice for the current request.
	 *
	 * @return array{type: string, message: string, details?: array<int, string>}|null
	 */
	private static function notice(): ?array {
		$key    = 'bwts_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) ) {
			delete_transient( $key );
			return $notice;
		}
		return null;
	}

	/**
	 * Stores a notice for the next screen.
	 *
	 * @param string             $type    success, error, warn or info.
	 * @param string             $message Message.
	 * @param array<int, string> $details Extra lines, for example import warnings.
	 */
	public static function flash( string $type, string $message, array $details = array() ): void {
		set_transient(
			'bwts_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
				'details' => array_map( 'sanitize_text_field', $details ),
			),
			MINUTE_IN_SECONDS * 5
		);
	}

	/**
	 * Stops the request when the user lacks the plugin capability.
	 */
	private static function guard(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage shipping rules.', 'beziworld-conditional-shipping-rules' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Saves the editor form.
	 */
	public static function handle_save_method(): void {
		self::guard();
		check_admin_referer( 'bwts_save_method' );
		$id = isset( $_POST['instance_id'] ) ? absint( $_POST['instance_id'] ) : 0;
		if ( null === bwts()->methods()->find( $id ) ) {
			self::flash( 'error', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ) );
			wp_safe_redirect( self::url() );
			exit;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised field by field in MethodConfig::sanitize().
		$raw = isset( $_POST['config'] ) && is_array( $_POST['config'] ) ? wp_unslash( $_POST['config'] ) : array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded and sanitised in MethodConfig::sanitize_rule().
		$json = isset( $_POST['rules_json'] ) ? (string) wp_unslash( $_POST['rules_json'] ) : '';
		if ( '' !== $json ) {
			$rules        = json_decode( $json, true );
			$raw['rules'] = is_array( $rules ) ? $rules : array();
		} else {
			$raw['rules'] = bwts()->methods()->get( $id )['rules'];
		}
		foreach ( array( 'free_coupon', 'requires_coupon', 'costs_include_tax', 'notice' ) as $flag ) {
			$raw[ $flag ] = ! empty( $raw[ $flag ] ) && '0' !== $raw[ $flag ];
		}
		bwts()->methods()->save( $id, $raw );
		if ( isset( $_POST['enabled'] ) ) {
			bwts()->methods()->set_enabled( $id, '1' === sanitize_key( wp_unslash( $_POST['enabled'] ) ) );
		}
		self::flash( 'success', __( 'Shipping method saved.', 'beziworld-conditional-shipping-rules' ) );
		wp_safe_redirect( self::url( 'editor', array( 'instance' => $id ) ) );
		exit;
	}

	/**
	 * Row actions of the method list.
	 */
	public static function handle_method_action(): void {
		self::guard();
		check_admin_referer( 'bwts_method_action' );
		$id     = isset( $_POST['instance_id'] ) ? absint( $_POST['instance_id'] ) : 0;
		$action = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$target = self::url();
		if ( null === bwts()->methods()->find( $id ) ) {
			self::flash( 'error', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ) );
			wp_safe_redirect( $target );
			exit;
		}
		switch ( $action ) {
			case 'duplicate':
				$new = bwts()->methods()->duplicate( $id );
				if ( is_wp_error( $new ) ) {
					self::flash( 'error', $new->get_error_message() );
				} else {
					self::flash( 'success', __( 'Method duplicated. The copy is disabled until you enable it.', 'beziworld-conditional-shipping-rules' ) );
					$target = self::url( 'editor', array( 'instance' => (int) $new ) );
				}
				break;
			case 'enable':
			case 'disable':
				bwts()->methods()->set_enabled( $id, 'enable' === $action );
				self::flash( 'success', 'enable' === $action ? __( 'Method enabled.', 'beziworld-conditional-shipping-rules' ) : __( 'Method disabled.', 'beziworld-conditional-shipping-rules' ) );
				break;
			case 'delete':
				bwts()->methods()->delete( $id );
				self::flash( 'success', __( 'Method deleted.', 'beziworld-conditional-shipping-rules' ) );
				break;
		}
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Adds a method to a zone.
	 */
	public static function handle_add_method(): void {
		self::guard();
		check_admin_referer( 'bwts_add_method' );
		$zone  = isset( $_POST['zone_id'] ) ? absint( $_POST['zone_id'] ) : 0;
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$id    = bwts()->methods()->create(
			$zone,
			array(
				'title' => '' !== $title ? $title : __( 'Shipping', 'beziworld-conditional-shipping-rules' ),
				'rules' => MethodConfig::starter_rules(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			self::flash( 'error', $id->get_error_message() );
			wp_safe_redirect( self::url() );
			exit;
		}
		self::flash( 'success', __( 'Method added with example rules. Adjust them and save.', 'beziworld-conditional-shipping-rules' ) );
		wp_safe_redirect( self::url( 'editor', array( 'instance' => (int) $id ) ) );
		exit;
	}

	/**
	 * Saves the settings and notice forms.
	 */
	public static function handle_save_settings(): void {
		self::guard();
		check_admin_referer( 'bwts_save_settings' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised in Settings::sanitize().
		$raw = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
		Settings::save( $raw );
		self::flash( 'success', __( 'Settings saved.', 'beziworld-conditional-shipping-rules' ) );
		$tab = isset( $_POST['bwts_tab'] ) && 'notice' === sanitize_key( wp_unslash( $_POST['bwts_tab'] ) ) ? 'notice' : 'settings';
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Downloads an export.
	 */
	public static function handle_export(): void {
		self::guard();
		check_admin_referer( 'bwts_export' );
		$raw    = isset( $_GET['instances'] ) ? sanitize_text_field( wp_unslash( $_GET['instances'] ) ) : '';
		$ids    = array_filter( array_map( 'absint', explode( ',', $raw ) ) );
		$format = isset( $_GET['format'] ) && 'csv' === sanitize_key( wp_unslash( $_GET['format'] ) ) ? 'csv' : 'json';
		$name   = 'bwts-shipping-' . ( $ids ? implode( '-', $ids ) : 'all' ) . '-' . gmdate( 'Ymd' );
		nocache_headers();
		if ( 'csv' === $format ) {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name . '.csv' ) . '"' );
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the CSV download.
			if ( false !== $out ) {
				fwrite( $out, bwts()->transfer()->export_csv( $ids ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming the CSV download.
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming the CSV download.
			}
			exit;
		}
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name . '.json' ) . '"' );
		echo wp_json_encode( bwts()->transfer()->export( $ids ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Imports an uploaded or pasted file.
	 */
	public static function handle_import(): void {
		self::guard();
		check_admin_referer( 'bwts_import' );
		$content = '';
		$file    = isset( $_FILES['bwts_file']['tmp_name'] ) ? sanitize_text_field( (string) $_FILES['bwts_file']['tmp_name'] ) : '';
		if ( '' !== $file && is_uploaded_file( $file ) && filesize( $file ) < 5 * MB_IN_BYTES ) {
			$content = Transfer::sanitize_document( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Small uploaded file.
		}
		if ( '' === trim( $content ) && isset( $_POST['bwts_paste'] ) ) {
			$content = Transfer::sanitize_document( (string) wp_unslash( $_POST['bwts_paste'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised by Transfer::sanitize_document().
		}
		$target   = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : 'zone';
		$target   = in_array( $target, array( 'replace', 'zone', 'original' ), true ) ? $target : 'zone';
		$id       = 'replace' === $target ? ( isset( $_POST['instance_id'] ) ? absint( $_POST['instance_id'] ) : 0 ) : ( isset( $_POST['zone_id'] ) ? absint( $_POST['zone_id'] ) : 0 );
		$enabled  = ! empty( $_POST['enabled'] );
		$transfer = bwts()->transfer();
		$parsed   = $transfer->parse( $content );
		if ( is_wp_error( $parsed ) ) {
			self::flash( 'error', $parsed->get_error_message() );
			wp_safe_redirect( self::url( 'transfer' ) );
			exit;
		}
		$written = $transfer->apply( $parsed, $target, $id, $enabled );
		if ( is_wp_error( $written ) ) {
			self::flash( 'error', $written->get_error_message(), $transfer->warnings() );
			wp_safe_redirect( self::url( 'transfer' ) );
			exit;
		}
		/* translators: %d: number of methods. */
		self::flash( 'success', sprintf( _n( '%d shipping method imported.', '%d shipping methods imported.', count( $written ), 'beziworld-conditional-shipping-rules' ), count( $written ) ), $transfer->warnings() );
		wp_safe_redirect( 1 === count( $written ) ? self::url( 'editor', array( 'instance' => (int) $written[0] ) ) : self::url() );
		exit;
	}

	/**
	 * Copies detected Flexible Shipping methods.
	 */
	public static function handle_migrate(): void {
		self::guard();
		check_admin_referer( 'bwts_migrate' );
		$keys     = isset( $_POST['keys'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['keys'] ) ) : array();
		$enabled  = ! empty( $_POST['enabled'] );
		if ( empty( $keys ) ) {
			self::flash( 'warn', __( 'Choose at least one method to copy.', 'beziworld-conditional-shipping-rules' ) );
			wp_safe_redirect( self::url( 'transfer' ) );
			exit;
		}
		$transfer = bwts()->transfer();
		$created  = $transfer->migrate_flexible_shipping( $keys, $enabled );
		/* translators: %d: number of methods. */
		self::flash( 'success', sprintf( _n( '%d Flexible Shipping method copied. Compare the results in the cart, then disable the old method.', '%d Flexible Shipping methods copied. Compare the results in the cart, then disable the old methods.', count( $created ), 'beziworld-conditional-shipping-rules' ), count( $created ) ), $transfer->warnings() );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Address of a GET action with a nonce (downloads).
	 *
	 * @param string               $action Action without prefix.
	 * @param array<string, mixed> $args   Arguments.
	 * @return string
	 */
	public static function action_url( string $action, array $args = array() ): string {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'bwts_' . $action ), $args ), admin_url( 'admin-post.php' ) ), 'bwts_' . $action );
	}
}
