<?php
/**
 * Recording of consent decisions.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

use Beziworld\CookieConsent\Plugin;
use Beziworld\CookieConsent\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Validates a decision sent by the browser, writes the proof record and
 * returns the signed cookie value.
 *
 * The endpoint is public, so nothing from the request is stored as free
 * text: every field is validated against fixed formats and lists, the page
 * URL is reduced to a path of this site, and the number of decisions per
 * IP hash is limited.
 */
class Recorder {

	/**
	 * Oldest repeated decision accepted, in seconds (13 months of 30 days).
	 */
	protected const MAX_AGE = 33696000;

	/**
	 * Difference allowed between the times of two attempts, in seconds.
	 */
	protected const TOLERANCE = 5;

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the recorder.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Handles one decision.
	 *
	 * The time of a decision is set by the server. A decision sent again after a
	 * failed attempt carries its age in seconds: it keeps its own time and policy
	 * version, so it never covers services or policies that came later, and it is
	 * neither logged nor counted twice when the first attempt did arrive.
	 *
	 * @param array<string, mixed> $input Decoded request body: consent (payload), bv (banner version), url, age (repeated decisions only).
	 * @param int                  $user_id Current user ID, 0 for guests.
	 * @return array{ok: bool, code: string, value?: string, consent?: array<string, mixed>, logged?: bool, expires?: int}
	 */
	public function record( array $input, int $user_id = 0 ): array {
		$settings = $this->plugin->settings();
		$ip       = Request::client_ip();
		$ip_hash  = ConsentCookie::hash( $ip, 'ip' );
		$limit    = (int) $settings->get( 'rate_limit', 20 );
		if ( ! $this->plugin->get( 'rate_limiter' )->hit( 'consent|' . $ip_hash, max( 1, $limit ) ) ) {
			return array(
				'ok'   => false,
				'code' => 'rate_limited',
			);
		}

		$cookie  = $this->plugin->get( 'consent_cookie' );
		$payload = isset( $input['consent'] ) && is_array( $input['consent'] ) ? $input['consent'] : array();
		if ( empty( $payload['id'] ) ) {
			$payload['id'] = wp_generate_uuid4();
		}
		$version  = (int) $settings->get( 'policy_version', 1 );
		$repeated = isset( $input['age'] ) && is_numeric( $input['age'] );
		$age      = $repeated ? (int) min( self::MAX_AGE, max( 0, (float) $input['age'] ) ) : 0;

		$payload['ts'] = time() - $age;
		$payload['v']  = $repeated && isset( $payload['v'] ) && is_numeric( $payload['v'] ) ? min( $version, max( 0, (int) $payload['v'] ) ) : $version;
		$consent       = $cookie->validate( $payload );
		if ( null === $consent ) {
			return array(
				'ok'   => false,
				'code' => 'invalid',
			);
		}

		/**
		 * Filters a consent before it is signed and logged.
		 *
		 * Return null to reject the decision.
		 *
		 * @param array<string, mixed> $consent Validated consent.
		 * @param array<string, mixed> $input   Request body.
		 */
		$consent = apply_filters( 'bwcc/consent/before_save', $consent, $input );
		if ( ! is_array( $consent ) ) {
			return array(
				'ok'   => false,
				'code' => 'rejected',
			);
		}

		$known  = $repeated && $this->is_logged( $consent );
		$logged = $known;
		if ( ! $known && $settings->get( 'log_enabled' ) ) {
			$banner = isset( $input['bv'] ) && is_string( $input['bv'] ) && preg_match( '/^[a-z0-9.\-]{1,20}$/', $input['bv'] ) ? $input['bv'] : '';
			$record = array(
				'consent_id'     => $consent['id'],
				'created_at'     => gmdate( 'Y-m-d H:i:s', (int) $consent['ts'] ),
				'policy_version' => (int) $consent['v'],
				'banner_version' => $banner,
				'categories'     => implode( ',', (array) $consent['cats'] ),
				'region'         => (string) $consent['region'],
				'preset'         => (string) $consent['preset'],
				'method'         => (string) $consent['method'],
				'gpc'            => (int) $consent['gpc'],
				'ip_hash'        => $ip_hash,
				'ua_hash'        => ConsentCookie::hash( Request::user_agent(), 'ua' ),
				'user_id'        => $user_id,
				'url'            => self::path( isset( $input['url'] ) && is_string( $input['url'] ) ? $input['url'] : '' ),
			);

			/**
			 * Filters a consent log record before it is stored.
			 *
			 * @param array<string, mixed> $record  Record.
			 * @param array<string, mixed> $consent Consent.
			 */
			$record = (array) apply_filters( 'bwcc/consent/record', $record, $consent );
			$logged = $this->plugin->get( 'consent_store' )->insert( $record );
		}

		if ( ! $known && $settings->get( 'stats_enabled', true ) ) {
			$this->plugin->get( 'statistics' )->add( $consent );
		}

		$preset  = $this->plugin->get( 'presets' )->get( (string) $consent['preset'] );
		$months  = $preset ? $preset->expiry_months() : 12;
		$value   = $cookie->encode( $consent );
		$options = $cookie->cookie_options( $months );

		/**
		 * Fires after a consent decision was validated and logged.
		 *
		 * A repeated decision that is already in the log does not fire it again.
		 *
		 * @param array<string, mixed> $consent Consent.
		 * @param bool                 $logged  Whether a log record was stored.
		 */
		if ( ! $known ) {
			do_action( 'bwcc/consent/saved', $consent, $logged );
		}

		return array(
			'ok'      => true,
			'code'    => 'saved',
			'value'   => $value,
			'consent' => $consent,
			'logged'  => $logged,
			'expires' => (int) $options['expires'] - $age,
		);
	}

	/**
	 * Whether a repeated decision reached the log in its first attempt.
	 *
	 * @param array<string, mixed> $consent Validated consent.
	 */
	protected function is_logged( array $consent ): bool {
		$rows = $this->plugin->get( 'consent_store' )->find( (string) $consent['id'] );
		$row  = $rows[0] ?? null;
		return is_array( $row )
			&& implode( ',', (array) $consent['cats'] ) === (string) ( $row['categories'] ?? '' )
			&& (string) $consent['method'] === (string) ( $row['method'] ?? '' )
			&& (int) strtotime( (string) ( $row['created_at'] ?? '' ) . ' UTC' ) >= (int) $consent['ts'] - self::TOLERANCE;
	}

	/**
	 * Path of a page of this site, without the query string.
	 *
	 * @param string $url URL sent by the browser.
	 */
	public static function path( string $url ): string {
		$url  = esc_url_raw( $url );
		$home = wp_parse_url( home_url( '/' ) );
		$part = wp_parse_url( $url );
		if ( ! is_array( $part ) || ! is_array( $home ) || ( isset( $part['host'] ) && strtolower( (string) $part['host'] ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) ) {
			return '';
		}
		return substr( sanitize_text_field( (string) ( $part['path'] ?? '/' ) ), 0, 255 );
	}
}
