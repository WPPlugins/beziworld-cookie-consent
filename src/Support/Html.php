<?php
/**
 * Tolerant HTML tag helpers.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Parses and builds start tags without a DOM, so broken markup and very
 * large pages are handled in linear time and left intact where they are not
 * changed.
 */
class Html {

	/**
	 * Position of the ">" that ends a start tag, honouring quoted values.
	 *
	 * @param string $html   HTML.
	 * @param int    $offset Offset just after the tag name.
	 * @return int Position of ">", or -1 when the tag is not closed.
	 */
	public static function tag_end( string $html, int $offset ): int {
		$length = strlen( $html );
		$quote  = '';
		for ( $i = $offset; $i < $length; $i++ ) {
			$char = $html[ $i ];
			if ( '' !== $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $char || "'" === $char ) {
				// A quote only opens a value right after "=", optionally followed by spaces.
				$j = $i - 1;
				while ( $j >= $offset && ctype_space( $html[ $j ] ) ) {
					--$j;
				}
				if ( $j >= $offset && '=' === $html[ $j ] ) {
					$quote = $char;
				}
				continue;
			}
			if ( '>' === $char ) {
				return $i;
			}
		}
		return -1;
	}

	/**
	 * Attributes of a start tag body (the text between the tag name and ">").
	 *
	 * Names are lower-cased; values keep their entities; boolean attributes
	 * have a null value. The order of the source is kept.
	 *
	 * @param string $body Attribute text.
	 * @return array<string, string|null>
	 */
	public static function attributes( string $body ): array {
		$attributes = array();
		$body       = rtrim( $body, " \t\n\r\0\x0B/" );
		if ( '' === trim( $body ) ) {
			return $attributes;
		}
		preg_match_all( '/([^\s=\/"\'>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $body, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$name = strtolower( $match[1] );
			if ( isset( $attributes[ $name ] ) ) {
				continue;
			}
			if ( isset( $match[4] ) && '' !== $match[4] ) {
				$attributes[ $name ] = $match[4];
			} elseif ( isset( $match[3] ) && '' !== $match[3] ) {
				$attributes[ $name ] = $match[3];
			} elseif ( isset( $match[2] ) && ( '' !== $match[2] || false !== strpos( $match[0], '=' ) ) ) {
				$attributes[ $name ] = $match[2];
			} elseif ( false !== strpos( $match[0], '=' ) ) {
				$attributes[ $name ] = '';
			} else {
				$attributes[ $name ] = null;
			}
		}
		return $attributes;
	}

	/**
	 * Builds a start tag.
	 *
	 * @param string                     $name       Tag name.
	 * @param array<string, string|null> $attributes Attributes; values are written as they are, only double quotes are encoded.
	 */
	public static function start_tag( string $name, array $attributes ): string {
		$out = '<' . $name;
		foreach ( $attributes as $key => $value ) {
			$out .= ' ' . $key;
			if ( null !== $value ) {
				$out .= '="' . str_replace( '"', '&quot;', (string) $value ) . '"';
			}
		}
		return $out . '>';
	}
}
