<?php
/**
 * The Wall's registration in the module registry.
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here,
 * nothing that runs before they are called.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

buddy_extras_register_module(
	'wall',
	array(
		'label'       => function () {
			return __( 'Wall', 'buddy-extras' );
		},
		'description' => function () {
			return Buddy_Extras_Settings::wall_says_like()
				? __( 'Member profiles become Walls: friends can post on them, members get a News Feed of their friends\' and groups\' updates, and "Favorite" becomes "Like" with a list of who likes an update.', 'buddy-extras' )
				: __( 'Member profiles become Walls: friends can post on them, members get a News Feed of their friends\' and groups\' updates, and each update lists who likes it (BuddyPress\'s "Favorite" button).', 'buddy-extras' );
		},
		'summary'     => function () {
			return Buddy_Extras_Settings::wall_says_like()
				? __( 'Friends post on each other\'s profiles, members get a News Feed, and "Favorite" becomes "Like".', 'buddy-extras' )
				: __( 'Friends post on each other\'s profiles, members get a News Feed, and each update lists who likes it.', 'buddy-extras' );
		},
		'group'       => 'stream',
		'group_order' => 10,
		'edition'     => 'free',
		'default'     => false,
		'since'       => '1.0.0',
		// Posting on a friend's Wall needs Friend Connections.
		'requires'    => function () {
			return buddy_extras_module_bp_requirements( array( 'activity', 'friends' ) );
		},
		'tab'         => array(
			'id'     => 'wall',
			'render' => array( 'Buddy_Extras_Settings', 'render_wall_tab' ),
			'order'  => 10,
		),
		'load'        => function ( $active ) {
			if ( $active ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/wall/wall-functions.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/wall/class-buddy-extras-wall.php';
				$GLOBALS['buddy_extras_wall'] = new Buddy_Extras_Wall();
			}
		},
		'load_order'  => 30,
	)
);
