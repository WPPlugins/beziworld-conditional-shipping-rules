<?php
/**
 * Import and export of methods and rules.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping\Transfer;

use Beziworld\TableRateShipping\Rules\ConditionRegistry;
use Beziworld\TableRateShipping\Shipping\MethodConfig;
use Beziworld\TableRateShipping\Shipping\MethodRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Exports methods as JSON or rules as CSV and imports both formats, plus
 * the rule table formats of Flexible Shipping (JSON rules table, method
 * export and the semicolon separated CSV).
 */
class Transfer {

	public const FORMAT = 'bwts-table-rate';

	/**
	 * CSV columns of the rule export.
	 */
	public const CSV_COLUMNS = array( 'method', 'rule_id', 'enabled', 'label', 'match', 'action', 'conditions', 'cost_fixed', 'cost_percent', 'cost_min', 'cost_max', 'steps' );

	/**
	 * Repository.
	 *
	 * @var MethodRepository
	 */
	private $methods;

	/**
	 * Conditions.
	 *
	 * @var ConditionRegistry
	 */
	private $conditions;

	/**
	 * Warnings of the last conversion.
	 *
	 * @var array<int, string>
	 */
	private $warnings = array();

	/**
	 * Constructor.
	 *
	 * @param MethodRepository  $methods    Repository.
	 * @param ConditionRegistry $conditions Conditions.
	 */
	public function __construct( MethodRepository $methods, ConditionRegistry $conditions ) {
		$this->methods    = $methods;
		$this->conditions = $conditions;
	}

	/**
	 * Records a warning as plain text.
	 *
	 * Warnings may quote identifiers taken from the imported file, so every
	 * message is sanitised before it is stored.
	 *
	 * @param string $message Message.
	 */
	private function warn( string $message ): void {
		$this->warnings[] = sanitize_text_field( $message );
	}

	/**
	 * Warnings collected by the last import or conversion.
	 *
	 * @return array<int, string>
	 */
	public function warnings(): array {
		return array_values( array_unique( $this->warnings ) );
	}

	/**
	 * JSON export document.
	 *
	 * @param array<int, int> $instance_ids Instances, empty for all.
	 * @return array<string, mixed>
	 */
	public function export( array $instance_ids = array() ): array {
		$methods = array();
		foreach ( $this->methods->instances() as $id => $instance ) {
			if ( $instance_ids && ! in_array( (int) $id, array_map( 'intval', $instance_ids ), true ) ) {
				continue;
			}
			$methods[] = array(
				'instance_id' => (int) $id,
				'zone'        => array(
					'id'   => (int) $instance['zone_id'],
					'name' => (string) $instance['zone_name'],
				),
				'enabled'     => (bool) $instance['enabled'],
				'config'      => $instance['config'],
			);
		}
		return array(
			'format'   => self::FORMAT,
			'version'  => 1,
			'plugin'   => BWTS_VERSION,
			'exported' => gmdate( 'c' ),
			'methods'  => $methods,
		);
	}

	/**
	 * CSV export of the rules of one or more instances.
	 *
	 * @param array<int, int> $instance_ids Instances, empty for all.
	 * @return string
	 */
	public function export_csv( array $instance_ids = array() ): string {
		$handle = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory buffer.
		if ( false === $handle ) {
			return '';
		}
		fputcsv( $handle, self::CSV_COLUMNS, ',', '"', '\\' );
		foreach ( $this->export( $instance_ids )['methods'] as $method ) {
			foreach ( (array) $method['config']['rules'] as $rule ) {
				fputcsv(
					$handle,
					array_map(
						array( self::class, 'csv_cell' ),
						array(
							(string) $method['config']['title'],
							(string) $rule['id'],
							$rule['enabled'] ? '1' : '0',
							(string) $rule['label'],
							(string) $rule['match'],
							(string) $rule['action'],
							(string) wp_json_encode( $rule['conditions'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
							(string) $rule['cost']['fixed'],
							(string) $rule['cost']['percent'],
							(string) $rule['cost']['min'],
							(string) $rule['cost']['max'],
							(string) wp_json_encode( $rule['cost']['steps'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
						)
					),
					',',
					'"',
					'\\'
				);
			}
		}
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory buffer.
		return "\xEF\xBB\xBF" . $csv;
	}

	/**
	 * Neutralises spreadsheet formulas in a CSV cell; JSON and numbers stay intact.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function csv_cell( string $value ): string {
		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ? "'" . $value : $value;
	}

	/**
	 * Sanitises an uploaded or pasted import document.
	 *
	 * JSON is decoded and every string value is passed through
	 * wp_kses_post(), which keeps the markup allowed in method descriptions;
	 * CSV is treated as multi-line plain text. Each field is sanitised again
	 * by its own type in MethodConfig::sanitize() before it is saved.
	 *
	 * @param string $raw Raw document.
	 * @return string Sanitised document.
	 */
	public static function sanitize_document( string $raw ): string {
		$raw = trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', wp_check_invalid_utf8( $raw ) ) );
		if ( '' !== $raw && ( '{' === $raw[0] || '[' === $raw[0] ) ) {
			$data = json_decode( $raw, true );
			if ( is_array( $data ) ) {
				return (string) wp_json_encode( map_deep( $data, array( self::class, 'sanitize_value' ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			}
		}
		return sanitize_textarea_field( $raw );
	}

	/**
	 * Sanitises one scalar of a decoded JSON document.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function sanitize_value( $value ) {
		return is_string( $value ) ? wp_kses_post( $value ) : $value;
	}

	/**
	 * Parses an uploaded or pasted document into method configurations.
	 *
	 * Recognised: the plugin's JSON export, its rule CSV, Flexible Shipping
	 * rules table JSON ({"rules_table":{"rules":[...]}}), a plain rules array,
	 * Flexible Shipping method JSON exports and the Flexible Shipping CSV.
	 *
	 * @param string $content File content.
	 * @param string $name    File name, used to tell CSV from JSON.
	 * @return array<int, array<string, mixed>>|\WP_Error List of { config, zone, enabled, source }.
	 */
	public function parse( string $content, string $name = '' ) {
		$this->warnings = array();
		$content        = (string) preg_replace( '/^\xEF\xBB\xBF/', '', trim( $content ) );
		if ( '' === $content ) {
			return new \WP_Error( 'bwts_empty', __( 'The file is empty.', 'beziworld-conditional-shipping-rules' ) );
		}
		$first = $content[0];
		if ( '{' === $first || '[' === $first ) {
			$data = json_decode( $content, true );
			if ( ! is_array( $data ) ) {
				return new \WP_Error( 'bwts_json', __( 'The file is not valid JSON.', 'beziworld-conditional-shipping-rules' ) );
			}
			return $this->parse_json( $data );
		}
		unset( $name );
		return $this->parse_csv( $content );
	}

	/**
	 * Parses decoded JSON.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	private function parse_json( array $data ) {
		if ( self::FORMAT === ( $data['format'] ?? '' ) ) {
			$out = array();
			foreach ( (array) ( $data['methods'] ?? array() ) as $method ) {
				if ( is_array( $method ) && is_array( $method['config'] ?? null ) ) {
					$out[] = array(
						'config'  => MethodConfig::sanitize( $method['config'], $this->conditions ),
						'zone'    => (array) ( $method['zone'] ?? array() ),
						'enabled' => ! empty( $method['enabled'] ),
						'source'  => 'bwts',
					);
				}
			}
			return $out ? $out : new \WP_Error( 'bwts_nothing', __( 'The file contains no shipping methods.', 'beziworld-conditional-shipping-rules' ) );
		}
		if ( isset( $data['rules_table']['rules'] ) && is_array( $data['rules_table']['rules'] ) ) {
			return array( $this->from_fs_method( array( 'method_rules' => $data['rules_table']['rules'] ) ) );
		}
		if ( isset( $data['method_rules'] ) ) {
			return array( $this->from_fs_method( $data ) );
		}
		if ( isset( $data['rules'] ) && is_array( $data['rules'] ) && ! isset( $data['rules'][0]['condition_id'] ) ) {
			return array(
				array(
					'config'  => MethodConfig::sanitize( $data, $this->conditions ),
					'zone'    => array(),
					'enabled' => true,
					'source'  => 'bwts',
				),
			);
		}
		$list = array_values( $data );
		if ( $list && is_array( $list[0] ) ) {
			if ( isset( $list[0]['conditions'] ) || isset( $list[0]['cost_per_order'] ) ) {
				return array( $this->from_fs_method( array( 'method_rules' => $list ) ) );
			}
			if ( isset( $list[0]['method_rules'] ) || isset( $list[0]['method_title'] ) ) {
				$out = array();
				foreach ( $list as $method ) {
					if ( is_array( $method ) ) {
						$out[] = $this->from_fs_method( $method );
					}
				}
				return $out;
			}
		}
		return new \WP_Error( 'bwts_format', __( 'The file format was not recognised.', 'beziworld-conditional-shipping-rules' ) );
	}

	/**
	 * Reads CSV rows with header keys; the separator is detected.
	 *
	 * @param string $content CSV text.
	 * @return array<int, array<string, string>>
	 */
	public static function csv_rows( string $content ): array {
		$line      = strtok( $content, "\n" );
		$delimiter = substr_count( (string) $line, ';' ) > substr_count( (string) $line, ',' ) ? ';' : ',';
		$handle    = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory buffer.
		if ( false === $handle ) {
			return array();
		}
		fwrite( $handle, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory buffer.
		rewind( $handle );
		$header = fgetcsv( $handle, 0, $delimiter, '"', '\\' );
		$rows   = array();
		if ( is_array( $header ) ) {
			$header = array_map( 'trim', array_map( 'strval', $header ) );
			while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard CSV loop.
				if ( array( null ) === $row ) {
					continue;
				}
				$assoc = array();
				foreach ( $header as $i => $key ) {
					$value         = isset( $row[ $i ] ) ? (string) $row[ $i ] : '';
					$assoc[ $key ] = 0 === strpos( $value, "'" ) && isset( $value[1] ) && in_array( $value[1], array( '=', '+', '-', '@' ), true ) ? substr( $value, 1 ) : $value;
				}
				$rows[] = $assoc;
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory buffer.
		return $rows;
	}

	/**
	 * Parses CSV text.
	 *
	 * @param string $content CSV.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	private function parse_csv( string $content ) {
		$rows = self::csv_rows( $content );
		if ( empty( $rows ) ) {
			return new \WP_Error( 'bwts_csv', __( 'The CSV file has no rows.', 'beziworld-conditional-shipping-rules' ) );
		}
		if ( array_key_exists( 'conditions', $rows[0] ) && array_key_exists( 'cost_fixed', $rows[0] ) ) {
			$groups = array();
			foreach ( $rows as $row ) {
				$title = '' !== trim( (string) ( $row['method'] ?? '' ) ) ? trim( (string) $row['method'] ) : __( 'Imported shipping', 'beziworld-conditional-shipping-rules' );
				$conditions = json_decode( (string) $row['conditions'], true );
				$steps      = json_decode( (string) ( $row['steps'] ?? '' ), true );
				$groups[ $title ][] = array(
					'id'         => (string) ( $row['rule_id'] ?? '' ),
					'enabled'    => '' === (string) ( $row['enabled'] ?? '1' ) ? true : (string) $row['enabled'],
					'label'      => (string) ( $row['label'] ?? '' ),
					'match'      => (string) ( $row['match'] ?? 'all' ),
					'action'     => (string) ( $row['action'] ?? 'none' ),
					'conditions' => is_array( $conditions ) ? $conditions : array(),
					'cost'       => array(
						'fixed'   => (string) ( $row['cost_fixed'] ?? '' ),
						'percent' => (string) ( $row['cost_percent'] ?? '' ),
						'min'     => (string) ( $row['cost_min'] ?? '' ),
						'max'     => (string) ( $row['cost_max'] ?? '' ),
						'steps'   => is_array( $steps ) ? $steps : array(),
					),
				);
			}
			$out = array();
			foreach ( $groups as $title => $rules ) {
				$out[] = array(
					'config'  => MethodConfig::sanitize(
						array(
							'title' => $title,
							'rules' => $rules,
						),
						$this->conditions
					),
					'zone'    => array(),
					'enabled' => true,
					'source'  => 'bwts-csv',
				);
			}
			return $out;
		}
		if ( array_key_exists( 'Based on', $rows[0] ) ) {
			return $this->from_fs_csv( $rows );
		}
		return new \WP_Error( 'bwts_format', __( 'The file format was not recognised.', 'beziworld-conditional-shipping-rules' ) );
	}

	/**
	 * Converts the Flexible Shipping CSV export.
	 *
	 * @param array<int, array<string, string>> $rows Rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function from_fs_csv( array $rows ): array {
		$methods = array();
		$current = null;
		$title   = null;
		foreach ( $rows as $row ) {
			$row_title = trim( (string) ( $row['Method Title'] ?? '' ) );
			$based_on  = trim( (string) ( $row['Based on'] ?? '' ) );
			if ( null === $current || '' === $based_on || ( '' !== $row_title && $row_title !== $title ) ) {
				if ( null !== $current ) {
					$methods[] = $current;
				}
				$title   = $row_title;
				$current = array(
					'method_title'              => $row_title,
					'method_description'        => (string) ( $row['Method Description'] ?? '' ),
					'method_free_shipping'      => (string) ( $row['Free Shipping'] ?? '' ),
					'method_max_cost'           => (string) ( $row['Maximum Cost'] ?? '' ),
					'method_calculation_method' => (string) ( $row['Calculation Method'] ?? 'sum' ),
					'method_rules'              => array(),
				);
				if ( '' === $based_on ) {
					continue;
				}
			}
			$condition = array(
				'condition_id' => $based_on,
				'min'          => (string) ( $row['Min'] ?? '' ),
				'max'          => (string) ( $row['Max'] ?? '' ),
			);
			$rule      = array(
				'conditions'       => 'none' === $based_on ? array( array( 'condition_id' => 'none' ) ) : array( $condition ),
				'cost_per_order'   => (string) ( $row['Cost per order'] ?? '' ),
				'additional_costs' => array(),
				'special_action'   => 'yes' === strtolower( trim( (string) ( $row['Cancel'] ?? '' ) ) ) ? 'cancel' : ( 'yes' === strtolower( trim( (string) ( $row['Stop'] ?? '' ) ) ) ? 'stop' : 'none' ),
			);
			$classes   = trim( (string) ( $row['Shipping Class'] ?? '' ) );
			if ( '' !== $classes && 'all' !== $classes ) {
				$rule['conditions'][] = array(
					'condition_id'   => 'shipping_class',
					'shipping_class' => array_map( 'trim', explode( ',', $classes ) ),
				);
			}
			if ( '' !== trim( (string) ( $row['Additional cost'] ?? '' ) ) ) {
				$rule['additional_costs'][] = array(
					'additional_cost' => (string) $row['Additional cost'],
					'per_value'       => (string) ( $row['Value'] ?? '1' ),
					'based_on'        => 'none' === $based_on ? 'value' : $based_on,
				);
			}
			$current['method_rules'][] = $rule;
		}
		if ( null !== $current ) {
			$methods[] = $current;
		}
		$out = array();
		foreach ( $methods as $method ) {
			$out[] = $this->from_fs_method( $method );
		}
		return $out;
	}

	/**
	 * Converts a Flexible Shipping method (settings array with method_rules).
	 *
	 * @param array<string, mixed> $fs Method settings.
	 * @return array<string, mixed> { config, zone, enabled, source }.
	 */
	public function from_fs_method( array $fs ): array {
		$rules = array();
		$raw   = $fs['method_rules'] ?? array();
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}
		foreach ( (array) $raw as $index => $fs_rule ) {
			if ( is_array( $fs_rule ) ) {
				$rules[] = $this->from_fs_rule( $fs_rule, (int) $index + 1 );
			}
		}
		$requires    = (string) ( $fs['method_free_shipping_requires'] ?? 'order_amount' );
		$calculation = (string) ( $fs['method_calculation_method'] ?? 'sum' );
		$config   = array(
			'title'          => '' !== trim( (string) ( $fs['method_title'] ?? $fs['title'] ?? '' ) ) ? (string) ( $fs['method_title'] ?? $fs['title'] ) : __( 'Imported shipping', 'beziworld-conditional-shipping-rules' ),
			'description'    => (string) ( $fs['method_description'] ?? '' ),
			'tax_status'     => (string) ( $fs['tax_status'] ?? 'taxable' ),
			'calculation'    => in_array( $calculation, array( 'sum', 'lowest', 'highest' ), true ) ? $calculation : 'sum',
			'free_threshold' => 'coupon' === $requires ? '' : str_replace( ',', '.', (string) ( $fs['method_free_shipping'] ?? '' ) ),
			'free_label'     => (string) ( $fs['method_free_shipping_label'] ?? '' ),
			'free_coupon'    => in_array( $requires, array( 'coupon', 'order_amount_or_coupon' ), true ),
			'notice'         => ! isset( $fs['method_free_shipping_cart_notice'] ) || 'yes' === $fs['method_free_shipping_cart_notice'],
			'value_basis'    => 'yes' === ( $fs['method_free_shipping_ignore_discounts'] ?? 'no' ) ? 'before_discount' : 'after_discount',
			'max_cost'       => str_replace( ',', '.', (string) ( $fs['method_max_cost'] ?? '' ) ),
			'no_match'       => 'hide',
			'rules'          => $rules,
		);
		if ( 'order_amount_and_coupon' === $requires ) {
			$this->warn( __( 'Flexible Shipping required both the order amount and a coupon for free shipping; the imported method uses the order amount only. Add a coupon condition with the "free" action if you need both.', 'beziworld-conditional-shipping-rules' ) );
		}
		if ( 'coupon' === $requires ) {
			$config['free_threshold'] = '';
		}
		return array(
			'config'  => MethodConfig::sanitize( $config, $this->conditions ),
			'zone'    => array(),
			'enabled' => true,
			'source'  => 'flexible-shipping',
		);
	}

	/**
	 * Converts one Flexible Shipping rule.
	 *
	 * @param array<string, mixed> $fs    Rule.
	 * @param int                  $index Rule number for warnings.
	 * @return array<string, mixed>
	 */
	private function from_fs_rule( array $fs, int $index ): array {
		$conditions = array();
		foreach ( (array) ( $fs['conditions'] ?? array() ) as $condition ) {
			if ( ! is_array( $condition ) ) {
				continue;
			}
			$converted = $this->from_fs_condition( $condition, $index );
			if ( null !== $converted ) {
				$conditions[] = $converted;
			}
		}
		$steps = array();
		$bases = array(
			'value'          => 'value',
			'weight'         => 'weight',
			'item'           => 'quantity',
			'cart_line_item' => 'lines',
			'volume'         => 'volume',
		);
		foreach ( (array) ( $fs['additional_costs'] ?? array() ) as $cost ) {
			if ( ! is_array( $cost ) ) {
				continue;
			}
			$based_on = (string) ( $cost['based_on'] ?? 'weight' );
			if ( ! isset( $bases[ $based_on ] ) ) {
				/* translators: 1: rule number, 2: cost basis. */
				$this->warn( sprintf( __( 'Rule %1$d: the additional cost based on "%2$s" has no equivalent and was skipped.', 'beziworld-conditional-shipping-rules' ), $index, sanitize_text_field( (string) $based_on ) ) );
				continue;
			}
			$steps[] = array(
				'amount' => str_replace( ',', '.', (string) ( $cost['additional_cost'] ?? '' ) ),
				'per'    => str_replace( ',', '.', (string) ( $cost['per_value'] ?? '1' ) ),
				'basis'  => $bases[ $based_on ],
				'mode'   => 'started',
			);
		}
		$action = (string) ( $fs['special_action'] ?? 'none' );
		return array(
			'enabled'    => true,
			'match'      => 'all',
			'conditions' => $conditions,
			'cost'       => array(
				'fixed' => str_replace( ',', '.', (string) ( $fs['cost_per_order'] ?? '' ) ),
				'steps' => $steps,
			),
			'action'     => in_array( $action, array( 'stop', 'cancel' ), true ) ? $action : 'none',
		);
	}

	/**
	 * Converts one Flexible Shipping condition.
	 *
	 * @param array<string, mixed> $fs    Condition.
	 * @param int                  $index Rule number for warnings.
	 * @return array<string, mixed>|null
	 */
	private function from_fs_condition( array $fs, int $index ): ?array {
		$id       = (string) ( $fs['condition_id'] ?? 'none' );
		$operator = (string) ( $fs['operator'] ?? '' );
		$negate   = 'is_not' === $operator || 'not' === $operator;
		$range    = array(
			'min' => str_replace( ',', '.', (string) ( $fs['min'] ?? '' ) ),
			'max' => str_replace( ',', '.', (string) ( $fs['max'] ?? '' ) ),
		);
		$list_op  = in_array( $operator, array( 'any', 'all', 'none' ), true ) ? $operator : 'any';
		$values   = static function ( string $key ) use ( $fs ): array {
			$raw = $fs[ $key ] ?? array();
			return array_values( array_filter( array_map( 'strval', is_array( $raw ) ? $raw : explode( ',', (string) $raw ) ), 'strlen' ) );
		};
		$out      = null;
		switch ( $id ) {
			case 'none':
				$out = array( 'type' => 'always' );
				break;
			case 'value':
				$out = array_merge( array( 'type' => 'cart_value' ), $range );
				break;
			case 'weight':
				$out = array_merge( array( 'type' => 'weight' ), $range );
				break;
			case 'item':
				$out = array_merge( array( 'type' => 'quantity' ), $range );
				break;
			case 'cart_line_item':
				$out = array_merge( array( 'type' => 'lines' ), $range );
				break;
			case 'volume':
				$out = array_merge( array( 'type' => 'volume' ), $range );
				break;
			case 'max_dimension':
				$out = array_merge( array( 'type' => 'dimension', 'side' => 'longest' ), $range );
				break;
			case 'product_length':
			case 'product_width':
			case 'product_height':
				$out = array_merge( array( 'type' => 'dimension', 'side' => substr( $id, 8 ) ), $range );
				break;
			case 'total_overall_dimensions':
				$out = array_merge( array( 'type' => 'overall_dimensions' ), $range );
				break;
			case 'dimensional_weight':
				$out = array_merge( array( 'type' => 'dim_weight', 'divisor' => (string) ( $fs['dimensional_weight_factor'] ?? $fs['divisor'] ?? '5000' ) ), $range );
				break;
			case 'shipping_class':
				$out = array(
					'type'     => 'shipping_class',
					'operator' => $list_op,
					'values'   => $this->shipping_class_ids( $values( 'shipping_class' ) ),
				);
				break;
			case 'product':
				$out = array(
					'type'     => 'product',
					'operator' => $list_op,
					'values'   => $values( 'product' ),
				);
				break;
			case 'product_category':
				$out = array(
					'type'     => 'category',
					'operator' => $list_op,
					'values'   => $values( 'product_category' ),
				);
				break;
			case 'product_tag':
				$out = array(
					'type'     => 'tag',
					'operator' => $list_op,
					'values'   => $values( 'product_tag' ),
				);
				break;
			case 'product_stock_status':
				$out = array(
					'type'     => 'stock_status',
					'operator' => $list_op,
					'values'   => $values( 'product_stock_status' ),
				);
				break;
			case 'user_role':
				$out = array(
					'type'     => 'user_role',
					'operator' => $negate || 'none' === $operator ? 'is_not' : 'is',
					'values'   => $values( 'user_role' ),
				);
				$negate = false;
				break;
			case 'day_of_the_week':
				$map  = array( 'monday' => '1', 'tuesday' => '2', 'wednesday' => '3', 'thursday' => '4', 'friday' => '5', 'saturday' => '6', 'sunday' => '7' );
				$days = array();
				foreach ( $values( 'day_of_the_week' ) as $day ) {
					$day    = strtolower( $day );
					$days[] = $map[ $day ] ?? ( '0' === $day ? '7' : $day );
				}
				$out = array(
					'type' => 'day_of_week',
					'days' => $days,
				);
				break;
			case 'time_of_the_day':
				$hour = static function ( string $value ): string {
					if ( '' === $value ) {
						return '';
					}
					return false !== strpos( $value, ':' ) ? $value : sprintf( '%02d:00', min( 23, max( 0, (int) $value ) ) );
				};
				$out = array(
					'type' => 'time',
					'from' => $hour( (string) ( $fs['min'] ?? $fs['from'] ?? '' ) ),
					'to'   => $hour( (string) ( $fs['max'] ?? $fs['to'] ?? '' ) ),
				);
				break;
			default:
				/* translators: 1: rule number, 2: condition id. */
				$this->warn( sprintf( __( 'Rule %1$d: the condition "%2$s" has no equivalent and was skipped.', 'beziworld-conditional-shipping-rules' ), $index, sanitize_key( (string) $id ) ) );
				return null;
		}
		if ( $negate ) {
			$out['negate'] = true;
		}
		return $out;
	}

	/**
	 * Shipping class ids of names, slugs or ids; missing classes are reported.
	 *
	 * @param array<int, string> $values Values.
	 * @return array<int, string>
	 */
	private function shipping_class_ids( array $values ): array {
		$ids = array();
		foreach ( $values as $value ) {
			if ( in_array( $value, array( 'all', 'any' ), true ) ) {
				continue;
			}
			if ( 'none' === $value ) {
				$ids[] = '0';
				continue;
			}
			if ( ctype_digit( $value ) ) {
				$ids[] = $value;
				continue;
			}
			$term = get_term_by( 'slug', sanitize_title( $value ), 'product_shipping_class' );
			if ( ! $term ) {
				$term = get_term_by( 'name', $value, 'product_shipping_class' );
			}
			if ( $term ) {
				$ids[] = (string) $term->term_id;
			} else {
				/* translators: %s: shipping class name. */
				$this->warn( sprintf( __( 'The shipping class "%s" does not exist in this store and was skipped.', 'beziworld-conditional-shipping-rules' ), sanitize_text_field( $value ) ) );
			}
		}
		return $ids;
	}

	/**
	 * Applies parsed methods.
	 *
	 * @param array<int, array<string, mixed>> $parsed  Parsed methods.
	 * @param string                           $target  replace (one instance), zone (new instances in a zone) or original (zones of the export).
	 * @param int                              $id      Instance id (replace) or zone id (zone).
	 * @param bool                             $enabled Whether new instances are enabled.
	 * @return array<int, int>|\WP_Error Instance ids written.
	 */
	public function apply( array $parsed, string $target, int $id, bool $enabled = false ) {
		$written = array();
		if ( 'replace' === $target ) {
			$found = $this->methods->find( $id );
			if ( null === $found ) {
				return new \WP_Error( 'bwts_missing', __( 'The shipping method does not exist.', 'beziworld-conditional-shipping-rules' ) );
			}
			$config = (array) $parsed[0]['config'];
			$this->methods->save( $id, $config );
			return array( $id );
		}
		$zones = $this->methods->zones();
		foreach ( $parsed as $method ) {
			$zone_id = $id;
			if ( 'original' === $target ) {
				$zone_id = $this->match_zone( (array) $method['zone'], $zones );
				if ( null === $zone_id ) {
					/* translators: %s: zone name. */
					$this->warn( sprintf( __( 'No zone named "%s" was found; the method was added to "Locations not covered by your other zones".', 'beziworld-conditional-shipping-rules' ), sanitize_text_field( (string) ( $method['zone']['name'] ?? '' ) ) ) );
					$zone_id = 0;
				}
			}
			$new = $this->methods->create( (int) $zone_id, (array) $method['config'], $enabled );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$written[] = (int) $new;
		}
		return $written;
	}

	/**
	 * Zone of an exported method in this store: same name first, then same id.
	 *
	 * @param array<string, mixed>          $zone  Exported zone.
	 * @param array<int, \WC_Shipping_Zone> $zones Zones of this store.
	 * @return int|null
	 */
	private function match_zone( array $zone, array $zones ): ?int {
		$name = (string) ( $zone['name'] ?? '' );
		foreach ( $zones as $zone_id => $object ) {
			if ( '' !== $name && 0 !== $zone_id && $object->get_zone_name() === $name ) {
				return (int) $zone_id;
			}
		}
		if ( isset( $zone['id'] ) && 0 === (int) $zone['id'] ) {
			return 0;
		}
		return null;
	}

	/**
	 * Flexible Shipping methods found in the zones of this store.
	 *
	 * Works also when Flexible Shipping is deactivated: the instances are
	 * read from the WooCommerce tables and options directly.
	 *
	 * @return array<int, array<string, mixed>> List of { instance_id, zone_id, zone_name, title, rules, settings, type }.
	 */
	public function detect_flexible_shipping(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading instances of a possibly inactive method, which WooCommerce hides from its API.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT instance_id, zone_id, method_id FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id IN (%s, %s) ORDER BY zone_id, method_order", 'flexible_shipping_single', 'flexible_shipping' ), ARRAY_A );
		$found = array();
		$zones = $this->methods->zones();
		foreach ( (array) $rows as $row ) {
			$zone_id   = (int) $row['zone_id'];
			$zone_name = isset( $zones[ $zone_id ] ) && 0 !== $zone_id ? (string) $zones[ $zone_id ]->get_zone_name() : __( 'Locations not covered by your other zones', 'beziworld-conditional-shipping-rules' );
			if ( 'flexible_shipping_single' === $row['method_id'] ) {
				$settings = get_option( 'woocommerce_flexible_shipping_single_' . (int) $row['instance_id'] . '_settings', array() );
				$settings = is_array( $settings ) ? $settings : array();
				$found[]  = array(
					'key'         => 'single-' . (int) $row['instance_id'],
					'instance_id' => (int) $row['instance_id'],
					'zone_id'     => $zone_id,
					'zone_name'   => $zone_name,
					'title'       => (string) ( $settings['method_title'] ?? $settings['title'] ?? 'Flexible Shipping' ),
					'rules'       => is_array( $settings['method_rules'] ?? null ) ? count( $settings['method_rules'] ) : 0,
					'settings'    => $settings,
				);
				continue;
			}
			$group = get_option( 'flexible_shipping_methods_' . (int) $row['instance_id'], array() );
			foreach ( is_array( $group ) ? $group : array() as $sub_id => $settings ) {
				if ( ! is_array( $settings ) ) {
					continue;
				}
				$found[] = array(
					'key'         => 'group-' . (int) $row['instance_id'] . '-' . sanitize_key( (string) $sub_id ),
					'instance_id' => (int) $row['instance_id'],
					'zone_id'     => $zone_id,
					'zone_name'   => $zone_name,
					'title'       => (string) ( $settings['method_title'] ?? 'Flexible Shipping' ),
					'rules'       => is_array( $settings['method_rules'] ?? null ) ? count( $settings['method_rules'] ) : 0,
					'settings'    => $settings,
				);
			}
		}
		return $found;
	}

	/**
	 * Copies detected Flexible Shipping methods into new table rate
	 * instances in the same zones. The copies start disabled so both can be
	 * compared before switching.
	 *
	 * @param array<int, string> $keys    Keys from detect_flexible_shipping(), empty for all.
	 * @param bool               $enabled Whether the copies are enabled.
	 * @return array<int, int> New instance ids.
	 */
	public function migrate_flexible_shipping( array $keys = array(), bool $enabled = false ): array {
		$this->warnings = array();
		$created        = array();
		foreach ( $this->detect_flexible_shipping() as $method ) {
			if ( $keys && ! in_array( $method['key'], $keys, true ) ) {
				continue;
			}
			$parsed = $this->from_fs_method( (array) $method['settings'] );
			$new    = $this->methods->create( (int) $method['zone_id'], (array) $parsed['config'], $enabled );
			if ( ! is_wp_error( $new ) ) {
				$created[] = (int) $new;
			}
		}
		return $created;
	}
}
