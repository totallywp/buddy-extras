<?php
/**
 * Activity Announcements' registration in the module registry (roadmap
 * ACT-06).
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
	'activity_types',
	array(
		'label'        => function () {
			return __( 'Activity Announcements', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'Choose which automatic announcements (new members, new friendships, joined groups, new forum topics and the like) are published to the activity stream. Posts members write are always published.', 'communitykit-for-buddypress' );
		},
		'summary'      => function () {
			return __( 'Choose which automatic announcements, such as new members and friendships, the stream shows.', 'communitykit-for-buddypress' );
		},
		'group'        => 'stream',
		'group_order'  => 60,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'tab'          => array(
			'id'     => 'activity-types',
			'order'  => 60,
			'render' => 'communitykit_activity_types_render_tab',
		),
		// The list functions load whenever BuddyPress does (the settings tab
		// shows the table while the module is off too); the filters on saving
		// and on the streams only while the module is active.
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/activity-types/activity-types-functions.php';
			if ( is_admin() ) {
				require_once COMMUNITYKIT_DIR . 'includes/activity-types/activity-types-admin.php';
			}
			if ( $active ) {
				communitykit_activity_types_setup();
			}
		},
		'load_order'   => 60,
		'options'      => array( 'communitykit_activity_types_off' ),
	)
);

/**
 * The Activity Announcements tab of the settings page (the form lives in
 * activity-types-admin.php, which loads only in wp-admin with BuddyPress).
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function communitykit_activity_types_render_tab( $module ) {
	echo '<div class="communitykit-admin-stack">';
	CommunityKit_Settings::render_module_status( $module );
	if ( function_exists( 'communitykit_activity_types_render_form' ) ) {
		communitykit_activity_types_render_form();
	}
	echo '</div>';
}
