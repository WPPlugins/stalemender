<?php
/**
 * Inbound links signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Internal inbound link count.
 */
class InboundLinks implements SignalInterface {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'inbound';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Internal links pointing here', 'stalemender' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		$n      = $ctx->inbound_links;
		$factor = 0 === $n ? 0.0 : ( 1 === $n ? 0.6 : ( 2 === $n ? 0.85 : 1.0 ) );
		return new SignalResult(
			$factor,
			$n,
			array(
				'inbound' => $n,
				'orphan'  => 0 === $n,
			)
		);
	}
}
