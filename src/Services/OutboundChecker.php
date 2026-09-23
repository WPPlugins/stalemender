<?php
/**
 * Lite outbound link check.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * HEAD up to 20 links per post, 7-day cache, per-host throttle, skip when outbound blocked.
 */
class OutboundChecker {

	const MAX_PER_POST = 20;
	const CACHE_TTL    = 7 * DAY_IN_SECONDS;

	/**
	 * Requests made in this batch.
	 *
	 * @var int
	 */
	private $budget;

	/**
	 * Last request time per host.
	 *
	 * @var array<string,float>
	 */
	private $hosts = array();

	/**
	 * Constructor.
	 *
	 * @param int $budget Max requests for this run.
	 */
	public function __construct( int $budget = 100 ) {
		$this->budget = $budget;
	}

	/**
	 * Count broken links among URLs; null when nothing could be checked.
	 *
	 * @param string[] $urls URLs.
	 */
	public function count_broken( array $urls ): ?int {
		if ( ! $urls || get_option( 'stalemender_outbound_blocked' ) ) {
			return null;
		}
		$urls    = array_slice( array_values( array_unique( $urls ) ), 0, self::MAX_PER_POST );
		$broken  = 0;
		$checked = 0;
		foreach ( $urls as $url ) {
			$status = $this->status( $url );
			if ( null === $status ) {
				continue;
			}
			++$checked;
			if ( $status >= 400 || 0 === $status ) {
				++$broken;
			}
		}
		return $checked > 0 ? $broken : null;
	}

	/**
	 * Cached HTTP status (0 = connection error, null = not checked).
	 *
	 * @param string $url URL.
	 */
	public function status( string $url ): ?int {
		$key    = 'stalemender_ol_' . md5( $url );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		if ( $this->budget <= 0 ) {
			return null;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return null;
		}
		if ( isset( $this->hosts[ $host ] ) && microtime( true ) - $this->hosts[ $host ] < 1.0 ) {
			usleep( 300000 );
		}
		--$this->budget;
		$this->hosts[ $host ] = microtime( true );
		$args                 = (array) apply_filters(
			'stalemender_http_args',
			array(
				'timeout'            => 5,
				'redirection'        => 3,
				'user-agent'         => 'Mozilla/5.0 (compatible; Stalemender/' . STALEMENDER_VERSION . '; +' . home_url( '/' ) . ')',
				'sslverify'          => true,
				// Links come from post content, so anyone who can publish chooses the target. Never let that reach loopback, private or link-local addresses, including via redirects.
				'reject_unsafe_urls' => true,
			),
			$url
		);
		$response             = wp_safe_remote_head( $url, $args );
		if ( is_wp_error( $response ) ) {
			$this->note_failure();
			$status = 0;
		} else {
			$status = (int) wp_remote_retrieve_response_code( $response );
			if ( in_array( $status, array( 403, 405, 501 ), true ) ) {
				$get = wp_safe_remote_get( $url, array_merge( $args, array( 'limit_response_size' => 20000 ) ) );
				if ( ! is_wp_error( $get ) ) {
					$status = (int) wp_remote_retrieve_response_code( $get );
				}
			}
			if ( in_array( $status, array( 403, 429, 503 ), true ) ) {
				$status = 200; // Bot-blocked hosts are not "broken".
			}
			$this->failures = 0;
		}
		set_transient( $key, $status, 0 === $status ? HOUR_IN_SECONDS : self::CACHE_TTL );
		return $status;
	}

	/**
	 * Consecutive failures.
	 *
	 * @var int
	 */
	private $failures = 0;

	/**
	 * Flag outbound HTTP as blocked after repeated connection errors.
	 */
	private function note_failure(): void {
		++$this->failures;
		if ( $this->failures >= 5 ) {
			update_option( 'stalemender_outbound_blocked', time(), false );
		}
	}
}
