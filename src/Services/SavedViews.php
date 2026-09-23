<?php
/**
 * Saved audit views (per user).
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * User meta stalemender_saved_views.
 */
class SavedViews {

	const META = 'stalemender_saved_views';
	const MAX  = 20;

	/**
	 * All for user.
	 *
	 * @param int $user_id User.
	 */
	public function all( int $user_id = 0 ): array {
		$user_id = $user_id ? $user_id : get_current_user_id();
		$views   = get_user_meta( $user_id, self::META, true );
		return is_array( $views ) ? array_values( $views ) : array();
	}

	/**
	 * Save (create or update by id).
	 *
	 * @param string $name Name.
	 * @param array  $filters Filters.
	 * @param string $id Existing id.
	 * @param int    $user_id User.
	 */
	public function save( string $name, array $filters, string $id = '', int $user_id = 0 ): array {
		$user_id = $user_id ? $user_id : get_current_user_id();
		$views   = $this->all( $user_id );
		$clean   = array();
		foreach ( $filters as $k => $v ) {
			$k = sanitize_key( (string) $k );
			if ( '' === $k ) {
				continue;
			}
			$clean[ $k ] = is_array( $v ) ? array_map( 'sanitize_text_field', array_map( 'strval', $v ) ) : sanitize_text_field( (string) $v );
		}
		$view  = array(
			'id'      => $id ? sanitize_key( $id ) : wp_generate_uuid4(),
			'name'    => mb_substr( sanitize_text_field( $name ), 0, 60 ),
			'filters' => $clean,
		);
		$found = false;
		foreach ( $views as $i => $v ) {
			if ( $v['id'] === $view['id'] ) {
				$views[ $i ] = $view;
				$found       = true;
			}
		}
		if ( ! $found ) {
			$views[] = $view;
		}
		$views = array_slice( $views, -self::MAX );
		update_user_meta( $user_id, self::META, $views );
		return $view;
	}

	/**
	 * Delete.
	 *
	 * @param string $id Id.
	 * @param int    $user_id User.
	 */
	public function delete( string $id, int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		$views   = $this->all( $user_id );
		$kept    = array_values(
			array_filter(
				$views,
				static function ( $v ) use ( $id ) {
					return $v['id'] !== $id;
				}
			)
		);
		if ( count( $kept ) === count( $views ) ) {
			return false;
		}
		update_user_meta( $user_id, self::META, $kept );
		return true;
	}
}
