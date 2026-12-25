<?php
/**
 * Aggregate consent statistics.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Counts decisions per day, region, method and chosen categories.
 *
 * Only totals are stored: no consent ID, address hash, user or page, so a
 * decision cannot be traced back to a person. The counts do not depend on the
 * consent log and stay on this server.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The counters are the plugin's own table; they are written once per decision and read in the admin only.
 */
class Statistics {

	/**
	 * Option with the time the counters started.
	 */
	public const SINCE_OPTION = 'bwcc_stats_since';

	/**
	 * Outcomes of a decision.
	 */
	public const OUTCOMES = array( 'accepted', 'partial', 'rejected', 'notice' );

	/**
	 * Table name with the prefix.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bwcc_stats';
	}

	/**
	 * Creates or updates the table and counts the decisions already in the log once.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				row_key char(32) NOT NULL,
				day date NOT NULL,
				region varchar(10) NOT NULL DEFAULT '',
				method varchar(20) NOT NULL DEFAULT '',
				categories varchar(191) NOT NULL DEFAULT '',
				total bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (row_key),
				KEY day (day)
			) {$charset};"
		);
		if ( false !== get_option( self::SINCE_OPTION, false ) ) {
			return;
		}
		$log = DbConsentStore::table();
		if ( $log === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $log ) ) ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i ( row_key, day, region, method, categories, total )
					SELECT MD5( CONCAT_WS( %s, DATE( created_at ), region, method, categories ) ), DATE( created_at ), region, method, categories, COUNT(*)
					FROM %i GROUP BY DATE( created_at ), region, method, categories',
					$table,
					'|',
					$log
				)
			);
		}
		add_option( self::SINCE_OPTION, time(), '', false );
	}

	/**
	 * Counts one decision.
	 *
	 * @param array<string, mixed> $consent Validated consent.
	 */
	public function add( array $consent ): bool {
		global $wpdb;
		$day        = gmdate( 'Y-m-d', (int) ( $consent['ts'] ?? time() ) );
		$region     = substr( (string) ( $consent['region'] ?? '' ), 0, 10 );
		$method     = substr( (string) ( $consent['method'] ?? '' ), 0, 20 );
		$chosen     = array_map( 'strval', (array) ( $consent['cats'] ?? array() ) );
		$ordered    = array_merge( array_intersect( bwcc()->get( 'categories' )->ids(), $chosen ), array_diff( $chosen, bwcc()->get( 'categories' )->ids() ) );
		$categories = substr( implode( ',', array_unique( $ordered ) ), 0, 191 );
		return false !== $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i ( row_key, day, region, method, categories, total ) VALUES ( %s, %s, %s, %s, %s, 1 ) ON DUPLICATE KEY UPDATE total = total + 1',
				self::table(),
				md5( implode( '|', array( $day, $region, $method, $categories ) ) ),
				$day,
				$region,
				$method,
				$categories
			)
		);
	}

	/**
	 * Outcome of a counted decision.
	 *
	 * @param string   $method   Method.
	 * @param string[] $chosen   Chosen categories.
	 * @param string[] $optional Optional categories of the site.
	 */
	public static function outcome( string $method, array $chosen, array $optional ): string {
		if ( 'implicit' === $method ) {
			return 'notice';
		}
		$chosen = array_diff( $chosen, array( Categories::NECESSARY, '' ) );
		if ( array() === $chosen ) {
			return 'rejected';
		}
		return 'accept_all' === $method || array() === array_diff( $optional, $chosen ) ? 'accepted' : 'partial';
	}

	/**
	 * Totals of a period that ends today.
	 *
	 * The acceptance rates leave out notices, because a visitor who only
	 * closes a notice makes no choice.
	 *
	 * @param int $days Number of days, 1 to 3650.
	 * @return array{days: int, from: string, total: int, choices: int, outcomes: array<string, int>, rate: float, categories: array<string, array{total: int, rate: float}>, regions: array<string, array<string, int>>, periods: array<string, array<string, int>>}
	 */
	public function report( int $days ): array {
		global $wpdb;
		$days     = max( 1, min( 3650, $days ) );
		$from     = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT day, region, method, categories, SUM( total ) AS total FROM %i WHERE day >= %s GROUP BY day, region, method, categories ORDER BY day', self::table(), $from ), ARRAY_A );
		$optional = bwcc()->get( 'categories' )->optional();
		$empty    = array_fill_keys( self::OUTCOMES, 0 );
		$report   = array(
			'days'       => $days,
			'from'       => $from,
			'total'      => 0,
			'choices'    => 0,
			'outcomes'   => $empty,
			'rate'       => 0.0,
			'categories' => array(),
			'regions'    => array(),
			'periods'    => array(),
		);
		$granted  = array_fill_keys( $optional, 0 );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$count   = (int) $row['total'];
			$chosen  = explode( ',', (string) $row['categories'] );
			$outcome = self::outcome( (string) $row['method'], $chosen, $optional );
			$region  = '' !== (string) $row['region'] ? (string) $row['region'] : 'XX';
			$period  = self::period( (string) $row['day'], $days );

			$report['total']               += $count;
			$report['outcomes'][ $outcome ] += $count;
			$report['regions'][ $region ]   = $report['regions'][ $region ] ?? $empty;
			$report['periods'][ $period ]   = $report['periods'][ $period ] ?? $empty;

			$report['regions'][ $region ][ $outcome ] += $count;
			$report['periods'][ $period ][ $outcome ] += $count;
			if ( 'notice' !== $outcome ) {
				$report['choices'] += $count;
				foreach ( array_intersect( $optional, $chosen ) as $category ) {
					$granted[ $category ] += $count;
				}
			}
		}
		$report['rate'] = self::share( $report['outcomes']['accepted'], $report['choices'] );
		foreach ( $granted as $category => $count ) {
			$report['categories'][ $category ] = array(
				'total' => $count,
				'rate'  => self::share( $count, $report['choices'] ),
			);
		}
		uasort(
			$report['regions'],
			static function ( $a, $b ) {
				return array_sum( $b ) - array_sum( $a );
			}
		);
		krsort( $report['periods'] );

		/**
		 * Filters the totals shown in the statistics, the REST route and WP-CLI.
		 *
		 * @param array<string, mixed> $report Totals.
		 */
		return (array) apply_filters( 'bwcc/stats/report', $report );
	}

	/**
	 * Percentage with one decimal place.
	 *
	 * @param int $part  Part.
	 * @param int $whole Whole.
	 */
	public static function share( int $part, int $whole ): float {
		return $whole > 0 ? round( 100 * $part / $whole, 1 ) : 0.0;
	}

	/**
	 * First day of the day, week or month a date belongs to, depending on the length of the report.
	 *
	 * @param string $day  Date, Y-m-d.
	 * @param int    $days Length of the report.
	 */
	protected static function period( string $day, int $days ): string {
		if ( $days <= 31 ) {
			return $day;
		}
		$time = (int) strtotime( $day . ' 00:00:00 UTC' );
		return $days <= 120 ? gmdate( 'Y-m-d', $time - ( (int) gmdate( 'N', $time ) - 1 ) * DAY_IN_SECONDS ) : substr( $day, 0, 7 ) . '-01';
	}

	/**
	 * Deletes counters older than a time.
	 *
	 * @param int $timestamp Unix time.
	 * @return int Deleted rows.
	 */
	public function purge_before( int $timestamp ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), gmdate( 'Y-m-d', $timestamp ) ) );
	}

	/**
	 * Deletes every counter.
	 */
	public function reset(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		update_option( self::SINCE_OPTION, time(), false );
	}
}
