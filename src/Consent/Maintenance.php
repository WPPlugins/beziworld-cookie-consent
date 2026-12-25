<?php
/**
 * Daily maintenance.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the retention of the consent log and the statistics and starts scheduled scans.
 */
class Maintenance {

	public const HOOK = 'bwcc_daily_maintenance';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		if ( is_admin() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Runs the daily tasks.
	 */
	public function run(): void {
		$this->purge();
		$this->purge_statistics();
		$this->maybe_scan();
	}

	/**
	 * Deletes log records older than the retention period.
	 *
	 * @return int Deleted records.
	 */
	public function purge(): int {
		$months = max( 1, (int) $this->plugin->settings()->get( 'log_retention_months', 24 ) );
		return $this->plugin->get( 'consent_store' )->purge_before( time() - $months * 30 * DAY_IN_SECONDS );
	}

	/**
	 * Deletes old daily totals.
	 *
	 * @return int Deleted rows.
	 */
	public function purge_statistics(): int {
		/**
		 * Filters how long the daily totals of the statistics are kept.
		 *
		 * @param int $months Months of 30 days.
		 */
		$months = max( 1, (int) apply_filters( 'bwcc/stats/retention_months', 36 ) );
		return $this->plugin->get( 'statistics' )->purge_before( time() - $months * 30 * DAY_IN_SECONDS );
	}

	/**
	 * Starts a scan when the schedule says so.
	 */
	protected function maybe_scan(): void {
		$schedule = (string) $this->plugin->settings()->get( 'scan_schedule', 'weekly' );
		if ( 'off' === $schedule ) {
			return;
		}
		$interval = 'monthly' === $schedule ? 30 * DAY_IN_SECONDS : WEEK_IN_SECONDS;
		$scanner  = $this->plugin->get( 'scanner' );
		$last     = (int) ( $scanner->state()['finished'] ?? 0 );
		if ( $scanner->is_running() || ( $last > 0 && $last + $interval > time() ) ) {
			return;
		}
		$scanner->start( array( 'trigger' => 'schedule' ) );
	}
}
