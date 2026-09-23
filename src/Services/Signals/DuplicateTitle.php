<?php
/**
 * Duplicate title signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Duplicate title / H1 / near-duplicate slug.
 */
class DuplicateTitle implements SignalInterface {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'duplicate';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Unique title', 'stalemender' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		$dup = $ctx->duplicates['title'] || $ctx->duplicates['h1'] || $ctx->duplicates['slug'];
		return new SignalResult( $dup ? 0.0 : 1.0, $dup, $ctx->duplicates );
	}
}
