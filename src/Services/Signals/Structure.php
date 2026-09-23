<?php
/**
 * Structure signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Has H2s and images (content image or featured image).
 */
class Structure implements SignalInterface {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'structure';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Structure (headings, images)', 'stalemender' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		$has_h2  = $ctx->h2_count > 0;
		$has_img = $ctx->image_count > 0 || $ctx->has_featured;
		return new SignalResult(
			( $has_h2 ? 0.5 : 0 ) + ( $has_img ? 0.5 : 0 ),
			array(
				'h2'     => $ctx->h2_count,
				'images' => $ctx->image_count,
			),
			array(
				'h2_count'     => $ctx->h2_count,
				'image_count'  => $ctx->image_count,
				'has_featured' => $ctx->has_featured,
			)
		);
	}
}
