<?php
/**
 * Built-in signatures.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Signatures;

defined( 'ABSPATH' ) || exit;

/**
 * Service signatures maintained with the plugin (data/services.php).
 */
class BuiltinSource implements SignatureSourceInterface {

	/**
	 * Services by id.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	protected $services = null;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'builtin';
	}

	/**
	 * {@inheritDoc}
	 */
	public function services(): array {
		if ( null === $this->services ) {
			$data           = include BWCC_DIR . 'data/services.php';
			$this->services = array();
			foreach ( is_array( $data ) ? $data : array() as $id => $service ) {
				$this->services[ (string) $id ] = self::normalize( (string) $id, (array) $service );
			}
		}
		return $this->services;
	}

	/**
	 * Fills every key of a service definition.
	 *
	 * @param string               $id      Service id.
	 * @param array<string, mixed> $service Definition.
	 * @return array<string, mixed>
	 */
	public static function normalize( string $id, array $service ): array {
		$service = array_merge(
			array(
				'id'           => $id,
				'name'         => $id,
				'provider'     => '',
				'category'     => 'marketing',
				'unlock'       => array(),
				'country'      => '',
				'privacy'      => '',
				'description'  => '',
				'hosts'        => array(),
				'inline'       => array(),
				'handles'      => array(),
				'cookies'      => array(),
				'storage'      => array(),
				'embed'        => '',
				'ip_transfer'  => false,
				'consent_mode' => false,
				'tcf_required' => false,
				'action'       => '',
			),
			$service
		);
		$cookies = array();
		foreach ( (array) $service['cookies'] as $cookie ) {
			if ( isset( $cookie['name'] ) ) {
				$cookies[] = array(
					'name'     => (string) $cookie['name'],
					'duration' => (string) ( $cookie['duration'] ?? '' ),
					'purpose'  => (string) ( $cookie['purpose'] ?? '' ),
				);
			} elseif ( isset( $cookie[0] ) ) {
				$cookies[] = array(
					'name'     => (string) $cookie[0],
					'duration' => (string) ( $cookie[1] ?? '' ),
					'purpose'  => (string) ( $cookie[2] ?? '' ),
				);
			}
		}
		$service['cookies'] = $cookies;
		$service['id']      = $id;
		return $service;
	}

	/**
	 * {@inheritDoc}
	 */
	public function cookie( string $name ): ?array {
		$best        = null;
		$best_length = -1;
		foreach ( $this->services() as $id => $service ) {
			foreach ( $service['cookies'] as $cookie ) {
				$length = self::cookie_match( $cookie['name'], $name );
				if ( $length > $best_length ) {
					$best_length = $length;
					$best        = array(
						'service'  => $id,
						'name'     => $cookie['name'],
						'category' => (string) $service['category'],
						'provider' => (string) $service['provider'],
						'purpose'  => $cookie['purpose'],
						'duration' => $cookie['duration'],
						'privacy'  => (string) $service['privacy'],
						'source'   => 'builtin',
					);
				}
			}
			foreach ( (array) $service['storage'] as $key ) {
				$length = self::cookie_match( (string) $key, $name );
				if ( $length > $best_length ) {
					$best_length = $length;
					$best        = array(
						'service'  => $id,
						'name'     => (string) $key,
						'category' => (string) $service['category'],
						'provider' => (string) $service['provider'],
						'purpose'  => '',
						'duration' => '',
						'privacy'  => (string) $service['privacy'],
						'source'   => 'builtin',
					);
				}
			}
		}
		return $best;
	}

	/**
	 * Length of a match of a cookie pattern, or -1.
	 *
	 * An exact name scores higher than any prefix.
	 *
	 * @param string $pattern Name, optionally ending with * for a prefix.
	 * @param string $name    Cookie name.
	 */
	public static function cookie_match( string $pattern, string $name ): int {
		if ( '' === $pattern ) {
			return -1;
		}
		if ( '*' === substr( $pattern, -1 ) ) {
			$prefix = substr( $pattern, 0, -1 );
			return ( '' !== $prefix && 0 === strpos( $name, $prefix ) ) ? strlen( $prefix ) : -1;
		}
		return $pattern === $name ? 1000 + strlen( $pattern ) : -1;
	}
}
