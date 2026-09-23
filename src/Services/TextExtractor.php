<?php
/**
 * Post text extraction.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a PostContext from raw content without running the_content filters.
 */
class TextExtractor {

	/**
	 * Link indexer.
	 *
	 * @var LinkIndexer
	 */
	private $links;

	/**
	 * Constructor.
	 *
	 * @param LinkIndexer $links Links.
	 */
	public function __construct( LinkIndexer $links ) {
		$this->links = $links;
	}

	/**
	 * Build.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function build( \WP_Post $post ): PostContext {
		$ctx  = new PostContext( $post );
		$html = (string) $post->post_content;
		if ( preg_match( '/\[et_pb_/', $html ) ) {
			$html = self::divi_to_html( $html );
		}
		$builder = Builders::html( $post->ID );
		if ( '' !== $builder ) {
			$html .= "\n" . $builder;
		}
		$html = (string) apply_filters( 'stalemender_post_html', $html, $post );

		$ctx->text       = self::plain_text( $html );
		$ctx->word_count = self::word_count( $ctx->text );
		$this->parse_dom( $html, $ctx );
		$ctx->has_featured     = (bool) get_post_thumbnail_id( $post );
		$ctx->meta_description = SeoPlugins::meta_description( $post );
		$ctx->ignored_mentions = array_values( array_filter( (array) get_post_meta( $post->ID, '_stalemender_ignored_mentions', true ) ) );
		return $ctx;
	}

	/**
	 * Plain text from HTML/blocks/shortcodes.
	 *
	 * @param string $html HTML.
	 */
	public static function plain_text( string $html ): string {
		$text = preg_replace( '/<!--\s*\/?wp:[^>]*-->/', ' ', $html );
		$text = preg_replace( '/<(script|style|noscript|svg)\b[^>]*>.*?<\/\1>/is', ' ', (string) $text );
		$text = preg_replace( '/\[\/?[a-zA-Z0-9_-]+(?:\s[^\]]*)?\]/', ' ', (string) $text );
		$text = preg_replace( '/<\/(p|div|h[1-6]|li|br|tr|td|th|blockquote|figcaption)>/i', "$0\n", (string) $text );
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[ \t\x{00A0}]+/u', ' ', $text );
		return trim( (string) preg_replace( '/\n\s*\n+/', "\n", (string) $text ) );
	}

	/**
	 * Unicode-aware word count.
	 *
	 * @param string $text Text.
	 */
	public static function word_count( string $text ): int {
		if ( '' === trim( $text ) ) {
			return 0;
		}
		// CJK: count characters as words roughly (1 per 2 chars) since there are no spaces.
		$cjk   = preg_match_all( '/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}\x{AC00}-\x{D7AF}]/u', $text );
		$words = preg_split( '/\s+/u', trim( (string) preg_replace( '/[\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}\x{AC00}-\x{D7AF}]/u', ' ', $text ) ) );
		$words = array_filter(
			(array) $words,
			static function ( $w ) {
				return '' !== $w && preg_match( '/[\p{L}\p{N}]/u', $w );
			}
		);
		return count( $words ) + (int) ceil( $cjk / 2 );
	}

	/**
	 * Headings, images and links via DOMDocument.
	 *
	 * @param string      $html HTML.
	 * @param PostContext $ctx Context.
	 */
	private function parse_dom( string $html, PostContext $ctx ): void {
		if ( '' === trim( $html ) || ! class_exists( '\DOMDocument' ) ) {
			return;
		}
		$prev = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		foreach ( array( 'h1', 'h2', 'h3', 'h4' ) as $tag ) {
			foreach ( $dom->getElementsByTagName( $tag ) as $el ) {
				$text = trim( preg_replace( '/\s+/u', ' ', (string) $el->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( '' === $text ) {
					continue;
				}
				$ctx->headings[] = $text;
				if ( 'h1' === $tag ) {
					$ctx->h1s[] = $text;
				} elseif ( 'h2' === $tag ) {
					++$ctx->h2_count;
				}
			}
		}
		$ctx->image_count = $dom->getElementsByTagName( 'img' )->length + $dom->getElementsByTagName( 'picture' )->length + $dom->getElementsByTagName( 'figure' )->length - $this->figures_with_img( $dom );
		$ctx->image_count = max( 0, $ctx->image_count );
		$seen_external    = array();
		foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
			$href = trim( (string) $a->getAttribute( 'href' ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript):/i', $href ) ) {
				continue;
			}
			$target = $this->links->resolve( $href );
			if ( $target > 0 ) {
				if ( $target !== $ctx->post->ID && ! isset( $ctx->internal_links[ $target ] ) ) {
					$ctx->internal_links[ $target ] = trim( (string) $a->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				}
			} elseif ( $this->links->is_external( $href ) && ! isset( $seen_external[ $href ] ) ) {
				$seen_external[ $href ] = true;
				$ctx->external_links[]  = $href;
			}
		}
	}

	/**
	 * Count figures that already contain an img (avoid double counting).
	 *
	 * @param \DOMDocument $dom DOM.
	 */
	private function figures_with_img( \DOMDocument $dom ): int {
		$n = 0;
		foreach ( $dom->getElementsByTagName( 'figure' ) as $fig ) {
			if ( $fig->getElementsByTagName( 'img' )->length > 0 ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Turn Divi shortcodes into basic HTML.
	 *
	 * @param string $content Content.
	 */
	public static function divi_to_html( string $content ): string {
		$out = preg_replace_callback(
			'/\[et_pb_[a-z_]+\b([^\]]*)\]/',
			static function ( $m ) {
				$html = '';
				if ( preg_match( '/\btitle="([^"]*)"/', $m[1], $t ) ) {
					$html .= '<h2>' . $t[1] . '</h2>';
				}
				if ( preg_match( '/\b(?:src|image|background_image)="([^"]*)"/', $m[1], $s ) ) {
					$html .= '<img src="' . $s[1] . '">';
				}
				if ( preg_match( '/\b(?:button_url|url|link_url)="([^"]*)"/', $m[1], $u ) ) {
					$html .= '<a href="' . $u[1] . '"></a>';
				}
				return $html;
			},
			$content
		);
		return (string) preg_replace( '/\[\/et_pb_[a-z_]+\]/', '', (string) $out );
	}
}
