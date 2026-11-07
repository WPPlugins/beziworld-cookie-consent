<?php
/**
 * Resource extraction from HTML.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Scanner;

use Beziworld\CookieConsent\Support\Html;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the resources a page loads: scripts (external and inline), iframes,
 * images, stylesheets and resource hints, and @import rules of inline styles.
 */
class HtmlParser {

	/**
	 * Resources of a page.
	 *
	 * @param string $html HTML.
	 * @return array{scripts: string[], inline: string[], iframes: string[], images: string[], links: array<int, array{rel: string, href: string, held: bool}>, imports: string[]}
	 */
	public static function parse( string $html ): array {
		$out    = array(
			'scripts' => array(),
			'inline'  => array(),
			'iframes' => array(),
			'images'  => array(),
			'links'   => array(),
			'imports' => array(),
		);
		$offset = 0;
		$length = strlen( $html );
		while ( $offset < $length && preg_match( '/<(!--|script\b|iframe\b|img\b|link\b|style\b|source\b)/i', $html, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start = (int) $match[0][1];
			$name  = strtolower( $match[1][0] );
			if ( '!--' === $name ) {
				$end    = strpos( $html, '-->', $start + 4 );
				$offset = false === $end ? $length : $end + 3;
				continue;
			}
			$name_end = $start + 1 + strlen( $name );
			$tag_end  = Html::tag_end( $html, $name_end );
			if ( $tag_end < 0 ) {
				break;
			}
			$attributes = Html::attributes( substr( $html, $name_end, $tag_end - $name_end ) );
			$offset     = $tag_end + 1;
			$content    = '';
			if ( in_array( $name, array( 'script', 'style', 'iframe' ), true ) ) {
				$close = stripos( $html, '</' . $name, $offset );
				if ( false === $close ) {
					break;
				}
				$content = substr( $html, $offset, $close - $offset );
				$offset  = $close;
			}
			$src = html_entity_decode( (string) ( $attributes['src'] ?? ( $attributes['data-bwcc-src'] ?? '' ) ), ENT_QUOTES );
			switch ( $name ) {
				case 'script':
					$type = strtolower( (string) ( $attributes['type'] ?? '' ) );
					if ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'application/javascript', 'module', 'text/plain' ), true ) ) {
						break;
					}
					if ( '' !== $src ) {
						$out['scripts'][] = $src;
					} elseif ( '' !== trim( $content ) ) {
						$out['inline'][] = substr( $content, 0, 20000 );
					}
					break;
				case 'iframe':
					$frame = '' !== $src ? $src : html_entity_decode( (string) ( $attributes['data-src'] ?? '' ), ENT_QUOTES );
					if ( '' !== $frame ) {
						$out['iframes'][] = $frame;
					}
					break;
				case 'img':
				case 'source':
					if ( '' !== $src ) {
						$out['images'][] = $src;
					}
					break;
				case 'link':
					$href = html_entity_decode( (string) ( $attributes['href'] ?? ( $attributes['data-bwcc-href'] ?? '' ) ), ENT_QUOTES );
					if ( '' !== $href ) {
						$out['links'][] = array(
							'rel'  => strtolower( (string) ( $attributes['data-bwcc-rel'] ?? ( $attributes['rel'] ?? '' ) ) ),
							'href' => $href,
							'held' => array_key_exists( 'data-bwcc-rel', $attributes ),
						);
					}
					break;
				case 'style':
					if ( preg_match_all( '#@import\s+(?:url\()?\s*[\'"]?([^\'")\s;]+)#i', $content, $imports ) ) {
						foreach ( $imports[1] as $import ) {
							$out['imports'][] = $import;
						}
					}
					break;
			}
		}
		return $out;
	}
}
