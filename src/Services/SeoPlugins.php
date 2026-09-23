<?php
/**
 * SEO plugin readers.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Meta description + cornerstone flags from Yoast, Rank Math, AIOSEO, SEOPress.
 */
final class SeoPlugins {

	/**
	 * Meta description, falling back to the excerpt.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function meta_description( \WP_Post $post ): string {
		foreach ( array( '_yoast_wpseo_metadesc', 'rank_math_description', '_aioseo_description', '_seopress_titles_desc' ) as $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return trim( $value );
			}
		}
		if ( function_exists( 'aioseo' ) && class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
			$aio = \AIOSEO\Plugin\Common\Models\Post::getPost( $post->ID );
			if ( is_object( $aio ) && ! empty( $aio->description ) ) {
				return trim( (string) $aio->description );
			}
		}
		return trim( (string) $post->post_excerpt );
	}

	/**
	 * Cornerstone / pillar flag.
	 *
	 * @param int $post_id Post.
	 */
	public static function is_cornerstone( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_is_cornerstone', true ) || 'on' === (string) get_post_meta( $post_id, 'rank_math_pillar_content', true );
	}

	/**
	 * Active SEO plugin slug or ''.
	 */
	public static function active(): string {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( function_exists( 'aioseo' ) ) {
			return 'aioseo';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		return '';
	}
}
