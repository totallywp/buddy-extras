<?php
/**
 * Following's registration in the module registry.
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_module(
	'following',
	array(
		'label'              => function () {
			return __( 'Following', 'communitykit-for-buddypress' );
		},
		'description'        => function () {
			return __( 'Members follow each other without asking, see the posts of the members they follow under a Following tab, and have Following and Followers tabs on their profile. Friendships stay as they are.', 'communitykit-for-buddypress' );
		},
		'summary'            => function () {
			return __( 'Members follow each other without asking, and see those posts under a Following tab.', 'communitykit-for-buddypress' );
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
			$missing = communitykit_module_bp_requirements( array( 'activity' ) );
			if ( array( 'buddypress' ) !== $missing && function_exists( 'communitykit_following_followers_plugin_active' ) && communitykit_following_followers_plugin_active() ) {
				$missing[] = 'buddypress-followers';
			}

			return $missing;
		},
		'requirement_labels' => array(
			// Completes "Needs %s. Until then it stays off." on the settings
			// page: a phrase without "Needs" or a closing full stop.
			'buddypress-followers' => function () {
				return __( 'the BuddyPress Followers plugin to be deactivated: it has its own Follow buttons, tabs and notifications, and Following does not copy its follows yet', 'communitykit-for-buddypress' );
			},
		),
		'settings'           => array(
			'following_private_lists' => array( 'default' => false ),
			'following_news_feed'     => array( 'default' => true ),
		),
		'tab'                => array(
			'id'     => 'following',
			'order'  => 60,
			'render' => 'communitykit_following_render_settings_tab',
		),
		// The data functions, the relation type and the cleanup are loaded
		// whenever BuddyPress is active (the settings page, the privacy
		// tools and other modules use them); the screens, buttons and feeds
		// only while the module is active.
		'load'               => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/following/following-functions.php';
			require_once COMMUNITYKIT_DIR . 'includes/following/following-notifications.php';
			communitykit_following_load_always();
			if ( $active ) {
				require_once COMMUNITYKIT_DIR . 'includes/following/following-buttons.php';
				require_once COMMUNITYKIT_DIR . 'includes/following/following-profile.php';
				require_once COMMUNITYKIT_DIR . 'includes/following/following-activity.php';
				communitykit_following_setup();
			}
		},
		'load_always'        => function () {
			require_once COMMUNITYKIT_DIR . 'includes/following/following-common.php';
		},
		'load_order'         => 50,
	)
);
