<?php
/**
 * Scan REST endpoints.
 *
 * @package Stalemender
 */

namespace Stalemender\Rest;

use Stalemender\Db\ScanRepository;
use Stalemender\Jobs\ScanManager;

defined( 'ABSPATH' ) || exit;

/**
 * /scan.
 */
class ScanController extends BaseController {

	/**
	 * Manager.
	 *
	 * @var ScanManager
	 */
	private $manager;

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Constructor.
	 *
	 * @param ScanManager    $manager Manager.
	 * @param ScanRepository $scans Scans.
	 */
	public function __construct( ScanManager $manager, ScanRepository $scans ) {
		$this->manager = $manager;
		$this->scans   = $scans;
	}

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route(
			'/scan',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'status' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'start' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
		$this->route(
			'/scan/run-batch',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_batch' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		$this->route(
			'/scan/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_scan' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'cancel' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
	}

	/**
	 * GET /scan.
	 */
	public function status(): \WP_REST_Response {
		return new \WP_REST_Response( $this->manager->status() );
	}

	/**
	 * POST /scan.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start() {
		$id = $this->manager->start( true );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 409 ) );
			return $id;
		}
		return new \WP_REST_Response( array_merge( array( 'scan_id' => $id ), $this->manager->status() ), 202 );
	}

	/**
	 * POST /scan/run-batch (browser-driven fallback when cron is slow).
	 */
	public function run_batch(): \WP_REST_Response {
		$n = $this->manager->run_batch();
		return new \WP_REST_Response( array_merge( array( 'processed' => $n ), $this->manager->status() ) );
	}

	/**
	 * GET /scan/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_scan( \WP_REST_Request $request ) {
		$scan = $this->scans->find( (int) $request['id'] );
		if ( ! $scan ) {
			return new \WP_Error( 'stalemender_not_found', __( 'Scan not found.', 'stalemender' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( $scan );
	}

	/**
	 * DELETE /scan/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function cancel( \WP_REST_Request $request ) {
		$state = $this->manager->state();
		if ( empty( $state['scan_id'] ) || (int) $state['scan_id'] !== (int) $request['id'] ) {
			return new \WP_Error( 'stalemender_not_running', __( 'That scan is not running.', 'stalemender' ), array( 'status' => 409 ) );
		}
		$this->manager->cancel();
		return new \WP_REST_Response( $this->manager->status() );
	}
}
