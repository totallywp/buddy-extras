<?php
/**
 * Plugin Name:       Buddy Extras
 * Plugin URI:        https://totallywp.com/docs/product/buddy-extras/
 * Description:       Social features for BuddyPress communities: member Walls with likes, reactions, post editing, following, mentions and privacy tools. Each one can be switched on or off.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  buddypress
 * Author:            TotallyWP
 * Author URI:        https://totallywp.com
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       buddy-extras
 * Domain Path:       /languages
 *
 * @package Buddy_Extras
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin file of this plugin's former copy, Buddy Classic Extras.
 */
define( 'BUDDY_EXTRAS_FORMER_PLUGIN', 'buddy-classic-extras/buddy-classic-extras.php' );

/**
 * Tells who may manage plugins that Buddy Classic Extras, the copy of this
 * plugin under its former name, is still active, and that this copy waits
 * until it is switched off. Never switches it off itself.
 *
 * @since 1.3.0
 * @since 4.0.0 A notice instead of switching the old copy off.
 */
function buddy_extras_former_copy_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$plugins = is_network_admin() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' );
	printf(
		'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
		esc_html__( 'Buddy Extras does nothing while Buddy Classic Extras, its earlier version under a former name, is active. Deactivate Buddy Classic Extras: your settings and content stay, and Buddy Extras takes over.', 'buddy-extras' ),
		esc_url( $plugins ),
		esc_html__( 'Go to Plugins', 'buddy-extras' )
	);
}

// Buddy Extras was called Buddy Classic Extras (folder buddy-classic-extras)
// until 1.2.x. While that copy is active it loads first (it sorts first) and
// the two would run everything twice, so this copy stays idle and asks the
// site's administrator to switch the old one off.
if ( defined( 'BC_EXTRAS_VERSION' ) ) {
	add_action( 'admin_notices', 'buddy_extras_former_copy_notice' );
	add_action( 'network_admin_notices', 'buddy_extras_former_copy_notice' );
	return;
}

/**
 * Plugin version. Keep equal to "Version" above; also used to bust the browser
 * cache of the plugin's own scripts and styles.
 */
define( 'BUDDY_EXTRAS_VERSION', '1.0.0' );
define( 'BUDDY_EXTRAS_FILE', __FILE__ );
define( 'BUDDY_EXTRAS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BUDDY_EXTRAS_URL', plugin_dir_url( __FILE__ ) );

/**
 * This copy leaves Photos to another plugin (includes/photos-elsewhere.php).
 *
 * Never remove it, also now that this plugin has no Photos at all: Buddy
 * Media asks for it, not for a version. Without it Buddy Media takes this
 * for a copy from before 1.6.0, which runs Photos itself, and stays off: a
 * site that updated would have no photos. 2 (4.0.0): the photo rules of this
 * plugin (Block and Mute, Post Audience, the safety tools) hang on Buddy
 * Media's own hook names (buddy_media_photos_*); Buddy Media 0.4.0 waits for
 * a copy below 2, which still uses the old names.
 *
 * @since 1.6.0
 */
define( 'BUDDY_EXTRAS_PHOTOS_STEPS_ASIDE', 2 );

/**
 * This copy leaves nine modules to the add-on Buddy Extras Pro
 * (includes/pro-modules.php) and has what they stand on.
 *
 * Never remove it: Buddy Extras Pro asks for it, not for a version. Without
 * it Pro takes this for a copy that has those modules itself (every one until
 * 2.0.0) and does nothing. Raise the number when Pro needs something new from
 * this plugin. 2 (4.0.0): warning and suspending are Pro's, approving what
 * waits is here; a Pro made for 1 is held back (buddy_extras_pro_hold_back()).
 *
 * @since 3.0.0
 */
define( 'BUDDY_EXTRAS_OPEN_CORE', 2 );

// What a site set up for BuddyBoss 3.x or Buddy Classic. Loaded first: it reads
// the constants a site may have defined in wp-config.php.
require_once BUDDY_EXTRAS_DIR . 'includes/old-setups.php';
require_once BUDDY_EXTRAS_DIR . 'includes/functions.php';
require_once BUDDY_EXTRAS_DIR . 'includes/class-buddy-extras-plugin.php';

Buddy_Extras_Plugin::init();

// A Buddy Extras Pro too old for this copy registers nothing (includes/pro-modules.php).
add_action( 'plugins_loaded', 'buddy_extras_pro_hold_back', 0 );

// The old copy's uninstall guard (Buddy Classic Extras, the former name).
require_once BUDDY_EXTRAS_DIR . 'includes/former-names.php';

register_activation_hook( __FILE__, array( 'Buddy_Extras_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Buddy_Extras_Plugin', 'deactivate' ) );
