<?php
/**
 * Plugin Name:       Repo Bridge Forge
 * Plugin URI:        https://github.com/gunjanjaswal/RepoBridgeForge
 * Description:        Publish WordPress content from a GitHub repository. Markdown files with YAML front matter become posts, kept in sync from the branch you choose.
 * Version:           0.3.1
 * Requires at least: 5.8
 * Tested up to:      7.2
 * Requires PHP:      7.4
 * Author:            Gunjan Jaswal
 * Author URI:        https://gunjanjaswal.me
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       repobridgeforge
 *
 * @package WP_GitHub_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'REPOBRIDGEFORGE_VERSION', '0.3.1' );
define( 'REPOBRIDGEFORGE_PLUGIN_FILE', __FILE__ );
define( 'REPOBRIDGEFORGE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'REPOBRIDGEFORGE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'REPOBRIDGEFORGE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'includes/class-markdown.php';
require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'includes/class-logger.php';
require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'includes/class-settings.php';
require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'includes/class-github-client.php';
require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'includes/class-content-parser.php';
require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'includes/class-sync-engine.php';
require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'includes/class-plugin.php';

if ( is_admin() ) {
	require_once REPOBRIDGEFORGE_PLUGIN_DIR . 'admin/class-admin-page.php';
}

register_activation_hook( __FILE__, array( 'RepoBridgeForge_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RepoBridgeForge_Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		RepoBridgeForge_Plugin::instance()->init();
	}
);
