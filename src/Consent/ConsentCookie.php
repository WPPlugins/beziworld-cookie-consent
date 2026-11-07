<?php
/**
 * Signed consent cookie.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

use Beziworld\CookieConsent\Regions\RegionResolver;
use Beziworld\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Encodes, signs and verifies the bwcc_consent cookie.
 *
 * The value is base64url(JSON) "." signature, where the JSON holds id,
 * v (policy version), ts, cats, region, preset, method, gpc and sh (service
 * hashes of the accepted categories). The signature is a truncated
 * HMAC-SHA256 with a site secret, so PHP can trust the cookie
 * (bwcc_has_consent(), the WP Consent API). The browser writes the cookie
 * unsigned right after a decision and replaces it with the signed value
 * returned by the consent endpoint.
 */
class ConsentCookie {

	public const NAME          = 'bwcc_consent';
	public const REGION_COOKIE = 'bwcc_region';
	public const SECRET_OPTION = 'bwcc_secret';
	public const METHODS       = array( 'accept_all', 'reject_all', 'custom', 'gpc', 'placeholder', 'api', 'close', 'implicit', 'withdraw' );

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Cached decoded cookie of the current request.
	 *
	 * @var array<string, mixed>|null|false
	 */
	protected $current = false;

	/**
	 * Creates the helper.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Site secret used for signatures and hashes; created on first use.
	 */
	public static function secret(): string {
		$secret = get_option( self::SECRET_OPTION, '' );
		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = wp_generate_password( 64, true, true );
			update_option( self::SECRET_OPTION, $secret, true );
		}
		return $secret;
	}

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $data Data.
	 */
	public static function b64( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Cookie value encoding, not obfuscation.
	}

	/**
	 * Decodes URL-safe base64.
	 *
	 * @param string $data Encoded data.
	 * @return string|false
	 */
	public static function unb64( string $data ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]*$/', $data ) ) {
			return false;
		}
		return base64_decode( strtr( $data, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $data ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Cookie value decoding, not obfuscation.
	}

	/**
	 * Signature of an encoded payload.
	 *
	 * @param string $payload Encoded payload.
	 */
	public static function sign( string $payload ): string {
		return substr( self::b64( hash_hmac( 'sha256', 'consent|' . $payload, self::secret(), true ) ), 0, 22 );
	}

	/**
	 * Keyed hash of a value for the consent log (IP address, user agent).
	 *
	 * @param string $value Value.
	 * @param string $kind  Domain separation label.
	 */
	public static function hash( string $value, string $kind ): string {
		return '' === $value ? '' : hash_hmac( 'sha256', $kind . '|' . $value, self::secret() );
	}

	/**
	 * Signed cookie value of a consent.
	 *
	 * @param array<string, mixed> $consent Validated consent.
	 */
	public function encode( array $consent ): string {
		$payload = self::b64( (string) wp_json_encode( $consent ) );
		return $payload . '.' . self::sign( $payload );
	}

	/**
	 * Decodes a cookie value.
	 *
	 * @param string $value         Cookie value.
	 * @param bool   $require_valid Whether the signature must be present and valid.
	 * @return array<string, mixed>|null
	 */
	public function decode( string $value, bool $require_valid = true ): ?array {
		$value = rawurldecode( trim( $value ) );
		$parts = explode( '.', $value );
		if ( 2 !== count( $parts ) || strlen( $parts[0] ) > 2048 ) {
			return null;
		}
		list( $payload, $signature ) = $parts;
		if ( $require_valid && ( '' === $signature || ! hash_equals( self::sign( $payload ), $signature ) ) ) {
			return null;
		}
		$json = self::unb64( $payload );
		if ( false === $json ) {
			return null;
		}
		$data = json_decode( $json, true );
		return is_array( $data ) ? $this->validate( $data ) : null;
	}

	/**
	 * Validates and normalises a consent payload.
	 *
	 * @param array<string, mixed> $data Raw payload.
	 * @return array<string, mixed>|null Normalised consent, or null when invalid.
	 */
	public function validate( array $data ): ?array {
		$id = isset( $data['id'] ) && is_string( $data['id'] ) ? strtolower( $data['id'] ) : '';
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id ) ) {
			return null;
		}
		$known = bwcc()->get( 'categories' )->ids();
		$cats  = array( Categories::NECESSARY );
		foreach ( isset( $data['cats'] ) && is_array( $data['cats'] ) ? $data['cats'] : array() as $cat ) {
			if ( is_string( $cat ) && in_array( $cat, $known, true ) && ! in_array( $cat, $cats, true ) ) {
				$cats[] = $cat;
			}
		}
		$ts = isset( $data['ts'] ) ? (int) $data['ts'] : 0;
		if ( $ts <= 0 || $ts > time() + DAY_IN_SECONDS ) {
			return null;
		}
		$preset = isset( $data['preset'] ) && is_string( $data['preset'] ) ? sanitize_key( $data['preset'] ) : '';
		if ( '' !== $preset && null === bwcc()->get( 'presets' )->get( $preset ) ) {
			$preset = '';
		}
		$method = isset( $data['method'] ) && is_string( $data['method'] ) && in_array( $data['method'], self::METHODS, true ) ? $data['method'] : 'custom';
		$hashes = array();
		foreach ( isset( $data['sh'] ) && is_array( $data['sh'] ) ? $data['sh'] : array() as $cat => $hash ) {
			if ( in_array( $cat, $known, true ) && is_string( $hash ) && preg_match( '/^[0-9a-f]{6}$/', $hash ) ) {
				$hashes[ $cat ] = $hash;
			}
		}
		return array(
			'id'     => $id,
			'v'      => max( 0, (int) ( $data['v'] ?? 0 ) ),
			'ts'     => $ts,
			'cats'   => $cats,
			'region' => RegionResolver::normalize( isset( $data['region'] ) && is_string( $data['region'] ) ? $data['region'] : '' ),
			'preset' => $preset,
			'method' => $method,
			'gpc'    => ! empty( $data['gpc'] ) ? 1 : 0,
			'sh'     => (object) $hashes,
		);
	}

	/**
	 * Consent of the current request from a valid signed cookie.
	 *
	 * @return array<string, mixed>|null
	 */
	public function current(): ?array {
		if ( false === $this->current ) {
			// Limited to the characters of a signed value (base64url, dot, percent-encoding) before decode() checks the signature.
			$raw           = isset( $_COOKIE[ self::NAME ] ) && is_string( $_COOKIE[ self::NAME ] ) ? (string) preg_replace( '/[^A-Za-z0-9._%-]/', '', sanitize_text_field( wp_unslash( $_COOKIE[ self::NAME ] ) ) ) : '';
			$this->current = '' !== $raw ? $this->decode( $raw ) : null;
			if ( is_array( $this->current ) && ! $this->is_current( $this->current ) ) {
				$this->current = null;
			}
		}
		return $this->current;
	}

	/**
	 * Forgets the cached cookie of the request (tests).
	 */
	public function reset(): void {
		$this->current = false;
	}

	/**
	 * Whether a consent is still valid: policy version and expiry.
	 *
	 * @param array<string, mixed> $consent Consent.
	 */
	public function is_current( array $consent ): bool {
		if ( (int) $consent['v'] !== (int) $this->settings->get( 'policy_version', 1 ) ) {
			return false;
		}
		$preset = bwcc()->get( 'presets' )->get( (string) $consent['preset'] );
		$months = $preset ? $preset->expiry_months() : 12;
		$valid  = (int) $consent['ts'] + $months * 30 * DAY_IN_SECONDS > time();

		/**
		 * Filters whether a stored consent is still valid.
		 *
		 * @param bool                 $valid   Whether the consent is valid.
		 * @param array<string, mixed> $consent Consent.
		 */
		return (bool) apply_filters( 'bwcc/consent/valid', $valid, $consent );
	}

	/**
	 * Attributes of the consent cookie.
	 *
	 * @param int $months Lifetime in months.
	 * @return array<string, mixed>
	 */
	public function cookie_options( int $months ): array {
		$domain = trim( (string) $this->settings->get( 'cookie_domain', '' ) );
		return array(
			'expires'  => time() + max( 1, $months ) * 30 * DAY_IN_SECONDS,
			'path'     => '/',
			'domain'   => $domain,
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
		);
	}
}
