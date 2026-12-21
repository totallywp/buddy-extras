<?php
/**
 * Following's registration in the module registry.
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

buddy_extras_register_module(
	'following',
	array(
		'label'              => function () {
			return __( 'Following', 'buddy-extras' );
		},
		'description'        => function () {
			return __( 'Members follow each other without asking, see the posts of the members they follow under a Following tab, and have Following and Followers tabs on their profile. Friendships stay as they are.', 'buddy-extras' );
		},
		'summary'            => function () {
			return __( 'Members follow each other without asking, and see those posts under a Following tab.', 'buddy-extras' );
		},
		'group'              => 'members',
		'group_order'        => 10,
		'edition'            => 'free',
		'default'            => false,
		'experimental'       => true,
		'since'              => '1.5.0',
		// The BuddyPress Followers plugin has its own buttons, tabs, feeds
		// and notifications: two of each would confuse members.
		'requires'           => function () {
			$missing = buddy_extras_module_bp_requirements( array( 'activity' ) );
			if ( array( 'buddypress' ) !== $missing && function_exists( 'buddy_extras_following_followers_plugin_active' ) && buddy_extras_following_followers_plugin_active() ) {
				$missing[] = 'buddypress-followers';
			}

			return $missing;
		},
		'requirement_labels' => array(
			// Completes "Needs %s. Until then it stays off." on the settings
			// page: a phrase without "Needs" or a closing full stop.
			'buddypress-followers' => function () {
				return __( 'the BuddyPress Followers plugin to be deactivated: it has its own Follow buttons, tabs and notifications, and Following does not copy its follows yet', 'buddy-extras' );
			},
		),
		'settings'           => array(
			'following_private_lists' => array( 'default' => false ),
			'following_news_feed'     => array( 'default' => true ),
		),
		'tab'                => array(
			'id'     => 'following',
			'order'  => 60,
			'render' => 'buddy_extras_following_render_settings_tab',
		),
		// The data functions, the relation type and the cleanup are loaded
		// whenever BuddyPress is active (the settings page, the privacy
		// tools and other modules use them); the screens, buttons and feeds
		// only while the module is active.
		'load'               => function ( $active ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/following/following-functions.php';
			require_once BUDDY_EXTRAS_DIR . 'includes/following/following-notifications.php';
			buddy_extras_following_load_always();
			if ( $active ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/following/following-buttons.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/following/following-profile.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/following/following-activity.php';
				buddy_extras_following_setup();
			}
		},
		'load_always'        => function () {
			require_once BUDDY_EXTRAS_DIR . 'includes/following/following-common.php';
		},
		'load_order'         => 50,
	)
);
