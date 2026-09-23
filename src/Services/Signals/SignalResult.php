<?php
/**
 * Signal result.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

defined( 'ABSPATH' ) || exit;

/**
 * Factor 0..1 (null = no data, weight redistributed), raw value, human details.
 */
final class SignalResult {

	/**
	 * Factor.
	 *
	 * @var float|null
	 */
	public $factor;

	/**
	 * Raw value.
	 *
	 * @var mixed
	 */
	public $value;

	/**
	 * Details.
	 *
	 * @var array
	 */
	public $details;

	/**
	 * Constructor.
	 *
	 * @param float|null $factor Factor.
	 * @param mixed      $value Value.
	 * @param array      $details Details.
	 */
	public function __construct( ?float $factor, $value = null, array $details = array() ) {
		$this->factor  = null === $factor ? null : max( 0.0, min( 1.0, $factor ) );
		$this->value   = $value;
		$this->details = $details;
	}
}
