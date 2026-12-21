<?php
/**
 * Integration test of Bookmarks (includes/bookmarks/, docs/features/bookmarks.md):
 * - the registration (off by default, experimental, nothing stored but
 *   relation rows) and the `bookmark` relation type;
 * - who may save what: posts the member can see, not replies, not posts in
 *   a hidden group they are not in, nothing logged out;
 * - the Saved list's query (scope `saved`) as the owner and as others,
 *   newest saved first, pagination, and posts dropping out without gaps
 *   when the member left a hidden group, the author blocked them, the post
 *   was marked as spam or deleted;
 * - cleanup of a deleted member, personal data export and erasure;
 * - module off: no button.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $tb_failures, $tb_passes, $tb_created, $tb_settings;

$tb_failures = array();
$tb_passes   = 0;
$tb_created  = array(
	'users'      => array(),
	'activities' => array(),
	'groups'     => array(),
);
$tb_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, null );
// Blocks apply only while Block and Mute is on (it is off on a new site).
update_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( (array) get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ), array( 'privacy' => true ) ) );

if ( ! function_exists( 'buddy_extras_bookmarks_set' ) || ! function_exists( 'buddy_extras_content_relation_set' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity component.' );
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function tb_assert( $condition, $message ) {
	global $tb_failures, $tb_passes;
	if ( $condition ) {
		++$tb_passes;
	} else {
		$tb_failures[] = $message;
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
function tb_equals( $expected, $actual, $message ) {
	tb_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name.
 * @return int
 */
function tb_user( $name ) {
	global $tb_created;
	$login = 'bx-bm-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Bookmarktest',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	$tb_created['users'][] = (int) $id;
	return (int) $id;
}

/**
 * Creates a post.
 *
 * @param int    $user_id Author.
 * @param string $text    Text.
 * @return int
 */
function tb_post( $user_id, $text ) {
	global $tb_created;
	$id                         = (int) bp_activity_post_update(
		array(
			'user_id' => $user_id,
			'content' => $text,
		)
	);
	$tb_created['activities'][] = $id;
	return $id;
}

/**
 * Acts as a member (WordPress and BuddyPress).
 *
 * @param int $user_id Member (0 = logged out).
 */
function tb_as( $user_id ) {
	wp_set_current_user( $user_id );
	if ( function_exists( 'buddy_extras_visibility_flush_members' ) ) {
		buddy_extras_visibility_flush_members();
	}
}

/**
 * The Saved list as the current member sees it on a profile.
 *
 * @param int $owner    The profile's member.
 * @param int $page     Page.
 * @param int $per_page Per page.
 * @return array{ids: int[], total: int, more: bool}
 */
function tb_list( $owner, $page = 1, $per_page = 20 ) {
	$result = bp_activity_get(
		array(
			'scope'            => BUDDY_EXTRAS_BOOKMARKS_SLUG,
			'filter'           => array( 'user_id' => $owner ),
			'page'             => $page,
			'per_page'         => $per_page,
			'count_total'      => true,
			'display_comments' => 'threaded',
		)
	);
	return array(
		'ids'   => array_map( 'intval', wp_list_pluck( $result['activities'], 'id' ) ),
		'total' => (int) $result['total'],
		'more'  => ! empty( $result['has_more_items'] ),
	);
}

/**
 * Switches the module on or off.
 *
 * @param bool $on On.
 */
function tb_module( $on ) {
	$settings              = (array) get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() );
	$settings['bookmarks'] = $on;
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $settings );
}

add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );

// The module is off on the test site: hook it in for this run (its load
// callback ran with $active false).
if ( ! has_filter( 'bp_activity_set_saved_scope_args', 'buddy_extras_bookmarks_scope_args' ) ) {
	buddy_extras_bookmarks_setup();
}

try {
	// Registration.
	$module = buddy_extras_get_module( 'bookmarks' );
	tb_assert( is_array( $module ), 'registration: the module is registered' );
	tb_equals( false, $module['default'], 'registration: off by default' );
	tb_equals( true, $module['experimental'], 'registration: experimental' );
	tb_equals( array(), $module['options'], 'registration: no options (nothing stored but relation rows)' );
	tb_equals( null, $module['tables'], 'registration: no table of its own' );
	$defaults = buddy_extras_default_settings();
	tb_equals( false, $defaults['bookmarks'], 'registration: the switch defaults to off' );
	tb_assert( null !== buddy_extras_get_relation_type( 'content', 'bookmark' ), 'relation: type `bookmark` registered' );
	tb_assert( ! buddy_extras_content_relation_set( 1, 'topic', 1, 'bookmark' ), 'relation: only on activity' );

	$alice = tb_user( 'Alice' );
	$bob   = tb_user( 'Bob' );
	$carol = tb_user( 'Carol' );

	$a1 = tb_post( $alice, 'Alice one' );
	$a2 = tb_post( $alice, 'Alice two' );
	$c1 = tb_post( $carol, 'Carol one' );

	$reply                      = (int) bp_activity_new_comment(
		array(
			'user_id'     => $bob,
			'activity_id' => $a1,
			'parent_id'   => $a1,
			'content'     => 'A reply',
		)
	);
	$tb_created['activities'][] = $reply;

	// A hidden group of Carol's that Bob is in.
	$group                  = (int) groups_create_group(
		array(
			'creator_id' => $carol,
			'name'       => 'Bookmark test hidden',
			'slug'       => 'bx-bm-hidden-' . wp_generate_password( 6, false, false ),
			'status'     => 'hidden',
		)
	);
	$tb_created['groups'][] = $group;
	groups_join_group( $group, $bob );
	$g1                         = (int) groups_post_update(
		array(
			'user_id'  => $carol,
			'group_id' => $group,
			'content'  => 'In the hidden group',
		)
	);
	$tb_created['activities'][] = $g1;
	tb_assert( $g1 > 0, 'seed: group post' );

	// Who may save what.
	$alice_post = new BP_Activity_Activity( $a1 );
	tb_assert( buddy_extras_bookmarks_can_save( $alice_post, $bob ), 'permissions: a member may save a post they see' );
	tb_assert( ! buddy_extras_bookmarks_can_save( $alice_post, 0 ), 'permissions: not logged out' );
	tb_assert( ! buddy_extras_bookmarks_can_save( new BP_Activity_Activity( $reply ), $alice ), 'permissions: not a reply' );
	tb_assert( buddy_extras_bookmarks_can_save( new BP_Activity_Activity( $g1 ), $bob ), 'permissions: a hidden group\'s post, for a member' );
	tb_assert( ! buddy_extras_bookmarks_can_save( new BP_Activity_Activity( $g1 ), $alice ), 'permissions: not a hidden group\'s post for others' );
	tb_assert( is_wp_error( buddy_extras_bookmarks_set( $alice, $g1, true ) ), 'permissions: saving a hidden post is refused' );
	tb_assert( is_wp_error( buddy_extras_bookmarks_set( $alice, $reply, true ) ), 'permissions: saving a reply is refused' );
	tb_equals( false, buddy_extras_bookmarks_has( $alice, $g1 ), 'permissions: nothing stored after a refusal' );

	$alice_notes = (int) BP_Notifications_Notification::get_total_count( array( 'user_id' => $alice ) );

	// Saving, in this order; the dates are the same second, so the newest row comes first.
	foreach ( array( $a1, $c1, $g1, $a2 ) as $tb_id ) {
		tb_equals( true, buddy_extras_bookmarks_set( $bob, $tb_id, true ), 'save: ' . $tb_id );
	}
	tb_equals( true, buddy_extras_bookmarks_set( $bob, $a1, true ), 'save: twice is still saved' );
	tb_assert( buddy_extras_bookmarks_has( $bob, $a1 ), 'save: has()' );
	tb_assert( ! buddy_extras_bookmarks_has( $alice, $a1 ), 'save: private to the member' );
	tb_equals( array( $bob ), array_map( 'intval', buddy_extras_content_relation_users( 'activity', $a1, 'bookmark' ) ), 'save: one row' );

	// The Saved list, as Bob.
	tb_as( $bob );
	$list = tb_list( $bob );
	tb_equals( array( $a2, $g1, $c1, $a1 ), $list['ids'], 'list: newest saved first, hidden group post included for a member' );
	tb_equals( 4, $list['total'], 'list: total' );
	$page1 = tb_list( $bob, 1, 2 );
	$page2 = tb_list( $bob, 2, 2 );
	tb_equals( array( $a2, $g1 ), $page1['ids'], 'pagination: page 1' );
	tb_assert( $page1['more'], 'pagination: more after page 1' );
	tb_equals( array( $c1, $a1 ), $page2['ids'], 'pagination: page 2' );
	tb_assert( ! $page2['more'], 'pagination: nothing after page 2' );

	// Saved again later: moves to the top.
	buddy_extras_bookmarks_set( $bob, $a1, false );
	buddy_extras_bookmarks_set( $bob, $a1, true );
	tb_equals( array( $a1, $a2, $g1, $c1 ), tb_list( $bob )['ids'], 'list: saved again comes first' );

	// Nobody else sees Bob's list.
	tb_as( $alice );
	tb_equals( array(), tb_list( $bob )['ids'], 'privacy: another member gets nothing for Bob\'s list' );
	tb_as( 1 );
	tb_equals( array(), tb_list( $bob )['ids'], 'privacy: an administrator gets nothing for Bob\'s list' );
	tb_as( 0 );
	tb_equals( array(), tb_list( $bob )['ids'], 'privacy: a visitor gets nothing' );

	// Bob leaves the hidden group: its post drops out, no gap.
	groups_leave_group( $group, $bob );
	tb_as( $bob );
	$list = tb_list( $bob, 1, 2 );
	tb_equals( array( $a1, $a2 ), $list['ids'], 'gone from group: page 1 has no gap' );
	tb_equals( 3, $list['total'], 'gone from group: total' );

	// Carol blocks Bob: her post drops out.
	buddy_extras_member_relation_add( $carol, $bob, 'block' );
	tb_as( $bob );
	tb_equals( array( $a1, $a2 ), tb_list( $bob )['ids'], 'blocked: the author\'s post drops out' );
	tb_assert( ! buddy_extras_bookmarks_can_save( new BP_Activity_Activity( $c1 ), $bob ), 'blocked: no Save button' );
	buddy_extras_member_relation_remove( $carol, $bob, 'block' );
	tb_as( $bob );
	tb_equals( array( $a1, $a2, $c1 ), tb_list( $bob )['ids'], 'unblocked: back' );

	// Spam drops out.
	$spam = new BP_Activity_Activity( $a2 );
	bp_activity_mark_as_spam( $spam );
	$spam->save();
	tb_equals( array( $a1, $c1 ), tb_list( $bob )['ids'], 'spam: drops out' );
	bp_activity_mark_as_ham( $spam );
	$spam->save();

	// Deleted post: the relations layer removes the row.
	bp_activity_delete( array( 'id' => $c1 ) );
	tb_equals( array( $a1, $a2 ), tb_list( $bob )['ids'], 'deleted: drops out' );
	tb_equals( null, buddy_extras_content_relation_get( $bob, 'activity', $c1, 'bookmark' ), 'deleted: row removed' );

	// Unsave.
	tb_equals( false, buddy_extras_bookmarks_set( $bob, $a2, false ), 'unsave' );
	tb_equals( array( $a1 ), tb_list( $bob )['ids'], 'unsave: gone from the list' );

	// No notification of any kind, no count for anyone else.
	tb_equals( $alice_notes, (int) BP_Notifications_Notification::get_total_count( array( 'user_id' => $alice ) ), 'privacy: no notification to the author' );

	// Personal data.
	$bob_user  = get_userdata( $bob );
	$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
	$export    = call_user_func( $exporters['buddy-extras-content-relations']['callback'], $bob_user->user_email, 1 );
	$groups    = array_unique( wp_list_pluck( $export['data'], 'group_label' ) );
	tb_assert( in_array( 'Saved posts', $groups, true ), 'export: saved posts under their own label' );
	tb_assert( in_array( 'buddy-extras-relations-content-bookmark', wp_list_pluck( $export['data'], 'group_id' ), true ), 'export: group id' );
	$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
	call_user_func( $erasers['buddy-extras-relations']['callback'], $bob_user->user_email, 1 );
	tb_equals( false, buddy_extras_bookmarks_has( $bob, $a1 ), 'erase: bookmarks removed' );

	// Deleted member.
	buddy_extras_bookmarks_set( $alice, $a1, true );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $alice );
	$tb_created['users'] = array_diff( $tb_created['users'], array( $alice ) );
	tb_equals( array(), buddy_extras_content_relation_objects( $alice, 'activity', 'bookmark' ), 'deleted member: rows removed' );

	// The button: only while the module is active.
	tb_as( $bob );
	$c2      = tb_post( $carol, 'Carol two' );
	$tb_item = new BP_Activity_Activity( $c2 );
	tb_module( false );
	// Other modules may print their own buttons (Report, Pin): look at the
	// Save button alone.
	$tb_button = static function () use ( $tb_item, $bob ) {
		$html = buddy_extras_ui_entry_actions_html( $tb_item, 'activity', $bob );
		return preg_match( '/<a\b[^>]*data-buddy-extras-action="bookmark"[^>]*>/', $html, $match ) ? $match[0] : '';
	};
	tb_equals( '', $tb_button(), 'module off: no button' );
	tb_module( true );
	$html = $tb_button();
	tb_assert( '' !== $html, 'module on: the button' );
	tb_assert( false !== strpos( $html, 'aria-pressed="false"' ), 'module on: not pressed' );
	tb_assert( false !== strpos( $html, '_wpnonce=' ), 'module on: a no-JavaScript link with a nonce' );
	buddy_extras_bookmarks_set( $bob, $c2, true );
	tb_assert( false !== strpos( $tb_button(), 'aria-pressed="true"' ), 'module on: pressed once saved' );
	tb_equals( '', buddy_extras_ui_entry_actions_html( $tb_item, 'activity', 0 ), 'module on: nothing logged out' );
} catch ( Throwable $e ) {
	tb_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

// Clean up.
tb_as( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $tb_created['activities'] as $tb_id ) {
	bp_activity_delete( array( 'id' => $tb_id ) );
}
foreach ( $tb_created['groups'] as $tb_id ) {
	groups_delete_group( $tb_id );
}
foreach ( $tb_created['users'] as $tb_id ) {
	wp_delete_user( $tb_id );
}
if ( null === $tb_settings ) {
	delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
} else {
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tb_settings );
}

// @phpstan-ignore if.alwaysFalse ($tb_failures is filled by tb_assert() through a global.)
if ( $tb_failures ) {
	WP_CLI::error( sprintf( 'Bookmarks tests: %d passed, %d failed.', $tb_passes, count( $tb_failures ) ) );
}
WP_CLI::success( sprintf( 'Bookmarks tests: %d passed.', $tb_passes ) );
