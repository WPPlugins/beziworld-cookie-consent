<?php
/**
 * Service container.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal service container with lazy factories.
 *
 * Services are created on first use. An add-on replaces a service by
 * registering a new factory under the same id on the bwcc/register_services
 * action, before anything has asked for it.
 */
class Container {

	/**
	 * Factories by service id.
	 *
	 * @var array<string, callable>
	 */
	protected $factories = array();

	/**
	 * Created services by id.
	 *
	 * @var array<string, mixed>
	 */
	protected $instances = array();

	/**
	 * Registers or replaces a factory.
	 *
	 * @param string   $id      Service id.
	 * @param callable $factory Receives the container and returns the service.
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Registers an already created service.
	 *
	 * @param string $id       Service id.
	 * @param mixed  $instance Service.
	 */
	public function instance( string $id, $instance ): void {
		$this->instances[ $id ] = $instance;
	}

	/**
	 * Whether a service is known.
	 *
	 * @param string $id Service id.
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] ) || array_key_exists( $id, $this->instances );
	}

	/**
	 * Service by id.
	 *
	 * @param string $id Service id.
	 * @return mixed
	 * @throws \InvalidArgumentException When the service is unknown.
	 */
	public function get( string $id ) {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}
		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new \InvalidArgumentException( esc_html( 'Unknown service: ' . $id ) );
		}
		$service = call_user_func( $this->factories[ $id ], $this );

		/**
		 * Filters a service when it is created.
		 *
		 * @param mixed     $service   Service.
		 * @param Container $container Container.
		 */
		$service                = apply_filters( 'bwcc/service/' . $id, $service, $this );
		$this->instances[ $id ] = $service;
		return $service;
	}

	/**
	 * Forgets a created service so the next get() builds it again.
	 *
	 * @param string $id Service id.
	 */
	public function reset( string $id ): void {
		unset( $this->instances[ $id ] );
	}

	/**
	 * Ids of every known service.
	 *
	 * @return string[]
	 */
	public function ids(): array {
		return array_values( array_unique( array_merge( array_keys( $this->factories ), array_keys( $this->instances ) ) ) );
	}
}
