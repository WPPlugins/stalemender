<?php
/**
 * Dashboard widget.
 *
 * @package Stalemender
 */

namespace Stalemender\Admin;

use Stalemender\Db\ScoreRepository;
use Stalemender\Services\RefreshList;
use Stalemender\Services\Scorer;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * "Refresh next" widget on the WP dashboard.
 */
class DashboardWidget {

	/**
	 * Scores.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * List.
	 *
	 * @var RefreshList
	 */
	private $list;

	/**
	 * Constructor.
	 *
	 * @param ScoreRepository $scores Scores.
	 * @param RefreshList     $refresh_list List.
	 */
	public function __construct( ScoreRepository $scores, RefreshList $refresh_list ) {
		$this->scores = $scores;
		$this->list   = $refresh_list;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
	}

	/**
	 * Register.
	 */
	public function register(): void {
		if ( current_user_can( Settings::capability( 'widget' ) ) ) {
			wp_add_dashboard_widget( 'stalemender_widget', __( 'Stalemender — refresh next', 'stalemender' ), array( $this, 'render' ) );
		}
	}

	/**
	 * Render.
	 */
	public function render(): void {
		$stalemender_summary = $this->scores->summary();
		$stalemender_items   = $this->list->items( 5 );
		$stalemender_labels  = Scorer::band_labels();
		$stalemender_review  = $this->scores->has_review_schedule() ? $this->scores->review_counts() : null;
		include STALEMENDER_DIR . 'templates/dashboard-widget.php';
	}
}
