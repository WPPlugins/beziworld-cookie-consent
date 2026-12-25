<?php
/**
 * Visitor address behind a trusted proxy.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Support;

use Beziworld\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the visitor address from a proxy header, but only when the connection
 * itself comes from a proxy the administrator named.
 *
 * Any client can send X-Forwarded-For or CF-Connecting-IP, so a header is
 * ignored unless REMOTE_ADDR belongs to the trusted ranges. The feature is off
 * until it is configured.
 */
class TrustedProxy {

	public const OFF        = 'off';
	public const CLOUDFLARE = 'cloudflare';
	public const CUSTOM     = 'custom';

	/**
	 * Header choices of the custom mode: setting value => server variable key.
	 */
	public const HEADERS = array(
		'x-forwarded-for'     => 'HTTP_X_FORWARDED_FOR',
		'x-real-ip'           => 'HTTP_X_REAL_IP',
		'cf-connecting-ip'    => 'HTTP_CF_CONNECTING_IP',
		'true-client-ip'      => 'HTTP_TRUE_CLIENT_IP',
		'fastly-client-ip'    => 'HTTP_FASTLY_CLIENT_IP',
		'x-cluster-client-ip' => 'HTTP_X_CLUSTER_CLIENT_IP',
	);

	/**
	 * Address ranges of Cloudflare (https://www.cloudflare.com/ips/).
	 */
	protected const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * Loopback, private and link-local ranges, for a proxy on the same network.
	 */
	protected const PRIVATE_RANGES = array(
		'127.0.0.0/8',
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'169.254.0.0/16',
		'100.64.0.0/10',
		'::1/128',
		'fc00::/7',
		'fe80::/10',
	);

	/**
	 * Ranges behind the names accepted in the list of trusted proxies.
	 *
	 * @param string $name cloudflare or private.
	 * @return string[]
	 */
	public static function named_ranges( string $name ): array {
		$ranges = array();
		if ( 'cloudflare' === $name ) {
			$ranges = self::CLOUDFLARE_RANGES;
		} elseif ( 'private' === $name ) {
			$ranges = self::PRIVATE_RANGES;
		}

		/**
		 * Filters the address ranges behind a name in the list of trusted proxies.
		 *
		 * @param string[] $ranges Ranges in CIDR notation.
		 * @param string   $name   Name: cloudflare or private.
		 */
		return array_filter( (array) apply_filters( 'bwcc/trusted_proxy/ranges', $ranges, $name ), 'is_string' );
	}

	/**
	 * Valid entries of a list of trusted proxies.
	 *
	 * Accepts IPv4 and IPv6 addresses, CIDR ranges and the names "cloudflare"
	 * and "private", separated by new lines, commas or spaces.
	 *
	 * @param string $text List.
	 * @return string[]
	 */
	public static function parse_list( string $text ): array {
		$out = array();
		foreach ( (array) preg_split( '/[\s,;]+/', strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			$entry = (string) $entry;
			if ( in_array( $entry, array( 'cloudflare', 'private' ), true ) || self::is_range( $entry ) ) {
				$out[] = $entry;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a text is an IP address or a CIDR range that does not cover the whole Internet.
	 *
	 * @param string $entry Entry.
	 */
	protected static function is_range( string $entry ): bool {
		$parts = explode( '/', $entry );
		$ip    = Request::valid_ip( $parts[0] );
		if ( '' === $ip || count( $parts ) > 2 ) {
			return false;
		}
		if ( ! isset( $parts[1] ) ) {
			return true;
		}
		$max = false !== strpos( $ip, ':' ) ? 128 : 32;
		return 1 === preg_match( '/^\d{1,3}$/', $parts[1] ) && (int) $parts[1] >= 1 && (int) $parts[1] <= $max;
	}

	/**
	 * Whether an address lies in one of the ranges.
	 *
	 * @param string   $ip     IP address.
	 * @param string[] $ranges Addresses and CIDR ranges.
	 */
	public static function in_ranges( string $ip, array $ranges ): bool {
		$address = self::binary( $ip );
		if ( '' === $address ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			$parts = explode( '/', (string) $range );
			$net   = self::binary( $parts[0] );
			if ( '' === $net || strlen( $net ) !== strlen( $address ) ) {
				continue;
			}
			$bits  = isset( $parts[1] ) ? min( 8 * strlen( $net ), max( 0, (int) $parts[1] ) ) : 8 * strlen( $net );
			$bytes = intdiv( $bits, 8 );
			$rest  = $bits % 8;
			if ( substr( $net, 0, $bytes ) !== substr( $address, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest || ( ( ord( $net[ $bytes ] ) ^ ord( $address[ $bytes ] ) ) >> ( 8 - $rest ) ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Packed form of an address; IPv4 addresses mapped to IPv6 become IPv4.
	 *
	 * @param string $ip IP address.
	 */
	protected static function binary( string $ip ): string {
		$ip = Request::valid_ip( $ip );
		if ( '' === $ip ) {
			return '';
		}
		$packed = (string) inet_pton( $ip );
		if ( 16 === strlen( $packed ) && 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return substr( $packed, 12 );
		}
		return $packed;
	}

	/**
	 * Address in one element of a forwarding header, without port and brackets.
	 *
	 * @param string $value Element.
	 */
	protected static function address( string $value ): string {
		$value = trim( $value, " \t\"" );
		if ( preg_match( '/^\[([0-9a-f:.]+)\](?::\d+)?$/i', $value, $match ) || preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $value, $match ) ) {
			$value = $match[1];
		}
		return Request::valid_ip( $value );
	}

	/**
	 * Trusted ranges and header of the current settings.
	 *
	 * @param Settings $settings Settings.
	 * @return array{ranges: string[], key: string} Empty key when the feature is off.
	 */
	protected static function setup( Settings $settings ): array {
		$mode = (string) $settings->get( 'proxy_mode', self::OFF );
		if ( self::CLOUDFLARE === $mode ) {
			return array(
				'ranges' => self::named_ranges( 'cloudflare' ),
				'key'    => 'HTTP_CF_CONNECTING_IP',
			);
		}
		if ( self::CUSTOM !== $mode ) {
			return array(
				'ranges' => array(),
				'key'    => '',
			);
		}
		$ranges = array();
		foreach ( self::parse_list( (string) $settings->get( 'trusted_proxies', '' ) ) as $entry ) {
			if ( in_array( $entry, array( 'cloudflare', 'private' ), true ) ) {
				$ranges = array_merge( $ranges, self::named_ranges( $entry ) );
			} else {
				$ranges[] = $entry;
			}
		}
		return array(
			'ranges' => $ranges,
			'key'    => self::HEADERS[ (string) $settings->get( 'proxy_header', 'x-forwarded-for' ) ] ?? '',
		);
	}

	/**
	 * Visitor address of a request.
	 *
	 * X-Forwarded-For is read from the right: addresses of trusted proxies are
	 * skipped and the first other address is the visitor. Addresses further to
	 * the left were sent by the client and prove nothing.
	 *
	 * @param string                $remote   Validated REMOTE_ADDR.
	 * @param array<string, string> $values   Sanitised proxy headers by server variable key.
	 * @param Settings              $settings Settings.
	 */
	public static function resolve( string $remote, array $values, Settings $settings ): string {
		$setup = self::setup( $settings );
		if ( '' === $setup['key'] || empty( $values[ $setup['key'] ] ) || ! self::in_ranges( $remote, $setup['ranges'] ) ) {
			return $remote;
		}
		if ( 'HTTP_X_FORWARDED_FOR' !== $setup['key'] ) {
			$ip = self::address( $values[ $setup['key'] ] );
			return '' !== $ip ? $ip : $remote;
		}
		$client = $remote;
		foreach ( array_reverse( explode( ',', $values[ $setup['key'] ] ) ) as $element ) {
			$ip = self::address( $element );
			if ( '' === $ip ) {
				break;
			}
			$client = $ip;
			if ( ! self::in_ranges( $ip, $setup['ranges'] ) ) {
				break;
			}
		}
		return $client;
	}

	/**
	 * How the current request reached the site.
	 *
	 * @param Settings $settings Settings.
	 * @return array{state: string, remote: string, client: string, headers: string[]} State: none (no proxy headers), untrusted (headers present but not used) or trusted.
	 */
	public static function status( Settings $settings ): array {
		$values  = Request::server_values( array_merge( array( 'REMOTE_ADDR' ), Request::PROXY_KEYS ) );
		$remote  = Request::valid_ip( $values['REMOTE_ADDR'] ?? '' );
		$setup   = self::setup( $settings );
		$headers = array();
		foreach ( self::HEADERS as $name => $key ) {
			if ( isset( $values[ $key ] ) ) {
				$headers[] = $name;
			}
		}
		$state = array() === $headers ? 'none' : 'untrusted';
		if ( '' !== $setup['key'] && isset( $values[ $setup['key'] ] ) && self::in_ranges( $remote, $setup['ranges'] ) ) {
			$state = 'trusted';
		}
		$client = Request::client_ip();
		if ( 'untrusted' === $state && $client !== $remote ) {
			// A bwcc/client_ip filter already resolves the visitor address.
			$state = 'trusted';
		}
		return array(
			'state'   => $state,
			'remote'  => $remote,
			'client'  => $client,
			'headers' => $headers,
		);
	}
}
