<?php
/**
 * Activity Feed's registration in the module registry (roadmap ACT-02,
 * ACT-03, ACT-04).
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
	'feed',
	array(
		'label'        => function () {
			return __( 'Activity Feed', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'A better activity stream: more posts load as members scroll, a clear "new posts" bar, and a My Feed tab with the posts of their friends, groups and the members they follow.', 'communitykit-for-buddypress' );
		},
		'summary'      => function () {
			return __( 'More posts load as members scroll, with a "new posts" bar and a My Feed tab.', 'communitykit-for-buddypress' );
		},
		'group'        => 'stream',
		'group_order'  => 20,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'settings'     => array(
			'feed_infinite'       => array( 'default' => true ),
			'feed_autoload_limit' => array(
				'default'  => 3,
				'sanitize' => function ( $value, $default ) {
					$number = is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;
					return $number >= 1 ? min( 20, $number ) : (int) $default;
				},
			),
			'feed_refresh'        => array( 'default' => true ),
			'feed_title_count'    => array( 'default' => true ),
			'feed_personal'       => array( 'default' => true ),
			'feed_default_tab'    => array( 'default' => false ),
			'feed_top'            => array( 'default' => false ),
		),
		'tab'          => array(
			'id'     => 'feed',
			'order'  => 60,
			'render' => 'communitykit_feed_render_settings_tab',
		),
		// The member's preference screen is loaded whenever BuddyPress is
		// active (it hooks itself only while the module is on); the
		// streams' behaviour only while the module is on. The preference's
		// personal data handlers are in feed-common.php (load_always), so
		// the privacy tools find them with the module off too.
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/feed/feed-preferences.php';
			if ( $active ) {
				require_once COMMUNITYKIT_DIR . 'includes/feed/feed-scope.php';
				require_once COMMUNITYKIT_DIR . 'includes/feed/feed-refresh.php';
				require_once COMMUNITYKIT_DIR . 'includes/feed/feed-assets.php';
				communitykit_feed_setup();
			}
		},
		'load_always'  => function () {
			require_once COMMUNITYKIT_DIR . 'includes/feed/feed-common.php';
		},
		// After Following (50): the personal feed asks for its scope.
		'load_order'   => 60,
		'exporters'    => array(
			'communitykit-feed' => array(
				'exporter_friendly_name' => 'CommunityKit Activity Feed',
				'callback'               => 'communitykit_feed_export_personal_data',
			),
		),
		'erasers'      => array(
			'communitykit-feed' => array(
				'eraser_friendly_name' => 'CommunityKit Activity Feed',
				'callback'             => 'communitykit_feed_erase_personal_data',
			),
		),
	)
);
