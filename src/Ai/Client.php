<?php
/**
 * AI client.
 *
 * @package Stalemender
 */

namespace Stalemender\Ai;

use Stalemender\Services\Crypto;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * BYO-key completion over OpenAI, Anthropic, Gemini or an OpenAI-compatible endpoint.
 */
class Client {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings|null $settings Settings.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings ? $settings : new Settings();
	}

	/**
	 * Default model per provider.
	 *
	 * @param string $provider Provider.
	 */
	public static function default_model( string $provider ): string {
		switch ( $provider ) {
			case 'anthropic':
				return 'claude-haiku-4-5';
			case 'gemini':
				return 'gemini-2.0-flash';
			default:
				return 'gpt-4o-mini';
		}
	}

	/**
	 * Whether AI is usable.
	 */
	public function ready(): bool {
		return (bool) $this->settings->get( 'ai_enabled', false ) && '' !== Crypto::ai_key();
	}

	/**
	 * Rough token estimate.
	 *
	 * @param string $text Text.
	 */
	public static function estimate_tokens( string $text ): int {
		return (int) ceil( strlen( $text ) / 4 );
	}

	/**
	 * Complete.
	 *
	 * @param string $system System prompt.
	 * @param string $user User prompt.
	 * @param array  $opts max_tokens, temperature.
	 * @return AiResult|\WP_Error
	 */
	public function complete( string $system, string $user, array $opts = array() ) {
		if ( ! $this->ready() ) {
			return new \WP_Error( 'stalemender_ai_disabled', __( 'AI assist is not configured. Add an API key in Settings → AI assist.', 'stalemender' ) );
		}
		$provider = (string) $this->settings->get( 'ai_provider', 'openai' );
		$model    = (string) $this->settings->get( 'ai_model', '' );
		$model    = $model ? $model : self::default_model( $provider );
		$key      = Crypto::ai_key();
		$max      = (int) ( $opts['max_tokens'] ?? 700 );

		switch ( $provider ) {
			case 'anthropic':
				$url     = 'https://api.anthropic.com/v1/messages';
				$headers = array(
					'x-api-key'         => $key,
					'anthropic-version' => '2023-06-01',
					'content-type'      => 'application/json',
				);
				$body    = array(
					'model'      => $model,
					'max_tokens' => $max,
					'system'     => $system,
					'messages'   => array(
						array(
							'role'    => 'user',
							'content' => $user,
						),
					),
				);
				break;
			case 'gemini':
				$url     = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
				$headers = array(
					'x-goog-api-key' => $key,
					'content-type'   => 'application/json',
				);
				$body    = array(
					'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
					'contents'          => array(
						array(
							'role'  => 'user',
							'parts' => array( array( 'text' => $user ) ),
						),
					),
					'generationConfig'  => array( 'maxOutputTokens' => $max ),
				);
				break;
			case 'compatible':
				$base    = rtrim( (string) $this->settings->get( 'ai_base_url', '' ), '/' );
				$url     = ( $base ? $base : 'https://api.openai.com/v1' ) . '/chat/completions';
				$headers = array(
					'Authorization' => 'Bearer ' . $key,
					'content-type'  => 'application/json',
				);
				$body    = self::openai_body( $model, $system, $user, $max );
				break;
			default:
				$url     = 'https://api.openai.com/v1/chat/completions';
				$headers = array(
					'Authorization' => 'Bearer ' . $key,
					'content-type'  => 'application/json',
				);
				$body    = self::openai_body( $model, $system, $user, $max );
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout'            => 45,
				'redirection'        => 2,
				'reject_unsafe_urls' => 'compatible' !== $provider,
				'user-agent'         => 'Stalemender/' . STALEMENDER_VERSION,
				'headers'            => $headers,
				'body'               => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$msg = is_array( $data ) && isset( $data['error']['message'] ) ? $data['error']['message'] : ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : 'HTTP ' . $code );
			return new \WP_Error( 'stalemender_ai_http', sprintf( /* translators: %s: error */ __( 'AI provider error: %s', 'stalemender' ), $msg ) );
		}
		return $this->parse( $provider, $data );
	}

	/**
	 * OpenAI-style body.
	 *
	 * @param string $model Model.
	 * @param string $system System.
	 * @param string $user User.
	 * @param int    $max Max tokens.
	 */
	private static function openai_body( string $model, string $system, string $user, int $max ): array {
		return array(
			'model'      => $model,
			'max_tokens' => $max,
			'messages'   => array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $user,
				),
			),
		);
	}

	/**
	 * Parse a provider response.
	 *
	 * @param string $provider Provider.
	 * @param array  $data Data.
	 * @return AiResult|\WP_Error
	 */
	private function parse( string $provider, array $data ) {
		switch ( $provider ) {
			case 'anthropic':
				$text = '';
				foreach ( (array) ( $data['content'] ?? array() ) as $part ) {
					if ( isset( $part['text'] ) ) {
						$text .= $part['text'];
					}
				}
				return new AiResult( trim( $text ), (int) ( $data['usage']['input_tokens'] ?? 0 ), (int) ( $data['usage']['output_tokens'] ?? 0 ) );
			case 'gemini':
				$text = '';
				foreach ( (array) ( $data['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
					if ( isset( $part['text'] ) ) {
						$text .= $part['text'];
					}
				}
				return new AiResult( trim( $text ), (int) ( $data['usageMetadata']['promptTokenCount'] ?? 0 ), (int) ( $data['usageMetadata']['candidatesTokenCount'] ?? 0 ) );
			default:
				$text = (string) ( $data['choices'][0]['message']['content'] ?? '' );
				if ( '' === $text ) {
					return new \WP_Error( 'stalemender_ai_empty', __( 'The AI provider returned an empty response.', 'stalemender' ) );
				}
				return new AiResult( trim( $text ), (int) ( $data['usage']['prompt_tokens'] ?? 0 ), (int) ( $data['usage']['completion_tokens'] ?? 0 ) );
		}
	}

	/**
	 * Log usage to the stalemender_ai_usage table.
	 *
	 * @param string   $feature Feature.
	 * @param AiResult $result Result.
	 */
	public static function log_usage( string $feature, AiResult $result ): void {
		( new \Stalemender\Db\AiUsageRepository() )->log( $feature, $result->tokens_in, $result->tokens_out );
	}

	/**
	 * Rough USD cost estimate for a token count (input side, per provider defaults).
	 *
	 * @param int    $tokens Tokens.
	 * @param string $provider Provider.
	 */
	public static function estimate_cost( int $tokens, string $provider ): float {
		$per_million = array(
			'openai'     => 0.15,
			'anthropic'  => 1.0,
			'gemini'     => 0.10,
			'compatible' => 0.15,
		);
		return round( $tokens / 1000000 * ( $per_million[ $provider ] ?? 0.15 ), 4 );
	}
}
