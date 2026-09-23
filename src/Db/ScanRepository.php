<?php
/**
 * Scans.
 *
 * @package Stalemender
 */

namespace Stalemender\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Table stalemender_scans.
 */
class ScanRepository {

	/**
	 * Create.
	 *
	 * @param int $total Total.
	 */
	public function create( int $total ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'scans' ),
			array(
				'started_at' => current_time( 'mysql', true ),
				'total'      => $total,
				'status'     => 'running',
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Find.
	 *
	 * @param int $id ID.
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'scans' ), $id ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Latest.
	 */
	public function latest(): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', Schema::table( 'scans' ) ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Last finished scans (trend line), oldest first.
	 *
	 * @param int $n Count.
	 */
	public function history( int $n = 12 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'done' ORDER BY id DESC LIMIT %d", Schema::table( 'scans' ), $n ), ARRAY_A );
		return array_reverse( array_map( array( $this, 'hydrate' ), (array) $rows ) );
	}

	/**
	 * Update.
	 *
	 * @param int   $id ID.
	 * @param array $data Data.
	 */
	public function update( int $id, array $data ): void {
		global $wpdb;
		if ( isset( $data['band_counts'] ) && is_array( $data['band_counts'] ) ) {
			$data['band_counts'] = wp_json_encode( $data['band_counts'] );
		}
		$wpdb->update( Schema::table( 'scans' ), $data, array( 'id' => $id ) );
	}

	/**
	 * Increment done.
	 *
	 * @param int $id ID.
	 * @param int $n Count.
	 */
	public function increment_done( int $id, int $n ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET done = done + %d WHERE id = %d', Schema::table( 'scans' ), $n, $id ) );
	}

	/**
	 * Keep last N.
	 *
	 * @param int $keep Keep.
	 */
	public function prune( int $keep = 12 ): int {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT %d, 1000', Schema::table( 'scans' ), $keep ) );
		$n   = 0;
		foreach ( (array) $ids as $id ) {
			$n += (int) $wpdb->delete( Schema::table( 'scans' ), array( 'id' => (int) $id ) );
		}
		return $n;
	}

	/**
	 * Cast.
	 *
	 * @param array $row Row.
	 */
	private function hydrate( array $row ): array {
		$row['id']          = (int) $row['id'];
		$row['total']       = (int) $row['total'];
		$row['done']        = (int) $row['done'];
		$row['avg_score']   = null === $row['avg_score'] ? null : (float) $row['avg_score'];
		$row['band_counts'] = $row['band_counts'] ? (array) json_decode( $row['band_counts'], true ) : array();
		return $row;
	}
}
