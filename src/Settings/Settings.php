<?php
/**
 * Settings storage.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Settings;

use Beziworld\CookieConsent\Support\TrustedProxy;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the bwcc_settings option.
 *
 * The option is autoloaded, so reading settings on the front end costs no
 * database query. On a multisite network with shared settings switched on,
 * every site reads the settings of the main site.
 */
class Settings {

	public const OPTION         = 'bwcc_settings';
	public const NETWORK_OPTION = 'bwcc_network_shared';

	/**
	 * Cached merged values.
	 *
	 * @var array<string, mixed>|null
	 */
	protected $values = null;

	/**
	 * Whether the settings of the main site are used.
	 */
	public function is_shared(): bool {
		return is_multisite() && ! is_main_site() && (bool) get_site_option( self::NETWORK_OPTION, false );
	}

	/**
	 * Every setting merged with the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->values ) {
			$defaults     = Schema::defaults();
			$stored       = $this->stored();
			$stored       = is_array( $stored ) ? array_intersect_key( $stored, $defaults ) : array();
			$this->values = array_merge( $defaults, $stored );
		}

		/**
		 * Filters the effective settings.
		 *
		 * @param array<string, mixed> $values Settings by key.
		 */
		return (array) apply_filters( 'bwcc/settings', $this->values );
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Value when the key is unknown.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Sanitises and stores a set of values.
	 *
	 * @param array<string, mixed> $input  Raw values by key.
	 * @param string[]|null        $fields Keys to update; null updates every key present in $input.
	 */
	public function update( array $input, ?array $fields = null ): bool {
		$schema  = Schema::fields();
		$known   = Schema::defaults();
		$current = $this->stored();
		$current = is_array( $current ) ? array_intersect_key( $current, $known ) : array();
		$keys    = null === $fields ? array_keys( $input ) : $fields;

		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $known ) ) {
				continue;
			}
			$definition      = $schema[ $key ] ?? array( 'type' => $this->infer_type( $known[ $key ] ) );
			$raw             = array_key_exists( $key, $input ) ? $input[ $key ] : null;
			$current[ $key ] = $this->sanitize( $raw, $definition, $known[ $key ] );
		}

		if ( $this->is_shared() ) {
			update_blog_option( get_main_site_id(), self::OPTION, $current );
			$saved = get_blog_option( get_main_site_id(), self::OPTION, array() );
		} else {
			update_option( self::OPTION, $current, true );
			$saved = get_option( self::OPTION, array() );
		}
		$this->values = null;
		$success      = is_array( $saved ) && $saved === $current;

		/**
		 * Fires after the settings were saved.
		 *
		 * @param array<string, mixed> $current Stored values.
		 */
		if ( $success ) {
			do_action( 'bwcc/settings/updated', $current );
		}

		return $success;
	}

	/**
	 * Stores one value without a form.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value, sanitised by its type.
	 */
	public function set( string $key, $value ): bool {
		return $this->update( array( $key => $value ), array( $key ) );
	}

	/**
	 * Replaces the whole stored option, used by the import tool.
	 *
	 * @param array<string, mixed> $values Values; unknown keys are dropped.
	 */
	public function replace( array $values ): void {
		$known  = Schema::defaults();
		$values = array_intersect_key( $values, $known );
		if ( $this->is_shared() ) {
			update_blog_option( get_main_site_id(), self::OPTION, array() );
		} else {
			update_option( self::OPTION, array(), true );
		}
		$this->update( $values );
	}

	/**
	 * Forgets cached values.
	 */
	public function flush(): void {
		$this->values = null;
	}

	/**
	 * Raw option used by the current site context.
	 *
	 * @return mixed
	 */
	protected function stored() {
		return $this->is_shared() ? get_blog_option( get_main_site_id(), self::OPTION, array() ) : get_option( self::OPTION, array() );
	}

	/**
	 * Type of a setting from its default value.
	 *
	 * @param mixed $value Default.
	 */
	protected function infer_type( $value ): string {
		if ( is_bool( $value ) ) {
			return 'bool';
		}
		if ( is_int( $value ) ) {
			return 'int';
		}
		if ( is_array( $value ) ) {
			return 'map';
		}
		return 'text';
	}

	/**
	 * Sanitises one value.
	 *
	 * @param mixed                $raw        Raw value.
	 * @param array<string, mixed> $definition Field definition.
	 * @param mixed                $fallback   Default.
	 * @return mixed
	 */
	public function sanitize( $raw, array $definition, $fallback ) {
		$type = (string) ( $definition['type'] ?? 'text' );
		switch ( $type ) {
			case 'bool':
				return ! empty( $raw ) && '0' !== $raw && 'false' !== $raw;
			case 'int':
			case 'page':
				$value = is_numeric( $raw ) ? (int) $raw : (int) $fallback;
				if ( isset( $definition['min'] ) ) {
					$value = max( (int) $definition['min'], $value );
				}
				if ( isset( $definition['max'] ) ) {
					$value = min( (int) $definition['max'], $value );
				}
				return $value;
			case 'select':
				$raw = is_scalar( $raw ) ? (string) $raw : '';
				return array_key_exists( $raw, (array) ( $definition['options'] ?? array() ) ) ? $raw : $fallback;
			case 'preset':
				$raw = is_scalar( $raw ) ? sanitize_key( (string) $raw ) : '';
				return '' !== $raw && null !== bwcc()->get( 'presets' )->get( $raw ) ? $raw : $fallback;
			case 'color':
				$color = self::sanitize_color( is_scalar( $raw ) ? (string) $raw : '' );
				return '' !== $color ? $color : $fallback;
			case 'domain':
				$domain = strtolower( trim( is_scalar( $raw ) ? (string) $raw : '' ) );
				if ( '' === $domain ) {
					return '';
				}
				$bare = ltrim( $domain, '.' );
				if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $bare ) ) {
					return $fallback;
				}
				return '.' === $domain[0] ? '.' . $bare : $bare;
			case 'gtm':
				$gtm = strtoupper( trim( is_scalar( $raw ) ? (string) $raw : '' ) );
				return '' === $gtm || preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ? $gtm : $fallback;
			case 'proxies':
				return implode( "\n", TrustedProxy::parse_list( is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '' ) );
			case 'textarea':
				return is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
			case 'map':
				$map = array();
				foreach ( is_array( $raw ) ? $raw : array() as $k => $v ) {
					$key = sanitize_key( (string) $k );
					if ( '' === $key ) {
						continue;
					}
					if ( 'int' === ( $definition['value_type'] ?? '' ) ) {
						$value       = is_numeric( $v ) ? (int) $v : (int) ( $definition['min'] ?? 0 );
						$value       = isset( $definition['min'] ) ? max( (int) $definition['min'], $value ) : $value;
						$value       = isset( $definition['max'] ) ? min( (int) $definition['max'], $value ) : $value;
						$map[ $key ] = $value;
					} else {
						$map[ $key ] = is_numeric( $v ) ? (int) $v : sanitize_text_field( (string) $v );
					}
				}
				return $map;
			default:
				return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
		}
	}

	/**
	 * Sanitises a CSS colour supported by the colour editor.
	 *
	 * Hex colours may include an alpha channel. RGB and RGBA use the legacy
	 * comma syntax so every component can be range checked before output.
	 *
	 * @param string $raw Raw colour.
	 */
	public static function sanitize_color( string $raw ): string {
		$color = strtolower( trim( $raw ) );
		if ( preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $color ) ) {
			return $color;
		}
		if ( ! preg_match( '/^rgba?\((.*)\)$/', $color, $match ) ) {
			return '';
		}
		$parts     = array_map( 'trim', explode( ',', $match[1] ) );
		$has_alpha = 0 === strpos( $color, 'rgba(' );
		if ( count( $parts ) !== ( $has_alpha ? 4 : 3 ) ) {
			return '';
		}
		for ( $i = 0; $i < 3; $i++ ) {
			if ( preg_match( '/^(?:\d{1,3})(?:\.\d+)?%$/', $parts[ $i ] ) ) {
				if ( (float) rtrim( $parts[ $i ], '%' ) > 100 ) {
					return '';
				}
			} elseif ( ! preg_match( '/^\d{1,3}$/', $parts[ $i ] ) || (int) $parts[ $i ] > 255 ) {
				return '';
			}
		}
		if ( $has_alpha ) {
			if ( ! preg_match( '/^(?:\d{1,3}(?:\.\d+)?%|(?:\d+\.?\d*|\.\d+))$/', $parts[3] ) ) {
				return '';
			}
			$alpha = (float) rtrim( $parts[3], '%' );
			if ( false !== strpos( $parts[3], '%' ) ? $alpha > 100 : $alpha > 1 ) {
				return '';
			}
		}
		return ( $has_alpha ? 'rgba' : 'rgb' ) . '(' . implode( ', ', $parts ) . ')';
	}
}
