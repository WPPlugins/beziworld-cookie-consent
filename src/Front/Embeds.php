<?php
/**
 * Embeds of the consent gate.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the URL of a video or a map into an embed built by the plugin.
 *
 * The consent gate never stores or prints markup typed by the editor as an
 * embed: it accepts a plain URL of a known provider, extracts the identifier
 * and builds the iframe address itself. Supported: YouTube (served from
 * youtube-nocookie.com), Vimeo (with the do-not-track parameter) and the
 * "Embed a map" address of Google Maps.
 */
class Embeds {

	/**
	 * Embed of a URL, or null when the URL does not belong to a supported provider.
	 *
	 * @param string $url URL entered by the editor.
	 * @return array{provider: string, src: string, title: string}|null
	 */
	public static function parse( string $url ): ?array {
		$url = trim( $url );
		if ( '' === $url || strlen( $url ) > 2048 ) {
			return null;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return null;
		}
		$host  = (string) preg_replace( '/^(?:www\.|m\.)/', '', strtolower( (string) $parts['host'] ) );
		$path  = (string) ( $parts['path'] ?? '' );
		$query = array();
		if ( isset( $parts['query'] ) ) {
			wp_parse_str( (string) $parts['query'], $query );
		}

		$embed = self::youtube( $host, $path, $query );
		if ( null === $embed ) {
			$embed = self::vimeo( $host, $path, $query );
		}
		if ( null === $embed ) {
			$embed = self::google_maps( $host, $path, $query );
		}
		return $embed;
	}

	/**
	 * YouTube embed.
	 *
	 * @param string               $host  Host without www.
	 * @param string               $path  Path.
	 * @param array<string, mixed> $query Query arguments.
	 * @return array{provider: string, src: string, title: string}|null
	 */
	protected static function youtube( string $host, string $path, array $query ): ?array {
		$id = '';
		if ( 'youtu.be' === $host ) {
			$id = trim( $path, '/' );
		} elseif ( in_array( $host, array( 'youtube.com', 'youtube-nocookie.com', 'music.youtube.com' ), true ) ) {
			if ( '/watch' === $path && isset( $query['v'] ) && is_string( $query['v'] ) ) {
				$id = $query['v'];
			} elseif ( preg_match( '#^/(?:embed|shorts|live|v)/([^/]+)#', $path, $match ) ) {
				$id = $match[1];
			}
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
			return null;
		}
		$src   = 'https://www.youtube-nocookie.com/embed/' . $id;
		$start = 0;
		foreach ( array( 'start', 't' ) as $key ) {
			if ( isset( $query[ $key ] ) && is_string( $query[ $key ] ) && preg_match( '/^(\d{1,6})s?$/', $query[ $key ], $match ) ) {
				$start = (int) $match[1];
				break;
			}
		}
		if ( $start > 0 ) {
			$src .= '?start=' . $start;
		}
		return array(
			'provider' => 'youtube',
			'src'      => $src,
			'title'    => __( 'YouTube video', 'beziworld-cookie-consent' ),
		);
	}

	/**
	 * Vimeo embed.
	 *
	 * @param string               $host  Host without www.
	 * @param string               $path  Path.
	 * @param array<string, mixed> $query Query arguments.
	 * @return array{provider: string, src: string, title: string}|null
	 */
	protected static function vimeo( string $host, string $path, array $query ): ?array {
		$id   = '';
		$hash = '';
		if ( 'player.vimeo.com' === $host && preg_match( '#^/video/(\d{1,12})/?$#', $path, $match ) ) {
			$id   = $match[1];
			$hash = isset( $query['h'] ) && is_string( $query['h'] ) ? $query['h'] : '';
		} elseif ( 'vimeo.com' === $host && preg_match( '#^/(?:channels/[A-Za-z0-9_-]+/)?(\d{1,12})(?:/([0-9a-f]{6,20}))?/?$#', $path, $match ) ) {
			$id   = $match[1];
			$hash = $match[2] ?? '';
		}
		if ( '' === $id ) {
			return null;
		}
		$src = 'https://player.vimeo.com/video/' . $id . '?dnt=1';
		if ( preg_match( '/^[0-9a-f]{6,20}$/', $hash ) ) {
			$src .= '&h=' . $hash;
		}
		return array(
			'provider' => 'vimeo',
			'src'      => $src,
			'title'    => __( 'Vimeo video', 'beziworld-cookie-consent' ),
		);
	}

	/**
	 * Google Maps embed from the address of "Share > Embed a map".
	 *
	 * @param string               $host  Host without www.
	 * @param string               $path  Path.
	 * @param array<string, mixed> $query Query arguments.
	 * @return array{provider: string, src: string, title: string}|null
	 */
	protected static function google_maps( string $host, string $path, array $query ): ?array {
		if ( ! in_array( $host, array( 'google.com', 'maps.google.com' ), true ) || '/maps/embed' !== rtrim( $path, '/' ) ) {
			return null;
		}
		$pb = isset( $query['pb'] ) && is_string( $query['pb'] ) ? $query['pb'] : '';
		if ( '' === $pb || strlen( $pb ) > 1500 || ! preg_match( '/^[A-Za-z0-9!._:+\-]+$/', $pb ) ) {
			return null;
		}
		return array(
			'provider' => 'maps',
			'src'      => 'https://www.google.com/maps/embed?pb=' . $pb,
			'title'    => __( 'Google Maps map', 'beziworld-cookie-consent' ),
		);
	}

	/**
	 * Iframe markup of an embed, escaped.
	 *
	 * The iframe carries data-bwcc-ignore because it is already inside a
	 * consent gate: it is inserted only after the visitor accepts the gate
	 * category.
	 *
	 * @param array{provider: string, src: string, title: string} $embed Embed from parse().
	 * @param string                                              $title Accessible title; empty uses the provider default.
	 */
	public static function iframe( array $embed, string $title = '' ): string {
		$src = esc_url( (string) ( $embed['src'] ?? '' ), array( 'https' ) );
		if ( '' === $src ) {
			return '';
		}
		$title = '' !== trim( $title ) ? $title : (string) ( $embed['title'] ?? '' );
		return sprintf(
			'<div class="bwcc-gate__embed bwcc-gate__embed--%1$s"><iframe src="%2$s" title="%3$s" loading="lazy" allow="%4$s" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" data-bwcc-ignore></iframe></div>',
			esc_attr( sanitize_key( (string) ( $embed['provider'] ?? '' ) ) ),
			$src,
			esc_attr( $title ),
			esc_attr( 'maps' === ( $embed['provider'] ?? '' ) ? 'fullscreen' : 'accelerometer; encrypted-media; fullscreen; gyroscope; picture-in-picture' )
		);
	}

	/**
	 * Tags and attributes allowed in the iframe markup of iframe().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'div'    => array(
				'class' => true,
			),
			'iframe' => array(
				'src'              => true,
				'title'            => true,
				'loading'          => true,
				'allow'            => true,
				'allowfullscreen'  => true,
				'referrerpolicy'   => true,
				'data-bwcc-ignore' => true,
			),
		);
	}
}
