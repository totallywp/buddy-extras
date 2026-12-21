<?php
/**
 * Integration test: every other module keeps to who may see a post (Post
 * Audience, docs/features/audience.md; package C of the leak plan). One set
 * of posts, one of each level and two in a public group, walked through the
 * Wall and the News Feed, Bookmarks, Pinned Posts, Polls, Trending, Sharing,
 * Hashtags, Moderation and Following, for a visitor, the author, a friend,
 * another member, a group member and a moderator; then a post made smaller
 * and bigger again. The expected answers are written out, not taken from
 * the code.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride, WordPress.DB.DirectDatabaseQuery -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $tam_failures, $tam_passes, $tam_created, $tam_settings, $tam_state, $tam_exempt;

$tam_failures = array();
$tam_passes   = 0;
$tam_exempt   = false;
$tam_created  = array(
	'users'      => array(),
	'activities' => array(),
	'groups'     => array(),
);
$tam_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, null );
$tam_state    = get_option( BUDDY_EXTRAS_AUDIENCE_OPTION, null );

if ( ! function_exists( 'buddy_extras_activity_audience_sql' ) || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity, groups and friends components.' );
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function tam_assert( $condition, $message ) {
	global $tam_failures, $tam_passes;
	if ( $condition ) {
		++$tam_passes;
	} else {
		$tam_failures[] = $message;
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
function tam_equals( $expected, $actual, $message ) {
	tam_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name (one word).
 * @return int
 */
function tam_user( $name ) {
	global $tam_created;
	$login = 'bxaudm' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	bp_update_user_last_activity( $id );
	$tam_created['users'][] = (int) $id;

	return (int) $id;
}

/**
 * Acts as a member, and shows a profile.
 *
 * @param int $user_id   Member, 0 for a visitor.
 * @param int $displayed Profile shown, 0 for none.
 */
function tam_as( $user_id, $displayed = 0 ) {
	wp_set_current_user( $user_id );
	tam_bp_user( 'loggedin_user', $user_id );
	$GLOBALS['tam_shown'] = $displayed;
}

/**
 * Tells BuddyPress who is logged in.
 *
 * @param string $which   loggedin_user.
 * @param int    $user_id Member, 0 for nobody.
 */
function tam_bp_user( $which, $user_id ) {
	$bp               = buddypress();
	$bp->{$which}->id = $user_id;
}

/**
 * Makes a post by code.
 *
 * @param int    $author Author.
 * @param string $text   Text.
 * @param int    $group  Group, 0 for the profile.
 * @return int
 */
function tam_post( $author, $text, $group = 0 ) {
	global $tam_created;
	$args = array(
		'user_id'   => $author,
		'content'   => $text,
		'component' => $group ? 'groups' : 'activity',
		'type'      => 'activity_update',
	);
	if ( $group ) {
		$args['item_id'] = $group;
	}
	$id                          = (int) bp_activity_add( $args );
	$tam_created['activities'][] = $id;

	return $id;
}

/**
 * Sets a level as code does (no rules).
 *
 * @param int    $id    Post.
 * @param string $level Level.
 */
function tam_level( $id, $level ) {
	$done = buddy_extras_change_activity_audience( $id, $level, array( 'force' => true ) );
	tam_assert( true === $done, 'set #' . $id . ' to ' . $level );
}

/**
 * The names of the posts of ours among ids, sorted.
 *
 * @param mixed              $ids   Ids (array or comma list).
 * @param array<string, int> $posts Name => id.
 * @return string[]
 */
function tam_names( $ids, $posts ) {
	$ids   = is_array( $ids ) ? array_map( 'intval', $ids ) : wp_parse_id_list( (string) $ids );
	$names = array_keys( array_intersect( $posts, $ids ) );
	sort( $names );

	return $names;
}

/**
 * The ids of a loop, as the current viewer.
 *
 * @param array<string, mixed> $args bp_has_activities() arguments.
 * @return int[]
 */
function tam_loop( $args ) {
	global $activities_template;
	$ids = array();
	if ( bp_has_activities( array_merge( array( 'per_page' => 500 ), $args ) ) ) {
		$ids = array_map( 'intval', wp_list_pluck( $activities_template->activities, 'id' ) );
	}

	return $ids;
}

/**
 * Changes settings (merged).
 *
 * @param array<string, mixed> $values Values.
 */
function tam_settings( $values ) {
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( (array) get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ), $values ) );
}

/**
 * Deletes what the test made and puts the options back.
 */
function tam_restore() {
	global $tam_created, $tam_settings, $tam_state, $tam_exempt;
	$tam_exempt = true;
	tam_as( 0 );
	foreach ( $tam_created['activities'] as $id ) {
		if ( $id ) {
			bp_activity_delete( array( 'id' => $id ) );
		}
	}
	foreach ( $tam_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tam_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	$tam_created = array(
		'users'      => array(),
		'activities' => array(),
		'groups'     => array(),
	);
	if ( null === $tam_settings ) {
		delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	} else {
		update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tam_settings );
	}
	if ( null !== $tam_state ) {
		update_option( BUDDY_EXTRAS_AUDIENCE_OPTION, $tam_state );
		if ( class_exists( 'Buddy_Extras_Activity_Audience_Column' ) ) {
			Buddy_Extras_Activity_Audience_Column::refresh_limited();
		}
	}
	delete_transient( 'buddy_extras_trending' );
}
register_shutdown_function( 'tam_restore' );

$_SERVER['HTTP_HOST']  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$GLOBALS['tam_shown']  = 0;
$GLOBALS['tam_action'] = '';
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
add_filter(
	'bp_displayed_user_id',
	static function () {
		return (int) $GLOBALS['tam_shown'];
	}
);
add_filter(
	'bp_current_action',
	static function ( $action ) {
		return '' === $GLOBALS['tam_action'] ? $action : $GLOBALS['tam_action'];
	}
);
// WP-CLI is exempt from the list rule: the test asks as a page would.
add_filter(
	'buddy_extras_audience_list_exempt',
	static function ( $exempt ) {
		global $tam_exempt;
		return null === $tam_exempt ? $exempt : $tam_exempt;
	}
);

try {
	// Polls, Trending, Sharing, Hashtags and Moderation are checked when Buddy Extras Pro is active.
	$pro    = class_exists( 'Buddy_Extras_Pro' ) && Buddy_Extras_Pro::is_supported();
	$module = buddy_extras_get_module( 'audience' );
	if ( 'ok' !== buddy_extras_activity_audience_state( 'column' ) ) {
		tam_equals( 'exists', Buddy_Extras_Activity_Audience_Column::install(), 'the column is there' );
	}

	/*
	 * -----------------------------------------------------------------------
	 * With no audience counting, the modules' queries are what they were.
	 * -----------------------------------------------------------------------
	 */
	if ( ! buddy_extras_activity_audience_enforced() ) {
		global $wpdb;
		$queries = array();
		$catch   = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $catch );
		if ( function_exists( 'buddy_extras_hashtags_suggest' ) && function_exists( 'buddy_extras_hashtags_table' ) ) {
			buddy_extras_hashtags_suggest( 1, 'bxaudmnothing' );
		}
		remove_filter( 'query', $catch );
		$sql = implode( "\n", $queries );
		tam_assert( false === strpos( $sql, 'privacy' ) && false === strpos( $sql, 'bcx_' ), 'off: the hashtag suggestions ask nothing of audiences' );
	} else {
		WP_CLI::log( 'Audiences count on this site already: the "off" checks are skipped.' );
	}

	tam_settings(
		array(
			'audience'             => true,
			'audience_default'     => 'public',
			'privacy'              => false,
			'photos'               => false,
			'bookmarks'            => true,
			'pinned_posts'         => true,
			'pinned_posts_site'    => true,
			'pinned_posts_profile' => true,
			'polls'                => true,
			'trending'             => true,
			'trending_min_score'   => 1,
			'trending_window'      => '7d',
			'sharing'              => true,
			'hashtags'             => true,
		)
	);
	call_user_func( $module['load'], true );
	foreach ( array_merge( array( 'bookmarks', 'pinned_posts' ), $pro ? array( 'polls', 'trending', 'sharing', 'hashtags' ) : array() ) as $id ) {
		$other = buddy_extras_get_module( $id );
		if ( is_array( $other ) && ! empty( $other['load'] ) ) {
			call_user_func( $other['load'], true );
		}
	}
	if ( function_exists( 'buddy_extras_hashtags_maybe_install' ) ) {
		buddy_extras_hashtags_maybe_install();
	}
	tam_equals( true, buddy_extras_activity_audience_enforced(), 'audiences count' );

	/*
	 * -----------------------------------------------------------------------
	 * People, a public group and the posts.
	 * -----------------------------------------------------------------------
	 */
	$author = tam_user( 'Ann' );
	$friend = tam_user( 'Bea' );
	$other  = tam_user( 'Dan' );
	$member = tam_user( 'Eli' );
	$mod    = tam_user( 'Gus' );
	( new WP_User( $mod ) )->add_cap( 'bp_moderate' );
	clean_user_cache( $mod );
	friends_add_friend( $author, $friend, true );

	$group                   = (int) groups_create_group(
		array(
			'creator_id' => $author,
			'name'       => 'Audience modules',
			'slug'       => 'bxaudm-' . wp_generate_password( 6, false, false ),
			'status'     => 'public',
		)
	);
	$tam_created['groups'][] = $group;
	groups_join_group( $group, $member );

	$tag   = 'bxaudm' . strtolower( wp_generate_password( 5, false, false ) );
	$posts = array();
	foreach ( array( 'public', 'loggedin', 'friends', 'onlyme' ) as $level ) {
		$posts[ $level ] = tam_post( $author, 'Audience ' . $level . ' #' . $tag );
		if ( 'public' !== $level ) {
			tam_level( $posts[ $level ], $level );
		}
	}
	$posts['group']     = tam_post( $author, 'Group for everyone #' . $tag, $group );
	$posts['grouponly'] = tam_post( $author, 'Group members only #' . $tag, $group );
	tam_level( $posts['grouponly'], 'grouponly' );

	$viewers = array(
		'visitor' => 0,
		'author'  => $author,
		'friend'  => $friend,
		'other'   => $other,
		'member'  => $member,
		'mod'     => $mod,
	);
	// Who sees which, written out.
	$all  = array( 'friends', 'group', 'grouponly', 'loggedin', 'onlyme', 'public' );
	$sees = array(
		'visitor' => array( 'group', 'public' ),
		'author'  => $all,
		'friend'  => array( 'friends', 'group', 'loggedin', 'public' ),
		'other'   => array( 'group', 'loggedin', 'public' ),
		'member'  => array( 'group', 'grouponly', 'loggedin', 'public' ),
		'mod'     => $all,
	);

	/*
	 * -----------------------------------------------------------------------
	 * The Wall: the author's profile, every viewer; the News Feed.
	 * -----------------------------------------------------------------------
	 */
	$wall = function_exists( 'buddy_extras_wall' ) ? buddy_extras_wall() : null;
	if ( $wall ) {
		foreach ( $viewers as $who => $viewer ) {
			tam_as( $viewer, $author );
			tam_equals( $sees[ $who ], tam_names( (string) $wall->get_wall_activities( 1 ), $posts ), 'Wall of the author, ' . $who . ': the ids' );
			tam_equals( $sees[ $who ], tam_names( tam_loop( array( 'include' => (string) $wall->get_wall_activities( 1 ) ) ), $posts ), 'Wall of the author, ' . $who . ': the page' );
		}

		// Filtered by type (the query that can hold replies).
		Buddy_Extras_Wall::$ajax_qs = 'action=activity_update';
		tam_as( $other, $author );
		tam_equals( $sees['other'], tam_names( (string) $wall->get_wall_activities( 1 ), $posts ), 'Wall filtered by type, other: the ids' );
		Buddy_Extras_Wall::$ajax_qs = '';

		// News Feeds: the friend's own (friends' posts; group posts of
		// the friends), the group member's own (the group), and the
		// friend's looked at by another member.
		tam_as( $friend, $friend );
		$feed = (string) $wall->get_feed_activities( 1 );
		tam_equals( array( 'friends', 'group', 'loggedin', 'public' ), tam_names( $feed, $posts ), 'News Feed of the friend, by the friend: the ids' );
		tam_equals( array( 'friends', 'group', 'loggedin', 'public' ), tam_names( tam_loop( array( 'include' => $feed ) ), $posts ), 'News Feed of the friend, by the friend: the page' );
		tam_as( $member, $member );
		$feed = (string) $wall->get_feed_activities( 1 );
		tam_equals( array( 'group', 'grouponly' ), tam_names( $feed, $posts ), 'News Feed of the group member, own: the ids' );
		tam_equals(
			array( 'group', 'grouponly' ),
			tam_names(
				tam_loop(
					array(
						'include'     => $feed,
						'show_hidden' => true,
					)
				),
				$posts
			),
			'News Feed of the group member, own: the page'
		);
		tam_as( $other, $friend );
		tam_equals( array( 'group', 'loggedin', 'public' ), tam_names( (string) $wall->get_feed_activities( 1 ), $posts ), 'News Feed of the friend, looked at by another member' );
		tam_as( 0, $friend );
		tam_equals( array( 'group', 'public' ), tam_names( (string) $wall->get_feed_activities( 1 ), $posts ), 'News Feed of the friend, looked at by a visitor' );
	} else {
		WP_CLI::log( 'The Wall is off on this site: its checks are skipped.' );
	}

	/*
	 * -----------------------------------------------------------------------
	 * Bookmarks, Polls, Sharing, Moderation: per viewer and post.
	 * -----------------------------------------------------------------------
	 */
	foreach ( $viewers as $who => $viewer ) {
		tam_as( $viewer );
		$saveable = array();
		$polls    = array();
		$report   = array();
		foreach ( $posts as $name => $id ) {
			$activity = new BP_Activity_Activity( $id );
			if ( $viewer && buddy_extras_bookmarks_can_save( $activity, $viewer ) ) {
				$saveable[] = $name;
			}
			if ( $pro && buddy_extras_polls_user_can_see( $activity, $viewer ) ) {
				$polls[] = $name;
			}
			if ( $viewer && function_exists( 'buddy_extras_reportable_call' ) && buddy_extras_reportable_call( 'activity', 'can_see', $activity, $viewer ) ) {
				$report[] = $name;
			}
		}
		sort( $saveable );
		sort( $polls );
		sort( $report );
		tam_equals( $viewer ? $sees[ $who ] : array(), $saveable, 'Bookmarks: what ' . $who . ' may save' );
		tam_equals( $pro ? $sees[ $who ] : array(), $polls, 'Polls: whose results and votes ' . $who . ' gets' );
		if ( $viewer && function_exists( 'buddy_extras_reportable_call' ) ) {
			tam_equals( $sees[ $who ], $report, 'Moderation: what ' . $who . ' may report (and so read the excerpt of)' );
		}
	}

	$share = new WP_Error( 'none' );
	if ( $pro ) {
		$shareable = array();
		foreach ( $posts as $name => $id ) {
			if ( buddy_extras_sharing_is_public( new BP_Activity_Activity( $id ) ) ) {
				$shareable[] = $name;
			}
		}
		sort( $shareable );
		tam_equals( array( 'group', 'public' ), $shareable, 'Sharing: only posts for everyone can be shared' );
		tam_equals( 'private', buddy_extras_sharing_cannot_share( $friend, $posts['friends'] ), 'Sharing: a friend can not share a post for friends' );
		$share                       = buddy_extras_sharing_share( $friend, $posts['public'], 'Look' );
		$tam_created['activities'][] = is_wp_error( $share ) ? 0 : (int) $share;
		tam_assert( ! is_wp_error( $share ), 'Sharing: a post for everyone is shared' );
		if ( ! is_wp_error( $share ) ) {
			tam_equals( 'public', buddy_extras_get_activity_audience( $share ), 'Sharing: the share is for everyone' );
			tam_equals( 0, (int) ( new BP_Activity_Activity( $share ) )->hide_sitewide, 'Sharing: and in the streams' );
		}
	}

	/*
	 * -----------------------------------------------------------------------
	 * Hashtags: the suggestions count only what the viewer may see.
	 * -----------------------------------------------------------------------
	 */
	if ( function_exists( 'buddy_extras_hashtags_suggest' ) ) {
		foreach ( $viewers as $who => $viewer ) {
			$found = array_column( buddy_extras_hashtags_suggest( $viewer, $tag ), 'posts', 'tag' );
			tam_equals( count( $sees[ $who ] ), isset( $found[ $tag ] ) ? (int) $found[ $tag ] : 0, 'Hashtags: the count suggested to ' . $who );
		}
		// A reply carrying the only use of a tag, under a post for friends.
		$only  = $tag . 'r';
		$reply = (int) bp_activity_new_comment(
			array(
				'activity_id' => $posts['friends'],
				'parent_id'   => $posts['friends'],
				'user_id'     => $author,
				'content'     => 'Reply #' . $only,
			)
		);
		buddy_extras_hashtags_index_activity( new BP_Activity_Activity( $reply ) );
		tam_equals( array( $only => 1 ), array_column( buddy_extras_hashtags_suggest( $friend, $only ), 'posts', 'tag' ), 'Hashtags: a tag in a reply is suggested to who may see its post' );
		tam_equals( array(), array_column( buddy_extras_hashtags_suggest( $other, $only ), 'posts', 'tag' ), 'Hashtags: and not to anybody else' );
	}

	/*
	 * -----------------------------------------------------------------------
	 * Pinned Posts.
	 * -----------------------------------------------------------------------
	 */
	tam_as( $mod );
	$pin = array();
	foreach ( $posts as $name => $id ) {
		if ( buddy_extras_pinned_posts_can_pin( new BP_Activity_Activity( $id ), $mod, 'site' ) ) {
			$pin[] = $name;
		}
	}
	sort( $pin );
	tam_equals( array( 'group', 'public' ), $pin, 'Pinned Posts: only posts for everyone go to the site stream' );
	tam_equals( true, buddy_extras_pinned_posts_can_pin( new BP_Activity_Activity( $posts['friends'] ), $author, 'profile' ), 'Pinned Posts: the author may pin a post for friends to their profile' );
	tam_equals( true, buddy_extras_pinned_posts_set( $author, $posts['friends'], 'profile', true ), 'and does' );
	foreach ( $viewers as $who => $viewer ) {
		tam_as( $viewer, $author );
		buddy_extras_pinned_posts_current(
			array(
				'context' => 'profile',
				'ids'     => array( $posts['friends'] ),
			)
		);
		$template = (object) array(
			'activities'     => array(),
			'activity_count' => 0,
			'pag_page'       => 1,
		);
		buddy_extras_pinned_posts_prepend( false, $template, array() );
		tam_equals( in_array( 'friends', $sees[ $who ], true ) ? array( 'friends' ) : array(), tam_names( wp_list_pluck( $template->activities, 'id' ), $posts ), 'Pinned Posts: the profile pin for friends, shown to ' . $who );
	}
	tam_equals( true, buddy_extras_pinned_posts_set( $mod, $posts['public'], 'site', true ), 'Pinned Posts: a post for everyone pinned to the site' );
	tam_level( $posts['public'], 'loggedin' );
	tam_equals( false, buddy_extras_pinned_posts_is_pinned( $posts['public'], 'site' ), 'Pinned Posts: made smaller, it leaves the site stream' );
	tam_equals( false, buddy_extras_pinned_posts_set( $mod, $posts['public'], 'site', true ) === true, 'Pinned Posts: and can not be pinned there again' );
	tam_level( $posts['public'], 'public' );
	tam_equals( true, buddy_extras_pinned_posts_can_pin( new BP_Activity_Activity( $posts['public'] ), $mod, 'site' ), 'Pinned Posts: for everyone again, it can' );

	/*
	 * -----------------------------------------------------------------------
	 * Trending: ranks only posts for everyone, forgets on a change, and
	 * the block never prints a limited post.
	 * -----------------------------------------------------------------------
	 */
	if ( $pro ) {
		foreach ( $posts as $id ) {
			foreach ( array( $friend, $member ) as $liker ) {
				buddy_extras_content_relation_set( $liker, 'activity', $id, 'like' );
			}
		}
		$ranked = tam_names( wp_list_pluck( buddy_extras_trending_items( true ), 'id' ), $posts );
		tam_equals( array( 'group', 'public' ), $ranked, 'Trending: ranks only posts for everyone' );
		tam_level( $posts['public'], 'friends' );
		tam_equals( false, get_transient( 'buddy_extras_trending' ), 'Trending: a change of audience drops the kept ranking' );
		tam_equals( array( 'group' ), tam_names( wp_list_pluck( buddy_extras_trending_items(), 'id' ), $posts ), 'Trending: and the post is no longer ranked' );
		// A ranking kept from before (another process, an object cache).
		set_transient(
			'buddy_extras_trending',
			array(
				'key'   => md5( (string) wp_json_encode( buddy_extras_trending_args() ) ),
				'items' => array(
					array(
						'id'       => $posts['public'],
						'user_id'  => $author,
						'score'    => 9,
						'likes'    => 2,
						'comments' => 0,
						'date'     => gmdate( 'Y-m-d H:i:s' ),
					),
				),
			),
			600
		);
		tam_as( $friend );
		if ( function_exists( 'buddy_extras_trending_render_block' ) ) {
			$block = buddy_extras_trending_render_block( array( 'count' => 5 ) );
			tam_assert( false === strpos( $block, 'Audience public' ), 'Trending: the block never prints a limited post, also not to a friend' );
		}
		tam_level( $posts['public'], 'public' );
	}

	/*
	 * -----------------------------------------------------------------------
	 * Bookmarks: a saved post closed later is kept but not shown; opened, it
	 * is back. Sharing: a share's card after the original was limited.
	 * -----------------------------------------------------------------------
	 */
	tam_as( $friend );
	tam_equals( true, buddy_extras_bookmarks_set( $friend, $posts['friends'], true ), 'Bookmarks: the friend saves a post for friends' );
	tam_assert( is_wp_error( buddy_extras_bookmarks_set( $other, $posts['friends'], true ) ), 'Bookmarks: another member can not, by its id' );
	tam_equals( array( 'friends' ), tam_names( buddy_extras_bookmarks_visible_ids( $friend ), $posts ), 'Bookmarks: in the friend\'s list' );
	tam_level( $posts['friends'], 'onlyme' );
	tam_equals( array(), tam_names( buddy_extras_bookmarks_visible_ids( $friend ), $posts ), 'Bookmarks: closed, it is not shown or counted' );
	tam_equals( true, buddy_extras_bookmarks_has( $friend, $posts['friends'] ), 'Bookmarks: but kept' );
	tam_level( $posts['friends'], 'friends' );
	tam_equals( array( 'friends' ), tam_names( buddy_extras_bookmarks_visible_ids( $friend ), $posts ), 'Bookmarks: open again, it is back' );

	if ( ! is_wp_error( $share ) ) {
		tam_level( $posts['public'], 'friends' );
		$original = new BP_Activity_Activity( $posts['public'] );
		foreach ( $viewers as $who => $viewer ) {
			if ( 'mod' === $who || 'author' === $who ) {
				continue;
			}
			tam_equals( false, buddy_extras_sharing_original_visible( $original, $viewer ), 'Sharing: limited later, the share\'s card shows nothing to ' . $who );
		}
		tam_level( $posts['public'], 'public' );
		tam_equals( true, buddy_extras_sharing_original_visible( new BP_Activity_Activity( $posts['public'] ), $other ), 'Sharing: for everyone again, the card shows it' );
	}

	/*
	 * -----------------------------------------------------------------------
	 * Following: the stream of the members one follows.
	 * -----------------------------------------------------------------------
	 */
	if ( function_exists( 'buddy_extras_following_follow' ) ) {
		WP_CLI::log( 'Following is checked in test-following.php.' );
	}
	foreach ( array( 'friend', 'other' ) as $who ) {
		tam_as( $viewers[ $who ] );
		$found = tam_names(
			tam_loop(
				array(
					'filter' => array( 'user_id' => $author ),
				)
			),
			$posts
		);
		tam_equals( $sees[ $who ], $found, 'A stream by the author (Following and Feed scopes go through the same list rule), ' . $who );
	}
} catch ( Throwable $e ) {
	tam_assert( false, 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

tam_restore();

$tam_failed = count( (array) $GLOBALS['tam_failures'] );
if ( $tam_failed > 0 ) {
	WP_CLI::error( sprintf( 'Audience in the modules: %d failed, %d passed.', $tam_failed, $tam_passes ) );
}
WP_CLI::success( sprintf( 'Audience in the modules: all %d checks passed.', $tam_passes ) );
