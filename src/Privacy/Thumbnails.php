<?php
/**
 * Local video thumbnails.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Stores preview images of embedded YouTube and Vimeo videos on the server.
 *
 * Images are downloaded by the server during a scan, never by the visitor's
 * browser, so a placeholder shows the video still without contacting the
 * video platform before consent. Without a stored image the placeholder
 * shows a generic local graphic.
 */
class Thumbnails {

	public const DIR = 'bwcc/thumbs';

	/**
	 * Video reference of an embed URL.
	 *
	 * @param string $src Iframe URL.
	 * @return array{type: string, id: string}|null
	 */
	public static function parse( string $src ): ?array {
		$src = html_entity_decode( $src, ENT_QUOTES );
		if ( preg_match( '#(?:youtube(?:-nocookie)?\.com/(?:embed|shorts|v)/|youtu\.be/)([A-Za-z0-9_-]{6,20})#i', $src, $match ) ) {
			return array(
				'type' => 'youtube',
				'id'   => $match[1],
			);
		}
		if ( preg_match( '#player\.vimeo\.com/video/(\d{3,15})#i', $src, $match ) ) {
			return array(
				'type' => 'vimeo',
				'id'   => $match[1],
			);
		}
		return null;
	}

	/**
	 * Absolute directory and URL of the stored images.
	 *
	 * @return array{dir: string, url: string}
	 */
	public static function location(): array {
		$uploads = wp_upload_dir( null, false );
		return array(
			'dir' => trailingslashit( (string) $uploads['basedir'] ) . self::DIR . '/',
			'url' => trailingslashit( (string) $uploads['baseurl'] ) . self::DIR . '/',
		);
	}

	/**
	 * URL of the stored image for an embed, or an empty string.
	 *
	 * @param string $src Iframe URL.
	 */
	public function url_for( string $src ): string {
		$ref = self::parse( $src );
		if ( null === $ref ) {
			return '';
		}
		$location = self::location();
		$file     = $ref['type'] . '-' . $ref['id'] . '.jpg';
		return is_readable( $location['dir'] . $file ) ? $location['url'] . $file : '';
	}

	/**
	 * Downloads the preview image of an embed to the server.
	 *
	 * @param string $src Iframe URL.
	 * @return bool Whether an image is stored.
	 */
	public function download( string $src ): bool {
		$ref = self::parse( $src );
		if ( null === $ref ) {
			return false;
		}
		$location = self::location();
		$file     = $location['dir'] . $ref['type'] . '-' . $ref['id'] . '.jpg';
		if ( is_readable( $file ) ) {
			return true;
		}
		$image_url = '';
		if ( 'youtube' === $ref['type'] ) {
			$image_url = 'https://i.ytimg.com/vi/' . rawurlencode( $ref['id'] ) . '/hqdefault.jpg';
		} else {
			$response = wp_remote_get( 'https://vimeo.com/api/oembed.json?url=' . rawurlencode( 'https://vimeo.com/' . $ref['id'] ), array( 'timeout' => 10 ) );
			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$data      = json_decode( (string) wp_remote_retrieve_body( $response ), true );
				$image_url = is_array( $data ) ? (string) ( $data['thumbnail_url'] ?? '' ) : '';
			}
		}
		if ( '' === $image_url ) {
			return false;
		}
		$response = wp_remote_get( $image_url, array( 'timeout' => 10 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) < 100 || strlen( $body ) > 2 * MB_IN_BYTES || 0 !== strpos( $body, "\xFF\xD8" ) ) {
			return false;
		}
		return self::write( $file, $body );
	}

	/**
	 * Writes a file through the WordPress filesystem API.
	 *
	 * @param string $file     Absolute path.
	 * @param string $contents Contents.
	 */
	public static function write( string $file, string $contents ): bool {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return false;
		}
		if ( ! wp_mkdir_p( dirname( $file ) ) ) {
			return false;
		}
		return (bool) $wp_filesystem->put_contents( $file, $contents, FS_CHMOD_FILE );
	}
}
