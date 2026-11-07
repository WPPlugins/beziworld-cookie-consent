<?php
/**
 * Consent categories.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Consent;

use Beziworld\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of the consent categories offered to visitors.
 *
 * Every category maps onto Google Consent Mode signals and onto WP Consent
 * API categories. Add-ons add or change categories with the bwcc/categories
 * filter; "necessary" is always present and cannot be switched off.
 */
class Categories {

	public const NECESSARY    = 'necessary';
	public const UNCLASSIFIED = 'unclassified';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Cached categories.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	protected $items = null;

	/**
	 * Creates the registry.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Category ids in display order, without labels.
	 *
	 * @return string[]
	 */
	public function ids(): array {
		return array_keys( $this->all() );
	}

	/**
	 * Every category with its labels and mappings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		if ( null !== $this->items ) {
			return $this->items;
		}
		$items = array(
			self::NECESSARY => array(
				'label'       => __( 'Necessary', 'beziworld-cookie-consent' ),
				'description' => __( 'Required for the site to work: security, the shopping cart, payments, forms protection and remembering this choice. They cannot be switched off.', 'beziworld-cookie-consent' ),
				'required'    => true,
				'gcm'         => array( 'security_storage' ),
				'wpca'        => array( 'functional' ),
			),
			'preferences'   => array(
				'label'       => __( 'Preferences', 'beziworld-cookie-consent' ),
				'description' => __( 'Remember settings such as language or region and enable embedded content such as avatars.', 'beziworld-cookie-consent' ),
				'required'    => false,
				'gcm'         => array( 'functionality_storage', 'personalization_storage' ),
				'wpca'        => array( 'preferences' ),
			),
			'statistics'    => array(
				'label'       => __( 'Statistics', 'beziworld-cookie-consent' ),
				'description' => __( 'Help us understand how the site is used, so we can improve it. The data is aggregated.', 'beziworld-cookie-consent' ),
				'required'    => false,
				'gcm'         => array( 'analytics_storage' ),
				'wpca'        => array( 'statistics', 'statistics-anonymous' ),
			),
			'marketing'     => array(
				'label'       => __( 'Marketing', 'beziworld-cookie-consent' ),
				'description' => __( 'Used by advertising partners to show relevant ads and measure campaigns, also on other sites. Includes embedded videos and maps that track viewers.', 'beziworld-cookie-consent' ),
				'required'    => false,
				'gcm'         => array( 'ad_storage', 'ad_user_data', 'ad_personalization' ),
				'wpca'        => array( 'marketing' ),
			),
		);

		/**
		 * Filters the consent categories.
		 *
		 * Each item: label, description, required (bool), gcm (Google Consent
		 * Mode signals granted by the category) and wpca (WP Consent API
		 * categories).
		 *
		 * @param array<string, array<string, mixed>> $items Categories by id.
		 */
		$items = (array) apply_filters( 'bwcc/categories', $items );

		$items[ self::NECESSARY ]['required'] = true;
		$this->items                          = $items;
		return $this->items;
	}

	/**
	 * One category.
	 *
	 * @param string $id Category id.
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array {
		$all = $this->all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Whether a category id is known.
	 *
	 * @param string $id Category id.
	 */
	public function has( string $id ): bool {
		return null !== $this->get( $id );
	}

	/**
	 * Optional category ids.
	 *
	 * @return string[]
	 */
	public function optional(): array {
		return array_keys(
			array_filter(
				$this->all(),
				static function ( $item ) {
					return empty( $item['required'] );
				}
			)
		);
	}

	/**
	 * Labels for select fields, with the unclassified pseudo category.
	 *
	 * @param bool $with_unclassified Whether to add "Unclassified".
	 * @return array<string, string>
	 */
	public function labels( bool $with_unclassified = false ): array {
		$labels = array();
		foreach ( $this->all() as $id => $item ) {
			$labels[ $id ] = (string) $item['label'];
		}
		if ( $with_unclassified ) {
			$labels[ self::UNCLASSIFIED ] = __( 'Unclassified', 'beziworld-cookie-consent' );
		}
		return $labels;
	}

	/**
	 * Google Consent Mode signals mapped to the categories that grant them.
	 *
	 * @return array<string, string[]>
	 */
	public function consent_mode_map(): array {
		$map = array(
			'ad_storage'              => array(),
			'ad_user_data'            => array(),
			'ad_personalization'      => array(),
			'analytics_storage'       => array(),
			'functionality_storage'   => array(),
			'personalization_storage' => array(),
			'security_storage'        => array(),
		);
		foreach ( $this->all() as $id => $item ) {
			foreach ( (array) ( $item['gcm'] ?? array() ) as $signal ) {
				$map[ $signal ][] = $id;
			}
		}

		/**
		 * Filters which categories grant each Google Consent Mode signal.
		 *
		 * @param array<string, string[]> $map Signal => category ids.
		 */
		return (array) apply_filters( 'bwcc/consent_mode/map', $map );
	}
}
