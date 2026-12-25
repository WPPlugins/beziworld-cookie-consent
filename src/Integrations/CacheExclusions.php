<?php
/**
 * Exclusions for cache and optimisation plugins.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Integrations;

use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the scripts of this plugin out of delay, defer and combine options.
 *
 * The head script has to run before every other script and the banner script
 * must not wait for a click, so both are excluded through the public filters
 * of the supported plugins. The filters do nothing while a plugin is missing.
 */
class CacheExclusions {

	/**
	 * Fragments that identify the scripts of this plugin: element id and inline
	 * variables, and the folder of the script files.
	 */
	public const INLINE = array( 'bwcc-head', 'bwccConfig', 'bwccUi' );
	public const PATH   = 'beziworld-cookie-consent/assets/js/';
	public const HANDLE = 'bwcc';

	/**
	 * Plugins whose filters this class uses, by plugin file.
	 */
	public const SUPPORTED = array(
		'wp-rocket/wp-rocket.php',
		'litespeed-cache/litespeed-cache.php',
		'w3-total-cache/w3-total-cache.php',
		'autoptimize/autoptimize.php',
		'sg-cachepress/sg-cachepress.php',
		'breeze/breeze.php',
		'hummingbird-performance/wp-hummingbird.php',
		'wp-optimize/wp-optimize.php',
	);

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		unset( $plugin );
	}

	/**
	 * Whether the automatic exclusions are on.
	 */
	public static function enabled(): bool {
		/**
		 * Filters whether the plugin excludes its scripts from the options of cache plugins.
		 *
		 * @param bool $enabled Whether to add the exclusions.
		 */
		return (bool) apply_filters( 'bwcc/cache/auto_exclude', true );
	}

	/**
	 * Hooks into the supported plugins.
	 */
	public function register(): void {
		if ( ! self::enabled() ) {
			return;
		}
		$lists = array(
			// WP Rocket.
			'rocket_delay_js_exclusions'                     => 'all',
			'rocket_exclude_defer_js'                        => 'path',
			'rocket_exclude_js'                              => 'path',
			'rocket_excluded_inline_js_content'              => 'inline',
			'rocket_defer_inline_exclusions'                 => 'inline',
			// LiteSpeed Cache.
			'litespeed_optimize_js_excludes'                 => 'all',
			'litespeed_optm_js_defer_exc'                    => 'all',
			'litespeed_optm_gm_js_exc'                       => 'all',
			// SiteGround Optimizer.
			'sgo_js_minify_exclude'                          => 'handle',
			'sgo_js_async_exclude'                           => 'handle',
			'sgo_javascript_combine_excluded_internal_paths' => 'path',
			'sgo_javascript_combine_excluded_inline_content' => 'inline',
			// Hummingbird.
			'wphb_delay_js_exclusions'                       => 'all',
			// WP-Optimize.
			'wp-optimize-minify-default-exclusions'          => 'path',
		);
		foreach ( $lists as $hook => $kind ) {
			add_filter( $hook, array( $this, 'add_' . $kind ) );
		}
		add_filter( 'autoptimize_filter_js_exclude', array( $this, 'autoptimize' ) );
		add_filter( 'breeze_filter_js_exclude', array( $this, 'breeze' ) );
		add_filter( 'wphb_minify_resource', array( $this, 'hummingbird' ), 10, 3 );
		add_filter( 'wphb_combine_resource', array( $this, 'hummingbird' ), 10, 3 );
		add_filter( 'w3tc_minify_js_do_tag_minification', array( $this, 'w3tc' ), 10, 3 );
	}

	/**
	 * Adds entries to a list that may also be a text with "|" between entries.
	 *
	 * @param mixed    $value Filtered value.
	 * @param string[] $add   Entries.
	 * @return string[]
	 */
	protected function merge( $value, array $add ): array {
		if ( is_string( $value ) ) {
			$value = array_filter( array_map( 'trim', explode( '|', $value ) ), 'strlen' );
		}
		return array_values( array_unique( array_merge( is_array( $value ) ? $value : array(), $add ), SORT_REGULAR ) );
	}

	/**
	 * Adds the folder of the script files.
	 *
	 * @param mixed $value Filtered value.
	 * @return string[]
	 */
	public function add_path( $value ) {
		return $this->merge( $value, array( self::PATH ) );
	}

	/**
	 * Adds the fragments of the inline scripts.
	 *
	 * @param mixed $value Filtered value.
	 * @return string[]
	 */
	public function add_inline( $value ) {
		return $this->merge( $value, self::INLINE );
	}

	/**
	 * Adds the folder and the fragments of the inline scripts.
	 *
	 * @param mixed $value Filtered value.
	 * @return string[]
	 */
	public function add_all( $value ) {
		return $this->merge( $value, array_merge( self::INLINE, array( self::PATH ) ) );
	}

	/**
	 * Adds the script handle.
	 *
	 * @param mixed $value Filtered value.
	 * @return string[]
	 */
	public function add_handle( $value ) {
		return $this->merge( $value, array( self::HANDLE ) );
	}

	/**
	 * Autoptimize: a comma-separated text, or an array with the entries as keys.
	 *
	 * @param mixed $value Filtered value.
	 * @return mixed
	 */
	public function autoptimize( $value ) {
		$add = array_merge( self::INLINE, array( self::PATH ) );
		if ( is_array( $value ) ) {
			return $value + array_fill_keys( $add, '' );
		}
		return ltrim( rtrim( (string) $value, ', ' ) . ', ' . implode( ', ', $add ), ', ' );
	}

	/**
	 * Breeze: a comma-separated text.
	 *
	 * @param mixed $value Filtered value.
	 * @return mixed
	 */
	public function breeze( $value ) {
		return is_array( $value ) ? $this->add_all( $value ) : $this->autoptimize( $value );
	}

	/**
	 * Hummingbird: leaves the banner script unchanged.
	 *
	 * @param mixed $value  Whether to process the file.
	 * @param mixed $handle Script handle.
	 * @param mixed $type   scripts or styles.
	 * @return mixed
	 */
	public function hummingbird( $value, $handle = '', $type = '' ) {
		return self::HANDLE === $handle && 'scripts' === $type ? false : $value;
	}

	/**
	 * W3 Total Cache: leaves the banner script unchanged.
	 *
	 * @param mixed $value Whether to process the file.
	 * @param mixed $tag   Script element.
	 * @param mixed $file  File.
	 * @return mixed
	 */
	public function w3tc( $value, $tag = '', $file = '' ) {
		$text = ( is_scalar( $tag ) ? (string) $tag : '' ) . ' ' . ( is_scalar( $file ) ? (string) $file : '' );
		return false !== strpos( $text, self::PATH ) ? false : $value;
	}
}
