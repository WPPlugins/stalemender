<?php
/**
 * Google service-account JWT auth.
 *
 * @package Stalemender
 */

namespace Stalemender\Integrations\Gsc;

use Stalemender\Services\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Exchanges a signed JWT for an access token (RS256, openssl).
 */
class ServiceAccountAuth {

	const SCOPE     = 'https://www.googleapis.com/auth/webmasters.readonly';
	const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	const OPTION    = 'stalemender_gsc_credentials';
	const TRANSIENT = 'stalemender_gsc_token';

	/**
	 * Store credentials JSON (encrypted). Returns WP_Error when invalid.
	 *
	 * @param string $json JSON.
	 * @return true|\WP_Error
	 */
	public static function store( string $json ) {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || empty( $data['client_email'] ) || empty( $data['private_key'] ) || ( $data['type'] ?? '' ) !== 'service_account' ) {
			return new \WP_Error( 'stalemender_gsc_invalid', __( 'That does not look like a Google service-account JSON key (needs type, client_email and private_key).', 'stalemender' ) );
		}
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new \WP_Error( 'stalemender_gsc_openssl', __( 'The PHP OpenSSL extension is required for Search Console access.', 'stalemender' ) );
		}
		$key = openssl_pkey_get_private( $data['private_key'] );
		if ( false === $key ) {
			return new \WP_Error( 'stalemender_gsc_key', __( 'The private key in the JSON could not be read.', 'stalemender' ) );
		}
		update_option(
			self::OPTION,
			Crypto::encrypt(
				wp_json_encode(
					array(
						'client_email' => $data['client_email'],
						'private_key'  => $data['private_key'],
						'project_id'   => $data['project_id'] ?? '',
					)
				)
			),
			false
		);
		delete_transient( self::TRANSIENT );
		return true;
	}

	/**
	 * Remove credentials.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Stored credentials or null.
	 */
	public static function credentials(): ?array {
		$raw = (string) get_option( self::OPTION, '' );
		if ( '' === $raw ) {
			return null;
		}
		$data = json_decode( Crypto::decrypt( $raw ), true );
		return is_array( $data ) && ! empty( $data['client_email'] ) ? $data : null;
	}

	/**
	 * Service account email (for the "add this user to your property" hint).
	 */
	public static function email(): string {
		$c = self::credentials();
		return $c ? (string) $c['client_email'] : '';
	}

	/**
	 * Access token (cached ~55 min).
	 *
	 * @return string|\WP_Error
	 */
	public function token() {
		$cached = get_transient( self::TRANSIENT );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$creds = self::credentials();
		if ( ! $creds ) {
			return new \WP_Error( 'stalemender_gsc_missing', __( 'No Search Console credentials saved.', 'stalemender' ) );
		}
		$jwt = self::jwt( $creds['client_email'], $creds['private_key'] );
		if ( is_wp_error( $jwt ) ) {
			return $jwt;
		}
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['access_token'] ) ) {
			$msg = is_array( $data ) ? (string) ( $data['error_description'] ?? $data['error'] ?? 'HTTP ' . wp_remote_retrieve_response_code( $response ) ) : 'HTTP ' . wp_remote_retrieve_response_code( $response );
			/* translators: %s: error */
			return new \WP_Error( 'stalemender_gsc_token', sprintf( __( 'Google did not issue a token: %s', 'stalemender' ), $msg ) );
		}
		set_transient( self::TRANSIENT, (string) $data['access_token'], max( 60, (int) ( $data['expires_in'] ?? 3600 ) - 300 ) );
		return (string) $data['access_token'];
	}

	/**
	 * Build a signed JWT.
	 *
	 * @param string $email Client email.
	 * @param string $private_key PEM.
	 * @return string|\WP_Error
	 */
	public static function jwt( string $email, string $private_key ) {
		$now    = time();
		$header = self::b64(
			wp_json_encode(
				array(
					'alg' => 'RS256',
					'typ' => 'JWT',
				)
			)
		);
		$claims = self::b64(
			wp_json_encode(
				array(
					'iss'   => $email,
					'scope' => self::SCOPE,
					'aud'   => self::TOKEN_URL,
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		$input  = $header . '.' . $claims;
		$sig    = '';
		$pkey   = function_exists( 'openssl_pkey_get_private' ) ? openssl_pkey_get_private( $private_key ) : false;
		if ( false === $pkey || ! openssl_sign( $input, $sig, $pkey, 'sha256WithRSAEncryption' ) ) {
			return new \WP_Error( 'stalemender_gsc_sign', __( 'Could not sign the Google auth request with the stored private key.', 'stalemender' ) );
		}
		return $input . '.' . self::b64( $sig );
	}

	/**
	 * URL-safe base64.
	 *
	 * @param string $data Data.
	 */
	private static function b64( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
