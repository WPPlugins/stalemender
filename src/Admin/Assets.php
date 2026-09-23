<?php
/**
 * Admin assets.
 *
 * @package Stalemender
 */

namespace Stalemender\Admin;

use Stalemender\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the React bundle + CSS on plugin pages.
 */
class Assets {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * JS data.
	 */
	public function data(): array {
		return array(
			'restUrl'     => esc_url_raw( rest_url( 'stalemender/v1' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'adminUrl'    => admin_url(),
			'auditUrl'    => admin_url( 'admin.php?page=stalemender-audit' ),
			'settingsUrl' => admin_url( 'admin.php?page=stalemender-settings' ),
			'canManage'   => current_user_can( 'manage_options' ),
			'queueOk'     => function_exists( 'as_enqueue_async_action' ),
			'version'     => STALEMENDER_VERSION,
			'weights'     => Settings::default_weights(),
			'postTypes'   => $this->settings->post_types(),
			'screen'      => Menu::screen(),
		);
	}

	/**
	 * Enqueue.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function enqueue( string $hook ): void {
		wp_register_style( 'stalemender-admin', STALEMENDER_URL . 'assets/css/admin.css', array( 'wp-components' ), STALEMENDER_VERSION );
		if ( '' !== Menu::current_page() ) {
			$asset = $this->asset( 'admin' );
			wp_enqueue_script( 'stalemender-admin', STALEMENDER_URL . 'assets/build/admin.js', $asset['dependencies'], $asset['version'], true );
			wp_set_script_translations( 'stalemender-admin', 'stalemender', STALEMENDER_DIR . 'languages' );
			wp_localize_script( 'stalemender-admin', 'stalemenderData', $this->data() );
			wp_enqueue_style( 'stalemender-admin' );
		}
		if ( 'index.php' === $hook ) {
			wp_enqueue_style( 'stalemender-admin' );
		}
	}

	/**
	 * Read the wp-scripts asset file.
	 *
	 * @param string $name Entry.
	 * @return array{dependencies:string[], version:string}
	 */
	private function asset( string $name ): array {
		$file = STALEMENDER_DIR . 'assets/build/' . $name . '.asset.php';
		if ( file_exists( $file ) ) {
			$asset = include $file;
			if ( is_array( $asset ) ) {
				return array(
					'dependencies' => (array) ( $asset['dependencies'] ?? array() ),
					'version'      => (string) ( $asset['version'] ?? STALEMENDER_VERSION ),
				);
			}
		}
		return array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
			'version'      => STALEMENDER_VERSION,
		);
	}
}
