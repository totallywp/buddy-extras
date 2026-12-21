<?php
/**
 * Integration test for the Wall: what a member's News Feed holds (friends'
 * items, the activity of the groups they belong to, nothing of groups they
 * did not join, hidden items of private and hidden groups only for the
 * member themselves, the "Show:" filter), friendship items on the Wall, and
 * the action stored for a post that mentions one or several members.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin, with the Wall switched on, and BuddyPress (activity, friends and
 * groups components) are active. It creates its own members, groups and
 * posts and removes them at the end (also after a fatal error); the settings
 * are restored.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $t_backup, $t_created, $t_restored, $tw_displayed, $tw_action;

$t_failures   = array();
$t_passes     = 0;
$tw_displayed = 0;
$tw_action    = '';

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function t_assert( $condition, $message ) {
	global $t_failures, $t_passes;
	if ( $condition ) {
		++$t_passes;
	} else {
		$t_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  What is being checked.
 */
function t_equals( $expected, $actual, $message ) {
	t_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Reads an option bypassing the cache.
 *
 * @param string $name Option name.
 * @return mixed|null Null if the option does not exist.
 */
function t_option( $name ) {
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	$missing = new stdClass();
	$value   = get_option( $name, $missing );
	return $value === $missing ? null : $value;
}

/**
 * Sets or deletes an option (null deletes).
 *
 * @param string $name  Option name.
 * @param mixed  $value Value.
 */
function t_set_option( $name, $value ) {
	if ( null === $value ) {
		delete_option( $name );
	} else {
		update_option( $name, $value );
	}
	t_option( $name );
}

/**
 * Creates a member.
 *
 * @param string $login Login.
 * @param string $name  Display name.
 * @return int
 */
function tw_user( $login, $name ) {
	global $t_created;
	$old = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => sanitize_title( $login ) . '@example.invalid',
			'display_name' => $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create test member ' . $login . ': ' . $id->get_error_message() );
	}
	$t_created['users'][] = $id;
	return $id;
}

/**
 * Creates a group.
 *
 * @param int    $creator Creator.
 * @param string $name    Slug suffix.
 * @param string $status  public, private or hidden.
 * @return int
 */
function tw_group( $creator, $name, $status ) {
	global $t_created;
	$old = groups_get_id( 'bcx-wall-' . $name );
	if ( $old ) {
		groups_delete_group( $old );
	}
	$id                    = (int) groups_create_group(
		array(
			'creator_id' => $creator,
			'name'       => 'Wall test ' . $name,
			'slug'       => 'bcx-wall-' . $name,
			'status'     => $status,
		)
	);
	$t_created['groups'][] = $id;
	return $id;
}

/**
 * Creates an item: a profile update, or a group update (hidden from the
 * site-wide stream in a private or hidden group, as BuddyPress records it).
 *
 * @param int    $user_id  Author.
 * @param int    $group_id Group (0 for a profile update).
 * @param string $type     Activity type.
 * @return int
 */
function tw_item( $user_id, $group_id = 0, $type = 'activity_update' ) {
	global $t_created;
	$id                        = (int) bp_activity_add(
		array(
			'user_id'       => $user_id,
			'component'     => $group_id ? 'groups' : ( 'friendship_created' === $type ? 'friends' : 'activity' ),
			'type'          => $type,
			'content'       => 'Wall test item',
			'item_id'       => $group_id,
			'hide_sitewide' => $group_id && 'public' !== groups_get_group( $group_id )->status ? 1 : 0,
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * Shows a member's profile page to a viewer (as BuddyPress would set it up).
 *
 * @param int    $displayed Displayed member.
 * @param int    $viewer    Logged-in member (0 a visitor).
 * @param string $action    Current action (just-me, news-feed).
 */
function tw_view( $displayed, $viewer, $action ) {
	global $tw_displayed, $tw_action;
	$tw_displayed = $displayed;
	$tw_action    = $action;
	wp_set_current_user( $viewer );
	Buddy_Extras_Wall::$ajax_qs = false;
}

/**
 * The current action set by tw_view().
 *
 * @return string
 */
function tw_current_action() {
	global $tw_action;
	return (string) $tw_action;
}

/**
 * The displayed member set by tw_view().
 *
 * @return int
 */
function tw_displayed_user_id() {
	global $tw_displayed;
	return (int) $tw_displayed;
}

/**
 * The ids a list holds.
 *
 * @param string|null $ids Comma-separated ids.
 * @return int[]
 */
function tw_ids( $ids ) {
	return null === $ids ? array() : array_map( 'intval', explode( ',', $ids ) );
}

/**
 * The ids the activity loop shows for the current page (the Wall's query
 * string passed to bp_has_activities(), as the templates do).
 *
 * @return int[]
 */
function tw_loop_ids() {
	$qs  = buddy_extras_wall_qs_filter( '' );
	$ids = array();
	if ( bp_has_activities( $qs ) ) {
		while ( bp_activities() ) {
			bp_the_activity();
			$ids[] = (int) bp_get_activity_id();
		}
	}
	remove_filter( 'bp_has_activities', 'buddy_extras_wall_no_activities' );
	return $ids;
}

if ( ! function_exists( 'buddy_extras_wall_qs_filter' ) || ! buddy_extras_wall() || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) ) {
	WP_CLI::error( 'Buddy Extras must be active with the Wall switched on, with BuddyPress and its activity, friends and groups components.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

// BuddyPress keeps its own copies of the logged-in and the displayed member.
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
add_filter( 'bp_displayed_user_id', 'tw_displayed_user_id' );
add_filter( 'bp_current_action', 'tw_current_action' );

/*
 * ---------------------------------------------------------------------------
 * Back up the options the test touches; delete everything it creates at the
 * end, even after a fatal error.
 * ---------------------------------------------------------------------------
 */
$t_backup   = array();
$t_created  = array(
	'users'      => array(),
	'groups'     => array(),
	'activities' => array(),
);
$t_restored = false;
foreach ( array( BUDDY_EXTRAS_SETTINGS_OPTION ) as $t_name ) {
	$t_backup[ $t_name ] = t_option( $t_name );
}

/**
 * Deletes what the test created and restores the options.
 */
function t_restore() {
	global $t_backup, $t_created, $t_restored;
	if ( $t_restored ) {
		return;
	}
	$t_restored = true;

	wp_set_current_user( 0 );
	foreach ( array_reverse( $t_created['activities'] ) as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $t_created['groups'] as $id ) {
		if ( groups_get_group( $id )->id ) {
			groups_delete_group( $id );
		}
	}
	foreach ( $t_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			bp_activity_delete( array( 'user_id' => $id ) );
			wp_delete_user( $id );
		}
	}
	foreach ( $t_backup as $name => $value ) {
		t_set_option( $name, $value );
	}
	wp_cache_flush();
}
register_shutdown_function( 't_restore' );

try {
	$wall = buddy_extras_wall();

	$ann    = tw_user( 'bcx-wall-ann', 'Ann Walltest' );
	$ben    = tw_user( 'bcx-wall-ben', 'Ben Walltest' );
	$cleo   = tw_user( 'bcx-wall-cleo', 'Cleo Walltest' );
	$dan    = tw_user( 'bcx-wall-dan', 'Dan Walltest' );
	$loner  = tw_user( 'bcx-wall-loner', 'Loner Walltest' );
	$viewer = tw_user( 'bcx-wall-viewer', 'Viewer Walltest' );

	/*
	 * -----------------------------------------------------------------------
	 * 1. The News Feed.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '1. News Feed' );

	// Ann is friends with Ben. She belongs to a public, a private and a hidden
	// group; Cleo (not her friend) posts in all three and in a group Ann is
	// not in. The loner has no friends, only a group.
	friends_add_friend( $ann, $ben, true );
	$public  = tw_group( $cleo, 'public', 'public' );
	$private = tw_group( $cleo, 'private', 'private' );
	$hidden  = tw_group( $cleo, 'hidden', 'hidden' );
	$other   = tw_group( $cleo, 'other', 'public' );
	$secret  = tw_group( $cleo, 'secret', 'private' );
	foreach ( array( $public, $private, $hidden ) as $g ) {
		groups_join_group( $g, $ann );
	}
	groups_join_group( $public, $loner );
	groups_join_group( $secret, $ben );

	$ben_post       = tw_item( $ben );
	$ben_in_secret  = tw_item( $ben, $secret );
	$cleo_post      = tw_item( $cleo );
	$cleo_public    = tw_item( $cleo, $public );
	$cleo_private   = tw_item( $cleo, $private );
	$cleo_hidden    = tw_item( $cleo, $hidden );
	$cleo_other     = tw_item( $cleo, $other );
	$ann_in_public  = tw_item( $ann, $public );
	$dan_friendship = tw_item( $dan, 0, 'friendship_created' );

	// Ann looks at her own News Feed.
	tw_view( $ann, $ann, 'news-feed' );
	$feed = tw_ids( $wall->get_feed_activities( 1 ) );
	t_assert( in_array( $ben_post, $feed, true ), 'feed: a friend\'s item' );
	t_assert( in_array( $cleo_public, $feed, true ), 'feed: another member\'s item in a joined public group' );
	t_assert( in_array( $cleo_private, $feed, true ), 'feed: another member\'s item in a joined private group' );
	t_assert( in_array( $cleo_hidden, $feed, true ), 'feed: another member\'s item in a joined hidden group' );
	t_assert( in_array( $ann_in_public, $feed, true ), 'feed: the member\'s own item in a joined group' );
	t_assert( ! in_array( $cleo_other, $feed, true ), 'feed: an item in a group the member did not join is absent' );
	t_assert( ! in_array( $cleo_post, $feed, true ), 'feed: a non-friend\'s profile item is absent' );
	t_assert( ! in_array( $ben_in_secret, $feed, true ), 'feed: a friend\'s item in a private group the member is not in is absent' );
	t_assert( ! in_array( $dan_friendship, $feed, true ), 'feed: a non-friend\'s friendship is absent' );

	// What the loop shows: BuddyPress drops hidden items unless the Wall asks for them.
	$loop = tw_loop_ids();
	t_assert( in_array( $cleo_private, $loop, true ) && in_array( $cleo_hidden, $loop, true ), 'feed loop: the member sees the items of their private and hidden groups' );
	t_assert( in_array( $ben_post, $loop, true ) && in_array( $cleo_public, $loop, true ), 'feed loop: friends\' and public group items show' );
	t_assert( ! in_array( $ben_in_secret, $loop, true ) && ! in_array( $cleo_other, $loop, true ), 'feed loop: nothing of groups the member is not in' );

	// The "Show:" filter keeps to the same items.
	tw_view( $ann, $ann, 'news-feed' );
	Buddy_Extras_Wall::$ajax_qs = 'action=activity_update';
	$filtered                   = tw_ids( $wall->get_feed_activities( 1 ) );
	t_assert( in_array( $ben_post, $filtered, true ) && in_array( $cleo_public, $filtered, true ) && in_array( $cleo_hidden, $filtered, true ), 'filter: friends\' and group updates' );
	t_assert( ! in_array( $cleo_other, $filtered, true ) && ! in_array( $ben_in_secret, $filtered, true ), 'filter: nothing of groups the member is not in' );
	Buddy_Extras_Wall::$ajax_qs = 'action=friendship_created';
	t_equals( array(), tw_ids( $wall->get_feed_activities( 1 ) ), 'filter: a type with no items in the feed gives nothing' );

	// No friends, but a group.
	tw_view( $loner, $loner, 'news-feed' );
	$feed = tw_ids( $wall->get_feed_activities( 1 ) );
	t_assert( in_array( $cleo_public, $feed, true ) && in_array( $ann_in_public, $feed, true ), 'no friends: the group\'s activity shows' );
	t_assert( ! in_array( $cleo_private, $feed, true ) && ! in_array( $ben_post, $feed, true ), 'no friends: nothing else' );

	// No friends and no groups: an empty feed.
	tw_view( $viewer, $viewer, 'news-feed' );
	t_equals( null, $wall->get_feed_activities( 1 ), 'no friends and no groups: nothing' );

	// Only a member's own profile has the News Feed tab, but a request for
	// someone else's feed (a forged AJAX referer) must not show hidden items.
	foreach ( array( $viewer, 0 ) as $who ) {
		tw_view( $ann, $who, 'news-feed' );
		$label = $who ? 'another member' : 'a visitor';
		t_equals( false, $wall->feed_shows_hidden(), 'feed of someone else, ' . $label . ': hidden items not asked for' );
		$feed = tw_ids( $wall->get_feed_activities( 1 ) );
		t_assert( ! in_array( $cleo_private, $feed, true ) && ! in_array( $cleo_hidden, $feed, true ), 'feed of someone else, ' . $label . ': no item of a private or hidden group' );
		t_assert( in_array( $cleo_public, $feed, true ), 'feed of someone else, ' . $label . ': public group items' );
		$loop = tw_loop_ids();
		t_assert( ! in_array( $cleo_private, $loop, true ) && ! in_array( $cleo_hidden, $loop, true ), 'feed loop of someone else, ' . $label . ': no item of a private or hidden group' );
		t_assert( false === strpos( buddy_extras_wall_qs_filter( '' ), 'show_hidden' ), 'feed of someone else, ' . $label . ': BuddyPress keeps hiding hidden items' );
		remove_filter( 'bp_has_activities', 'buddy_extras_wall_no_activities' );
	}

	/*
	 * -----------------------------------------------------------------------
	 * 2. The Wall: friendship items are part of it.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '2. Wall' );
	tw_view( $dan, $dan, 'just-me' );
	$wall_ids = tw_ids( $wall->get_wall_activities( 1 ) );
	t_assert( in_array( $dan_friendship, $wall_ids, true ), 'wall: "A and B are now friends" shows on the Wall' );

	/*
	 * -----------------------------------------------------------------------
	 * 3. The action of a post that mentions members, from one's own Wall.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '3. Mentions' );

	// A login whose @mention name differs from it (BuddyPress mentions by the
	// profile slug unless the site is in username compatibility mode).
	$eve  = tw_user( 'bcx.wall.eve', 'Eve Walltest' );
	$name = (string) bp_activity_get_user_mentionname( $eve );

	tw_view( $ann, $ann, 'just-me' );
	$one                       = (int) bp_activity_post_update(
		array(
			'user_id' => $ann,
			'content' => 'Hello @' . $name . ' there',
		)
	);
	$t_created['activities'][] = $one;
	$stored                    = wp_strip_all_tags( (string) bp_activity_get_meta( $one, BUDDY_EXTRAS_WALL_ACTION_META ) );
	t_equals( 'Ann Walltest mentioned @' . $name . ' in a public message', $stored, 'one mention: the poster once, the name BuddyPress uses' );

	$several                   = (int) bp_activity_post_update(
		array(
			'user_id' => $ann,
			'content' => 'Hello @' . $name . ', @' . bp_activity_get_user_mentionname( $ben ) . ' and @' . bp_activity_get_user_mentionname( $cleo ),
		)
	);
	$t_created['activities'][] = $several;
	$stored                    = wp_strip_all_tags( (string) bp_activity_get_meta( $several, BUDDY_EXTRAS_WALL_ACTION_META ) );
	t_equals( 'Ann Walltest mentioned 3 people in a public message', $stored, 'several mentions: the poster\'s name once' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

/*
 * ---------------------------------------------------------------------------
 * Clean up and report.
 * ---------------------------------------------------------------------------
 */
t_restore();
t_equals( $t_backup[ BUDDY_EXTRAS_SETTINGS_OPTION ], t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'cleanup: settings restored' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Wall tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Wall tests: %d passed.', $t_passes ) );
