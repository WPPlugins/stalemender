<?php
/**
 * Notes.
 *
 * @package Stalemender
 */

namespace Stalemender\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Table stalemender_notes.
 */
class NoteRepository {

	const KINDS = array( 'note', 'ai_brief', 'status_change' );

	/**
	 * Add.
	 *
	 * @param int    $post_id Post.
	 * @param string $body Body.
	 * @param string $kind Kind.
	 * @param int    $user_id User.
	 */
	public function add( int $post_id, string $body, string $kind = 'note', int $user_id = 0 ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'notes' ),
			array(
				'post_id'    => $post_id,
				'user_id'    => $user_id ? $user_id : get_current_user_id(),
				'kind'       => in_array( $kind, self::KINDS, true ) ? $kind : 'note',
				'body'       => $body,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Notes for a post, newest first.
	 *
	 * @param int $post_id Post.
	 * @param int $limit Limit.
	 */
	public function for_post( int $post_id, int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT %d', Schema::table( 'notes' ), $post_id, $limit ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				$r['id']      = (int) $r['id'];
				$r['post_id'] = (int) $r['post_id'];
				$r['user_id'] = (int) $r['user_id'];
				$user         = get_userdata( $r['user_id'] );
				$r['author']  = $user ? $user->display_name : '';
				return $r;
			},
			(array) $rows
		);
	}

	/**
	 * Delete.
	 *
	 * @param int $id Note.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( Schema::table( 'notes' ), array( 'id' => $id ) );
	}

	/**
	 * Delete for a post.
	 *
	 * @param int $post_id Post.
	 */
	public function delete_for_post( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'notes' ), array( 'post_id' => $post_id ) );
	}

	/**
	 * Prune status_change entries older than N days.
	 *
	 * @param int $days Days.
	 */
	public function prune( int $days ): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE kind = 'status_change' AND created_at < %s", Schema::table( 'notes' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}
}
