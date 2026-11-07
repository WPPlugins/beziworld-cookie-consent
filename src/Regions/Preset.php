<?php
/**
 * Data-driven legal preset.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Regions;

defined( 'ABSPATH' ) || exit;

/**
 * A preset built from an array, as stored in data/presets.php.
 */
class Preset implements PresetInterface {

	/**
	 * Preset id.
	 *
	 * @var string
	 */
	protected $id;

	/**
	 * Properties.
	 *
	 * @var array<string, mixed>
	 */
	protected $data;

	/**
	 * Creates the preset.
	 *
	 * @param string               $id   Preset id.
	 * @param array<string, mixed> $data Properties.
	 */
	public function __construct( string $id, array $data ) {
		$this->id   = $id;
		$this->data = array_merge(
			array(
				'label'         => $id,
				'model'         => self::MODEL_OPT_IN,
				'regions'       => array(),
				'optout_cats'   => array(),
				'reject'        => true,
				'expiry'        => 12,
				'gpc'           => 'reject_marketing',
				'choices_link'  => false,
				'close_rejects' => true,
				'strictness'    => 3,
				'laws'          => '',
				'sources'       => array(),
			),
			$data
		);
		if ( ! in_array( $this->data['model'], array( self::MODEL_OPT_IN, self::MODEL_OPT_OUT, self::MODEL_NOTICE ), true ) ) {
			$this->data['model'] = self::MODEL_OPT_IN;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return $this->id;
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
	public function model(): string {
		return (string) $this->data['model'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function regions(): array {
		return array_values( array_map( 'strtoupper', (array) $this->data['regions'] ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function optout_categories(): array {
		return array_values( (array) $this->data['optout_cats'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function expiry_months(): int {
		return max( 1, (int) $this->data['expiry'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function gpc(): string {
		return (string) $this->data['gpc'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function reject_on_first_layer(): bool {
		return (bool) $this->data['reject'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function privacy_choices_link(): bool {
		return (bool) $this->data['choices_link'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function close_rejects(): bool {
		return (bool) $this->data['close_rejects'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function strictness(): int {
		return (int) $this->data['strictness'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_array(): array {
		return array_merge( array( 'id' => $this->id ), $this->data );
	}

	/**
	 * Returns a copy with another expiry, used for site-level overrides.
	 *
	 * @param int $months Months.
	 */
	public function with_expiry( int $months ): Preset {
		$copy                 = clone $this;
		$copy->data['expiry'] = max( 1, min( 24, $months ) );
		return $copy;
	}
}
