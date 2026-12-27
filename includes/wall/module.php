<?php
/**
 * The Wall's registration in the module registry.
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here,
 * nothing that runs before they are called.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_module(
	'wall',
	array(
		'label'       => function () {
			return __( 'Wall', 'communitykit-for-buddypress' );
		},
		'description' => function () {
			return CommunityKit_Settings::wall_says_like()
				? __( 'Member profiles become Walls: friends can post on them, members get a News Feed of their friends\' and groups\' updates, and "Favorite" becomes "Like" with a list of who likes an update.', 'communitykit-for-buddypress' )
				: __( 'Member profiles become Walls: friends can post on them, members get a News Feed of their friends\' and groups\' updates, and each update lists who likes it (BuddyPress\'s "Favorite" button).', 'communitykit-for-buddypress' );
		},
		'summary'     => function () {
			return CommunityKit_Settings::wall_says_like()
				? __( 'Friends post on each other\'s profiles, members get a News Feed, and "Favorite" becomes "Like".', 'communitykit-for-buddypress' )
				: __( 'Friends post on each other\'s profiles, members get a News Feed, and each update lists who likes it.', 'communitykit-for-buddypress' );
		},
		'group'       => 'stream',
		'group_order' => 10,
		'edition'     => 'free',
		'default'     => false,
		'since'       => '1.0.0',
		// Posting on a friend's Wall needs Friend Connections.
		'requires'    => function () {
			return communitykit_module_bp_requirements( array( 'activity', 'friends' ) );
		},
		'tab'         => array(
			'id'     => 'wall',
			'render' => array( 'CommunityKit_Settings', 'render_wall_tab' ),
			'order'  => 10,
		),
		'load'        => function ( $active ) {
			if ( $active ) {
				require_once COMMUNITYKIT_DIR . 'includes/wall/wall-functions.php';
				require_once COMMUNITYKIT_DIR . 'includes/wall/class-communitykit-wall.php';
				$GLOBALS['communitykit_wall'] = new CommunityKit_Wall();
			}
		},
		'load_order'  => 30,
	)
);
