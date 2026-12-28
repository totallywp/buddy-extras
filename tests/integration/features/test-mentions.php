<?php
/**
 * Integration test of Mentions (includes/mentions/, docs/features/mentions.md):
 * the registration and its settings, module off = no endpoint and
 * BuddyPress's own suggestions unchanged, and the suggestions for different
 * viewers: friends, followed members, a group's members (not those of a
 * hidden group the viewer is not in), other members, in that order, per
 * setting; never the viewer, a blocked member (either way), a spammer, an
 * account not activated or a deleted member; matching on the mention name
 * and any word of the display name, with or without accents; the minimum
 * and the limit; and that a mention between blocked members notifies no one
 * (Block and Mute's gate) while another member's does.
 *
 * Run through tests/integration/run.sh (wp eval-file). Switches Mentions,
 * Block and Mute and Following on for the run (re-running itself in a new
 * process, as test-privacy.php does), creates members and groups, deletes
 * them and puts the settings back.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $tm_failures, $tm_passes, $tm_created, $tm_settings;

$tm_failures = array();
$tm_passes   = 0;
$tm_settings = get_option( 'communitykit_settings' );
$tm_created  = array(
	'users'  => array(),
	'groups' => array(),
);

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function tmn_assert( $condition, $message ) {
	global $tm_failures, $tm_passes;
	if ( $condition ) {
		++$tm_passes;
	} else {
		$tm_failures[] = $message;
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
function tmn_equals( $expected, $actual, $message ) {
	tmn_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * BuddyPress's own answer for a term, as its AJAX action gives it.
 *
 * @param string $term Term.
 * @return string JSON.
 */
function tmn_bp_answer( $term ) {
	return (string) wp_json_encode(
		bp_core_get_suggestions(
			array(
				'term' => $term,
				'type' => 'members',
			)
		)
	);
}

/*
 * Module off (this process, unless it is the child): no endpoint, no
 * script, and BuddyPress answers as it always does.
 */
if ( ! getenv( 'BX_MENTIONS_CHILD' ) ) {
	$tm_module = communitykit_get_module( 'mentions' );
	tmn_assert( is_array( $tm_module ) && false === $tm_module['default'] && true === $tm_module['experimental'], 'registered, off by default, experimental' );
	tmn_equals( array(), $tm_module['options'], 'declares no option (it stores none)' );
	tmn_assert( null === $tm_module['tables'], 'declares no table (it creates none)' );
	$tm_defaults = communitykit_default_settings();
	tmn_equals( array( 'grouped', 1, 10 ), array( $tm_defaults['mentions_pool'], $tm_defaults['mentions_min_chars'], $tm_defaults['mentions_limit'] ), 'setting defaults' );
	tmn_equals( 'grouped', communitykit_sanitize_setting( 'mentions_pool', 'everyone' ), 'an unknown pool falls back' );
	tmn_equals( 'friends', communitykit_sanitize_setting( 'mentions_pool', 'friends' ), 'the friends pool is kept' );
	tmn_equals( 3, communitykit_sanitize_setting( 'mentions_min_chars', '9' ), 'the minimum is at most 3' );
	tmn_equals( 20, communitykit_sanitize_setting( 'mentions_limit', '500' ), 'the limit is at most 20' );
	tmn_equals( 10, communitykit_sanitize_setting( 'mentions_limit', 'x' ), 'a bad limit falls back' );

	$tm_off = (array) $tm_settings;
	if ( empty( $tm_off['mentions'] ) ) {
		tmn_assert( ! communitykit_is_module_active( 'mentions' ), 'the module is off in this process' );
		tmn_assert( ! has_action( 'wp_ajax_communitykit_mentions' ), 'module off: no endpoint' );
		tmn_assert( ! has_action( 'wp_enqueue_scripts', 'communitykit_mentions_register_assets' ), 'module off: no script' );
	}
	$tm_bp_off = tmn_bp_answer( 'adm' );

	// The rest runs with the modules on, in a new process.
	$tm_on              = $tm_off;
	$tm_on['mentions']  = true;
	$tm_on['privacy']   = true;
	$tm_on['following'] = true;
	unset( $tm_on['mentions_pool'], $tm_on['mentions_min_chars'], $tm_on['mentions_limit'] );
	update_option( 'communitykit_settings', $tm_on );
	putenv( 'BX_MENTIONS_CHILD=1' );
	putenv( 'BX_MENTIONS_BP=' . $tm_bp_off );
	$tm_child = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( __FILE__ ),
		array(
			'launch'     => true,
			'exit_error' => false,
			'return'     => 'all',
		)
	);
	update_option( 'communitykit_settings', $tm_settings );
	echo $tm_child->stdout; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	if ( $tm_child->stderr ) {
		fwrite( STDERR, $tm_child->stderr ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	}
	// @phpstan-ignore greater.alwaysFalse ($tm_failures is filled by tmn_assert() through a global.)
	$tm_failed = count( $tm_failures ) > 0 || 0 !== (int) $tm_child->return_code;
	if ( $tm_failed ) {
		WP_CLI::error( sprintf( 'Mentions tests (module off): %d passed, %d failed; with the module on: see above.', $tm_passes, count( $tm_failures ) ) );
	}
	WP_CLI::success( sprintf( 'Mentions tests (module off): %d passed.', $tm_passes ) );
	exit( 0 );
}

/**
 * Creates a member.
 *
 * @param string $login        Login.
 * @param string $display_name Display name.
 * @return int
 */
function tmn_user( $login, $display_name ) {
	global $tm_created;
	$old = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $display_name,
			'role'         => 'subscriber',
		)
	);
	bp_update_user_last_activity( $id );
	$tm_created['users'][] = (int) $id;

	return (int) $id;
}

/**
 * Removes what the test made.
 */
function tmn_restore() {
	global $tm_created;
	wp_set_current_user( 0 );
	foreach ( $tm_created['groups'] as $group_id ) {
		groups_delete_group( $group_id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tm_created['users'] as $user_id ) {
		if ( get_userdata( $user_id ) ) {
			bp_activity_delete( array( 'user_id' => $user_id ) );
			wp_delete_user( $user_id );
		}
	}
	$tm_created = array(
		'users'  => array(),
		'groups' => array(),
	);
}
register_shutdown_function( 'tmn_restore' );

/**
 * The suggestions as "group:login" strings.
 *
 * @param int    $viewer Viewer.
 * @param string $term   Term.
 * @param array  $args   Arguments.
 * @return string[]
 */
function tmn_suggest( $viewer, $term, $args = array() ) {
	$out = array();
	foreach ( communitykit_mentions_suggest( $viewer, $term, $args ) as $item ) {
		$out[] = $item['group'] . ':' . get_userdata( $item['user_id'] )->user_login;
	}

	return $out;
}

add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
add_filter( 'pre_wp_mail', '__return_false' );

try {
	tmn_assert( communitykit_is_module_active( 'mentions' ), 'the module is active for the run' );
	tmn_assert( (bool) has_action( 'wp_ajax_communitykit_mentions' ), 'module on: the endpoint' );
	tmn_equals( (string) getenv( 'BX_MENTIONS_BP' ), tmn_bp_answer( 'adm' ), 'BuddyPress\'s own suggestions answer the same with the module on (it is left alone)' );

	// A word nobody else on the site has, so the site's other members never match.
	$tok     = 'mzq' . strtolower( wp_generate_password( 4, false, false ) );
	$tok     = preg_replace( '/[^a-z]/', 'q', $tok );
	$tok_cap = ucfirst( $tok );

	$viewer   = tmn_user( 'bcx-men-viewer', 'Viewer ' . $tok_cap );
	$friend   = tmn_user( 'bcx-men-friend', $tok_cap . ' Zoë' );
	$followed = tmn_user( 'bcx-men-followed', $tok_cap . ' Fol' );
	$groupie  = tmn_user( 'bcx-men-groupie', $tok_cap . ' Grp' );
	$secret   = tmn_user( 'bcx-men-secret', $tok_cap . ' Sec' );
	$stranger = tmn_user( 'emile' . $tok, 'Émile ' . $tok_cap );
	$blocked  = tmn_user( 'bcx-men-blocked', $tok_cap . ' Blk' );
	$blocker  = tmn_user( 'bcx-men-blocker', $tok_cap . ' Bkr' );
	$spammer  = tmn_user( 'bcx-men-spammer', $tok_cap . ' Spm' );
	$pending  = tmn_user( 'bcx-men-pending', $tok_cap . ' Pnd' );

	friends_add_friend( $viewer, $friend, true );
	tmn_assert( communitykit_following_follow( $viewer, $followed ), 'the viewer follows a member' );
	$public               = groups_create_group(
		array(
			'creator_id' => $viewer,
			'name'       => 'Mentions test group',
			'slug'       => 'bcx-men-group-' . $tok,
			'status'     => 'public',
		)
	);
	$hidden               = groups_create_group(
		array(
			'creator_id' => $secret,
			'name'       => 'Mentions hidden group',
			'slug'       => 'bcx-men-hidden-' . $tok,
			'status'     => 'hidden',
		)
	);
	$tm_created['groups'] = array( $public, $hidden );
	groups_join_group( $public, $groupie );
	tmn_assert( communitykit_privacy_add( $viewer, $blocked, 'block' ), 'the viewer blocks a member' );
	tmn_assert( communitykit_privacy_add( $blocker, $viewer, 'block' ), 'a member blocks the viewer' );
	bp_core_process_spammer_status( $spammer, 'spam', false );
	global $wpdb;
	$wpdb->update( $wpdb->users, array( 'user_status' => 2 ), array( 'ID' => $pending ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test: an account not activated, as BuddyPress's sign-up leaves it.
	clean_user_cache( $pending );
	communitykit_visibility_flush_members();
	wp_set_current_user( $viewer );

	// The order of the groups, and who is never there.
	tmn_equals(
		array( 'friends:bcx-men-friend', 'following:bcx-men-followed', 'group:bcx-men-groupie', 'members:bcx-men-secret', 'members:emile' . $tok ),
		tmn_suggest( $viewer, $tok, array( 'group_id' => $public ) ),
		'grouped: friends, followed, the group\'s members, then the others by name; never the viewer, a block either way, a spammer or an account not activated'
	);
	tmn_equals(
		array( 'friends:bcx-men-friend', 'following:bcx-men-followed', 'members:bcx-men-groupie', 'members:bcx-men-secret', 'members:emile' . $tok ),
		tmn_suggest( $viewer, $tok ),
		'grouped, outside a group: the group\'s members are among the others'
	);
	tmn_equals(
		array( 'friends:bcx-men-friend', 'following:bcx-men-followed', 'members:bcx-men-groupie', 'members:bcx-men-secret', 'members:emile' . $tok ),
		tmn_suggest( $viewer, $tok, array( 'group_id' => $hidden ) ),
		'a hidden group the viewer is not in gives away none of its members'
	);
	tmn_equals(
		array( 'friends:bcx-men-friend' ),
		tmn_suggest( $viewer, $tok, array( 'pool' => 'friends' ) ),
		'friends only: nobody else'
	);
	tmn_equals( array( 'friends:bcx-men-friend', 'following:bcx-men-followed' ), tmn_suggest( $viewer, $tok, array( 'limit' => 2 ) ), 'the limit' );
	tmn_equals( 'bcx-men-friend', communitykit_mentions_suggest( $viewer, $tok )[0]['mention'], 'the mention name is the one BuddyPress links' );
	tmn_assert( '' !== communitykit_mentions_suggest( $viewer, $tok )[0]['avatar'], 'with an avatar' );
	tmn_equals( $tok_cap . ' Zoë', communitykit_mentions_suggest( $viewer, $tok )[0]['name'], 'and the display name' );

	// Matching.
	tmn_equals( array( 'friends:bcx-men-friend' ), tmn_suggest( $viewer, 'zoe' ), 'a later word of the display name, without its accent' );
	tmn_equals( array( 'friends:bcx-men-friend' ), tmn_suggest( $viewer, 'ZOË' ), 'with the accent, any case' );
	tmn_equals( array( 'friends:bcx-men-friend' ), tmn_suggest( $viewer, '@bcx-men-fr' ), 'the mention name, with or without the @' );
	tmn_equals( array( 'members:emile' . $tok ), tmn_suggest( $viewer, 'émile' ), 'a member who is not a friend, by display name with its accent' );
	tmn_equals( array( 'members:emile' . $tok ), tmn_suggest( $viewer, 'emile' . substr( $tok, 0, 2 ) ), 'and by mention name' );
	tmn_equals( array(), tmn_suggest( $viewer, 'blk' ), 'a blocked member is not found by any name' );
	tmn_equals( array(), tmn_suggest( $viewer, 'mile' ), 'the middle of a word does not match' );

	// The minimum.
	tmn_assert( count( tmn_suggest( $viewer, 'm' ) ) > 0, 'one letter is enough by default' );
	$tm_now                       = get_option( 'communitykit_settings' );
	$tm_now['mentions_min_chars'] = 2;
	update_option( 'communitykit_settings', $tm_now );
	tmn_equals( array(), tmn_suggest( $viewer, 'm' ), 'below the minimum: nothing' );
	tmn_assert( count( tmn_suggest( $viewer, 'mz' ) ) > 0, 'at the minimum: suggestions' );
	$tm_now['mentions_min_chars'] = 1;
	update_option( 'communitykit_settings', $tm_now );

	// Blocks work both ways.
	tmn_equals( array(), tmn_suggest( $blocked, 'bcx-men-view' ), 'the member blocked does not get the viewer either' );
	tmn_equals( array(), tmn_suggest( $blocker, 'bcx-men-view' ), 'nor the member who blocked the viewer' );
	tmn_equals( array( 'members:bcx-men-viewer' ), tmn_suggest( $stranger, 'bcx-men-view' ), 'another member does' );
	tmn_equals( array(), tmn_suggest( 0, $tok ), 'nobody logged out' );

	// A deleted member is gone.
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $secret );
	tmn_assert( ! in_array( 'members:bcx-men-secret', tmn_suggest( $viewer, $tok ), true ), 'a deleted member is not suggested' );

	// Mention notifications are BuddyPress's own; Block and Mute stops them
	// between members who blocked each other.
	$tm_count = static function ( $user_id ) {
		return count(
			BP_Notifications_Notification::get(
				array(
					'user_id'          => $user_id,
					'component_name'   => 'activity',
					'component_action' => 'new_at_mention',
				)
			)
		);
	};
	wp_set_current_user( $blocked );
	bp_activity_post_update(
		array(
			'content' => 'Hello @bcx-men-viewer from ' . $tok,
			'user_id' => $blocked,
		)
	);
	tmn_equals( 0, $tm_count( $viewer ), 'a mention from a blocked member notifies no one' );
	wp_set_current_user( $stranger );
	bp_activity_post_update(
		array(
			'content' => 'Hello @bcx-men-viewer from ' . $tok,
			'user_id' => $stranger,
		)
	);
	tmn_equals( 1, $tm_count( $viewer ), 'a mention from another member notifies (BuddyPress\'s own notification)' );
} catch ( Throwable $e ) {
	tmn_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

tmn_restore();

// @phpstan-ignore if.alwaysFalse ($tm_failures is filled by tmn_assert() through a global.)
if ( $tm_failures ) {
	WP_CLI::error( sprintf( 'Mentions tests: %d passed, %d failed.', $tm_passes, count( $tm_failures ) ) );
}
WP_CLI::success( sprintf( 'Mentions tests: %d passed.', $tm_passes ) );
