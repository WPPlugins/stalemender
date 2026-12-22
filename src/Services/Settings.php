<?php
/**
 * Settings.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Option stalemender_settings.
 */
class Settings {

	const OPTION = 'stalemender_settings';

	/**
	 * Default signal weights (sum 100).
	 */
	public static function default_weights(): array {
		return array(
			'age'       => 20,
			'traffic'   => 20,
			'mentions'  => 15,
			'words'     => 12,
			'inbound'   => 10,
			'structure' => 8,
			'meta'      => 5,
			'broken'    => 5,
			'duplicate' => 5,
		);
	}

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'post_types'        => array( 'post', 'page' ),
			'excluded_ids'      => array(),
			'excluded_terms'    => array(),
			'batch_size'        => 50,
			'batch_auto'        => true,
			'weights'           => self::default_weights(),
			'signals_enabled'   => array_fill_keys( array_keys( self::default_weights() ), true ),
			'age_fresh_days'    => 180,
			'age_zero_days'     => 900,
			'decay_threshold'   => 30,
			'decay_min_clicks'  => 50,
			'check_outbound'    => false,
			'refresh_list_size' => 10,
			'gsc_enabled'       => false,
			'gsc_property'      => '',
			'ai_enabled'        => false,
			'ai_provider'       => \Stalemender\Ai\Client::core_supported() ? \Stalemender\Ai\Client::CORE : 'openai',
			'ai_model'          => '',
			'ai_base_url'       => '',
			'digest_email'      => false,
			'digest_recipients' => '',
			'retention_days'    => 90,
			'keep_data'         => false,
			'review_months'     => array(),
		);
	}

	/**
	 * Ensure the option exists.
	 */
	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
	}

	/**
	 * All.
	 */
	public static function get_all(): array {
		$stored                 = get_option( self::OPTION, array() );
		$all                    = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		$all['weights']         = array_merge( self::default_weights(), is_array( $all['weights'] ) ? $all['weights'] : array() );
		$all['signals_enabled'] = array_merge( array_fill_keys( array_keys( self::default_weights() ), true ), is_array( $all['signals_enabled'] ) ? $all['signals_enabled'] : array() );
		return $all;
	}

	/**
	 * One.
	 *
	 * @param string $key Key.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$all = self::get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Save.
	 *
	 * @param array $input Input.
	 */
	public function save( array $input ): array {
		$all = array_merge( self::get_all(), $this->sanitize( $input ) );
		update_option( self::OPTION, $all, false );
		return $all;
	}

	/**
	 * Sanitise.
	 *
	 * @param array $input Input.
	 */
	public function sanitize( array $input ): array {
		$defaults = self::defaults();
		$out      = array();
		foreach ( $input as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			$default = $defaults[ $key ];
			if ( 'weights' === $key ) {
				$weights = array();
				foreach ( self::default_weights() as $id => $w ) {
					$weights[ $id ] = isset( $value[ $id ] ) ? max( 0, (int) $value[ $id ] ) : $w;
				}
				$out[ $key ] = self::normalize_weights( $weights );
			} elseif ( 'signals_enabled' === $key ) {
				$enabled = array();
				$current = self::get_all()['signals_enabled'];
				foreach ( array_keys( self::default_weights() ) as $id ) {
					$enabled[ $id ] = is_array( $value ) && array_key_exists( $id, $value ) ? ! empty( $value[ $id ] ) : ! empty( $current[ $id ] );
				}
				$out[ $key ] = $enabled;
			} elseif ( 'review_months' === $key ) {
				$out[ $key ] = self::sanitize_review_months( $value );
			} elseif ( is_bool( $default ) ) {
				$out[ $key ] = (bool) $value;
			} elseif ( is_int( $default ) ) {
				$out[ $key ] = max( 0, (int) $value );
			} elseif ( is_array( $default ) ) {
				$list = is_array( $value ) ? $value : preg_split( '/[\r\n,]+/', (string) $value );
				$list = array_values(
					array_filter(
						array_map( 'trim', array_map( 'sanitize_text_field', array_map( 'strval', (array) $list ) ) ),
						static function ( $v ) {
							return '' !== $v;
						}
					)
				);
				if ( in_array( $key, array( 'excluded_ids', 'excluded_terms' ), true ) ) {
					$list = array_values( array_filter( array_map( 'intval', $list ) ) );
				} elseif ( 'post_types' === $key ) {
					$list = array_values( array_filter( $list, 'post_type_exists' ) );
				}
				$out[ $key ] = $list;
			} else {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		if ( isset( $out['batch_size'] ) ) {
			$out['batch_size'] = max( 10, min( 200, $out['batch_size'] ) );
		}
		if ( isset( $out['refresh_list_size'] ) ) {
			$out['refresh_list_size'] = max( 1, min( 100, $out['refresh_list_size'] ) );
		}
		if ( isset( $out['age_fresh_days'] ) ) {
			$out['age_fresh_days'] = max( 1, $out['age_fresh_days'] );
		}
		if ( isset( $out['age_zero_days'] ) ) {
			$out['age_zero_days'] = max( (int) ( $out['age_fresh_days'] ?? 180 ) + 1, $out['age_zero_days'] );
		}
		if ( isset( $out['ai_provider'] ) && ! in_array( $out['ai_provider'], array( \Stalemender\Ai\Client::CORE, 'openai', 'anthropic', 'gemini', 'compatible' ), true ) ) {
			$out['ai_provider'] = $defaults['ai_provider'];
		}
		if ( isset( $out['ai_base_url'] ) ) {
			$out['ai_base_url'] = esc_url_raw( $out['ai_base_url'] );
		}
		if ( isset( $out['gsc_property'] ) ) {
			$out['gsc_property'] = trim( $out['gsc_property'] );
		}
		if ( isset( $out['digest_recipients'] ) ) {
			$out['digest_recipients'] = implode( ', ', array_filter( array_map( 'sanitize_email', preg_split( '/[\s,]+/', $out['digest_recipients'] ) ) ) );
		}
		return $out;
	}

	/**
	 * Review intervals by post type: existing types only, allowed month values only, "off" not stored.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string,int>
	 */
	public static function sanitize_review_months( $value ): array {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $type => $months ) {
			$type = sanitize_key( (string) $type );
			if ( '' !== $type && post_type_exists( $type ) && ReviewSchedule::valid( $months, false ) ) {
				$out[ $type ] = (int) $months;
			}
		}
		return $out;
	}

	/**
	 * Scale weights so they sum to 100 (integers, remainder to the largest).
	 *
	 * @param array $weights Weights.
	 */
	public static function normalize_weights( array $weights ): array {
		$sum = array_sum( $weights );
		if ( $sum <= 0 ) {
			return self::default_weights();
		}
		$out   = array();
		$total = 0;
		foreach ( $weights as $id => $w ) {
			$out[ $id ] = (int) floor( $w * 100 / $sum );
			$total     += $out[ $id ];
		}
		if ( $total < 100 ) {
			$max          = array_keys( $out, max( $out ), true )[0];
			$out[ $max ] += 100 - $total;
		}
		return $out;
	}

	/**
	 * Capability.
	 *
	 * @param string $context Context.
	 */
	public static function capability( string $context = 'default' ): string {
		return (string) apply_filters( 'stalemender_capability', 'edit_others_posts', $context );
	}

	/**
	 * Post types to audit.
	 *
	 * @return string[]
	 */
	public function post_types(): array {
		$types = (array) apply_filters( 'stalemender_post_types', (array) $this->get( 'post_types', array( 'post', 'page' ) ) );
		return array_values( array_filter( array_map( 'strval', $types ), 'post_type_exists' ) );
	}

	/**
	 * Digest recipients.
	 *
	 * @return string[]
	 */
	public function recipients(): array {
		$list = array_filter( array_map( 'trim', explode( ',', (string) $this->get( 'digest_recipients', '' ) ) ) );
		return $list ? array_values( $list ) : array( get_option( 'admin_email' ) );
	}
}
