<?php
/**
 * Freshness score.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

use Stalemender\Services\Signals\Age;
use Stalemender\Services\Signals\BrokenOutbound;
use Stalemender\Services\Signals\DuplicateTitle;
use Stalemender\Services\Signals\InboundLinks;
use Stalemender\Services\Signals\MetaDescription;
use Stalemender\Services\Signals\OutdatedMentions;
use Stalemender\Services\Signals\SignalInterface;
use Stalemender\Services\Signals\Structure;
use Stalemender\Services\Signals\TrafficTrend;
use Stalemender\Services\Signals\WordCount;

defined( 'ABSPATH' ) || exit;

/**
 * Weighted sum of signal factors; weights of null-factor signals are redistributed.
 */
class Scorer {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Signals cache.
	 *
	 * @var SignalInterface[]|null
	 */
	private $signals = null;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Band for a score.
	 *
	 * @param int $score Score.
	 */
	public static function band( int $score ): string {
		if ( $score >= 75 ) {
			return 'fresh';
		}
		if ( $score >= 50 ) {
			return 'ageing';
		}
		if ( $score >= 25 ) {
			return 'stale';
		}
		return 'decayed';
	}

	/**
	 * Band labels.
	 */
	public static function band_labels(): array {
		return array(
			'fresh'   => __( 'Fresh', 'stalemender' ),
			'ageing'  => __( 'Ageing', 'stalemender' ),
			'stale'   => __( 'Stale', 'stalemender' ),
			'decayed' => __( 'Decayed', 'stalemender' ),
		);
	}

	/**
	 * Signals keyed by id (filterable).
	 *
	 * @return SignalInterface[]
	 */
	public function signals(): array {
		if ( null !== $this->signals ) {
			return $this->signals;
		}
		$list = array(
			new Age( (int) $this->settings->get( 'age_fresh_days', 180 ), (int) $this->settings->get( 'age_zero_days', 900 ) ),
			new TrafficTrend( (int) $this->settings->get( 'decay_threshold', 30 ), (int) $this->settings->get( 'decay_min_clicks', 50 ) ),
			new OutdatedMentions(),
			new WordCount(),
			new InboundLinks(),
			new Structure(),
			new MetaDescription(),
			new BrokenOutbound(),
			new DuplicateTitle(),
		);
		$list = (array) apply_filters( 'stalemender_signals', $list );
		$out  = array();
		foreach ( $list as $signal ) {
			if ( $signal instanceof SignalInterface ) {
				$out[ $signal->id() ] = $signal;
			}
		}
		$this->signals = $out;
		return $out;
	}

	/**
	 * Reset signal cache (settings changed).
	 */
	public function reset(): void {
		$this->signals = null;
	}

	/**
	 * Effective weights: settings weights + filter, zero for disabled signals.
	 *
	 * @return array<string,int>
	 */
	public function weights(): array {
		$weights = (array) $this->settings->get( 'weights', Settings::default_weights() );
		$enabled = (array) $this->settings->get( 'signals_enabled', array() );
		foreach ( $this->signals() as $id => $signal ) {
			if ( ! isset( $weights[ $id ] ) ) {
				$weights[ $id ] = 0;
			}
			if ( array_key_exists( $id, $enabled ) && ! $enabled[ $id ] ) {
				$weights[ $id ] = 0;
			}
		}
		return (array) apply_filters( 'stalemender_signal_weights', $weights );
	}

	/**
	 * Score a context.
	 *
	 * @param PostContext $ctx Context.
	 * @return array{score:int, band:string, signals:array}
	 */
	public function score( PostContext $ctx ): array {
		$weights = $this->weights();
		$results = array();
		$active  = 0.0;
		foreach ( $this->signals() as $id => $signal ) {
			$weight         = (float) ( $weights[ $id ] ?? 0 );
			$result         = $signal->compute( $ctx );
			$results[ $id ] = array(
				'label'   => $signal->label(),
				'weight'  => (int) $weight,
				'factor'  => $result->factor,
				'value'   => $result->value,
				'details' => $result->details,
				'points'  => null,
			);
			if ( null !== $result->factor && $weight > 0 ) {
				$active += $weight;
			}
		}
		$total = 0.0;
		foreach ( $results as $id => &$r ) {
			if ( null === $r['factor'] || $r['weight'] <= 0 || $active <= 0 ) {
				$r['points']    = null;
				$r['effective'] = 0;
				continue;
			}
			$effective      = $r['weight'] * 100 / $active;
			$r['effective'] = round( $effective, 1 );
			$r['points']    = round( $r['factor'] * $effective, 1 );
			$total         += $r['factor'] * $effective;
		}
		unset( $r );
		$score = (int) max( 0, min( 100, round( $total ) ) );
		$score = (int) apply_filters( 'stalemender_score_computed', $score, $ctx, $results );
		return array(
			'score'   => $score,
			'band'    => self::band( $score ),
			'signals' => $results,
		);
	}
}
