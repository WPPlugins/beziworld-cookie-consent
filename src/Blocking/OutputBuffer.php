<?php
/**
 * Output buffer for front-end HTML pages.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Blocking;

use Beziworld\CookieConsent\Front\Frontend;
use Beziworld\CookieConsent\Plugin;
use Beziworld\CookieConsent\Scanner\ScanToken;
use Beziworld\CookieConsent\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * Buffers front-end HTML pages and passes them through the rewriter.
 *
 * The buffer starts on template_redirect, so REST, AJAX, cron, feeds,
 * sitemaps, robots.txt, the admin and WP-CLI never reach it, and it only
 * rewrites responses that are HTML. Page caches that buffer earlier store
 * the rewritten page, which is the same for every visitor.
 */
class OutputBuffer {

	/**
	 * Whether the buffer of this request is running.
	 *
	 * @var bool
	 */
	protected static $active = false;

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	protected $plugin;

	/**
	 * Creates the module.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'start' ), -9999 );
	}

	/**
	 * Whether the buffer of this request is running.
	 */
	public static function is_active(): bool {
		return self::$active;
	}

	/**
	 * Whether this request should be buffered.
	 */
	public function should_buffer(): bool {
		$buffer = Frontend::active()
			&& (bool) $this->plugin->settings()->get( 'blocking' )
			&& ! wp_doing_ajax()
			&& ! wp_doing_cron()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			&& ! ( defined( 'WP_CLI' ) && WP_CLI )
			&& ! is_feed()
			&& ! is_robots()
			&& ! is_trackback()
			&& ! is_favicon()
			&& '' === (string) get_query_var( 'sitemap' )
			&& ! ScanToken::is_scan_request();

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$buffer = $buffer && in_array( $method, array( 'GET', 'HEAD', 'POST' ), true ) && ! Request::is_builder_preview();

		/**
		 * Filters whether the page is buffered and rewritten.
		 *
		 * @param bool $buffer Whether to buffer.
		 */
		return (bool) apply_filters( 'bwcc/buffer/enabled', $buffer );
	}

	/**
	 * Buffer level of this plugin, 0 when not buffering.
	 *
	 * @var int
	 */
	protected $level = 0;

	/**
	 * Starts the buffer.
	 *
	 * The page is collected without an output callback and rewritten on
	 * shutdown, before WordPress flushes the buffers, because templates of
	 * placeholders cannot be rendered inside an output buffer handler.
	 */
	public function start(): void {
		if ( self::$active || ! $this->should_buffer() ) {
			return;
		}
		self::$active = true;
		ob_start();
		$this->level = ob_get_level();
		add_action( 'shutdown', array( $this, 'flush' ), 0 );
	}

	/**
	 * Rewrites and prints the buffered page.
	 */
	public function flush(): void {
		if ( $this->level < 1 || ob_get_level() < $this->level ) {
			return;
		}
		// Buffers opened after this one belong to other code; close them into this one.
		while ( ob_get_level() > $this->level ) {
			ob_end_flush();
		}
		$html        = (string) ob_get_clean();
		$this->level = 0;
		echo $this->finish( $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The page HTML produced by WordPress, rewritten by the plugin.
	}

	/**
	 * Rewrites a buffered page.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	public function finish( $html ) {
		if ( ! is_string( $html ) || '' === $html || ! self::is_html_response( $html ) ) {
			return (string) $html;
		}
		try {
			$frontend = $this->plugin->module( Frontend::class );
			$head     = $frontend instanceof Frontend ? $frontend->head_markup() : '';
			$result   = $this->plugin->get( 'rewriter' )->rewrite( $html, $head );

			/**
			 * Filters the rewritten page.
			 *
			 * @param string $result Rewritten HTML.
			 * @param string $html   Original HTML.
			 */
			return (string) apply_filters( 'bwcc/buffer/output', $result, $html );
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	/**
	 * Whether a response is an HTML page.
	 *
	 * @param string $html Body.
	 */
	public static function is_html_response( string $html ): bool {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'text/html' ) ) {
				return false;
			}
		}
		$start = ltrim( substr( $html, 0, 1000 ) );
		if ( '' === $start || '{' === $start[0] || '[' === $start[0] || 0 === stripos( $start, '<?xml' ) ) {
			return false;
		}
		return false !== stripos( $html, '<html' ) || false !== stripos( $html, '<head' ) || false !== stripos( $html, '<body' );
	}
}
