<?php
/**
 * Score rows.
 *
 * @package Stalemender
 */

namespace Stalemender\Db;

use Stalemender\Services\ReviewSchedule;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD + queries for stalemender_scores.
 */
class ScoreRepository {

	const STATUSES = array( 'none', 'needs_update', 'in_progress', 'reviewed', 'merge', 'delete' );
	const BANDS    = array( 'fresh', 'ageing', 'stale', 'decayed' );

	/**
	 * Ranking expressions for refresh candidates, keyed by whether Search Console data exists.
	 */
	const PRIORITY_SQL = array(
		'gsc'   => '(100 - s.score) * GREATEST(LOG10(1 + COALESCE(s.clicks_prev_28, 0)), 0.1)',
		'links' => '(100 - s.score) * (1 + s.inbound_links)',
	);

	/**
	 * Review schedule.
	 *
	 * @var ReviewSchedule|null
	 */
	private $schedule;

	/**
	 * Constructor.
	 *
	 * @param ReviewSchedule|null $schedule Review schedule (created on demand when omitted).
	 */
	public function __construct( ?ReviewSchedule $schedule = null ) {
		$this->schedule = $schedule;
	}

	/**
	 * Review schedule service.
	 */
	public function schedule(): ReviewSchedule {
		if ( null === $this->schedule ) {
			$this->schedule = new ReviewSchedule();
		}
		return $this->schedule;
	}

	/**
	 * SQL for the effective review interval and the due date of a row (aliases s and p).
	 *
	 * Mirrors ReviewSchedule::due(): the later of post_modified_gmt and reviewed_at, shifted by
	 * the site's current UTC offset, truncated to the day, plus the interval in calendar months
	 * (MySQL clamps to the month's last day). NULL when there is no schedule.
	 *
	 * @return string Prepared SQL expression.
	 */
	private function review_due_sql(): string {
		global $wpdb;
		$cases = '';
		foreach ( $this->schedule()->site_months() as $type => $months ) {
			$cases .= $wpdb->prepare( ' WHEN %s THEN %d', $type, $months );
		}
		$months = '' === $cases ? 'COALESCE(s.review_months, 0)' : 'COALESCE(s.review_months, CASE p.post_type' . $cases . ' ELSE 0 END)';
		$basis  = $wpdb->prepare( 'DATE(DATE_ADD(GREATEST(p.post_modified_gmt, COALESCE(s.reviewed_at, p.post_modified_gmt)), INTERVAL %d SECOND))', ReviewSchedule::offset() );
		return "(CASE WHEN {$months} > 0 THEN DATE_ADD({$basis}, INTERVAL {$months} MONTH) ELSE NULL END)";
	}

	/**
	 * SQL condition for a review state.
	 *
	 * @param string $state overdue|due_soon|scheduled|none|any.
	 * @param string $due Due-date SQL expression.
	 */
	private function review_state_sql( string $state, string $due ): string {
		global $wpdb;
		$today = ReviewSchedule::today();
		$soon  = ReviewSchedule::soon_limit( $today );
		switch ( $state ) {
			case ReviewSchedule::OVERDUE:
				return $wpdb->prepare( "{$due} < %s", $today ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $due is built from prepared fragments.
			case ReviewSchedule::DUE_SOON:
				return $wpdb->prepare( "{$due} BETWEEN %s AND %s", $today, $soon ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $due is built from prepared fragments.
			case ReviewSchedule::SCHEDULED:
				return $wpdb->prepare( "{$due} > %s", $soon ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $due is built from prepared fragments.
			case ReviewSchedule::NONE:
				return "{$due} IS NULL";
			case 'any':
				return "{$due} IS NOT NULL";
		}
		return '';
	}

	/**
	 * Find.
	 *
	 * @param int $post_id Post.
	 */
	public function find( int $post_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', Schema::table( 'scores' ), $post_id ), ARRAY_A );
		return $row ? $this->hydrate( $row ) : null;
	}

	/**
	 * Insert or update score data (workflow columns preserved).
	 *
	 * @param int   $post_id Post.
	 * @param array $data Columns.
	 */
	public function upsert( int $post_id, array $data ): void {
		global $wpdb;
		$existing = $this->find( $post_id );
		if ( isset( $data['signals'] ) && is_array( $data['signals'] ) ) {
			$data['signals'] = wp_json_encode( $data['signals'] );
		}
		if ( $existing ) {
			$wpdb->update( Schema::table( 'scores' ), $data, array( 'post_id' => $post_id ) );
			return;
		}
		$data['post_id'] = $post_id;
		if ( empty( $data['scanned_at'] ) ) {
			$data['scanned_at'] = current_time( 'mysql', true );
		}
		$wpdb->insert( Schema::table( 'scores' ), $data );
	}

	/**
	 * Update workflow columns only.
	 *
	 * @param int   $post_id Post.
	 * @param array $data Columns.
	 */
	public function update( int $post_id, array $data ): bool {
		global $wpdb;
		if ( ! $this->find( $post_id ) ) {
			$data['post_id']    = $post_id;
			$data['scanned_at'] = current_time( 'mysql', true );
			return false !== $wpdb->insert( Schema::table( 'scores' ), $data );
		}
		return false !== $wpdb->update( Schema::table( 'scores' ), $data, array( 'post_id' => $post_id ) );
	}

	/**
	 * Delete.
	 *
	 * @param int $post_id Post.
	 */
	public function delete( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'scores' ), array( 'post_id' => $post_id ) );
	}

	/**
	 * Delete rows for posts that no longer exist / are not published.
	 */
	public function delete_orphans(): int {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( "DELETE s FROM %i s LEFT JOIN {$wpdb->posts} p ON p.ID = s.post_id WHERE p.ID IS NULL OR p.post_status <> 'publish'", Schema::table( 'scores' ) ) );
	}

	/**
	 * Audit query.
	 *
	 * @param array $args post_type, band, status, assignee, author, category (term_id), search, modified_from, modified_to, trend (decaying|growing), min_score, max_score, review_state (overdue|due_soon|scheduled|none|any), orderby, order, per_page, page, ids.
	 * @return array{items:array,total:int}
	 */
	public function query( array $args = array() ): array {
		global $wpdb;
		$args       = wp_parse_args(
			$args,
			array(
				'post_type'     => '',
				'band'          => '',
				'status'        => '',
				'assignee'      => '',
				'author'        => '',
				'category'      => '',
				'search'        => '',
				'modified_from' => '',
				'modified_to'   => '',
				'trend'         => '',
				'min_score'     => '',
				'max_score'     => '',
				'review_state'  => '',
				'orderby'       => 'score',
				'order'         => 'ASC',
				'per_page'      => 50,
				'page'          => 1,
				'ids'           => array(),
			)
		);
		$where      = array( "p.post_status = 'publish'" );
		$with_terms = false;
		if ( '' !== $args['post_type'] ) {
			$types   = array_values( array_filter( array_map( 'sanitize_key', (array) $args['post_type'] ) ) );
			$types   = $types ? $types : array( '' );
			$where[] = $wpdb->prepare( 'p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', $types ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders only.
		}
		if ( '' !== $args['band'] && in_array( $args['band'], self::BANDS, true ) ) {
			$where[] = $wpdb->prepare( 's.band = %s', $args['band'] );
		}
		if ( '' !== $args['status'] && in_array( $args['status'], self::STATUSES, true ) ) {
			$where[] = $wpdb->prepare( 's.status = %s', $args['status'] );
		}
		if ( '' !== $args['assignee'] ) {
			$where[] = $wpdb->prepare( 's.assignee = %d', (int) $args['assignee'] );
		}
		if ( '' !== $args['author'] ) {
			$where[] = $wpdb->prepare( 'p.post_author = %d', (int) $args['author'] );
		}
		if ( '' !== $args['category'] ) {
			$with_terms = true;
			$where[]    = $wpdb->prepare( 'tt.term_id = %d', (int) $args['category'] );
		}
		if ( '' !== $args['search'] ) {
			$where[] = $wpdb->prepare( 'p.post_title LIKE %s', '%' . $wpdb->esc_like( $args['search'] ) . '%' );
		}
		if ( '' !== $args['modified_from'] ) {
			$where[] = $wpdb->prepare( 'p.post_modified_gmt >= %s', gmdate( 'Y-m-d 00:00:00', (int) strtotime( $args['modified_from'] ) ) );
		}
		if ( '' !== $args['modified_to'] ) {
			$where[] = $wpdb->prepare( 'p.post_modified_gmt <= %s', gmdate( 'Y-m-d 23:59:59', (int) strtotime( $args['modified_to'] ) ) );
		}
		if ( 'decaying' === $args['trend'] ) {
			$where[] = $wpdb->prepare( 's.trend_pct <= %d', -30 );
		} elseif ( 'growing' === $args['trend'] ) {
			$where[] = $wpdb->prepare( 's.trend_pct >= %d', 30 );
		} elseif ( 'has_data' === $args['trend'] ) {
			$where[] = $wpdb->prepare( 's.clicks_28 IS NOT NULL AND %d = 1', 1 );
		}
		if ( '' !== $args['min_score'] ) {
			$where[] = $wpdb->prepare( 's.score >= %d', (int) $args['min_score'] );
		}
		if ( '' !== $args['max_score'] ) {
			$where[] = $wpdb->prepare( 's.score <= %d', (int) $args['max_score'] );
		}
		$review_due = $this->review_due_sql();
		if ( '' !== $args['review_state'] ) {
			$condition = $this->review_state_sql( (string) $args['review_state'], $review_due );
			if ( '' !== $condition ) {
				$where[] = $condition;
			}
		}
		if ( ! empty( $args['ids'] ) ) {
			$ids     = array_map( 'intval', (array) $args['ids'] );
			$where[] = $wpdb->prepare( 'p.ID IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders only.
		}
		$sortable   = array(
			'title'         => 'p.post_title',
			'post_type'     => 'p.post_type',
			'score'         => 's.score',
			'modified'      => 'p.post_modified_gmt',
			'word_count'    => 's.word_count',
			'inbound_links' => 's.inbound_links',
			'mentions'      => 's.outdated_mentions',
			'trend'         => 's.trend_pct',
			'clicks'        => 's.clicks_28',
			'status'        => 's.status',
			'assignee'      => 's.assignee',
			'scanned'       => 's.scanned_at',
		);
		$order      = 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC';
		$limit      = max( 1, min( 500, (int) $args['per_page'] ) );
		$offset     = ( max( 1, (int) $args['page'] ) - 1 ) * $limit;
		$select_due = '';
		if ( 'review_due' === $args['orderby'] ) {
			// Selected (DISTINCT needs ORDER BY terms in the select list) only for this sort. Posts without a schedule sort last in both directions.
			$select_due = ", {$review_due} AS review_due_sql";
			$order_sql  = "review_due_sql IS NULL ASC, review_due_sql {$order}";
		} else {
			$orderby                   = $sortable[ $args['orderby'] ] ?? 's.score';
			list( $ob_alias, $ob_col ) = explode( '.', $orderby, 2 );
			$order_sql                 = $wpdb->prepare( '%i.%i', $ob_alias, $ob_col ) . ' ' . $order;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments prepared above; orderby whitelisted.
		$where_sql = implode( ' AND ', $where );
		// The category filter needs two extra joins; both query shapes are spelled out so every table name is a literal.
		if ( $with_terms ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE " . $where_sql . '', Schema::table( 'scores' ) ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT s.*, p.post_title, p.post_type, p.post_author, p.post_modified_gmt, p.post_name{$select_due} FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE " . $where_sql . ' ORDER BY ' . $order_sql . ', p.ID DESC LIMIT %d OFFSET %d', Schema::table( 'scores' ), $limit, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id WHERE " . $where_sql . '', Schema::table( 'scores' ) ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT s.*, p.post_title, p.post_type, p.post_author, p.post_modified_gmt, p.post_name{$select_due} FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id WHERE " . $where_sql . ' ORDER BY ' . $order_sql . ', p.ID DESC LIMIT %d OFFSET %d', Schema::table( 'scores' ), $limit, $offset ), ARRAY_A );
		}
		// phpcs:enable
		return array(
			'items' => $this->with_review( array_map( array( $this, 'hydrate' ), (array) $rows ) ),
			'total' => $total,
		);
	}

	/**
	 * Add review_due (Y-m-d or null) and review_state to rows.
	 *
	 * @param array[] $rows Hydrated rows.
	 * @return array[]
	 */
	public function with_review( array $rows ): array {
		if ( $rows ) {
			_prime_post_caches( wp_list_pluck( $rows, 'post_id' ), false, false );
		}
		foreach ( $rows as &$row ) {
			unset( $row['review_due_sql'] );
			$row = $this->add_review( $row );
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Add review_due and review_state to one row.
	 *
	 * @param array $row Hydrated row.
	 */
	public function add_review( array $row ): array {
		$post                = get_post( (int) $row['post_id'] );
		$due                 = $post ? $this->schedule()->due( $post, $row['reviewed_at'] ?? null, $row['review_months'] ?? null ) : null;
		$row['review_due']   = $due ? $due->format( 'Y-m-d' ) : null;
		$row['review_state'] = $this->schedule()->state( $due );
		return $row;
	}

	/**
	 * Whether any schedule is stored: a site interval or a per-post override above zero.
	 */
	public function has_review_schedule(): bool {
		global $wpdb;
		if ( $this->schedule()->site_months() ) {
			return true;
		}
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE review_months > %d LIMIT 1', Schema::table( 'scores' ), 0 ) );
	}

	/**
	 * Published posts overdue for review and due within the next 30 days (stored values, in SQL).
	 *
	 * @return array{overdue:int, due_soon:int}
	 */
	public function review_counts(): array {
		global $wpdb;
		$due   = $this->review_due_sql();
		$today = ReviewSchedule::today();
		$soon  = ReviewSchedule::soon_limit( $today );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $due is built from prepared fragments.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(CASE WHEN d.due < %s THEN 1 ELSE 0 END) AS overdue, SUM(CASE WHEN d.due BETWEEN %s AND %s THEN 1 ELSE 0 END) AS due_soon FROM (SELECT {$due} AS due FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id WHERE p.post_status = 'publish') d", $today, $today, $soon, Schema::table( 'scores' ) ), ARRAY_A );
		return array(
			'overdue'  => (int) ( $row['overdue'] ?? 0 ),
			'due_soon' => (int) ( $row['due_soon'] ?? 0 ),
		);
	}

	/**
	 * Iterate all rows matching a query in chunks (export).
	 *
	 * @param array    $args Query args.
	 * @param callable $callback Receives each row.
	 */
	public function each( array $args, callable $callback ): void {
		$args['per_page'] = 500;
		$page             = 1;
		do {
			$args['page'] = $page++;
			$result       = $this->query( $args );
			$batch_count  = count( $result['items'] );
			foreach ( $result['items'] as $row ) {
				$callback( $row );
			}
		} while ( 500 === $batch_count );
	}

	/**
	 * Summary: counts per band, average score, total.
	 */
	public function summary(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.band, COUNT(*) AS c, AVG(s.score) AS avg_score FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id WHERE p.post_status = 'publish' GROUP BY s.band", Schema::table( 'scores' ) ), ARRAY_A );
		$out  = array(
			'total'  => 0,
			'avg'    => null,
			'bands'  => array_fill_keys( self::BANDS, 0 ),
			'status' => array(),
		);
		$sum  = 0.0;
		foreach ( (array) $rows as $r ) {
			$out['bands'][ $r['band'] ] = (int) $r['c'];
			$out['total']              += (int) $r['c'];
			$sum                       += (float) $r['avg_score'] * (int) $r['c'];
		}
		$out['avg'] = $out['total'] ? round( $sum / $out['total'], 1 ) : null;
		$status     = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS c FROM %i GROUP BY status', Schema::table( 'scores' ) ), ARRAY_A );
		foreach ( (array) $status as $r ) {
			$out['status'][ $r['status'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * Median word count per post type from stored rows.
	 *
	 * @return array<string,int>
	 */
	public function medians(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.post_type, s.word_count FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id WHERE s.word_count > 0 ORDER BY p.post_type, s.word_count", Schema::table( 'scores' ) ), ARRAY_A );
		$by   = array();
		foreach ( (array) $rows as $r ) {
			$by[ $r['post_type'] ][] = (int) $r['word_count'];
		}
		$out = array();
		foreach ( $by as $type => $counts ) {
			$n            = count( $counts );
			$out[ $type ] = 0 === $n % 2 ? (int) round( ( $counts[ $n / 2 - 1 ] + $counts[ $n / 2 ] ) / 2 ) : $counts[ (int) floor( $n / 2 ) ];
		}
		return $out;
	}

	/**
	 * Refresh list candidates: non-fresh posts ranked by (100 − score) × traffic (or × inbound links).
	 *
	 * @param int  $limit Limit.
	 * @param bool $gsc Whether GSC data exists.
	 */
	public function refresh_candidates( int $limit, bool $gsc ): array {
		global $wpdb;
		$priority = self::PRIORITY_SQL[ $gsc ? 'gsc' : 'links' ];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $priority is a constant expression chosen above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.*, p.post_title, p.post_type, p.post_author, p.post_modified_gmt, p.post_name, ({$priority}) AS priority FROM %i s INNER JOIN {$wpdb->posts} p ON p.ID = s.post_id WHERE p.post_status = 'publish' AND s.band <> 'fresh' AND s.status NOT IN ('reviewed','merge','delete') ORDER BY priority DESC, s.score ASC LIMIT %d", Schema::table( 'scores' ), $limit ), ARRAY_A );
		return array_map( array( $this, 'hydrate' ), (array) $rows );
	}

	/**
	 * Post ids that have GSC clicks.
	 */
	public function has_gsc_data(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE clicks_28 IS NOT NULL LIMIT 1', Schema::table( 'scores' ) ) );
	}

	/**
	 * Bulk update.
	 *
	 * @param int[] $ids Post ids.
	 * @param array $data Columns.
	 */
	public function bulk_update( array $ids, array $data ): int {
		$n = 0;
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( $id > 0 && $this->update( $id, $data ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * All titles for duplicate detection: [post_id => title].
	 *
	 * @param string[] $types Post types.
	 * @return array[] post_id, title, name.
	 */
	public function titles( array $types ): array {
		global $wpdb;
		if ( ! $types ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID AS post_id, post_title AS title, post_name AS name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', $types ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders only.
	}

	/**
	 * Cast.
	 *
	 * @param array $row Row.
	 */
	private function hydrate( array $row ): array {
		foreach ( array( 'post_id', 'score', 'word_count', 'inbound_links', 'outdated_mentions' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		foreach ( array( 'clicks_28', 'clicks_prev_28', 'impressions_28', 'assignee', 'post_author', 'review_months' ) as $k ) {
			if ( array_key_exists( $k, $row ) ) {
				$row[ $k ] = null === $row[ $k ] ? null : (int) $row[ $k ];
			}
		}
		foreach ( array( 'position_28', 'trend_pct', 'priority' ) as $k ) {
			if ( array_key_exists( $k, $row ) ) {
				$row[ $k ] = null === $row[ $k ] ? null : (float) $row[ $k ];
			}
		}
		$row['signals'] = is_string( $row['signals'] ) && '' !== $row['signals'] ? (array) json_decode( $row['signals'], true ) : array();
		return $row;
	}
}
