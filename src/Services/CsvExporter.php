<?php
/**
 * CSV export.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

use Stalemender\Db\ScoreRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Streams the audit table as CSV.
 */
class CsvExporter {

	/**
	 * Scores.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * Constructor.
	 *
	 * @param ScoreRepository $scores Scores.
	 */
	public function __construct( ScoreRepository $scores ) {
		$this->scores = $scores;
	}

	/**
	 * Columns.
	 */
	public static function columns(): array {
		return array( 'post_id', 'title', 'url', 'post_type', 'author', 'modified', 'score', 'band', 'word_count', 'inbound_links', 'outdated_mentions', 'clicks_28', 'clicks_prev_28', 'trend_pct', 'position_28', 'status', 'assignee', 'reviewed_at', 'scanned_at', 'review_due', 'review_state' );
	}

	/**
	 * Row from score row.
	 *
	 * @param array $row Row.
	 */
	public static function row( array $row ): array {
		$author   = isset( $row['post_author'] ) ? get_userdata( (int) $row['post_author'] ) : false;
		$assignee = ! empty( $row['assignee'] ) ? get_userdata( (int) $row['assignee'] ) : false;
		return array(
			$row['post_id'],
			$row['post_title'] ?? '',
			get_permalink( $row['post_id'] ),
			$row['post_type'] ?? '',
			$author ? $author->display_name : '',
			$row['post_modified_gmt'] ?? '',
			$row['score'],
			$row['band'],
			$row['word_count'],
			$row['inbound_links'],
			$row['outdated_mentions'],
			$row['clicks_28'] ?? '',
			$row['clicks_prev_28'] ?? '',
			$row['trend_pct'] ?? '',
			$row['position_28'] ?? '',
			$row['status'],
			$assignee ? $assignee->display_name : '',
			$row['reviewed_at'] ?? '',
			$row['scanned_at'],
			$row['review_due'] ?? '',
			$row['review_state'] ?? '',
		);
	}

	/**
	 * Write CSV to a stream.
	 *
	 * @param resource $handle Stream.
	 * @param array    $args Query args.
	 */
	public function write( $handle, array $args = array() ): int {
		fputcsv( $handle, self::columns(), ',', '"', '\\' );
		$n = 0;
		$this->scores->each(
			$args,
			static function ( $row ) use ( $handle, &$n ) {
				fputcsv( $handle, array_map( array( __CLASS__, 'guard' ), self::row( $row ) ), ',', '"', '\\' );
				++$n;
			}
		);
		return $n;
	}

	/**
	 * Prevent CSV formula injection.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function guard( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * CSV string (tests, CLI).
	 *
	 * @param array $args Query args.
	 */
	public function to_string( array $args = array() ): string {
		$handle = fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$this->write( $handle, $args );
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $csv;
	}
}
