<?php
/**
 * Admin notices.
 *
 * @package Stalemender
 */

namespace Stalemender\Admin;

use Stalemender\Db\ScanRepository;
use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * First-audit prompt + outbound blocked warning.
 */
class Notices {

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Constructor.
	 *
	 * @param ScanRepository $scans Scans.
	 */
	public function __construct( ScanRepository $scans ) {
		$this->scans = $scans;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_stalemender_dismiss_notice', array( $this, 'dismiss' ) );
	}

	/**
	 * Render.
	 */
	public function render(): void {
		if ( ! current_user_can( Settings::capability( 'notices' ) ) ) {
			return;
		}
		$screen    = get_current_screen();
		$page      = Menu::current_page();
		$dismissed = (array) get_user_meta( get_current_user_id(), 'stalemender_dismissed_notices', true );
		if ( ! $this->scans->latest() && ! in_array( 'first_audit', $dismissed, true ) && '' === $page && in_array( $screen->id ?? '', array( 'dashboard', 'plugins' ), true ) ) {
			printf(
				'<div class="notice notice-info is-dismissible stalemender-notice"><p><strong>%s</strong> %s <a class="button button-primary" href="%s">%s</a> <a href="%s">%s</a></p></div>',
				esc_html__( 'Stalemender is ready.', 'stalemender' ),
				esc_html__( 'Run your first audit to score every post for freshness.', 'stalemender' ),
				esc_url( admin_url( 'admin.php?page=stalemender' ) ),
				esc_html__( 'Open Stalemender', 'stalemender' ),
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=stalemender_dismiss_notice&notice=first_audit' ), 'stalemender_dismiss_first_audit' ) ),
				esc_html__( 'Dismiss', 'stalemender' )
			);
		}
		if ( '' !== $page && get_option( 'stalemender_outbound_blocked' ) ) {
			printf( '<div class="notice notice-warning"><p><strong>%s</strong> %s</p></div>', esc_html__( 'Outbound HTTP looks blocked on this server.', 'stalemender' ), esc_html__( 'The broken-outbound-link signal is skipped and its weight redistributed until requests succeed again.', 'stalemender' ) );
		}
	}

	/**
	 * Dismiss handler.
	 */
	public function dismiss(): void {
		if ( ! current_user_can( Settings::capability( 'notices' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'stalemender' ) );
		}
		$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		check_admin_referer( 'stalemender_dismiss_' . $notice );
		$dismissed   = (array) get_user_meta( get_current_user_id(), 'stalemender_dismissed_notices', true );
		$dismissed[] = $notice;
		update_user_meta( get_current_user_id(), 'stalemender_dismissed_notices', array_values( array_unique( array_filter( $dismissed ) ) ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
