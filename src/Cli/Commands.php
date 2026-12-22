<?php
/**
 * WP-CLI commands.
 *
 * @package Stalemender
 */

namespace Stalemender\Cli;

use Stalemender\Db\ScoreRepository;
use Stalemender\Integrations\Gsc\Sync;
use Stalemender\Jobs\ScanManager;
use Stalemender\Plugin;
use Stalemender\Services\CsvExporter;
use Stalemender\Services\ReviewSchedule;
use Stalemender\Services\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the wp stalemender commands.
 */
class Commands {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register.
	 */
	public function register(): void {
		\WP_CLI::add_command(
			'stalemender audit',
			array( $this, 'audit' ),
			array(
				'shortdesc' => 'Run or inspect the content audit.',
				'synopsis'  => array(
					array(
						'type'     => 'positional',
						'name'     => 'action',
						'optional' => true,
						'options'  => array( 'run', 'status', 'cancel' ),
					),
				),
			)
		);
		\WP_CLI::add_command(
			'stalemender gsc',
			array( $this, 'gsc' ),
			array(
				'shortdesc' => 'Search Console sync.',
				'synopsis'  => array(
					array(
						'type'     => 'positional',
						'name'     => 'action',
						'optional' => true,
						'options'  => array( 'sync', 'status' ),
					),
				),
			)
		);
		\WP_CLI::add_command(
			'stalemender export',
			array( $this, 'export' ),
			array(
				'shortdesc' => 'Export the audit table as CSV.',
				'synopsis'  => array(
					array(
						'type'        => 'assoc',
						'name'        => 'file',
						'optional'    => true,
						'description' => 'File name to write inside uploads/stalemender/. Without it the CSV goes to STDOUT.',
					),
					array(
						'type'     => 'assoc',
						'name'     => 'band',
						'optional' => true,
					),
					array(
						'type'     => 'assoc',
						'name'     => 'status',
						'optional' => true,
					),
				),
			)
		);
		\WP_CLI::add_command(
			'stalemender review due',
			array( $this, 'review_due' ),
			array(
				'shortdesc' => 'List posts with a review date, soonest first.',
				'synopsis'  => array(
					array(
						'type'        => 'assoc',
						'name'        => 'state',
						'optional'    => true,
						'default'     => 'all',
						'options'     => array( 'overdue', 'due_soon', 'all' ),
						'description' => 'overdue, due_soon (within 30 days) or all posts that have a review date.',
					),
					array(
						'type'     => 'assoc',
						'name'     => 'format',
						'optional' => true,
						'default'  => 'table',
						'options'  => array( 'table', 'csv', 'json', 'yaml', 'count', 'ids' ),
					),
				),
			)
		);
		\WP_CLI::add_command(
			'stalemender review set',
			array( $this, 'review_set' ),
			array(
				'shortdesc' => 'Set the review schedule of one post.',
				'synopsis'  => array(
					array(
						'type' => 'positional',
						'name' => 'id',
					),
					array(
						'type'        => 'positional',
						'name'        => 'schedule',
						'description' => 'Months (1, 3, 6, 12, 18, 24, 36), "default" for the site setting, or "never".',
					),
				),
			)
		);
		\WP_CLI::add_command(
			'stalemender score',
			array( $this, 'score' ),
			array(
				'shortdesc' => 'Score one post.',
				'synopsis'  => array(
					array(
						'type' => 'positional',
						'name' => 'id',
					),
					array(
						'type'     => 'flag',
						'name'     => 'explain',
						'optional' => true,
					),
					array(
						'type'     => 'flag',
						'name'     => 'save',
						'optional' => true,
					),
				),
			)
		);
	}

	/**
	 * Audit.
	 *
	 * @param array $args Args.
	 */
	public function audit( array $args ): void {
		$action  = $args[0] ?? 'run';
		$manager = $this->plugin->get( ScanManager::class );
		switch ( $action ) {
			case 'run':
				if ( $manager->is_running() ) {
					\WP_CLI::warning( 'An audit is already running; continuing it.' );
				} else {
					$id = $manager->start( false );
					if ( is_wp_error( $id ) ) {
						\WP_CLI::error( $id->get_error_message() );
					}
					\WP_CLI::log( sprintf( 'Audit #%d started (%d posts).', $id, $manager->status()['total'] ) );
				}
				$total    = max( 1, (int) $manager->status()['total'] );
				$progress = \WP_CLI\Utils\make_progress_bar( 'Scoring', $total );
				$last     = 0;
				$manager->run_sync(
					static function ( $done ) use ( $progress, &$last ) {
						$progress->tick( max( 0, $done - $last ) );
						$last = $done;
					}
				);
				$progress->finish();
				$status = $manager->status();
				$scan   = $status['scan'];
				\WP_CLI::success( sprintf( 'Audit done. Average score %s. Bands: %s', null === $scan['avg_score'] ? '–' : $scan['avg_score'], wp_json_encode( $scan['band_counts'] ) ) );
				break;
			case 'status':
				$status = $manager->status();
				$scan   = $status['scan'];
				if ( ! $scan ) {
					\WP_CLI::log( 'No audit has run yet.' );
					return;
				}
				\WP_CLI::log( sprintf( 'Scan #%d: %s — %d/%d posts, started %s%s', $scan['id'], $scan['status'], $scan['done'], $scan['total'], $scan['started_at'], $scan['finished_at'] ? ', finished ' . $scan['finished_at'] : '' ) );
				if ( 'done' === $scan['status'] ) {
					\WP_CLI::log( sprintf( 'Average score %s; bands %s', $scan['avg_score'], wp_json_encode( $scan['band_counts'] ) ) );
				}
				break;
			case 'cancel':
				\WP_CLI::success( $manager->cancel() ? 'Audit cancelled.' : 'No audit was running.' );
				break;
			default:
				\WP_CLI::error( 'Unknown action.' );
		}
	}

	/**
	 * GSC.
	 *
	 * @param array $args Args.
	 */
	public function gsc( array $args ): void {
		$action = $args[0] ?? 'sync';
		$sync   = $this->plugin->get( Sync::class );
		if ( 'status' === $action ) {
			$last = get_option( 'stalemender_gsc_last_sync' );
			\WP_CLI::log( $sync->ready() ? 'Search Console: connected.' : 'Search Console: not connected.' );
			if ( is_array( $last ) ) {
				\WP_CLI::log( sprintf( 'Last sync %s: %s', gmdate( 'Y-m-d H:i', (int) $last['at'] ), isset( $last['error'] ) ? 'ERROR ' . $last['error'] : sprintf( '%d posts matched, %d pages unmatched', $last['matched'], $last['unmatched'] ) ) );
			}
			return;
		}
		$result = $sync->run();
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}
		\WP_CLI::success( sprintf( 'Synced %d rows: %d posts matched, %d pages unmatched.', $result['rows'], $result['matched'], $result['unmatched'] ) );
	}

	/**
	 * Export.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc args.
	 */
	public function export( array $args, array $assoc ): void {
		$exporter = $this->plugin->get( CsvExporter::class );
		$query    = array();
		foreach ( array( 'band', 'status' ) as $k ) {
			if ( ! empty( $assoc[ $k ] ) ) {
				$query[ $k ] = (string) $assoc[ $k ];
			}
		}
		$csv = $exporter->to_string( $query );
		if ( ! empty( $assoc['file'] ) ) {
			// Only the file name is honoured: exports always land in uploads/stalemender/, never in an arbitrary path.
			$name = sanitize_file_name( basename( (string) $assoc['file'] ) );
			if ( '' === $name || ! preg_match( '/\.csv$/i', $name ) ) {
				\WP_CLI::error( 'Pass a .csv file name; the file is written to the uploads directory.' );
			}
			$uploads = wp_upload_dir();
			if ( ! empty( $uploads['error'] ) ) {
				\WP_CLI::error( 'The uploads directory is not available: ' . $uploads['error'] );
			}
			$dir = trailingslashit( $uploads['basedir'] ) . 'stalemender';
			if ( ! wp_mkdir_p( $dir ) ) {
				\WP_CLI::error( 'Could not create ' . $dir );
			}
			global $wp_filesystem;
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			if ( ! WP_Filesystem() || ! $wp_filesystem || ! $wp_filesystem->put_contents( $dir . '/' . $name, $csv, FS_CHMOD_FILE ) ) {
				\WP_CLI::error( 'Could not write ' . $dir . '/' . $name );
			}
			\WP_CLI::success( sprintf( 'Wrote %d rows to %s', max( 0, substr_count( $csv, "\n" ) - 1 ), $dir . '/' . $name ) );
			return;
		}
		\WP_CLI::line( $csv );
	}

	/**
	 * Review due.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc args.
	 */
	public function review_due( array $args, array $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		$state  = (string) ( $assoc['state'] ?? 'all' );
		$states = array(
			'overdue'  => ReviewSchedule::OVERDUE,
			'due_soon' => ReviewSchedule::DUE_SOON,
			'all'      => 'any',
		);
		if ( ! isset( $states[ $state ] ) ) {
			\WP_CLI::error( 'Unknown --state; use overdue, due_soon or all.' );
		}
		$rows = array();
		$this->plugin->get( ScoreRepository::class )->each(
			array(
				'review_state' => $states[ $state ],
				'orderby'      => 'review_due',
				'order'        => 'ASC',
			),
			static function ( $row ) use ( &$rows ) {
				$due    = $row['review_due'] ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $row['review_due'], wp_timezone() ) : false;
				$rows[] = array(
					'ID'         => (int) $row['post_id'],
					'title'      => (string) $row['post_title'],
					'type'       => (string) $row['post_type'],
					'review_due' => (string) $row['review_due'],
					'state'      => (string) $row['review_state'],
					'days'       => $due ? ReviewSchedule::days_until( $due ) : '',
				);
			}
		);
		$format = (string) ( $assoc['format'] ?? 'table' );
		if ( ! $rows && 'table' === $format ) {
			\WP_CLI::log( 'No posts match.' );
		}
		\WP_CLI\Utils\format_items( $format, $rows, array( 'ID', 'title', 'type', 'review_due', 'state', 'days' ) );
	}

	/**
	 * Review set.
	 *
	 * @param array $args Args.
	 */
	public function review_set( array $args ): void {
		$id   = (int) ( $args[0] ?? 0 );
		$post = get_post( $id );
		if ( ! $post ) {
			\WP_CLI::error( 'Post not found.' );
		}
		list( $valid, $months ) = ReviewSchedule::parse_override( (string) ( $args[1] ?? '' ) );
		if ( ! $valid || ! isset( $args[1] ) || '' === $args[1] ) {
			\WP_CLI::error( 'Use a number of months (' . implode( ', ', ReviewSchedule::MONTHS ) . '), "default" or "never".' );
		}
		$scores = $this->plugin->get( ScoreRepository::class );
		$scores->update( $id, array( 'review_months' => $months ) );
		$row   = $scores->add_review( (array) $scores->find( $id ) );
		$label = null === $months ? 'site default' : ( 0 === $months ? 'never' : sprintf( 'every %d months', $months ) );
		\WP_CLI::success( sprintf( 'Post #%d review schedule: %s. Next review: %s.', $id, $label, $row['review_due'] ? $row['review_due'] : 'none' ) );
	}

	/**
	 * Score.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc args.
	 */
	public function score( array $args, array $assoc ): void {
		$id      = (int) $args[0];
		$scanner = $this->plugin->get( Scanner::class );
		if ( ! get_post( $id ) ) {
			\WP_CLI::error( 'Post not found.' );
		}
		$result = ! empty( $assoc['save'] ) ? $scanner->scan( $id, false ) : $scanner->explain( $id );
		if ( ! $result ) {
			\WP_CLI::error( 'Post could not be scored (not published?).' );
		}
		\WP_CLI::log( sprintf( 'Post #%d "%s": %d/100 (%s)', $id, get_the_title( $id ), $result['score'], $result['band'] ) );
		if ( ! empty( $assoc['explain'] ) ) {
			$rows = array();
			foreach ( $result['signals'] as $sid => $s ) {
				$rows[] = array(
					'signal' => $sid,
					'label'  => $s['label'],
					'weight' => $s['weight'],
					'factor' => null === $s['factor'] ? 'n/a' : number_format( $s['factor'], 2 ),
					'points' => null === $s['points'] ? 'n/a' : $s['points'],
					'value'  => is_scalar( $s['value'] ) || null === $s['value'] ? (string) $s['value'] : wp_json_encode( $s['value'] ),
				);
			}
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'signal', 'label', 'weight', 'factor', 'points', 'value' ) );
		}
	}
}
