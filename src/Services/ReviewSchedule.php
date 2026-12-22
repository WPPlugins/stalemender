<?php
/**
 * Review schedule.
 *
 * @package Stalemender
 */

namespace Stalemender\Services;

defined( 'ABSPATH' ) || exit;

/**
 * "Review every N months": effective interval, due date and state.
 *
 * The due date is the later of last modified and last reviewed, plus the
 * effective interval in calendar months (clamped to the month's last day),
 * at day precision in the site's timezone. GMT times are shifted by the
 * site's current UTC offset, the same way the audit table's SQL does, so the
 * table's sort and filter agree with the dates shown.
 */
class ReviewSchedule {

	const OVERDUE   = 'overdue';
	const DUE_SOON  = 'due_soon';
	const SCHEDULED = 'scheduled';
	const NONE      = 'none';

	/**
	 * Days ahead that count as "due soon".
	 */
	const SOON_DAYS = 30;

	/**
	 * Interval choices in months (0 = off / never).
	 */
	const MONTHS = array( 1, 3, 6, 12, 18, 24, 36 );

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
	 * Whether a value is an allowed interval (or 0 when $allow_zero).
	 *
	 * @param mixed $months Months.
	 * @param bool  $allow_zero Accept 0.
	 */
	public static function valid( $months, bool $allow_zero = true ): bool {
		if ( ! is_numeric( $months ) || (int) $months != $months ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- "6" and 6 both count.
			return false;
		}
		$months = (int) $months;
		return in_array( $months, self::MONTHS, true ) || ( $allow_zero && 0 === $months );
	}

	/**
	 * Parse a per-post override: null/"default" = site default, "never"/0 = never, or an allowed month count.
	 *
	 * @param mixed $value Raw value.
	 * @return array{0:bool,1:int|null} [valid, stored value].
	 */
	public static function parse_override( $value ): array {
		if ( null === $value || 'default' === $value || '' === $value ) {
			return array( true, null );
		}
		if ( 'never' === $value ) {
			return array( true, 0 );
		}
		return self::valid( $value ) ? array( true, (int) $value ) : array( false, null );
	}

	/**
	 * Stored site intervals by post type (only types with a schedule).
	 *
	 * @return array<string,int>
	 */
	public function site_months(): array {
		$map = $this->settings->get( 'review_months', array() );
		$out = array();
		foreach ( is_array( $map ) ? $map : array() as $type => $months ) {
			if ( self::valid( $months, false ) ) {
				$out[ (string) $type ] = (int) $months;
			}
		}
		return $out;
	}

	/**
	 * Effective interval in months for a post (0 = no schedule).
	 *
	 * @param \WP_Post $post Post.
	 * @param int|null $override Per-post override: null = site default, 0 = never.
	 */
	public function months_for( \WP_Post $post, ?int $override ): int {
		if ( null === $override ) {
			$months = $this->site_months()[ $post->post_type ] ?? 0;
		} else {
			$months = max( 0, $override );
		}
		/**
		 * Filters the review interval of one post.
		 *
		 * Affects the dates shown (drawer, rows, digest list, CSV, WP-CLI). The audit
		 * table's sorting, filtering and counts run in SQL on the stored values (the
		 * site setting and the per-post override) and do not see this filter.
		 *
		 * @since 1.2.0
		 *
		 * @param int      $months Months between reviews; 0 means no schedule.
		 * @param \WP_Post $post   Post.
		 */
		return max( 0, (int) apply_filters( 'stalemender_review_months', $months, $post ) );
	}

	/**
	 * Due date, or null when the post has no schedule.
	 *
	 * @param \WP_Post    $post Post.
	 * @param string|null $reviewed_at Last review (GMT, Y-m-d H:i:s).
	 * @param int|null    $override Per-post override.
	 */
	public function due( \WP_Post $post, ?string $reviewed_at, ?int $override ): ?\DateTimeImmutable {
		$months = $this->months_for( $post, $override );
		if ( $months <= 0 ) {
			return null;
		}
		$modified = (int) strtotime( $post->post_modified_gmt . ' UTC' );
		$reviewed = $reviewed_at ? (int) strtotime( $reviewed_at . ' UTC' ) : 0;
		$basis    = gmdate( 'Y-m-d', max( $modified, $reviewed ) + self::offset() );
		$due      = \DateTimeImmutable::createFromFormat( '!Y-m-d', self::add_months( $basis, $months ), wp_timezone() );
		return $due ? $due : null;
	}

	/**
	 * State of a due date.
	 *
	 * @param \DateTimeImmutable|null $due Due date.
	 * @param \DateTimeImmutable|null $today Today (defaults to today in the site timezone).
	 */
	public function state( ?\DateTimeImmutable $due, ?\DateTimeImmutable $today = null ): string {
		if ( null === $due ) {
			return self::NONE;
		}
		$today = $today ? $today->format( 'Y-m-d' ) : self::today();
		$day   = $due->format( 'Y-m-d' );
		if ( $day < $today ) {
			return self::OVERDUE;
		}
		return $day <= self::soon_limit( $today ) ? self::DUE_SOON : self::SCHEDULED;
	}

	/**
	 * Today in the site timezone (Y-m-d).
	 */
	public static function today(): string {
		return gmdate( 'Y-m-d', time() + self::offset() );
	}

	/**
	 * Last day that counts as "due soon" (Y-m-d).
	 *
	 * @param string $today Today (Y-m-d).
	 */
	public static function soon_limit( string $today ): string {
		return gmdate( 'Y-m-d', (int) strtotime( $today . ' 00:00:00 UTC' ) + self::SOON_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * The site's current UTC offset in seconds.
	 */
	public static function offset(): int {
		return wp_timezone()->getOffset( new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * Add calendar months to a date, clamping to the month's last day (as MySQL's DATE_ADD does).
	 *
	 * @param string $date Y-m-d.
	 * @param int    $months Months.
	 * @return string Y-m-d.
	 */
	public static function add_months( string $date, int $months ): string {
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $date ) );
		$index             = $y * 12 + ( $m - 1 ) + $months;
		$year              = intdiv( $index, 12 );
		$month             = $index % 12 + 1;
		$last              = (int) gmdate( 't', (int) gmmktime( 0, 0, 0, $month, 1, $year ) );
		return sprintf( '%04d-%02d-%02d', $year, $month, min( $d, $last ) );
	}

	/**
	 * Days from today to a due date (negative when overdue).
	 *
	 * @param \DateTimeImmutable $due Due.
	 */
	public static function days_until( \DateTimeImmutable $due ): int {
		return (int) round( ( strtotime( $due->format( 'Y-m-d' ) . ' UTC' ) - strtotime( self::today() . ' UTC' ) ) / DAY_IN_SECONDS );
	}
}
