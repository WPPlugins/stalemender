<?php
/**
 * Signal contract.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * A signal turns a PostContext into a factor 0..1 plus details.
 */
interface SignalInterface {

	/**
	 * Id (matches weights key).
	 */
	public function id(): string;

	/**
	 * Label.
	 */
	public function label(): string;

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 * @return SignalResult
	 */
	public function compute( PostContext $ctx ): SignalResult;
}
