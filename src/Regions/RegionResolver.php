<?php
/**
 * Region to preset mapping.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Regions;

use Beziworld\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the legal preset for a country or subdivision code.
 *
 * Order: site overrides, the subdivision (US-CA), the country (US), and the
 * strictest preset when nothing matches. With "Never weaken" switched on, an
 * override is used only when it is at least as strict as the built-in mapping.
 */
class RegionResolver {

	/**
	 * Presets.
	 *
	 * @var PresetRegistry
	 */
	protected $presets;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Creates the resolver.
	 *
	 * @param PresetRegistry $presets  Presets.
	 * @param Settings       $settings Settings.
	 */
	public function __construct( PresetRegistry $presets, Settings $settings ) {
		$this->presets  = $presets;
		$this->settings = $settings;
	}

	/**
	 * Normalises a region code: XX or XX-YYY in upper case, or an empty string.
	 *
	 * @param string $code Raw code.
	 */
	public static function normalize( string $code ): string {
		$code = strtoupper( trim( str_replace( '_', '-', $code ) ) );
		return preg_match( '/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/', $code ) ? $code : '';
	}

	/**
	 * Site overrides from the settings.
	 *
	 * @return array<string, string> Code => preset id.
	 */
	public function overrides(): array {
		$out   = array();
		$lines = preg_split( '/\r\n|\r|\n/', (string) $this->settings->get( 'region_overrides', '' ) );
		foreach ( (array) $lines as $line ) {
			$parts = array_map( 'trim', explode( '=', (string) $line, 2 ) );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$code = self::normalize( $parts[0] );
			$id   = sanitize_key( $parts[1] );
			if ( '' !== $code && null !== $this->presets->get( $id ) ) {
				$out[ $code ] = $id;
			}
		}
		return $out;
	}

	/**
	 * Effective code => preset id map, with overrides applied.
	 *
	 * @return array<string, string>
	 */
	public function map(): array {
		$map    = $this->presets->region_map();
		$strict = (bool) $this->settings->get( 'heuristics_tighten', true );
		foreach ( $this->overrides() as $code => $id ) {
			if ( $strict && isset( $map[ $code ] ) ) {
				$current = $this->presets->get( $map[ $code ] );
				$next    = $this->presets->get( $id );
				if ( $current && $next && $next->strictness() < $current->strictness() ) {
					continue;
				}
			}
			$map[ $code ] = $id;
		}

		/**
		 * Filters the region code => preset id map.
		 *
		 * @param array<string, string> $map Map.
		 */
		return (array) apply_filters( 'bwcc/regions/map', $map );
	}

	/**
	 * Preset for a region code.
	 *
	 * @param string $code Country (PL) or subdivision (US-CA) code; empty when unknown.
	 */
	public function preset_for( string $code ): PresetInterface {
		if ( 'off' === $this->settings->get( 'geo_mode' ) ) {
			$preset = $this->presets->get( (string) $this->settings->get( 'default_preset', 'eu_gdpr' ) );
			return $preset ? $preset : $this->presets->strict();
		}
		$code   = self::normalize( $code );
		$map    = $this->map();
		$preset = null;
		if ( '' !== $code ) {
			$country = substr( $code, 0, 2 );
			$id      = $map[ $code ] ?? ( $map[ $country ] ?? '' );
			$preset  = '' !== $id ? $this->presets->get( $id ) : null;
		}
		$preset = $preset ? $preset : $this->presets->strict();

		/**
		 * Filters the preset chosen for a region.
		 *
		 * @param PresetInterface $preset Preset.
		 * @param string          $code   Region code, empty when unknown.
		 */
		$filtered = apply_filters( 'bwcc/regions/preset', $preset, $code );
		return $filtered instanceof PresetInterface ? $filtered : $preset;
	}
}
