<?php
/**
 * Audit scan orchestration.
 *
 * @package Stalemender
 */

namespace Stalemender\Jobs;

use Stalemender\Db\LinkRepository;
use Stalemender\Db\ScanRepository;
use Stalemender\Db\ScoreRepository;
use Stalemender\Services\OutboundChecker;
use Stalemender\Services\Scanner;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * State lives in option stalemender_scan_state: scan_id, ids (pending), batch, status, started.
 */
class ScanManager {

	const STATE = 'stalemender_scan_state';
	const HOOK  = 'stalemender_audit_batch';

	/**
	 * Option used as a mutex around run_batch().
	 */
	const LOCK = 'stalemender_batch_lock';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Scores.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * Links.
	 *
	 * @var LinkRepository
	 */
	private $links;

	/**
	 * Scanner.
	 *
	 * @var Scanner
	 */
	private $scanner;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param ScanRepository  $scans Scans.
	 * @param ScoreRepository $scores Scores.
	 * @param LinkRepository  $links Links.
	 * @param Scanner         $scanner Scanner.
	 */
	public function __construct( Settings $settings, ScanRepository $scans, ScoreRepository $scores, LinkRepository $links, Scanner $scanner ) {
		$this->settings = $settings;
		$this->scans    = $scans;
		$this->scores   = $scores;
		$this->links    = $links;
		$this->scanner  = $scanner;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action(
			self::HOOK,
			function () {
				$this->run_batch();
			}
		);
		add_action( 'save_post', array( $this, 'on_save_post' ), 20, 3 );
		add_action( 'deleted_post', array( $this, 'on_deleted_post' ) );
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
	}

	/**
	 * State.
	 */
	public function state(): array {
		$state = get_option( self::STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Save state.
	 *
	 * @param array $state State.
	 */
	private function save_state( array $state ): void {
		update_option( self::STATE, $state, false );
	}

	/**
	 * Is a scan running?
	 */
	public function is_running(): bool {
		$state = $this->state();
		return isset( $state['status'] ) && 'running' === $state['status'];
	}

	/**
	 * Start a scan.
	 *
	 * @param bool $async Queue batches (false = caller drives run_batch).
	 * @return int|\WP_Error Scan id.
	 */
	public function start( bool $async = true ) {
		if ( $this->is_running() ) {
			return new \WP_Error( 'stalemender_scan_running', __( 'An audit is already running.', 'stalemender' ) );
		}
		$ids = $this->scanner->eligible_ids();
		if ( ! $ids ) {
			return new \WP_Error( 'stalemender_nothing', __( 'No published content matches the audited post types.', 'stalemender' ) );
		}
		$scan_id = $this->scans->create( count( $ids ) );
		$this->scanner->reset();
		$this->save_state(
			array(
				'scan_id'  => $scan_id,
				'ids'      => $ids,
				'batch'    => (int) $this->settings->get( 'batch_size', 50 ),
				'status'   => 'running',
				'started'  => time(),
				'failures' => 0,
			)
		);
		delete_option( 'stalemender_outbound_blocked' );
		if ( $async ) {
			Queue::enqueue( self::HOOK );
		}
		return $scan_id;
	}

	/**
	 * Cancel.
	 */
	public function cancel(): bool {
		$state = $this->state();
		if ( empty( $state['scan_id'] ) ) {
			return false;
		}
		$this->scans->update(
			(int) $state['scan_id'],
			array(
				'status'      => 'cancelled',
				'finished_at' => current_time( 'mysql', true ),
			)
		);
		delete_option( self::STATE );
		Queue::cancel( self::HOOK );
		return true;
	}

	/**
	 * Run one batch (Action Scheduler callback).
	 *
	 * @return int Posts processed.
	 */
	public function run_batch(): int {
		$state = $this->state();
		if ( empty( $state['scan_id'] ) || 'running' !== ( $state['status'] ?? '' ) ) {
			return 0;
		}
		// The browser fallback and the Action Scheduler runner can both call this for the same
		// batch. add_option() is an INSERT, so only one of them gets the lock; a lock older than
		// the largest possible time budget is treated as abandoned.
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( time() - (int) get_option( self::LOCK ) < 120 ) {
				return 0;
			}
			update_option( self::LOCK, time(), false );
		}
		try {
			return $this->run_batch_locked( $state );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Body of run_batch(), executed while holding the lock.
	 *
	 * @param array $state Current scan state.
	 */
	private function run_batch_locked( array $state ): int {
		$size  = max( 10, (int) ( $state['batch'] ?? 50 ) );
		$ids   = array_splice( $state['ids'], 0, $size );
		$start = microtime( true );
		$limit = self::time_budget();
		$done  = 0;
		$this->scanner->set_outbound_checker( new OutboundChecker( 100 ) );
		foreach ( $ids as $i => $id ) {
			$this->scanner->scan( (int) $id, true );
			++$done;
			if ( microtime( true ) - $start > $limit ) {
				// Push the rest back and halve the batch if enabled.
				$state['ids'] = array_merge( array_slice( $ids, $i + 1 ), $state['ids'] );
				if ( $this->settings->get( 'batch_auto', true ) ) {
					$state['batch'] = max( 10, (int) floor( $size / 2 ) );
				}
				break;
			}
		}
		$this->scanner->set_outbound_checker( null );
		$this->scans->increment_done( (int) $state['scan_id'], $done );
		if ( $state['ids'] ) {
			$this->save_state( $state );
			Queue::enqueue( self::HOOK );
		} else {
			$this->finish( (int) $state['scan_id'] );
		}
		return $done;
	}

	/**
	 * Run all batches synchronously (CLI/tests).
	 *
	 * @param callable|null $progress Receives (done,total).
	 */
	public function run_sync( ?callable $progress = null ): int {
		$total = 0;
		$guard = 0;
		while ( $this->is_running() && $guard++ < 100000 ) {
			$n      = $this->run_batch();
			$total += $n;
			Queue::cancel( self::HOOK );
			if ( $progress ) {
				$state = $this->state();
				$scan  = ! empty( $state['scan_id'] ) ? $this->scans->find( (int) $state['scan_id'] ) : $this->scans->latest();
				$progress( $scan ? $scan['done'] : $total, $scan ? $scan['total'] : $total );
			}
		}
		return $total;
	}

	/**
	 * Finish: recompute inbound-dependent scores, summary, history.
	 *
	 * @param int $scan_id Scan.
	 */
	private function finish( int $scan_id ): void {
		$this->scores->delete_orphans();
		$this->scanner->refresh_inbound();
		$summary = $this->scores->summary();
		$this->scans->update(
			$scan_id,
			array(
				'status'      => 'done',
				'finished_at' => current_time( 'mysql', true ),
				'avg_score'   => $summary['avg'],
				'band_counts' => $summary['bands'],
			)
		);
		delete_option( self::STATE );
		$this->scans->prune( 24 );
		do_action( 'stalemender_after_audit', $scan_id, $summary );
	}

	/**
	 * Status payload for UI/CLI.
	 */
	public function status(): array {
		$state = $this->state();
		$scan  = ! empty( $state['scan_id'] ) ? $this->scans->find( (int) $state['scan_id'] ) : $this->scans->latest();
		return array(
			'running'          => $this->is_running(),
			'scan'             => $scan,
			'done'             => $scan ? $scan['done'] : 0,
			'total'            => $scan ? $scan['total'] : 0,
			'batch'            => (int) ( $state['batch'] ?? $this->settings->get( 'batch_size', 50 ) ),
			'pending'          => Queue::has_pending( self::HOOK ),
			'outbound_blocked' => (bool) get_option( 'stalemender_outbound_blocked' ),
		);
	}

	/**
	 * Seconds per batch.
	 */
	public static function time_budget(): float {
		$max = (int) ini_get( 'max_execution_time' );
		$max = $max > 0 ? $max : 30;
		return (float) apply_filters( 'stalemender_batch_time_budget', max( 5, min( 25, $max * 0.6 ) ) );
	}

	/**
	 * Re-score a post on save (debounced through the queue).
	 *
	 * @param int   $post_id Post.
	 * @param mixed $post Post.
	 * @param bool  $update Update.
	 */
	public function on_save_post( $post_id, $post, $update ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}
		if ( ! apply_filters( 'stalemender_rescore_on_save', true, $post_id ) ) {
			return;
		}
		if ( ! $this->scanner->is_eligible( (int) $post_id ) ) {
			if ( $this->scores->find( (int) $post_id ) ) {
				$this->scores->delete( (int) $post_id );
				$this->links->remove( (int) $post_id );
			}
			return;
		}
		$this->scanner->reset();
		$this->scanner->scan( (int) $post_id, false );
	}

	/**
	 * Unpublish.
	 *
	 * @param string $new_status New.
	 * @param string $old_status Old.
	 * @param mixed  $post Post.
	 */
	public function on_transition( $new_status, $old_status, $post ): void {
		if ( 'publish' === $old_status && 'publish' !== $new_status && $post instanceof \WP_Post ) {
			$this->scores->delete( (int) $post->ID );
			$this->links->remove( (int) $post->ID );
		}
	}

	/**
	 * Delete.
	 *
	 * @param int $post_id Post.
	 */
	public function on_deleted_post( $post_id ): void {
		$this->scores->delete( (int) $post_id );
		$this->links->remove( (int) $post_id );
	}
}
