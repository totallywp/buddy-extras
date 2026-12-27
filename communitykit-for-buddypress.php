<?php
/**
 * Plugin Name:       CommunityKit for BuddyPress
 * Plugin URI:        https://totallywp.com/docs/product/communitykit/
 * Description:       Social features for BuddyPress communities: member Walls with likes, reactions, post editing, following, mentions and privacy tools. Each one can be switched on or off.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  buddypress
 * Author:            TotallyWP
 * Author URI:        https://totallywp.com
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       communitykit-for-buddypress
 * Domain Path:       /languages
 *
 * @package CommunityKit
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version. Keep equal to "Version" above; also used to bust the browser
 * cache of the plugin's own scripts and styles.
 */
define( 'COMMUNITYKIT_VERSION', '1.0.0' );
define( 'COMMUNITYKIT_FILE', __FILE__ );
define( 'COMMUNITYKIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'COMMUNITYKIT_URL', plugin_dir_url( __FILE__ ) );

/**
 * This copy leaves Photos to another plugin (includes/photos-elsewhere.php).
 *
 * Never remove it, also now that this plugin has no Photos at all: MediaKit
 * asks for it, not for a version. Without it MediaKit takes this
 * for a copy from before 1.6.0, which runs Photos itself, and stays off: a
 * site that updated would have no photos. 2 (4.0.0): the photo rules of this
 * plugin (Block and Mute, Post Audience, the safety tools) hang on MediaKit's
 * own hook names (mediakit_bp_photos_*); MediaKit 0.4.0 waits for
 * a copy below 2, which still uses the old names.
 *
 * @since 1.6.0
 */
define( 'COMMUNITYKIT_PHOTOS_STEPS_ASIDE', 2 );

/**
 * This copy leaves nine modules to the add-on CommunityKit Pro
 * (includes/pro-modules.php) and has what they stand on.
 *
 * Never remove it: CommunityKit Pro asks for it, not for a version. Without
 * it Pro takes this for a copy that has those modules itself (every one until
 * 2.0.0) and does nothing. Raise the number when Pro needs something new from
 * this plugin. 2 (4.0.0): warning and suspending are Pro's, approving what
 * waits is here; a Pro made for 1 is held back (communitykit_pro_hold_back()).
 *
 * @since 3.0.0
 */
define( 'COMMUNITYKIT_OPEN_CORE', 2 );

// What a site set up for BuddyBoss 3.x or Buddy Classic. Loaded first: it reads
// the constants a site may have defined in wp-config.php.
require_once COMMUNITYKIT_DIR . 'includes/old-setups.php';
require_once COMMUNITYKIT_DIR . 'includes/functions.php';
require_once COMMUNITYKIT_DIR . 'includes/class-communitykit-plugin.php';

CommunityKit_Plugin::init();

// A CommunityKit Pro too old for this copy registers nothing (includes/pro-modules.php).
add_action( 'plugins_loaded', 'communitykit_pro_hold_back', 0 );

register_activation_hook( __FILE__, array( 'CommunityKit_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CommunityKit_Plugin', 'deactivate' ) );
