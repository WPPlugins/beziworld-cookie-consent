<?php
/**
 * Services used by the site.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Services;

use Beziworld\CookieConsent\Signatures\BuiltinSource;
use Beziworld\CookieConsent\Support\PageCache;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the services found by the scanner or added by the administrator,
 * with their cookies and the items that still need a category.
 *
 * The option is autoloaded because the preference centre, the cookie
 * declaration and the blocker need it on every page; it holds only the
 * services of this site, not the whole signature database.
 */
class ServiceStore {

	public const OPTION = 'bwcc_services';

	/**
	 * Cached data.
	 *
	 * @var array<string, mixed>|null
	 */
	protected $data = null;

	/**
	 * Raw stored data.
	 *
	 * @return array{services: array<string, array<string, mixed>>, unclassified: array<string, array<string, mixed>>, updated: int}
	 */
	public function data(): array {
		if ( null === $this->data ) {
			$stored     = get_option( self::OPTION, array() );
			$stored     = is_array( $stored ) ? $stored : array();
			$this->data = array(
				'services'     => isset( $stored['services'] ) && is_array( $stored['services'] ) ? $stored['services'] : array(),
				'unclassified' => isset( $stored['unclassified'] ) && is_array( $stored['unclassified'] ) ? $stored['unclassified'] : array(),
				'updated'      => (int) ( $stored['updated'] ?? 0 ),
			);
		}
		return $this->data;
	}

	/**
	 * Saves the data.
	 *
	 * @param array<string, mixed> $data Data.
	 */
	public function save( array $data ): void {
		$stored          = get_option( self::OPTION, array() );
		$before          = is_array( $stored ) && isset( $stored['services'] ) ? (array) $stored['services'] : array();
		$data            = $this->stamp( $data, $before );
		$data['updated'] = time();
		$this->data      = $data;
		update_option( self::OPTION, $data, true );
		if ( $this->in_use( (array) ( $data['services'] ?? array() ), false ) !== $this->in_use( $before, false ) ) {
			PageCache::purge();
		}

		/**
		 * Fires after the list of services changed.
		 *
		 * @param array<string, mixed> $data Stored data.
		 */
		do_action( 'bwcc/services/updated', $data );
	}

	/**
	 * Categories of the services in use.
	 *
	 * @param array<string, mixed> $services Stored services.
	 * @param bool                 $reviewed Whether to skip services the administrator has not reviewed.
	 * @return array<string, string> Category by service id.
	 */
	protected function in_use( array $services, bool $reviewed ): array {
		$out = array();
		foreach ( $services as $id => $service ) {
			$service = $this->complete( (string) $id, (array) $service );
			if ( 'ignored' !== $service['status'] && ! ( $reviewed && $service['is_new'] ) ) {
				$out[ (string) $id ] = (string) $service['category'];
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Dates the services that came into use or moved to another category.
	 *
	 * Services found by the scanner count once the administrator reviews them;
	 * until then they stay blocked and the visitors are not asked again.
	 *
	 * @param array<string, mixed> $data   Data to save.
	 * @param array<string, mixed> $before Services stored so far.
	 * @return array<string, mixed>
	 */
	protected function stamp( array $data, array $before ): array {
		$old = $this->in_use( $before, true );
		foreach ( $this->in_use( (array) ( $data['services'] ?? array() ), true ) as $id => $category ) {
			if ( ( $old[ $id ] ?? '' ) !== $category ) {
				$data['services'][ $id ]['asked_at'] = time();
			}
		}
		return $data;
	}

	/**
	 * Time the newest reviewed service of each category came into use. A
	 * consent given earlier does not cover that service.
	 *
	 * @return array<string, int>
	 */
	public function asked_since(): array {
		$stored = $this->data()['services'];
		$since  = array();
		foreach ( $this->active() as $id => $service ) {
			$time     = (int) ( $stored[ $id ]['asked_at'] ?? 0 );
			$category = (string) $service['category'];
			if ( $time > 0 && empty( $service['is_new'] ) ) {
				$since[ $category ] = max( $time, $since[ $category ] ?? 0 );
			}
		}
		return $since;
	}

	/**
	 * Forgets cached data.
	 */
	public function flush(): void {
		$this->data = null;
	}

	/**
	 * Every service, ignored ones included.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		$services = array();
		foreach ( $this->data()['services'] as $id => $service ) {
			$services[ (string) $id ] = $this->complete( (string) $id, (array) $service );
		}
		return $services;
	}

	/**
	 * Services in use (not ignored).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function active(): array {
		$active = array_filter(
			$this->all(),
			static function ( $service ) {
				return 'ignored' !== $service['status'];
			}
		);

		/**
		 * Filters the services in use on the site.
		 *
		 * @param array<string, array<string, mixed>> $active Services by id.
		 */
		return (array) apply_filters( 'bwcc/services/active', $active );
	}

	/**
	 * One service.
	 *
	 * @param string $id Service id.
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array {
		$all = $this->all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Fills the keys a stored service may lack and resolves the category.
	 *
	 * @param string               $id      Service id.
	 * @param array<string, mixed> $service Stored service.
	 * @return array<string, mixed>
	 */
	public function complete( string $id, array $service ): array {
		if ( 'manual' !== ( $service['source'] ?? '' ) ) {
			// Built-in definitions are read at run time, so texts follow the current language and plugin updates.
			$base = bwcc()->get( 'signatures' )->service( $id );
			if ( null !== $base ) {
				$found              = (array) ( $service['cookies'] ?? array() );
				$service            = array_merge( $service, array_diff_key( $base, array_flip( array( 'id' ) ) ) );
				$service['cookies'] = self::merge_cookies( (array) $base['cookies'], $found );
			}
		}
		$service = array_merge(
			BuiltinSource::normalize( $id, $service ),
			array(
				'source'        => (string) ( $service['source'] ?? 'scan' ),
				'status'        => (string) ( $service['status'] ?? 'active' ),
				'user_category' => (string) ( $service['user_category'] ?? '' ),
				'first_seen'    => (int) ( $service['first_seen'] ?? 0 ),
				'last_seen'     => (int) ( $service['last_seen'] ?? 0 ),
				'pages'         => (array) ( $service['pages'] ?? array() ),
				'is_new'        => ! empty( $service['is_new'] ),
			)
		);
		if ( '' !== $service['user_category'] ) {
			$service['category'] = $service['user_category'];
			$service['unlock']   = array();
		}

		/**
		 * Filters the category of a service.
		 *
		 * @param string               $category Category id.
		 * @param array<string, mixed> $service  Service.
		 */
		$service['category'] = (string) apply_filters( 'bwcc/service/category', $service['category'], $service );
		return $service;
	}

	/**
	 * Adds a service or merges new findings into it.
	 *
	 * Administrator choices (category, status, texts of manual services)
	 * are kept.
	 *
	 * @param string               $id      Service id.
	 * @param array<string, mixed> $service Definition and findings.
	 * @param bool                 $persist Whether to save immediately.
	 */
	public function upsert( string $id, array $service, bool $persist = true ): void {
		$data     = $this->data();
		$existing = $data['services'][ $id ] ?? null;
		$now      = time();
		if ( null === $existing ) {
			$service['first_seen']      = $service['first_seen'] ?? $now;
			$service['last_seen']       = $now;
			$service['is_new']          = $service['is_new'] ?? true;
			$data['services'][ $id ] = $service;
		} else {
			$merged = array_merge( (array) $existing, $service );
			foreach ( array( 'user_category', 'status', 'first_seen' ) as $keep ) {
				if ( isset( $existing[ $keep ] ) ) {
					$merged[ $keep ] = $existing[ $keep ];
				}
			}
			if ( 'manual' === ( $existing['source'] ?? '' ) ) {
				$merged = array_merge( $merged, array_intersect_key( (array) $existing, array_flip( array( 'name', 'provider', 'description', 'privacy', 'country', 'source' ) ) ) );
			}
			$merged['cookies']       = self::merge_cookies( (array) ( $existing['cookies'] ?? array() ), (array) ( $service['cookies'] ?? array() ) );
			$merged['pages']         = array_slice( array_values( array_unique( array_merge( (array) ( $service['pages'] ?? array() ), (array) ( $existing['pages'] ?? array() ) ) ) ), 0, 5 );
			$merged['last_seen']     = $now;
			$merged['is_new']        = ! empty( $existing['is_new'] );
			$data['services'][ $id ] = $merged;
		}
		$this->data = $data;
		if ( $persist ) {
			$this->save( $data );
		}
	}

	/**
	 * Merges cookie lists by name, keeping the first description.
	 *
	 * @param array<int, mixed> $a Existing cookies.
	 * @param array<int, mixed> $b New cookies.
	 * @return array<int, array<string, string>>
	 */
	public static function merge_cookies( array $a, array $b ): array {
		$out = array();
		foreach ( array_merge( $a, $b ) as $cookie ) {
			$cookie = BuiltinSource::normalize( 'x', array( 'cookies' => array( $cookie ) ) )['cookies'][0] ?? null;
			if ( null === $cookie || '' === $cookie['name'] || isset( $out[ $cookie['name'] ] ) ) {
				continue;
			}
			$out[ $cookie['name'] ] = $cookie;
		}
		return array_values( $out );
	}

	/**
	 * Updates fields of a service chosen by the administrator.
	 *
	 * @param string               $id     Service id.
	 * @param array<string, mixed> $fields Fields: user_category, status, name, provider, description, privacy, country, hosts, cookies.
	 */
	public function update( string $id, array $fields ): bool {
		$data = $this->data();
		if ( ! isset( $data['services'][ $id ] ) ) {
			return false;
		}
		$allowed = array( 'user_category', 'status', 'name', 'provider', 'description', 'privacy', 'country', 'hosts', 'inline', 'cookies', 'is_new' );
		foreach ( array_intersect_key( $fields, array_flip( $allowed ) ) as $key => $value ) {
			$data['services'][ $id ][ $key ] = $value;
		}
		$this->save( $data );
		return true;
	}

	/**
	 * Removes a service.
	 *
	 * @param string $id Service id.
	 */
	public function delete( string $id ): bool {
		$data = $this->data();
		if ( ! isset( $data['services'][ $id ] ) ) {
			return false;
		}
		unset( $data['services'][ $id ] );
		$this->save( $data );
		return true;
	}

	/**
	 * Items that still need a category.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function unclassified(): array {
		return $this->data()['unclassified'];
	}

	/**
	 * Records an item that needs a category.
	 *
	 * @param string               $type    host, cookie or storage.
	 * @param string               $name    Host or cookie name.
	 * @param array<string, mixed> $details Sample URL, page and similar.
	 * @param bool                 $persist Whether to save immediately.
	 */
	public function add_unclassified( string $type, string $name, array $details = array(), bool $persist = true ): void {
		$data = $this->data();
		$key  = $type . ':' . $name;
		$now  = time();
		$item = $data['unclassified'][ $key ] ?? array(
			'type'       => $type,
			'name'       => $name,
			'first_seen' => $now,
			'samples'    => array(),
			'pages'      => array(),
		);

		$item['last_seen'] = $now;
		if ( ! empty( $details['sample'] ) ) {
			$item['samples'] = array_slice( array_values( array_unique( array_merge( array( (string) $details['sample'] ), (array) $item['samples'] ) ) ), 0, 3 );
		}
		if ( ! empty( $details['page'] ) ) {
			$item['pages'] = array_slice( array_values( array_unique( array_merge( array( (string) $details['page'] ), (array) $item['pages'] ) ) ), 0, 3 );
		}
		if ( isset( $details['third_party'] ) ) {
			$item['third_party'] = (bool) $details['third_party'];
		}
		$data['unclassified'][ $key ] = $item;
		$this->data                   = $data;
		if ( $persist ) {
			$this->save( $data );
		}
	}

	/**
	 * Assigns an unclassified item to a category, as part of a site service.
	 *
	 * Hosts become URL patterns and cookies become cookie entries of the
	 * service "other-{category}", unless a service id is given.
	 *
	 * @param string $key        Item key (type:name).
	 * @param string $category   Category id, or "ignore" to drop the item.
	 * @param string $service_id Optional service id to attach the item to.
	 */
	public function classify( string $key, string $category, string $service_id = '' ): bool {
		$data = $this->data();
		if ( ! isset( $data['unclassified'][ $key ] ) ) {
			return false;
		}
		$item = $data['unclassified'][ $key ];
		unset( $data['unclassified'][ $key ] );
		$this->data = $data;
		if ( 'ignore' === $category ) {
			$this->save( $data );
			return true;
		}
		$id = '' !== $service_id ? $service_id : 'other-' . $category;
		if ( ! isset( $data['services'][ $id ] ) ) {
			$labels                  = bwcc()->get( 'categories' )->labels();
			$data['services'][ $id ] = array(
				/* translators: %s: category name. */
				'name'          => sprintf( __( 'Other services: %s', 'beziworld-cookie-consent' ), $labels[ $category ] ?? $category ),
				'provider'      => __( 'Various', 'beziworld-cookie-consent' ),
				'category'      => $category,
				'user_category' => $category,
				'source'        => 'manual',
				'status'        => 'active',
				'first_seen'    => time(),
				'hosts'         => array(),
				'cookies'       => array(),
			);
		}
		$service = $data['services'][ $id ];
		if ( 'host' === $item['type'] || 'script' === $item['type'] ) {
			$service['hosts']   = array_values( array_unique( array_merge( (array) ( $service['hosts'] ?? array() ), array( (string) $item['name'] ) ) ) );
			$service['hosts']   = array_slice( $service['hosts'], 0, 200 );
			$service['pages']   = (array) ( $item['pages'] ?? array() );
			$service['country'] = (string) ( $service['country'] ?? '' );
		} elseif ( 'storage' === $item['type'] ) {
			$service['storage'] = array_values( array_unique( array_merge( (array) ( $service['storage'] ?? array() ), array( (string) $item['name'] ) ) ) );
		} else {
			$service['cookies'] = self::merge_cookies( (array) ( $service['cookies'] ?? array() ), array( array( (string) $item['name'], '', '' ) ) );
		}
		$data['services'][ $id ] = $service;
		$this->save( $data );
		return true;
	}

	/**
	 * Short hash of the services in each category, stored with the consent as
	 * a record of the list the visitor decided on.
	 *
	 * @return array<string, string>
	 */
	public function category_hashes(): array {
		$ids = array();
		foreach ( $this->active() as $id => $service ) {
			$ids[ (string) $service['category'] ][] = $id;
		}
		$hashes = array();
		foreach ( $ids as $category => $list ) {
			sort( $list );
			$hashes[ $category ] = substr( md5( implode( ',', $list ) ), 0, 6 );
		}
		return $hashes;
	}

	/**
	 * Number of new services and unclassified items.
	 */
	public function attention_count(): int {
		$new = array_filter(
			$this->all(),
			static function ( $service ) {
				return ! empty( $service['is_new'] ) && 'ignored' !== $service['status'];
			}
		);
		return count( $new ) + count( $this->unclassified() );
	}

	/**
	 * Marks every service as reviewed.
	 */
	public function mark_reviewed(): void {
		$data = $this->data();
		foreach ( $data['services'] as $id => $service ) {
			$data['services'][ $id ]['is_new'] = false;
		}
		$this->save( $data );
	}
}
