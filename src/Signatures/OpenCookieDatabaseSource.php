<?php
/**
 * Open Cookie Database lookups.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Signatures;

defined( 'ABSPATH' ) || exit;

/**
 * Cookie descriptions from the Open Cookie Database (Apache License 2.0),
 * bundled in data/open-cookie-database.php. Loaded only in the admin, the
 * scanner and WP-CLI, never on the front end. The data is read from the
 * plugin folder only; nothing is downloaded.
 */
class OpenCookieDatabaseSource implements SignatureSourceInterface {

	/**
	 * Exact names => row.
	 *
	 * @var array<string, array<int, string>>|null
	 */
	protected $exact = null;

	/**
	 * Prefix rows, longest first.
	 *
	 * @var array<int, array<int, string>>
	 */
	protected $prefixes = array();

	/**
	 * Privacy policy addresses referenced by the rows.
	 *
	 * @var array<int, string>
	 */
	protected $privacy = array();

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'ocd';
	}

	/**
	 * {@inheritDoc}
	 */
	public function services(): array {
		return array();
	}

	/**
	 * Loads the data file once.
	 */
	protected function load(): void {
		if ( null !== $this->exact ) {
			return;
		}
		$this->exact   = array();
		$data          = include BWCC_DIR . 'data/open-cookie-database.php';
		$data          = is_array( $data ) ? $data : array();
		$this->privacy = isset( $data['privacy'] ) && is_array( $data['privacy'] ) ? array_values( $data['privacy'] ) : array();
		$rows          = isset( $data['cookies'] ) && is_array( $data['cookies'] ) ? $data['cookies'] : array();
		foreach ( $rows as $row ) {
			if ( '1' === (string) $row[1] ) {
				$this->prefixes[] = $row;
			} elseif ( ! isset( $this->exact[ $row[0] ] ) ) {
				$this->exact[ $row[0] ] = $row;
			}
		}
		usort(
			$this->prefixes,
			static function ( $a, $b ) {
				return strlen( $b[0] ) - strlen( $a[0] );
			}
		);
	}

	/**
	 * Number of entries.
	 */
	public function count(): int {
		$this->load();
		return count( (array) $this->exact ) + count( $this->prefixes );
	}

	/**
	 * {@inheritDoc}
	 */
	public function cookie( string $name ): ?array {
		$this->load();
		$row = $this->exact[ $name ] ?? null;
		if ( null === $row ) {
			foreach ( $this->prefixes as $candidate ) {
				if ( '' !== $candidate[0] && 0 === strpos( $name, $candidate[0] ) ) {
					$row = $candidate;
					break;
				}
			}
		}
		if ( null === $row ) {
			return null;
		}
		return array(
			'service'  => '',
			'name'     => (string) $row[0] . ( '1' === (string) $row[1] ? '*' : '' ),
			'platform' => (string) $row[2],
			'category' => (string) $row[3],
			'provider' => '' !== (string) $row[6] ? (string) $row[6] : (string) $row[2],
			'purpose'  => (string) $row[4],
			'duration' => (string) $row[5],
			'privacy'  => (string) ( $this->privacy[ (int) $row[7] ] ?? '' ),
			'source'   => 'ocd',
		);
	}
}
