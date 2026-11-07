<?php
/**
 * Consent log storage contract.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Stores consent records as proof of consent.
 *
 * A record: consent_id, created_at (UTC, Y-m-d H:i:s), policy_version,
 * banner_version, categories (comma separated), region, preset, method,
 * gpc, ip_hash, ua_hash, user_id, url.
 */
interface ConsentStoreInterface {

	/**
	 * Stores a record.
	 *
	 * @param array<string, mixed> $record Record.
	 * @return bool Whether it was stored.
	 */
	public function insert( array $record ): bool;

	/**
	 * Records of one consent ID, newest first.
	 *
	 * @param string $consent_id Consent ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function find( string $consent_id ): array;

	/**
	 * Page of records.
	 *
	 * @param array<string, mixed> $args search (consent ID prefix), region, method, from, to, page, per_page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function search( array $args ): array;

	/**
	 * Calls a callback for every record matching the arguments, in batches.
	 *
	 * @param array<string, mixed> $args     Same as search(), without paging.
	 * @param callable             $callback Receives one record.
	 */
	public function each( array $args, callable $callback ): void;

	/**
	 * Deletes records older than a time.
	 *
	 * @param int $timestamp Unix time.
	 * @return int Deleted records.
	 */
	public function purge_before( int $timestamp ): int;

	/**
	 * Records of a user (personal data export).
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function for_user( int $user_id ): array;

	/**
	 * Deletes the records of a user (personal data erasure).
	 *
	 * @param int $user_id User ID.
	 * @return int Deleted records.
	 */
	public function delete_for_user( int $user_id ): int;

	/**
	 * Decision counts per region and method since a time.
	 *
	 * @param int $since Unix time.
	 * @return array<int, array<string, mixed>> Rows with region, method and total.
	 */
	public function stats( int $since ): array;

	/**
	 * Total number of records.
	 */
	public function count(): int;
}
