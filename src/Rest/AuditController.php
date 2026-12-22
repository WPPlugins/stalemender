<?php
/**
 * Audit REST endpoints.
 *
 * @package Stalemender
 */

namespace Stalemender\Rest;

use Stalemender\Db\LinkRepository;
use Stalemender\Db\NoteRepository;
use Stalemender\Db\ScoreRepository;
use Stalemender\Services\CsvExporter;
use Stalemender\Services\RefreshList;
use Stalemender\Services\ReviewSchedule;
use Stalemender\Services\SavedViews;
use Stalemender\Services\Scanner;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * /audit, /posts/{id}, notes, views, summary, export.
 */
class AuditController extends BaseController {

	/**
	 * Scores.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * Notes.
	 *
	 * @var NoteRepository
	 */
	private $notes;

	/**
	 * Links.
	 *
	 * @var LinkRepository
	 */
	private $links;

	/**
	 * Scanner.
	 *
	 * @var Scanner
	 */
	private $scanner;

	/**
	 * Refresh list.
	 *
	 * @var RefreshList
	 */
	private $list;

	/**
	 * Views.
	 *
	 * @var SavedViews
	 */
	private $views;

	/**
	 * Exporter.
	 *
	 * @var CsvExporter
	 */
	private $exporter;

	/**
	 * Constructor.
	 *
	 * @param ScoreRepository $scores Scores.
	 * @param NoteRepository  $notes Notes.
	 * @param LinkRepository  $links Links.
	 * @param Scanner         $scanner Scanner.
	 * @param RefreshList     $refresh_list List.
	 * @param SavedViews      $views Views.
	 * @param CsvExporter     $exporter Exporter.
	 */
	public function __construct( ScoreRepository $scores, NoteRepository $notes, LinkRepository $links, Scanner $scanner, RefreshList $refresh_list, SavedViews $views, CsvExporter $exporter ) {
		$this->scores   = $scores;
		$this->notes    = $notes;
		$this->links    = $links;
		$this->scanner  = $scanner;
		$this->list     = $refresh_list;
		$this->views    = $views;
		$this->exporter = $exporter;
	}

	/**
	 * Query args shared by /audit and /export.csv.
	 */
	private static function filter_args(): array {
		$args = array();
		foreach ( array( 'post_type', 'band', 'status', 'assignee', 'author', 'category', 'search', 'modified_from', 'modified_to', 'trend', 'min_score', 'max_score', 'orderby', 'order' ) as $k ) {
			$args[ $k ] = array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			);
		}
		$args['review_state'] = array(
			'type'              => 'string',
			'enum'              => array( ReviewSchedule::OVERDUE, ReviewSchedule::DUE_SOON, ReviewSchedule::SCHEDULED, ReviewSchedule::NONE ),
			'sanitize_callback' => 'rest_parse_request_arg', // Validates against the enum.
		);
		$args['post_type']    = array(
			'type'              => array( 'string', 'array' ),
			'sanitize_callback' => static function ( $v ) {
				return array_map( 'sanitize_key', is_array( $v ) ? $v : explode( ',', (string) $v ) );
			},
		);
		return $args;
	}

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route(
			'/audit',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'audit' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array_merge(
					self::filter_args(),
					array(
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 50,
							'minimum' => 1,
							'maximum' => 200,
						),
					)
				),
			)
		);
		$this->route(
			'/posts/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_post' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'patch_post' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'status'           => array(
							'type' => 'string',
							'enum' => ScoreRepository::STATUSES,
						),
						'assignee'         => array( 'type' => array( 'integer', 'null' ) ),
						'reviewed'         => array( 'type' => 'boolean' ),
						'review_months'    => array( 'validate_callback' => array( __CLASS__, 'validate_review_months' ) ),
						'ignored_mentions' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);
		$this->route(
			'/posts/(?P<id>\d+)/rescan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rescan' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		$this->route(
			'/posts/(?P<id>\d+)/notes',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'add_note' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'body' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		$this->route(
			'/notes/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_note' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		$this->route(
			'/bulk',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'bulk' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'ids'           => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
					),
					'status'        => array(
						'type' => 'string',
						'enum' => ScoreRepository::STATUSES,
					),
					'assignee'      => array( 'type' => array( 'integer', 'null' ) ),
					'reviewed'      => array( 'type' => 'boolean' ),
					'review_months' => array( 'validate_callback' => array( __CLASS__, 'validate_review_months' ) ),
				),
			)
		);
		$this->route(
			'/views',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_views' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_view' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'name'    => array(
							'type'     => 'string',
							'required' => true,
						),
						'filters' => array(
							'type'     => 'object',
							'required' => true,
						),
						'id'      => array( 'type' => 'string' ),
					),
				),
			)
		);
		$this->route(
			'/views/(?P<id>[a-zA-Z0-9\-]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_view' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		$this->route(
			'/summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'summary' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		$this->route(
			'/export.csv',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => self::filter_args(),
			)
		);
		$this->route(
			'/meta',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'meta' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/**
	 * Validate a review_months override (months, "default", "never" or null).
	 *
	 * @param mixed $value Value.
	 * @return true|\WP_Error
	 */
	public static function validate_review_months( $value ) {
		if ( ReviewSchedule::parse_override( $value )[0] ) {
			return true;
		}
		/* translators: %s: allowed month counts */
		return new \WP_Error( 'rest_invalid_param', sprintf( __( 'Use "default", "never" or one of these month counts: %s.', 'stalemender' ), implode( ', ', ReviewSchedule::MONTHS ) ), array( 'status' => 400 ) );
	}

	/**
	 * Decorate a row for the UI.
	 *
	 * @param array $row Row.
	 */
	public static function decorate( array $row ): array {
		$author                 = isset( $row['post_author'] ) ? get_userdata( (int) $row['post_author'] ) : false;
		$assign                 = ! empty( $row['assignee'] ) ? get_userdata( (int) $row['assignee'] ) : false;
		$type                   = isset( $row['post_type'] ) ? get_post_type_object( $row['post_type'] ) : null;
		$row['permalink']       = get_permalink( $row['post_id'] );
		$row['edit_link']       = get_edit_post_link( $row['post_id'], 'raw' );
		$row['author_name']     = $author ? $author->display_name : '';
		$row['assignee_name']   = $assign ? $assign->display_name : '';
		$row['post_type_label'] = $type ? $type->labels->singular_name : ( $row['post_type'] ?? '' );
		$row['modified_human']  = isset( $row['post_modified_gmt'] ) ? human_time_diff( (int) strtotime( $row['post_modified_gmt'] . ' UTC' ) ) : '';
		$row['reasons']         = RefreshList::reasons( $row );
		$due                    = ! empty( $row['review_due'] ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $row['review_due'], wp_timezone() ) : false;
		$row['review_days']     = $due ? ReviewSchedule::days_until( $due ) : null;
		return $row;
	}

	/**
	 * GET /audit.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function audit( \WP_REST_Request $request ): \WP_REST_Response {
		$args = array();
		foreach ( array_keys( self::filter_args() ) as $k ) {
			$v = $request->get_param( $k );
			if ( null !== $v && '' !== $v && array() !== $v ) {
				$args[ $k ] = $v;
			}
		}
		$args['page']     = (int) $request->get_param( 'page' );
		$args['per_page'] = (int) $request->get_param( 'per_page' );
		$result           = $this->scores->query( $args );
		return $this->paged( array_map( array( __CLASS__, 'decorate' ), $result['items'] ), $result['total'] );
	}

	/**
	 * GET /posts/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_post( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$row  = $this->scores->find( $id );
		$post = get_post( $id );
		if ( ! $row || ! $post ) {
			return new \WP_Error( 'stalemender_not_found', __( 'Post not in the audit.', 'stalemender' ), array( 'status' => 404 ) );
		}
		$row['post_title']        = $post->post_title;
		$row['post_type']         = $post->post_type;
		$row['post_author']       = (int) $post->post_author;
		$row['post_modified_gmt'] = $post->post_modified_gmt;
		$row                      = self::decorate( $this->scores->add_review( $row ) );
		$row['review_default']    = $this->scores->schedule()->site_months()[ $post->post_type ] ?? 0;
		$row['notes']             = $this->notes->for_post( $id );
		$row['inbound']           = $this->links->inbound( $id );
		$row['mentions']          = $this->scanner->mentions( $id );
		$row['ignored_mentions']  = array_values( array_filter( (array) get_post_meta( $id, '_stalemender_ignored_mentions', true ) ) );
		return new \WP_REST_Response( $row );
	}

	/**
	 * PATCH /posts/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function patch_post( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! get_post( $id ) ) {
			return new \WP_Error( 'stalemender_not_found', __( 'Post not found.', 'stalemender' ), array( 'status' => 404 ) );
		}
		$data = $this->workflow_data( $request, $id );
		if ( $request->has_param( 'ignored_mentions' ) ) {
			$list = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $request->get_param( 'ignored_mentions' ) ) ) ) );
			update_post_meta( $id, '_stalemender_ignored_mentions', $list );
			$data['_rescan'] = true;
		}
		if ( $data ) {
			$rescan = ! empty( $data['_rescan'] );
			unset( $data['_rescan'] );
			if ( $data ) {
				$this->scores->update( $id, $data );
			}
			if ( $rescan || isset( $data['reviewed_at'] ) ) {
				$this->scanner->scan( $id, false );
			}
		}
		return $this->get_post( $request );
	}

	/**
	 * Workflow columns from request + status-change note.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param int              $id Post.
	 */
	private function workflow_data( \WP_REST_Request $request, int $id ): array {
		$data = array();
		if ( $request->has_param( 'status' ) ) {
			$status         = (string) $request->get_param( 'status' );
			$data['status'] = $status;
			$row            = $this->scores->find( $id );
			if ( ! $row || $row['status'] !== $status ) {
				/* translators: 1: old status, 2: new status */
				$this->notes->add( $id, sprintf( __( 'Status changed from %1$s to %2$s', 'stalemender' ), $row ? $row['status'] : 'none', $status ), 'status_change' );
			}
			if ( 'reviewed' === $status ) {
				$data['reviewed_at'] = current_time( 'mysql', true );
			}
		}
		if ( $request->has_param( 'assignee' ) ) {
			$assignee         = $request->get_param( 'assignee' );
			$data['assignee'] = null === $assignee || 0 === (int) $assignee ? null : (int) $assignee;
		}
		if ( $request->has_param( 'reviewed' ) && $request->get_param( 'reviewed' ) ) {
			$data['reviewed_at'] = current_time( 'mysql', true );
			if ( ! isset( $data['status'] ) ) {
				$data['status'] = 'reviewed';
			}
		}
		if ( $request->has_param( 'review_months' ) ) {
			$data['review_months'] = ReviewSchedule::parse_override( $request->get_param( 'review_months' ) )[1];
		}
		return $data;
	}

	/**
	 * POST /posts/{id}/rescan.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rescan( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->scanner->is_eligible( $id ) ) {
			return new \WP_Error( 'stalemender_not_eligible', __( 'This post is excluded from the audit.', 'stalemender' ), array( 'status' => 400 ) );
		}
		$this->scanner->set_outbound_checker( new \Stalemender\Services\OutboundChecker( 20 ) );
		$this->scanner->scan( $id, true );
		$this->scanner->set_outbound_checker( null );
		return $this->get_post( $request );
	}

	/**
	 * POST /posts/{id}/notes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_note( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$body = trim( wp_kses_post( (string) $request->get_param( 'body' ) ) );
		if ( '' === $body ) {
			return new \WP_Error( 'stalemender_empty', __( 'Note cannot be empty.', 'stalemender' ), array( 'status' => 400 ) );
		}
		if ( ! get_post( $id ) ) {
			return new \WP_Error( 'stalemender_not_found', __( 'Post not found.', 'stalemender' ), array( 'status' => 404 ) );
		}
		$note_id = $this->notes->add( $id, $body, 'note' );
		return new \WP_REST_Response(
			array(
				'id'    => $note_id,
				'notes' => $this->notes->for_post( $id ),
			),
			201
		);
	}

	/**
	 * DELETE /notes/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete_note( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'deleted' => $this->notes->delete( (int) $request['id'] ) ) );
	}

	/**
	 * POST /bulk.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk( \WP_REST_Request $request ) {
		$ids  = array_filter( array_map( 'intval', (array) $request->get_param( 'ids' ) ) );
		$data = array();
		if ( $request->has_param( 'status' ) ) {
			$data['status'] = (string) $request->get_param( 'status' );
			if ( 'reviewed' === $data['status'] ) {
				$data['reviewed_at'] = current_time( 'mysql', true );
			}
		}
		if ( $request->has_param( 'assignee' ) ) {
			$a                = $request->get_param( 'assignee' );
			$data['assignee'] = null === $a || 0 === (int) $a ? null : (int) $a;
		}
		if ( $request->has_param( 'reviewed' ) && $request->get_param( 'reviewed' ) ) {
			$data['reviewed_at'] = current_time( 'mysql', true );
			$data['status']      = $data['status'] ?? 'reviewed';
		}
		if ( $request->has_param( 'review_months' ) ) {
			$data['review_months'] = ReviewSchedule::parse_override( $request->get_param( 'review_months' ) )[1];
		}
		if ( ! $ids || ! $data ) {
			return new \WP_Error( 'stalemender_bad_request', __( 'Nothing to update.', 'stalemender' ), array( 'status' => 400 ) );
		}
		$n = $this->scores->bulk_update( $ids, $data );
		if ( isset( $data['status'] ) ) {
			foreach ( $ids as $id ) {
				/* translators: %s: status */
				$this->notes->add( $id, sprintf( __( 'Status set to %s (bulk)', 'stalemender' ), $data['status'] ), 'status_change' );
			}
		}
		if ( isset( $data['reviewed_at'] ) ) {
			foreach ( $ids as $id ) {
				$this->scanner->scan( $id, false );
			}
		}
		return new \WP_REST_Response( array( 'updated' => $n ) );
	}

	/**
	 * GET /views.
	 */
	public function get_views(): \WP_REST_Response {
		return new \WP_REST_Response( $this->views->all() );
	}

	/**
	 * POST /views.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function save_view( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( $this->views->save( (string) $request->get_param( 'name' ), (array) $request->get_param( 'filters' ), (string) $request->get_param( 'id' ) ), 201 );
	}

	/**
	 * DELETE /views/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete_view( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'deleted' => $this->views->delete( (string) $request['id'] ) ) );
	}

	/**
	 * GET /summary.
	 */
	public function summary(): \WP_REST_Response {
		$scans   = new \Stalemender\Db\ScanRepository();
		$history = array_map(
			static function ( $s ) {
				return array(
					'id'    => $s['id'],
					'date'  => $s['finished_at'],
					'avg'   => $s['avg_score'],
					'bands' => $s['band_counts'],
				);
			},
			$scans->history( 12 )
		);
		$usage   = ( new \Stalemender\Db\AiUsageRepository() )->totals( 30 );
		return new \WP_REST_Response(
			array(
				'summary'      => $this->scores->summary(),
				'review'       => array_merge( array( 'enabled' => $this->scores->has_review_schedule() ), $this->scores->review_counts() ),
				'history'      => $history,
				'refresh_list' => array_map( array( __CLASS__, 'decorate' ), $this->list->items() ),
				'gsc'          => array(
					'has_data'  => $this->scores->has_gsc_data(),
					'last_sync' => get_option( 'stalemender_gsc_last_sync', null ),
				),
				'ai_usage'     => $usage,
				'labels'       => \Stalemender\Services\Scorer::band_labels(),
			)
		);
	}

	/**
	 * GET /meta: post types, users, categories, statuses for filters.
	 */
	public function meta(): \WP_REST_Response {
		$settings = new Settings();
		$types    = array();
		foreach ( $settings->post_types() as $t ) {
			$obj     = get_post_type_object( $t );
			$types[] = array(
				'slug'  => $t,
				'label' => $obj ? $obj->labels->singular_name : $t,
			);
		}
		$users = array();
		foreach ( get_users(
			array(
				'capability' => 'edit_posts',
				'number'     => 200,
				'fields'     => array( 'ID', 'display_name' ),
			)
		) as $u ) {
			$users[] = array(
				'id'   => (int) $u->ID,
				'name' => $u->display_name,
			);
		}
		$cats  = array();
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'number'     => 300,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $c ) {
			$cats[] = array(
				'id'   => (int) $c->term_id,
				'name' => $c->name,
			);
		}
		return new \WP_REST_Response(
			array(
				'post_types'     => $types,
				'users'          => $users,
				'categories'     => $cats,
				'statuses'       => ScoreRepository::STATUSES,
				'bands'          => \Stalemender\Services\Scorer::band_labels(),
				'ai_enabled'     => ( new \Stalemender\Ai\Client( $settings ) )->ready(),
				'review_months'  => $this->scores->schedule()->site_months(),
				'review_choices' => ReviewSchedule::MONTHS,
			)
		);
	}

	/**
	 * GET /export.csv (streams).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function export( \WP_REST_Request $request ) {
		$args = array();
		foreach ( array_keys( self::filter_args() ) as $k ) {
			$v = $request->get_param( $k );
			if ( null !== $v && '' !== $v && array() !== $v ) {
				$args[ $k ] = $v;
			}
		}
		if ( defined( 'STALEMENDER_TESTS' ) && STALEMENDER_TESTS ) {
			$response = new \WP_REST_Response( $this->exporter->to_string( $args ) );
			$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
			return $response;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="stalemender-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$this->exporter->write( $out, $args );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
