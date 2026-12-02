<?php
/**
 * Plugin Name: Slugstay
 * Description: Serve files from the uploads directory at public paths such as ads.txt or pdfs/report.pdf.
 * Version: 1.0.5
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: 5ivecanons
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: slugstay
 *
 * @package Slugstay
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SLUGSTAY_VERSION', '1.0.5' );
define( 'SLUGSTAY_PLUGIN_FILE', __FILE__ );
define( 'SLUGSTAY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once SLUGSTAY_PLUGIN_DIR . 'includes/class-slugstay-plugin.php';

/**
 * Boot the plugin.
 *
 * @return Slugstay_Plugin
 */
function slugstay_plugin() {
	return Slugstay_Plugin::instance();
}

register_activation_hook( __FILE__, 'slugstay_activate' );
register_deactivation_hook( __FILE__, 'slugstay_deactivate' );

/**
 * Register the post type, default upload types, and rewrite rules.
 */
function slugstay_activate() {
	slugstay_plugin()->on_activate();
}

/**
 * Drop this plugin's rewrite rules.
 */
function slugstay_deactivate() {
	slugstay_plugin()->on_deactivate();
}

slugstay_plugin();
