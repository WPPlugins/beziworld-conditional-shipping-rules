<?php
/**
 * Plugin bootstrap and service container.
 *
 * @package Beziworld\TableRateShipping
 */

namespace Beziworld\TableRateShipping;

use Beziworld\TableRateShipping\Admin\AdminPage;
use Beziworld\TableRateShipping\Admin\ZoneScreen;
use Beziworld\TableRateShipping\Blocks\StoreApi;
use Beziworld\TableRateShipping\Cli\Command;
use Beziworld\TableRateShipping\Currency\Currency;
use Beziworld\TableRateShipping\Front\Debug;
use Beziworld\TableRateShipping\Front\FreeShippingNotice;
use Beziworld\TableRateShipping\Front\Hooks;
use Beziworld\TableRateShipping\Install\Installer;
use Beziworld\TableRateShipping\Rest\Controller;
use Beziworld\TableRateShipping\Rules\Calculator;
use Beziworld\TableRateShipping\Rules\ConditionRegistry;
use Beziworld\TableRateShipping\Rules\ContextFactory;
use Beziworld\TableRateShipping\Shipping\MethodRepository;
use Beziworld\TableRateShipping\Shipping\RateService;
use Beziworld\TableRateShipping\Shipping\TableRateMethod;
use Beziworld\TableRateShipping\Transfer\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress and holds the shared services.
 *
 * Every service is created lazily and can be replaced with the
 * bwts/service/<name> filter.
 */
class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Created services.
	 *
	 * @var array<string, object>
	 */
	private $services = array();

	/**
	 * Shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new static();
		}
		return self::$instance;
	}

	/**
	 * Boots the plugin once WooCommerce is loaded.
	 */
	public static function boot(): void {
		add_filter( 'lang_dir_for_domain', array( self::class, 'bundled_languages' ), 10, 3 );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_woocommerce_notice' ) );
			return;
		}

		Installer::maybe_upgrade();
		add_filter( 'woocommerce_shipping_methods', array( self::class, 'register_method' ) );
		add_action( 'woocommerce_shipping_zone_method_deleted', array( self::class, 'method_deleted' ), 10, 2 );
		Hooks::register();
		FreeShippingNotice::register();
		Debug::register();
		StoreApi::register();
		Controller::register();
		Command::register();
		add_action( 'admin_init', array( self::class, 'privacy' ) );

		if ( is_admin() ) {
			AdminPage::register();
			ZoneScreen::register();
		}

		/**
		 * Fires when the plugin is loaded and its services are available
		 * through bwts(). Add-ons register their extensions here.
		 *
		 * @param Plugin $plugin Service container.
		 */
		do_action( 'bwts/loaded', self::instance() );
	}

	/**
	 * Adds the method to WooCommerce.
	 *
	 * @param mixed $methods Methods.
	 * @return mixed
	 */
	public static function register_method( $methods ) {
		if ( is_array( $methods ) ) {
			$methods[ TableRateMethod::ID ] = TableRateMethod::class;
		}
		return $methods;
	}

	/**
	 * Removes the rule configuration of an instance deleted from a zone in WooCommerce.
	 *
	 * @param mixed $instance_id Instance id.
	 * @param mixed $method_id   Method id.
	 */
	public static function method_deleted( $instance_id, $method_id ): void {
		if ( TableRateMethod::ID === $method_id ) {
			delete_option( MethodRepository::config_option( (int) $instance_id ) );
		}
	}

	/**
	 * Returns a lazily created service.
	 *
	 * @param string   $name    Service name.
	 * @param callable $factory Factory.
	 * @return object
	 */
	protected function service( string $name, callable $factory ) {
		if ( ! isset( $this->services[ $name ] ) ) {
			/**
			 * Filters a service instance of the plugin container.
			 *
			 * @param object $service Default instance.
			 * @param Plugin $plugin  Container.
			 */
			$this->services[ $name ] = apply_filters( "bwts/service/{$name}", call_user_func( $factory ), $this );
		}
		return $this->services[ $name ];
	}

	/**
	 * Resets all services (used by tests after registering extensions).
	 */
	public function reset(): void {
		$this->services = array();
	}

	/**
	 * Conditions.
	 *
	 * @return ConditionRegistry
	 */
	public function conditions(): ConditionRegistry {
		return $this->service(
			'conditions',
			static function () {
				return new ConditionRegistry();
			}
		);
	}

	/**
	 * Currency conversion.
	 *
	 * @return Currency
	 */
	public function currency(): Currency {
		return $this->service(
			'currency',
			static function () {
				return new Currency();
			}
		);
	}

	/**
	 * Context factory.
	 *
	 * @return ContextFactory
	 */
	public function contexts(): ContextFactory {
		return $this->service(
			'contexts',
			function () {
				return new ContextFactory( $this->currency() );
			}
		);
	}

	/**
	 * Calculator.
	 *
	 * @return Calculator
	 */
	public function calculator(): Calculator {
		return $this->service(
			'calculator',
			function () {
				return new Calculator( $this->conditions() );
			}
		);
	}

	/**
	 * Method configurations.
	 *
	 * @return MethodRepository
	 */
	public function methods(): MethodRepository {
		return $this->service(
			'methods',
			function () {
				return new MethodRepository( $this->conditions() );
			}
		);
	}

	/**
	 * Rate calculation with caching.
	 *
	 * @return RateService
	 */
	public function rates(): RateService {
		return $this->service(
			'rates',
			function () {
				return new RateService( $this->methods(), $this->contexts(), $this->calculator() );
			}
		);
	}

	/**
	 * Import and export.
	 *
	 * @return Transfer
	 */
	public function transfer(): Transfer {
		return $this->service(
			'transfer',
			function () {
				return new Transfer( $this->methods(), $this->conditions() );
			}
		);
	}

	/**
	 * Capability required to manage the shipping rules.
	 *
	 * @return string
	 */
	public static function capability(): string {
		/**
		 * Filters the capability required to manage shipping rules.
		 *
		 * @param string $capability Default manage_woocommerce.
		 */
		return (string) apply_filters( 'bwts/capability', 'manage_woocommerce' );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function privacy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Beziworld Conditional Shipping Rules for WooCommerce', 'beziworld-conditional-shipping-rules' ),
			wp_kses_post( wpautop( __( 'Shipping costs are calculated from the contents of the cart and the shipping address (country, postcode and city) entered by the customer, and from the user role of a logged in customer. These data are processed only while the cart and checkout are calculated; the plugin does not store them, does not send them to any external service and does not set cookies.', 'beziworld-conditional-shipping-rules' ) ) )
		);
	}

	/**
	 * Uses the translations shipped in languages/ when WordPress has none
	 * for the current locale in wp-content/languages/plugins/.
	 *
	 * @param mixed  $path   Directory WordPress found, or false.
	 * @param string $domain Text domain.
	 * @param string $locale Locale.
	 * @return mixed
	 */
	public static function bundled_languages( $path, $domain, $locale ) {
		if ( 'beziworld-conditional-shipping-rules' !== $domain || ( is_string( $path ) && '' !== $path ) ) {
			return $path;
		}
		$dir = BWTS_DIR . 'languages/';
		return is_readable( $dir . 'beziworld-conditional-shipping-rules-' . $locale . '.mo' ) ? $dir : $path;
	}

	/**
	 * Notice shown when WooCommerce is not active.
	 */
	public static function missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Beziworld Conditional Shipping Rules for WooCommerce needs WooCommerce to be installed and active.', 'beziworld-conditional-shipping-rules' )
		);
	}
}
