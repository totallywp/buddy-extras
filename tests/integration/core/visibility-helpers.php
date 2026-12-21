<?php
/**
 * Helpers of the Visibility layer's integration test
 * (test-visibility.php): assertions, members,
 * groups and the cleanup. Not a test itself (run.sh runs test-*.php only).
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test helpers run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs the test inside a function: make the shared state real globals.
global $tv_failures, $tv_passes, $tv_created, $tv_restored, $tv_cleanups;

$tv_failures = array();
$tv_passes   = 0;
$tv_created  = array(
	'users'  => array(),
	'groups' => array(),
);
$tv_cleanups = array();
$tv_restored = false;

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function tv_assert( $condition, $message ) {
	global $tv_failures, $tv_passes;
	if ( $condition ) {
		++$tv_passes;
	} else {
		$tv_failures[] = $message;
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
function tv_equals( $expected, $actual, $message ) {
	tv_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Login suffix.
 * @param string $role Role.
 * @return int
 */
function tv_user( $name, $role = 'subscriber' ) {
	global $tv_created;
	$login = 'bcx-vis-' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => 'Visibility test ' . $name,
			'role'         => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create test member ' . $login . ': ' . $id->get_error_message() );
	}
	$tv_created['users'][] = $id;
	return $id;
}

/**
 * Creates a group.
 *
 * @param string $status  public, private or hidden.
 * @param int    $creator Creator (becomes its admin).
 * @return int
 */
function tv_group( $status, $creator ) {
	global $tv_created;
	$id                     = groups_create_group(
		array(
			'creator_id' => $creator,
			'name'       => 'Visibility test ' . $status . ' ' . wp_generate_password( 6, false ),
			'status'     => $status,
		)
	);
	$tv_created['groups'][] = $id;
	return (int) $id;
}

/**
 * The cast of viewers every table is checked against: the owner, a friend of
 * the owner, a member with no relation, a member of every group, a banned
 * member of the private group, a moderator (bp_moderate without being an
 * administrator), an administrator, and a logged-out visitor (0). Also the
 * three groups (public, private, hidden), all created by the owner.
 *
 * @return array{viewers: array<string, int>, groups: array<string, int>}
 */
function tv_cast() {
	$owner     = tv_user( 'owner' );
	$friend    = tv_user( 'friend' );
	$stranger  = tv_user( 'stranger' );
	$member    = tv_user( 'member' );
	$banned    = tv_user( 'banned' );
	$moderator = tv_user( 'moderator' );
	$admin     = tv_user( 'admin', 'administrator' );
	( new WP_User( $moderator ) )->add_cap( 'bp_moderate' );

	friends_add_friend( $owner, $friend, true );

	$groups = array(
		'public'  => tv_group( 'public', $owner ),
		'private' => tv_group( 'private', $owner ),
		'hidden'  => tv_group( 'hidden', $owner ),
	);
	foreach ( $groups as $group_id ) {
		groups_join_group( $group_id, $member );
	}
	groups_join_group( $groups['private'], $banned );
	( new BP_Groups_Member( $banned, $groups['private'] ) )->ban();

	tv_assert( (bool) friends_check_friendship( $owner, $friend ), 'cast: friendship set up' );
	tv_assert( (bool) groups_is_user_member( $member, $groups['hidden'] ), 'cast: member joined the hidden group' );
	tv_assert( ! groups_is_user_member( $banned, $groups['private'] ), 'cast: banned member is not a member' );
	tv_assert( bp_user_can( $moderator, 'bp_moderate' ) && ! user_can( $moderator, 'manage_options' ), 'cast: moderator has bp_moderate only' );
	tv_assert( bp_user_can( $admin, 'bp_moderate' ), 'cast: admin has bp_moderate' );

	return array(
		'viewers' => array(
			'loggedout' => 0,
			'owner'     => $owner,
			'friend'    => $friend,
			'stranger'  => $stranger,
			'member'    => $member,
			'banned'    => $banned,
			'moderator' => $moderator,
			'admin'     => $admin,
		),
		'groups'  => $groups,
	);
}

/**
 * Switches BuddyPress components off for the test (null = all back on).
 *
 * @param string[]|null $off Components to report inactive.
 */
function tv_components_off( $off ) {
	static $filter = null;
	if ( $filter ) {
		remove_filter( 'bp_is_active', $filter, 10 );
		$filter = null;
	}
	if ( $off ) {
		$filter = function ( $retval, $component ) use ( $off ) {
			return in_array( $component, $off, true ) ? false : $retval;
		};
		add_filter( 'bp_is_active', $filter, 10, 2 );
	}
}

/**
 * Deletes what the test created (also after a fatal error).
 */
function tv_restore() {
	global $tv_created, $tv_restored, $tv_cleanups;
	if ( $tv_restored ) {
		return;
	}
	$tv_restored = true;
	tv_components_off( null );

	foreach ( array_reverse( $tv_cleanups ) as $cleanup ) {
		call_user_func( $cleanup );
	}
	foreach ( $tv_created['groups'] as $id ) {
		if ( groups_get_group( $id )->id ) {
			groups_delete_group( $id );
		}
	}
	foreach ( $tv_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	wp_cache_flush();
}

/**
 * Prints the result and exits non-zero on a failure.
 *
 * @param string $name Test name.
 */
function tv_finish( $name ) {
	global $tv_failures, $tv_passes;
	tv_restore();
	if ( $tv_failures ) {
		WP_CLI::error( $name . ': ' . count( $tv_failures ) . ' of ' . ( count( $tv_failures ) + $tv_passes ) . ' checks failed.' );
	}
	WP_CLI::success( $name . ': all ' . $tv_passes . ' checks passed.' );
}

if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) ) {
	WP_CLI::error( 'BuddyPress with the groups and friends components must be active.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
register_shutdown_function( 'tv_restore' );
