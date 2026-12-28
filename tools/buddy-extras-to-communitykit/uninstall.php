<?php
/**
 * Uninstall: removes the note of the move. Everything that was moved is CommunityKit's.
 *
 * @package CommunityKit_Move
 */

// Exit unless WordPress is uninstalling the plugin.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'communitykit_move_state' );
