<?php
/**
 * Broken outbound links signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Lite outbound check result (null factor when not checked).
 */
class BrokenOutbound implements SignalInterface {

	/**
	 * Id.
	 */
	public function id(): string {
		return 'broken';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Outbound links working', 'stalemender' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		if ( null === $ctx->broken_outbound ) {
			return new SignalResult(
				null,
				null,
				array(
					'checked'  => false,
					'external' => count( $ctx->external_links ),
				)
			);
		}
		$n = $ctx->broken_outbound;
		return new SignalResult(
			0 === $n ? 1.0 : ( 1 === $n ? 0.5 : 0.0 ),
			$n,
			array(
				'checked'  => true,
				'broken'   => $n,
				'external' => count( $ctx->external_links ),
			)
		);
	}
}
