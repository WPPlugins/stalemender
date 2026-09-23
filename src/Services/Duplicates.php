<?php
/**
 * Duplicate title/H1/slug detection.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

use Stalemender\Db\ScoreRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Builds title and slug indexes once per scan.
 */
class Duplicates {

	/**
	 * Normalised title => post ids.
	 *
	 * @var array<string,int[]>
	 */
	private $titles = array();

	/**
	 * Normalised slug => post ids.
	 *
	 * @var array<string,int[]>
	 */
	private $slugs = array();

	/**
	 * H1 text => post ids (filled as posts are scanned).
	 *
	 * @var array<string,int[]>
	 */
	private $h1s = array();

	/**
	 * Built?
	 *
	 * @var bool
	 */
	private $built = false;

	/**
	 * Repository.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * Constructor.
	 *
	 * @param ScoreRepository $scores Repo.
	 */
	public function __construct( ScoreRepository $scores ) {
		$this->scores = $scores;
	}

	/**
	 * Normalise text for comparison.
	 *
	 * @param string $text Text.
	 */
	public static function normalize( string $text ): string {
		$text = strtolower( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES ) );
		$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * Slug without trailing -2 / -3 and separators.
	 *
	 * @param string $slug Slug.
	 */
	public static function normalize_slug( string $slug ): string {
		$slug = strtolower( $slug );
		$slug = (string) preg_replace( '/-\d+$/', '', $slug );
		return str_replace( array( '-', '_' ), '', $slug );
	}

	/**
	 * Build indexes.
	 *
	 * @param string[] $post_types Types.
	 */
	public function build( array $post_types ): void {
		$this->titles = array();
		$this->slugs  = array();
		foreach ( $this->scores->titles( $post_types ) as $row ) {
			$t = self::normalize( (string) $row['title'] );
			$s = self::normalize_slug( (string) $row['name'] );
			if ( '' !== $t ) {
				$this->titles[ $t ][] = (int) $row['post_id'];
			}
			if ( '' !== $s ) {
				$this->slugs[ $s ][] = (int) $row['post_id'];
			}
		}
		$this->built = true;
	}

	/**
	 * Force a rebuild on next apply().
	 */
	public function invalidate(): void {
		$this->built = false;
		$this->h1s   = array();
	}

	/**
	 * Fill ctx->duplicates.
	 *
	 * @param PostContext $ctx Context.
	 * @param string[]    $post_types Types (build lazily).
	 */
	public function apply( PostContext $ctx, array $post_types ): void {
		if ( ! $this->built ) {
			$this->build( $post_types );
		}
		$id    = $ctx->post->ID;
		$with  = array();
		$title = self::normalize( (string) $ctx->post->post_title );
		$slug  = self::normalize_slug( (string) $ctx->post->post_name );
		$dup_t = '' !== $title && count( array_diff( $this->titles[ $title ] ?? array(), array( $id ) ) ) > 0;
		$dup_s = '' !== $slug && count( array_diff( $this->slugs[ $slug ] ?? array(), array( $id ) ) ) > 0;
		if ( $dup_t ) {
			$with = array_merge( $with, array_diff( $this->titles[ $title ], array( $id ) ) );
		}
		if ( $dup_s ) {
			$with = array_merge( $with, array_diff( $this->slugs[ $slug ], array( $id ) ) );
		}
		$dup_h = false;
		foreach ( $ctx->h1s as $h1 ) {
			$n = self::normalize( $h1 );
			if ( '' === $n ) {
				continue;
			}
			// An H1 equal to another post's title also counts.
			$others = array_diff( array_merge( $this->titles[ $n ] ?? array(), $this->h1s[ $n ] ?? array() ), array( $id ) );
			if ( $others ) {
				$dup_h = true;
				$with  = array_merge( $with, $others );
			}
			$this->h1s[ $n ][] = $id;
		}
		$ctx->duplicates = array(
			'title' => $dup_t,
			'h1'    => $dup_h,
			'slug'  => $dup_s,
			'with'  => array_values( array_unique( array_map( 'intval', array_slice( $with, 0, 10 ) ) ) ),
		);
	}
}
