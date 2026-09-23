<?php
/**
 * Nightly GSC sync.
 *
 * @package Stalemender
 */

namespace Stalemender\Jobs;

use Stalemender\Integrations\Gsc\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * Cron at ~03:00 site time.
 */
class GscSyncJob {

	const HOOK = 'stalemender_gsc_sync';

	/**
	 * Sync.
	 *
	 * @var Sync
	 */
	private $sync;

	/**
	 * Constructor.
	 *
	 * @param Sync $sync Sync.
	 */
	public function __construct( Sync $sync ) {
		$this->sync = $sync;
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
	 *
	 * @return array|\WP_Error
	 */
	public function run() {
		if ( ! $this->sync->ready() ) {
			return new \WP_Error( 'stalemender_gsc_disabled', 'disabled' );
		}
		return $this->sync->run();
	}

	/**
	 * Next 03:00 in site timezone as UTC timestamp.
	 */
	public static function next_run(): int {
		$tz   = wp_timezone();
		$next = new \DateTimeImmutable( 'tomorrow 03:00', $tz );
		return $next->getTimestamp();
	}

	/**
	 * Schedule.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( self::next_run(), 'daily', self::HOOK );
		}
	}

	/**
	 * Unschedule.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
