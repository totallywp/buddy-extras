<?php
/**
 * Plugin Name:       Buddy Extras to CommunityKit
 * Plugin URI:        https://totallywp.com/docs/communitykit-updates/
 * Description:       Moves the settings and records of Buddy Extras 1.0.0 to CommunityKit for BuddyPress, once. Open Tools > Move to CommunityKit, and delete this plugin afterwards.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  buddypress
 * Author:            TotallyWP
 * Author URI:        https://totallywp.com
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 *
 * A separate plugin, because CommunityKit itself reads none of the old names (AGENTS.md, "No old names").
 * The names come from docs/stored-names.md.
 *
 * @package CommunityKit_Move
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const COMMUNITYKIT_MOVE_STATE = 'communitykit_move_state';
const COMMUNITYKIT_MOVE_OLD   = 'buddy-extras/buddy-extras.php';
const COMMUNITYKIT_MOVE_NEW   = 'communitykit-for-buddypress/communitykit-for-buddypress.php';

require_once __DIR__ . '/includes/move.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/page.php';
}

/**
 * Closes the site for everyone but its administrators while the move runs: between Buddy Extras and
 * CommunityKit nothing keeps limited posts, suspensions and blocks.
 */
function communitykit_move_close_site() {
	if ( ! communitykit_move_running() || ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
		return;
	}
	nocache_headers();
	header( 'Retry-After: 300' );
	if ( wp_doing_cron() ) {
		status_header( 503 );
		exit;
	}
	wp_die( 'This site is being updated. Please come back in a few minutes.', 'Back soon', array( 'response' => 503 ) );
}
add_action( 'init', 'communitykit_move_close_site', -9999 );
