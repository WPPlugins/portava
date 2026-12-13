<?php
/**
 * Plugin Name: Portava
 * Description: Show your Portava portal's events, news and business directory on your own site. Server-rendered for SEO and cached, with shortcodes, Gutenberg blocks, native Elementor widgets, news articles hosted as pages on your site, and content sync for Elementor Pro Loop Grid and JetEngine.
 * Version: 0.5.3
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Author: Portava
 * Author URI: https://portava.ai
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: portava
 * Domain Path: /languages
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

define( 'PORTAVA_VERSION', '0.5.3' );
define( 'PORTAVA_DISABLE_UPDATER', true );
define( 'PORTAVA_PLUGIN_FILE', __FILE__ );
define( 'PORTAVA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

if ( ! defined( 'PORTAVA_DEFAULT_API_BASE' ) ) {
	// A wp-config.php define wins, so a build against another environment needs no code edit.
	define( 'PORTAVA_DEFAULT_API_BASE', 'https://app.portava.ai' );
}

require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-plugin.php';

Portava_Plugin::instance();

// The plugin's first lifecycle hooks, and the content sync is why: cron wants
// scheduling on activation and clearing on deactivation, and activation is
// the one affordable moment to flush rewrite rules for the new post types.
// After instance(), so the engine class is loaded when these fire.
register_activation_hook( __FILE__, array( 'Portava_Sync_Engine', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Portava_Sync_Engine', 'deactivate' ) );
