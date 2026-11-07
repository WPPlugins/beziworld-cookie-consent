<?php
/**
 * MaxMind DB reader in plain PHP.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Geo;

defined( 'ABSPATH' ) || exit;

/**
 * Reads MaxMind DB files (GeoLite2, GeoIP2, IP2Location MMDB) without any
 * extension or library.
 *
 * Implements the MaxMind DB File Format Specification 2.0: the binary search
 * tree with 24, 28 and 32 bit records and the data section decoder. The file
 * is read with random access, so only a few hundred bytes are read per lookup.
 *
 * @see https://maxmind.github.io/MaxMind-DB/
 */
class MmdbReader {

	private const METADATA_MARKER = "\xAB\xCD\xEFMaxMind.com";

	/**
	 * File handle.
	 *
	 * @var resource
	 */
	protected $handle;

	/**
	 * File size.
	 *
	 * @var int
	 */
	protected $size;

	/**
	 * Metadata map.
	 *
	 * @var array<string, mixed>
	 */
	protected $metadata = array();

	/**
	 * Node count.
	 *
	 * @var int
	 */
	protected $node_count = 0;

	/**
	 * Record size in bits.
	 *
	 * @var int
	 */
	protected $record_size = 0;

	/**
	 * Node size in bytes.
	 *
	 * @var int
	 */
	protected $node_bytes = 0;

	/**
	 * Start of the data section.
	 *
	 * @var int
	 */
	protected $data_start = 0;

	/**
	 * Node where the IPv4 subtree starts in an IPv6 tree.
	 *
	 * @var int|null
	 */
	protected $ipv4_start = null;

	/**
	 * Opens a database file.
	 *
	 * @param string $file Absolute path.
	 * @throws \RuntimeException When the file is not a valid database.
	 */
	public function __construct( string $file ) {
		if ( ! is_readable( $file ) ) {
			throw new \RuntimeException( 'The database file is not readable.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Random access to a binary database needs a file handle; WP_Filesystem has no seek.
		$handle = fopen( $file, 'rb' );
		if ( false === $handle ) {
			throw new \RuntimeException( 'The database file cannot be opened.' );
		}
		$this->handle = $handle;
		$this->size   = (int) filesize( $file );

		$tail_length = min( $this->size, 128 * 1024 );
		$tail        = $this->read( $this->size - $tail_length, $tail_length );
		$position    = strrpos( $tail, self::METADATA_MARKER );
		if ( false === $position ) {
			throw new \RuntimeException( 'The file is not a MaxMind DB database.' );
		}
		$metadata_start   = $this->size - $tail_length + $position + strlen( self::METADATA_MARKER );
		list( $metadata ) = $this->decode( $metadata_start, $metadata_start );
		if ( ! is_array( $metadata ) || empty( $metadata['node_count'] ) || empty( $metadata['record_size'] ) ) {
			throw new \RuntimeException( 'The database metadata is invalid.' );
		}
		$this->metadata    = $metadata;
		$this->node_count  = (int) $metadata['node_count'];
		$this->record_size = (int) $metadata['record_size'];
		if ( ! in_array( $this->record_size, array( 24, 28, 32 ), true ) ) {
			throw new \RuntimeException( 'Unsupported record size.' );
		}
		$this->node_bytes = (int) ( $this->record_size * 2 / 8 );
		$this->data_start = $this->node_count * $this->node_bytes + 16;
	}

	/**
	 * Closes the file.
	 */
	public function __destruct() {
		if ( is_resource( $this->handle ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the handle opened above.
			fclose( $this->handle );
		}
	}

	/**
	 * Database metadata.
	 *
	 * @return array<string, mixed>
	 */
	public function metadata(): array {
		return $this->metadata;
	}

	/**
	 * Record for an IP address.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 * @return mixed Decoded record or null when the address is not in the database.
	 */
	public function get( string $ip ) {
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.
		if ( false === $packed ) {
			return null;
		}
		$bit_count  = strlen( $packed ) * 8;
		$ip_version = (int) ( $this->metadata['ip_version'] ?? 6 );
		if ( 4 === $ip_version && 128 === $bit_count ) {
			return null;
		}
		$node = ( 32 === $bit_count && 6 === $ip_version ) ? $this->ipv4_start() : 0;
		for ( $i = 0; $i < $bit_count && $node < $this->node_count; $i++ ) {
			$byte = ord( $packed[ $i >> 3 ] );
			$bit  = 1 & ( $byte >> ( 7 - ( $i % 8 ) ) );
			$node = $this->record( $node, $bit );
		}
		if ( $node <= $this->node_count ) {
			return null;
		}
		$offset        = $this->data_start + ( $node - $this->node_count - 16 );
		list( $value ) = $this->decode( $offset, $this->data_start );
		return $value;
	}

	/**
	 * Node where IPv4 lookups start in an IPv6 tree.
	 */
	protected function ipv4_start(): int {
		if ( null === $this->ipv4_start ) {
			$node = 0;
			for ( $i = 0; $i < 96 && $node < $this->node_count; $i++ ) {
				$node = $this->record( $node, 0 );
			}
			$this->ipv4_start = $node;
		}
		return $this->ipv4_start;
	}

	/**
	 * Left (0) or right (1) record of a node.
	 *
	 * @param int $node  Node number.
	 * @param int $index 0 or 1.
	 */
	protected function record( int $node, int $index ): int {
		$bytes = $this->read( $node * $this->node_bytes, $this->node_bytes );
		switch ( $this->record_size ) {
			case 24:
				$part = substr( $bytes, $index * 3, 3 );
				return self::uint( $part );
			case 28:
				if ( 0 === $index ) {
					$middle = ( ord( $bytes[3] ) & 0xF0 ) >> 4;
					return ( $middle << 24 ) | self::uint( substr( $bytes, 0, 3 ) );
				}
				$middle = ord( $bytes[3] ) & 0x0F;
				return ( $middle << 24 ) | self::uint( substr( $bytes, 4, 3 ) );
			default:
				return self::uint( substr( $bytes, $index * 4, 4 ) );
		}
	}

	/**
	 * Decodes one value of the data section.
	 *
	 * @param int $offset       Absolute offset of the control byte.
	 * @param int $pointer_base Absolute offset pointers are relative to.
	 * @return array{0: mixed, 1: int} Value and the offset after it.
	 * @throws \RuntimeException On unknown types.
	 */
	protected function decode( int $offset, int $pointer_base ): array {
		$ctrl = ord( $this->read( $offset, 1 ) );
		++$offset;
		$type = $ctrl >> 5;

		if ( 1 === $type ) {
			$size_bits = ( $ctrl >> 3 ) & 0x3;
			$value     = $ctrl & 0x7;
			$length    = $size_bits + 1;
			$bytes     = $this->read( $offset, $length );
			$offset   += $length;
			switch ( $size_bits ) {
				case 0:
					$pointer = ( $value << 8 ) | ord( $bytes[0] );
					break;
				case 1:
					$pointer = ( ( $value << 16 ) | self::uint( $bytes ) ) + 2048;
					break;
				case 2:
					$pointer = ( ( $value << 24 ) | self::uint( $bytes ) ) + 526336;
					break;
				default:
					$pointer = self::uint( $bytes );
			}
			list( $resolved ) = $this->decode( $pointer_base + $pointer, $pointer_base );
			return array( $resolved, $offset );
		}

		if ( 0 === $type ) {
			$type = 7 + ord( $this->read( $offset, 1 ) );
			++$offset;
		}

		$size = $ctrl & 0x1F;
		if ( $size >= 29 ) {
			$extra   = $size - 28;
			$bytes   = $this->read( $offset, $extra );
			$offset += $extra;
			if ( 29 === $size ) {
				$size = 29 + ord( $bytes[0] );
			} elseif ( 30 === $size ) {
				$size = 285 + self::uint( $bytes );
			} else {
				$size = 65821 + self::uint( $bytes );
			}
		}

		switch ( $type ) {
			case 2: // UTF-8 string.
			case 4: // Bytes.
				return array( 0 === $size ? '' : $this->read( $offset, $size ), $offset + $size );
			case 3: // Double.
				$value = unpack( 'E', $this->read( $offset, 8 ) );
				return array( (float) $value[1], $offset + 8 );
			case 15: // Float.
				$value = unpack( 'G', $this->read( $offset, 4 ) );
				return array( (float) $value[1], $offset + 4 );
			case 5: // Unsigned 16 bit.
			case 6: // Unsigned 32 bit.
			case 9: // Unsigned 64 bit.
			case 10: // Unsigned 128 bit.
				return array( 0 === $size ? 0 : self::uint( $this->read( $offset, $size ) ), $offset + $size );
			case 8: // Signed 32 bit.
				$value = 0 === $size ? 0 : self::uint( $this->read( $offset, $size ) );
				if ( 4 === $size && $value >= 0x80000000 ) {
					$value -= 0x100000000;
				}
				return array( $value, $offset + $size );
			case 7: // Map.
				$map = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $key, $offset )   = $this->decode( $offset, $pointer_base );
					list( $value, $offset ) = $this->decode( $offset, $pointer_base );
					$map[ (string) $key ]   = $value;
				}
				return array( $map, $offset );
			case 11: // Array.
				$list = array();
				for ( $i = 0; $i < $size; $i++ ) {
					list( $value, $offset ) = $this->decode( $offset, $pointer_base );
					$list[]                 = $value;
				}
				return array( $list, $offset );
			case 14: // Boolean.
				return array( 0 !== $size, $offset );
			case 12: // Data cache container.
			case 13: // End marker.
				return array( null, $offset );
		}
		throw new \RuntimeException( 'Unknown data type in the database.' );
	}

	/**
	 * Unsigned big-endian integer from bytes; values above PHP_INT_MAX are clamped.
	 *
	 * @param string $bytes Bytes.
	 */
	protected static function uint( string $bytes ): int {
		$value  = 0;
		$length = strlen( $bytes );
		for ( $i = 0; $i < $length; $i++ ) {
			if ( $value > ( PHP_INT_MAX >> 8 ) ) {
				return PHP_INT_MAX;
			}
			$value = ( $value << 8 ) | ord( $bytes[ $i ] );
		}
		return $value;
	}

	/**
	 * Reads bytes at an offset.
	 *
	 * @param int $offset Offset.
	 * @param int $length Length.
	 * @throws \RuntimeException When the file is shorter than expected.
	 */
	protected function read( int $offset, int $length ): string {
		if ( $length <= 0 ) {
			return '';
		}
		if ( $offset < 0 || $offset + $length > $this->size ) {
			throw new \RuntimeException( 'Read outside of the database file.' );
		}
		fseek( $this->handle, $offset );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary random access, see the constructor.
		$data = fread( $this->handle, $length );
		if ( false === $data || strlen( $data ) !== $length ) {
			throw new \RuntimeException( 'Unexpected end of the database file.' );
		}
		return $data;
	}
}
