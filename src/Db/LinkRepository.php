<?php
/**
 * Internal link graph.
 *
 * @package Stalemender
 */

namespace Stalemender\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Table stalemender_links.
 */
class LinkRepository {

	/**
	 * Replace outgoing links of a source post.
	 *
	 * @param int   $source_id Source.
	 * @param array $targets target_id => anchor.
	 */
	public function replace( int $source_id, array $targets ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'links' ), array( 'source_id' => $source_id ) );
		foreach ( $targets as $target_id => $anchor ) {
			$target_id = (int) $target_id;
			if ( $target_id <= 0 || $target_id === $source_id ) {
				continue;
			}
			$wpdb->insert(
				Schema::table( 'links' ),
				array(
					'source_id' => $source_id,
					'target_id' => $target_id,
					'anchor'    => mb_substr( (string) $anchor, 0, 255 ),
				)
			);
		}
	}

	/**
	 * Inbound link count for a post.
	 *
	 * @param int $post_id Post.
	 */
	public function inbound_count( int $post_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE target_id = %d', Schema::table( 'links' ), $post_id ) );
	}

	/**
	 * Inbound counts for all posts.
	 *
	 * @return array<int,int>
	 */
	public function inbound_counts(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT target_id, COUNT(*) AS c FROM %i GROUP BY target_id', Schema::table( 'links' ) ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['target_id'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * Sources linking to a post.
	 *
	 * @param int $post_id Post.
	 * @param int $limit Limit.
	 */
	public function inbound( int $post_id, int $limit = 20 ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.source_id, l.anchor, p.post_title FROM %i l INNER JOIN {$wpdb->posts} p ON p.ID = l.source_id WHERE l.target_id = %d ORDER BY l.source_id DESC LIMIT %d", Schema::table( 'links' ), $post_id, $limit ), ARRAY_A );
	}

	/**
	 * Remove a post entirely.
	 *
	 * @param int $post_id Post.
	 */
	public function remove( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'links' ), array( 'source_id' => $post_id ) );
		$wpdb->delete( Schema::table( 'links' ), array( 'target_id' => $post_id ) );
	}
}
