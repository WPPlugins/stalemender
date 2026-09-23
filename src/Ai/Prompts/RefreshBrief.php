<?php
/**
 * Refresh brief prompt.
 *
 * @package Stalemender
 */

namespace Stalemender\Ai\Prompts;

use Stalemender\Services\PostContext;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the system/user prompt for a refresh brief.
 */
final class RefreshBrief {

	const MAX_CHARS = 6000;

	/**
	 * System prompt.
	 */
	public static function system(): string {
		return 'You are a senior content editor. Given a blog post that has been flagged as stale, write a concise refresh brief in Markdown with these sections: "What is outdated" (bullet list quoting the specific phrases), "Sections to add or expand", "Suggested new title" (one line), "Suggested meta description" (under 155 characters), "Internal linking ideas" (bullets). Be concrete, cite the text, never invent facts about the site. Reply in the same language as the post.';
	}

	/**
	 * User prompt.
	 *
	 * @param PostContext $ctx Context.
	 * @param array       $score_row Score row (signals).
	 */
	public static function user( PostContext $ctx, array $score_row ): string {
		$text      = $ctx->text;
		$truncated = false;
		if ( mb_strlen( $text ) > self::MAX_CHARS ) {
			$text      = mb_substr( $text, 0, self::MAX_CHARS );
			$truncated = true;
		}
		$signals  = isset( $score_row['signals'] ) && is_array( $score_row['signals'] ) ? $score_row['signals'] : array();
		$mentions = array();
		foreach ( (array) ( $signals['mentions']['details']['mentions'] ?? array() ) as $m ) {
			$mentions[] = $m['match'] . ' (' . $m['type'] . ')';
		}
		$lines   = array();
		$lines[] = 'Title: ' . $ctx->post->post_title;
		$lines[] = 'URL: ' . get_permalink( $ctx->post );
		$lines[] = 'Last modified: ' . $ctx->post->post_modified_gmt . ' UTC';
		$lines[] = 'Freshness score: ' . (int) ( $score_row['score'] ?? 0 ) . '/100 (' . ( $score_row['band'] ?? '' ) . ')';
		$lines[] = 'Word count: ' . $ctx->word_count . ' (typical for this type: ' . $ctx->median_words . ')';
		$lines[] = 'Internal inbound links: ' . $ctx->inbound_links;
		$lines[] = 'Headings: ' . ( $ctx->headings ? implode( ' | ', array_slice( $ctx->headings, 0, 20 ) ) : '(none)' );
		$lines[] = 'Outdated mentions: ' . ( $mentions ? implode( ', ', $mentions ) : '(none detected)' );
		if ( is_array( $ctx->gsc ) ) {
			$lines[] = 'Search clicks last 28d: ' . (int) $ctx->gsc['clicks_28'] . ' (previous 28d: ' . (int) ( $ctx->gsc['clicks_prev_28'] ?? 0 ) . ')';
		}
		$lines[] = 'Current meta description: ' . ( '' !== $ctx->meta_description ? $ctx->meta_description : '(none)' );
		$lines[] = '';
		$lines[] = '--- POST TEXT' . ( $truncated ? ' (truncated)' : '' ) . ' ---';
		$lines[] = $text;
		return implode( "\n", $lines );
	}
}
