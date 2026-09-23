<?php
/**
 * Age signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Days since modified (or reviewed).
 */
class Age implements SignalInterface {

	/**
	 * Fresh threshold days.
	 *
	 * @var int
	 */
	private $fresh;

	/**
	 * Zero threshold days.
	 *
	 * @var int
	 */
	private $zero;

	/**
	 * Constructor.
	 *
	 * @param int $fresh Fresh days.
	 * @param int $zero Zero days.
	 */
	public function __construct( int $fresh = 180, int $zero = 900 ) {
		$this->fresh = max( 1, $fresh );
		$this->zero  = max( $this->fresh + 1, $zero );
	}

	/**
	 * Id.
	 */
	public function id(): string {
		return 'age';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Age since update', 'stalemender' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		$modified = (int) strtotime( $ctx->post->post_modified_gmt . ' UTC' );
		$reviewed = $ctx->reviewed_at ? (int) strtotime( $ctx->reviewed_at . ' UTC' ) : 0;
		$since    = max( $modified, $reviewed );
		$days     = max( 0, (int) floor( ( time() - $since ) / DAY_IN_SECONDS ) );
		if ( $days <= $this->fresh ) {
			$factor = 1.0;
		} elseif ( $days >= $this->zero ) {
			$factor = 0.0;
		} else {
			$factor = 1 - ( $days - $this->fresh ) / ( $this->zero - $this->fresh );
		}
		return new SignalResult(
			$factor,
			$days,
			array(
				'days'     => $days,
				'basis'    => $reviewed >= $modified && $reviewed > 0 ? 'reviewed' : 'modified',
				'modified' => $ctx->post->post_modified_gmt,
			)
		);
	}
}
