<?php
/**
 * Database schema.
 *
 * @package Stalemender
 */

namespace Stalemender\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the custom tables.
 */
final class Schema {

	const VERSION = '1.1.0';

	/**
	 * Table name.
	 *
	 * @param string $name Short name.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'stalemender_' . $name;
	}

	/**
	 * All tables.
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		return array( self::table( 'scores' ), self::table( 'links' ), self::table( 'notes' ), self::table( 'scans' ), self::table( 'ai_usage' ) );
	}

	/**
	 * Install.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$scores  = self::table( 'scores' );
		$links   = self::table( 'links' );
		$notes   = self::table( 'notes' );
		$scans   = self::table( 'scans' );
		$usage   = self::table( 'ai_usage' );

		dbDelta(
			"CREATE TABLE {$scores} (
  post_id bigint(20) unsigned NOT NULL,
  score tinyint(3) unsigned NOT NULL DEFAULT 0,
  band varchar(10) NOT NULL DEFAULT 'fresh',
  signals longtext NULL,
  word_count int(10) unsigned NOT NULL DEFAULT 0,
  inbound_links int(10) unsigned NOT NULL DEFAULT 0,
  outdated_mentions smallint(5) unsigned NOT NULL DEFAULT 0,
  clicks_28 int(10) unsigned NULL,
  clicks_prev_28 int(10) unsigned NULL,
  impressions_28 int(10) unsigned NULL,
  position_28 decimal(5,2) NULL,
  trend_pct decimal(6,2) NULL,
  status varchar(15) NOT NULL DEFAULT 'none',
  assignee bigint(20) unsigned NULL,
  reviewed_at datetime NULL,
  scanned_at datetime NOT NULL,
  review_months tinyint(3) unsigned NULL,
  PRIMARY KEY  (post_id),
  KEY score (score),
  KEY band (band),
  KEY status (status),
  KEY trend (trend_pct),
  KEY scanned (scanned_at)
) {$charset};
CREATE TABLE {$links} (
  source_id bigint(20) unsigned NOT NULL,
  target_id bigint(20) unsigned NOT NULL,
  anchor varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (source_id, target_id),
  KEY target (target_id)
) {$charset};
CREATE TABLE {$notes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  kind varchar(15) NOT NULL DEFAULT 'note',
  body longtext NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post (post_id, created_at)
) {$charset};
CREATE TABLE {$scans} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  started_at datetime NOT NULL,
  finished_at datetime NULL,
  total int(10) unsigned NOT NULL DEFAULT 0,
  done int(10) unsigned NOT NULL DEFAULT 0,
  avg_score decimal(5,2) NULL,
  band_counts varchar(255) NULL,
  status varchar(10) NOT NULL DEFAULT 'running',
  PRIMARY KEY  (id),
  KEY status (status)
) {$charset};
CREATE TABLE {$usage} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  feature varchar(40) NOT NULL,
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created (created_at)
) {$charset};"
		);
		update_option( 'stalemender_db_version', self::VERSION );
	}

	/**
	 * Upgrade if needed.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'stalemender_db_version' ) !== self::VERSION ) {
			self::install();
		}
	}
}
