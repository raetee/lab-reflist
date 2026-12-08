<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist;

use LabReflist\Admin\Assets;
use LabReflist\Admin\HelpPage;
use LabReflist\Admin\ListEditor;
use LabReflist\Admin\ListTable;
use LabReflist\Admin\PostType;
use LabReflist\Admin\SettingsPage;
use LabReflist\Block\Block;
use LabReflist\Cron\Runner;
use LabReflist\Frontend\Shortcode;
use LabReflist\Render\Renderer;
use LabReflist\Rest\ListsController;
use LabReflist\Rest\PreviewController;
use LabReflist\Rest\QueryHelperController;
use LabReflist\Rest\RefreshController;

/**
 * Entry point, called on plugins_loaded.
 */
final class Plugin {

	/**
	 * Registers hooks.
	 */
	public static function boot(): void {
		add_action( 'init', array( PostType::class, 'register' ) );
		add_action( 'init', array( Shortcode::class, 'register' ) );
		add_action( 'init', array( Renderer::class, 'register_style' ) );
		add_action( 'init', array( Block::class, 'register' ), 11 );
		add_action( 'rest_api_init', array( ListsController::class, 'register_routes' ) );
		add_action( 'rest_api_init', array( PreviewController::class, 'register_routes' ) );
		add_action( 'rest_api_init', array( QueryHelperController::class, 'register_routes' ) );
		add_action( 'rest_api_init', array( RefreshController::class, 'register_routes' ) );
		add_action( Runner::HOOK, array( Runner::class, 'run' ) );
		add_action( Runner::SINGLE_HOOK, array( Runner::class, 'run_single' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( Activator::class, 'ensure_caps' ) );
			add_action( 'admin_init', array( Runner::class, 'schedule' ) );
			add_action( 'admin_menu', array( SettingsPage::class, 'add_menu' ) );
			add_action( 'admin_menu', array( HelpPage::class, 'add_menu' ) );
			add_action( 'current_screen', array( HelpPage::class, 'help_tabs' ) );
			add_action( 'admin_enqueue_scripts', array( Assets::class, 'enqueue' ) );
			add_filter( 'wp_get_revision_ui_diff', array( PostType::class, 'revision_diff' ), 10, 3 );
			SettingsPage::register();
			ListEditor::register();
			ListTable::register();
		}
	}
}
