<?php
/**
 * Integration test for Block and Mute (includes/privacy/, docs/features/privacy.md):
 * who may block and mute whom, what a block ends (friendship, pending request,
 * follows, group invitations, notifications), every enforcement point as the
 * blocker, the blocked member, the muter, the muted member, a moderator and an
 * uninvolved member, pagination and counts with hidden members, unblocking,
 * the Mute setting, personal data ("blocked by others" is never exported), a
 * deleted member, the registration, and the module switched off (rows kept,
 * nothing enforced) and on again.
 *
 * Run through tests/integration/run.sh (wp eval-file). Switches the module on
 * for the run (re-running itself in a new process when it was off) and puts
 * the setting back; creates its own members, posts, group and messages and
 * deletes them.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short argument arrays on one line keep the checks readable.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once __DIR__ . '/../leave-nothing.php';

global $tp_failures, $tp_passes, $tp_created, $tp_settings;

$tp_settings = get_option( 'communitykit_settings' );

// The module loads on bp_include: when it is off in this process, switch it
// on and run the test again in a new one, then check "off" from here.
if ( ! communitykit_is_module_active( 'privacy' ) && ! getenv( 'BX_PRIVACY_CHILD' ) ) {
	$on            = (array) $tp_settings;
	$on['privacy'] = true;
	update_option( 'communitykit_settings', $on );
	putenv( 'BX_PRIVACY_CHILD=1' );
	$child = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( __FILE__ ),
		array(
			'launch'     => true,
			'exit_error' => false,
			'return'     => 'all',
		)
	);
	update_option( 'communitykit_settings', $tp_settings );
	echo $child->stdout; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	if ( $child->stderr ) {
		fwrite( STDERR, $child->stderr ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	}
	if ( 0 !== (int) $child->return_code ) {
		WP_CLI::error( 'Block and Mute tests failed.' );
	}
	exit( 0 );
}

$tp_failures = array();
$tp_passes   = 0;
$tp_created  = array(
	'users'  => array(),
	'groups' => array(),
	'posts'  => array(),
);

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function tp_assert( $condition, $message ) {
	global $tp_failures, $tp_passes;
	if ( $condition ) {
		++$tp_passes;
	} else {
		$tp_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function tp_user( $name, $role = 'subscriber' ) {
	global $tp_created;
	$login = 'bcx-prv-' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		bx_delete_old_member( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => 'Privacy test ' . $name,
			'role'         => $role,
		)
	);
	bp_update_user_last_activity( $id );
	$tp_created['users'][] = $id;

	return (int) $id;
}

/**
 * Acts as a member (or 0).
 *
 * @param int $user_id Member.
 */
function tp_as( $user_id ) {
	wp_set_current_user( $user_id );
	communitykit_visibility_flush_members();
}

/**
 * Activity ids a member sees in a display loop.
 *
 * @param array<string, mixed> $args bp_has_activities() arguments.
 * @return array{0: int[], 1: int} The ids, and the total count.
 */
function tp_stream( $args = array() ) {
	global $activities_template;
	$ids = array();
	if ( bp_has_activities( array_merge( array( 'per_page' => 50, 'show_hidden' => true ), $args ) ) ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
		while ( bp_activities() ) {
			bp_the_activity();
			$ids[] = (int) bp_get_activity_id();
		}
	}
	$total               = isset( $activities_template->total_activity_count ) ? (int) $activities_template->total_activity_count : 0;
	$activities_template = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset between loops.

	return array( $ids, $total );
}

/**
 * Member ids a member sees in a member query.
 *
 * @param array<string, mixed> $args BP_User_Query arguments.
 * @return int[]
 */
function tp_members( $args = array() ) {
	$query = new BP_User_Query( array_merge( array( 'per_page' => 0 ), $args ) );

	return array_map( 'intval', array_keys( $query->results ) );
}

/**
 * Removes everything the test made and puts the setting back.
 */
function tp_restore() {
	global $tp_created, $tp_settings;
	tp_as( 0 );
	foreach ( array_reverse( $tp_created['posts'] ) as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $tp_created['groups'] as $group_id ) {
		groups_delete_group( $group_id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tp_created['users'] as $user_id ) {
		if ( get_userdata( $user_id ) ) {
			wp_delete_user( $user_id );
		}
	}
	// Their messages, invitations and what others heard of them stay otherwise.
	bx_put_site_back( $tp_created['users'] );
	$tp_created = array(
		'users'  => array(),
		'groups' => array(),
		'posts'  => array(),
	);
	update_option( 'communitykit_settings', $tp_settings );
}
bx_note_site();
register_shutdown_function( 'tp_restore' );

add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
// No email leaves the site during the test: BuddyPress's go through
// wp_mail() too, which is caught here with everyone it would reach.
global $tp_mails;
$tp_mails = array();
add_filter( 'bp_email_use_wp_mail', '__return_true' );
add_filter(
	'pre_wp_mail',
	static function ( $sent, $atts ) {
		$to = array_map( 'strtolower', (array) $atts['to'] );
		foreach ( (array) $atts['headers'] as $header ) {
			if ( 0 === stripos( $header, 'bcc:' ) ) {
				$to[] = strtolower( trim( substr( $header, 4 ) ) );
			}
		}
		$GLOBALS['tp_mails'][] = $to;

		return true;
	},
	10,
	2
);

/**
 * The members (short names) reached by the emails caught since the last call.
 *
 * @return string[] Sorted.
 */
function tp_mailed() {
	global $tp_mails;
	$names = array();
	foreach ( $tp_mails as $to ) {
		foreach ( $to as $address ) {
			if ( preg_match( '/bcx-prv-([a-z]+)@/', $address, $m ) ) {
				$names[] = $m[1];
			}
		}
	}
	$tp_mails = array();
	sort( $names );

	return $names;
}

/**
 * Asserts which members got an email since the last call.
 *
 * @param string[] $expected Short names.
 * @param string   $message  What is being checked.
 */
function tp_assert_mailed( $expected, $message ) {
	$names = tp_mailed();
	sort( $expected );
	tp_assert( $expected === $names, $message . ' (emailed: ' . ( $names ? implode( ', ', $names ) : 'nobody' ) . ')' );
}

/**
 * A REST request as a member.
 *
 * @param int                  $user_id Member, 0 for a visitor.
 * @param string               $method  GET, POST, PUT or DELETE.
 * @param string               $route   Below /buddypress/<version>/.
 * @param array<string, mixed> $params  Parameters.
 * @return array{0: int, 1: mixed, 2: array<string, mixed>} Status, data, headers.
 */
function tp_rest( $user_id, $method, $route, $params = array() ) {
	tp_as( $user_id );
	$request = new WP_REST_Request( $method, '/' . bp_rest_namespace() . '/' . bp_rest_version() . '/' . $route );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	$response = rest_do_request( $request );

	return array( (int) $response->get_status(), $response->get_data(), $response->get_headers() );
}

/**
 * The ids (or another field) in a REST list.
 *
 * @param array{0: int, 1: mixed, 2: array<string, mixed>} $result tp_rest() result.
 * @param string                                           $field  Field.
 * @return int[]
 */
function tp_rest_ids( $result, $field = 'id' ) {
	return 200 === $result[0] ? array_map( 'intval', wp_list_pluck( (array) $result[1], $field ) ) : array();
}

tp_assert( communitykit_is_module_active( 'privacy' ), 'the module is active for the run' );

/*
 * Registration.
 */
$module = communitykit_get_module( 'privacy' );
tp_assert( is_array( $module ) && false === $module['default'] && true === $module['experimental'], 'registered off by default and experimental' );
tp_assert( isset( $module['settings']['privacy_mute'] ) && true === $module['settings']['privacy_mute']['default'], 'setting privacy_mute, default on' );
tp_assert( array() === $module['options'] && null === $module['tables'], 'declares no option and no table (it creates none: the rows are the relations layer\'s)' );

/*
 * Members: alice blocks bob, carol mutes dave, uma is uninvolved, mod moderates.
 */
$alice = tp_user( 'alice' );
$bob   = tp_user( 'bob' );
$carol = tp_user( 'carol' );
$dave  = tp_user( 'dave' );
$uma   = tp_user( 'uma' );
$mod   = tp_user( 'mod', 'administrator' );

/*
 * Who may block and mute whom.
 */
tp_assert( ! communitykit_privacy_can( $alice, $alice, 'block' ), 'nobody blocks themself' );
tp_assert( ! communitykit_privacy_can( $alice, $mod, 'block' ) && ! communitykit_privacy_can( $alice, $mod, 'mute' ), 'a moderator can be neither blocked nor muted' );
tp_assert( ! communitykit_privacy_can( $mod, $alice, 'block' ), 'a moderator does not block' );
tp_assert( ! communitykit_privacy_add( $alice, $mod, 'block' ) && ! communitykit_privacy_has( $alice, $mod, 'block' ), 'blocking a moderator stores nothing' );
tp_assert( ! communitykit_privacy_can( $alice, 999999999, 'block' ), 'a member who does not exist cannot be blocked' );

/*
 * What a block ends.
 */
friends_add_friend( $alice, $bob, true );
friends_add_friend( $bob, $uma );           // Pending, bob asked uma.
friends_add_friend( $alice, $uma, true );
$group                  = groups_create_group(
	array(
		'creator_id' => $alice,
		'name'       => 'Privacy test group',
		'slug'       => 'bcx-prv-group-' . wp_rand(),
		'status'     => 'public',
	)
);
$tp_created['groups'][] = $group;
groups_invite_user(
	array(
		'user_id'     => $bob,
		'group_id'    => $group,
		'inviter_id'  => $alice,
		'send_invite' => 1,
	)
);
tp_assert( (bool) groups_check_user_has_invite( $bob, $group, 'all' ), 'setup: alice invited bob to her group' );
$has_follow = function_exists( 'communitykit_get_relation_type' ) && communitykit_get_relation_type( 'member', 'follow' );
if ( $has_follow ) {
	communitykit_member_relation_add( $bob, $alice, 'follow' );
}
$note = bp_notifications_add_notification(
	array(
		'user_id'           => $alice,
		'item_id'           => $bob,
		'component_name'    => 'friends',
		'component_action'  => 'friendship_accepted',
		'secondary_item_id' => 0,
		'allow_duplicate'   => true,
	)
);
tp_assert( (bool) $note, 'setup: alice has a notification from bob' );
$tp_reply_note = bp_notifications_add_notification( array( 'user_id' => $alice, 'item_id' => 1, 'secondary_item_id' => $bob, 'component_name' => 'activity', 'component_action' => 'update_reply', 'allow_duplicate' => true ) );

tp_assert( communitykit_privacy_add( $alice, $bob, 'block' ), 'alice blocks bob' );
tp_assert( communitykit_privacy_has( $alice, $bob, 'block' ) && ! communitykit_privacy_has( $bob, $alice, 'block' ), 'the row is alice\'s, one way' );
tp_assert( ! BP_Friends_Friendship::get_friendship_id( $alice, $bob ), 'the block ended their friendship' );
tp_assert( (bool) BP_Friends_Friendship::get_friendship_id( $bob, $uma ), 'bob\'s request to uma (not involved) stays' );
tp_assert( ! groups_check_user_has_invite( $bob, $group, 'all' ), 'the block withdrew alice\'s group invitation to bob' );
if ( $has_follow ) {
	tp_assert( ! communitykit_member_relation_exists( $bob, $alice, 'follow' ), 'the block removed bob\'s follow of alice' );
}
tp_assert( ! BP_Notifications_Notification::get( array( 'id' => $note ) ), 'the block removed alice\'s notification from bob' );
tp_assert( $tp_reply_note && ! BP_Notifications_Notification::get( array( 'id' => $tp_reply_note ) ), 'and the one about his reply' );

// Carol mutes dave.
tp_assert( communitykit_privacy_add( $carol, $dave, 'mute' ), 'carol mutes dave' );
tp_assert( communitykit_privacy_list( $carol, 'mute' ) === array( $dave ), 'carol\'s muted list' );

/*
 * Content.
 */
$tp_posts = array();
foreach ( array( 'alice' => $alice, 'bob' => $bob, 'carol' => $carol, 'dave' => $dave, 'uma' => $uma ) as $name => $member_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
	tp_as( $member_id );
	$tp_posts[ $name ] = (int) bp_activity_post_update(
		array(
			'content' => 'Privacy test post by ' . $name,
			'user_id' => $member_id,
		)
	);
}
$mine = array(
	'user_id' => array( $alice, $bob, $carol, $dave, $uma ),
	'action'  => 'activity_update',
);

// 1.1 Activity loops.
tp_as( $bob );
list( $seen ) = tp_stream( $mine );
tp_assert( ! in_array( $tp_posts['alice'], $seen, true ) && in_array( $tp_posts['uma'], $seen, true ), '1.1 bob (blocked) does not see alice\'s post, sees uma\'s' );
tp_as( $alice );
list( $seen ) = tp_stream( $mine );
tp_assert( ! in_array( $tp_posts['bob'], $seen, true ) && in_array( $tp_posts['dave'], $seen, true ), '1.1 alice (blocker) does not see bob\'s post' );
tp_as( $carol );
list( $seen ) = tp_stream( $mine );
tp_assert( ! in_array( $tp_posts['dave'], $seen, true ) && in_array( $tp_posts['bob'], $seen, true ), '1.1 carol (muter) does not see dave\'s post' );
tp_as( $dave );
list( $seen ) = tp_stream( $mine );
tp_assert( in_array( $tp_posts['carol'], $seen, true ), '1.1 dave (muted) still sees carol\'s post' );
tp_as( $uma );
list( $seen ) = tp_stream( $mine );
tp_assert( 5 === count( $seen ), '1.1 uma (uninvolved) sees all five posts' );
tp_as( $mod );
list( $seen ) = tp_stream( $mine );
tp_assert( 5 === count( $seen ), '1.1 the moderator sees all five posts' );
tp_as( 0 );
list( $seen ) = tp_stream( $mine );
tp_assert( 5 === count( $seen ), '1.1 a visitor sees all five posts' );

// Pagination and counts.
tp_as( $bob );
list( $tp_page, $total ) = tp_stream( array_merge( $mine, array( 'per_page' => 2, 'page' => 2, 'count_total' => true ) ) );
tp_assert( 2 === count( $tp_page ) && 4 === $total, '1.1 bob\'s page 2 of 2 per page is full and the total leaves alice out (got ' . count( $tp_page ) . ' / ' . $total . ')' );

// Internal queries are not filtered.
$internal = bp_activity_get( array( 'in' => array( $tp_posts['alice'] ), 'show_hidden' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
tp_assert( 1 === count( $internal['activities'] ), '1.1 a query outside the display loop still finds alice\'s post' );

// 1.3 Single item.
$alice_post = new BP_Activity_Activity( $tp_posts['alice'] );
tp_assert( ! bp_activity_user_can_read( $alice_post, $bob ), '1.3 bob cannot read alice\'s post' );
tp_assert( bp_activity_user_can_read( $alice_post, $uma ), '1.3 uma can' );
tp_assert( bp_activity_user_can_read( $alice_post, $mod ), '1.3 the moderator can' );
tp_assert( ! bp_activity_user_can_read( new BP_Activity_Activity( $tp_posts['dave'] ), $carol ), '1.3 carol (muter) cannot open dave\'s post' );

// 1.5 Replies.
tp_as( $bob );
$refused = bp_activity_new_comment(
	array(
		'activity_id' => $tp_posts['alice'],
		'content'     => 'Bob replies to alice',
		'user_id'     => $bob,
	)
);
tp_assert( ! $refused, '1.5 bob cannot reply to alice\'s post' );
tp_as( $dave );
$allowed = bp_activity_new_comment(
	array(
		'activity_id' => $tp_posts['carol'],
		'content'     => 'Dave replies to carol',
		'user_id'     => $dave,
	)
);
tp_assert( (bool) $allowed, '1.5 dave (muted) can still reply to carol' );

// 1.4 Comment trees: on uma's post, alice and bob both reply.
tp_as( $alice );
$alice_reply = bp_activity_new_comment( array( 'activity_id' => $tp_posts['uma'], 'content' => 'Alice on uma', 'user_id' => $alice ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
tp_as( $uma );
$uma_reply = bp_activity_new_comment( array( 'activity_id' => $tp_posts['uma'], 'parent_id' => $alice_reply, 'content' => 'Uma under alice', 'user_id' => $uma ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
tp_as( $bob );
$bob_reply = bp_activity_new_comment( array( 'activity_id' => $tp_posts['uma'], 'content' => 'Bob on uma', 'user_id' => $bob ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
tp_assert( $alice_reply && $uma_reply && $bob_reply, 'setup: replies on uma\'s post' );

/**
 * Comment ids in a tree.
 *
 * @param object[] $children Comments.
 * @return int[]
 */
function tp_tree_ids( $children ) {
	$ids = array();
	foreach ( (array) $children as $child ) {
		$ids[] = (int) $child->id;
		$ids   = array_merge( $ids, tp_tree_ids( isset( $child->children ) ? $child->children : array() ) );
	}

	return $ids;
}
tp_as( $bob );
$single = bp_activity_get_specific( array( 'activity_ids' => array( $tp_posts['uma'] ), 'display_comments' => 'threaded' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
$tree   = tp_tree_ids( $single['activities'][0]->children );
tp_assert( in_array( (int) $bob_reply, $tree, true ) && ! in_array( (int) $alice_reply, $tree, true ) && ! in_array( (int) $uma_reply, $tree, true ), '1.4 bob does not see alice\'s reply nor the reply under it' );
tp_as( $uma );
$single = bp_activity_get_specific( array( 'activity_ids' => array( $tp_posts['uma'] ), 'display_comments' => 'threaded' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
$tree   = tp_tree_ids( $single['activities'][0]->children );
tp_assert( 3 === count( $tree ), '1.4 uma still sees all three replies (the shared comment cache was not pruned)' );

// 1.7 Mentions.
tp_as( $bob );
$mentioned = apply_filters( 'bp_activity_mentioned_users', array( $alice => 'bcx-prv-alice', $uma => 'bcx-prv-uma' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress hook.
tp_assert( array( $uma ) === array_keys( $mentioned ), '1.7 bob cannot mention alice, can mention uma' );
tp_as( $dave );
$mentioned = apply_filters( 'bp_activity_mentioned_users', array( $carol => 'bcx-prv-carol' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress hook.
tp_assert( array( $carol ) === array_keys( $mentioned ), '1.7 dave (muted) can still mention carol' );

// 1.2 The Wall's id queries.
tp_as( $bob );
$where = apply_filters( 'communitykit_wall_ids_where', '( 1 = 1 )', 'user_id' );
tp_assert( false !== strpos( $where, 'user_id NOT IN ( ' . $alice . ' )' ), '1.2 the Wall\'s id queries leave alice out for bob' );

// 2.x Photos.
tp_assert( false !== strpos( apply_filters( 'mediakit_bp_photos_privacy_sql', '( 1 = 1 )', $bob, array( 'alias' => 'p' ) ), 'p.user_id NOT IN' ), '2.3 photo listings leave alice out for bob' );
tp_assert( '( 1 = 1 )' === apply_filters( 'mediakit_bp_photos_privacy_sql', '( 1 = 1 )', $mod, array( 'alias' => 'p' ) ), '2.3 nothing for the moderator' );
tp_assert( ! apply_filters( 'mediakit_bp_photos_viewer_can_see', true, (object) array( 'user_id' => $alice ), $bob ), '2.4 bob cannot open alice\'s photo' );
tp_assert( ! apply_filters( 'mediakit_bp_photos_member_can_be_tagged', true, (object) array( 'user_id' => $alice ), $bob ), '2.1 alice cannot tag bob' );
tp_assert( apply_filters( 'mediakit_bp_photos_display_tags', array( $alice, $uma ), 1, $bob ) === array( $uma ), '2.2 bob is not shown alice\'s tag' );

// 2.5 The rules hang on MediaKit's own hook names only (4.0.0): MediaKit
// 0.4.0 fires no other, and 0.3.0, which fires the old names too, runs them once.
foreach ( array( 'viewer_can_see' => 'communitykit_privacy_photos_viewer_can_see', 'member_can_be_tagged' => 'communitykit_privacy_can_be_tagged', 'display_tags' => 'communitykit_privacy_display_tags', 'privacy_sql' => 'communitykit_privacy_photos_sql' ) as $tp_hook => $tp_callback ) {
	tp_assert( false !== has_filter( 'mediakit_bp_photos_' . $tp_hook, $tp_callback ), "2.5 {$tp_callback} hangs on mediakit_bp_photos_{$tp_hook}" );
	tp_assert( false === has_filter( 'communitykit_photos_' . $tp_hook, $tp_callback ), "2.5 and not on the old name communitykit_photos_{$tp_hook}" );
}

// 2.6 With MediaKit active: through its own dispatcher, as it fires them, a
// blocked member can neither see the photo nor be tagged nor be shown tagged.
if ( function_exists( 'mediakit_bp_photos_apply_filters' ) ) {
	$tp_runs  = 0;
	$tp_count = static function ( $value ) use ( &$tp_runs ) {
		++$tp_runs;
		return $value;
	};
	add_filter( 'mediakit_bp_photos_viewer_can_see', $tp_count, 5 );
	$tp_photo = (object) array( 'user_id' => $alice );
	tp_assert( ! mediakit_bp_photos_apply_filters( 'mediakit_bp_photos_viewer_can_see', true, $tp_photo, $bob ), '2.6 MediaKit: bob cannot see alice\'s photo' );
	tp_assert( (bool) mediakit_bp_photos_apply_filters( 'mediakit_bp_photos_viewer_can_see', true, $tp_photo, $uma ), '2.6 MediaKit: uma, not blocked, can' );
	tp_assert( (bool) mediakit_bp_photos_apply_filters( 'mediakit_bp_photos_viewer_can_see', true, $tp_photo, $mod ), '2.6 MediaKit: the moderator can' );
	tp_assert( 3 === $tp_runs, "2.6 MediaKit: each check ran the rules once (ran {$tp_runs} times for 3 checks)" );
	remove_filter( 'mediakit_bp_photos_viewer_can_see', $tp_count, 5 );
	tp_assert( ! mediakit_bp_photos_apply_filters( 'mediakit_bp_photos_member_can_be_tagged', true, (object) array( 'user_id' => $alice ), $bob ), '2.6 MediaKit: alice cannot tag bob' );
	tp_assert( array( $uma ) === array_values( mediakit_bp_photos_apply_filters( 'mediakit_bp_photos_display_tags', array( $alice, $uma ), 1, $bob ) ), '2.6 MediaKit: bob is not shown alice\'s tag' );
} else {
	WP_CLI::log( '2.6 skipped: MediaKit is not active on this site, so its own dispatcher cannot be asked. 2.1 to 2.5 checked the same rules on its hook names.' );
}

// 3.1 Friend request.
tp_as( $bob );
friends_add_friend( $bob, $alice );
tp_assert( ! BP_Friends_Friendship::get_friendship_id( $bob, $alice ), '3.1 bob\'s friend request to alice is not kept' );

// 3.2 Messages.
if ( bp_is_active( 'messages' ) ) {
	$sent = messages_new_message(
		array(
			'sender_id'  => $bob,
			'recipients' => array( $alice ),
			'subject'    => 'Privacy test',
			'content'    => 'Hello alice',
			'error_type' => 'wp_error',
		)
	);
	tp_assert( is_wp_error( $sent ) || ! $sent, '3.2 bob cannot message alice' );
	$ok = messages_new_message(
		array(
			'sender_id'  => $bob,
			'recipients' => array( $uma ),
			'subject'    => 'Privacy test',
			'content'    => 'Hello uma',
		)
	);
	tp_assert( (bool) $ok && ! is_wp_error( $ok ), '3.2 bob can message uma' );
	tp_as( $dave );
	$ok = messages_new_message(
		array(
			'sender_id'  => $dave,
			'recipients' => array( $carol ),
			'subject'    => 'Privacy test',
			'content'    => 'Hello carol',
		)
	);
	tp_assert( (bool) $ok && ! is_wp_error( $ok ), '3.2 dave (muted) can message carol' );
} else {
	WP_CLI::log( '3.2 skipped: BuddyPress Messages is off on this site.' );
}

// 3.5 Notifications.
$from_bob  = bp_notifications_add_notification( array( 'user_id' => $alice, 'item_id' => $bob, 'component_name' => 'friends', 'component_action' => 'friendship_request', 'allow_duplicate' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
$from_dave = bp_notifications_add_notification( array( 'user_id' => $carol, 'item_id' => 1, 'secondary_item_id' => $dave, 'component_name' => 'messages', 'component_action' => 'new_message', 'allow_duplicate' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
$from_uma  = bp_notifications_add_notification( array( 'user_id' => $carol, 'item_id' => 1, 'secondary_item_id' => $uma, 'component_name' => 'messages', 'component_action' => 'new_message', 'allow_duplicate' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
tp_assert( ! BP_Notifications_Notification::get( array( 'id' => $from_bob ) ), '3.5 alice gets no notification from bob' );
if ( bp_is_active( 'messages' ) ) { // Notifications of a component that is off are not kept at all.
	tp_assert( ! BP_Notifications_Notification::get( array( 'id' => $from_dave ) ), '3.5 carol gets no notification from dave (muted)' );
	tp_assert( (bool) BP_Notifications_Notification::get( array( 'id' => $from_uma ) ), '3.5 carol still gets uma\'s' );
}

// 4.1 Member lists.
$everyone = array( 'include' => array( $alice, $bob, $carol, $dave, $uma, $mod ) );
tp_as( $bob );
$seen = tp_members( $everyone );
tp_assert( ! in_array( $alice, $seen, true ) && 5 === count( $seen ), '4.1 bob\'s member list leaves alice out' );
tp_as( $alice );
tp_assert( ! in_array( $bob, tp_members( $everyone ), true ), '4.1 alice\'s member list leaves bob out' );
tp_as( $carol );
tp_assert( in_array( $dave, tp_members( $everyone ), true ), '4.1 a mute does not hide dave from carol\'s member list' );
tp_as( $mod );
tp_assert( 6 === count( tp_members( $everyone ) ), '4.1 the moderator sees everyone' );
tp_as( $bob );
$tp_paged = new BP_User_Query( array_merge( $everyone, array( 'per_page' => 2, 'page' => 1 ) ) );
tp_assert( 2 === count( $tp_paged->results ) && 5 === (int) $tp_paged->total_users, '4.1 bob\'s paged member list is full and counts 5' );
// 4.2 Suggestions.
$suggestions = bp_core_get_suggestions( array( 'term' => 'bcx-prv', 'type' => 'members', 'limit' => 20 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
$suggested   = is_array( $suggestions ) ? wp_list_pluck( $suggestions, 'ID' ) : array();
tp_assert( ! in_array( 'bcx-prv-alice', $suggested, true ) && in_array( 'bcx-prv-uma', $suggested, true ), '4.2 bob\'s mention suggestions leave alice out' );

// 4.5 Profile.
tp_as( $bob );
tp_assert( '' === apply_filters( 'bp_core_set_uri_globals_member_slug', 'bcx-prv-alice' ), '4.5 alice\'s profile is "not found" for bob' );
tp_as( $alice );
tp_assert( '' === apply_filters( 'bp_core_set_uri_globals_member_slug', 'bcx-prv-bob' ), '4.5 bob\'s profile is "not found" for alice' );
tp_as( $uma );
tp_assert( 'bcx-prv-alice' === apply_filters( 'bp_core_set_uri_globals_member_slug', 'bcx-prv-alice' ), '4.5 uma sees alice\'s profile' );
tp_as( $carol );
tp_assert( 'bcx-prv-dave' === apply_filters( 'bp_core_set_uri_globals_member_slug', 'bcx-prv-dave' ), '4.5 a mute does not hide dave\'s profile' );

// 4.6 Group invitations.
tp_as( $alice );
groups_invite_user( array( 'user_id' => $bob, 'group_id' => $group, 'inviter_id' => $alice ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
tp_assert( ! groups_check_user_has_invite( $bob, $group, 'all' ), '4.6 alice cannot invite bob' );
groups_invite_user( array( 'user_id' => $uma, 'group_id' => $group, 'inviter_id' => $alice ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
tp_assert( (bool) groups_check_user_has_invite( $uma, $group, 'all' ), '4.6 alice can invite uma' );

/*
 * Moderators: alice has a block row and carol a mute row towards one (made
 * before they became a moderator, say): neither hides or stops anything.
 */
communitykit_member_relation_add( $alice, $mod, 'block' );
communitykit_member_relation_add( $carol, $mod, 'mute' );
foreach ( array( $alice, $bob, $carol, $dave, $uma, $mod ) as $tp_member ) {
	BP_Notifications_Notification::delete( array( 'user_id' => $tp_member ) );
}
tp_mailed();

/*
 * 3.6 Emails: who gets one, per kind.
 */
$tp_mention = '@bcx-prv-alice @bcx-prv-bob @bcx-prv-carol @bcx-prv-dave @bcx-prv-uma';
foreach (
	array(
		'bob'   => array( $bob, array( 'carol', 'dave', 'uma' ), 'bob mentions everyone: no email to alice, who blocked him' ),
		'alice' => array( $alice, array( 'carol', 'dave', 'uma' ), 'alice mentions everyone: no email to bob, whom she blocked' ),
		'dave'  => array( $dave, array( 'alice', 'bob', 'uma' ), 'dave mentions everyone: no email to carol, who muted him' ),
		'carol' => array( $carol, array( 'alice', 'bob', 'dave', 'uma' ), 'carol mentions everyone: dave, whom she muted, gets his' ),
		'mod'   => array( $mod, array( 'alice', 'bob', 'carol', 'dave', 'uma' ), 'the moderator mentions everyone: nobody is left out, block and mute rows or not' ),
	) as $tp_name => $tp_case
) {
	tp_as( $tp_case[0] );
	bp_activity_post_update( array( 'content' => 'Mail test by ' . $tp_name . ' ' . str_replace( '@bcx-prv-' . $tp_name, '', $tp_mention ), 'user_id' => $tp_case[0] ) );
	tp_assert_mailed( $tp_case[1], '3.6 ' . $tp_case[2] );
}

// Replies: to a post, and to a reply.
tp_as( $dave );
bp_activity_new_comment( array( 'activity_id' => $tp_posts['carol'], 'content' => 'Dave again', 'user_id' => $dave ) );
tp_assert_mailed( array(), '3.6 dave (muted) replies to carol\'s post: no email to carol' );
tp_as( $uma );
bp_activity_new_comment( array( 'activity_id' => $tp_posts['carol'], 'content' => 'Uma too', 'user_id' => $uma ) );
tp_assert_mailed( array( 'carol' ), '3.6 uma replies to carol\'s post: carol gets her email' );
tp_as( $mod );
bp_activity_new_comment( array( 'activity_id' => $tp_posts['carol'], 'content' => 'The moderator too', 'user_id' => $mod ) );
tp_assert_mailed( array( 'carol' ), '3.6 the moderator replies to carol\'s post: carol gets her email' );
tp_as( $carol );
$tp_carol_reply = bp_activity_new_comment( array( 'activity_id' => $tp_posts['uma'], 'content' => 'Carol on uma', 'user_id' => $carol ) );
tp_mailed();
tp_as( $dave );
bp_activity_new_comment( array( 'activity_id' => $tp_posts['uma'], 'parent_id' => $tp_carol_reply, 'content' => 'Dave under carol', 'user_id' => $dave ) );
tp_assert_mailed( array( 'uma' ), '3.6 dave (muted) replies to carol\'s reply on uma\'s post: uma gets an email, carol none' );
tp_as( $bob );
tp_assert( ! bp_activity_new_comment( array( 'activity_id' => $tp_posts['uma'], 'parent_id' => $alice_reply, 'content' => 'Bob under alice', 'user_id' => $bob ) ), '1.5 bob cannot reply to alice\'s reply on uma\'s post' );
tp_assert_mailed( array(), '3.6 a refused reply sends no email at all' );

// Friend requests, and accepted ones.
tp_as( $bob );
friends_add_friend( $bob, $alice );
tp_as( $alice );
friends_add_friend( $alice, $bob );
tp_assert_mailed( array(), '3.6 friend requests between alice and bob, both ways: no email' );
tp_as( $dave );
friends_add_friend( $dave, $carol );
tp_assert_mailed( array(), '3.6 dave (muted) asks carol: no email to her' );
tp_assert( (bool) BP_Friends_Friendship::get_friendship_id( $dave, $carol ), '3.1 the request itself is kept: a mute stops nothing' );
tp_as( $dave );
friends_withdraw_friendship( $dave, $carol );
tp_as( $carol );
friends_add_friend( $carol, $dave );
tp_assert_mailed( array( 'dave' ), '3.6 carol asks dave, whom she muted: he gets his email' );
tp_as( $dave );
friends_accept_friendship( BP_Friends_Friendship::get_friendship_id( $carol, $dave ) );
tp_assert_mailed( array(), '3.6 dave accepts: no email about him to carol' );
friends_remove_friend( $carol, $dave );
tp_as( $uma );
friends_add_friend( $uma, $carol );
tp_assert_mailed( array( 'carol' ), '3.6 uma asks carol: carol gets her email' );
tp_as( $carol );
friends_accept_friendship( BP_Friends_Friendship::get_friendship_id( $uma, $carol ) );
tp_assert_mailed( array( 'uma' ), '3.6 carol accepts: uma gets her email' );

// Private messages.
if ( bp_is_active( 'messages' ) ) {
	tp_as( $bob );
	messages_new_message( array( 'sender_id' => $bob, 'recipients' => array( $alice, $uma ), 'subject' => 'Mail test', 'content' => 'Hello' ) );
	tp_assert_mailed( array(), '3.6 bob writes to alice and uma: the message is refused, no email' );
	tp_as( $dave );
	messages_new_message( array( 'sender_id' => $dave, 'recipients' => array( $carol, $uma ), 'subject' => 'Mail test', 'content' => 'Hello' ) );
	tp_assert_mailed( array( 'uma' ), '3.6 dave (muted) writes to carol and uma: only uma gets an email' );
	tp_as( $mod );
	messages_new_message( array( 'sender_id' => $mod, 'recipients' => array( $alice, $carol ), 'subject' => 'Mail test', 'content' => 'Hello' ) );
	tp_assert_mailed( array( 'alice', 'carol' ), '3.6 the moderator writes to alice and carol: both get an email' );
} else {
	WP_CLI::log( '3.6 private messages skipped: BuddyPress Messages is off on this site.' );
}

// Group invitations and membership requests.
$tp_groups = array();
foreach ( array( 'bob' => $bob, 'carol' => $carol, 'dave' => $dave ) as $tp_name => $tp_member ) {
	tp_as( $tp_member );
	$tp_groups[ $tp_name ]  = groups_create_group( array( 'creator_id' => $tp_member, 'name' => 'Privacy test group of ' . $tp_name, 'slug' => 'bcx-prv-' . $tp_name . '-' . wp_rand(), 'status' => 'private' ) );
	$tp_created['groups'][] = $tp_groups[ $tp_name ];
}
tp_mailed();
tp_as( $bob );
foreach ( array( $alice, $uma ) as $tp_member ) {
	groups_invite_user( array( 'user_id' => $tp_member, 'group_id' => $tp_groups['bob'], 'inviter_id' => $bob, 'send_invite' => 1 ) );
}
tp_assert_mailed( array( 'uma' ), '3.6 bob invites alice and uma to his group: only uma gets an email' );
tp_as( $dave );
foreach ( array( $carol, $uma ) as $tp_member ) {
	groups_invite_user( array( 'user_id' => $tp_member, 'group_id' => $tp_groups['dave'], 'inviter_id' => $dave, 'send_invite' => 1 ) );
}
tp_assert_mailed( array( 'uma' ), '3.6 dave (muted) invites carol and uma to his group: only uma gets an email' );
tp_assert( (bool) groups_check_user_has_invite( $carol, $tp_groups['dave'], 'all' ), '4.6 the invitation itself is there: a mute stops nothing' );
$tp_invites = BP_Notifications_Notification::get( array( 'user_id' => array( $carol, $uma ), 'component_action' => 'group_invite' ) );
tp_assert( in_array( $uma, array_map( 'intval', wp_list_pluck( $tp_invites, 'user_id' ) ), true ) && ! in_array( $carol, array_map( 'intval', wp_list_pluck( $tp_invites, 'user_id' ) ), true ), '3.5 dave\'s invitation notifies uma, not carol' );
tp_as( $dave );
groups_send_membership_request( array( 'user_id' => $dave, 'group_id' => $tp_groups['carol'] ) );
tp_assert_mailed( array(), '3.6 dave (muted) asks to join carol\'s group: no email to carol' );
tp_as( $uma );
groups_send_membership_request( array( 'user_id' => $uma, 'group_id' => $tp_groups['carol'] ) );
tp_assert_mailed( array( 'carol' ), '3.6 uma asks to join it: carol gets her email' );

/*
 * 5. The REST API.
 */
$tp_list = array( 'include' => array_values( $tp_posts ), 'per_page' => 50 );
$tp_seen = static function ( $user_id, $params = array() ) use ( $tp_list, $tp_posts ) {
	$names = array_keys( array_intersect( $tp_posts, tp_rest_ids( tp_rest( $user_id, 'GET', 'activity', array_merge( $tp_list, $params ) ) ) ) );
	sort( $names );

	return implode( ' ', $names );
};
tp_assert( 'bob carol dave uma' === $tp_seen( $bob ), '5.1 bob\'s activity list leaves alice out' );
tp_assert( 'alice carol dave uma' === $tp_seen( $alice ), '5.1 alice\'s leaves bob out' );
tp_assert( 'alice bob carol uma' === $tp_seen( $carol ), '5.1 carol\'s leaves dave (muted) out' );
tp_assert( 'alice bob carol dave uma' === $tp_seen( $dave ), '5.1 dave (muted) sees everyone\'s' );
tp_assert( 'alice bob carol dave uma' === $tp_seen( $mod ) && 'alice bob carol dave uma' === $tp_seen( 0 ), '5.1 the moderator and a visitor see everyone\'s' );
tp_assert( array() === tp_rest_ids( tp_rest( $bob, 'GET', 'activity', array( 'user_id' => $alice ) ) ) && tp_rest_ids( tp_rest( $uma, 'GET', 'activity', array( 'user_id' => $alice ) ) ), '5.1 asking for alice\'s activity gives bob nothing, uma her posts' );
$tp_search_args = array( 'search' => 'Privacy test post by', 'type' => array( 'activity_update' ), 'per_page' => 2 );
$tp_paged       = tp_rest( $bob, 'GET', 'activity', $tp_search_args );
$tp_paged_uma   = tp_rest( $uma, 'GET', 'activity', $tp_search_args );
tp_assert( 2 === count( (array) $tp_paged[1] ) && 4 === (int) $tp_paged[2]['X-WP-Total'] && 5 === (int) $tp_paged_uma[2]['X-WP-Total'], '5.1 the page of bob\'s list is full and its total leaves alice\'s post out' );

// The replies inside, in the list and in the single item.
$tp_comments = static function ( $user_id, $route, $params ) {
	$result = tp_rest( $user_id, 'GET', $route, $params );
	$json   = (string) wp_json_encode( $result[1] );

	return array( false !== strpos( $json, 'Alice on uma' ), false !== strpos( $json, 'Uma under alice' ), false !== strpos( $json, 'Bob on uma' ) );
};
foreach (
	array(
		'list'        => array( 'activity', array( 'include' => array( $tp_posts['uma'] ), 'display_comments' => 'threaded' ) ),
		'single item' => array( 'activity/' . $tp_posts['uma'], array( 'display_comments' => 'threaded' ) ),
	) as $tp_where => $tp_call
) {
	tp_assert( array( false, false, true ) === $tp_comments( $bob, $tp_call[0], $tp_call[1] ), '5.1 ' . $tp_where . ': bob does not get alice\'s reply, nor the reply under it' );
	tp_assert( array( true, true, false ) === $tp_comments( $alice, $tp_call[0], $tp_call[1] ), '5.1 ' . $tp_where . ': alice does not get bob\'s reply' );
	tp_assert( array( true, true, true ) === $tp_comments( $mod, $tp_call[0], $tp_call[1] ), '5.1 ' . $tp_where . ': the moderator gets every reply' );
}

// A single post and Favorite.
tp_assert( 200 !== tp_rest( $bob, 'GET', 'activity/' . $tp_posts['alice'] )[0] && 200 !== tp_rest( $alice, 'GET', 'activity/' . $tp_posts['bob'] )[0] && 200 !== tp_rest( $carol, 'GET', 'activity/' . $tp_posts['dave'] )[0], '5.1 a blocked or muted member\'s post cannot be read' );
tp_assert( 200 === tp_rest( $dave, 'GET', 'activity/' . $tp_posts['carol'] )[0] && 200 === tp_rest( $mod, 'GET', 'activity/' . $tp_posts['alice'] )[0] && 200 === tp_rest( $uma, 'GET', 'activity/' . $tp_posts['alice'] )[0], '5.1 dave reads carol\'s post; the moderator and uma read alice\'s' );
tp_assert( 200 !== tp_rest( $bob, 'PUT', 'activity/' . $tp_posts['alice'] . '/favorite' )[0] && ! in_array( $tp_posts['alice'], array_map( 'intval', (array) bp_activity_get_user_favorites( $bob ) ), true ), '5.1 bob cannot favorite alice\'s post' );
tp_assert( 200 === tp_rest( $uma, 'PUT', 'activity/' . $tp_posts['alice'] . '/favorite' )[0], '5.1 uma can' );

// Creating: replies, mentions, friend requests, messages, invitations.
tp_mailed();
$tp_reply = static function ( $user_id, $post, $parent = 0 ) {
	return tp_rest( $user_id, 'POST', 'activity', array_filter( array( 'type' => 'activity_comment', 'component' => 'activity', 'primary_item_id' => $post, 'secondary_item_id' => $parent, 'content' => 'REST reply ' . wp_rand() ) ) )[0];
};
tp_assert( 200 !== $tp_reply( $bob, $tp_posts['alice'] ) && 200 !== $tp_reply( $alice, $tp_posts['bob'] ), '5.1 no reply between alice and bob, either way' );
tp_assert( 200 !== $tp_reply( $bob, $tp_posts['uma'], (int) $alice_reply ), '5.1 nor under a reply on uma\'s post' );
tp_assert_mailed( array(), '5.1 the refused replies sent no email' );
tp_assert( 200 === $tp_reply( $dave, $tp_posts['carol'] ), '5.1 dave (muted) can reply to carol' );
tp_assert_mailed( array(), '5.1 and carol gets no email' );
tp_assert( 200 === $tp_reply( $mod, $tp_posts['alice'] ), '5.1 the moderator can reply to alice' );
tp_assert_mailed( array( 'alice' ), '5.1 and alice gets her email' );
$tp_new = tp_rest( $bob, 'POST', 'activity', array( 'type' => 'activity_update', 'component' => 'activity', 'content' => 'REST hello @bcx-prv-alice and @bcx-prv-uma' ) );
$tp_new = 200 === $tp_new[0] ? new BP_Activity_Activity( (int) $tp_new[1][0]['id'] ) : (object) array( 'content' => '' );
tp_assert( false !== strpos( $tp_new->content, '>@bcx-prv-uma</a>' ) && false === strpos( $tp_new->content, '>@bcx-prv-alice</a>' ), '5.1 bob\'s mention of uma is a link, his mention of alice plain text' );
tp_assert_mailed( array( 'uma' ), '5.1 and only uma gets an email' );
tp_assert( 200 !== tp_rest( $bob, 'POST', 'friends', array( 'initiator_id' => $bob, 'friend_id' => $alice ) )[0] && 200 !== tp_rest( $alice, 'POST', 'friends', array( 'initiator_id' => $alice, 'friend_id' => $bob ) )[0] && ! BP_Friends_Friendship::get_friendship_id( $alice, $bob ), '5.4 no friend request between alice and bob, either way' );
$tp_asked = tp_rest( $dave, 'POST', 'friends', array( 'initiator_id' => $dave, 'friend_id' => $carol ) );
tp_assert( 200 === $tp_asked[0], '5.4 dave (muted) can ask carol (got ' . wp_json_encode( $tp_asked[1] ) . ')' );
tp_mailed();
if ( bp_is_active( 'messages' ) ) {
	tp_assert( 200 !== tp_rest( $bob, 'POST', 'messages', array( 'sender_id' => $bob, 'recipients' => array( $alice ), 'subject' => 'REST', 'message' => 'Hello' ) )[0] && 200 !== tp_rest( $alice, 'POST', 'messages', array( 'sender_id' => $alice, 'recipients' => array( $bob ), 'subject' => 'REST', 'message' => 'Hello' ) )[0], '5.3 no message between alice and bob, either way' );
	tp_assert( 200 === tp_rest( $dave, 'POST', 'messages', array( 'sender_id' => $dave, 'recipients' => array( $carol ), 'subject' => 'REST', 'message' => 'Hello' ) )[0], '5.3 dave (muted) can write to carol' );
} else {
	WP_CLI::log( '5.3 skipped: BuddyPress Messages is off on this site.' );
}
tp_assert_mailed( array(), '5.3 and carol gets no email' );
tp_assert( 200 !== tp_rest( $bob, 'POST', 'groups/invites', array( 'user_id' => $alice, 'inviter_id' => $bob, 'group_id' => $tp_groups['bob'] ) )[0] && ! groups_check_user_has_invite( $alice, $tp_groups['bob'], 'all' ), '4.6 bob cannot invite alice through REST' );

// Members.
// bbPress hides members without posts from everyone at the single address, before BuddyPress is asked.
remove_filter( 'rest_request_before_callbacks', 'bbp_filter_rest_user_discovery' );
$tp_extras   = array( 'populate_extras' => true );
$tp_everyone = array( 'include' => array( $alice, $bob, $carol, $dave, $uma, $mod ), 'per_page' => 50 );
$tp_rest_all = array(
	'bob'   => tp_rest_ids( tp_rest( $bob, 'GET', 'members', $tp_everyone ) ),
	'alice' => tp_rest_ids( tp_rest( $alice, 'GET', 'members', $tp_everyone ) ),
	'carol' => tp_rest_ids( tp_rest( $carol, 'GET', 'members', $tp_everyone ) ),
	'mod'   => tp_rest_ids( tp_rest( $mod, 'GET', 'members', $tp_everyone ) ),
);
tp_assert( 5 === count( $tp_rest_all['bob'] ) && ! in_array( $alice, $tp_rest_all['bob'], true ) && 5 === count( $tp_rest_all['alice'] ) && ! in_array( $bob, $tp_rest_all['alice'], true ), '5.2 the members list leaves alice and bob out for each other' );
tp_assert( 6 === count( $tp_rest_all['carol'] ) && 6 === count( $tp_rest_all['mod'] ), '5.2 carol (a mute hides no people) and the moderator get everyone' );
tp_assert( 404 === tp_rest( $bob, 'GET', 'members/' . $alice, $tp_extras )[0] && 404 === tp_rest( $alice, 'GET', 'members/' . $bob, $tp_extras )[0], '5.2 a single member: not found for each other (got ' . wp_json_encode( tp_rest( $bob, 'GET', 'members/' . $alice, $tp_extras ) ) . ')' );
tp_assert( 200 === tp_rest( $carol, 'GET', 'members/' . $dave, $tp_extras )[0] && 200 === tp_rest( $mod, 'GET', 'members/' . $alice, $tp_extras )[0] && 200 === tp_rest( $uma, 'GET', 'members/' . $alice, $tp_extras )[0], '5.2 carol finds dave; the moderator and uma find alice' );
groups_join_group( $group, $uma );
tp_assert( ! in_array( $alice, tp_rest_ids( tp_rest( $bob, 'GET', 'groups/' . $group . '/members', array( 'exclude_admins' => false ) ) ), true ) && in_array( $alice, tp_rest_ids( tp_rest( $uma, 'GET', 'groups/' . $group . '/members', array( 'exclude_admins' => false ) ) ), true ), '5.2 a group\'s members leave alice out for bob, not for uma' );

// What hangs off a member: every address that names them.
xprofile_set_field_data( 1, $alice, 'Alice profile value' );
xprofile_set_field_data( 1, $bob, 'Bob profile value' );
$tp_member_routes = static function ( $member ) {
	return array(
		'profile field data'    => array( 'xprofile/1/data/' . $member, array() ),
		'profile field'         => array( 'xprofile/fields/1', array( 'user_id' => $member, 'fetch_field_data' => true ) ),
		'profile fields'        => array( 'xprofile/fields', array( 'user_id' => $member, 'fetch_field_data' => true ) ),
		'profile field groups'  => array( 'xprofile/groups', array( 'user_id' => $member, 'fetch_fields' => true, 'fetch_field_data' => true ) ),
		'one field group'       => array( 'xprofile/groups/1', array( 'user_id' => $member, 'fetch_fields' => true, 'fetch_field_data' => true ) ),
		'avatar'                => array( 'members/' . $member . '/avatar', array() ),
		'the member\'s friends' => array( 'friends', array( 'user_id' => $member ) ),
		'the member\'s groups'  => array( 'groups', array( 'user_id' => $member ) ),
	);
};
foreach ( $tp_member_routes( $alice ) as $tp_what => $tp_call ) {
	$tp_result = tp_rest( $bob, 'GET', $tp_call[0], $tp_call[1] );
	tp_assert( 404 === $tp_result[0] && false === strpos( (string) wp_json_encode( $tp_result[1] ), 'Alice profile value' ), '5.2 alice\'s ' . $tp_what . ' is not found for bob (got ' . $tp_result[0] . ')' );
	tp_assert( 200 === tp_rest( $uma, 'GET', $tp_call[0], $tp_call[1] )[0] && 200 === tp_rest( $mod, 'GET', $tp_call[0], $tp_call[1] )[0], '5.2 uma and the moderator get it (' . $tp_what . ')' );
}
foreach ( $tp_member_routes( $bob ) as $tp_what => $tp_call ) {
	tp_assert( 404 === tp_rest( $alice, 'GET', $tp_call[0], $tp_call[1] )[0], '5.2 bob\'s ' . $tp_what . ' is not found for alice' );
}
foreach ( $tp_member_routes( $dave ) as $tp_what => $tp_call ) {
	tp_assert( 200 === tp_rest( $carol, 'GET', $tp_call[0], $tp_call[1] )[0], '5.2 carol, who muted dave, gets his ' . $tp_what );
}
tp_assert( 200 === tp_rest( $bob, 'GET', 'xprofile/fields' )[0] && 200 === tp_rest( $bob, 'GET', 'groups' )[0], '5.2 the same addresses without a member still answer bob' );

// Uma's friends: alice is one of them.
$tp_friends                             = static function ( $viewer ) use ( $uma, $alice ) {
	$result = tp_rest( $viewer, 'GET', 'friends', array( 'user_id' => $uma, 'is_confirmed' => 1 ) );
	$ids    = array_merge( tp_rest_ids( $result, 'initiator_id' ), tp_rest_ids( $result, 'friend_id' ) );

	return array( in_array( $alice, $ids, true ), count( (array) $result[1] ), (int) $result[2]['X-WP-Total'] );
};
list( $tp_with, $tp_rows )              = $tp_friends( $dave );
list( $tp_bob_with, $tp_less, $tp_sum ) = $tp_friends( $bob );
tp_assert( $tp_with && ! $tp_bob_with && $tp_rows - 1 === $tp_less && $tp_less === $tp_sum, '5.4 uma\'s friends leave alice out for bob, and the total with her' );

// 5.5 Notifications: the rows of carol and alice name nobody they hid.
$tp_actors = static function ( $user_id ) {
	return array_map( 'intval', wp_list_pluck( tp_rest( $user_id, 'GET', 'notifications', array( 'user_id' => $user_id, 'per_page' => 50 ) )[1], 'secondary_item_id' ) );
};
tp_assert( ! in_array( $dave, $tp_actors( $carol ), true ) && in_array( $uma, $tp_actors( $carol ), true ), '5.5 carol\'s notifications hold none from dave, and uma\'s' );
tp_assert( ! in_array( $bob, $tp_actors( $alice ), true ) && in_array( $mod, $tp_actors( $alice ), true ), '5.5 alice\'s hold none from bob, and the moderator\'s' );

/*
 * 6. bbPress.
 */
$tp_has_forums = function_exists( 'bbp_insert_topic' );
if ( ! $tp_has_forums ) {
	WP_CLI::log( 'bbPress is not active: the forum checks are skipped.' );
} else {
	foreach ( array( $alice, $bob, $carol, $dave, $uma ) as $tp_member ) {
		bbp_set_user_role( $tp_member, 'bbp_participant' );
	}
	bbp_set_user_role( $mod, 'bbp_keymaster' );
	tp_as( $mod );
	$tp_forum              = (int) bbp_insert_forum( array( 'post_title' => 'Privacy test forum', 'post_author' => $mod ) );
	$tp_created['posts'][] = $tp_forum;
	$tp_topics             = array();
	foreach ( array( 'alice' => $alice, 'bob' => $bob, 'carol' => $carol, 'dave' => $dave, 'uma' => $uma, 'sticky' => $alice, 'super' => $bob, 'old' => $uma ) as $tp_name => $tp_member ) {
		$tp_topics[ $tp_name ] = (int) bbp_insert_topic( array( 'post_parent' => $tp_forum, 'post_author' => $tp_member, 'post_title' => 'Bcxprv topic ' . $tp_name, 'post_content' => 'Bcxprv topic text ' . $tp_name ), array( 'forum_id' => $tp_forum ) );
		$tp_created['posts'][] = $tp_topics[ $tp_name ];
	}
	$tp_replies  = array();
	$tp_reply_to = array( 'under' => 'alice' );
	foreach ( array( 'alice' => $alice, 'bob' => $bob, 'carol' => $carol, 'dave' => $dave, 'uma' => $uma, 'under' => $uma ) as $tp_name => $tp_member ) {
		$tp_meta = array( 'forum_id' => $tp_forum, 'topic_id' => $tp_topics['uma'] );
		if ( isset( $tp_reply_to[ $tp_name ] ) ) {
			$tp_meta['reply_to'] = $tp_replies[ $tp_reply_to[ $tp_name ] ];
		}
		$tp_replies[ $tp_name ] = (int) bbp_insert_reply( array( 'post_parent' => $tp_topics['uma'], 'post_author' => $tp_member, 'post_title' => 'Bcxprv reply ' . $tp_name, 'post_content' => 'Bcxprv reply text ' . $tp_name ), $tp_meta );
		$tp_created['posts'][]  = $tp_replies[ $tp_name ];
	}
	$tp_ids        = static function ( $query ) use ( $tp_topics, $tp_replies ) {
		$names = array();
		foreach ( $query ? wp_list_pluck( $query->posts, 'ID' ) : array() as $id ) {
			$name    = array_search( (int) $id, $tp_topics, true );
			$names[] = false !== $name ? 't:' . $name : 'r:' . array_search( (int) $id, $tp_replies, true );
		}
		sort( $names );

		return implode( ' ', $names );
	};
	$tp_topic_list = static function ( $user_id, $args = array() ) use ( $tp_forum, $tp_ids ) {
		tp_as( $user_id );
		bbp_has_topics( array_merge( array( 'post_parent' => $tp_forum, 'posts_per_page' => 50 ), $args ) );

		return $tp_ids( bbpress()->topic_query );
	};
	$tp_reply_list = static function ( $user_id, $args = array() ) use ( $tp_topics, $tp_ids ) {
		tp_as( $user_id );
		bbp_has_replies( array_merge( array( 'post_parent' => $tp_topics['uma'], 'posts_per_page' => 50, 'post_type' => bbp_get_reply_post_type() ), $args ) );

		return $tp_ids( bbpress()->reply_query );
	};

	// 6.1 Topics.
	$tp_all = 't:alice t:bob t:carol t:dave t:old t:sticky t:super t:uma';
	tp_assert( 't:bob t:carol t:dave t:old t:super t:uma' === $tp_topic_list( $bob ), '6.1 bob\'s topic list leaves alice\'s topics out' );
	tp_assert( 't:alice t:carol t:dave t:old t:sticky t:uma' === $tp_topic_list( $alice ), '6.1 alice\'s leaves bob\'s out' );
	tp_assert( 't:alice t:bob t:carol t:old t:sticky t:super t:uma' === $tp_topic_list( $carol ), '6.1 carol\'s leaves dave\'s (muted) out' );
	tp_assert( $tp_all === $tp_topic_list( $dave ) && $tp_all === $tp_topic_list( $mod ) && $tp_all === $tp_topic_list( 0 ), '6.1 dave (muted), the moderator and a visitor see every topic' );
	tp_as( $bob );
	bbp_has_topics( array( 'post_parent' => $tp_forum, 'posts_per_page' => 2 ) );
	tp_assert( 2 === (int) bbpress()->topic_query->post_count && 6 === (int) bbpress()->topic_query->found_posts, '6.1 bob\'s page of 2 is full and the count leaves alice\'s two topics out' );

	// Lists of one member's topics and replies (a profile's Forums tab).
	tp_assert( 't:old t:uma' === $tp_topic_list( $bob, array( 'author' => $uma ) ), '6.1 bob sees uma\'s own topics in her list, nobody else\'s (got ' . $tp_topic_list( $bob, array( 'author' => $uma ) ) . ')' );
	tp_assert( '' === $tp_topic_list( $bob, array( 'author' => $alice ) ), '6.1 and an empty list for alice (got ' . $tp_topic_list( $bob, array( 'author' => $alice ) ) . ')' );
	tp_assert( 'r:uma r:under' === $tp_reply_list( $bob, array( 'author' => $uma ) ), '6.1 the same for uma\'s replies (got ' . $tp_reply_list( $bob, array( 'author' => $uma ) ) . ')' );
	tp_assert( 't:alice t:sticky' === $tp_topic_list( $mod, array( 'author' => $alice ) ), '6.1 the moderator gets alice\'s list' );

	// Stickies, which bbPress adds to the first page with a query of its own.
	bbp_stick_topic( $tp_topics['sticky'] );
	bbp_stick_topic( $tp_topics['super'], true );
	$tp_sticky = array( 'show_stickies' => true );
	tp_assert( 't:bob t:carol t:dave t:old t:super t:uma' === $tp_topic_list( $bob, $tp_sticky ), '6.1 alice\'s sticky topic is not added for bob (got ' . $tp_topic_list( $bob, $tp_sticky ) . ')' );
	tp_assert( 't:alice t:carol t:dave t:old t:sticky t:uma' === $tp_topic_list( $alice, $tp_sticky ), '6.1 bob\'s super sticky topic is not added for alice (got ' . $tp_topic_list( $alice, $tp_sticky ) . ')' );
	tp_assert( $tp_all === $tp_topic_list( $uma, $tp_sticky ), '6.1 uma gets both' );
	bbp_unstick_topic( $tp_topics['sticky'] );
	bbp_unstick_topic( $tp_topics['super'] );

	// Replies, also threaded: a reply under a hidden one goes with it, as in the activity stream.
	foreach ( array( 'flat' => false, 'threaded' => true ) as $tp_how => $tp_threaded ) {
		$tp_thread = array( 'hierarchical' => $tp_threaded );
		tp_assert( 'r:alice r:bob r:carol r:dave r:uma r:under' === $tp_reply_list( $uma, $tp_thread ) && 'r:alice r:bob r:carol r:dave r:uma r:under' === $tp_reply_list( $mod, $tp_thread ), '6.1 ' . $tp_how . ' replies: uma and the moderator see all' );
		tp_assert( ( $tp_threaded ? 'r:bob r:carol r:dave r:uma' : 'r:bob r:carol r:dave r:uma r:under' ) === $tp_reply_list( $bob, $tp_thread ), '6.1 ' . $tp_how . ' replies: alice\'s is left out for bob (got ' . $tp_reply_list( $bob, $tp_thread ) . ')' );
		tp_assert( 'r:alice r:carol r:dave r:uma r:under' === $tp_reply_list( $alice, $tp_thread ), '6.1 ' . $tp_how . ' replies: bob\'s is left out for alice' );
		tp_assert( 'r:alice r:bob r:carol r:uma r:under' === $tp_reply_list( $carol, $tp_thread ), '6.1 ' . $tp_how . ' replies: dave\'s (muted) is left out for carol' );
	}

	// Search.
	$tp_search = static function ( $user_id ) use ( $tp_ids ) {
		tp_as( $user_id );
		bbp_has_search_results( array( 's' => 'Bcxprv', 'posts_per_page' => 50 ) );

		return $tp_ids( bbpress()->search_query );
	};
	tp_assert( false === strpos( $tp_search( $bob ), 'alice' ) && false === strpos( $tp_search( $bob ), 'sticky' ) && false !== strpos( $tp_search( $bob ), 't:uma' ), '6.1 bob\'s forum search finds nothing of alice\'s (got ' . $tp_search( $bob ) . ')' );
	tp_assert( false === strpos( $tp_search( $alice ), 'bob' ) && false === strpos( $tp_search( $carol ), 'dave' ), '6.1 nor alice\'s of bob\'s, nor carol\'s of dave\'s' );
	tp_assert( false !== strpos( $tp_search( $dave ), 't:carol' ) && false !== strpos( $tp_search( $mod ), 't:alice' ), '6.1 dave (muted) and the moderator find everything' );

	// The Recent Topics and Recent Replies widgets.
	$tp_widget = static function ( $user_id, $widget_class ) {
		tp_as( $user_id );
		ob_start();
		the_widget( $widget_class, array( 'max_shown' => 50, 'parent_forum' => 'any' ) );

		return (string) ob_get_clean();
	};
	foreach ( array( 'BBP_Topics_Widget' => 'Bcxprv topic ', 'BBP_Replies_Widget' => '#post-' ) as $tp_class => $tp_mark ) {
		$tp_of = static function ( $name ) use ( $tp_class, $tp_mark, $tp_replies ) {
			return 'BBP_Topics_Widget' === $tp_class ? $tp_mark . $name : $tp_mark . $tp_replies[ $name ];
		};
		tp_assert( false === strpos( $tp_widget( $bob, $tp_class ), $tp_of( 'alice' ) ) && false !== strpos( $tp_widget( $bob, $tp_class ), $tp_of( 'uma' ) ), '6.1 ' . $tp_class . ' leaves alice out for bob' );
		tp_assert( false === strpos( $tp_widget( $carol, $tp_class ), $tp_of( 'dave' ) ) && false !== strpos( $tp_widget( $mod, $tp_class ), $tp_of( 'alice' ) ), '6.1 ' . $tp_class . ' leaves dave out for carol, nobody for the moderator' );
	}

	// A single topic, a single reply, a forum profile.
	$tp_page       = static function ( $user_id, $vars ) {
		global $wp_query;
		tp_as( $user_id );
		bbpress()->current_topic_id = 0;
		bbpress()->current_reply_id = 0;
		$kept                       = $wp_query;
		$wp_query                   = new WP_Query( $vars ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back below.
		do_action( 'bbp_template_redirect' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- bbPress hook.
		$found    = ! $wp_query->is_404();
		$wp_query = $kept; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back.

		return $found;
	};
	$tp_topic_page = static function ( $user_id, $name ) use ( $tp_page, $tp_topics ) {
		return $tp_page( $user_id, array( 'post_type' => bbp_get_topic_post_type(), 'p' => $tp_topics[ $name ] ) );
	};
	$tp_reply_page = static function ( $user_id, $name ) use ( $tp_page, $tp_replies ) {
		return $tp_page( $user_id, array( 'post_type' => bbp_get_reply_post_type(), 'p' => $tp_replies[ $name ] ) );
	};
	tp_assert( ! $tp_topic_page( $bob, 'alice' ) && ! $tp_topic_page( $alice, 'bob' ) && ! $tp_topic_page( $carol, 'dave' ), '6.1 the topic of a blocked or muted member is not found at its address' );
	tp_assert( $tp_topic_page( $bob, 'uma' ) && $tp_topic_page( $dave, 'carol' ) && $tp_topic_page( $mod, 'alice' ) && $tp_topic_page( 0, 'alice' ), '6.1 others\' topics open, and alice\'s for the moderator and a visitor' );
	tp_assert( ! $tp_reply_page( $bob, 'alice' ) && ! $tp_reply_page( $alice, 'bob' ) && ! $tp_reply_page( $carol, 'dave' ), '6.1 the same for a single reply' );
	tp_assert( $tp_reply_page( $bob, 'uma' ) && $tp_reply_page( $dave, 'carol' ) && $tp_reply_page( $mod, 'alice' ), '6.1 others\' replies open' );

	// The topic's feed (bbPress prints it when it is not refused) and oEmbed.
	$tp_feed = static function ( $user_id, $vars ) {
		tp_as( $user_id );

		return array( 'error' => '404' ) !== communitykit_privacy_forum_feed( array_merge( array( 'feed' => 'feed' ), $vars ) );
	};
	$tp_type = bbp_get_topic_post_type();
	$tp_slug = static function ( $name ) use ( $tp_topics ) {
		return get_post_field( 'post_name', $tp_topics[ $name ] );
	};
	tp_assert( 9 === has_filter( 'bbp_request', 'communitykit_privacy_forum_feed' ) && 10 === has_filter( 'bbp_request', 'bbp_request_feed_trap' ), '6.1 the feed is asked about before bbPress prints it' );
	tp_assert( ! $tp_feed( $bob, array( 'post_type' => $tp_type, $tp_type => $tp_slug( 'alice' ), 'name' => $tp_slug( 'alice' ) ) ) && ! $tp_feed( $carol, array( 'post_type' => $tp_type, $tp_type => $tp_slug( 'dave' ) ) ) && ! $tp_feed( $bob, array( 'post_type' => $tp_type, 'p' => $tp_topics['alice'] ) ), '6.1 the feed of a blocked or muted member\'s topic is not found' );
	tp_assert( $tp_feed( $bob, array( 'post_type' => $tp_type, 'name' => $tp_slug( 'uma' ) ) ) && $tp_feed( $mod, array( 'post_type' => $tp_type, 'name' => $tp_slug( 'alice' ) ) ) && $tp_feed( 0, array( 'post_type' => $tp_type, 'name' => $tp_slug( 'alice' ) ) ) && $tp_feed( $bob, array( 'post_type' => $tp_type ) ), '6.1 other feeds open' );
	$tp_oembed = static function ( $user_id, $post_id ) {
		tp_as( $user_id );
		$request = new WP_REST_Request( 'GET', '/oembed/1.0/embed' );
		$request->set_param( 'url', get_permalink( $post_id ) );

		return rest_do_request( $request )->get_status();
	};
	tp_assert( 404 === $tp_oembed( $bob, $tp_topics['alice'] ) && 404 === $tp_oembed( $carol, $tp_topics['dave'] ) && 404 === $tp_oembed( $bob, $tp_replies['alice'] ), '6.1 nor does oEmbed give its title' );
	tp_assert( 200 === $tp_oembed( $bob, $tp_topics['uma'] ) && 200 === $tp_oembed( $mod, $tp_topics['alice'] ) && 200 === $tp_oembed( 0, $tp_topics['alice'] ), '6.1 oEmbed answers for other topics' );

	// Posting a reply, as bbPress's own form does.
	$tp_post_reply = static function ( $user_id, $topic, $reply_to = 0 ) use ( $tp_topics, $tp_replies, $tp_forum ) {
		tp_as( $user_id );
		bbpress()->errors = new WP_Error();
		$kept             = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Put back below.
		$_REQUEST         = array( 'bbp_reply_to' => $reply_to ? $tp_replies[ $reply_to ] : 0 );
		do_action( 'bbp_new_reply_pre_extras', $tp_topics[ $topic ], $tp_forum ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- bbPress hook.
		$refused          = bbp_has_errors();
		$_REQUEST         = $kept;
		bbpress()->errors = new WP_Error();

		return ! $refused;
	};
	tp_assert( ! $tp_post_reply( $bob, 'alice' ) && ! $tp_post_reply( $alice, 'bob' ), '6.1 no reply in each other\'s topic' );
	tp_assert( ! $tp_post_reply( $bob, 'uma', 'alice' ) && ! $tp_post_reply( $alice, 'uma', 'bob' ), '6.1 no reply to each other\'s reply in uma\'s topic' );
	tp_assert( $tp_post_reply( $bob, 'uma' ) && $tp_post_reply( $bob, 'uma', 'carol' ) && $tp_post_reply( $dave, 'carol' ) && $tp_post_reply( $dave, 'uma', 'carol' ) && $tp_post_reply( $mod, 'alice' ), '6.1 every other reply is accepted, dave\'s (muted) to carol too' );

	// Subscription emails.
	foreach ( array( $alice, $bob, $carol, $dave, $uma ) as $tp_member ) {
		bbp_add_user_subscription( $tp_member, $tp_topics['uma'] );
		bbp_add_user_subscription( $tp_member, $tp_forum );
	}
	tp_mailed();
	foreach (
		array(
			'alice' => array( $alice, array( 'carol', 'dave', 'uma' ) ),
			'bob'   => array( $bob, array( 'carol', 'dave', 'uma' ) ),
			'dave'  => array( $dave, array( 'alice', 'bob', 'uma' ) ),
			'carol' => array( $carol, array( 'alice', 'bob', 'dave', 'uma' ) ),
		) as $tp_name => $tp_case
	) {
		tp_as( $tp_case[0] );
		bbp_notify_topic_subscribers( $tp_replies[ $tp_name ], $tp_topics['uma'], $tp_forum, array(), $tp_case[0] );
		tp_assert_mailed( $tp_case[1], '6.1 the email about ' . $tp_name . '\'s reply goes to everyone but them and whoever hides them' );
		bbp_notify_forum_subscribers( $tp_topics[ $tp_name ], $tp_forum, array(), $tp_case[0] );
		tp_assert_mailed( $tp_case[1], '6.1 the email about ' . $tp_name . '\'s new topic the same' );
	}

	// The BuddyPress notification of a new reply.
	foreach ( array( $carol, $uma ) as $tp_member ) {
		BP_Notifications_Notification::delete( array( 'user_id' => $tp_member ) );
	}
	$tp_notified = static function ( $user_id ) {
		return count( BP_Notifications_Notification::get( array( 'user_id' => $user_id, 'component_name' => bbp_get_component_name() ) ) );
	};
	tp_as( $dave );
	bbp_buddypress_add_notification( $tp_replies['dave'], $tp_topics['uma'], $tp_forum, array(), $dave, false, $tp_replies['carol'] );
	tp_assert( 1 === $tp_notified( $uma ) && 0 === $tp_notified( $carol ), '3.5 dave (muted) answers carol in uma\'s topic: uma is notified, carol is not' );
	tp_as( $bob );
	bbp_buddypress_add_notification( $tp_replies['bob'], $tp_topics['uma'], $tp_forum, array(), $bob, false, $tp_replies['carol'] );
	tp_assert( 1 === $tp_notified( $carol ), '3.5 bob answers her: carol is notified' );
}

/*
 * The module switched off while alice still blocks bob and carol mutes dave:
 * in a new process none of the above happens.
 */
$tp_off            = get_option( 'communitykit_settings' );
$tp_off['privacy'] = false;
update_option( 'communitykit_settings', $tp_off );
$tp_code  = 'remove_filter( "rest_request_before_callbacks", "bbp_filter_rest_user_discovery" ); add_filter( "bp_loggedin_user_id", "get_current_user_id" ); add_filter( "bp_email_use_wp_mail", "__return_true" );';
$tp_code .= 'add_filter( "pre_wp_mail", function ( $s, $a ) { $GLOBALS["tp_to"][] = wp_json_encode( $a ); return true; }, 10, 2 ); $GLOBALS["tp_to"] = array(); $out = array();';
$tp_code .= '$rest = function ( $user, $route, $params = array() ) { wp_set_current_user( $user ); $r = new WP_REST_Request( "GET", "/" . bp_rest_namespace() . "/" . bp_rest_version() . "/" . $route ); $r->set_query_params( $params ); return rest_do_request( $r )->get_status(); };';
$tp_code .= '$out["post"] = $rest( ' . $bob . ', "activity/' . $tp_posts['alice'] . '" ); $out["member"] = $rest( ' . $bob . ', "members/' . $alice . '", array( "populate_extras" => true ) ); $out["field"] = $rest( ' . $bob . ', "xprofile/1/data/' . $alice . '" );';
$tp_code .= 'wp_set_current_user( ' . $dave . ' ); bp_activity_post_update( array( "user_id" => ' . $dave . ', "content" => "Off @bcx-prv-carol" ) ); $out["mail"] = false !== strpos( implode( "", $GLOBALS["tp_to"] ), "bcx-prv-carol@" );';
if ( $tp_has_forums ) {
	$tp_code .= 'wp_set_current_user( ' . $bob . ' ); bbp_has_topics( array( "post_parent" => ' . $tp_forum . ', "posts_per_page" => 50 ) ); $out["topics"] = count( bbpress()->topic_query->posts );';
	$tp_code .= '$out["subscribers"] = count( apply_filters( "bbp_topic_subscription_user_ids", array( ' . $alice . ', ' . $carol . ' ), ' . $tp_replies['bob'] . ', ' . $tp_topics['uma'] . ' ) );';
}
$tp_code .= 'echo "JSON" . wp_json_encode( $out );';
$tp_check = WP_CLI::runcommand( 'eval ' . escapeshellarg( $tp_code ), array( 'launch' => true, 'exit_error' => false, 'return' => 'all' ) );
$tp_state = json_decode( (string) substr( (string) strstr( (string) $tp_check->stdout, 'JSON' ), 4 ), true );
$tp_want  = array( 'post' => 200, 'member' => 200, 'field' => 200, 'mail' => true );
if ( $tp_has_forums ) {
	$tp_want += array( 'topics' => 8, 'subscribers' => 2 );
}
tp_assert( $tp_want === $tp_state, 'off: REST, emails and forums enforce nothing (got ' . wp_json_encode( $tp_state ) . ' ' . $tp_check->stderr . ')' );
$tp_off['privacy'] = true;
update_option( 'communitykit_settings', $tp_off );
wp_cache_flush();

communitykit_member_relation_remove( $alice, $mod, 'block' );
communitykit_member_relation_remove( $carol, $mod, 'mute' );

/*
 * Personal data: the relations layer exports a member's own rows only.
 */
$export_bob   = communitykit_relations_export_member( 'bcx-prv-bob@example.invalid' );
$export_alice = communitykit_relations_export_member( 'bcx-prv-alice@example.invalid' );
$groups_bob   = wp_list_pluck( $export_bob['data'], 'group_id' );
tp_assert( ! in_array( 'communitykit-relations-member-block', $groups_bob, true ), 'personal data: bob\'s export does not say alice blocked him' );
tp_assert( in_array( 'communitykit-relations-member-block', wp_list_pluck( $export_alice['data'], 'group_id' ), true ), 'personal data: alice\'s export lists her block' );

/*
 * The Mute setting.
 */
$settings                 = get_option( 'communitykit_settings' );
$settings['privacy_mute'] = false;
update_option( 'communitykit_settings', $settings );
tp_assert( ! communitykit_privacy_can( $uma, $carol, 'mute' ) && communitykit_privacy_can( $uma, $carol, 'block' ), 'with Mute not offered, nobody can mute; block stays' );
tp_as( $carol );
list( $seen ) = tp_stream( $mine );
tp_assert( ! in_array( $tp_posts['dave'], $seen, true ), 'mutes made before stay in force' );
$settings['privacy_mute'] = true;
update_option( 'communitykit_settings', $settings );

/*
 * Unblocking restores nothing it ended.
 */
tp_assert( communitykit_privacy_remove( $alice, $bob, 'block' ), 'alice unblocks bob' );
tp_as( $bob );
list( $seen ) = tp_stream( $mine );
tp_assert( in_array( $tp_posts['alice'], $seen, true ), 'after the unblock bob sees alice\'s post again' );
tp_assert( ! BP_Friends_Friendship::get_friendship_id( $alice, $bob ), 'the friendship is not restored' );

/*
 * A deleted member.
 */
communitykit_privacy_add( $uma, $bob, 'block' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $bob );
tp_as( $uma );
tp_assert( array() === communitykit_privacy_list( $uma, 'block' ), 'a deleted member leaves no block behind' );

/*
 * The module switched off: rows kept, nothing enforced (a new process).
 */
$off            = get_option( 'communitykit_settings' );
$off['privacy'] = false;
update_option( 'communitykit_settings', $off );
$check = WP_CLI::runcommand(
	'eval ' . escapeshellarg( 'echo wp_json_encode( array( "row" => communitykit_member_relation_exists( ' . $carol . ', ' . $dave . ', "mute" ), "hides" => communitykit_member_hides( ' . $carol . ', ' . $dave . ' ), "hook" => (bool) has_filter( "bp_activity_get_where_conditions", "communitykit_privacy_activity_where" ), "buttons" => function_exists( "communitykit_privacy_buttons" ) ) );' ),
	array(
		'launch'     => true,
		'exit_error' => false,
		'return'     => 'all',
	)
);
$state = json_decode( (string) $check->stdout, true );
tp_assert( is_array( $state ) && true === $state['row'], 'off: carol\'s mute row is kept' );
tp_assert( is_array( $state ) && false === $state['hides'] && false === $state['hook'] && false === $state['buttons'], 'off: nothing enforced, no hook, no buttons' );
$off['privacy'] = true;
update_option( 'communitykit_settings', $off );
$check = WP_CLI::runcommand(
	'eval ' . escapeshellarg( 'echo wp_json_encode( communitykit_member_hides( ' . $carol . ', ' . $dave . ' ) );' ),
	array(
		'launch'     => true,
		'exit_error' => false,
		'return'     => 'all',
	)
);
tp_assert( 'true' === trim( (string) $check->stdout ), 'on again: carol\'s mute applies again' );

tp_restore();

// Read through $GLOBALS: tp_assert() fills the list.
$tp_failed = (array) $GLOBALS['tp_failures'];
if ( $tp_failed ) {
	WP_CLI::error( sprintf( '%d of %d checks failed.', count( $tp_failed ), count( $tp_failed ) + $tp_passes ) );
}
WP_CLI::success( sprintf( 'Block and Mute: %d checks passed.', $tp_passes ) );
