<?php
/**
 * Plugin Name:       Wayne's Web World Master Login
 * Plugin URI:        https://wayneswebworld.com.au/plugins-and-apps/
 * Description:       Branded login page with live preview, brute-force lockouts you can never get stuck behind (whitelist + email unlock link + emergency switch), login alerts, activity log and maintenance mode.
 * Version:           3.3.4
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Wayne's Web World
 * Author URI:        https://wayneswebworld.com.au
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wayneswebworld-master-login
 *
 * Emergency switches (add to wp-config.php above "That's all, stop editing!"):
 *   define( 'WWWML_DISABLE_LOCKOUT', true );     // turns off all login blocking
 *   define( 'WWWML_DISABLE_MAINTENANCE', true ); // turns off maintenance mode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WWWML_VERSION', '3.3.4' );
define( 'WWWML_FILE', __FILE__ );
define( 'WWWML_DIR', plugin_dir_path( __FILE__ ) );
define( 'WWWML_URL', plugin_dir_url( __FILE__ ) );
define( 'WWWML_OPTION', 'wwwml_settings' );

/**
 * Address of the plugin's author, read from the "Author URI" in the plugin header.
 *
 * @param string $path Optional path to add, e.g. "shop/master-login-pro/".
 * @return string
 */
function wwwml_author_url( $path = '' ) {
	static $base = null;
	if ( null === $base ) {
		$data = get_file_data( WWWML_FILE, array( 'uri' => 'Author URI' ) );
		$base = trailingslashit( (string) $data['uri'] );
	}
	return $base . ltrim( (string) $path, '/' );
}

require_once WWWML_DIR . 'includes/class-wwwml-settings.php';
require_once WWWML_DIR . 'includes/class-wwwml-ip.php';
require_once WWWML_DIR . 'includes/class-wwwml-log.php';
require_once WWWML_DIR . 'includes/class-wwwml-alerts.php';
require_once WWWML_DIR . 'includes/class-wwwml-lockout.php';
require_once WWWML_DIR . 'includes/class-wwwml-login-ui.php';
require_once WWWML_DIR . 'includes/class-wwwml-maintenance.php';
require_once WWWML_DIR . 'includes/class-wwwml-migration.php';
require_once WWWML_DIR . 'includes/class-wwwml-admin.php';

/**
 * Boot the plugin.
 */
function wwwml_boot() {
	WWWML_Migration::maybe_run();

	WWWML_Lockout::init();
	WWWML_Login_UI::init();
	WWWML_Maintenance::init();

	if ( is_admin() ) {
		WWWML_Admin::init();
	}

	/**
	 * Fires once the free plugin is fully loaded. Add-ons can hook in here.
	 */
	do_action( 'wwwml_loaded' );
}
// Boot on init so translations (loaded automatically by WordPress.org) are ready (WordPress 6.7+).
add_action( 'init', 'wwwml_boot', 1 );

register_activation_hook( __FILE__, array( 'WWWML_Migration', 'activate' ) );
