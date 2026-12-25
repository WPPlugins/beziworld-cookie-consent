<?php
/**
 * Activation, upgrades and deactivation.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Install;

use Beziworld\CookieConsent\Consent\ConsentCookie;
use Beziworld\CookieConsent\Consent\DbConsentStore;
use Beziworld\CookieConsent\Consent\Maintenance;
use Beziworld\CookieConsent\Consent\Statistics;
use Beziworld\CookieConsent\Privacy\LocalFonts;
use Beziworld\CookieConsent\Scanner\Scanner;
use Beziworld\CookieConsent\Services\ServiceStore;
use Beziworld\CookieConsent\Support\PageCache;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the consent log and statistics tables, the site secret and the starting list of
 * services; schedules the daily maintenance.
 */
class Installer {

	public const VERSION_OPTION = 'bwcc_version';

	/**
	 * Activation for one site or the whole network.
	 *
	 * @param bool $network_wide Whether the plugin is activated network-wide.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install_site();
				restore_current_blog();
			}
			return;
		}
		self::install_site();
	}

	/**
	 * Installs or upgrades the current site.
	 */
	public static function install_site(): void {
		DbConsentStore::install();
		Statistics::install();
		ConsentCookie::secret();
		if ( false === get_option( 'bwcc_settings', false ) ) {
			add_option( 'bwcc_settings', array(), '', true );
		}
		self::seed_services();
		delete_option( 'bwcc_rules' );
		if ( ! wp_next_scheduled( Maintenance::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Maintenance::HOOK );
		}
		update_option( self::VERSION_OPTION, BWCC_VERSION, true );
	}

	/**
	 * Adds the services every site uses, so the declaration is not empty before the first scan.
	 */
	protected static function seed_services(): void {
		$stored = get_option( ServiceStore::OPTION, false );
		if ( false !== $stored ) {
			return;
		}
		$ids = array( 'beziworld-cookie-consent', 'wordpress' );
		if ( class_exists( 'WooCommerce' ) || in_array( 'woocommerce/woocommerce.php', (array) get_option( 'active_plugins', array() ), true ) ) {
			$ids[] = 'woocommerce';
			$ids[] = 'woocommerce-attribution';
		}
		$services = array();
		foreach ( $ids as $id ) {
			$services[ $id ] = array(
				'source'     => 'builtin',
				'status'     => 'active',
				'first_seen' => time(),
				'last_seen'  => time(),
				'is_new'     => false,
			);
		}
		add_option(
			ServiceStore::OPTION,
			array(
				'services'     => $services,
				'unclassified' => array(),
				'updated'      => time(),
			),
			'',
			true
		);
	}

	/**
	 * Runs the installer after an update of the plugin files.
	 */
	public static function maybe_upgrade(): void {
		if ( BWCC_VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::install_site();
			PageCache::purge();
		}
	}

	/**
	 * Deactivation: removes scheduled events.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Maintenance::HOOK );
		wp_clear_scheduled_hook( Scanner::BATCH_HOOK );
		wp_clear_scheduled_hook( LocalFonts::HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Scanner::BATCH_HOOK, array(), 'bwcc' );
		}
	}
}
