<?php
/**
 * Suggested privacy policy text.
 *
 * @package Stalemender
 */

namespace Stalemender\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a paragraph to Settings → Privacy → Policy Guide describing what the plugin does with data.
 */
class PrivacyPolicy {

	/**
	 * Hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'add_content' ) );
	}

	/**
	 * Register the suggested text.
	 */
	public function add_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for sites that use Stalemender to audit their content.', 'stalemender' ) . '</p>'
			. '<p>' . esc_html__( 'This site uses a content audit tool that scores published posts and pages on the site\'s own server. It records nothing about visitors and sets no cookies. Editorial notes and assignments created in the tool are stored with the account of the staff member who made them.', 'stalemender' ) . '</p>'
			. '<p>' . esc_html__( 'If the site administrator connects Google Search Console, the tool reads search performance figures for this site from Google. If the administrator enables the optional AI refresh brief, the title, headings and up to the first 6,000 characters of a post may be sent to the AI provider the administrator selected when an editor requests a brief for that post. To check for broken links, the site\'s server may make requests to the websites linked from its own content.', 'stalemender' ) . '</p>';

		wp_add_privacy_policy_content( 'Stalemender', $content );
	}
}
