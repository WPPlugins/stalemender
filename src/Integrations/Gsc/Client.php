<?php
/**
 * Search Console API client.
 *
 * @package Stalemender
 */

namespace Stalemender\Integrations\Gsc;

defined( 'ABSPATH' ) || exit;

/**
 * Calls searchanalytics.query with pagination.
 */
class Client {

	const API = 'https://www.googleapis.com/webmasters/v3/sites/';

	/**
	 * Auth.
	 *
	 * @var ServiceAccountAuth
	 */
	private $auth;

	/**
	 * Constructor.
	 *
	 * @param ServiceAccountAuth $auth Auth.
	 */
	public function __construct( ServiceAccountAuth $auth ) {
		$this->auth = $auth;
	}

	/**
	 * Properties the service account can see.
	 *
	 * @return array|\WP_Error list of siteUrl strings.
	 */
	public function sites() {
		$data = $this->request( 'https://www.googleapis.com/webmasters/v3/sites', null );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array_values(
			array_map(
				static function ( $s ) {
					return (string) ( $s['siteUrl'] ?? '' );
				},
				(array) ( $data['siteEntry'] ?? array() )
			)
		);
	}

	/**
	 * Page-level clicks/impressions/position for a date range.
	 *
	 * @param string $property Property (sc-domain:example.com or https://example.com/).
	 * @param string $start Y-m-d.
	 * @param string $end Y-m-d.
	 * @return array|\WP_Error rows: page, clicks, impressions, position.
	 */
	public function query( string $property, string $start, string $end ) {
		$rows      = array();
		$start_row = 0;
		$limit     = 25000;
		do {
			$data = $this->request(
				self::API . rawurlencode( $property ) . '/searchAnalytics/query',
				array(
					'startDate'  => $start,
					'endDate'    => $end,
					'dimensions' => array( 'page' ),
					'rowLimit'   => $limit,
					'startRow'   => $start_row,
					'dataState'  => 'final',
				)
			);
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$batch       = (array) ( $data['rows'] ?? array() );
			$batch_count = count( $batch );
			foreach ( $batch as $r ) {
				$row = array(
					'page'        => (string) ( $r['keys'][0] ?? '' ),
					'clicks'      => (int) ( $r['clicks'] ?? 0 ),
					'impressions' => (int) ( $r['impressions'] ?? 0 ),
					'position'    => (float) ( $r['position'] ?? 0 ),
				);
				$row = apply_filters( 'stalemender_gsc_row', $row );
				if ( is_array( $row ) && '' !== $row['page'] ) {
					$rows[] = $row;
				}
			}
			$start_row += $limit;
		} while ( $batch_count === $limit && $start_row < 250000 );
		return $rows;
	}

	/**
	 * Authenticated request.
	 *
	 * @param string     $url URL.
	 * @param array|null $body JSON body (POST) or null (GET).
	 * @return array|\WP_Error
	 */
	private function request( string $url, ?array $body ) {
		$token = $this->auth->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
			$response     = wp_remote_post( $url, $args );
		} else {
			$response = wp_remote_get( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$msg = is_array( $data ) && isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			if ( 403 === $code ) {
				/* translators: 1: error, 2: service account email */
				$msg = sprintf( __( '%1$s. Make sure %2$s is added as a user on the Search Console property.', 'stalemender' ), $msg, ServiceAccountAuth::email() );
			}
			return new \WP_Error( 'stalemender_gsc_http', $msg, array( 'status' => $code ) );
		}
		return $data;
	}
}
