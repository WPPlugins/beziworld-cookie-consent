<?php
/**
 * Compiled blocking rules.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Blocking;

use Beziworld\CookieConsent\Consent\Categories;
use Beziworld\CookieConsent\Services\ServiceStore;
use Beziworld\CookieConsent\Settings\Settings;
use Beziworld\CookieConsent\Signatures\SignatureRegistry;
use Beziworld\CookieConsent\Support\Url;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which category a script, iframe, image or handle belongs to.
 *
 * Rules come from every built-in signature (so a known tracker is blocked
 * even before the first scan) and from the services of the site, with the
 * administrator's categories applied. Necessary services and the "Never
 * block" list are allow rules. The longest matching pattern wins.
 *
 * The compiled rules are cached in an autoloaded option, so the front end
 * does not read the signature database.
 */
class Rules {

	public const OPTION  = 'bwcc_rules';
	public const UNKNOWN = 'unknown';

	/**
	 * Services.
	 *
	 * @var ServiceStore
	 */
	protected $services;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Compiled rules.
	 *
	 * @var array<string, mixed>|null
	 */
	protected $compiled = null;

	/**
	 * Creates the rules.
	 *
	 * @param ServiceStore $services Services.
	 * @param Settings     $settings Settings.
	 */
	public function __construct( ServiceStore $services, Settings $settings ) {
		$this->services = $services;
		$this->settings = $settings;
	}

	/**
	 * Cache key of the inputs of the compiled rules.
	 */
	protected function key(): string {
		$data = $this->services->data();
		return md5(
			wp_json_encode(
				array(
					BWCC_VERSION,
					$data['updated'],
					$this->settings->get( 'cm_mode' ),
					$this->settings->get( 'cm_enabled' ),
					$this->settings->get( 'gravatar' ),
					$this->settings->get( 'allow_hosts' ),
					$this->settings->get( 'wc_attribution_category' ),
					$this->settings->get( 'wp_consent_api' ),
					function_exists( 'wp_has_consent' ),
				)
			)
		);
	}

	/**
	 * Compiled rules, from the cache when it is current.
	 *
	 * @return array{rules: array<int, array<string, mixed>>, strict: bool}
	 */
	public function compiled(): array {
		if ( null !== $this->compiled ) {
			return $this->compiled;
		}
		$key    = $this->key();
		$cached = get_option( self::OPTION, array() );
		if ( is_array( $cached ) && ( $cached['key'] ?? '' ) === $key && isset( $cached['rules'] ) ) {
			$rules = (array) $cached['rules'];
		} else {
			$rules = $this->build();
			update_option(
				self::OPTION,
				array(
					'key'   => $key,
					'rules' => $rules,
				),
				true
			);
		}

		/**
		 * Filters the compiled blocking rules.
		 *
		 * Each rule: id (service), c (space-separated categories, "necessary"
		 * for allow rules), h (URL patterns), i (inline fragments), hd
		 * (script handles), e (embed type).
		 *
		 * @param array<int, array<string, mixed>> $rules Rules.
		 */
		$rules          = (array) apply_filters( 'bwcc/blocking/rules', $rules );
		$this->compiled = array(
			'rules'  => $rules,
			'strict' => 'strict' === $this->settings->get( 'blocking_mode' ),
		);
		return $this->compiled;
	}

	/**
	 * Forgets the compiled rules.
	 */
	public function flush(): void {
		$this->compiled = null;
		delete_option( self::OPTION );
	}

	/**
	 * Builds the rules from the signatures and the site services.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function build(): array {
		/**
		 * Signatures.
		 *
		 * @var SignatureRegistry $registry
		 */
		$registry = bwcc()->get( 'signatures' );
		$site     = $this->services->all();
		$advanced = $this->settings->get( 'cm_enabled' ) && 'advanced' === $this->settings->get( 'cm_mode' );
		$rules    = array();

		$definitions = $registry->services();
		foreach ( $site as $id => $service ) {
			$definitions[ $id ] = $service;
		}

		foreach ( $definitions as $id => $service ) {
			$category = (string) ( $service['user_category'] ?? '' );
			$category = '' !== $category ? $category : (string) $service['category'];
			$unlock   = '' === (string) ( $service['user_category'] ?? '' ) ? (array) ( $service['unlock'] ?? array() ) : array();

			if ( 'woocommerce-attribution' === $id ) {
				if ( $this->settings->get( 'wp_consent_api' ) && function_exists( 'wp_has_consent' ) ) {
					// WooCommerce follows the WP Consent API itself; see the WP Consent API integration.
					continue;
				}
				$category = (string) $this->settings->get( 'wc_attribution_category', 'statistics' );
			}
			if ( 'gravatar' === $id && 'consent' !== $this->settings->get( 'gravatar' ) ) {
				continue;
			}
			if ( Categories::UNCLASSIFIED === $category ) {
				$category = 'marketing';
			}
			$is_allow = Categories::NECESSARY === $category;
			if ( ! $is_allow && $advanced && ! empty( $service['consent_mode'] ) ) {
				continue;
			}
			$hosts   = array_values( array_filter( array_map( 'strval', (array) ( $service['hosts'] ?? array() ) ) ) );
			$inline  = $is_allow ? array() : array_values( array_filter( array_map( 'strval', (array) ( $service['inline'] ?? array() ) ) ) );
			$handles = array_values( array_filter( array_map( 'strval', (array) ( $service['handles'] ?? array() ) ) ) );
			if ( array() === $hosts && array() === $inline && array() === $handles ) {
				continue;
			}
			$rules[] = array(
				'id' => (string) $id,
				'c'  => $is_allow ? Categories::NECESSARY : implode( ' ', array_unique( array_merge( array( $category ), $unlock ) ) ),
				'h'  => $hosts,
				'i'  => $inline,
				'hd' => $handles,
				'e'  => (string) ( $service['embed'] ?? '' ),
				'n'  => (string) ( $service['name'] ?? $id ),
			);
		}

		$allow = preg_split( '/\r\n|\r|\n/', (string) $this->settings->get( 'allow_hosts', '' ) );
		$allow = array_values( array_filter( array_map( 'trim', (array) $allow ) ) );
		if ( array() !== $allow ) {
			$rules[] = array(
				'id' => 'allow',
				'c'  => Categories::NECESSARY,
				'h'  => $allow,
				'i'  => array(),
				'hd' => array(),
				'e'  => '',
			);
		}
		return $rules;
	}

	/**
	 * Rule for a URL: the longest matching pattern wins.
	 *
	 * In strict mode an unknown URL of another domain gets the "unknown"
	 * rule, which waits for marketing consent.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|null Rule, or null when the URL is not blocked.
	 */
	public function for_url( string $url ): ?array {
		$url = trim( $url );
		if ( '' === $url || 0 === strpos( $url, 'data:' ) || 0 === strpos( $url, 'blob:' ) || 0 === strpos( $url, 'about:' ) ) {
			return null;
		}
		$best   = null;
		$length = 0;
		foreach ( $this->compiled()['rules'] as $rule ) {
			foreach ( (array) $rule['h'] as $pattern ) {
				$pattern = (string) $pattern;
				if ( strlen( $pattern ) > $length && Url::matches( $url, $pattern ) ) {
					$best   = $rule;
					$length = strlen( $pattern );
				}
			}
		}
		if ( null !== $best ) {
			return Categories::NECESSARY === $best['c'] ? null : $best;
		}
		if ( $this->compiled()['strict'] && ! Url::is_first_party( $url ) ) {
			return array(
				'id' => self::UNKNOWN,
				'c'  => 'marketing',
				'h'  => array(),
				'i'  => array(),
				'hd' => array(),
				'e'  => 'generic',
			);
		}
		return null;
	}

	/**
	 * Rule for a resource hint (preconnect, dns-prefetch): matched by host only.
	 *
	 * A hint is left alone when a necessary service uses the same host.
	 *
	 * @param string $url URL of the hint.
	 * @return array<string, mixed>|null
	 */
	public function for_hint( string $url ): ?array {
		$host = Url::host( $url );
		if ( '' === $host || Url::is_first_party( $url ) ) {
			return null;
		}
		$best   = null;
		$length = 0;
		foreach ( $this->compiled()['rules'] as $rule ) {
			foreach ( (array) $rule['h'] as $pattern ) {
				$pattern = (string) $pattern;
				if ( '' === $pattern || '/' === $pattern[0] || '~' === $pattern[0] ) {
					continue;
				}
				$slash        = strpos( $pattern, '/' );
				$pattern_host = strtolower( false === $slash ? $pattern : substr( $pattern, 0, $slash ) );
				if ( $host !== $pattern_host && ! Url::ends_with( $host, '.' . $pattern_host ) ) {
					continue;
				}
				if ( Categories::NECESSARY === $rule['c'] ) {
					return null;
				}
				if ( strlen( $pattern_host ) > $length ) {
					$best   = $rule;
					$length = strlen( $pattern_host );
				}
			}
		}
		return $best;
	}

	/**
	 * Whether a URL is explicitly allowed (necessary service or "Never block").
	 *
	 * @param string $url URL.
	 */
	public function is_allowed( string $url ): bool {
		$best   = null;
		$length = 0;
		foreach ( $this->compiled()['rules'] as $rule ) {
			foreach ( (array) $rule['h'] as $pattern ) {
				if ( strlen( (string) $pattern ) > $length && Url::matches( $url, (string) $pattern ) ) {
					$best   = $rule;
					$length = strlen( (string) $pattern );
				}
			}
		}
		return null !== $best && Categories::NECESSARY === $best['c'];
	}

	/**
	 * Rule for an inline script.
	 *
	 * @param string $code Script body.
	 * @return array<string, mixed>|null
	 */
	public function for_inline( string $code ): ?array {
		if ( '' === trim( $code ) ) {
			return null;
		}
		foreach ( $this->compiled()['rules'] as $rule ) {
			foreach ( (array) $rule['i'] as $pattern ) {
				if ( SignatureRegistry::inline_matches( $code, (string) $pattern ) ) {
					return $rule;
				}
			}
		}
		return null;
	}

	/**
	 * Rule for a WordPress script handle.
	 *
	 * @param string $handle Handle.
	 * @return array<string, mixed>|null
	 */
	public function for_handle( string $handle ): ?array {
		foreach ( $this->compiled()['rules'] as $rule ) {
			if ( in_array( $handle, (array) $rule['hd'], true ) ) {
				return Categories::NECESSARY === $rule['c'] ? null : $rule;
			}
		}
		return null;
	}

	/**
	 * Rules for the browser: blocked services only, compact.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function for_browser(): array {
		$out = array();
		foreach ( $this->compiled()['rules'] as $rule ) {
			$item = array(
				's' => $rule['id'],
				'c' => $rule['c'],
				'h' => array_values( (array) $rule['h'] ),
			);
			if ( Categories::NECESSARY !== $rule['c'] && array() !== (array) $rule['i'] ) {
				$item['i'] = array_values( (array) $rule['i'] );
			}
			if ( '' !== (string) $rule['e'] ) {
				$item['e'] = $rule['e'];
			}
			if ( array() === $item['h'] && ! isset( $item['i'] ) ) {
				continue;
			}
			$out[] = $item;
		}
		return $out;
	}
}
