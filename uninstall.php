<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Data is only removed if the site ticked
 * "Delete all lists and settings when the plugin is deleted" in Reference Lists → Settings.
 *
 * @package LabReflist
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/Autoloader.php';
\LabReflist\Autoloader::register( 'LabReflist\\', __DIR__ . '/includes/' );
\LabReflist\Uninstaller::run();
