<?php
/**
 * Scanner source contract.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * A source of scan findings, such as the server-side crawler.
 */
interface SourceInterface {

	/**
	 * Source id.
	 */
	public function id(): string;

	/**
	 * Work items of a new scan (for the crawler: page URLs).
	 *
	 * @param int $limit Maximum number of items.
	 * @return string[]
	 */
	public function items( int $limit ): array;

	/**
	 * Processes one work item and returns findings to merge.
	 *
	 * @param string               $item     Work item.
	 * @param array<string, mixed> $context  Shared scan context (cookie jar and similar), passed by reference.
	 * @param array<string, mixed> $findings Findings so far.
	 * @return array{findings: array<string, mixed>, status: int, error: string}
	 */
	public function process( string $item, array &$context, array $findings ): array;
}
