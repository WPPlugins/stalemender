<?php
/**
 * Word count signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Word count relative to the post-type median.
 */
class WordCount implements SignalInterface {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'words';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Length vs. typical', 'stalemender' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		$median = $ctx->median_words > 0 ? $ctx->median_words : 300;
		$ratio  = $ctx->word_count / $median;
		if ( $ratio >= 0.8 ) {
			$factor = 1.0;
		} elseif ( $ratio <= 0.3 ) {
			$factor = 0.0;
		} else {
			$factor = ( $ratio - 0.3 ) / 0.5;
		}
		return new SignalResult(
			$factor,
			$ctx->word_count,
			array(
				'words'  => $ctx->word_count,
				'median' => $median,
				'ratio'  => round( $ratio, 2 ),
			)
		);
	}
}
