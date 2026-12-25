<?php
/**
 * Plugin bootstrap.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent;

use Beziworld\CookieConsent\Admin\AdminPage;
use Beziworld\CookieConsent\Blocking\HtmlRewriter;
use Beziworld\CookieConsent\Blocking\OutputBuffer;
use Beziworld\CookieConsent\Blocking\Rules;
use Beziworld\CookieConsent\Blocking\ScriptTags;
use Beziworld\CookieConsent\Cli\Loader as CliLoader;
use Beziworld\CookieConsent\Consent\Categories;
use Beziworld\CookieConsent\Consent\ConsentCookie;
use Beziworld\CookieConsent\Consent\DbConsentStore;
use Beziworld\CookieConsent\Consent\Maintenance;
use Beziworld\CookieConsent\Consent\RateLimiter;
use Beziworld\CookieConsent\Consent\Statistics;
use Beziworld\CookieConsent\Diagnostics\Diagnostics;
use Beziworld\CookieConsent\Docs\PrivacyPolicy;
use Beziworld\CookieConsent\Frameworks\FrameworkRegistry;
use Beziworld\CookieConsent\Front\Blocks;
use Beziworld\CookieConsent\Front\Config;
use Beziworld\CookieConsent\Front\Frontend;
use Beziworld\CookieConsent\Front\Shortcodes;
use Beziworld\CookieConsent\Geo\GeoLocator;
use Beziworld\CookieConsent\I18n\Strings;
use Beziworld\CookieConsent\Install\Installer;
use Beziworld\CookieConsent\Integrations\CacheExclusions;
use Beziworld\CookieConsent\Integrations\IntegrationRegistry;
use Beziworld\CookieConsent\Privacy\Hardening;
use Beziworld\CookieConsent\Privacy\LocalFonts;
use Beziworld\CookieConsent\Privacy\PersonalData;
use Beziworld\CookieConsent\Privacy\Thumbnails;
use Beziworld\CookieConsent\Regions\PresetRegistry;
use Beziworld\CookieConsent\Regions\RegionResolver;
use Beziworld\CookieConsent\Rest\Controller;
use Beziworld\CookieConsent\Scanner\Classifier;
use Beziworld\CookieConsent\Scanner\Scanner;
use Beziworld\CookieConsent\Services\ServiceStore;
use Beziworld\CookieConsent\Settings\Settings;
use Beziworld\CookieConsent\Signatures\SignatureRegistry;
use Beziworld\CookieConsent\Support\PageCache;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress.
 *
 * The plugin is a set of services in a container and of modules that hook
 * into WordPress. Add-ons replace services on bwcc/register_services, add
 * modules through bwcc/modules and start their own work on bwcc/loaded.
 */
class Plugin {

	public const SLUG = 'beziworld-cookie-consent';

	/**
	 * Shared instance.
	 *
	 * @var Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Service container.
	 *
	 * @var Container
	 */
	protected $container;

	/**
	 * Registered module instances by class name.
	 *
	 * @var array<string, object>
	 */
	protected $modules = array();

	/**
	 * Creates the plugin with its default services.
	 */
	protected function __construct() {
		$this->container = new Container();
		$this->register_services();
	}

	/**
	 * Shared instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new static();
		}
		return self::$instance;
	}

	/**
	 * Boots the plugin.
	 */
	public static function boot(): void {

		add_filter( 'lang_dir_for_domain', array( self::class, 'bundled_languages' ), 10, 3 );

		$plugin = self::instance();

		/**
		 * Fires after the default services are registered and before any is used.
		 *
		 * Replace a service with $container->set( 'geo', function ( $c ) { ... } ).
		 *
		 * @param Container $container Service container.
		 * @param Plugin    $plugin    Plugin.
		 */
		do_action( 'bwcc/register_services', $plugin->container, $plugin );

		add_action( 'update_option_bwcc_settings', array( PageCache::class, 'purge' ), 10, 0 );

		Installer::maybe_upgrade();
		$plugin->register_modules();

		/**
		 * Fires when the plugin is fully loaded.
		 *
		 * @param Plugin $plugin Plugin.
		 */
		do_action( 'bwcc/loaded', $plugin );
	}

	/**
	 * Uses the translations shipped in languages/ when WordPress has none for
	 * the locale in wp-content/languages/plugins/.
	 *
	 * Language packs from translate.wordpress.org therefore always take
	 * precedence over the bundled catalogue.
	 *
	 * @param mixed  $path   Directory WordPress found, or false.
	 * @param string $domain Text domain.
	 * @param string $locale Locale.
	 * @return mixed
	 */
	public static function bundled_languages( $path, $domain, $locale ) {
		if ( 'beziworld-cookie-consent' !== $domain || ( is_string( $path ) && '' !== $path ) ) {
			return $path;
		}
		$dir = BWCC_DIR . 'languages/';
		return is_readable( $dir . 'beziworld-cookie-consent-' . $locale . '.mo' ) ? $dir : $path;
	}

	/**
	 * Whether a Pro add-on is active.
	 */
	public static function is_pro(): bool {
		/**
		 * Filters whether the Pro add-on is active.
		 *
		 * @param bool $is_pro Whether Pro features are available.
		 */
		return (bool) apply_filters( 'bwcc/is_pro', false );
	}

	/**
	 * Capability required to manage the plugin.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability that grants access to the plugin screens and REST routes.
		 *
		 * @param string $capability Capability name.
		 */
		return (string) apply_filters( 'bwcc/capability', 'manage_options' );
	}

	/**
	 * Service container.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Service by id.
	 *
	 * @param string $id Service id.
	 * @return mixed
	 */
	public function get( string $id ) {
		return $this->container->get( $id );
	}

	/**
	 * Settings service.
	 */
	public function settings(): Settings {
		return $this->container->get( 'settings' );
	}

	/**
	 * Registers the default services.
	 */
	protected function register_services(): void {
		$c = $this->container;
		$c->set(
			'settings',
			static function () {
				return new Settings();
			}
		);
		$c->set(
			'categories',
			static function ( Container $c ) {
				return new Categories( $c->get( 'settings' ) );
			}
		);
		$c->set(
			'presets',
			static function () {
				return new PresetRegistry();
			}
		);
		$c->set(
			'regions',
			static function ( Container $c ) {
				return new RegionResolver( $c->get( 'presets' ), $c->get( 'settings' ) );
			}
		);
		$c->set(
			'geo',
			static function ( Container $c ) {
				return new GeoLocator( $c->get( 'settings' ) );
			}
		);
		$c->set(
			'signatures',
			static function () {
				return new SignatureRegistry();
			}
		);
		$c->set(
			'services',
			static function () {
				return new ServiceStore();
			}
		);
		$c->set(
			'rules',
			static function ( Container $c ) {
				return new Rules( $c->get( 'services' ), $c->get( 'settings' ) );
			}
		);
		$c->set(
			'rewriter',
			static function ( Container $c ) {
				return new HtmlRewriter( $c->get( 'rules' ), $c->get( 'settings' ) );
			}
		);
		$c->set(
			'consent_cookie',
			static function ( Container $c ) {
				return new ConsentCookie( $c->get( 'settings' ) );
			}
		);
		$c->set(
			'consent_store',
			static function () {
				return new DbConsentStore();
			}
		);
		$c->set(
			'statistics',
			static function () {
				return new Statistics();
			}
		);
		$c->set(
			'rate_limiter',
			static function () {
				return new RateLimiter();
			}
		);
		$c->set(
			'integrations',
			static function ( Container $c ) {
				return new IntegrationRegistry( $c->get( 'settings' ) );
			}
		);
		$c->set(
			'frameworks',
			static function () {
				return new FrameworkRegistry();
			}
		);
		$c->set(
			'classifier',
			static function ( Container $c ) {
				return new Classifier( $c->get( 'signatures' ), $c->get( 'settings' ) );
			}
		);
		$c->set(
			'scanner',
			static function ( Container $c ) {
				return new Scanner( $c->get( 'settings' ), $c->get( 'classifier' ), $c->get( 'services' ) );
			}
		);
		$c->set(
			'diagnostics',
			static function ( Container $c ) {
				return new Diagnostics( $c );
			}
		);
		$c->set(
			'fonts',
			static function () {
				return new LocalFonts();
			}
		);
		$c->set(
			'thumbnails',
			static function () {
				return new Thumbnails();
			}
		);
		$c->set(
			'config',
			static function ( Container $c ) {
				return new Config( $c );
			}
		);
	}

	/**
	 * Creates and registers the modules that hook into WordPress.
	 */
	protected function register_modules(): void {
		$modules = array(
			Frontend::class,
			OutputBuffer::class,
			CacheExclusions::class,
			ScriptTags::class,
			Shortcodes::class,
			Blocks::class,
			Controller::class,
			Hardening::class,
			PersonalData::class,
			PrivacyPolicy::class,
			Maintenance::class,
			Strings::class,
			Scanner::class,
			CliLoader::class,
		);
		if ( is_admin() ) {
			$modules[] = AdminPage::class;
		}

		/**
		 * Filters the module classes the plugin creates on boot.
		 *
		 * Each class receives the plugin in its constructor and must have a
		 * public register() method.
		 *
		 * @param string[] $modules Module class names.
		 * @param Plugin   $plugin  Plugin.
		 */
		$modules = (array) apply_filters( 'bwcc/modules', $modules, $this );

		foreach ( $modules as $class ) {
			if ( ! is_string( $class ) || ! class_exists( $class ) || isset( $this->modules[ $class ] ) ) {
				continue;
			}
			if ( Scanner::class === $class ) {
				$module = $this->container->get( 'scanner' );
			} else {
				$module = new $class( $this );
			}
			if ( method_exists( $module, 'register' ) ) {
				$module->register();
			}
			$this->modules[ $class ] = $module;
		}
		add_action(
			'init',
			function () {
				$this->container->get( 'integrations' )->register_hooks();
				$this->container->get( 'frameworks' )->register();
			},
			1
		);
	}

	/**
	 * Registered module by class name.
	 *
	 * @param string $class_name Module class.
	 * @return object|null
	 */
	public function module( string $class_name ) {
		return $this->modules[ $class_name ] ?? null;
	}
}
