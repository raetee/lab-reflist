<?php
/**
 * Activation tasks: grants the plugin's capability to Administrators and Editors.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist;

use LabReflist\Cron\Runner;

/**
 * Capabilities are stored per site. On multisite, sites get them lazily on their first admin page load
 * (ensure_caps() on admin_init), so network activation does not have to loop through every site.
 */
final class Activator {

	public const CAP = 'manage_labrl_lists';

	/** Option recording that this site's roles have been set up (value: plugin version). */
	private const CAPS_OPTION = 'labrl_caps_version';

	private const DEFAULT_ROLES = array( 'administrator', 'editor' );

	/**
	 * Activation hook.
	 */
	public static function activate(): void {
		self::grant_caps();
		Runner::schedule();
	}

	/**
	 * Deactivation hook: stops background refreshes. Lists and settings are kept.
	 */
	public static function deactivate(): void {
		Runner::unschedule();
	}

	/**
	 * Grants the capability if this site has not been set up yet.
	 */
	public static function ensure_caps(): void {
		if ( false === get_option( self::CAPS_OPTION ) ) {
			self::grant_caps();
		}
	}

	/**
	 * Adds the capability to the default roles.
	 */
	public static function grant_caps(): void {
		foreach ( self::DEFAULT_ROLES as $role_name ) {
			$role = get_role( $role_name );
			if ( null !== $role ) {
				$role->add_cap( self::CAP );
			}
		}
		update_option( self::CAPS_OPTION, LABRL_VERSION, false );
	}
}
