<?php
/**
 * REST base.
 *
 * @package Stalemender
 */

namespace Stalemender\Rest;

use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shared helpers.
 */
abstract class BaseController {

	const NAMESPACE = 'stalemender/v1';

	/**
	 * Register routes.
	 */
	abstract public function register_routes(): void;

	/**
	 * Permission: manage_options by default.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function permission( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST signature.
		if ( ! current_user_can( Settings::capability( 'rest' ) ) ) {
			return new \WP_Error( 'stalemender_forbidden', __( 'You are not allowed to do that.', 'stalemender' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * Route helper.
	 *
	 * @param string $route Route.
	 * @param array  $args Args.
	 */
	protected function route( string $route, array $args ): void {
		register_rest_route( self::NAMESPACE, $route, $args );
	}

	/**
	 * Paged response with total headers.
	 *
	 * @param array $items Items.
	 * @param int   $total Total.
	 * @param array $extra Extra fields.
	 */
	protected function paged( array $items, int $total, array $extra = array() ): \WP_REST_Response {
		$response = new \WP_REST_Response(
			array_merge(
				array(
					'items' => $items,
					'total' => $total,
				),
				$extra
			)
		);
		$response->header( 'X-WP-Total', (string) $total );
		return $response;
	}
}
