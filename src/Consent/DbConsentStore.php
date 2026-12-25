<?php
/**
 * Consent log in a database table.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Stores consent records in the {prefix}bwcc_consents table.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The consent log is the plugin's own table; records are written once and read in the admin only.
 */
class DbConsentStore implements ConsentStoreInterface {

	/**
	 * Table name with the prefix.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bwcc_consents';
	}

	/**
	 * Creates or updates the table.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				consent_id char(36) NOT NULL,
				created_at datetime NOT NULL,
				policy_version int(10) unsigned NOT NULL DEFAULT 0,
				banner_version varchar(20) NOT NULL DEFAULT '',
				categories varchar(191) NOT NULL DEFAULT '',
				region varchar(10) NOT NULL DEFAULT '',
				preset varchar(40) NOT NULL DEFAULT '',
				method varchar(20) NOT NULL DEFAULT '',
				gpc tinyint(1) unsigned NOT NULL DEFAULT 0,
				ip_hash char(64) NOT NULL DEFAULT '',
				ua_hash char(64) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				url varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY consent_id (consent_id),
				KEY created_at (created_at),
				KEY user_id (user_id)
			) {$charset};"
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function insert( array $record ): bool {
		global $wpdb;
		$row = array(
			'consent_id'     => substr( (string) ( $record['consent_id'] ?? '' ), 0, 36 ),
			'created_at'     => (string) ( $record['created_at'] ?? gmdate( 'Y-m-d H:i:s' ) ),
			'policy_version' => (int) ( $record['policy_version'] ?? 0 ),
			'banner_version' => substr( (string) ( $record['banner_version'] ?? '' ), 0, 20 ),
			'categories'     => substr( (string) ( $record['categories'] ?? '' ), 0, 191 ),
			'region'         => substr( (string) ( $record['region'] ?? '' ), 0, 10 ),
			'preset'         => substr( (string) ( $record['preset'] ?? '' ), 0, 40 ),
			'method'         => substr( (string) ( $record['method'] ?? '' ), 0, 20 ),
			'gpc'            => empty( $record['gpc'] ) ? 0 : 1,
			'ip_hash'        => substr( (string) ( $record['ip_hash'] ?? '' ), 0, 64 ),
			'ua_hash'        => substr( (string) ( $record['ua_hash'] ?? '' ), 0, 64 ),
			'user_id'        => (int) ( $record['user_id'] ?? 0 ),
			'url'            => substr( (string) ( $record['url'] ?? '' ), 0, 255 ),
		);
		return false !== $wpdb->insert( self::table(), $row, array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function find( string $consent_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE consent_id = %s ORDER BY id DESC LIMIT 100', self::table(), strtolower( $consent_id ) ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Values of the fixed filter conditions, in the order of FILTER.
	 *
	 * Every condition is always present and switched off by an empty value,
	 * so the query text never changes and every value goes through prepare().
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<int, string>
	 */
	protected function filter_values( array $args ): array {
		global $wpdb;
		$search = (string) ( $args['search'] ?? '' );
		$values = array();
		$values[] = $search;
		$values[] = $wpdb->esc_like( strtolower( $search ) ) . '%';
		foreach ( array( 'region', 'method', 'from', 'to' ) as $key ) {
			$values[] = (string) ( $args[ $key ] ?? '' );
			$values[] = (string) ( $args[ $key ] ?? '' );
		}
		return $values;
	}

	/**
	 * {@inheritDoc}
	 */
	public function search( array $args ): array {
		global $wpdb;
		$v        = $this->filter_values( $args );
		$per_page = max( 1, min( 500, (int) ( $args['per_page'] ?? 50 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$table    = self::table();

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR consent_id LIKE %s ) AND ( %s = '' OR region = %s ) AND ( %s = '' OR method = %s ) AND ( %s = '' OR created_at >= %s ) AND ( %s = '' OR created_at <= %s )",
				$table,
				$v[0], $v[1], $v[2], $v[3], $v[4], $v[5], $v[6], $v[7], $v[8], $v[9]
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR consent_id LIKE %s ) AND ( %s = '' OR region = %s ) AND ( %s = '' OR method = %s ) AND ( %s = '' OR created_at >= %s ) AND ( %s = '' OR created_at <= %s ) ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$v[0], $v[1], $v[2], $v[3], $v[4], $v[5], $v[6], $v[7], $v[8], $v[9],
				$per_page,
				( $page - 1 ) * $per_page
			),
			ARRAY_A
		);

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function each( array $args, callable $callback ): void {
		global $wpdb;
		$v     = $this->filter_values( $args );
		$table = self::table();
		$last  = PHP_INT_MAX;
		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE ( %s = '' OR consent_id LIKE %s ) AND ( %s = '' OR region = %s ) AND ( %s = '' OR method = %s ) AND ( %s = '' OR created_at >= %s ) AND ( %s = '' OR created_at <= %s ) AND id < %d ORDER BY id DESC LIMIT 500",
					$table,
					$v[0], $v[1], $v[2], $v[3], $v[4], $v[5], $v[6], $v[7], $v[8], $v[9],
					$last
				),
				ARRAY_A
			);
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $row ) {
				$callback( $row );
				$last = (int) $row['id'];
			}
		} while ( 500 === count( $rows ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function purge_before( int $timestamp ): int {
		global $wpdb;
		$deleted = 0;
		// Short statements keep the table available for new decisions.
		for ( $i = 0; $i < 500; $i++ ) {
			$count    = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 5000', self::table(), gmdate( 'Y-m-d H:i:s', $timestamp ) ) );
			$deleted += $count;
			if ( $count < 5000 ) {
				break;
			}
		}
		return $deleted;
	}

	/**
	 * {@inheritDoc}
	 */
	public function for_user( int $user_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 1000', self::table(), $user_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One page of the records of a user, oldest first.
	 *
	 * @param int $user_id  User ID.
	 * @param int $page     Page, from 1.
	 * @param int $per_page Records per page.
	 * @return array<int, array<string, mixed>>
	 */
	public function for_user_page( int $user_id, int $page, int $per_page ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d', self::table(), $user_id, $per_page, ( max( 1, $page ) - 1 ) * $per_page ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function delete_for_user( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', self::table(), $user_id ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function stats( int $since ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT region, method, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY region, method ORDER BY total DESC', self::table(), gmdate( 'Y-m-d H:i:s', $since ) ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
	}
}
