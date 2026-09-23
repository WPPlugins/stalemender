<?php
/**
 * Daily housekeeping.
 *
 * @package Stalemender
 */

namespace Stalemender\Jobs;

use Stalemender\Db\NoteRepository;
use Stalemender\Db\ScanRepository;
use Stalemender\Db\ScoreRepository;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Orphan rows, old status-change notes, old scans, stale outbound-blocked flag.
 */
class PruneJob {

	const HOOK = 'stalemender_prune';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Scores.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * Notes.
	 *
	 * @var NoteRepository
	 */
	private $notes;

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param ScoreRepository $scores Scores.
	 * @param NoteRepository  $notes Notes.
	 * @param ScanRepository  $scans Scans.
	 */
	public function __construct( Settings $settings, ScoreRepository $scores, NoteRepository $notes, ScanRepository $scans ) {
		$this->settings = $settings;
		$this->scores   = $scores;
		$this->notes    = $notes;
		$this->scans    = $scans;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action(
			self::HOOK,
			function () {
				$this->run();
			}
		);
	}

	/**
	 * Run.
	 */
	public function run(): array {
		$days    = max( 7, (int) $this->settings->get( 'retention_days', 90 ) );
		$out     = array(
			'orphans' => $this->scores->delete_orphans(),
			'notes'   => $this->notes->prune( $days ),
			'scans'   => $this->scans->prune( 24 ),
		);
		$blocked = (int) get_option( 'stalemender_outbound_blocked', 0 );
		if ( $blocked && time() - $blocked > DAY_IN_SECONDS ) {
			delete_option( 'stalemender_outbound_blocked' );
		}
		return $out;
	}

	/**
	 * Schedule.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Unschedule.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
