<?php
/**
 * Weekly digest email.
 *
 * @package Stalemender
 */

namespace Stalemender\Jobs;

use Stalemender\Db\ScanRepository;
use Stalemender\Db\ScoreRepository;
use Stalemender\Services\RefreshList;
use Stalemender\Services\ReviewSchedule;
use Stalemender\Services\Scorer;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Monday 08:00 site time.
 */
class DigestJob {

	const HOOK = 'stalemender_digest';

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
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Refresh list.
	 *
	 * @var RefreshList
	 */
	private $list;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param ScoreRepository $scores Scores.
	 * @param ScanRepository  $scans Scans.
	 * @param RefreshList     $refresh_list List.
	 */
	public function __construct( Settings $settings, ScoreRepository $scores, ScanRepository $scans, RefreshList $refresh_list ) {
		$this->settings = $settings;
		$this->scores   = $scores;
		$this->scans    = $scans;
		$this->list     = $refresh_list;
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
	 * Build the email payload.
	 */
	public function build(): array {
		$summary = $this->scores->summary();
		$history = $this->scans->history( 2 );
		$prev    = count( $history ) >= 2 ? $history[0] : null;
		$last    = $history ? end( $history ) : null;
		return array(
			'summary' => $summary,
			'labels'  => Scorer::band_labels(),
			'delta'   => $prev && $last && null !== $prev['avg_score'] && null !== $last['avg_score'] ? round( $last['avg_score'] - $prev['avg_score'], 1 ) : null,
			'items'   => $this->list->items( 10 ),
			'decayed' => $this->scores->query(
				array(
					'band'     => 'decayed',
					'per_page' => 5,
					'orderby'  => 'score',
					'order'    => 'ASC',
				)
			)['items'],
			'url'     => admin_url( 'admin.php?page=stalemender-audit' ),
			'review'  => $this->review(),
		);
	}

	/**
	 * Review schedule section: counts and up to 10 overdue posts, most overdue first. Null when nothing has a schedule.
	 */
	public function review(): ?array {
		if ( ! $this->scores->has_review_schedule() ) {
			return null;
		}
		$items = $this->scores->query(
			array(
				'review_state' => ReviewSchedule::OVERDUE,
				'orderby'      => 'review_due',
				'order'        => 'ASC',
				'per_page'     => 10,
			)
		)['items'];
		foreach ( $items as &$item ) {
			$due                 = $item['review_due'] ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $item['review_due'], wp_timezone() ) : false;
			$item['review_days'] = $due ? ReviewSchedule::days_until( $due ) : null;
		}
		unset( $item );
		return array_merge(
			$this->scores->review_counts(),
			array(
				'items' => $items,
				'url'   => admin_url( 'admin.php?page=stalemender-audit&review_state=' . ReviewSchedule::OVERDUE ),
			)
		);
	}

	/**
	 * Render HTML.
	 *
	 * @param array $data Data.
	 */
	public function render( array $data ): string {
		ob_start();
		$stalemender_data = $data;
		include STALEMENDER_DIR . 'templates/email-digest.php';
		return (string) ob_get_clean();
	}

	/**
	 * Send.
	 *
	 * @param bool $force Send even when disabled.
	 */
	public function run( bool $force = false ): bool {
		if ( ! $force && ! $this->settings->get( 'digest_email', false ) ) {
			return false;
		}
		$data = $this->build();
		if ( 0 === $data['summary']['total'] ) {
			return false;
		}
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Stalemender weekly digest', 'stalemender' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		return wp_mail( $this->settings->recipients(), $subject, $this->render( $data ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Next Monday 08:00 site time.
	 */
	public static function next_run(): int {
		$next = new \DateTimeImmutable( 'next monday 08:00', wp_timezone() );
		return $next->getTimestamp();
	}

	/**
	 * Schedule.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( self::next_run(), 'weekly', self::HOOK );
		}
	}

	/**
	 * Unschedule.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
