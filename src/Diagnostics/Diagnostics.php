<?php
/**
 * Diagnostics and the before-consent compliance check.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Diagnostics;

use Beziworld\CookieConsent\Container;
use Beziworld\CookieConsent\Integrations\CacheExclusions;
use Beziworld\CookieConsent\Integrations\Conflicts;
use Beziworld\CookieConsent\Integrations\WpConsentApi;
use Beziworld\CookieConsent\Scanner\HtmlParser;
use Beziworld\CookieConsent\Support\Html;
use Beziworld\CookieConsent\Support\TrustedProxy;
use Beziworld\CookieConsent\Support\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Checks what a first-time visitor from the EU receives before deciding.
 *
 * The before-consent check loads pages of the site through a loopback
 * request without any cookie, exactly as a new visitor, and lists every
 * Set-Cookie header, every external script, iframe and inline tracker that
 * is not held back, and every request to third-party hosts in the HTML.
 * Each finding is "ok" or "fix" with a link to the action that solves it.
 */
class Diagnostics {

	public const OPTION = 'bwcc_diagnostics';

	/**
	 * Container.
	 *
	 * @var Container
	 */
	protected $c;

	/**
	 * Creates the diagnostics.
	 *
	 * @param Container $c Container.
	 */
	public function __construct( Container $c ) {
		$this->c = $c;
	}

	/**
	 * Last stored result.
	 *
	 * @return array<string, mixed>
	 */
	public function last(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Admin URL of a plugin tab.
	 *
	 * @param string               $tab  Tab.
	 * @param array<string, mixed> $args Arguments.
	 */
	protected static function link( string $tab, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => 'bwcc', 'tab' => $tab ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Runs the before-consent check on a few pages and stores the result.
	 *
	 * @param string[] $urls Pages; empty uses the home page and up to two scanned pages.
	 * @return array<string, mixed> Result: time, pages, checks.
	 */
	public function run_pre_consent( array $urls = array() ): array {
		if ( array() === $urls ) {
			$urls  = array( home_url( '/' ) );
			$state = $this->c->get( 'scanner' )->state();
			foreach ( array_slice( (array) ( $state['done'] ?? array() ), 1, 6 ) as $done ) {
				if ( count( $urls ) >= 3 ) {
					break;
				}
				if ( 200 === (int) ( $done['status'] ?? 0 ) && false === strpos( (string) $done['item'], '?s=' ) ) {
					$urls[] = (string) $done['item'];
				}
			}
			$urls = array_values( array_unique( $urls ) );
		}

		$checks = array();
		$pages  = array();
		foreach ( $urls as $url ) {
			$page    = $this->check_page( (string) $url );
			$pages[] = array(
				'url'    => (string) $url,
				'status' => $page['status'],
				'error'  => $page['error'],
			);
			foreach ( $page['checks'] as $check ) {
				$key = $check['id'] . '|' . $check['title'];
				if ( ! isset( $checks[ $key ] ) ) {
					$check['pages']  = array( (string) $url );
					$checks[ $key ] = $check;
				} elseif ( count( $checks[ $key ]['pages'] ) < 3 ) {
					$checks[ $key ]['pages'][] = (string) $url;
				}
			}
		}
		$result = array(
			'time'   => time(),
			'pages'  => $pages,
			'checks' => array_values( $checks ),
		);
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * Counts of the before-consent check, for the scan summary.
	 *
	 * @return array{ok: int, fix: int}
	 */
	public function pre_consent_summary(): array {
		return self::count_checks( (array) $this->run_pre_consent()['checks'] );
	}

	/**
	 * Counts passed checks and checks that need a fix.
	 *
	 * @param array<int, array<string, mixed>> $checks Stored checks.
	 * @return array{ok: int, fix: int}
	 */
	public static function count_checks( array $checks ): array {
		$fix = 0;
		$ok  = 0;
		foreach ( $checks as $check ) {
			if ( 'fix' === ( $check['status'] ?? '' ) ) {
				++$fix;
			} else {
				++$ok;
			}
		}
		return array(
			'ok'  => $ok,
			'fix' => $fix,
		);
	}

	/**
	 * Checks one page as a first-time visitor.
	 *
	 * @param string $url Page URL.
	 * @return array{status: int, error: string, checks: array<int, array<string, mixed>>}
	 */
	public function check_page( string $url ): array {
		/** This filter is documented in src/Scanner/CrawlerSource.php */
		$request_url = (string) apply_filters( 'bwcc/scanner/request_url', $url );
		$response    = wp_remote_get(
			$request_url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
				'headers'     => array(
					'Accept'          => 'text/html',
					'Accept-Language' => 'de-DE,de;q=0.9',
				),
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter for loopback requests.
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'error'  => $response->get_error_message(),
				'checks' => array(
					array(
						'id'     => 'loopback',
						'status' => 'fix',
						'title'  => __( 'The site could not load its own page (loopback request).', 'beziworld-cookie-consent' ),
						'detail' => $response->get_error_message(),
						'action' => '',
					),
				),
			);
		}
		$cookies = array();
		foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
			if ( $cookie instanceof \WP_Http_Cookie ) {
				$cookies[] = (string) $cookie->name;
			}
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'error'  => '',
			'checks' => $this->analyze( (string) wp_remote_retrieve_body( $response ), $cookies ),
		);
	}

	/**
	 * Analyses the HTML and cookies a first-time visitor receives.
	 *
	 * @param string   $html    HTML.
	 * @param string[] $cookies Names of cookies set by the response.
	 * @return array<int, array<string, mixed>>
	 */
	public function analyze( string $html, array $cookies ): array {
		$html       = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$checks     = array();
		$rules      = $this->c->get( 'rules' );
		$signatures = $this->c->get( 'signatures' );

		// Order in the head: the consent default must come before any tag.
		$head_end = stripos( $html, '</head>' );
		$head     = false === $head_end ? $html : substr( $html, 0, $head_end );
		$ours     = strpos( $head, 'id="bwcc-head"' );
		if ( false === $ours ) {
			$ours = strpos( $head, "id='bwcc-head'" );
		}
		$first_script = stripos( $head, '<script' );
		$google       = false;
		foreach ( array( 'googletagmanager.com', 'google-analytics.com', 'gtag(' ) as $needle ) {
			$pos = strpos( $head, $needle );
			if ( false !== $pos && ( false === $google || $pos < $google ) ) {
				$google = $pos;
			}
		}
		if ( false === $ours ) {
			$checks[] = array(
				'id'     => 'head',
				'status' => 'fix',
				'title'  => __( 'The consent script is missing from the head.', 'beziworld-cookie-consent' ),
				'detail' => __( 'The banner is switched off, the theme does not call wp_head(), or a cache serves an old page. Clear the page cache.', 'beziworld-cookie-consent' ),
				'action' => self::link( 'banner' ),
			);
		} else {
			$tag_start = strrpos( substr( $head, 0, (int) $ours ), '<script' );
			$first_ok  = false !== $first_script && $tag_start === $first_script;
			$checks[]  = array(
				'id'     => 'head',
				'status' => $first_ok ? 'ok' : 'fix',
				'title'  => $first_ok ? __( 'Consent Mode default is the first script in the head.', 'beziworld-cookie-consent' ) : __( 'Another script runs before the consent script in the head.', 'beziworld-cookie-consent' ),
				'detail' => $first_ok ? '' : __( 'Switch on "Block before consent" so the consent script is inserted right after <head>, or exclude the plugin scripts from optimisation plugins.', 'beziworld-cookie-consent' ),
				'action' => $first_ok ? '' : self::link( 'tools', array( 'section' => 'cache' ) ),
			);
			if ( false !== $google ) {
				$checks[] = array(
					'id'     => 'gcm-order',
					'status' => $google > $ours ? 'ok' : 'fix',
					'title'  => $google > $ours ? __( 'Google tags load after the Consent Mode default.', 'beziworld-cookie-consent' ) : __( 'A Google tag loads before the Consent Mode default.', 'beziworld-cookie-consent' ),
					'detail' => '',
					'action' => $google > $ours ? '' : self::link( 'integrations' ),
				);
			}
		}

		$parsed = HtmlParser::parse( $html );

		// Executable external scripts that are not held back.
		$offset = 0;
		$active = array();
		while ( preg_match( '/<script\b/i', $html, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start = (int) $m[0][1];
			$end   = Html::tag_end( $html, $start + 7 );
			if ( $end < 0 ) {
				break;
			}
			$attrs = Html::attributes( substr( $html, $start + 7, $end - $start - 7 ) );
			$close = stripos( $html, '</script', $end );
			$body  = false === $close ? '' : substr( $html, $end + 1, $close - $end - 1 );
			$offset = false === $close ? $end + 1 : $close + 8;
			$type   = strtolower( (string) ( $attrs['type'] ?? '' ) );
			if ( ! in_array( $type, array( '', 'text/javascript', 'application/javascript', 'module' ), true ) ) {
				continue;
			}
			$active[] = array(
				'src'  => html_entity_decode( (string) ( $attrs['src'] ?? '' ), ENT_QUOTES ),
				'body' => $body,
				'id'   => (string) ( $attrs['id'] ?? '' ),
				'skip' => array_key_exists( 'data-bwcc-ignore', $attrs ),
			);
		}
		$blocked_services = array();
		foreach ( $active as $script ) {
			if ( 0 === strpos( $script['id'], 'bwcc-' ) ) {
				continue;
			}
			if ( '' !== $script['src'] ) {
				if ( Url::is_first_party( $script['src'] ) && null === $rules->for_url( $script['src'] ) ) {
					continue;
				}
				$service = $signatures->match_url( $script['src'] );
				$def     = '' !== $service ? $signatures->service( $service ) : null;
				if ( $rules->is_allowed( $script['src'] ) || ( $def && 'necessary' === $def['category'] ) ) {
					continue;
				}
				$known    = null !== $def && ! $script['skip'];
				$checks[] = array(
					'id'     => 'script',
					'status' => $known ? 'fix' : 'warn',
					/* translators: %s: script URL. */
					'title'  => sprintf( $known ? __( 'A tracking script runs before consent: %s', 'beziworld-cookie-consent' ) : __( 'An unknown external script runs before consent: %s', 'beziworld-cookie-consent' ), self::short( $script['src'] ) ),
					'detail' => $known ? __( 'The service is known but its script was not held back. Check that "Block before consent" is on and clear the page cache.', 'beziworld-cookie-consent' ) : __( 'Classify the host in Services and cookies, add it to "Never block" if it is necessary, or switch to the strict mode.', 'beziworld-cookie-consent' ),
					'action' => self::link( 'services' ),
				);
			} else {
				$service = $signatures->match_inline( $script['body'] );
				$def     = '' !== $service ? $signatures->service( $service ) : null;
				if ( $def && 'necessary' !== $def['category'] && ! in_array( $service, $blocked_services, true ) ) {
					$blocked_services[] = $service;
					$checks[]           = array(
						'id'     => 'inline',
						'status' => 'fix',
						/* translators: %s: service name. */
						'title'  => sprintf( __( 'An inline %s snippet runs before consent.', 'beziworld-cookie-consent' ), (string) $def['name'] ),
						'detail' => '',
						'action' => self::link( 'services' ),
					);
				}
			}
		}

		// Iframes that load third-party content.
		$offset = 0;
		while ( preg_match( '/<iframe\b/i', $html, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start  = (int) $m[0][1];
			$end    = Html::tag_end( $html, $start + 7 );
			$offset = $end < 0 ? strlen( $html ) : $end + 1;
			if ( $end < 0 ) {
				break;
			}
			$attrs = Html::attributes( substr( $html, $start + 7, $end - $start - 7 ) );
			$src   = html_entity_decode( (string) ( $attrs['src'] ?? '' ), ENT_QUOTES );
			if ( isset( $attrs['data-bwcc-held'] ) || '' === $src || Url::is_first_party( $src ) || $rules->is_allowed( $src ) ) {
				continue;
			}
			$checks[] = array(
				'id'     => 'iframe',
				'status' => 'fix',
				/* translators: %s: iframe URL. */
				'title'  => sprintf( __( 'An embedded frame loads before consent: %s', 'beziworld-cookie-consent' ), self::short( $src ) ),
				'detail' => '',
				'action' => self::link( 'services' ),
			);
		}

		// Third-party requests without cookies that still send the IP address.
		$hints = array();
		foreach ( $parsed['links'] as $link ) {
			if ( Url::is_first_party( $link['href'] ) || ! empty( $link['held'] ) || ! preg_match( '/\b(stylesheet|preconnect|dns-prefetch|preload|modulepreload)\b/', $link['rel'] ) ) {
				continue;
			}
			$hints[ Url::host( $link['href'] ) ] = $link['href'];
		}
		foreach ( $parsed['images'] as $src ) {
			if ( ! Url::is_first_party( $src ) && false === strpos( $src, 'data:' ) ) {
				$hints[ Url::host( $src ) ] = $src;
			}
		}
		foreach ( $active as $script ) {
			if ( false !== strpos( $script['body'], '_wpemojiSettings' ) ) {
				$hints['s.w.org'] = 'https://s.w.org/images/core/emoji/'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Name of the host reported by the check, nothing is loaded.
			}
		}
		// Necessary third-party scripts (payments, CAPTCHA, library CDNs) also send the IP address.
		foreach ( $active as $script ) {
			if ( '' !== $script['src'] && ! Url::is_first_party( $script['src'] ) && null === $rules->for_url( $script['src'] ) ) {
				$hints[ Url::host( $script['src'] ) ] = $script['src'];
			}
		}
		foreach ( $hints as $host => $sample ) {
			if ( '' === (string) $host ) {
				continue;
			}
			$service = $signatures->match_url( (string) $sample );
			$def     = '' !== $service ? $signatures->service( $service ) : null;
			$action  = (string) ( $def['action'] ?? '' );
			$link    = self::link( 'services' );
			if ( 'local_fonts' === $action ) {
				$link = self::link( 'tools', array( 'section' => 'fonts' ) );
			} elseif ( in_array( $action, array( 'disable_emoji', 'gravatar' ), true ) ) {
				$link = self::link( 'banner', array( 'section' => 'privacy' ) );
			}
			$checks[] = array(
				'id'     => 'ip',
				'status' => in_array( $action, array( 'local_fonts', 'disable_emoji', 'gravatar' ), true ) ? 'fix' : 'warn',
				/* translators: %s: host name. */
				'title'  => sprintf( __( 'The browser contacts %s before consent and sends the visitor IP address.', 'beziworld-cookie-consent' ), (string) $host ),
				'detail' => $def ? (string) $def['description'] : __( 'Unknown third-party resource.', 'beziworld-cookie-consent' ),
				'action' => $link,
			);
		}

		// Cookies set by the server for a first-time visitor.
		foreach ( array_unique( $cookies ) as $name ) {
			$match = $signatures->match_cookie( $name );
			$ok    = null !== $match && 'necessary' === $match['category'];
			$checks[] = array(
				'id'     => 'cookie',
				'status' => $ok ? 'ok' : 'fix',
				/* translators: %s: cookie name. */
				'title'  => sprintf( $ok ? __( 'Necessary cookie set before consent: %s', 'beziworld-cookie-consent' ) : __( 'Cookie set before consent: %s', 'beziworld-cookie-consent' ), $name ),
				'detail' => null !== $match ? (string) $match['purpose'] : __( 'Unknown cookie. Find the plugin that sets it or classify it.', 'beziworld-cookie-consent' ),
				'action' => $ok ? '' : self::link( 'services' ),
			);
		}
		if ( array() === $cookies ) {
			$checks[] = array(
				'id'     => 'cookie',
				'status' => 'ok',
				'title'  => __( 'No cookies are set before consent.', 'beziworld-cookie-consent' ),
				'detail' => '',
				'action' => '',
			);
		}
		if ( ! array_filter(
			$checks,
			static function ( $check ) {
				return in_array( $check['id'], array( 'script', 'inline', 'iframe' ), true );
			}
		) ) {
			$checks[] = array(
				'id'     => 'script',
				'status' => 'ok',
				'title'  => __( 'No tracking script, inline snippet or embed runs before consent.', 'beziworld-cookie-consent' ),
				'detail' => '',
				'action' => '',
			);
		}
		return $checks;
	}

	/**
	 * Short form of a URL for messages.
	 *
	 * @param string $url URL.
	 */
	protected static function short( string $url ): string {
		$url = (string) preg_replace( '#^(https?:)?//#', '', $url );
		return strlen( $url ) > 90 ? substr( $url, 0, 87 ) . '...' : $url;
	}

	/**
	 * Environment checks without network requests.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function environment(): array {
		$settings = $this->c->get( 'settings' );
		$checks   = array();

		$checks[] = array(
			'id'     => 'blocking',
			'status' => $settings->get( 'blocking' ) && $settings->get( 'enabled' ) ? 'ok' : 'fix',
			'title'  => $settings->get( 'blocking' ) && $settings->get( 'enabled' ) ? __( 'Banner and blocking before consent are on.', 'beziworld-cookie-consent' ) : __( 'The banner or the blocking before consent is off.', 'beziworld-cookie-consent' ),
			'detail' => '',
			'action' => self::link( 'banner', array( 'section' => 'general' ) ),
		);

		$conflicts = Conflicts::active();
		$checks[]  = array(
			'id'     => 'conflicts',
			'status' => array() === $conflicts ? 'ok' : 'fix',
			'title'  => array() === $conflicts ? __( 'No other cookie consent plugin is active.', 'beziworld-cookie-consent' ) : sprintf(
				/* translators: %s: plugin names. */
				__( 'Another consent plugin is active: %s. Deactivate it to avoid two banners and blocking conflicts.', 'beziworld-cookie-consent' ),
				implode( ', ', $conflicts )
			),
			'detail' => '',
			'action' => array() === $conflicts ? '' : admin_url( 'plugins.php' ),
		);

		$services = $this->c->get( 'services' )->all();
		if ( isset( $services['google-adsense'] ) && ! $this->c->get( 'frameworks' )->has_tcf() ) {
			$checks[] = array(
				'id'     => 'tcf',
				'status' => 'fix',
				'title'  => __( 'Google AdSense found: Google requires a certified IAB TCF CMP in the EEA, the UK and Switzerland.', 'beziworld-cookie-consent' ),
				'detail' => __( 'This plugin is not a Google-certified CMP and has no IAB CMP ID. Ads are blocked until marketing consent, but Google may serve limited or no ads to visitors from these regions. Use a certified CMP for AdSense, Ad Manager or AdMob there. Google Ads and GA4 as an advertiser only need Consent Mode v2, which this plugin provides.', 'beziworld-cookie-consent' ),
				'action' => 'https://support.google.com/adsense/answer/13554116',
			);
		}

		$checks[] = array(
			'id'     => 'wpca',
			'status' => WpConsentApi::available() ? 'ok' : 'info',
			'title'  => WpConsentApi::available() ? __( 'WP Consent API is active and receives the decisions.', 'beziworld-cookie-consent' ) : __( 'WP Consent API is not installed. Install it if WooCommerce, Site Kit or other plugins should follow the decisions on their own.', 'beziworld-cookie-consent' ),
			'detail' => '',
			'action' => WpConsentApi::available() ? '' : admin_url( 'plugin-install.php?s=wp-consent-api&tab=search&type=term' ),
		);

		$geo      = $this->c->get( 'geo' )->locate();
		$mmdb     = $this->c->get( 'geo' )->providers()['mmdb'] ?? null;
		$checks[] = array(
			'id'     => 'geo',
			'status' => '' !== $geo['code'] ? 'ok' : 'info',
			'title'  => '' !== $geo['code'] ? sprintf(
				/* translators: 1: region code, 2: source. */
				__( 'Region of this request: %1$s (from %2$s).', 'beziworld-cookie-consent' ),
				$geo['code'],
				$geo['source']
			) : __( 'No CDN country header and no local database: every visitor gets the strictest preset (opt-in). This is safe; add a header or an MMDB file for regional rules.', 'beziworld-cookie-consent' ),
			'detail' => $mmdb && $mmdb->available() ? __( 'A local MMDB database is configured.', 'beziworld-cookie-consent' ) : '',
			'action' => self::link( 'regions' ),
		);

		$proxy = TrustedProxy::status( $settings );
		if ( 'none' !== $proxy['state'] ) {
			$trusted  = 'trusted' === $proxy['state'];
			$checks[] = array(
				'id'     => 'proxy',
				'status' => $trusted ? 'ok' : 'warn',
				'title'  => $trusted ? __( 'The visitor address is read from a trusted proxy.', 'beziworld-cookie-consent' ) : sprintf(
					/* translators: %s: header names. */
					__( 'This request carries proxy headers (%s) that are not trusted.', 'beziworld-cookie-consent' ),
					implode( ', ', $proxy['headers'] )
				),
				'detail' => $trusted ? '' : __( 'If the site is behind a proxy or CDN, all visitors share one limit of decisions. Set up the trusted proxy in the Consent log tab.', 'beziworld-cookie-consent' ),
				'action' => self::link( 'consents' ),
			);
		}

		$caches = self::cache_plugins();
		if ( array() !== $caches ) {
			$manual   = array_diff( $caches, self::cache_plugins( true ), array( 'WP Super Cache' ) );
			$checks[] = array(
				'id'     => 'cache',
				'status' => array() === $manual ? 'ok' : 'info',
				'title'  => array() === $manual ? sprintf(
					/* translators: %s: plugin names. */
					__( 'Page cache detected: %s. The banner works with cached pages and its scripts are excluded from JavaScript optimisation automatically.', 'beziworld-cookie-consent' ),
					implode( ', ', $caches )
				) : sprintf(
					/* translators: %s: plugin names. */
					__( 'Cache or optimisation plugin without automatic exclusions: %s. The banner works with cached pages; exclude the plugin scripts from delay and combine options.', 'beziworld-cookie-consent' ),
					implode( ', ', $manual )
				),
				'detail' => array() === $manual ? '' : __( 'Exclude "bwcc-head", "bwccConfig", "beziworld-cookie-consent/assets/js/" and scripts with type="text/plain" from JavaScript delay, defer and combine settings. Clear the page cache after changing the banner or the services.', 'beziworld-cookie-consent' ),
				'action' => self::link( 'tools', array( 'section' => 'cache' ) ),
			);
		}

		$checks[] = array(
			'id'     => 'https',
			'status' => is_ssl() || 0 === strpos( home_url(), 'https:' ) ? 'ok' : 'info',
			'title'  => is_ssl() || 0 === strpos( home_url(), 'https:' ) ? __( 'The consent cookie is sent only over HTTPS (Secure).', 'beziworld-cookie-consent' ) : __( 'The site does not use HTTPS, so the consent cookie cannot be marked Secure.', 'beziworld-cookie-consent' ),
			'detail' => '',
			'action' => '',
		);
		return $checks;
	}

	/**
	 * Active page cache and optimisation plugins.
	 *
	 * @param bool $automatic Whether to list only the plugins with automatic exclusions.
	 * @return string[]
	 */
	public static function cache_plugins( bool $automatic = false ): array {
		$known  = array(
			'wp-rocket/wp-rocket.php'                     => 'WP Rocket',
			'litespeed-cache/litespeed-cache.php'         => 'LiteSpeed Cache',
			'w3-total-cache/w3-total-cache.php'           => 'W3 Total Cache',
			'wp-super-cache/wp-cache.php'                 => 'WP Super Cache',
			'cloudflare/cloudflare.php'                   => 'Cloudflare (APO)',
			'wp-fastest-cache/wpFastestCache.php'         => 'WP Fastest Cache',
			'autoptimize/autoptimize.php'                 => 'Autoptimize',
			'sg-cachepress/sg-cachepress.php'             => 'SiteGround Optimizer',
			'breeze/breeze.php'                           => 'Breeze',
			'hummingbird-performance/wp-hummingbird.php'  => 'Hummingbird',
			'perfmatters/perfmatters.php'                 => 'Perfmatters',
			'flying-press/flying-press.php'               => 'FlyingPress',
			'wp-optimize/wp-optimize.php'                 => 'WP-Optimize',
			'nitropack/main.php'                          => 'NitroPack',
		);
		$active = (array) get_option( 'active_plugins', array() );
		$found  = array();
		foreach ( $known as $file => $name ) {
			if ( in_array( $file, $active, true ) && ( ! $automatic || ( CacheExclusions::enabled() && in_array( $file, CacheExclusions::SUPPORTED, true ) ) ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}
}
