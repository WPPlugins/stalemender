<?php
/**
 * Everything a signal needs about one post.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Value object built by TextExtractor + Scanner.
 */
class PostContext {

	/**
	 * Post.
	 *
	 * @var \WP_Post
	 */
	public $post;

	/**
	 * Plain text (no tags/blocks/shortcodes).
	 *
	 * @var string
	 */
	public $text = '';

	/**
	 * Word count.
	 *
	 * @var int
	 */
	public $word_count = 0;

	/**
	 * H2 count.
	 *
	 * @var int
	 */
	public $h2_count = 0;

	/**
	 * H1 texts.
	 *
	 * @var string[]
	 */
	public $h1s = array();

	/**
	 * All heading texts (h1-h4).
	 *
	 * @var string[]
	 */
	public $headings = array();

	/**
	 * Image count (content).
	 *
	 * @var int
	 */
	public $image_count = 0;

	/**
	 * Has featured image.
	 *
	 * @var bool
	 */
	public $has_featured = false;

	/**
	 * Meta description (SEO plugin or excerpt).
	 *
	 * @var string
	 */
	public $meta_description = '';

	/**
	 * Internal links: target post id => anchor.
	 *
	 * @var array<int,string>
	 */
	public $internal_links = array();

	/**
	 * External URLs.
	 *
	 * @var string[]
	 */
	public $external_links = array();

	/**
	 * Inbound link count (from index).
	 *
	 * @var int
	 */
	public $inbound_links = 0;

	/**
	 * Median word count for this post type.
	 *
	 * @var int
	 */
	public $median_words = 0;

	/**
	 * Duplicate flags.
	 *
	 * @var array{title:bool, h1:bool, slug:bool, with:int[]}
	 */
	public $duplicates = array(
		'title' => false,
		'h1'    => false,
		'slug'  => false,
		'with'  => array(),
	);

	/**
	 * Reviewed-at (UTC mysql) if set.
	 *
	 * @var string|null
	 */
	public $reviewed_at = null;

	/**
	 * GSC data: clicks_28, clicks_prev_28, impressions_28, position_28 (null when no data).
	 *
	 * @var array|null
	 */
	public $gsc = null;

	/**
	 * Broken outbound link count (null = not checked).
	 *
	 * @var int|null
	 */
	public $broken_outbound = null;

	/**
	 * Ignored mention strings.
	 *
	 * @var string[]
	 */
	public $ignored_mentions = array();

	/**
	 * Constructor.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function __construct( \WP_Post $post ) {
		$this->post = $post;
	}
}
