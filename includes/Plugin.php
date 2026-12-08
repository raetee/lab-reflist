<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist;

use LabReflist\Admin\DebugPage;

/**
 * Entry point, called on plugins_loaded.
 */
final class Plugin {

	/**
	 * Registers hooks.
	 */
	public static function boot(): void {
		if ( is_admin() ) {
			( new DebugPage() )->register();
		}
	}
}
