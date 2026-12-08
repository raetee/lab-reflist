<?php
/**
 * Plugin Name:       Lab Reflist
 * Plugin URI:        https://github.com/raetee/lab-reflist
 * Description:       Shows lists of scientific references on your site, each generated from a saved Europe PMC or PubMed search and refreshed in the background.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            raetee
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lab-reflist
 * Domain Path:       /languages
 *
 * @package LabReflist
 */

/*
 * Copyright (C) 2026 raetee
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without
 * even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 */

defined( 'ABSPATH' ) || exit;

define( 'LABRL_VERSION', '0.1.0' );
define( 'LABRL_FILE', __FILE__ );
define( 'LABRL_DIR', plugin_dir_path( __FILE__ ) );

require_once LABRL_DIR . 'includes/Autoloader.php';
\LabReflist\Autoloader::register( 'LabReflist\\', LABRL_DIR . 'includes/' );

register_activation_hook( __FILE__, array( \LabReflist\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \LabReflist\Activator::class, 'deactivate' ) );
add_action( 'plugins_loaded', array( \LabReflist\Plugin::class, 'boot' ) );
