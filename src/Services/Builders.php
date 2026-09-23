<?php
/**
 * Page builder text adapters.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Pulls text/HTML out of builder meta so word counts and links are not zero.
 */
final class Builders {

	/**
	 * HTML fragment gathered from builder data for a post, '' when none.
	 *
	 * @param int $post_id Post.
	 */
	public static function html( int $post_id ): string {
		$parts = array();
		foreach ( array( '_elementor_data', '_bricks_page_content_2', '_fl_builder_data', '_ct_builder_json' ) as $key ) {
			$raw = get_post_meta( $post_id, $key, true );
			if ( is_string( $raw ) && '' !== $raw ) {
				$data = json_decode( $raw, true );
				if ( null === $data ) {
					$data = maybe_unserialize( $raw );
				}
			} else {
				$data = $raw;
			}
			if ( is_array( $data ) && $data ) {
				self::walk( $data, $parts );
			}
		}
		$html = implode( "\n", $parts );
		return (string) apply_filters( 'stalemender_builder_html', $html, $post_id );
	}

	/**
	 * Recursively collect text-ish values.
	 *
	 * @param mixed  $node Node.
	 * @param array  $parts Output.
	 * @param string $key Key.
	 */
	private static function walk( $node, array &$parts, string $key = '' ): void {
		if ( is_object( $node ) ) {
			$node = (array) $node;
		}
		if ( is_array( $node ) ) {
			foreach ( $node as $k => $v ) {
				self::walk( $v, $parts, (string) $k );
			}
			return;
		}
		if ( ! is_string( $node ) || strlen( $node ) < 3 ) {
			return;
		}
		$k = strtolower( $key );
		if ( preg_match( '/^(editor|text|title|heading|description|content|html|caption|button_text|title_text|description_text)$/', $k ) ) {
			$tag     = false !== strpos( $k, 'heading' ) || 'title' === $k || 'title_text' === $k ? 'h2' : 'p';
			$parts[] = false !== strpos( $node, '<' ) ? $node : '<' . $tag . '>' . $node . '</' . $tag . '>';
		} elseif ( in_array( $k, array( 'url', 'link', 'href' ), true ) && preg_match( '#^https?://#', $node ) ) {
			$parts[] = '<a href="' . esc_attr( $node ) . '"></a>';
		} elseif ( preg_match( '/image|src|background/', $k ) && preg_match( '#^https?://.*\.(jpe?g|png|gif|webp|avif|svg)#i', $node ) ) {
			$parts[] = '<img src="' . esc_attr( $node ) . '">';
		}
	}
}
