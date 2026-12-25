<?php
/**
 * WP-CLI commands.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Cli;

use Beziworld\CookieConsent\Admin\Transfer;
use Beziworld\CookieConsent\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Manages Beziworld - Cookie Consent: scans, services, the consent log,
 * configuration export and import, and diagnostics.
 *
 * ## EXAMPLES
 *
 *     wp bwcc scan --limit=10
 *     wp bwcc services list --format=table
 *     wp bwcc consents find 3f1c2a1e-...
 *     wp bwcc export --file=consent-config.json
 *     wp bwcc diagnose
 */
class Command {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the command.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Points loopback requests to another base URL.
	 *
	 * @param array<string, mixed> $assoc Arguments.
	 */
	protected function base_url( array $assoc ): void {
		$base = isset( $assoc['base-url'] ) ? untrailingslashit( esc_url_raw( (string) $assoc['base-url'] ) ) : '';
		if ( '' === $base ) {
			return;
		}
		$home = untrailingslashit( home_url() );
		add_filter(
			'bwcc/scanner/request_url',
			static function ( $url ) use ( $home, $base ) {
				return 0 === strpos( (string) $url, $home ) ? $base . substr( (string) $url, strlen( $home ) ) : $url;
			}
		);
	}

	/**
	 * Scans the site for cookies and services.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<pages>]
	 * : Number of pages to load. Default: the setting.
	 *
	 * [--async]
	 * : Schedule the batches with Action Scheduler or WP-Cron instead of running now.
	 *
	 * [--base-url=<url>]
	 * : Reach the site at another base URL (for example behind a proxy).
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function scan( $args, $assoc ) {
		unset( $args );
		$this->base_url( (array) $assoc );
		$scan = array(
			'trigger' => 'cli',
			'sync'    => empty( $assoc['async'] ),
		);
		if ( ! empty( $assoc['limit'] ) ) {
			$scan['limit'] = (int) $assoc['limit'];
		}
		$state = $this->plugin->get( 'scanner' )->start( $scan );
		if ( ! empty( $assoc['async'] ) ) {
			\WP_CLI::success( sprintf( 'Scan scheduled: %d pages.', (int) $state['total'] ) );
			return;
		}
		foreach ( (array) $state['done'] as $done ) {
			\WP_CLI::log( sprintf( '%3d  %s', (int) $done['status'], (string) $done['item'] ) );
		}
		foreach ( (array) $state['errors'] as $error ) {
			\WP_CLI::warning( $error['item'] . ': ' . $error['error'] );
		}
		$summary = (array) $state['summary'];
		\WP_CLI::success(
			sprintf(
				'Scanned %d pages: %d services, %d new, %d to classify, before-consent check: %d ok, %d to fix.',
				(int) ( $summary['pages'] ?? 0 ),
				(int) ( $summary['services'] ?? 0 ),
				count( (array) ( $summary['new'] ?? array() ) ),
				(int) ( $summary['unclassified'] ?? 0 ),
				(int) ( $summary['diagnostics']['ok'] ?? 0 ),
				(int) ( $summary['diagnostics']['fix'] ?? 0 )
			)
		);
		if ( ! empty( $summary['adsense'] ) ) {
			\WP_CLI::warning( 'Google AdSense found: Google requires a certified IAB TCF CMP in the EEA, the UK and Switzerland. This plugin is not one.' );
		}
	}

	/**
	 * Lists or changes services.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, set, classify or unclassified.
	 *
	 * [<id>]
	 * : Service id (set) or item key (classify).
	 *
	 * [--category=<category>]
	 * : Category for set and classify (necessary, preferences, statistics, marketing; ignore for classify).
	 *
	 * [--status=<status>]
	 * : active or ignored (set).
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml. Default: table.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function services( $args, $assoc ) {
		$action = (string) ( $args[0] ?? 'list' );
		$store  = $this->plugin->get( 'services' );
		$format = (string) ( $assoc['format'] ?? 'table' );
		switch ( $action ) {
			case 'list':
				$rows = array();
				foreach ( $store->all() as $id => $service ) {
					$rows[] = array(
						'id'       => $id,
						'name'     => $service['name'],
						'category' => $service['category'],
						'status'   => $service['status'],
						'source'   => $service['source'],
						'cookies'  => count( (array) $service['cookies'] ),
					);
				}
				\WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'name', 'category', 'status', 'source', 'cookies' ) );
				return;
			case 'unclassified':
				$rows = array();
				foreach ( $store->unclassified() as $key => $item ) {
					$rows[] = array(
						'key'    => $key,
						'type'   => $item['type'],
						'sample' => implode( ' ', (array) ( $item['samples'] ?? array() ) ),
					);
				}
				\WP_CLI\Utils\format_items( $format, $rows, array( 'key', 'type', 'sample' ) );
				return;
			case 'set':
				$id     = (string) ( $args[1] ?? '' );
				$fields = array( 'is_new' => false );
				if ( ! empty( $assoc['category'] ) ) {
					if ( ! $this->plugin->get( 'categories' )->has( (string) $assoc['category'] ) ) {
						\WP_CLI::error( 'Unknown category.' );
					}
					$fields['user_category'] = (string) $assoc['category'];
				}
				if ( ! empty( $assoc['status'] ) ) {
					$fields['status'] = 'ignored' === $assoc['status'] ? 'ignored' : 'active';
				}
				if ( ! $store->update( $id, $fields ) ) {
					\WP_CLI::error( 'Unknown service.' );
				}
				$this->plugin->get( 'rules' )->flush();
				\WP_CLI::success( 'Service updated.' );
				return;
			case 'classify':
				$key      = (string) ( $args[1] ?? '' );
				$category = (string) ( $assoc['category'] ?? '' );
				if ( 'ignore' !== $category && ! $this->plugin->get( 'categories' )->has( $category ) ) {
					\WP_CLI::error( 'Unknown category.' );
				}
				if ( ! $store->classify( $key, $category ) ) {
					\WP_CLI::error( 'Unknown item.' );
				}
				$this->plugin->get( 'rules' )->flush();
				\WP_CLI::success( 'Item classified.' );
				return;
		}
		\WP_CLI::error( 'Unknown action.' );
	}

	/**
	 * Works with the consent log.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, count, find, stats or purge.
	 *
	 * [<id>]
	 * : Consent ID (find).
	 *
	 * [--search=<prefix>]
	 * : Consent ID prefix (list).
	 *
	 * [--limit=<n>]
	 * : Rows (list). Default: 20.
	 *
	 * [--days=<n>]
	 * : Period of stats. Default: 30.
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function consents( $args, $assoc ) {
		$action = (string) ( $args[0] ?? 'list' );
		$store  = $this->plugin->get( 'consent_store' );
		$format = (string) ( $assoc['format'] ?? 'table' );
		$fields = array( 'consent_id', 'created_at', 'categories', 'region', 'preset', 'method', 'policy_version' );
		switch ( $action ) {
			case 'count':
				\WP_CLI::log( (string) $store->count() );
				return;
			case 'find':
				$rows = $store->find( (string) ( $args[1] ?? '' ) );
				if ( array() === $rows ) {
					\WP_CLI::error( 'No records for this consent ID.' );
				}
				\WP_CLI\Utils\format_items( $format, $rows, $fields );
				return;
			case 'stats':
				$days = max( 1, (int) ( $assoc['days'] ?? 30 ) );
				\WP_CLI\Utils\format_items( $format, $store->stats( time() - $days * DAY_IN_SECONDS ), array( 'region', 'method', 'total' ) );
				return;
			case 'purge':
				$deleted = $this->plugin->module( \Beziworld\CookieConsent\Consent\Maintenance::class );
				$count   = $deleted ? $deleted->purge() : 0;
				\WP_CLI::success( sprintf( '%d records older than the retention period deleted.', (int) $count ) );
				return;
			case 'list':
				$result = $store->search(
					array(
						'search'   => (string) ( $assoc['search'] ?? '' ),
						'per_page' => (int) ( $assoc['limit'] ?? 20 ),
					)
				);
				\WP_CLI\Utils\format_items( $format, $result['rows'], $fields );
				return;
		}
		\WP_CLI::error( 'Unknown action.' );
	}

	/**
	 * Shows the totals of decisions.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<n>]
	 * : Period in days. Default: 30.
	 *
	 * [--by=<group>]
	 * : outcome, category, region or period. Default: outcome.
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function stats( $args, $assoc ) {
		unset( $args );
		$report = $this->plugin->get( 'statistics' )->report( max( 1, (int) ( $assoc['days'] ?? 30 ) ) );
		$group  = (string) ( $assoc['by'] ?? 'outcome' );
		$rows   = array();
		switch ( $group ) {
			case 'outcome':
				foreach ( $report['outcomes'] as $name => $total ) {
					$rows[] = array(
						'outcome' => $name,
						'total'   => $total,
					);
				}
				break;
			case 'category':
				foreach ( $report['categories'] as $name => $row ) {
					$rows[] = array_merge( array( 'category' => $name ), $row );
				}
				break;
			case 'region':
			case 'period':
				foreach ( $report[ $group . 's' ] as $name => $row ) {
					$rows[] = array_merge( array( $group => $name ), $row );
				}
				break;
			default:
				\WP_CLI::error( 'Unknown group. Use outcome, category, region or period.' );
		}
		if ( array() === $rows ) {
			\WP_CLI::log( 'No decisions in this period.' );
			return;
		}
		\WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $rows, array_keys( $rows[0] ) );
	}

	/**
	 * Exports the configuration (settings and services) as JSON.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<path>]
	 * : Write to a file instead of the standard output.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function export( $args, $assoc ) {
		unset( $args );
		$json = (string) wp_json_encode( Transfer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! empty( $assoc['file'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP-CLI writes to a path chosen by the operator.
			file_put_contents( (string) $assoc['file'], $json );
			\WP_CLI::success( 'Configuration written to ' . $assoc['file'] );
			return;
		}
		\WP_CLI::line( $json );
	}

	/**
	 * Imports a configuration exported with wp bwcc export or the Tools tab.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : JSON file.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function import( $args, $assoc ) {
		unset( $assoc );
		$file = (string) ( $args[0] ?? '' );
		if ( ! is_readable( $file ) ) {
			\WP_CLI::error( 'The file is not readable.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- WP-CLI reads a local file chosen by the operator.
		$result = Transfer::import( (string) file_get_contents( $file ) );
		if ( ! $result['ok'] ) {
			\WP_CLI::error( $result['message'] );
		}
		\WP_CLI::success( $result['message'] );
	}

	/**
	 * Runs the diagnostics and the before-consent check.
	 *
	 * ## OPTIONS
	 *
	 * [--page=<url>]
	 * : Page to check. Default: the home page and scanned pages.
	 *
	 * [--base-url=<url>]
	 * : Reach the site at another base URL.
	 *
	 * [--format=<format>]
	 * : table or json.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function diagnose( $args, $assoc ) {
		unset( $args );
		$this->base_url( (array) $assoc );
		$diagnostics = $this->plugin->get( 'diagnostics' );
		$result      = $diagnostics->run_pre_consent( ! empty( $assoc['page'] ) ? array( (string) $assoc['page'] ) : array() );
		$rows        = array();
		foreach ( array_merge( $diagnostics->environment(), $result['checks'] ) as $check ) {
			$rows[] = array(
				'status' => $check['status'],
				'check'  => $check['id'],
				'title'  => $check['title'],
			);
		}
		\WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $rows, array( 'status', 'check', 'title' ) );
	}

	/**
	 * Asks every visitor for consent again by raising the policy version.
	 *
	 * @param string[]             $args  Positional arguments.
	 * @param array<string, mixed> $assoc Associative arguments.
	 */
	public function reconsent( $args, $assoc ) {
		unset( $args, $assoc );
		$settings = $this->plugin->settings();
		$version  = (int) $settings->get( 'policy_version', 1 ) + 1;
		$settings->set( 'policy_version', $version );
		\WP_CLI::success( sprintf( 'Policy version raised to %d. Visitors will be asked again.', $version ) );
	}
}
