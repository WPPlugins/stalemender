<?php
/**
 * GSC sync.
 *
 * @package Stalemender
 */

namespace Stalemender\Integrations\Gsc;

use Stalemender\Db\ScoreRepository;
use Stalemender\Services\LinkIndexer;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Pulls two 28-day windows and stores per-post click data.
 */
class Sync {

	/**
	 * Client.
	 *
	 * @var Client
	 */
	private $client;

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
	 * Indexer.
	 *
	 * @var LinkIndexer
	 */
	private $indexer;

	/**
	 * Constructor.
	 *
	 * @param Client          $client Client.
	 * @param Settings        $settings Settings.
	 * @param ScoreRepository $scores Scores.
	 * @param LinkIndexer     $indexer Indexer.
	 */
	public function __construct( Client $client, Settings $settings, ScoreRepository $scores, LinkIndexer $indexer ) {
		$this->client   = $client;
		$this->settings = $settings;
		$this->scores   = $scores;
		$this->indexer  = $indexer;
	}

	/**
	 * Enabled + configured?
	 */
	public function ready(): bool {
		return (bool) $this->settings->get( 'gsc_enabled', false ) && '' !== (string) $this->settings->get( 'gsc_property', '' ) && null !== ServiceAccountAuth::credentials();
	}

	/**
	 * Date windows: [today-31, today-3] and [today-59, today-31].
	 *
	 * @param int|null $now Timestamp.
	 * @return array{current:array{0:string,1:string}, previous:array{0:string,1:string}}
	 */
	public static function windows( ?int $now = null ): array {
		$now = $now ? $now : time();
		return array(
			'current'  => array( gmdate( 'Y-m-d', $now - 31 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $now - 3 * DAY_IN_SECONDS ) ),
			'previous' => array( gmdate( 'Y-m-d', $now - 59 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $now - 32 * DAY_IN_SECONDS ) ),
		);
	}

	/**
	 * Run.
	 *
	 * @return array|\WP_Error matched, unmatched, rows.
	 */
	public function run() {
		if ( ! $this->ready() ) {
			return new \WP_Error( 'stalemender_gsc_disabled', __( 'Search Console is not connected.', 'stalemender' ) );
		}
		$property = (string) $this->settings->get( 'gsc_property' );
		$win      = self::windows();
		$current  = $this->client->query( $property, $win['current'][0], $win['current'][1] );
		if ( is_wp_error( $current ) ) {
			update_option(
				'stalemender_gsc_last_sync',
				array(
					'at'    => time(),
					'error' => $current->get_error_message(),
				),
				false
			);
			return $current;
		}
		$previous = $this->client->query( $property, $win['previous'][0], $win['previous'][1] );
		if ( is_wp_error( $previous ) ) {
			update_option(
				'stalemender_gsc_last_sync',
				array(
					'at'    => time(),
					'error' => $previous->get_error_message(),
				),
				false
			);
			return $previous;
		}
		$result = $this->apply( $current, $previous );
		update_option(
			'stalemender_gsc_last_sync',
			array(
				'at'        => time(),
				'matched'   => $result['matched'],
				'unmatched' => $result['unmatched'],
				'rows'      => $result['rows'],
			),
			false
		);
		update_option( 'stalemender_gsc_unmatched', array_slice( $result['unmatched_pages'], 0, 50 ), false );
		return $result;
	}

	/**
	 * Map rows to posts and store.
	 *
	 * @param array $current Current window rows.
	 * @param array $previous Previous window rows.
	 */
	public function apply( array $current, array $previous ): array {
		$by_post   = array();
		$unmatched = array();
		$this->indexer->reset();
		foreach ( array(
			'current'  => $current,
			'previous' => $previous,
		) as $which => $rows ) {
			foreach ( $rows as $row ) {
				$post_id = $this->indexer->resolve( (string) $row['page'] );
				if ( ! $post_id ) {
					if ( 'current' === $which && $row['clicks'] > 0 ) {
						$unmatched[ $row['page'] ] = $row['clicks'];
					}
					continue;
				}
				if ( ! isset( $by_post[ $post_id ] ) ) {
					$by_post[ $post_id ] = array(
						'clicks_28'      => 0,
						'clicks_prev_28' => 0,
						'impressions_28' => 0,
						'position_sum'   => 0.0,
						'position_n'     => 0,
					);
				}
				if ( 'current' === $which ) {
					$by_post[ $post_id ]['clicks_28']      += (int) $row['clicks'];
					$by_post[ $post_id ]['impressions_28'] += (int) $row['impressions'];
					$by_post[ $post_id ]['position_sum']   += (float) $row['position'] * max( 1, (int) $row['impressions'] );
					$by_post[ $post_id ]['position_n']     += max( 1, (int) $row['impressions'] );
				} else {
					$by_post[ $post_id ]['clicks_prev_28'] += (int) $row['clicks'];
				}
			}
		}
		$matched = 0;
		foreach ( $by_post as $post_id => $d ) {
			$position = $d['position_n'] > 0 ? round( $d['position_sum'] / $d['position_n'], 2 ) : null;
			$trend    = \Stalemender\Services\Signals\TrafficTrend::trend( $d['clicks_28'], $d['clicks_prev_28'] );
			$this->scores->update(
				(int) $post_id,
				array(
					'clicks_28'      => $d['clicks_28'],
					'clicks_prev_28' => $d['clicks_prev_28'],
					'impressions_28' => $d['impressions_28'],
					'position_28'    => $position,
					'trend_pct'      => $trend,
				)
			);
			++$matched;
		}
		arsort( $unmatched );
		return array(
			'matched'         => $matched,
			'unmatched'       => count( $unmatched ),
			'unmatched_pages' => array_keys( $unmatched ),
			'rows'            => count( $current ) + count( $previous ),
		);
	}
}
