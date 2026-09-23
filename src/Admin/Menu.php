<?php
/**
 * Admin menu.
 *
 * @package Stalemender
 */

namespace Stalemender\Admin;

use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard / Audit / Settings pages (React mounts).
 */
class Menu {

	const SLUG = 'stalemender';

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_filter( 'plugin_action_links_' . STALEMENDER_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public function register_menu(): void {
		$cap = Settings::capability( 'menu' );
		add_menu_page( __( 'Stalemender', 'stalemender' ), __( 'Stalemender', 'stalemender' ), $cap, self::SLUG, array( $this, 'render' ), self::icon() );
		add_submenu_page( self::SLUG, __( 'Dashboard', 'stalemender' ), __( 'Dashboard', 'stalemender' ), $cap, self::SLUG, array( $this, 'render' ) );
		add_submenu_page( self::SLUG, __( 'Audit', 'stalemender' ), __( 'Audit', 'stalemender' ), $cap, self::SLUG . '-audit', array( $this, 'render' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'stalemender' ), __( 'Settings', 'stalemender' ), 'manage_options', self::SLUG . '-settings', array( $this, 'render' ) );
	}

	/**
	 * Current plugin page slug ('' when not on one).
	 */
	public static function current_page(): string {
		if ( empty( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
			return '';
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return 0 === strpos( $page, self::SLUG ) ? $page : '';
	}

	/**
	 * Screen key for the React router.
	 */
	public static function screen(): string {
		$page = self::current_page();
		if ( self::SLUG . '-audit' === $page ) {
			return 'audit';
		}
		if ( self::SLUG . '-settings' === $page ) {
			return 'settings';
		}
		return 'dashboard';
	}

	/**
	 * Plugin row links.
	 *
	 * @param array $links Links.
	 */
	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-audit' ) ) . '">' . esc_html__( 'Audit', 'stalemender' ) . '</a>', '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings' ) ) . '">' . esc_html__( 'Settings', 'stalemender' ) . '</a>' );
		return $links;
	}

	/**
	 * React mount.
	 */
	public function render(): void {
		echo '<div class="wrap stalemender-wrap"><div id="stalemender-app" data-screen="' . esc_attr( self::screen() ) . '"><p class="stalemender-loading">' . esc_html__( 'Loading Stalemender…', 'stalemender' ) . '</p></div></div>';
	}

	/**
	 * Menu icon (radar sweep).
	 */
	public static function icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M10 1a9 9 0 1 0 9 9h-2a7 7 0 1 1-7-7V1z"/><path fill="#a7aaad" d="M10 5a5 5 0 1 0 5 5h-2a3 3 0 1 1-3-3V5z"/><path fill="#a7aaad" d="M10 9.2 16.5 3l.9.9L11 10.4z"/><circle cx="10" cy="10" r="1.4" fill="#a7aaad"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
