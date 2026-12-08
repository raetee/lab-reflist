<?php
/**
 * Admin CSS and JavaScript, loaded only on the plugin's own screens.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

/**
 * Plain JavaScript using WordPress's bundled wp-api-fetch and wp-i18n; no build step.
 */
final class Assets {

	/**
	 * Enqueues assets. Hooked to admin_enqueue_scripts.
	 */
	public static function enqueue(): void {
		$screen = get_current_screen();
		if ( null === $screen || PostType::NAME !== $screen->post_type ) {
			return;
		}
		$url = plugin_dir_url( LABRL_FILE ) . 'assets/';
		wp_enqueue_style( 'labrl-admin', $url . 'css/admin.css', array(), LABRL_VERSION );
		wp_enqueue_script( 'labrl-admin', $url . 'js/admin.js', array( 'wp-a11y', 'wp-api-fetch', 'wp-i18n' ), LABRL_VERSION, array( 'in_footer' => true ) );
		wp_set_script_translations( 'labrl-admin', 'lab-reflist', LABRL_DIR . 'languages' );
	}
}
