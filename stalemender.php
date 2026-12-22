<?php
/**
 * Plugin Name:       Stalemender – Content Audit, Stale Post Finder & Content Decay Report
 * Plugin URI:        https://emtiazzahid.github.io/plugins/stalemender/
 * Description:       Scores every post for staleness, thin content, orphan pages and lost Search Console traffic, then hands you a prioritised list of what to refresh.
 * Version:           1.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Emtiaz Zahid
 * Author URI:        https://github.com/emtiazzahid
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stalemender
 * Domain Path:       /languages
 *
 * @package Stalemender
 */

defined( 'ABSPATH' ) || exit;

define( 'STALEMENDER_VERSION', '1.2.0' );
define( 'STALEMENDER_FILE', __FILE__ );
define( 'STALEMENDER_DIR', plugin_dir_path( __FILE__ ) );
define( 'STALEMENDER_URL', plugin_dir_url( __FILE__ ) );
define( 'STALEMENDER_BASENAME', plugin_basename( __FILE__ ) );

require_once STALEMENDER_DIR . 'src/Autoloader.php';
Stalemender\Autoloader::register();

if ( file_exists( STALEMENDER_DIR . 'lib/action-scheduler/action-scheduler.php' ) ) {
	require_once STALEMENDER_DIR . 'lib/action-scheduler/action-scheduler.php';
}

register_activation_hook( __FILE__, array( 'Stalemender\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Stalemender\Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		Stalemender\Plugin::instance();
	}
);
