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
use Stalemender\Services\Settings;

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
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Client          $client Client.
	 * @param Scanner         $scanner Scanner.
	 * @param ScoreRepository $scores Scores.
	 * @param NoteRepository  $notes Notes.
	 * @param Settings        $settings Settings.
	 */
	public function __construct( Client $client, Scanner $scanner, ScoreRepository $scores, NoteRepository $notes, Settings $settings ) {
		$this->client   = $client;
		$this->scanner  = $scanner;
		$this->scores   = $scores;
		$this->notes    = $notes;
		$this->settings = $settings;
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
			return new \WP_Error( 'stalemender_ai_disabled', __( 'AI assist is off. Enable it and add an API key under Settings → AI assist.', 'stalemender' ), array( 'status' => 400 ) );
		}
		$explain  = $this->scanner->explain( $id );
		$row      = $this->scores->find( $id );
		$system   = RefreshBrief::system();
		$user     = RefreshBrief::user( $explain['context'], $row ? $row : $explain );
		$tokens   = Client::estimate_tokens( $system . $user );
		$provider = (string) $this->settings->get( 'ai_provider', 'openai' );
		if ( $request->get_param( 'estimate' ) ) {
			return new \WP_REST_Response(
				array(
					'tokens'   => $tokens,
					'cost'     => Client::estimate_cost( $tokens, $provider ),
					'provider' => $provider,
				)
			);
		}
		$result = $this->client->complete( $system, $user, array( 'max_tokens' => 900 ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 502 ) );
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
