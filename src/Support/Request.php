<?php
/**
 * Request helpers.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Small, side-effect free helpers around the current request.
 *
 * Server variables are never passed on as a whole: every helper reads only
 * the keys it needs and sanitises each value before it reaches a filter, a
 * provider or the rest of the plugin.
 */
class Request {

	/**
	 * Proxy headers offered to the bwcc/client_ip filter, as server variable keys.
	 *
	 * They are not trusted by the plugin itself, because any client can send
	 * them; a site behind a known proxy decides in the filter which one to use.
	 */
	public const PROXY_KEYS = array(
		'HTTP_X_FORWARDED_FOR',
		'HTTP_X_REAL_IP',
		'HTTP_CF_CONNECTING_IP',
		'HTTP_TRUE_CLIENT_IP',
		'HTTP_FASTLY_CLIENT_IP',
		'HTTP_X_CLUSTER_CLIENT_IP',
		'HTTP_FORWARDED',
	);

	/**
	 * Maximum length of a sanitised server value.
	 */
	protected const MAX_LENGTH = 500;

	/**
	 * Sanitised server variables, limited to the given keys.
	 *
	 * Keys that are missing or hold a non-scalar value are left out. Each value
	 * is unslashed, passed through sanitize_text_field() and shortened.
	 *
	 * @param string[]                  $keys   Server variable keys, for example REMOTE_ADDR or HTTP_CF_IPCOUNTRY.
	 * @param array<string, mixed>|null $source Server variables to read; null reads the current request.
	 * @return array<string, string>
	 */
	public static function server_values( array $keys, ?array $source = null ): array {
		$values = array();
		foreach ( array_unique( $keys ) as $key ) {
			$key = strtoupper( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key ) );
			if ( '' === $key ) {
				continue;
			}
			if ( null === $source ) {
				$value = isset( $_SERVER[ $key ] ) && is_scalar( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) ) : null;
			} else {
				$value = isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $source[ $key ] ) ) : null;
			}
			if ( null !== $value && '' !== $value ) {
				$values[ $key ] = substr( $value, 0, self::MAX_LENGTH );
			}
		}
		return $values;
	}

	/**
	 * Server variable key of a request header.
	 *
	 * @param string $name Header name, for example CF-IPCountry.
	 */
	public static function header_key( string $name ): string {
		return 'HTTP_' . strtoupper( str_replace( '-', '_', preg_replace( '/[^A-Za-z0-9_-]/', '', $name ) ) );
	}

	/**
	 * A valid IP address, or an empty string.
	 *
	 * @param mixed $value Candidate value.
	 */
	public static function valid_ip( $value ): string {
		$ip = is_scalar( $value ) ? trim( (string) $value ) : '';
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Visitor IP address from REMOTE_ADDR.
	 *
	 * Proxy headers are not trusted by default because anyone can send them;
	 * sites behind a known proxy filter bwcc/client_ip, which receives the
	 * sanitised proxy headers listed in PROXY_KEYS.
	 *
	 * @param array<string, mixed>|null $server Server variables; null uses the current request.
	 */
	public static function client_ip( ?array $server = null ): string {
		$values = self::server_values( array_merge( array( 'REMOTE_ADDR' ), self::PROXY_KEYS ), $server );
		$ip     = self::valid_ip( $values['REMOTE_ADDR'] ?? '' );

		/**
		 * Filters the visitor IP address used for geolocation and rate limits.
		 *
		 * The returned value is validated as an IP address; anything else
		 * counts as an unknown address.
		 *
		 * @param string                $ip     IP address from REMOTE_ADDR, validated.
		 * @param array<string, string> $values Sanitised REMOTE_ADDR and proxy headers (see Request::PROXY_KEYS).
		 */
		$ip = apply_filters( 'bwcc/client_ip', $ip, $values );
		return self::valid_ip( $ip );
	}

	/**
	 * User agent of the current request.
	 */
	public static function user_agent(): string {
		return self::server_values( array( 'HTTP_USER_AGENT' ) )['HTTP_USER_AGENT'] ?? '';
	}

	/**
	 * A request header.
	 *
	 * @param string $name Header name.
	 */
	public static function header( string $name ): string {
		$key = self::header_key( $name );
		return self::server_values( array( $key ) )[ $key ] ?? '';
	}

	/**
	 * Whether the browser sends the Global Privacy Control signal.
	 */
	public static function gpc(): bool {
		return '1' === trim( self::header( 'Sec-GPC' ) );
	}

	/**
	 * Whether a page builder or editor preview is rendering the page.
	 */
	public static function is_builder_preview(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only detection of editor previews; only the presence of the keys is checked.
		$keys = array( 'elementor-preview', 'et_fb', 'fl_builder', 'bricks', 'ct_builder', 'vc_editable', 'tve', 'brizy-edit-iframe', 'customize_changeset_uuid' );
		foreach ( $keys as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				return true;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return function_exists( 'is_customize_preview' ) && is_customize_preview();
	}
}
