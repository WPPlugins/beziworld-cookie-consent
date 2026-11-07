<?php
/**
 * Consent framework registry.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Frameworks;

defined( 'ABSPATH' ) || exit;

/**
 * Holds consent frameworks registered by add-ons and wires them into the
 * head markup and the browser configuration.
 */
class FrameworkRegistry {

	/**
	 * Frameworks by id.
	 *
	 * @var array<string, ConsentFrameworkInterface>|null
	 */
	protected $frameworks = null;

	/**
	 * Every registered framework.
	 *
	 * @return array<string, ConsentFrameworkInterface>
	 */
	public function all(): array {
		if ( null === $this->frameworks ) {
			/**
			 * Filters the consent frameworks (IAB TCF, GPP and similar).
			 *
			 * @param array<string, ConsentFrameworkInterface> $frameworks Frameworks by id.
			 */
			$frameworks       = (array) apply_filters( 'bwcc/frameworks', array() );
			$this->frameworks = array_filter(
				$frameworks,
				static function ( $framework ) {
					return $framework instanceof ConsentFrameworkInterface;
				}
			);
		}
		return $this->frameworks;
	}

	/**
	 * Enabled frameworks.
	 *
	 * @return array<string, ConsentFrameworkInterface>
	 */
	public function enabled(): array {
		return array_filter(
			$this->all(),
			static function ( ConsentFrameworkInterface $framework ) {
				return $framework->enabled();
			}
		);
	}

	/**
	 * Whether an IAB TCF implementation with a CMP ID is active.
	 */
	public function has_tcf(): bool {
		foreach ( $this->enabled() as $framework ) {
			if ( 'tcf' === $framework->id() && $framework->cmp_id() > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hooks the enabled frameworks into the head markup and the configuration.
	 */
	public function register(): void {
		add_filter( 'bwcc/head_scripts', array( $this, 'head_scripts' ) );
		add_filter( 'bwcc/config/head', array( $this, 'config' ) );
	}

	/**
	 * Appends the head scripts of the enabled frameworks.
	 *
	 * @param array<int, array{code: string, attributes: array<string, string|bool>}> $scripts Head scripts.
	 * @return array<int, array{code: string, attributes: array<string, string|bool>}>
	 */
	public function head_scripts( $scripts ) {
		$scripts = (array) $scripts;
		foreach ( $this->enabled() as $id => $framework ) {
			$code = $framework->head_script();
			if ( '' !== $code ) {
				$scripts[] = array(
					'code'       => $code,
					'attributes' => array( 'id' => 'bwcc-fw-' . sanitize_key( (string) $id ) ),
				);
			}
		}
		return $scripts;
	}

	/**
	 * Adds the browser configuration of the enabled frameworks.
	 *
	 * @param array<string, mixed> $config Head configuration.
	 * @return array<string, mixed>
	 */
	public function config( $config ) {
		$config = (array) $config;
		foreach ( $this->enabled() as $id => $framework ) {
			$config['fw'][ $id ] = $framework->browser_config();
		}
		return $config;
	}
}
