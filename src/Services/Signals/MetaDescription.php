<?php
/**
 * Meta description signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Meta description present.
 */
class MetaDescription implements SignalInterface {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'meta';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Meta description', 'stalemender' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		$present = '' !== trim( $ctx->meta_description );
		return new SignalResult( $present ? 1.0 : 0.0, $present, array( 'length' => mb_strlen( $ctx->meta_description ) ) );
	}
}
