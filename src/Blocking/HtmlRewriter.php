<?php
/**
 * HTML rewriter that holds back content until consent.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Blocking;

use Beziworld\CookieConsent\Settings\Settings;
use Beziworld\CookieConsent\Support\Html;
use Beziworld\CookieConsent\Support\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites a page so that nothing optional runs or loads before consent.
 *
 * - <script>: the type becomes text/plain with data-bwcc-category; src,
 *   async, defer, module type and the inline body are kept, so the browser
 *   script restores them in the original order.
 * - <iframe>: replaced with a placeholder; the original iframe is kept in an
 *   inert <template>.
 * - <img> tracking pixels and avatars: src and srcset move to data attributes.
 * - <link>: stylesheets of blocked services wait; preconnect and preload hints
 *   to blocked hosts are disabled; Google Fonts stylesheets point to local
 *   copies when they exist.
 *
 * The output is the same for every visitor, so page caches keep working,
 * and rewriting an already rewritten page changes nothing. JSON-LD and other
 * non-script types, scripts of this plugin and necessary services are never
 * touched. Unclosed tags stop the rewriting and the rest is kept as it is.
 */
class HtmlRewriter {

	private const EXECUTABLE = array( '', 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript', 'application/x-javascript' );

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	protected $rules;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Counters of the last rewrite.
	 *
	 * @var array<string, int>
	 */
	protected $stats = array();

	/**
	 * Services held back by the last rewrite.
	 *
	 * @var string[]
	 */
	protected $held = array();

	/**
	 * Creates the rewriter.
	 *
	 * @param Rules    $rules    Rules.
	 * @param Settings $settings Settings.
	 */
	public function __construct( Rules $rules, Settings $settings ) {
		$this->rules    = $rules;
		$this->settings = $settings;
	}

	/**
	 * Counters of the last rewrite: scripts, iframes, images, links, fonts.
	 *
	 * @return array<string, int>
	 */
	public function stats(): array {
		return $this->stats;
	}

	/**
	 * Service ids held back by the last rewrite.
	 *
	 * @return string[]
	 */
	public function held(): array {
		return array_values( array_unique( $this->held ) );
	}

	/**
	 * Rewrites HTML.
	 *
	 * @param string $html        HTML document or fragment.
	 * @param string $head_markup Markup to insert right after <head>, unless already present.
	 */
	public function rewrite( string $html, string $head_markup = '' ): string {
		$this->stats = array(
			'scripts' => 0,
			'iframes' => 0,
			'images'  => 0,
			'links'   => 0,
			'fonts'   => 0,
		);
		$this->held  = array();

		if ( '' !== $head_markup && false === strpos( $html, 'id="bwcc-head"' ) ) {
			$html = (string) preg_replace( '/<head(\s[^>]*)?>/i', '$0' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $head_markup ), $html, 1 );
		}

		$out    = '';
		$offset = 0;
		$length = strlen( $html );
		// Closing tags are found in one lower-case copy; stripos() converts the rest of the page on every call before PHP 8.2.
		$lower = strtolower( $html );
		while ( $offset < $length ) {
			if ( ! preg_match( '/<(!--|script\b|iframe\b|img\b|link\b|style\b)/i', $html, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
				break;
			}
			$start = (int) $match[0][1];
			$name  = strtolower( $match[1][0] );
			$out  .= substr( $html, $offset, $start - $offset );

			if ( '!--' === $name ) {
				$end = strpos( $html, '-->', $start + 4 );
				if ( false === $end ) {
					$offset = $start;
					break;
				}
				$out   .= substr( $html, $start, $end + 3 - $start );
				$offset = $end + 3;
				continue;
			}

			$name_end = $start + 1 + strlen( $name );
			$tag_end  = Html::tag_end( $html, $name_end );
			if ( $tag_end < 0 ) {
				$offset = $start;
				break;
			}
			$tag_body = substr( $html, $name_end, $tag_end - $name_end );
			$tag      = substr( $html, $start, $tag_end + 1 - $start );

			if ( 'script' === $name || 'iframe' === $name || 'style' === $name ) {
				$close = strpos( $lower, '</' . $name, $tag_end + 1 );
				if ( false === $close ) {
					$offset = $start;
					break;
				}
				$close_end = strpos( $html, '>', $close );
				if ( false === $close_end ) {
					$offset = $start;
					break;
				}
				$content = substr( $html, $tag_end + 1, $close - $tag_end - 1 );
				$closing = substr( $html, $close, $close_end + 1 - $close );
				$whole   = $tag . $content . $closing;
				if ( 'script' === $name ) {
					$out .= $this->script( $tag_body, $content, $closing, $whole );
				} elseif ( 'iframe' === $name ) {
					$out .= $this->iframe( $tag_body, $whole );
				} else {
					$out .= $tag . $this->style( $content ) . $closing;
				}
				$offset = $close_end + 1;
				continue;
			}

			$out   .= 'img' === $name ? $this->img( $tag_body, $tag ) : $this->link( $tag_body, $tag );
			$offset = $tag_end + 1;
		}
		return $out . substr( $html, $offset );
	}

	/**
	 * Category decided for a tag, after the bwcc/blocking/category filter.
	 *
	 * @param array<string, mixed>|null  $rule       Matching rule.
	 * @param string                     $tag        Tag name.
	 * @param array<string, string|null> $attributes Attributes.
	 * @param string                     $content    Inline body.
	 * @return array<string, mixed>|null
	 */
	protected function decide( ?array $rule, string $tag, array $attributes, string $content = '' ): ?array {
		/**
		 * Filters the blocking decision for one tag.
		 *
		 * Return null to leave the tag alone, or a rule array with at least
		 * c (categories, space-separated) and id (service id).
		 *
		 * @param array<string, mixed>|null  $rule       Rule, or null when the tag is not blocked.
		 * @param string                     $tag        script, iframe, img or link.
		 * @param array<string, string|null> $attributes Tag attributes.
		 * @param string                     $content    Inline script body.
		 */
		$rule = apply_filters( 'bwcc/blocking/decision', $rule, $tag, $attributes, $content );
		return is_array( $rule ) && ! empty( $rule['c'] ) && 'necessary' !== $rule['c'] ? $rule : null;
	}

	/**
	 * Rewrites a script element.
	 *
	 * @param string $body    Attribute text.
	 * @param string $content Inline body.
	 * @param string $closing Closing tag.
	 * @param string $whole   The original element.
	 */
	protected function script( string $body, string $content, string $closing, string $whole ): string {
		$attributes = Html::attributes( $body );
		$id         = (string) ( $attributes['id'] ?? '' );
		if ( array_key_exists( 'data-bwcc-ignore', $attributes ) || 0 === strpos( $id, 'bwcc-' ) ) {
			return $whole;
		}
		$type = strtolower( trim( (string) ( $attributes['type'] ?? '' ) ) );
		if ( ! in_array( $type, self::EXECUTABLE, true ) ) {
			return $whole;
		}
		$src = (string) ( $attributes['src'] ?? '' );
		if ( isset( $attributes['data-bwcc-category'] ) ) {
			$rule = array(
				'id' => (string) ( $attributes['data-bwcc-service'] ?? 'manual' ),
				'c'  => sanitize_text_field( (string) $attributes['data-bwcc-category'] ),
			);
		} else {
			$rule = '' !== $src ? $this->rules->for_url( $src ) : $this->rules->for_inline( $content );
		}
		$rule = $this->decide( $rule, 'script', $attributes, $content );
		if ( null === $rule ) {
			return $whole;
		}

		$new = array();
		foreach ( $attributes as $name => $value ) {
			if ( 'type' === $name ) {
				continue;
			}
			$new[ $name ] = $value;
		}
		$new = array_merge(
			array( 'type' => 'text/plain' ),
			$new,
			array(
				'data-bwcc-category' => (string) $rule['c'],
				'data-bwcc-service'  => (string) $rule['id'],
			)
		);
		if ( '' !== $type ) {
			$new['data-bwcc-type'] = $type;
		}
		++$this->stats['scripts'];
		$this->held[] = (string) $rule['id'];
		return Html::start_tag( 'script', $new ) . $content . $closing;
	}

	/**
	 * Rewrites an iframe into a placeholder.
	 *
	 * @param string $body  Attribute text.
	 * @param string $whole The original element.
	 */
	protected function iframe( string $body, string $whole ): string {
		$attributes = Html::attributes( $body );
		if ( array_key_exists( 'data-bwcc-held', $attributes ) || array_key_exists( 'data-bwcc-ignore', $attributes ) ) {
			return $whole;
		}
		$src = (string) ( $attributes['src'] ?? ( $attributes['data-src'] ?? ( $attributes['data-lazy-src'] ?? '' ) ) );
		if ( '' === $src || isset( $attributes['srcdoc'] ) ) {
			return $whole;
		}
		$rule = isset( $attributes['data-bwcc-category'] )
			? array(
				'id' => (string) ( $attributes['data-bwcc-service'] ?? 'manual' ),
				'c'  => sanitize_text_field( (string) $attributes['data-bwcc-category'] ),
				'e'  => 'generic',
			)
			: $this->rules->for_url( $src );
		$rule = $this->decide( $rule, 'iframe', $attributes );
		if ( null === $rule ) {
			return $whole;
		}
		$held   = (string) preg_replace( '/^<iframe\b/i', '<iframe data-bwcc-held="1"', $whole, 1 );
		$markup = Placeholders::render( $rule, $attributes, $src, $held );
		++$this->stats['iframes'];
		$this->held[] = (string) $rule['id'];
		return $markup;
	}

	/**
	 * Rewrites a tracking pixel or an avatar image.
	 *
	 * @param string $body Attribute text.
	 * @param string $tag  The original tag.
	 */
	protected function img( string $body, string $tag ): string {
		$attributes = Html::attributes( $body );
		$src        = (string) ( $attributes['src'] ?? '' );
		if ( '' === $src || array_key_exists( 'data-bwcc-src', $attributes ) || array_key_exists( 'data-bwcc-ignore', $attributes ) ) {
			return $tag;
		}
		$rule = $this->decide( $this->rules->for_url( $src ), 'img', $attributes );
		if ( null === $rule ) {
			return $tag;
		}
		$new = array();
		foreach ( $attributes as $name => $value ) {
			if ( 'src' === $name ) {
				$new['src']           = 'gravatar' === $rule['id'] ? esc_url( BWCC_URL . 'assets/img/avatar.svg' ) : 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
				$new['data-bwcc-src'] = $value;
				continue;
			}
			if ( 'srcset' === $name ) {
				$new['data-bwcc-srcset'] = $value;
				continue;
			}
			$new[ $name ] = $value;
		}
		$new['data-bwcc-category'] = (string) $rule['c'];
		$new['data-bwcc-service']  = (string) $rule['id'];
		++$this->stats['images'];
		$this->held[] = (string) $rule['id'];
		return Html::start_tag( 'img', $new );
	}

	/**
	 * Rewrites a link element.
	 *
	 * @param string $body Attribute text.
	 * @param string $tag  The original tag.
	 */
	protected function link( string $body, string $tag ): string {
		$attributes = Html::attributes( $body );
		$href       = (string) ( $attributes['href'] ?? '' );
		$rel        = strtolower( (string) ( $attributes['rel'] ?? '' ) );
		if ( '' === $href || array_key_exists( 'data-bwcc-ignore', $attributes ) || array_key_exists( 'data-bwcc-rel', $attributes ) ) {
			return $tag;
		}
		$fonts = $this->settings->get( 'local_fonts' ) ? bwcc()->get( 'fonts' ) : null;
		if ( $fonts && false !== strpos( $href, 'fonts.googleapis.com' ) ) {
			$local = $fonts->local_url( html_entity_decode( $href, ENT_QUOTES ) );
			if ( '' !== $local && false !== strpos( $rel, 'stylesheet' ) ) {
				$attributes['href']              = esc_url( $local );
				$attributes['data-bwcc-fonts'] = 'local';
				++$this->stats['fonts'];
				return Html::start_tag( 'link', $attributes );
			}
			if ( '' === $local && false !== strpos( $rel, 'stylesheet' ) ) {
				$fonts->queue( html_entity_decode( $href, ENT_QUOTES ) );
			}
		}
		$hint = (bool) preg_match( '/\b(preconnect|dns-prefetch|preload|prefetch|modulepreload)\b/', $rel );
		if ( $hint && $fonts && $fonts->has_any() && ( false !== strpos( $href, 'fonts.gstatic.com' ) || false !== strpos( $href, 'fonts.googleapis.com' ) ) ) {
			return $this->disable_link( $attributes, array( 'id' => 'google-fonts' ) );
		}
		if ( ! $hint && false === strpos( $rel, 'stylesheet' ) ) {
			return $tag;
		}
		if ( $hint ) {
			$rule = $this->decide( $this->rules->for_hint( $href ), 'link', $attributes );
			return null === $rule ? $tag : $this->disable_link( $attributes, $rule );
		}
		$rule = $this->decide( $this->rules->for_url( $href ), 'link', $attributes );
		if ( null === $rule ) {
			return $tag;
		}
		$new = array();
		foreach ( $attributes as $name => $value ) {
			if ( 'href' === $name ) {
				$new['data-bwcc-href'] = $value;
				continue;
			}
			if ( 'rel' === $name ) {
				$new['rel']           = 'bwcc-blocked';
				$new['data-bwcc-rel'] = $value;
				continue;
			}
			$new[ $name ] = $value;
		}
		$new['data-bwcc-category'] = (string) $rule['c'];
		$new['data-bwcc-service']  = (string) $rule['id'];
		++$this->stats['links'];
		$this->held[] = (string) $rule['id'];
		return Html::start_tag( 'link', $new );
	}

	/**
	 * Disables a resource hint so the browser does not connect to the host.
	 *
	 * @param array<string, string|null> $attributes Attributes.
	 * @param array<string, mixed>       $rule       Rule.
	 */
	protected function disable_link( array $attributes, array $rule ): string {
		$attributes['data-bwcc-rel'] = (string) ( $attributes['rel'] ?? '' );
		$attributes['rel']           = 'bwcc-blocked';
		$attributes['data-bwcc-service'] = (string) $rule['id'];
		++$this->stats['links'];
		return Html::start_tag( 'link', $attributes );
	}

	/**
	 * Points @import rules of Google Fonts in inline styles to local copies.
	 *
	 * @param string $css Style body.
	 */
	protected function style( string $css ): string {
		if ( false === strpos( $css, 'fonts.googleapis.com' ) || ! $this->settings->get( 'local_fonts' ) ) {
			return $css;
		}
		$fonts = bwcc()->get( 'fonts' );
		return (string) preg_replace_callback(
			'#https?://fonts\.googleapis\.com/css2?\?[^\'")\s]+#i',
			function ( $match ) use ( $fonts ) {
				$local = $fonts->local_url( html_entity_decode( $match[0], ENT_QUOTES ) );
				if ( '' === $local ) {
					$fonts->queue( html_entity_decode( $match[0], ENT_QUOTES ) );
					return $match[0];
				}
				++$this->stats['fonts'];
				return esc_url_raw( $local );
			},
			$css
		);
	}

	/**
	 * Renders a placeholder template; kept here for add-ons that subclass the rewriter.
	 *
	 * @param string               $name Template name.
	 * @param array<string, mixed> $args Template variables.
	 */
	protected function template( string $name, array $args ): string {
		return Templates::capture( $name, $args );
	}
}
