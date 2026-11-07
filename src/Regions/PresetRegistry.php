<?php
/**
 * Registry of legal presets.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Regions;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the built-in presets and lets add-ons add or replace them.
 */
class PresetRegistry {

	public const STRICT = 'strict_default';

	/**
	 * Presets by id.
	 *
	 * @var array<string, PresetInterface>|null
	 */
	protected $presets = null;

	/**
	 * Every preset.
	 *
	 * @return array<string, PresetInterface>
	 */
	public function all(): array {
		if ( null !== $this->presets ) {
			return $this->presets;
		}
		$data = include BWCC_DIR . 'data/presets.php';

		/**
		 * Filters the raw preset definitions before objects are created.
		 *
		 * @param array<string, array<string, mixed>> $data Preset id => properties.
		 */
		$data = (array) apply_filters( 'bwcc/presets/data', is_array( $data ) ? $data : array() );

		$presets  = array();
		$settings = bwcc()->settings();
		$expiry   = (array) $settings->get( 'preset_expiry', array() );
		foreach ( $data as $id => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$preset = new Preset( (string) $id, $item );
			if ( isset( $expiry[ $id ] ) && (int) $expiry[ $id ] > 0 ) {
				$preset = $preset->with_expiry( (int) $expiry[ $id ] );
			}
			$presets[ (string) $id ] = $preset;
		}

		/**
		 * Filters the preset objects. Add-ons may add their own implementations of PresetInterface.
		 *
		 * @param array<string, PresetInterface> $presets Presets by id.
		 */
		$presets = (array) apply_filters( 'bwcc/presets', $presets );

		$this->presets = array_filter(
			$presets,
			static function ( $preset ) {
				return $preset instanceof PresetInterface;
			}
		);
		if ( ! isset( $this->presets[ self::STRICT ] ) ) {
			$this->presets[ self::STRICT ] = new Preset( self::STRICT, array( 'label' => 'Strict' ) );
		}
		return $this->presets;
	}

	/**
	 * One preset.
	 *
	 * @param string $id Preset id.
	 */
	public function get( string $id ): ?PresetInterface {
		$all = $this->all();
		return $all[ $id ] ?? null;
	}

	/**
	 * The strictest preset, used while the region is unknown.
	 */
	public function strict(): PresetInterface {
		return $this->all()[ self::STRICT ];
	}

	/**
	 * Region code => preset id for every built-in mapping.
	 *
	 * @return array<string, string>
	 */
	public function region_map(): array {
		$map = array();
		foreach ( $this->all() as $id => $preset ) {
			foreach ( $preset->regions() as $code ) {
				if ( ! isset( $map[ $code ] ) ) {
					$map[ $code ] = $id;
				}
			}
		}
		return $map;
	}

	/**
	 * Labels for select fields.
	 *
	 * @return array<string, string>
	 */
	public function labels(): array {
		$labels = array();
		foreach ( $this->all() as $id => $preset ) {
			$labels[ $id ] = $preset->label();
		}
		return $labels;
	}

	/**
	 * Forgets the cached presets.
	 */
	public function flush(): void {
		$this->presets = null;
	}
}
