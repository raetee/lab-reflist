<?php
/**
 * Deletes the plugin's data when the plugin is deleted, if the site asked for that in Settings.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist;

use LabReflist\Admin\PostType;
use LabReflist\Cron\Runner;
use LabReflist\Support\Options;

/**
 * Called from uninstall.php, with the plugin not loaded. Nothing is deleted unless "Delete all lists and
 * settings when the plugin is deleted" is ticked, so data survives a reinstall by default. On multisite,
 * each site follows its own setting.
 */
final class Uninstaller {

	/**
	 * Runs for this site, or for every site of a network.
	 */
	public static function run(): void {
		if ( ! is_multisite() ) {
			self::site();
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::site();
			restore_current_blog();
		}
	}

	/**
	 * Deletes this site's data if its settings allow it.
	 */
	public static function site(): void {
		if ( empty( Options::all()['delete_on_uninstall'] ) ) {
			return;
		}

		// Lists, with their settings, stored results and revisions. Deleted 100 at a time.
		do {
			$ids = get_posts(
				array(
					'post_type'   => PostType::NAME,
					'post_status' => array_values( get_post_stati() ),
					'fields'      => 'ids',
					'numberposts' => 100,
				)
			);
			foreach ( $ids as $id ) {
				wp_delete_post( (int) $id, true );
			}
		} while ( array() !== $ids );

		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( Activator::CAP );
		}

		Runner::unschedule();
		self::delete_options();
	}

	/**
	 * Settings, diagnostics, locks and cached HTML: every option and transient named labrl_….
	 */
	private static function delete_options(): void {
		global $wpdb;

		delete_option( Options::OPTION );

		// Cached list HTML and notices are transients with generated names, so they are found by prefix.
		// With a persistent object cache they are not in this table; they expire on their own (at most a week).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall; no core API deletes by prefix.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'labrl_' ) . '%',
				$wpdb->esc_like( '_transient_labrl_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_labrl_' ) . '%'
			)
		);
		wp_cache_delete( 'alloptions', 'options' );
	}
}
