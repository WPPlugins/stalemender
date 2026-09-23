<?php
/**
 * Outdated mentions signal.
 *
 * @package Stalemender
 */

namespace Stalemender\Services\Signals;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Old years, time-relative phrases and prices in headings.
 */
class OutdatedMentions implements SignalInterface {

	/**
	 * Default phrases by locale prefix.
	 *
	 * @param string $locale Site locale, e.g. en_US; empty means the current locale.
	 */
	public static function phrases( string $locale = '' ): array {
		$locale = $locale ? $locale : get_locale();
		$lists  = array(
			'en' => array( 'this year', 'last year', 'last month', 'this month', 'next month', 'upcoming', 'new in', 'recently', 'just released', 'latest version', 'coming soon', 'currently', 'as of today', 'brand new', 'newly launched' ),
			'de' => array( 'dieses jahr', 'letztes jahr', 'letzten monat', 'kürzlich', 'demnächst', 'neu in', 'aktuell' ),
			'fr' => array( 'cette année', "l'année dernière", 'le mois dernier', 'récemment', 'prochainement', 'nouveau dans', 'actuellement' ),
			'es' => array( 'este año', 'el año pasado', 'el mes pasado', 'recientemente', 'próximamente', 'nuevo en', 'actualmente' ),
		);
		$lang   = substr( $locale, 0, 2 );
		$set    = $lists[ $lang ] ?? $lists['en'];
		return (array) apply_filters( 'stalemender_outdated_phrases', $set, $locale );
	}

	/**
	 * Id.
	 */
	public function id(): string {
		return 'mentions';
	}

	/**
	 * Label.
	 */
	public function label(): string {
		return __( 'Outdated mentions', 'stalemender' );
	}

	/**
	 * Find mentions with snippets.
	 *
	 * @param PostContext $ctx Context.
	 * @return array[] type, match, snippet.
	 */
	public function find( PostContext $ctx ): array {
		$found   = array();
		$title   = (string) $ctx->post->post_title;
		$text    = $ctx->text;
		$cutoff  = (int) gmdate( 'Y' ) - 1;
		$sources = array(
			'title' => $title,
			'body'  => $text,
		);
		foreach ( $sources as $where => $haystack ) {
			// Years 2000-2029 not part of a URL/number sequence.
			if ( preg_match_all( '/(?<![\d\/\-\.])\b(20[0-2]\d)\b(?![\d\/\-])/u', $haystack, $m, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m[1] as $hit ) {
					if ( (int) $hit[0] < $cutoff ) {
						$found[] = array(
							'type'    => 'year',
							'match'   => $hit[0],
							'where'   => $where,
							'snippet' => self::snippet( $haystack, (int) $hit[1], strlen( $hit[0] ) ),
						);
					}
				}
			}
			foreach ( self::phrases() as $phrase ) {
				if ( preg_match_all( '/(?<![\p{L}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}])/iu', $haystack, $pm, PREG_OFFSET_CAPTURE ) ) {
					foreach ( $pm[0] as $hit ) {
						$found[] = array(
							'type'    => 'phrase',
							'match'   => $hit[0],
							'where'   => $where,
							'snippet' => self::snippet( $haystack, (int) $hit[1], strlen( $hit[0] ) ),
						);
					}
				}
			}
		}
		foreach ( $ctx->headings as $heading ) {
			if ( preg_match( '/(?:[$€£¥]\s?\d[\d,.]*|\d[\d,.]*\s?(?:USD|EUR|GBP|€|\$|£)|\b\d+\s?%\s?off\b)/iu', $heading, $pm ) ) {
				$found[] = array(
					'type'    => 'price',
					'match'   => $pm[0],
					'where'   => 'heading',
					'snippet' => $heading,
				);
			}
		}
		if ( $ctx->ignored_mentions ) {
			$found = array_values(
				array_filter(
					$found,
					static function ( $f ) use ( $ctx ) {
						return ! in_array( strtolower( $f['match'] ), array_map( 'strtolower', $ctx->ignored_mentions ), true );
					}
				)
			);
		}
		return array_slice( $found, 0, 50 );
	}

	/**
	 * Context snippet.
	 *
	 * @param string $text Text.
	 * @param int    $offset Byte offset.
	 * @param int    $length Length.
	 */
	private static function snippet( string $text, int $offset, int $length ): string {
		$start = max( 0, $offset - 60 );
		$piece = substr( $text, $start, $length + 120 );
		$piece = preg_replace( '/\s+/u', ' ', (string) $piece );
		return ( $start > 0 ? '…' : '' ) . trim( (string) $piece ) . ( $start + $length + 120 < strlen( $text ) ? '…' : '' );
	}

	/**
	 * Compute.
	 *
	 * @param PostContext $ctx Context.
	 */
	public function compute( PostContext $ctx ): SignalResult {
		$found = $this->find( $ctx );
		$n     = count( $found );
		return new SignalResult( max( 0.0, 1 - 0.25 * $n ), $n, array( 'mentions' => $found ) );
	}
}
