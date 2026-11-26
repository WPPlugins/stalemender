<?php
/**
 * AI brief endpoint.
 *
 * @package Stalemender
 */

namespace Stalemender\Rest;

use Stalemender\Ai\Client;
use Stalemender\Ai\Prompts\RefreshBrief;
use Stalemender\Db\NoteRepository;
use Stalemender\Db\ScoreRepository;
use Stalemender\Services\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * POST /posts/{id}/ai-brief (estimate=1 returns tokens/cost only).
 */
class AiController extends BaseController {

	/**
	 * Client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Scanner.
	 *
	 * @var Scanner
	 */
	private $scanner;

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
	 * Constructor.
	 *
	 * @param Client          $client Client.
	 * @param Scanner         $scanner Scanner.
	 * @param ScoreRepository $scores Scores.
	 * @param NoteRepository  $notes Notes.
	 */
	public function __construct( Client $client, Scanner $scanner, ScoreRepository $scores, NoteRepository $notes ) {
		$this->client  = $client;
		$this->scanner = $scanner;
		$this->scores  = $scores;
		$this->notes   = $notes;
	}

	/**
	 * Routes.
	 */
	public function register_routes(): void {
		$this->route(
			'/posts/(?P<id>\d+)/ai-brief',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'brief' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'estimate' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Handler.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function brief( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post ) {
			return new \WP_Error( 'stalemender_not_found', __( 'Post not found.', 'stalemender' ), array( 'status' => 404 ) );
		}
		if ( ! $this->client->ready() ) {
			return new \WP_Error( 'stalemender_ai_disabled', __( 'AI assist is off or not set up. Turn it on and choose a provider under Stalemender → Settings → AI assist.', 'stalemender' ), array( 'status' => 400 ) );
		}
		$provider = $this->client->provider();
		if ( Client::CORE === $provider && $request->get_param( 'estimate' ) && ! $this->client->connector_ready() ) {
			return new \WP_Error( 'stalemender_ai_no_connector', __( 'No AI provider that can generate text is connected. Set one up under Settings → Connectors, or choose another provider under Stalemender → Settings → AI assist.', 'stalemender' ), array( 'status' => 400 ) );
		}
		$explain = $this->scanner->explain( $id );
		$row     = $this->scores->find( $id );
		$system  = RefreshBrief::system();
		$user    = RefreshBrief::user( $explain['context'], $row ? $row : $explain );
		$tokens  = Client::estimate_tokens( $system . $user );
		if ( $request->get_param( 'estimate' ) ) {
			return new \WP_REST_Response(
				array(
					'tokens'   => $tokens,
					// The connected provider and model are chosen by WordPress, so there is no price to estimate.
					'cost'     => Client::CORE === $provider ? null : Client::estimate_cost( $tokens, $provider ),
					'provider' => $provider,
				)
			);
		}
		$result = $this->client->complete( $system, $user, array( 'max_tokens' => 900 ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 'stalemender_ai_no_connector' === $result->get_error_code() ? 400 : 502 ) );
			return $result;
		}
		Client::log_usage( 'refresh_brief', $result );
		$note_id = $this->notes->add( $id, $result->text, 'ai_brief' );
		return new \WP_REST_Response(
			array(
				'note_id'    => $note_id,
				'text'       => $result->text,
				'tokens_in'  => $result->tokens_in,
				'tokens_out' => $result->tokens_out,
				'notes'      => $this->notes->for_post( $id ),
			),
			201
		);
	}
}
