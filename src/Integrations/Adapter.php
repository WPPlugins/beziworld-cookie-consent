<?php
/**
 * Data-driven integration adapter.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Integrations;

use Beziworld\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Adapter described by an id, labels, a settings key and a browser flag.
 */
class Adapter implements AdapterInterface {

	/**
	 * Properties.
	 *
	 * @var array<string, mixed>
	 */
	protected $data;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Creates the adapter.
	 *
	 * @param array<string, mixed> $data     id, label, description, setting, flag, services.
	 * @param Settings             $settings Settings.
	 */
	public function __construct( array $data, Settings $settings ) {
		$this->data     = array_merge(
			array(
				'id'          => '',
				'label'       => '',
				'description' => '',
				'setting'     => '',
				'flag'        => '',
				'services'    => array(),
			),
			$data
		);
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return (string) $this->data['id'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return (string) $this->data['label'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return (string) $this->data['description'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function enabled(): bool {
		return '' === $this->data['setting'] || (bool) $this->settings->get( (string) $this->data['setting'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function browser_flag(): string {
		return (string) $this->data['flag'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function services(): array {
		return (array) $this->data['services'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function hooks(): void {
	}
}
