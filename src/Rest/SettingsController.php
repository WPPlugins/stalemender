<?php
/**
 * Settings + GSC REST endpoints.
 *
 * @package Stalemender
 */

namespace Stalemender\Rest;

use Stalemender\Integrations\Gsc\Client as GscClient;
use Stalemender\Integrations\Gsc\ServiceAccountAuth;
use Stalemender\Integrations\Gsc\Sync;
use Stalemender\Services\Crypto;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * /settings, /gsc/*.
 */
class SettingsController extends BaseController {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * GSC client.
	 *
	 * @var GscClient
	 */
	private $gsc;

	/**
	 * Sync.
	 *
	 * @var Sync
	 */
	private $sync;

	/**
	 * Constructor.
	 *
	 * @param Settings  $settings Settings.
	 * @param GscClient $gsc Client.
	 * @param Sync      $sync Sync.
	 */
	public function __construct( Settings $settings, GscClient $gsc, Sync $sync ) {
		$this->settings = $settings;
		$this->gsc      = $gsc;
		$this->sync     = $sync;
	}

	/**
	 * Permission: manage_options.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function permission( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'stalemender_forbidden', __( 'You are not allowed to do that.', 'stalemender' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route(
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
		$this->route(
			'/gsc/credentials',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'store_credentials' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'json' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'clear_credentials' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
		$this->route(
			'/gsc/sites',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'sites' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		$this->route(
			'/gsc/sync',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_sync' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/**
	 * Public settings view (no secrets).
	 */
	private function view(): array {
		$all                      = Settings::get_all();
		$all['ai_key_hint']       = Crypto::ai_key_hint();
		$all['gsc_connected']     = null !== ServiceAccountAuth::credentials();
		$all['gsc_account_email'] = ServiceAccountAuth::email();
		$all['gsc_last_sync']     = get_option( 'stalemender_gsc_last_sync', null );
		$all['gsc_unmatched']     = get_option( 'stalemender_gsc_unmatched', array() );
		// Lets the AI tab offer the providers connected under Settings → Connectors (WordPress 7.0+).
		$all['ai_core_supported'] = \Stalemender\Ai\Client::core_supported();
		$all['connectors_url']    = admin_url( 'options-connectors.php' );
		return $all;
	}

	/**
	 * GET /settings.
	 */
	public function get(): \WP_REST_Response {
		return new \WP_REST_Response( $this->view() );
	}

	/**
	 * POST /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function save( \WP_REST_Request $request ): \WP_REST_Response {
		$params = (array) $request->get_json_params();
		if ( ! $params ) {
			$params = (array) $request->get_body_params();
		}
		if ( array_key_exists( 'ai_key', $params ) ) {
			$key = trim( (string) $params['ai_key'] );
			if ( '' !== $key ) {
				Crypto::store_ai_key( $key );
			}
			unset( $params['ai_key'] );
		}
		if ( ! empty( $params['ai_key_clear'] ) ) {
			Crypto::store_ai_key( '' );
			unset( $params['ai_key_clear'] );
		}
		$this->settings->save( $params );
		return new \WP_REST_Response( $this->view() );
	}

	/**
	 * POST /gsc/credentials.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function store_credentials( \WP_REST_Request $request ) {
		$result = ServiceAccountAuth::store( (string) $request->get_param( 'json' ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		return new \WP_REST_Response( $this->view(), 201 );
	}

	/**
	 * DELETE /gsc/credentials.
	 */
	public function clear_credentials(): \WP_REST_Response {
		ServiceAccountAuth::clear();
		$this->settings->save( array( 'gsc_enabled' => false ) );
		return new \WP_REST_Response( $this->view() );
	}

	/**
	 * GET /gsc/sites.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function sites() {
		$sites = $this->gsc->sites();
		if ( is_wp_error( $sites ) ) {
			$sites->add_data( array( 'status' => 502 ) );
			return $sites;
		}
		return new \WP_REST_Response( array( 'sites' => $sites ) );
	}

	/**
	 * POST /gsc/sync.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run_sync() {
		$result = $this->sync->run();
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 502 ) );
			return $result;
		}
		return new \WP_REST_Response( $result );
	}
}
