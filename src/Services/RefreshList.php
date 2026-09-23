<?php
/**
 * Refresh list.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

use Stalemender\Db\ScoreRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Top-N posts to refresh next.
 */
class RefreshList {

	/**
	 * Scores.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param ScoreRepository $scores Scores.
	 * @param Settings        $settings Settings.
	 */
	public function __construct( ScoreRepository $scores, Settings $settings ) {
		$this->scores   = $scores;
		$this->settings = $settings;
	}

	/**
	 * Items.
	 *
	 * @param int|null $limit Limit override.
	 */
	public function items( ?int $limit = null ): array {
		$size = null === $limit ? (int) $this->settings->get( 'refresh_list_size', 10 ) : $limit;
		$size = (int) apply_filters( 'stalemender_refresh_list_size', max( 1, min( 100, $size ) ) );
		$gsc  = $this->scores->has_gsc_data();
		$rows = $this->scores->refresh_candidates( $size, $gsc );
		foreach ( $rows as &$row ) {
			$row['reasons'] = self::reasons( $row );
			$row['basis']   = $gsc ? 'traffic' : 'links';
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Short reasons for a row.
	 *
	 * @param array $row Row.
	 * @return string[]
	 */
	public static function reasons( array $row ): array {
		$out     = array();
		$signals = $row['signals'] ?? array();
		if ( isset( $signals['age']['details']['days'] ) && (int) $signals['age']['details']['days'] > 365 ) {
			/* translators: %d: days */
			$out[] = sprintf( __( 'Not updated in %d days', 'stalemender' ), (int) $signals['age']['details']['days'] );
		}
		if ( ! empty( $signals['traffic']['details']['decaying'] ) ) {
			/* translators: %s: percent */
			$out[] = sprintf( __( 'Search clicks down %s%%', 'stalemender' ), number_format_i18n( abs( (float) $signals['traffic']['details']['trend_pct'] ), 0 ) );
		}
		if ( (int) ( $row['outdated_mentions'] ?? 0 ) > 0 ) {
			/* translators: %d: count */
			$out[] = sprintf( _n( '%d outdated mention', '%d outdated mentions', (int) $row['outdated_mentions'], 'stalemender' ), (int) $row['outdated_mentions'] );
		}
		if ( 0 === (int) ( $row['inbound_links'] ?? 0 ) ) {
			$out[] = __( 'Orphan (no internal links)', 'stalemender' );
		}
		if ( isset( $signals['words']['details']['ratio'] ) && (float) $signals['words']['details']['ratio'] < 0.5 ) {
			$out[] = __( 'Thin content', 'stalemender' );
		}
		if ( ! empty( $signals['broken']['details']['broken'] ) ) {
			/* translators: %d: count */
			$out[] = sprintf( _n( '%d broken outbound link', '%d broken outbound links', (int) $signals['broken']['details']['broken'], 'stalemender' ), (int) $signals['broken']['details']['broken'] );
		}
		if ( ! empty( $signals['duplicate']['value'] ) ) {
			$out[] = __( 'Duplicate title', 'stalemender' );
		}
		if ( isset( $signals['meta']['value'] ) && ! $signals['meta']['value'] ) {
			$out[] = __( 'No meta description', 'stalemender' );
		}
		return array_slice( $out, 0, 4 );
	}
}
