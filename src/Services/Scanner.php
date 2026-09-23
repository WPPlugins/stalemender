<?php
/**
 * Scores one post end-to-end.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

use Stalemender\Db\LinkRepository;
use Stalemender\Db\ScoreRepository;
use Stalemender\Services\Signals\OutdatedMentions;
use Stalemender\Services\Signals\TrafficTrend;

defined( 'ABSPATH' ) || exit;

/**
 * Extract → index links → signals → score → store.
 */
class Scanner {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Extractor.
	 *
	 * @var TextExtractor
	 */
	private $extractor;

	/**
	 * Scorer.
	 *
	 * @var Scorer
	 */
	private $scorer;

	/**
	 * Scores.
	 *
	 * @var ScoreRepository
	 */
	private $scores;

	/**
	 * Links.
	 *
	 * @var LinkRepository
	 */
	private $links;

	/**
	 * Duplicates.
	 *
	 * @var Duplicates
	 */
	private $duplicates;

	/**
	 * Outbound checker (per batch).
	 *
	 * @var OutboundChecker|null
	 */
	private $outbound = null;

	/**
	 * Medians cache.
	 *
	 * @var array<string,int>|null
	 */
	private $medians = null;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param TextExtractor   $extractor Extractor.
	 * @param Scorer          $scorer Scorer.
	 * @param ScoreRepository $scores Scores.
	 * @param LinkRepository  $links Links.
	 * @param Duplicates      $duplicates Duplicates.
	 */
	public function __construct( Settings $settings, TextExtractor $extractor, Scorer $scorer, ScoreRepository $scores, LinkRepository $links, Duplicates $duplicates ) {
		$this->settings   = $settings;
		$this->extractor  = $extractor;
		$this->scorer     = $scorer;
		$this->scores     = $scores;
		$this->links      = $links;
		$this->duplicates = $duplicates;
	}

	/**
	 * Set the outbound checker for this batch (null disables checks).
	 *
	 * @param OutboundChecker|null $checker Checker.
	 */
	public function set_outbound_checker( ?OutboundChecker $checker ): void {
		$this->outbound = $checker;
	}

	/**
	 * Reset per-scan caches.
	 */
	public function reset(): void {
		$this->medians = null;
		$this->scorer->reset();
		$this->duplicates->invalidate();
	}

	/**
	 * Post ids eligible for audit.
	 *
	 * @return int[]
	 */
	public function eligible_ids(): array {
		$types = $this->settings->post_types();
		if ( ! $types ) {
			return array();
		}
		$args           = array(
			'post_type'              => $types,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$excluded_ids   = array_map( 'intval', (array) $this->settings->get( 'excluded_ids', array() ) );
		$excluded_terms = array_map( 'intval', (array) $this->settings->get( 'excluded_terms', array() ) );
		if ( $excluded_ids ) {
			$args['post__not_in'] = $excluded_ids; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
		}
		if ( $excluded_terms ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'category',
					'field'    => 'term_id',
					'terms'    => $excluded_terms,
					'operator' => 'NOT IN',
				),
			);
		}
		$ids = (array) get_posts( $args );
		$ids = array_values(
			array_filter(
				array_map( 'intval', $ids ),
				static function ( $id ) {
					return ! apply_filters( 'stalemender_exclude_post', false, $id );
				}
			)
		);
		return $ids;
	}

	/**
	 * Is the post eligible?
	 *
	 * @param int $post_id Post.
	 */
	public function is_eligible( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, $this->settings->post_types(), true ) ) {
			return false;
		}
		if ( in_array( $post_id, array_map( 'intval', (array) $this->settings->get( 'excluded_ids', array() ) ), true ) ) {
			return false;
		}
		$terms = array_map( 'intval', (array) $this->settings->get( 'excluded_terms', array() ) );
		if ( $terms && has_term( $terms, 'category', $post ) ) {
			return false;
		}
		return ! apply_filters( 'stalemender_exclude_post', false, $post_id );
	}

	/**
	 * Build context for a post (no scoring).
	 *
	 * @param \WP_Post $post Post.
	 * @param bool     $check_outbound Whether to run the lite outbound check.
	 */
	public function context( \WP_Post $post, bool $check_outbound = false ): PostContext {
		$ctx = $this->extractor->build( $post );
		$this->links->replace( $post->ID, $ctx->internal_links );
		$ctx->inbound_links = $this->links->inbound_count( $post->ID );
		$ctx->median_words  = $this->median_for( $post->post_type );
		$this->duplicates->apply( $ctx, $this->settings->post_types() );
		$existing = $this->scores->find( $post->ID );
		if ( $existing ) {
			$ctx->reviewed_at = $existing['reviewed_at'];
			if ( null !== $existing['clicks_28'] ) {
				$ctx->gsc = array(
					'clicks_28'      => $existing['clicks_28'],
					'clicks_prev_28' => $existing['clicks_prev_28'],
					'impressions_28' => $existing['impressions_28'],
					'position_28'    => $existing['position_28'],
				);
			}
			// Reuse a previous outbound result when not re-checking.
			if ( ! $check_outbound && isset( $existing['signals']['broken']['details']['checked'] ) && $existing['signals']['broken']['details']['checked'] ) {
				$ctx->broken_outbound = (int) $existing['signals']['broken']['details']['broken'];
			}
		}
		// Opt-in only: without the setting the plugin never requests a third-party URL.
		if ( $check_outbound && $this->outbound && $ctx->external_links && $this->settings->get( 'check_outbound', false ) ) {
			$ctx->broken_outbound = $this->outbound->count_broken( $ctx->external_links );
		}
		return $ctx;
	}

	/**
	 * Score and store one post.
	 *
	 * @param int  $post_id Post.
	 * @param bool $check_outbound Check outbound.
	 * @return array|null Result or null when not eligible.
	 */
	public function scan( int $post_id, bool $check_outbound = true ): ?array {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			$this->scores->delete( $post_id );
			$this->links->remove( $post_id );
			return null;
		}
		$ctx    = $this->context( $post, $check_outbound );
		$result = $this->scorer->score( $ctx );
		$trend  = isset( $result['signals']['traffic']['details']['trend_pct'] ) ? $result['signals']['traffic']['details']['trend_pct'] : ( is_array( $ctx->gsc ) ? TrafficTrend::trend( (int) $ctx->gsc['clicks_28'], (int) $ctx->gsc['clicks_prev_28'] ) : null );
		$this->scores->upsert(
			$post_id,
			array(
				'score'             => $result['score'],
				'band'              => $result['band'],
				'signals'           => $result['signals'],
				'word_count'        => $ctx->word_count,
				'inbound_links'     => $ctx->inbound_links,
				'outdated_mentions' => (int) ( $result['signals']['mentions']['value'] ?? 0 ),
				'trend_pct'         => $trend,
				'scanned_at'        => current_time( 'mysql', true ),
			)
		);
		$result['post_id'] = $post_id;
		$result['context'] = $ctx;
		return $result;
	}

	/**
	 * Explain: score without storing.
	 *
	 * @param int $post_id Post.
	 */
	public function explain( int $post_id ): ?array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return null;
		}
		$ctx               = $this->context( $post, false );
		$result            = $this->scorer->score( $ctx );
		$result['context'] = $ctx;
		return $result;
	}

	/**
	 * Recompute inbound counts + inbound signal for posts whose inbound count changed (after a full scan).
	 */
	public function refresh_inbound(): int {
		$counts  = $this->links->inbound_counts();
		$updated = 0;
		$rows    = $this->scores->query(
			array(
				'per_page' => 500,
				'page'     => 1,
			)
		);
		$page    = 1;
		while ( $rows['items'] ) {
			foreach ( $rows['items'] as $row ) {
				$actual = $counts[ $row['post_id'] ] ?? 0;
				if ( $actual !== $row['inbound_links'] ) {
					$this->scan( $row['post_id'], false );
					++$updated;
				}
			}
			++$page;
			$rows = $this->scores->query(
				array(
					'per_page' => 500,
					'page'     => $page,
				)
			);
		}
		return $updated;
	}

	/**
	 * Median words for a type.
	 *
	 * @param string $type Type.
	 */
	private function median_for( string $type ): int {
		if ( null === $this->medians ) {
			$this->medians = $this->scores->medians();
		}
		return (int) ( $this->medians[ $type ] ?? 0 );
	}

	/**
	 * Outdated mentions for a post (drawer).
	 *
	 * @param int $post_id Post.
	 */
	public function mentions( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$ctx = $this->extractor->build( $post );
		return ( new OutdatedMentions() )->find( $ctx );
	}
}
