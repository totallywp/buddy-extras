<?php
/**
 * Integration test for Member Privacy: each question, each answer and each
 * viewer (a visitor, the member, a friend, a friend of a friend, another
 * member, a moderator) against each way in. Screens, feeds, AJAX handlers
 * and forms without JavaScript are asked with real requests, signed in as
 * the viewer; the REST API, queries, suggestions, widgets and blocks in this
 * process. Works with either template pack (the AJAX handlers of the pack
 * the site uses).
 *
 * Run through tests/integration/run.sh (wp eval-file) on a running site with
 * BuddyPress. It creates its own members and group and removes them at the
 * end (also after a fatal error); the settings are restored.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once __DIR__ . '/../leave-nothing.php';

global $tmp_failures, $tmp_passes, $tmp_created, $tmp_settings, $tmp_components, $tmp_tokens;
$tmp_failures   = array();
$tmp_passes     = 0;
$tmp_tokens     = array();
$tmp_settings   = get_option( COMMUNITYKIT_SETTINGS_OPTION );
$tmp_components = bp_get_option( 'bp-active-components' );
$tmp_created    = array(
	'users'  => array(),
	'groups' => array(),
);

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function tmp_assert( $condition, $message ) {
	global $tmp_failures, $tmp_passes;
	if ( $condition ) {
		++$tmp_passes;
	} else {
		$tmp_failures[] = $message;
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
function tmp_equals( $expected, $actual, $message ) {
	tmp_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Whether a text has another in it.
 *
 * @param string $text   Text.
 * @param string $needle What to look for.
 * @return bool
 */
function tmp_has( $text, $needle ) {
	return false !== strpos( $text, $needle );
}

/**
 * Creates a member.
 *
 * @param string $name Short name.
 * @param string $role Role.
 * @return int
 */
function tmp_user( $name, $role = 'subscriber' ) {
	global $tmp_created;
	$login = 'bcx-mp-' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		bx_delete_old_member( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => ucfirst( $name ) . ' Mpriv',
			'role'         => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create test member ' . $login . ': ' . $id->get_error_message() );
	}
	xprofile_set_field_data( 1, $id, ucfirst( $name ) . ' Mpriv' );
	bp_update_user_last_activity( $id );
	$tmp_created['users'][] = $id;

	return (int) $id;
}

/**
 * Acts as a member (or 0), with a session, so nonces made here count in a
 * real request.
 *
 * @param int $user_id Member.
 */
function tmp_as( $user_id ) {
	global $tmp_tokens;
	unset( $_COOKIE[ constant( 'LOGGED_IN_COOKIE' ) ] );
	if ( $user_id ) {
		if ( ! isset( $tmp_tokens[ $user_id ] ) ) {
			$tmp_tokens[ $user_id ] = WP_Session_Tokens::get_instance( $user_id )->create( time() + HOUR_IN_SECONDS );
		}
		$_COOKIE[ constant( 'LOGGED_IN_COOKIE' ) ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $tmp_tokens[ $user_id ] );
	}
	wp_set_current_user( $user_id );
	// Addresses of the current member are made from what BuddyPress kept.
	$current = buddypress()->__get( 'loggedin_user' );

	$current->id       = $user_id;
	$current->userdata = $user_id ? bp_core_get_core_userdata( $user_id ) : null;
	communitykit_visibility_flush_members();
}

/**
 * A real request as a viewer.
 *
 * @param int                       $user_id Viewer.
 * @param string                    $url     Address.
 * @param array<string, mixed>|null $post    Posted fields, null for GET.
 * @param string                    $from    Page it comes from.
 * @return array{0: int, 1: string, 2: string} Status, body, where it redirects to.
 */
function tmp_http( $user_id, $url, $post = null, $from = '' ) {
	tmp_as( $user_id );
	$args = array(
		'timeout'     => 60,
		'redirection' => 0,
		'cookies'     => array(),
		'headers'     => '' === $from ? array() : array( 'Referer' => $from ),
	);
	if ( $user_id ) {
		$args['cookies'][ constant( 'LOGGED_IN_COOKIE' ) ] = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'logged_in', $GLOBALS['tmp_tokens'][ $user_id ] );
		$args['cookies'][ constant( 'AUTH_COOKIE' ) ]      = wp_generate_auth_cookie( $user_id, time() + HOUR_IN_SECONDS, 'auth', $GLOBALS['tmp_tokens'][ $user_id ] );
	}
	if ( null !== $post ) {
		$args['method'] = 'POST';
		$args['body']   = $post;
	}
	$response = wp_remote_request( $url, $args );
	if ( is_wp_error( $response ) ) {
		WP_CLI::error( 'Request failed: ' . $url . ': ' . $response->get_error_message() . ' (line ' . debug_backtrace()[0]['line'] . ')' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- Names the request.
	}

	return array( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ), (string) wp_remote_retrieve_header( $response, 'location' ) );
}

/**
 * An AJAX action as a viewer.
 *
 * @param int                  $user_id Viewer.
 * @param string               $action  Action.
 * @param array<string, mixed> $fields  Fields; `_nonce_for` is turned into a nonce in `nonce` and `_wpnonce`.
 * @return string Body.
 */
function tmp_ajax( $user_id, $action, $fields ) {
	tmp_as( $user_id );
	if ( isset( $fields['_nonce_for'] ) ) {
		$fields['nonce']    = wp_create_nonce( $fields['_nonce_for'] );
		$fields['_wpnonce'] = $fields['nonce'];
		unset( $fields['_nonce_for'] );
	}

	return tmp_http( $user_id, admin_url( 'admin-ajax.php' ), array_merge( array( 'action' => $action ), $fields ) )[1];
}

/**
 * A REST request as a viewer, in this process.
 *
 * @param int                  $user_id Viewer.
 * @param string               $method  Method.
 * @param string               $route   Below /buddypress/<version>/.
 * @param array<string, mixed> $params  Parameters.
 * @return array{0: int, 1: mixed, 2: array<string, mixed>} Status, data, headers.
 */
function tmp_rest( $user_id, $method, $route, $params = array() ) {
	tmp_as( $user_id );
	$request = new WP_REST_Request( $method, '/' . bp_rest_namespace() . '/' . bp_rest_version() . '/' . $route );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	$response = rest_do_request( $request );

	return array( (int) $response->get_status(), json_decode( (string) wp_json_encode( $response->get_data() ), true ), $response->get_headers() );
}

/**
 * Sets the member's answers; the rest go back to open.
 *
 * @param int                   $member_id Member.
 * @param array<string, string> $answers   Question => answer.
 */
function tmp_answers( $member_id, $answers = array() ) {
	foreach ( communitykit_member_privacy_answers() as $question => $possible ) {
		communitykit_member_privacy_set( $member_id, $question, $answers[ $question ] ?? $possible[0] );
	}
}

/**
 * Sets settings on top of what the site has.
 *
 * @param array<string, mixed> $changes Key => value.
 */
function tmp_settings( $changes = array() ) {
	global $tmp_settings;
	update_option(
		COMMUNITYKIT_SETTINGS_OPTION,
		array_merge(
			is_array( $tmp_settings ) ? $tmp_settings : array(),
			array(
				'member_privacy'          => true,
				'member_privacy_profile'  => true,
				'member_privacy_requests' => true,
				'member_privacy_messages' => true,
				'member_privacy_listed'   => true,
				'member_privacy_active'   => true,
				'privacy'                 => true,
				'following'               => true,
				'mentions'                => true,
			),
			$changes
		)
	);
}

/**
 * Removes everything the test made and puts the settings back.
 */
function tmp_restore() {
	global $tmp_created, $tmp_settings, $tmp_components;
	tmp_as( 0 );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tmp_created['groups'] as $group_id ) {
		groups_delete_group( $group_id );
	}
	foreach ( $tmp_created['users'] as $user_id ) {
		if ( get_userdata( $user_id ) ) {
			wp_delete_user( $user_id );
		}
	}
	// Their messages, invitations and what others heard of them stay otherwise.
	bx_put_site_back( $tmp_created['users'] );
	$tmp_created = array(
		'users'  => array(),
		'groups' => array(),
	);
	update_option( COMMUNITYKIT_SETTINGS_OPTION, $tmp_settings );
	bp_update_option( 'bp-active-components', $tmp_components );
}
bx_note_site();
register_shutdown_function( 'tmp_restore' );

add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'bp_email_use_wp_mail', '__return_true' );

/*
 * Registration, and the module off: everything open, nothing hooked.
 */
$module = communitykit_get_module( 'member_privacy' );
tmp_assert( is_array( $module ) && false === $module['default'] && true === $module['experimental'], 'registered off by default and experimental' );
foreach ( array( 'profile', 'requests', 'messages', 'listed', 'active' ) as $question ) {
	tmp_assert( true === $module['settings'][ 'member_privacy_' . $question ]['default'], "the site asks $question once the module is on" );
}
tmp_settings();
if ( ! function_exists( 'communitykit_member_privacy_lists_setup' ) ) {
	// The module was off when this process began.
	call_user_func( $module['load'], true );
}

$ann   = tmp_user( 'ann' );
$bob   = tmp_user( 'bea' );
$fof   = tmp_user( 'cas' );
$other = tmp_user( 'dot' );
$mod   = tmp_user( 'eve', 'administrator' );
$who   = array(
	'a visitor'            => 0,
	'the member'           => $ann,
	'a friend'             => $bob,
	'a friend of a friend' => $fof,
	'another member'       => $other,
	'a moderator'          => $mod,
);
friends_add_friend( $ann, $bob, true );
friends_add_friend( $bob, $fof, true );
tmp_as( $ann );
$group = (int) groups_create_group(
	array(
		'creator_id' => $ann,
		'name'       => 'Mpriv group',
		'status'     => 'public',
	)
);
groups_update_groupmeta( $group, 'invite_status', 'members' );
groups_join_group( $group, $other );
$tmp_created['groups'][] = $group;
$update                  = (int) bp_activity_post_update(
	array(
		'user_id' => $ann,
		'content' => 'Mpriv update of Ann',
	)
);
$slug                    = get_userdata( $ann )->user_nicename;
$url                     = bp_members_get_user_url( $ann );
$nouveau                 = 'nouveau' === bp_get_theme_package_id();

// Legacy prints streams and the members list with the page, Nouveau asks for
// them right after.
$opened = static function ( $html ) use ( $nouveau ) {
	return ! tmp_has( $html, 'communitykit-closed-text' ) && tmp_has( $html, $nouveau ? 'id="activity-stream"' : 'Mpriv update of Ann' );
};
$stream = static function ( $viewer ) use ( $nouveau ) {
	return $nouveau
		? tmp_ajax( $viewer, 'activity_filter', array( 'object' => 'activity', 'scope' => 'all', 'page' => 1, '_nonce_for' => 'bp_nouveau_activity' ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		: tmp_http( $viewer, bp_get_activity_directory_permalink() )[1];
};
$people = static function ( $viewer, $term ) use ( $nouveau ) {
	$list = $nouveau
		? tmp_ajax( $viewer, 'members_filter', array( 'object' => 'members', 'scope' => 'all', 'filter' => 'active', 'search_terms' => $term, 'page' => 1, '_nonce_for' => 'bp_nouveau_members' ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		: tmp_http( $viewer, bp_get_members_directory_permalink() . '?members_search=' . rawurlencode( $term ) )[1];
	$data = json_decode( $list, true );
	if ( is_array( $data ) ) {
		return (string) $data['data']['contents'];
	}

	// From the list on: the admin bar can have a notification with a name.
	return (string) strstr( $list, 'members-dir-list' );
};

$off = communitykit_is_module_active( 'member_privacy' );
tmp_settings( array( 'member_privacy' => false ) );
tmp_answers( $ann, array( 'profile' => 'friends', 'requests' => 'nobody', 'messages' => 'nobody', 'listed' => 'no', 'active' => 'no' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
tmp_assert( $off, 'the module is active for the run' );
tmp_assert( communitykit_member_can_open_profile( $ann, $other ) && communitykit_member_can_be_befriended( $ann, $other ) && communitykit_member_can_be_messaged( $ann, $other ) && communitykit_member_is_listed( $ann, $other ) && communitykit_member_shows_last_active( $ann, $other ), 'module off: every check says open' );
tmp_equals( '', communitykit_member_closed_sql( 'u.ID', $other ) . communitykit_member_unlisted_sql( 'u.ID', $other ) . communitykit_member_inactive_sql( 'u.ID', $other ), 'module off: no SQL' );
$got = tmp_http( $other, $url );
tmp_assert( $opened( $got[1] ) && ! tmp_has( $got[1], 'member-privacy.css' ), 'module off: the profile is as it was, no stylesheet' );
tmp_settings();

/*
 * The rules: question, answer, viewer.
 */
$rules = array(
	'profile'  => array(
		'all'      => array( 1, 1, 1, 1, 1, 1 ),
		'loggedin' => array( 0, 1, 1, 1, 1, 1 ),
		'friends'  => array( 0, 1, 1, 0, 0, 1 ),
	),
	'requests' => array(
		'all'    => array( 0, 1, 1, 1, 1, 1 ),
		'fof'    => array( 0, 1, 0, 1, 0, 1 ),
		'nobody' => array( 0, 1, 0, 0, 0, 1 ),
	),
	'messages' => array(
		'all'     => array( 0, 1, 1, 1, 1, 1 ),
		'friends' => array( 0, 1, 1, 0, 0, 1 ),
		'nobody'  => array( 0, 1, 0, 0, 0, 1 ),
	),
	'listed'   => array(
		'yes' => array( 1, 1, 1, 1, 1, 1 ),
		'no'  => array( 0, 1, 1, 0, 0, 1 ),
	),
	'active'   => array(
		'yes' => array( 1, 1, 1, 1, 1, 1 ),
		'no'  => array( 0, 1, 0, 0, 0, 1 ),
	),
);
$check = array(
	'profile'  => 'communitykit_member_can_open_profile',
	'requests' => 'communitykit_member_can_be_befriended',
	'messages' => 'communitykit_member_can_be_messaged',
	'listed'   => 'communitykit_member_is_listed',
	'active'   => 'communitykit_member_shows_last_active',
);
foreach ( $rules as $question => $answers ) {
	foreach ( $answers as $answer => $expected ) {
		tmp_answers( $ann, array( $question => $answer ) );
		foreach ( array_values( $who ) as $index => $viewer ) {
			tmp_equals( (bool) $expected[ $index ], $check[ $question ]( $ann, $viewer ), "$question = $answer, " . array_keys( $who )[ $index ] );
		}
	}
	tmp_settings( array( 'member_privacy_' . $question => false ) );
	tmp_assert( 'requests' === $question || 'messages' === $question ? $check[ $question ]( $ann, $other ) : $check[ $question ]( $ann, 0 ), "$question not asked by the site: not enforced" );
	tmp_settings();
}

/*
 * The profile: every screen, its feed, REST.
 */
// WordPress gives a single user only to who may list users, so the list of one.
$member  = static function ( $viewer ) use ( $ann ) {
	$rest    = tmp_rest( $viewer, 'GET', 'members', array( 'include' => array( $ann ), 'populate_extras' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	$rest[1] = $rest[1][0] ?? array();

	return $rest;
};
$screens = array( '', 'activity/', 'activity/favorites/', 'profile/', 'friends/', 'groups/', 'photos/', 'following/', 'no-such-tab/' );
foreach ( array( 'loggedin', 'friends' ) as $answer ) {
	tmp_answers( $ann, array( 'profile' => $answer ) );
	foreach ( $who as $label => $viewer ) {
		$open = $check['profile']( $ann, $viewer );
		foreach ( 'friends' === $answer && in_array( $label, array( 'a visitor', 'another member' ), true ) ? $screens : array( '' ) as $screen ) {
			$got = tmp_http( $viewer, $url . $screen );
			if ( 301 === $got[0] ) {
				// The first tab's address goes to the profile's.
				tmp_equals( $url, $got[2], "$label, /$screen: goes to the profile" );
				continue;
			}
			$name = "profile = $answer, $label, /$screen";
			if ( $open ) {
				tmp_assert( $opened( $got[1] ), "$name: open" );
				continue;
			}
			tmp_equals( 200, $got[0], "$name: status" );
			tmp_assert( tmp_has( $got[1], 'communitykit-closed-text' ) && tmp_has( $got[1], 'Ann Mpriv' ), "$name: the closed profile, with the name" );
			tmp_assert( ! tmp_has( $got[1], 'Mpriv update of Ann' ) && ! tmp_has( $got[1], 'Mpriv group' ), "$name: nothing else of the member" );
			tmp_assert( 1 === preg_match( '/<meta name=.robots. content=.[^>]*noindex/', $got[1] ), "$name: noindex" );
			tmp_equals( $viewer > 0, tmp_has( $got[1], 'id="friend-' . $ann ) || tmp_has( $got[1], 'friendship-button' ), "$name: Add Friend only for who can ask" );
			tmp_assert( ! tmp_has( $got[1], 'id="send-private-message"' ) && ! tmp_has( $got[1], 'id="post-mention"' ) && ! tmp_has( $got[1], 'whats-new-form' ), "$name: no message or post form" );
		}
		$feed = tmp_http( $viewer, $url . 'activity/feed/' );
		tmp_equals( $open, tmp_has( $feed[1], 'Mpriv update of Ann' ), "profile = $answer, $label: the feed" );

		$rest = $member( $viewer );
		tmp_equals( 'Ann Mpriv', $rest[1]['name'] ?? '', "profile = $answer, $label: REST gives the name" );
		tmp_equals( $open, ! empty( $rest[1]['xprofile'] ) && '' !== $rest[1]['user_login'], "profile = $answer, $label: REST profile fields" );
		tmp_equals( $open, ! empty( $rest[1]['latest_update']['raw'] ), "profile = $answer, $label: REST latest update" );
		foreach ( array( 'friends', 'groups' ) as $route ) {
			$rest = tmp_rest( $viewer, 'GET', $route, array( 'user_id' => $ann ) );
			tmp_equals( $open && ( 'groups' === $route || $viewer ), 200 === $rest[0] && ! empty( $rest[1] ), "profile = $answer, $label: REST $route" );
		}
		$rest = tmp_rest( $viewer, 'GET', 'xprofile/1/data/' . $ann );
		tmp_equals( $open, 200 === $rest[0], "profile = $answer, $label: REST field data" );
		// Who sees the posts does not change.
		$rest = tmp_rest( $viewer, 'GET', 'activity/' . $update );
		tmp_equals( 200, $rest[0], "profile = $answer, $label: the post itself stays" );
	}
}
$got = tmp_http( $other, bp_activity_get_permalink( $update ) );
$got = '' !== $got[2] ? tmp_http( $other, $got[2] ) : $got;
tmp_assert( $opened( $got[1] ), 'a post keeps its own page' );
tmp_assert( tmp_has( $stream( $other ), 'Mpriv update of Ann' ), 'and stays in the stream' );
tmp_as( $other );
tmp_equals( array(), array_keys( ( new BP_User_Query( array( 'user_id' => $ann ) ) )->results ), 'no list of the friends of a closed profile' );
$got = $people( $other, 'mpriv' );
tmp_assert( tmp_has( $got, 'Ann Mpriv' ) && ! tmp_has( $got, 'Mpriv update of Ann' ), 'the members list has no latest update of a closed profile' );

/*
 * Friend requests.
 */
$ask = static function ( $viewer, $way ) use ( $ann, $nouveau ) {
	tmp_as( $viewer );
	if ( 'ajax' === $way && $nouveau ) {
		tmp_ajax( $viewer, 'friends_add_friend', array( 'item_id' => $ann, '_nonce_for' => 'friends_add_friend' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	} elseif ( 'ajax' === $way ) {
		tmp_ajax( $viewer, 'addremove_friend', array( 'fid' => $ann, '_nonce_for' => 'friends_add_friend' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	} elseif ( 'link' === $way ) {
		tmp_http( $viewer, wp_nonce_url( bp_loggedin_user_url( bp_members_get_path_chunks( array( bp_get_friends_slug(), 'add-friend', array( $ann ) ) ) ), 'friends_add_friend' ) );
	} elseif ( 'rest' === $way ) {
		tmp_rest( $viewer, 'POST', 'friends', array( 'initiator_id' => $viewer, 'friend_id' => $ann ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	} else {
		friends_add_friend( $viewer, $ann );
	}
	wp_cache_flush();
	$status = friends_check_friendship_status( $viewer, $ann );
	if ( 'not_friends' !== $status ) {
		tmp_as( $viewer );
		friends_withdraw_friendship( $viewer, $ann );
	}
	wp_cache_flush();

	return $status;
};
foreach ( $rules['requests'] as $answer => $expected ) {
	tmp_answers( $ann, array( 'requests' => $answer ) );
	foreach ( array( 'a friend of a friend' => $fof, 'another member' => $other, 'a moderator' => $mod ) as $label => $viewer ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		$can = (bool) $expected[ array_search( $label, array_keys( $who ), true ) ];
		foreach ( array( 'ajax', 'link', 'rest', 'function' ) as $way ) {
			tmp_equals( $can ? 'pending' : 'not_friends', $ask( $viewer, $way ), "requests = $answer, $label, by $way" );
		}
		$got = tmp_http( $viewer, $url );
		tmp_equals( $can, tmp_has( $got[1], 'friends/add-friend/' . $ann ), "requests = $answer, $label: the button on the profile" );
		tmp_equals( $can, tmp_has( $people( $viewer, 'ann mpriv' ), 'friends/add-friend/' . $ann ), "requests = $answer, $label: the button in the members list" );
	}
}
tmp_as( $other );
$before = BP_Notifications_Notification::get_total_count( array( 'user_id' => $ann ) );
friends_add_friend( $other, $ann );
tmp_equals( $before, BP_Notifications_Notification::get_total_count( array( 'user_id' => $ann ) ), 'a refused request leaves no notification' );
tmp_answers( $ann );
friends_add_friend( $other, $ann );
tmp_assert( $before < BP_Notifications_Notification::get_total_count( array( 'user_id' => $ann ) ), 'the next one that is allowed does' );
tmp_answers( $ann, array( 'requests' => 'nobody' ) );
tmp_equals( 'pending', friends_check_friendship_status( $other, $ann ), 'a request that was sent stays' );
tmp_as( $ann );
friends_accept_friendship( friends_get_friendship_id( $other, $ann ) );
tmp_equals( 'is_friend', friends_check_friendship_status( $other, $ann ), 'and can be accepted' );
friends_remove_friend( $ann, $other );
tmp_equals( true, friends_add_friend( $ann, $other ), 'the member can always ask others' );
tmp_equals( 'pending', friends_check_friendship_status( $ann, $other ), 'and that request is there' );
friends_withdraw_friendship( $ann, $other );

/*
 * Private messages.
 */
$threads = static function ( $member ) {
	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', bp_core_get_table_prefix() . 'bp_messages_recipients', $member ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test.
};
$write   = static function ( $viewer, $way ) use ( $ann, $slug, $nouveau, $threads ) {
	$before = $threads( $ann );
	tmp_as( $viewer );
	$text   = 'Mpriv message ' . str_repeat( 'long text ', 600 ) . 'END';
	$answer = '';
	if ( 'ajax' === $way && $nouveau ) {
		$answer = tmp_ajax( $viewer, 'messages_send_message', array( 'send_to' => array( '@' . $slug ), 'subject' => 'Hi', 'message_content' => $text, '_nonce_for' => 'messages_send_message' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	} elseif ( 'form' === $way ) {
		$got    = tmp_http( $viewer, bp_loggedin_user_url( bp_members_get_path_chunks( array( bp_get_messages_slug(), 'compose' ) ) ), array( 'send_to_usernames' => $slug, 'subject' => 'Hi', 'content' => $text, 'send' => 'Send', '_wpnonce' => wp_create_nonce( 'messages_send_message' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		$answer = $got[1];
	} elseif ( 'rest' === $way ) {
		$answer = (string) wp_json_encode( tmp_rest( $viewer, 'POST', 'messages', array( 'recipients' => array( $ann ), 'sender_id' => $viewer, 'subject' => 'Hi', 'message' => $text ) )[1] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	} else {
		messages_new_message( array( 'sender_id' => $viewer, 'recipients' => array( $ann ), 'subject' => 'Hi', 'content' => $text ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	}
	wp_cache_flush();

	return array( $threads( $ann ) > $before, $answer );
};
foreach ( $rules['messages'] as $answer => $expected ) {
	foreach ( array( 'a friend' => $bob, 'another member' => $other, 'a moderator' => $mod ) as $label => $viewer ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		tmp_answers( $ann, array( 'messages' => $answer ) );
		$can = (bool) $expected[ array_search( $label, array_keys( $who ), true ) ];
		// Legacy's composer is the plain form.
		foreach ( $nouveau ? array( 'ajax', 'form', 'rest', 'function' ) : array( 'form', 'rest', 'function' ) as $way ) {
			$sent = $write( $viewer, $way );
			tmp_equals( $can, $sent[0], "messages = $answer, $label, by $way" );
			if ( ! $can && 'function' !== $way ) {
				tmp_assert( tmp_has( $sent[1], 'Ann Mpriv does not take private messages from you.' ), "messages = $answer, $label, by $way: says who" );
			}
			if ( ! $can && 'form' === $way && ! $nouveau ) {
				tmp_assert( tmp_has( $sent[1], 'long text END</textarea>' ), "messages = $answer, $label, by $way: the text is still there" );
			}
		}
		$got = tmp_http( $viewer, $url );
		tmp_equals( $can, tmp_has( $got[1], 'messages/compose/?r=' . $slug ), "messages = $answer, $label: the button on the profile" );
		tmp_as( $viewer );
		$compose = bp_loggedin_user_url( bp_members_get_path_chunks( array( bp_get_messages_slug(), 'compose' ) ) );
		$got     = tmp_http( $viewer, $compose . '?r=' . $slug );
		tmp_equals( $can, 200 === $got[0] && '' === $got[2], "messages = $answer, $label: ?r= fills in the name" );
		tmp_assert( $can || ! tmp_has( $got[2], 'r=' ), "messages = $answer, $label: or goes to the empty form" );
	}
}
// "Send to": the same question as for an @mention, told apart by its page.
tmp_as( $bob );
$compose = bp_loggedin_user_url( bp_members_get_path_chunks( array( bp_get_messages_slug(), 'compose' ) ) );
$offers  = static function ( $action, $from ) use ( $bob, $slug ) {
	tmp_as( $bob );
	$query = array(
		'action'   => $action,
		'term'     => 'ann',
		'q'        => 'ann',
		'type'     => 'members',
		'_wpnonce' => wp_create_nonce( 'bp_suggestions' ),
		'nonce'    => wp_create_nonce( 'bp_suggestions' ),
	);

	return tmp_has( tmp_http( $bob, add_query_arg( $query, admin_url( 'admin-ajax.php' ) ), null, $from )[1], $slug );
};
$fields  = $nouveau ? array( 'bp_get_suggestions' ) : array( 'bp_get_suggestions', 'messages_autocomplete_results' );
foreach ( $fields as $field ) {
	tmp_answers( $ann );
	tmp_assert( $offers( $field, $compose ), "$field offers who can be written to" );
	tmp_answers( $ann, array( 'messages' => 'nobody' ) );
	tmp_assert( ! $offers( $field, $compose ), "$field does not offer who cannot be written to" );
}
tmp_assert( $offers( 'bp_get_suggestions', bp_get_activity_directory_permalink() ), 'but a mention still suggests her' );

tmp_as( $ann );
$thread = (int) messages_new_message( array( 'sender_id' => $ann, 'recipients' => array( $other ), 'subject' => 'Hi', 'content' => 'First' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
tmp_assert( $thread > 0, 'the member can write to others' );
tmp_as( $other );
tmp_equals( $thread, messages_new_message( array( 'sender_id' => $other, 'thread_id' => $thread, 'subject' => 'Re', 'content' => 'Reply' ) ), 'and who got it can answer' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
$rest = tmp_rest( $other, 'POST', 'messages', array( 'id' => $thread, 'recipients' => array( $ann ), 'sender_id' => $other, 'message' => 'Reply by REST' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
tmp_equals( 200, $rest[0], 'also by REST' );
messages_delete_thread( $thread, $ann );

/*
 * The members list, search, suggestions, REST.
 */
tmp_answers( $ann, array( 'listed' => 'no' ) );
foreach ( $who as $label => $viewer ) {
	$in  = $check['listed']( $ann, $viewer );
	$got = $people( $viewer, 'mpriv' );
	tmp_assert( tmp_has( $got, 'Bea Mpriv' ), "not listed, $label: the directory has the others" );
	tmp_equals( $in, tmp_has( $got, 'Ann Mpriv' ), "not listed, $label: the directory and its search" );
	foreach ( array( 'active', 'newest', 'alphabetical', 'random', 'online' ) as $by ) {
		tmp_as( $viewer );
		$query = new BP_User_Query( array( 'type' => $by, 'per_page' => 0, 'search_terms' => 'mpriv' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		tmp_equals( $in, isset( $query->results[ $ann ] ), "not listed, $label: a list by $by" );
		tmp_equals( 4 + (int) $in, (int) $query->total_users, "not listed, $label: the total by $by" );
	}
	$rest = tmp_rest( $viewer, 'GET', 'members', array( 'search' => 'mpriv' ) );
	tmp_equals( $in, in_array( $ann, wp_list_pluck( $rest[1], 'id' ), true ), "not listed, $label: REST" );
	tmp_equals( 4 + (int) $in, (int) $rest[2]['X-WP-Total'], "not listed, $label: the REST total" );
	if ( $viewer ) {
		tmp_as( $viewer );
		$found = bp_core_get_suggestions( array( 'type' => 'members', 'term' => 'ann mpriv', 'limit' => 5 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		tmp_equals( $in, in_array( $slug, wp_list_pluck( (array) $found, 'ID' ), true ), "not listed, $label: BuddyPress's suggestions" );
		if ( function_exists( 'communitykit_mentions_suggest' ) && $viewer !== $ann ) {
			tmp_equals( $in, in_array( $ann, wp_list_pluck( communitykit_mentions_suggest( $viewer, 'ann' ), 'user_id' ), true ), "not listed, $label: Mentions' suggestions" );
		}
		$rest = tmp_rest( $viewer, 'GET', 'friends', array( 'user_id' => $bob ) );
		tmp_equals( $in, in_array( $ann, array_merge( wp_list_pluck( (array) $rest[1], 'initiator_id' ), wp_list_pluck( (array) $rest[1], 'friend_id' ) ), true ), "not listed, $label: the friend's friends by REST" );
	}
	tmp_as( $viewer );
	$query = new BP_Group_Member_Query( array( 'group_id' => $group, 'group_role' => array( 'member', 'mod', 'admin' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	tmp_assert( isset( $query->results[ $ann ] ), "not listed, $label: a group still lists its members" );
	$linked = bp_activity_at_name_filter( 'Hello @' . $slug );
	tmp_assert( tmp_has( $linked, 'href' ), "not listed, $label: a mention typed in full works" );
}
tmp_as( 0 );
$total = (int) bp_core_get_total_member_count();
tmp_as( $mod );
tmp_equals( 1, (int) bp_core_get_total_member_count() - $total, 'the total of the members list agrees' );

/*
 * Last active.
 */
foreach ( array( 'active' => array( 'active' => 'no' ), 'a closed profile' => array( 'profile' => 'friends' ) ) as $case => $answers ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	tmp_answers( $ann, $answers );
	// The last to be active, so she would be first.
	bp_update_user_last_activity( $bob, gmdate( 'Y-m-d H:i:s', time() - 90 ) );
	bp_update_user_last_activity( $fof, gmdate( 'Y-m-d H:i:s', time() - 80 ) );
	bp_update_user_last_activity( $ann, gmdate( 'Y-m-d H:i:s', time() - 5 ) );
	foreach ( $who as $label => $viewer ) {
		$sees = $check['active']( $ann, $viewer );
		tmp_as( $viewer );
		$query = new BP_User_Query( array( 'type' => 'active', 'per_page' => 0, 'include' => array( $ann, $bob, $fof ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		tmp_equals( $sees ? array( $ann, $fof, $bob ) : array( $fof, $bob, $ann ), array_map( 'intval', array_values( $query->user_ids ) ), "$case, $label: the order of a list by last activity" );
		$query = new BP_User_Query( array( 'type' => 'online', 'per_page' => 0, 'include' => array( $ann, $bob ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		tmp_equals( $sees, isset( $query->results[ $ann ] ), "$case, $label: who is online" );
		$users = bp_core_get_users( array( 'include' => array( $ann ), 'populate_extras' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		tmp_equals( ! $sees, empty( $users['users'][0]->last_activity ), "$case, $label: the date in a list" );
		tmp_equals( ! $sees, empty( bp_get_last_activity( $ann ) ), "$case, $label: the text in the header" );
		$rest = $member( $viewer );
		tmp_equals( $sees, ! empty( $rest[1]['last_activity']['date'] ) && '' !== $rest[1]['last_activity']['timediff'], "$case, $label: REST" );
		tmp_as( $viewer );
		$block = do_blocks( '<!-- wp:bp/online-members {"maxMembers":50} /-->' );
		tmp_equals( $sees, tmp_has( $block, $slug ), "$case, $label: Who's online" );
		$block = do_blocks( '<!-- wp:bp/active-members {"maxMembers":50} /-->' );
		tmp_equals( $sees, tmp_has( $block, $slug ), "$case, $label: Recently active members" );
		$rows = bp_activity_get( array( 'filter' => array( 'object' => 'members', 'user_id' => $ann ), 'show_hidden' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		tmp_equals( $sees, in_array( 'last_activity', wp_list_pluck( $rows['activities'], 'type' ), true ), "$case, $label: the stream of the members component" );
	}
}
tmp_answers( $ann, array( 'active' => 'no' ) );
$got = tmp_http( $other, $url );
tmp_assert( $opened( $got[1] ) && 1 === preg_match( '/time-since|data-livestamp/', $stream( $other ) ), 'her posts are dated as usual' );

/*
 * Lists by last activity, page by page: the members who hide theirs are all
 * at the end, nobody is on two pages or on none, and the totals are those of
 * the whole list, at every size of a page (the border falls everywhere).
 */
tmp_answers( $ann );
tmp_as( $other );
$run   = static function ( $args ) {
	$query = new BP_User_Query(
		array_merge(
			array(
				'type'         => 'active',
				'search_terms' => 'pagemp',
			),
			$args
		)
	);

	return array( array_map( 'intval', array_values( (array) $query->user_ids ) ), (int) $query->total_users, implode( ' ', $query->uid_clauses ) );
};
$crowd = array();
$now   = time();
foreach ( range( 1, 9 ) as $number ) {
	$new = tmp_user( 'pagemp' . $number );
	// Members 4 to 7 at the same moment.
	bp_update_user_last_activity( $new, gmdate( 'Y-m-d H:i:s', $now - ( $number >= 4 && $number <= 7 ? 400 : 100 * $number ) ) );
	$crowd[] = $new;
}
$base = $run(
	array(
		'per_page' => 4,
		'page'     => 1,
	)
);
tmp_assert( ! tmp_has( $base[2], 'bxmp' ) && tmp_has( $base[2], 'ORDER BY u.date_recorded DESC LIMIT' ), 'nobody hides anything: exactly BuddyPress\'s query' );
foreach ( array( 1, 3, 5, 8 ) as $index ) {
	communitykit_member_privacy_set( $crowd[ $index ], 'active', 'no' );
}
$hiding = array( $crowd[1], $crowd[3], $crowd[5], $crowd[8] );
$whole  = $run( array( 'per_page' => 0 ) );
tmp_equals( 9, count( array_unique( $whole[0] ) ), 'the whole list has everyone once' );
tmp_assert( array() === array_diff( array_slice( $whole[0], 5 ), $hiding ), 'and the four who hide it at the end' );
tmp_equals( array( $crowd[0], $crowd[2] ), array_slice( $whole[0], 0, 2 ), 'the others by their last activity' );
tmp_equals( $crowd[7], $whole[0][4], 'to the last of them' );
foreach ( array( 'count_query', 'sql_calc_found_rows' ) as $counting ) {
	foreach ( range( 1, 10 ) as $size ) {
		$parts  = array();
		$counts = array();
		foreach ( range( 1, (int) ceil( 9 / $size ) ) as $number ) {
			$part     = $run(
				array(
					'per_page'    => $size,
					'page'        => $number,
					'count_total' => $counting,
				)
			);
			$parts    = array_merge( $parts, $part[0] );
			$counts[] = $part[1];
			if ( 'count_query' === $counting ) {
				tmp_equals( $size * $number <= 5, ! tmp_has( $part[2], 'CASE' ), "page $number of $size each: reads the index while no hidden member is on it" );
			}
		}
		tmp_equals( $whole[0], $parts, "$counting, pages of $size: together the whole list" );
		tmp_equals( array( 9 ), array_values( array_unique( $counts ) ), "$counting, pages of $size: the total" );
	}
}
$rest = tmp_rest(
	$other,
	'GET',
	'members',
	array(
		'type'     => 'active',
		'search'   => 'pagemp',
		'per_page' => 3,
		'page'     => 2,
	)
);
tmp_equals( array_slice( $whole[0], 3, 3 ), array_map( 'intval', wp_list_pluck( $rest[1], 'id' ) ), 'REST: the page with both kinds' );
tmp_equals( array( 9, 3 ), array( (int) $rest[2]['X-WP-Total'], (int) $rest[2]['X-WP-TotalPages'] ), 'REST: total and pages' );
communitykit_member_privacy_set( $crowd[0], 'listed', 'no' );
$part = $run(
	array(
		'per_page' => 4,
		'page'     => 1,
	)
);
tmp_equals( 8, $part[1], 'a member who is not listed is not counted' );
tmp_equals( array_slice( array_values( array_diff( $whole[0], array( $crowd[0] ) ) ), 0, 4 ), $part[0], 'and the next one takes the place' );
friends_add_friend( $crowd[0], $other, true );
tmp_as( $other );
$part = $run(
	array(
		'per_page' => 4,
		'page'     => 1,
	)
);
tmp_equals( array( 9, $crowd[0] ), array( $part[1], $part[0][0] ), 'until they are friends' );
foreach ( $crowd as $person ) {
	communitykit_member_privacy_set( $person, 'active', 'yes' );
	communitykit_member_privacy_set( $person, 'listed', 'yes' );
}
$part = $run(
	array(
		'per_page' => 4,
		'page'     => 1,
	)
);
tmp_equals( $base[2], $part[2], 'all open again: BuddyPress\'s query again' );
// BuddyPress does not say which of the four with the same date comes fourth.
tmp_equals( array( 9, 4, array_slice( $crowd, 0, 3 ) ), array( $part[1], count( $part[0] ), array_slice( $part[0], 0, 3 ) ), 'all open again: the total, and the first three by their last activity' );
tmp_assert( in_array( $part[0][3], array_slice( $crowd, 3, 4 ), true ), 'all open again: then one of those with the same date' );

/*
 * Friends off: an answer that needs friends lets nobody in, and counts again
 * when they are back.
 */
tmp_answers( $ann, array( 'profile' => 'friends', 'messages' => 'friends' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
unset( buddypress()->active_components['friends'] );
tmp_assert( ! bp_is_active( 'friends' ), 'friends are off for this part' );
tmp_assert( ! communitykit_member_can_open_profile( $ann, $bob ) && ! communitykit_member_can_be_messaged( $ann, $bob ) && communitykit_member_can_open_profile( $ann, $ann ), 'friends off: the safest meaning' );
$asked = communitykit_member_privacy_asked( $ann );
tmp_assert( ! isset( $asked['requests'] ) && ! isset( $asked['messages']['options']['friends'] ) && 'nobody' === $asked['messages']['answer'], 'friends off: no question about requests, no answer "My friends"' );
tmp_equals( 'Only me', $asked['profile']['options']['friends'], 'friends off: the closed profile says what it comes down to' );
tmp_as( $bob );
tmp_equals( array( $bob ), array_map( 'intval', array_keys( ( new BP_User_Query( array( 'type' => 'online', 'include' => array( $ann, $bob ) ) ) )->results ) ), 'friends off: lists agree' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
buddypress()->active_components['friends'] = '1';
tmp_assert( communitykit_member_can_open_profile( $ann, $bob ), 'friends back: the answer counts as given' );

/*
 * The page: who may open and save it.
 */
tmp_answers( $ann );
tmp_as( $ann );
$screen = communitykit_member_privacy_url( $ann );
$got    = tmp_http( $ann, $screen );
tmp_assert( 200 === $got[0] && 5 === preg_match_all( '/name="communitykit_member_privacy\[/', $got[1] ), 'the member has the page with five questions' );
tmp_assert( tmp_has( $got[1], 'wp-admin-bar-my-account-settings-privacy' ), 'and Privacy in the admin bar' );
$save = static function ( $viewer, $fields, $nonce = 'communitykit_member_privacy' ) use ( $screen ) {
	tmp_as( $viewer );
	$result = tmp_http( $viewer, $screen, array( 'communitykit_member_privacy' => $fields, 'communitykit_member_privacy_save' => '1', '_wpnonce' => wp_create_nonce( $nonce ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	wp_cache_flush();

	return $result;
};
$all  = array(
	'profile'  => 'friends',
	'requests' => 'fof',
	'messages' => 'nobody',
);
$save( $other, $all );
tmp_equals( 'all', communitykit_member_privacy_stored( $ann, 'profile' ), 'another member cannot save it' );
$save( $ann, $all, 'something-else' );
tmp_equals( 'all', communitykit_member_privacy_stored( $ann, 'profile' ), 'nor without the nonce' );
$result = $save( $ann, $all );
tmp_equals( 302, $result[0], 'saving goes back to the page' );
tmp_equals(
	array( 'friends', 'fof', 'nobody', 'no', 'no' ),
	array_map(
		static function ( $question ) use ( $ann ) {
			return communitykit_member_privacy_stored( $ann, $question );
		},
		array_keys( $rules )
	),
	'and stores all five'
);
$save( $ann, array( 'profile' => 'nonsense', 'listed' => 'yes', 'active' => 'yes' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
tmp_equals( 'friends', communitykit_member_privacy_stored( $ann, 'profile' ), 'an answer that does not exist changes nothing' );
tmp_equals( '', get_user_meta( $ann, COMMUNITYKIT_MEMBER_PRIVACY_META . 'listed', true ), 'an open answer is not stored' );
$save( $mod, array( 'profile' => 'loggedin', 'listed' => 'yes', 'active' => 'yes' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
tmp_equals( 'loggedin', communitykit_member_privacy_stored( $ann, 'profile' ), 'a site admin can save it for a member' );
tmp_settings( array( 'member_privacy_listed' => false ) );
$got = tmp_http( $ann, $screen );
tmp_assert( ! tmp_has( $got[1], 'communitykit_member_privacy[listed]' ) && tmp_has( $got[1], 'communitykit_member_privacy[active]' ), 'a question the site does not ask is not on the page' );
tmp_settings();

/*
 * Personal data, and the member deleted.
 */
$export = communitykit_member_privacy_export( get_userdata( $ann )->user_email );
tmp_equals( array( 'Logged-in members', 'Friends of my friends', 'Nobody' ), wp_list_pluck( $export['data'][0]['data'], 'value' ), 'the export has the answers in words' );
tmp_equals( array(), communitykit_member_privacy_export( 'nobody@example.invalid' )['data'], 'and nothing for an unknown address' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $ann );
global $wpdb;
tmp_equals( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id = %d", $ann ) ), 'the answers go with the member' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test.

tmp_restore();

// Read through $GLOBALS: tmp_assert() fills the list.
$tmp_failed = (array) $GLOBALS['tmp_failures'];
if ( $tmp_failed ) {
	WP_CLI::error( sprintf( 'Member Privacy: %d of %d assertions failed.', count( $tmp_failed ), count( $tmp_failed ) + $tmp_passes ) );
}
WP_CLI::success( sprintf( 'Member Privacy: all %d assertions passed.', $tmp_passes ) );
