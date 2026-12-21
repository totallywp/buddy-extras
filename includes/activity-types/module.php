<?php
/**
 * Activity Announcements' registration in the module registry (roadmap
 * ACT-06).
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
	'activity_types',
	array(
		'label'        => function () {
			return __( 'Activity Announcements', 'buddy-extras' );
		},
		'description'  => function () {
			return __( 'Choose which automatic announcements (new members, new friendships, joined groups, new forum topics and the like) are published to the activity stream. Posts members write are always published.', 'buddy-extras' );
		},
		'summary'      => function () {
			return __( 'Choose which automatic announcements, such as new members and friendships, the stream shows.', 'buddy-extras' );
		},
		'group'        => 'stream',
		'group_order'  => 60,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return buddy_extras_module_bp_requirements( array( 'activity' ) );
		},
		'tab'          => array(
			'id'     => 'activity-types',
			'order'  => 60,
			'render' => 'buddy_extras_activity_types_render_tab',
		),
		// The list functions load whenever BuddyPress does (the settings tab
		// shows the table while the module is off too); the filters on saving
		// and on the streams only while the module is active.
		'load'         => function ( $active ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/activity-types/activity-types-functions.php';
			if ( is_admin() ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/activity-types/activity-types-admin.php';
			}
			if ( $active ) {
				buddy_extras_activity_types_setup();
			}
		},
		'load_order'   => 60,
		'options'      => array( 'buddy_extras_activity_types_off' ),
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
function buddy_extras_activity_types_render_tab( $module ) {
	echo '<div class="buddy-extras-admin-stack">';
	Buddy_Extras_Settings::render_module_status( $module );
	if ( function_exists( 'buddy_extras_activity_types_render_form' ) ) {
		buddy_extras_activity_types_render_form();
	}
	echo '</div>';
}
