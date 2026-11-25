<?php
/**
 * WP-CLI commands.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Cli;

use Beziworld\TableRateShipping\Shipping\MethodConfig;
use Beziworld\TableRateShipping\Shipping\Simulator;

defined( 'ABSPATH' ) || exit;

/**
 * Manages table rate shipping methods from the command line.
 */
class Command {

	/**
	 * Registers the command.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'bwts', self::class );
		}
	}

	/**
	 * Lists the table rate methods of all zones.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function list_( $args, $assoc ): void {
		$rows = array();
		foreach ( bwts()->methods()->instances() as $instance ) {
			$rows[] = array(
				'instance' => $instance['instance_id'],
				'zone'     => $instance['zone_name'],
				'title'    => $instance['config']['title'],
				'enabled'  => $instance['enabled'] ? 'yes' : 'no',
				'rules'    => count( (array) $instance['config']['rules'] ),
				'mode'     => $instance['config']['calculation'],
				'free'     => $instance['config']['free_threshold'],
			);
		}
		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'instance', 'zone', 'title', 'enabled', 'rules', 'mode', 'free' ) );
	}

	/**
	 * Adds a table rate method with example rules to a zone.
	 *
	 * ## OPTIONS
	 *
	 * <zone>
	 * : Zone id, 0 for locations not covered by other zones.
	 *
	 * [--title=<title>]
	 * : Method title.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function add( $args, $assoc ): void {
		$config = array( 'rules' => MethodConfig::starter_rules() );
		if ( ! empty( $assoc['title'] ) ) {
			$config['title'] = (string) $assoc['title'];
		}
		$id = bwts()->methods()->create( (int) $args[0], $config, true );
		if ( is_wp_error( $id ) ) {
			\WP_CLI::error( $id->get_error_message() );
		}
		\WP_CLI::success( sprintf( 'Method %d added.', (int) $id ) );
	}

	/**
	 * Exports methods as JSON or their rules as CSV.
	 *
	 * ## OPTIONS
	 *
	 * [<instance>...]
	 * : Instance ids; all methods when omitted.
	 *
	 * [--format=<format>]
	 * : json or csv.
	 * ---
	 * default: json
	 * ---
	 *
	 * [--save]
	 * : Save to a file with an unguessable name in the protected
	 * beziworld-conditional-shipping-rules folder of the uploads
	 * directory instead of printing to the output.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function export( $args, $assoc ): void {
		$ids  = array_map( 'absint', $args );
		$data = 'csv' === ( $assoc['format'] ?? 'json' ) ? bwts()->transfer()->export_csv( $ids ) : (string) wp_json_encode( bwts()->transfer()->export( $ids ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( isset( $assoc['save'] ) ) {
			$path = self::save_export( $data, 'csv' === ( $assoc['format'] ?? 'json' ) ? 'csv' : 'json' );
			if ( is_wp_error( $path ) ) {
				\WP_CLI::error( $path->get_error_message() );
			}
			\WP_CLI::success( sprintf( 'Written to %s.', $path ) );
			return;
		}
		\WP_CLI::line( $data );
	}

	/**
	 * Writes an export to the private folder of the plugin in the uploads directory.
	 *
	 * The folder is created on demand and protected from direct web access
	 * with an index file and a deny rule; the file name carries a random
	 * suffix so it cannot be guessed.
	 *
	 * @param string $data      Export content.
	 * @param string $extension json or csv.
	 * @return string|\WP_Error Absolute path of the written file.
	 */
	private static function save_export( string $data, string $extension ) {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new \WP_Error( 'bwts_uploads', (string) $uploads['error'] );
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'beziworld-conditional-shipping-rules';
		if ( ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'bwts_dir', 'The export folder cannot be created.' );
		}
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return new \WP_Error( 'bwts_fs', 'The filesystem is not available.' );
		}
		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $name => $content ) {
			if ( ! $wp_filesystem->exists( $dir . '/' . $name ) ) {
				$wp_filesystem->put_contents( $dir . '/' . $name, $content, FS_CHMOD_FILE );
			}
		}
		$path = $dir . '/bwts-shipping-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 20, false ) . '.' . $extension;
		if ( ! $wp_filesystem->put_contents( $path, $data, FS_CHMOD_FILE ) ) {
			return new \WP_Error( 'bwts_write', 'The export file cannot be written.' );
		}
		return $path;
	}

	/**
	 * Imports a JSON or CSV file (this plugin or Flexible Shipping formats).
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : File path.
	 *
	 * [--zone=<zone>]
	 * : Add new methods to this zone.
	 *
	 * [--replace=<instance>]
	 * : Replace the configuration of this instance with the first method of the file.
	 *
	 * [--original-zones]
	 * : Add new methods to the zones with the names stored in the export.
	 *
	 * [--enable]
	 * : Enable new methods right away (they start disabled).
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function import( $args, $assoc ): void {
		$file = (string) $args[0];
		if ( ! is_readable( $file ) ) {
			\WP_CLI::error( 'The file cannot be read.' );
		}
		$transfer = bwts()->transfer();
		$parsed   = $transfer->parse( (string) file_get_contents( $file ), $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file given by the operator.
		if ( is_wp_error( $parsed ) ) {
			\WP_CLI::error( $parsed->get_error_message() );
		}
		if ( isset( $assoc['replace'] ) ) {
			$written = $transfer->apply( $parsed, 'replace', (int) $assoc['replace'] );
		} elseif ( isset( $assoc['original-zones'] ) ) {
			$written = $transfer->apply( $parsed, 'original', 0, isset( $assoc['enable'] ) );
		} else {
			$written = $transfer->apply( $parsed, 'zone', (int) ( $assoc['zone'] ?? 0 ), isset( $assoc['enable'] ) );
		}
		if ( is_wp_error( $written ) ) {
			\WP_CLI::error( $written->get_error_message() );
		}
		foreach ( $transfer->warnings() as $warning ) {
			\WP_CLI::warning( $warning );
		}
		\WP_CLI::success( sprintf( 'Imported into: %s.', implode( ', ', $written ) ) );
	}

	/**
	 * Copies Flexible Shipping methods into table rate methods in the same zones.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only list the methods that would be copied.
	 *
	 * [--enable]
	 * : Enable the copies right away (they start disabled).
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function migrate( $args, $assoc ): void {
		$found = bwts()->transfer()->detect_flexible_shipping();
		if ( empty( $found ) ) {
			\WP_CLI::success( 'No Flexible Shipping methods found.' );
			return;
		}
		$rows = array();
		foreach ( $found as $method ) {
			$rows[] = array(
				'key'   => $method['key'],
				'zone'  => $method['zone_name'],
				'title' => $method['title'],
				'rules' => $method['rules'],
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'zone', 'title', 'rules' ) );
		if ( isset( $assoc['dry-run'] ) ) {
			return;
		}
		$created = bwts()->transfer()->migrate_flexible_shipping( array(), isset( $assoc['enable'] ) );
		foreach ( bwts()->transfer()->warnings() as $warning ) {
			\WP_CLI::warning( $warning );
		}
		\WP_CLI::success( sprintf( 'Created methods: %s.', implode( ', ', $created ) ) );
	}

	/**
	 * Calculates a method for products and an address, with the rule trace.
	 *
	 * ## OPTIONS
	 *
	 * <instance>
	 * : Instance id.
	 *
	 * --products=<products>
	 * : Comma separated product ids or SKUs with optional quantity, e.g. 12:2,ABC-1:1.
	 *
	 * [--country=<country>]
	 * : Country code.
	 *
	 * [--postcode=<postcode>]
	 * : Postcode.
	 *
	 * [--city=<city>]
	 * : City.
	 *
	 * [--coupons=<coupons>]
	 * : Comma separated coupon codes.
	 *
	 * [--roles=<roles>]
	 * : Comma separated user roles.
	 *
	 * @param array<int, string>    $args  Positional arguments.
	 * @param array<string, string> $assoc Options.
	 */
	public function simulate( $args, $assoc ): void {
		$id    = (int) $args[0];
		$found = bwts()->methods()->find( $id );
		if ( null === $found ) {
			\WP_CLI::error( 'The shipping method does not exist.' );
		}
		$items = array();
		foreach ( array_filter( explode( ',', (string) $assoc['products'] ) ) as $part ) {
			$bits    = explode( ':', trim( $part ) );
			$items[] = array(
				'product_id' => ctype_digit( $bits[0] ) ? (int) $bits[0] : 0,
				'sku'        => ctype_digit( $bits[0] ) ? '' : $bits[0],
				'quantity'   => isset( $bits[1] ) ? (float) $bits[1] : 1,
			);
		}
		$package = Simulator::package(
			$items,
			array(
				'country'  => (string) ( $assoc['country'] ?? '' ),
				'postcode' => (string) ( $assoc['postcode'] ?? '' ),
				'city'     => (string) ( $assoc['city'] ?? '' ),
			),
			array_filter( explode( ',', (string) ( $assoc['coupons'] ?? '' ) ) )
		);
		$out    = Simulator::run( (array) $found['config'], $package, array_filter( explode( ',', (string) ( $assoc['roles'] ?? '' ) ) ), $id );
		$result = $out['result'];
		\WP_CLI::line( sprintf( 'Available: %s', $result['available'] ? 'yes' : 'no (' . $result['reason'] . ')' ) );
		\WP_CLI::line( sprintf( 'Cost: %s%s', wc_format_decimal( (string) $result['cost'], wc_get_price_decimals() ), $result['free'] ? ' (free: ' . $result['free_reason'] . ')' : '' ) );
		foreach ( $out['debug']['parts'] as $part ) {
			if ( '' !== $part['label'] ) {
				\WP_CLI::line( '[' . $part['label'] . ']' );
			}
			foreach ( $part['rules'] as $rule ) {
				\WP_CLI::line( sprintf( '  #%d %s: %s %s', $rule['index'], $rule['label'], $rule['status'], $rule['cost'] ) );
				foreach ( $rule['conditions'] as $condition ) {
					\WP_CLI::line( sprintf( '      %s %s: %s', $condition['ok'] ? '+' : '-', $condition['label'], $condition['observed'] ) );
				}
			}
		}
	}
}
