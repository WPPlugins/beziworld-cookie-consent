<?php
/**
 * Classification of scan findings.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Scanner;

use Beziworld\CookieConsent\Services\ServiceStore;
use Beziworld\CookieConsent\Settings\Settings;
use Beziworld\CookieConsent\Signatures\SignatureRegistry;
use Beziworld\CookieConsent\Support\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Turns findings (URLs, inline scripts, cookies, storage keys, hosts) into
 * services with categories, using the local signature database only.
 *
 * Resources of the site itself are never reported unless they match a
 * tracking signature. Unknown third-party hosts, cookies and storage keys
 * are listed as "to classify".
 */
class Classifier {

	/**
	 * Signatures.
	 *
	 * @var SignatureRegistry
	 */
	protected $signatures;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Creates the classifier.
	 *
	 * @param SignatureRegistry $signatures Signatures.
	 * @param Settings          $settings   Settings.
	 */
	public function __construct( SignatureRegistry $signatures, Settings $settings ) {
		$this->signatures = $signatures;
		$this->settings   = $settings;
	}

	/**
	 * Empty findings structure.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function empty_findings(): array {
		return array(
			'urls'    => array(),
			'inline'  => array(),
			'cookies' => array(),
			'storage' => array(),
			'embeds'  => array(),
			'fonts'   => array(),
		);
	}

	/**
	 * Adds the resources of a parsed page to findings.
	 *
	 * Inline scripts are matched right away, so no script code is stored.
	 *
	 * @param array<string, array<string, mixed>> $findings Findings.
	 * @param array<string, mixed>                $parsed   Output of HtmlParser::parse().
	 * @param string                              $page     Page URL.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_page( array $findings, array $parsed, string $page ): array {
		$add_url = static function ( string $url, string $type ) use ( &$findings, $page ) {
			$url = trim( $url );
			if ( '' === $url || 0 === strpos( $url, 'data:' ) || count( $findings['urls'] ) > 800 ) {
				return;
			}
			if ( 0 === strpos( $url, '//' ) ) {
				$url = 'https:' . $url;
			}
			$key = substr( $url, 0, 400 );
			if ( ! isset( $findings['urls'][ $key ] ) ) {
				$findings['urls'][ $key ] = array(
					'type'  => $type,
					'pages' => array(),
				);
			}
			if ( count( $findings['urls'][ $key ]['pages'] ) < 3 && ! in_array( $page, $findings['urls'][ $key ]['pages'], true ) ) {
				$findings['urls'][ $key ]['pages'][] = $page;
			}
		};
		foreach ( $parsed['scripts'] as $url ) {
			$add_url( $url, 'script' );
		}
		foreach ( $parsed['iframes'] as $url ) {
			$add_url( $url, 'iframe' );
			if ( null !== \Beziworld\CookieConsent\Privacy\Thumbnails::parse( $url ) ) {
				$findings['embeds'][ $url ] = 1;
			}
		}
		foreach ( $parsed['images'] as $url ) {
			if ( ! Url::is_first_party( $url ) ) {
				$add_url( $url, 'image' );
			}
		}
		foreach ( $parsed['links'] as $link ) {
			if ( Url::is_first_party( $link['href'] ) ) {
				continue;
			}
			if ( preg_match( '/\b(stylesheet|preconnect|dns-prefetch|preload|prefetch|modulepreload)\b/', $link['rel'] ) ) {
				$add_url( $link['href'], 'link' );
			}
			if ( false !== strpos( $link['href'], 'fonts.googleapis.com/css' ) && false !== strpos( $link['rel'], 'stylesheet' ) ) {
				$findings['fonts'][ $link['href'] ] = 1;
			}
		}
		foreach ( $parsed['imports'] as $url ) {
			$add_url( $url, 'link' );
			if ( false !== strpos( $url, 'fonts.googleapis.com/css' ) ) {
				$findings['fonts'][ $url ] = 1;
			}
		}
		foreach ( $parsed['inline'] as $code ) {
			$service = $this->signatures->match_inline( (string) $code );
			if ( '' !== $service ) {
				$findings['inline'][ $service ][] = $page;
				$findings['inline'][ $service ]   = array_slice( array_values( array_unique( $findings['inline'][ $service ] ) ), 0, 3 );
			}
		}
		return $findings;
	}

	/**
	 * Adds cookies to findings.
	 *
	 * @param array<string, array<string, mixed>> $findings Findings.
	 * @param array<int, array<string, mixed>>    $cookies  Cookies: name, domain, expires.
	 * @param string                              $page     Page URL.
	 * @param string                              $source   http (Set-Cookie) or browser.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_cookies( array $findings, array $cookies, string $page, string $source = 'http' ): array {
		foreach ( $cookies as $cookie ) {
			$name = substr( (string) ( $cookie['name'] ?? '' ), 0, 120 );
			if ( '' === $name || count( $findings['cookies'] ) > 500 ) {
				continue;
			}
			if ( ! isset( $findings['cookies'][ $name ] ) ) {
				$findings['cookies'][ $name ] = array(
					'domain'  => substr( (string) ( $cookie['domain'] ?? '' ), 0, 120 ),
					'expires' => (int) ( $cookie['expires'] ?? 0 ),
					'page'    => $page,
					'source'  => $source,
				);
			}
		}
		return $findings;
	}

	/**
	 * Applies findings to the services of the site.
	 *
	 * @param array<string, array<string, mixed>> $findings Findings.
	 * @param ServiceStore                        $store    Services.
	 * @return array{services: string[], unclassified: int, adsense: bool}
	 */
	public function apply( array $findings, ServiceStore $store ): array {
		$found        = array();
		$unclassified = 0;

		foreach ( (array) $findings['urls'] as $url => $info ) {
			$url     = (string) $url;
			$pages   = (array) ( $info['pages'] ?? array() );
			$service = $this->signatures->match_url( $url );
			if ( '' !== $service ) {
				$found[ $service ] = array_merge( $found[ $service ] ?? array(), $pages );
				continue;
			}
			if ( Url::is_first_party( $url ) ) {
				continue;
			}
			$host = Url::host( $url );
			if ( '' !== $host ) {
				$store->add_unclassified(
					'host',
					$host,
					array(
						'sample'      => substr( $url, 0, 300 ),
						'page'        => (string) ( $pages[0] ?? '' ),
						'third_party' => true,
					),
					false
				);
				++$unclassified;
			}
		}
		foreach ( (array) $findings['inline'] as $service => $pages ) {
			$found[ (string) $service ] = array_merge( $found[ (string) $service ] ?? array(), (array) $pages );
		}

		$cookie_hits = array();
		foreach ( (array) $findings['cookies'] as $name => $info ) {
			$name  = (string) $name;
			$match = $this->signatures->match_cookie( $name );
			if ( null === $match ) {
				$store->add_unclassified(
					'cookie',
					$name,
					array(
						'sample' => (string) ( $info['domain'] ?? '' ),
						'page'   => (string) ( $info['page'] ?? '' ),
					),
					false
				);
				++$unclassified;
				continue;
			}
			$service_id = '' !== $match['service'] ? $match['service'] : 'ocd-' . sanitize_title( (string) ( $match['platform'] ?? $match['provider'] ) );
			if ( '' === $match['service'] && ! isset( $cookie_hits[ $service_id ]['definition'] ) ) {
				$cookie_hits[ $service_id ]['definition'] = array(
					'name'        => (string) ( $match['platform'] ?? $match['provider'] ),
					'provider'    => (string) $match['provider'],
					'category'    => (string) $match['category'],
					'privacy'     => (string) $match['privacy'],
					'description' => (string) $match['purpose'],
					'source'      => 'ocd',
				);
			}
			$cookie_hits[ $service_id ]['cookies'][] = array(
				'name'     => '' !== $match['service'] ? $match['name'] : $name,
				'duration' => (string) $match['duration'],
				'purpose'  => (string) $match['purpose'],
			);
			$cookie_hits[ $service_id ]['pages'][] = (string) ( $info['page'] ?? '' );
		}

		foreach ( (array) $findings['storage'] as $key => $info ) {
			$key   = (string) $key;
			$match = $this->signatures->match_cookie( $key );
			if ( null === $match ) {
				$store->add_unclassified( 'storage', $key, array( 'page' => (string) ( $info['page'] ?? '' ) ), false );
				++$unclassified;
				continue;
			}
			if ( '' !== $match['service'] ) {
				$found[ $match['service'] ] = $found[ $match['service'] ] ?? array();
			}
		}

		foreach ( $found as $service => $pages ) {
			$definition = $this->signatures->service( (string) $service );
			if ( null === $definition ) {
				continue;
			}
			$store->upsert(
				(string) $service,
				array(
					'source' => 'scan',
					'pages'  => array_slice( array_values( array_unique( array_filter( $pages ) ) ), 0, 5 ),
				),
				false
			);
		}
		foreach ( $cookie_hits as $service => $hit ) {
			$data = array(
				'source'  => isset( $hit['definition'] ) ? 'ocd' : 'scan',
				'cookies' => $hit['cookies'],
				'pages'   => array_slice( array_values( array_unique( array_filter( $hit['pages'] ) ) ), 0, 5 ),
			);
			if ( isset( $hit['definition'] ) ) {
				$data = array_merge( $hit['definition'], $data );
			}
			$store->upsert( (string) $service, $data, false );
			$found[ $service ] = $hit['pages'];
		}

		$store->save( $store->data() );
		return array(
			'services'     => array_keys( $found ),
			'unclassified' => $unclassified,
			'adsense'      => isset( $found['google-adsense'] ),
		);
	}
}
