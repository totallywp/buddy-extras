<?php
/**
 * Integration test of Activity Announcements (includes/activity-types/,
 * docs/features/activity-types.md):
 * - the registration (off, experimental, tab, its option for uninstall);
 * - the table's list (registered types, protected ones marked);
 * - each automatic type recorded or not by its switch, through the real
 *   BuddyPress actions (new member, friendship, joined group);
 * - entries recorded before are hidden from streams and the "Show:" filter,
 *   not deleted, and back when switched on; a single entry by id still shows;
 * - protected types cannot be switched off, even with a crafted option;
 * - module off = nothing hooked.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $tat_failures, $tat_passes, $tat_created, $tat_settings, $tat_option;

$tat_failures = array();
$tat_passes   = 0;
$tat_created  = array(
	'users'  => array(),
	'groups' => array(),
);
$tat_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, null );
$tat_option   = get_option( 'buddy_extras_activity_types_off', null );

if ( ! function_exists( 'buddy_extras_activity_types_save' ) || ! bp_is_active( 'activity' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity component.' );
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function tat_assert( $condition, $message ) {
	global $tat_failures, $tat_passes;
	if ( $condition ) {
		++$tat_passes;
	} else {
		$tat_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Records an equality check.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What.
 */
function tat_equals( $expected, $actual, $message ) {
	tat_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name.
 * @return int
 */
function tat_user( $name ) {
	global $tat_created;
	$login = 'bx-atype-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Typetest',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	$tat_created['users'][] = (int) $id;
	return (int) $id;
}

/**
 * The ids of a member's entries of a type, straight from the table (no
 * stream filter).
 *
 * @param int    $user_id Member.
 * @param string $type    Type.
 * @return int[]
 */
function tat_entries( $user_id, $type ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test check.
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d AND type = %s', buddypress()->activity->table_name, $user_id, $type ) ) );
}

/**
 * The ids a member's stream shows (a normal activity query).
 *
 * @param int $user_id Member.
 * @return int[]
 */
function tat_stream( $user_id ) {
	$found = bp_activity_get(
		array(
			'filter'   => array( 'user_id' => $user_id ),
			'per_page' => 100,
		)
	);
	return array_map( 'intval', wp_list_pluck( $found['activities'], 'id' ) );
}

/**
 * Deletes the groups and members the test made, with their entries.
 */
function tat_cleanup() {
	global $tat_created;
	foreach ( $tat_created['groups'] as $group_id ) {
		groups_delete_group( $group_id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tat_created['users'] as $user_id ) {
		if ( get_userdata( $user_id ) ) {
			bp_activity_delete( array( 'user_id' => $user_id ) );
			wp_delete_user( $user_id );
		}
	}
}

try {
	// Registration.
	$module = buddy_extras_get_module( 'activity_types' );
	tat_assert( is_array( $module ), 'the module is registered' );
	tat_equals( false, $module['default'], 'off by default' );
	tat_equals( true, $module['experimental'], 'experimental' );
	tat_equals( 'activity-types', $module['tab']['id'], 'its settings tab' );
	tat_assert( in_array( 'buddy_extras_activity_types_off', buddy_extras_uninstall_options(), true ), 'its option is declared for uninstall' );

	if ( ! buddy_extras_is_module_active( 'activity_types' ) ) {
		tat_assert( false === has_action( 'bp_activity_before_save', 'buddy_extras_activity_types_before_save' ), 'module off: nothing refused' );
		tat_assert( false === has_filter( 'bp_activity_get_where_conditions', 'buddy_extras_activity_types_where' ), 'module off: no query changed' );
		// Module off with a type switched off: recorded as before.
		update_option( 'buddy_extras_activity_types_off', array( 'new_member' ) );
		$x = tat_user( 'Off' );
		bp_core_new_user_activity( array( 'user_id' => $x ) );
		tat_equals( 1, count( tat_entries( $x, 'new_member' ) ), 'module off: a switched-off type is still recorded' );
	}
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( (array) get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ), array( 'activity_types' => true ) ) );
	if ( ! has_action( 'bp_activity_before_save', 'buddy_extras_activity_types_before_save' ) ) {
		buddy_extras_activity_types_setup();
	}

	// The list.
	$list = buddy_extras_activity_types_registered();
	tat_assert( isset( $list['activity']['activity_update'] ) && $list['activity']['activity_update']['protected'], 'activity_update is listed as always published' );
	tat_assert( isset( $list['activity']['activity_comment'] ) && $list['activity']['activity_comment']['protected'], 'activity_comment is listed as always published' );
	tat_assert( isset( $list['members']['new_member'] ) && ! $list['members']['new_member']['protected'], 'new_member is switchable' );
	if ( bp_is_active( 'friends' ) ) {
		tat_assert( isset( $list['friends']['friendship_created'] ), 'friendship_created is listed' );
		tat_assert( ! isset( $list['friends']['friends_register_activity_action'] ), 'BuddyPress\'s stray friends_register_activity_action is not listed' );
	}

	// Protected types: never off, whatever is posted or stored.
	buddy_extras_activity_types_save( array( 'new_member', 'friendship_created', 'friendship_accepted', 'joined_group', 'created_group' ) );
	tat_equals( array(), array_values( array_intersect( buddy_extras_activity_types_off(), array( 'activity_update', 'activity_comment' ) ) ), 'saving without the protected types does not switch them off' );
	tat_equals( array(), array_values( array_intersect( (array) get_option( 'buddy_extras_activity_types_off' ), array( 'activity_update', 'activity_comment' ) ) ), 'nor stores them as off' );
	update_option( 'buddy_extras_activity_types_off', array( 'activity_update', 'activity_comment', 'new_member' ) );
	tat_equals( array( 'new_member' ), buddy_extras_activity_types_off(), 'a crafted option cannot switch a protected type off' );
	$protect_more = function ( $types ) {
		$types[] = 'new_member';
		return $types;
	};
	add_filter( 'buddy_extras_activity_types_protected', $protect_more );
	tat_equals( array(), buddy_extras_activity_types_off(), 'a module can protect its type' );
	remove_filter( 'buddy_extras_activity_types_protected', $protect_more );
	$a  = tat_user( 'Ann' );
	$up = (int) bp_activity_post_update(
		array(
			'user_id' => $a,
			'content' => 'Still published',
		)
	);
	tat_assert( $up > 0, 'a member\'s update is recorded with types switched off' );

	// new_member: off, not recorded; on, recorded.
	buddy_extras_activity_types_save( array( 'friendship_created', 'friendship_accepted', 'joined_group', 'created_group' ) );
	tat_assert( in_array( 'new_member', buddy_extras_activity_types_off(), true ), 'new_member is off' );
	bp_core_new_user_activity( array( 'user_id' => $a ) );
	tat_equals( array(), tat_entries( $a, 'new_member' ), 'new_member off: a new member is not announced' );
	buddy_extras_activity_types_save( array( 'new_member', 'friendship_created', 'friendship_accepted', 'joined_group', 'created_group' ) );
	bp_core_new_user_activity( array( 'user_id' => $a ) );
	tat_equals( 1, count( tat_entries( $a, 'new_member' ) ), 'new_member on: announced' );

	// Friendship: off, not recorded; on, recorded.
	if ( bp_is_active( 'friends' ) ) {
		$b = tat_user( 'Bo' );
		$c = tat_user( 'Cy' );
		buddy_extras_activity_types_save( array( 'new_member', 'joined_group', 'created_group' ) );
		friends_add_friend( $a, $b, true );
		tat_equals( array(), array_merge( tat_entries( $a, 'friendship_created' ), tat_entries( $b, 'friendship_created' ) ), 'became friends off: no entry' );
		tat_assert( friends_check_friendship( $a, $b ), 'the friendship itself is made' );
		buddy_extras_activity_types_save( array( 'new_member', 'friendship_created', 'friendship_accepted', 'joined_group', 'created_group' ) );
		friends_add_friend( $a, $c, true );
		$made = array_merge( tat_entries( $a, 'friendship_created' ), tat_entries( $c, 'friendship_created' ) );
		tat_assert( count( $made ) >= 1, 'became friends on: announced' );

		// Hiding: switched off, the existing entry leaves the stream and the "Show:" filter, kept in the table.
		buddy_extras_activity_types_save( array( 'new_member', 'joined_group', 'created_group' ) );
		tat_assert( ! array_intersect( $made, tat_stream( $a ) ) && ! array_intersect( $made, tat_stream( $c ) ), 'off: an existing entry is hidden from the streams' );
		tat_equals( $made, array_merge( tat_entries( $a, 'friendship_created' ), tat_entries( $c, 'friendship_created' ) ), 'off: the entry is not deleted' );
		$single = bp_activity_get( array( 'in' => $made ) );
		tat_equals( count( $made ), count( $single['activities'] ), 'off: the entry\'s own page (asked for by id) still shows it' );
		$filters = apply_filters(
			'bp_get_activity_show_filters_options',
			array(
				'friendship_accepted,friendship_created' => 'Friendships',
				'new_member'                             => 'New Members',
				'activity_update'                        => 'Updates',
			),
			'activity'
		);
		tat_equals( array( 'new_member', 'activity_update' ), array_keys( $filters ), 'off: the type leaves the "Show:" filter' );
		tat_assert( false !== strpos( (string) apply_filters( 'buddy_extras_wall_ids_where', '( 1 = 1 )', 'user_id' ), "'friendship_created'" ), 'off: the Wall\'s id queries leave the type out too' );
		$count = bp_activity_get(
			array(
				'filter'      => array( 'user_id' => $a ),
				'count_total' => true,
			)
		);
		tat_equals( count( tat_stream( $a ) ), (int) $count['total'], 'off: the totals agree with the stream' );
		buddy_extras_activity_types_save( array( 'new_member', 'friendship_created', 'friendship_accepted', 'joined_group', 'created_group' ) );
		tat_assert( (bool) array_intersect( $made, array_merge( tat_stream( $a ), tat_stream( $c ) ) ), 'on again: the entry is back' );
	}

	// Joined a group.
	if ( bp_is_active( 'groups' ) ) {
		$d                       = tat_user( 'Di' );
		$group                   = (int) groups_create_group(
			array(
				'creator_id' => $a,
				'name'       => 'Types ' . wp_generate_password( 4, false ),
				'status'     => 'public',
			)
		);
		$tat_created['groups'][] = $group;
		buddy_extras_activity_types_save( array( 'new_member', 'friendship_created', 'friendship_accepted', 'created_group' ) );
		groups_join_group( $group, $d );
		tat_equals( array(), tat_entries( $d, 'joined_group' ), 'joined a group off: no entry' );
		tat_assert( groups_is_user_member( $d, $group ), 'the member joined all the same' );
		groups_leave_group( $group, $d );
		buddy_extras_activity_types_save( array( 'new_member', 'friendship_created', 'friendship_accepted', 'joined_group', 'created_group' ) );
		groups_join_group( $group, $d );
		tat_equals( 1, count( tat_entries( $d, 'joined_group' ) ), 'joined a group on: announced' );
	}

	// An edit of an entry already recorded is not refused.
	buddy_extras_activity_types_save( array( 'friendship_created', 'friendship_accepted', 'joined_group', 'created_group' ) );
	$entries = tat_entries( $a, 'new_member' );
	if ( $entries ) {
		$entry          = new BP_Activity_Activity( $entries[0] );
		$entry->content = 'edited';
		tat_assert( false !== $entry->save(), 'an existing entry of a switched-off type can still be updated' );
	}

	// Types not registered now keep their choice.
	update_option( 'buddy_extras_activity_types_off', array( 'some_plugin_type' ) );
	buddy_extras_activity_types_save( array() );
	tat_assert( in_array( 'some_plugin_type', buddy_extras_activity_types_off(), true ), 'an inactive plugin\'s switched-off type stays off' );
	/*
	 * The settings tab: the table inside a card, "Save changes" as on every tab.
	 */
	require_once BUDDY_EXTRAS_DIR . 'includes/activity-types/activity-types-admin.php';
	ob_start();
	buddy_extras_activity_types_render_form();
	$tat_tab = (string) ob_get_clean();
	tat_assert( false !== strpos( $tat_tab, 'class="buddy-extras-admin-card"' ) && false !== strpos( $tat_tab, 'Announcements in the activity stream</h2>' ), 'tab: the table is in a card with its heading' );
	tat_assert( strpos( $tat_tab, '</table>' ) < strpos( $tat_tab, '</section>' ), 'tab: the table is inside the card' );
	tat_assert( false !== strpos( $tat_tab, 'value="Save changes"' ) && false !== strpos( $tat_tab, 'Saves the announcements.' ), 'tab: Save changes and what it saves' );
} catch ( Throwable $e ) {
	tat_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

// Clean up.
if ( null === $tat_option ) {
	delete_option( 'buddy_extras_activity_types_off' );
} else {
	update_option( 'buddy_extras_activity_types_off', $tat_option );
}
if ( null === $tat_settings ) {
	delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
} else {
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tat_settings );
}
tat_cleanup();

// @phpstan-ignore if.alwaysFalse ($tat_failures is filled by tat_assert() through a global.)
if ( $tat_failures ) {
	WP_CLI::error( sprintf( 'Activity Announcements tests: %d passed, %d failed.', $tat_passes, count( $tat_failures ) ) );
}
WP_CLI::success( sprintf( 'Activity Announcements tests: %d passed.', $tat_passes ) );
