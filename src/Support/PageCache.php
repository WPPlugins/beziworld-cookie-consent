<?php
/**
 * Page cache of other plugins.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Empties the page cache when the configuration printed in the pages changes.
 */
class PageCache {

	/**
	 * Whether a purge was requested in this request.
	 *
	 * @var bool
	 */
	protected static $requested = false;

	/**
	 * Requests a purge, at most once per request and after every plugin loaded.
	 */
	public static function purge(): void {
		if ( self::$requested ) {
			return;
		}
		self::$requested = true;
		if ( did_action( 'wp_loaded' ) ) {
			self::run();
		} else {
			add_action( 'wp_loaded', array( self::class, 'run' ) );
		}
	}

	/**
	 * Calls the public purge function of every supported cache plugin.
	 */
	public static function run(): void {
		self::$requested = false;

		/**
		 * Filters whether cached pages are removed after the banner configuration changed.
		 *
		 * @param bool $purge Whether to purge.
		 */
		if ( ! apply_filters( 'bwcc/page_cache/purge', true ) ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hooks of the cache plugins.
		do_action( 'litespeed_purge_all' );
		do_action( 'cache_enabler_clear_complete_cache' );
		do_action( 'wphb_clear_page_cache' );
		do_action( 'breeze_clear_all_cache' );
		// phpcs:enable
		foreach ( array( 'rocket_clean_domain', 'w3tc_flush_posts', 'wp_cache_clear_cache', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache', 'wpo_cache_flush', 'nitropack_sdk_purge' ) as $callback ) {
			if ( function_exists( $callback ) ) {
				$callback();
			}
		}

		if ( is_callable( array( 'autoptimizeCache', 'clearall' ) ) ) {
			\autoptimizeCache::clearall();
		}

		/**
		 * Fires after the known page caches were emptied, for other caches and proxies.
		 */
		do_action( 'bwcc/page_cache/purged' );
	}
}
