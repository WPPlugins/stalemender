<?php
/**
 * Traffic trend signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * GSC click trend; null when no data.
 */
class TrafficTrend implements SignalInterface {

	/**
	 * Decay threshold percent.
	 *
	 * @var int
	 */
	private $threshold;

	/**
	 * Minimum prior clicks.
	 *
	 * @var int
	 */
	private $min_clicks;

	/**
	 * Constructor.
	 *
	 * @param int $threshold Threshold.
	 * @param int $min_clicks Min clicks.
	 */
	public function __construct( int $threshold = 30, int $min_clicks = 50 ) {
		$this->threshold  = max( 1, $threshold );
		$this->min_clicks = max( 0, $min_clicks );
	}

	/**
	 * Id.
	 */
	public function id(): string {
		return 'traffic';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Search traffic trend', 'stalemender' );
	}

	/**
	 * Trend percent from two click counts.
	 *
	 * @param int $now Clicks.
	 * @param int $prev Previous clicks.
	 */
	public static function trend( int $now, int $prev ): ?float {
		if ( $prev <= 0 ) {
			return $now > 0 ? 100.0 : null;
		}
		return round( ( $now - $prev ) * 100 / $prev, 2 );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		if ( ! is_array( $ctx->gsc ) || ! isset( $ctx->gsc['clicks_28'] ) ) {
			return new SignalResult( null, null, array( 'has_data' => false ) );
		}
		$now   = (int) $ctx->gsc['clicks_28'];
		$prev  = (int) ( $ctx->gsc['clicks_prev_28'] ?? 0 );
		$trend = self::trend( $now, $prev );
		if ( null === $trend ) {
			$factor = 1.0;
		} elseif ( $trend >= 0 ) {
			$factor = 1.0;
		} elseif ( $trend <= -2 * $this->threshold ) {
			$factor = 0.0;
		} else {
			$factor = 1 - ( -$trend / ( 2 * $this->threshold ) );
		}
		$decaying = null !== $trend && $trend <= -$this->threshold && $prev >= $this->min_clicks;
		return new SignalResult(
			$factor,
			$trend,
			array(
				'has_data'    => true,
				'clicks'      => $now,
				'prev'        => $prev,
				'trend_pct'   => $trend,
				'decaying'    => $decaying,
				'impressions' => (int) ( $ctx->gsc['impressions_28'] ?? 0 ),
				'position'    => isset( $ctx->gsc['position_28'] ) ? (float) $ctx->gsc['position_28'] : null,
			)
		);
	}
}
