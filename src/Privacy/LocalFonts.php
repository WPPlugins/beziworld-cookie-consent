<?php
/**
 * Local copies of Google Fonts.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads Google Fonts stylesheets and font files to the uploads folder
 * and serves them from the site, so visitors' browsers never contact Google
 * servers for fonts.
 *
 * The rewriter and the style loader replace links to fonts.googleapis.com
 * with the local stylesheet when a copy exists; preconnect hints to Google
 * Fonts are disabled at the same time.
 */
class LocalFonts {

	public const OPTION = 'bwcc_local_fonts';
	public const QUEUE  = 'bwcc_local_fonts_queue';
	public const HOOK   = 'bwcc_localize_fonts';
	public const DIR    = 'bwcc/fonts';

	/**
	 * Most stylesheets downloaded by one background run.
	 */
	public const BATCH = 5;

	/**
	 * Attempts per stylesheet before it is left to the Tools tab.
	 */
	public const MAX_TRIES = 3;

	/**
	 * Cached map.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	protected $map = null;

	/**
	 * Stored copies: key => source URL, relative CSS path, files, time.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		if ( null === $this->map ) {
			$map       = get_option( self::OPTION, array() );
			$this->map = is_array( $map ) ? $map : array();
		}
		return $this->map;
	}

	/**
	 * Whether any copy exists.
	 */
	public function has_any(): bool {
		return array() !== $this->all();
	}

	/**
	 * Normalised key of a stylesheet URL.
	 *
	 * @param string $url Stylesheet URL.
	 */
	public static function key( string $url ): string {
		$url = html_entity_decode( trim( $url ), ENT_QUOTES );
		$url = (string) preg_replace( '#^(https?:)?//#i', 'https://', $url );
		// Repeated family parameters must survive, so the ver parameter is removed textually.
		$url = rtrim( (string) preg_replace( '/([?&])ver=[^&]*(&|$)/', '$1', $url ), '?&' );
		return md5( $url );
	}

	/**
	 * Local stylesheet URL for a Google Fonts URL, or an empty string.
	 *
	 * @param string $url Stylesheet URL.
	 */
	public function local_url( string $url ): string {
		$map = $this->all();
		$key = self::key( $url );
		if ( ! isset( $map[ $key ]['css'] ) ) {
			return '';
		}
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( (string) $uploads['baseurl'] ) . ltrim( (string) $map[ $key ]['css'], '/' );
	}

	/**
	 * Downloads a stylesheet and its fonts.
	 *
	 * @param string $url Google Fonts stylesheet URL.
	 * @return array{ok: bool, message: string, files: int}
	 */
	public function localize( string $url ): array {
		$url = (string) preg_replace( '#^(https?:)?//#i', 'https://', html_entity_decode( trim( $url ), ENT_QUOTES ) );
		if ( ! preg_match( '#^https://fonts\.googleapis\.com/css2?\?#i', $url ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'This is not a Google Fonts stylesheet URL.', 'beziworld-cookie-consent' ),
				'files'   => 0,
			);
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				// A current browser user agent makes Google serve WOFF2 files.
				'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Google Fonts did not return the stylesheet.', 'beziworld-cookie-consent' ),
				'files'   => 0,
			);
		}
		$css = (string) wp_remote_retrieve_body( $response );
		$key = self::key( $url );
		$dir = self::DIR . '/' . substr( $key, 0, 12 );

		$uploads = wp_upload_dir( null, false );
		$base    = trailingslashit( (string) $uploads['basedir'] ) . $dir . '/';
		$files   = 0;
		$failed  = 0;
		$css     = (string) preg_replace_callback(
			'#url\(\s*[\'"]?(https://fonts\.gstatic\.com/[^\'")\s]+)[\'"]?\s*\)#i',
			static function ( $match ) use ( $base, &$files, &$failed ) {
				$font = $match[1];
				$name = sanitize_file_name( substr( md5( $font ), 0, 10 ) . '-' . basename( (string) wp_parse_url( $font, PHP_URL_PATH ) ) );
				if ( ! is_readable( $base . $name ) ) {
					$file = wp_remote_get( $font, array( 'timeout' => 20 ) );
					if ( is_wp_error( $file ) || 200 !== (int) wp_remote_retrieve_response_code( $file ) || ! Thumbnails::write( $base . $name, (string) wp_remote_retrieve_body( $file ) ) ) {
						++$failed;
						return $match[0];
					}
				}
				++$files;
				return 'url(' . $name . ')';
			},
			$css
		);
		if ( 0 === $files || $failed > 0 ) {
			return array(
				'ok'      => false,
				/* translators: %d: number of font files that could not be downloaded. */
				'message' => 0 === $files ? __( 'The stylesheet has no font files.', 'beziworld-cookie-consent' ) : sprintf( __( '%d font files could not be downloaded.', 'beziworld-cookie-consent' ), $failed ),
				'files'   => $files,
			);
		}
		$css = "/* Local copy of " . esc_url_raw( $url ) . " */\n" . $css;
		if ( ! Thumbnails::write( $base . 'fonts.css', $css ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'The uploads folder is not writable.', 'beziworld-cookie-consent' ),
				'files'   => $files,
			);
		}
		$map         = $this->all();
		$map[ $key ] = array(
			'source' => $url,
			'css'    => $dir . '/fonts.css',
			'files'  => $files,
			'time'   => time(),
		);
		$this->map   = $map;
		update_option( self::OPTION, $map, true );
		return array(
			'ok'      => true,
			/* translators: %d: number of font files. */
			'message' => sprintf( _n( '%d font file is now served from this site.', '%d font files are now served from this site.', $files, 'beziworld-cookie-consent' ), $files ),
			'files'   => $files,
		);
	}

	/**
	 * Removes every local copy.
	 */
	public function clear(): void {
		global $wp_filesystem;
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( (string) $uploads['basedir'] ) . self::DIR;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( WP_Filesystem() && $wp_filesystem && $wp_filesystem->is_dir( $dir ) ) {
			$wp_filesystem->delete( $dir, true );
		}
		$this->map = array();
		delete_option( self::OPTION );
		delete_option( self::QUEUE );
	}

	/**
	 * Queues a Google Fonts stylesheet seen on the site for a background download.
	 *
	 * Called while pages are rendered, so it writes to the database only when
	 * the URL is new. Visitors keep loading the stylesheet from Google until
	 * the copy exists; from then on the local file is served instead.
	 *
	 * @param string $url Stylesheet URL as found in the page.
	 * @return bool Whether a download is pending for the URL.
	 */
	public function queue( string $url ): bool {
		$url = (string) preg_replace( '#^(https?:)?//#i', 'https://', html_entity_decode( trim( $url ), ENT_QUOTES ) );
		if ( ! preg_match( '#^https://fonts\.googleapis\.com/css2?\?#i', $url ) || '' !== $this->local_url( $url ) ) {
			return false;
		}
		/**
		 * Filters whether Google Fonts found on the site are downloaded automatically.
		 *
		 * @param bool   $auto Whether to queue the download.
		 * @param string $url  Stylesheet URL.
		 */
		if ( ! apply_filters( 'bwcc/fonts/auto_localize', true, $url ) ) {
			return false;
		}
		$queue = $this->pending();
		$key   = self::key( $url );
		if ( isset( $queue[ $key ] ) ) {
			if ( (int) $queue[ $key ]['tries'] >= self::MAX_TRIES ) {
				return false;
			}
		} else {
			$queue[ $key ] = array(
				'url'   => $url,
				'tries' => 0,
				'next'  => time(),
			);
			update_option( self::QUEUE, $queue, false );
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( max( time(), $this->next_attempt( $queue ) ), self::HOOK );
		}
		return true;
	}

	/**
	 * Stylesheets waiting for a download: key => url, tries, next attempt time.
	 *
	 * @return array<string, array{url: string, tries: int, next: int}>
	 */
	public function pending(): array {
		$queue = get_option( self::QUEUE, array() );
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Downloads queued stylesheets; runs from WP-Cron.
	 *
	 * A failed download is retried after an hour, then after a day, and is
	 * left in the queue without further attempts after the last one; the
	 * Tools tab still offers a manual download.
	 */
	public function process_queue(): void {
		$queue = $this->pending();
		$done  = 0;
		foreach ( $queue as $key => $item ) {
			if ( '' !== $this->local_url( (string) $item['url'] ) ) {
				unset( $queue[ $key ] );
				continue;
			}
			if ( $done >= self::BATCH || (int) $item['next'] > time() || (int) $item['tries'] >= self::MAX_TRIES ) {
				continue;
			}
			++$done;
			$result = $this->localize( (string) $item['url'] );
			if ( $result['ok'] ) {
				unset( $queue[ $key ] );
				continue;
			}
			$tries         = (int) $item['tries'] + 1;
			$queue[ $key ] = array(
				'url'   => (string) $item['url'],
				'tries' => $tries,
				'next'  => time() + ( 1 === $tries ? HOUR_IN_SECONDS : DAY_IN_SECONDS ),
			);
		}
		if ( array() === $queue ) {
			delete_option( self::QUEUE );
			return;
		}
		update_option( self::QUEUE, $queue, false );
		$next = $this->next_attempt( $queue );
		if ( $next > 0 && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( max( time() + MINUTE_IN_SECONDS, $next ), self::HOOK );
		}
	}

	/**
	 * Queues the Google Fonts stylesheets found by a finished scan.
	 *
	 * @param array<string, mixed> $state Scan state with the summary.
	 */
	public function queue_scanned( $state ): void {
		$fonts = is_array( $state ) ? (array) ( $state['summary']['fonts'] ?? array() ) : array();
		foreach ( $fonts as $url ) {
			$this->queue( (string) $url );
		}
	}

	/**
	 * Earliest time a queued stylesheet may be downloaded, or 0 when none may.
	 *
	 * @param array<string, array{url: string, tries: int, next: int}> $queue Queue.
	 */
	protected function next_attempt( array $queue ): int {
		$next = 0;
		foreach ( $queue as $item ) {
			if ( (int) $item['tries'] < self::MAX_TRIES ) {
				$next = 0 === $next ? (int) $item['next'] : min( $next, (int) $item['next'] );
			}
		}
		return $next;
	}

	/**
	 * Replaces enqueued Google Fonts stylesheets with local copies.
	 *
	 * @param string $src    Stylesheet URL.
	 * @param string $handle Handle.
	 * @return string
	 */
	public function filter_style_src( $src, $handle = '' ) {
		unset( $handle );
		if ( ! is_string( $src ) || false === strpos( $src, 'fonts.googleapis.com' ) ) {
			return $src;
		}
		$local = $this->local_url( $src );
		if ( '' === $local ) {
			$this->queue( $src );
			return $src;
		}
		return $local;
	}
}
