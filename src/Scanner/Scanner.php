<?php
/**
 * Scan orchestration.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Scanner;

use Beziworld\CookieConsent\Services\ServiceStore;
use Beziworld\CookieConsent\Settings\Settings;
use Beziworld\CookieConsent\Support\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Runs scans in batches with Action Scheduler (when available) or WP-Cron,
 * classifies the findings, downloads video thumbnails, runs the
 * before-consent check and notifies about new services.
 *
 * The administrator screen also advances a running scan one batch per
 * status request, so scans finish even when WP-Cron is disabled.
 */
class Scanner {

	public const STATE_OPTION  = 'bwcc_scan_state';
	public const BEACON_OPTION = 'bwcc_beacon';
	public const BATCH_HOOK    = 'bwcc_scan_batch';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Classifier.
	 *
	 * @var Classifier
	 */
	protected $classifier;

	/**
	 * Services.
	 *
	 * @var ServiceStore
	 */
	protected $services;

	/**
	 * Creates the scanner.
	 *
	 * @param Settings     $settings   Settings.
	 * @param Classifier   $classifier Classifier.
	 * @param ServiceStore $services   Services.
	 */
	public function __construct( Settings $settings, Classifier $classifier, ServiceStore $services ) {
		$this->settings   = $settings;
		$this->classifier = $classifier;
		$this->services   = $services;
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( self::BATCH_HOOK, array( $this, 'run_batch' ) );
	}

	/**
	 * Sources of findings.
	 *
	 * @return array<string, SourceInterface>
	 */
	public function sources(): array {
		/**
		 * Filters the scanner sources. Each source turns work items into findings.
		 *
		 * @param array<string, SourceInterface> $sources Sources by id.
		 */
		$sources = (array) apply_filters( 'bwcc/scanner/sources', array( 'crawler' => new CrawlerSource( $this->classifier ) ) );
		return array_filter(
			$sources,
			static function ( $source ) {
				return $source instanceof SourceInterface;
			}
		);
	}

	/**
	 * Current scan state.
	 *
	 * @return array<string, mixed>
	 */
	public function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Saves the scan state (not autoloaded).
	 *
	 * @param array<string, mixed> $state State.
	 */
	protected function save_state( array $state ): void {
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Whether a scan is in progress.
	 */
	public function is_running(): bool {
		$state = $this->state();
		return 'running' === ( $state['status'] ?? '' ) && (int) ( $state['updated'] ?? 0 ) > time() - HOUR_IN_SECONDS;
	}

	/**
	 * Starts a scan.
	 *
	 * @param array<string, mixed> $args trigger (manual, schedule, cli, wizard), limit, sync (run every batch now).
	 * @return array<string, mixed> State.
	 */
	public function start( array $args = array() ): array {
		$limit = (int) ( $args['limit'] ?? $this->settings->get( 'scan_limit', 25 ) );
		$queue = array();
		foreach ( $this->sources() as $id => $source ) {
			foreach ( $source->items( max( 1, $limit ) ) as $item ) {
				$queue[] = array( $id, $item );
			}
		}
		$state = array(
			'id'       => wp_generate_uuid4(),
			'status'   => 'running',
			'trigger'  => (string) ( $args['trigger'] ?? 'manual' ),
			'queue'    => $queue,
			'total'    => count( $queue ),
			'done'     => array(),
			'errors'   => array(),
			'findings' => Classifier::empty_findings(),
			'context'  => array(),
			'started'  => time(),
			'updated'  => time(),
			'finished' => (int) ( $this->state()['finished'] ?? 0 ),
			'summary'  => array(),
		);
		$this->save_state( $state );

		/**
		 * Fires when a scan starts.
		 *
		 * @param array<string, mixed> $state Scan state.
		 */
		do_action( 'bwcc/scan/started', $state );

		if ( ! empty( $args['sync'] ) ) {
			while ( $this->is_running() ) {
				$this->run_batch();
			}
			return $this->state();
		}
		$this->schedule();
		return $state;
	}

	/**
	 * Schedules the next batch.
	 */
	protected function schedule(): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::BATCH_HOOK, array(), 'bwcc' );
			return;
		}
		if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_single_event( time(), self::BATCH_HOOK );
		}
	}

	/**
	 * Processes one batch of work items.
	 */
	public function run_batch(): void {
		$state = $this->state();
		if ( 'running' !== ( $state['status'] ?? '' ) ) {
			return;
		}
		$sources  = $this->sources();
		$batch    = max( 1, (int) $this->settings->get( 'scan_batch', 3 ) );
		$context  = (array) ( $state['context'] ?? array() );
		$findings = (array) ( $state['findings'] ?? Classifier::empty_findings() );
		for ( $i = 0; $i < $batch && ! empty( $state['queue'] ); $i++ ) {
			list( $source_id, $item ) = array_shift( $state['queue'] );
			if ( ! isset( $sources[ $source_id ] ) ) {
				continue;
			}
			$result   = $sources[ $source_id ]->process( (string) $item, $context, $findings );
			$findings = $result['findings'];

			$state['done'][] = array(
				'item'   => (string) $item,
				'status' => (int) $result['status'],
			);
			if ( '' !== $result['error'] ) {
				$state['errors'][] = array(
					'item'  => (string) $item,
					'error' => substr( (string) $result['error'], 0, 300 ),
				);
			}
		}
		$state['context']  = $context;
		$state['findings'] = $findings;
		$state['updated']  = time();
		if ( empty( $state['queue'] ) ) {
			$this->save_state( $state );
			$this->finish();
			return;
		}
		$this->save_state( $state );
		$this->schedule();
	}

	/**
	 * Classifies the findings and completes the scan.
	 */
	public function finish(): void {
		$state    = $this->state();
		$findings = (array) ( $state['findings'] ?? Classifier::empty_findings() );
		$findings = $this->merge_beacon( $findings );
		$before   = array_keys( $this->services->all() );
		$result   = $this->classifier->apply( $findings, $this->services );
		$new      = array_values( array_diff( $result['services'], $before ) );

		if ( $this->settings->get( 'download_thumbnails' ) ) {
			$thumbnails = bwcc()->get( 'thumbnails' );
			foreach ( array_slice( array_keys( (array) ( $findings['embeds'] ?? array() ) ), 0, 30 ) as $src ) {
				$thumbnails->download( (string) $src );
			}
		}
		bwcc()->get( 'rules' )->flush();

		$state['status']   = 'done';
		$state['finished'] = time();
		$state['updated']  = time();
		$state['context']  = array();
		$state['summary']  = array(
			'pages'        => count( (array) $state['done'] ),
			'services'     => count( $result['services'] ),
			'new'          => $new,
			'unclassified' => count( $this->services->unclassified() ),
			'adsense'      => $result['adsense'],
			'fonts'        => array_keys( (array) ( $findings['fonts'] ?? array() ) ),
			'ip_transfer'  => $this->ip_transfer_hosts( $findings ),
		);
		$this->save_state( $state );

		try {
			$state['summary']['diagnostics'] = bwcc()->get( 'diagnostics' )->pre_consent_summary();
			$this->save_state( $state );
		} catch ( \Throwable $e ) {
			$state['summary']['diagnostics'] = array();
		}

		$this->notify( $state );

		/**
		 * Fires when a scan is complete.
		 *
		 * @param array<string, mixed> $state Scan state with the summary.
		 */
		do_action( 'bwcc/scan/finished', $state );
	}

	/**
	 * Hosts that receive the visitor IP address before consent without cookies (fonts, emoji, CDNs).
	 *
	 * @param array<string, mixed> $findings Findings.
	 * @return array<string, string> Host => service id.
	 */
	protected function ip_transfer_hosts( array $findings ): array {
		$signatures = bwcc()->get( 'signatures' );
		$rules      = bwcc()->get( 'rules' );
		$out        = array();
		foreach ( (array) ( $findings['urls'] ?? array() ) as $url => $info ) {
			$url  = (string) $url;
			$held = null !== $rules->for_url( $url ) || ( 'link' === ( $info['type'] ?? '' ) && null !== $rules->for_hint( $url ) );
			// Only resources that still load before consent are listed; held-back ones wait anyway.
			if ( Url::is_first_party( $url ) || $held ) {
				continue;
			}
			$service    = $signatures->match_url( $url );
			$definition = '' !== $service ? $signatures->service( $service ) : null;
			if ( null === $definition || ! empty( $definition['ip_transfer'] ) ) {
				$out[ Url::host( $url ) ] = $service;
			}
		}
		return $out;
	}

	/**
	 * Notifies the administrator about services that need a review.
	 *
	 * @param array<string, mixed> $state Scan state.
	 */
	protected function notify( array $state ): void {
		$summary = (array) $state['summary'];
		$count   = count( (array) $summary['new'] ) + (int) $summary['unclassified'];
		update_option( 'bwcc_attention', $count, false );
		if ( 0 === $count || ! $this->settings->get( 'notify_email' ) || 'schedule' !== $state['trigger'] ) {
			return;
		}
		$admin = (string) get_option( 'admin_email' );
		if ( ! is_email( $admin ) ) {
			return;
		}
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] New cookies or services to review', 'beziworld-cookie-consent' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		/* translators: %d: number of items. */
		$body = sprintf( __( 'The scheduled cookie scan found %d new services or items without a category. Review them before they appear in the banner:', 'beziworld-cookie-consent' ), $count ) . "\n\n" . admin_url( 'options-general.php?page=bwcc&tab=services' );
		wp_mail( $admin, $subject, $body );
	}

	/**
	 * Records a report of the browser scanner.
	 *
	 * Administrator reports are classified at once; sampled visitor reports
	 * are kept (capped) and classified with the next scan.
	 *
	 * @param array<string, mixed> $report   Validated report: page, cookies, local, session, idb, hosts.
	 * @param bool                 $is_admin Whether an administrator sent it.
	 */
	public function beacon( array $report, bool $is_admin ): void {
		$page     = home_url( (string) $report['page'] );
		$findings = Classifier::empty_findings();
		$cookies  = array();
		foreach ( (array) $report['cookies'] as $name ) {
			$cookies[] = array( 'name' => (string) $name );
		}
		$findings = $this->classifier->add_cookies( $findings, $cookies, $page, 'browser' );
		foreach ( array_merge( (array) $report['local'], (array) $report['session'], (array) $report['idb'] ) as $key ) {
			$findings['storage'][ (string) $key ] = array( 'page' => $page );
		}
		foreach ( (array) $report['hosts'] as $host ) {
			$findings['urls'][ 'https://' . $host . '/' ] = array(
				'type'  => 'request',
				'pages' => array( $page ),
			);
		}
		if ( $is_admin ) {
			$this->classifier->apply( $findings, $this->services );
			bwcc()->get( 'rules' )->flush();
			return;
		}
		$stored = get_option( self::BEACON_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( array( 'cookies', 'storage', 'urls' ) as $key ) {
			$stored[ $key ] = array_slice( array_merge( (array) ( $stored[ $key ] ?? array() ), (array) $findings[ $key ] ), 0, 300, true );
		}
		update_option( self::BEACON_OPTION, $stored, false );
	}

	/**
	 * Merges stored visitor reports into findings and clears them.
	 *
	 * @param array<string, mixed> $findings Findings.
	 * @return array<string, mixed>
	 */
	protected function merge_beacon( array $findings ): array {
		$stored = get_option( self::BEACON_OPTION, array() );
		if ( ! is_array( $stored ) || array() === $stored ) {
			return $findings;
		}
		foreach ( array( 'cookies', 'storage', 'urls' ) as $key ) {
			$findings[ $key ] = array_merge( (array) ( $stored[ $key ] ?? array() ), (array) ( $findings[ $key ] ?? array() ) );
		}
		delete_option( self::BEACON_OPTION );
		return $findings;
	}
}
