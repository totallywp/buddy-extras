<?php
/**
 * Integration test for Activity Feed (roadmap ACT-02, ACT-03, ACT-04): the
 * registration, the module and each part off, the personal feed's
 * contents for members with different friends, follows and groups
 * (private and hidden groups, mentions, blocked and muted members), the
 * Top order's window and ranking on seeded data, the tabs in both packs,
 * the member's preference, its personal data, and a deleted member.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress (activity, friends, groups) are active. It creates
 * its own members, groups and posts and removes them at the end (also
 * after a fatal error); the settings are restored.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $t_backup, $t_created, $t_restored;

$t_failures = array();
$t_passes   = 0;
$t_created  = array(
	'users'      => array(),
	'groups'     => array(),
	'activities' => array(),
);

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
 * Creates a member.
 *
 * @param string $name Login suffix.
 * @return int
 */
function tfeed_user( $name ) {
	global $t_created;
	$login = 'bcx-feed-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Feedtest',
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
 * Sets settings (on top of the backup).
 *
 * @param array $changes Key => value.
 */
function tfeed_settings( $changes = array() ) {
	global $t_backup;
	$settings = is_array( $t_backup['settings'] ) ? $t_backup['settings'] : array();
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( $settings, array( 'feed' => true ), $changes ) );
}

/**
 * A post, optionally in a group, optionally back-dated.
 *
 * @param int    $user_id  Author.
 * @param string $text     Text.
 * @param int    $group_id Group, 0 for none.
 * @param int    $age      Seconds ago.
 * @return int
 */
function tfeed_post( $user_id, $text, $group_id = 0, $age = 0 ) {
	global $t_created;
	$group                     = $group_id ? groups_get_group( $group_id ) : null;
	$id                        = (int) bp_activity_add(
		array(
			'user_id'       => $user_id,
			'content'       => $text,
			'type'          => 'activity_update',
			'component'     => $group_id ? 'groups' : 'activity',
			'item_id'       => $group_id,
			'recorded_time' => gmdate( 'Y-m-d H:i:s', time() - $age ),
			// As groups_post_update(): posts of private and hidden groups are hidden site-wide.
			'hide_sitewide' => $group && 'public' !== $group->status,
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * The activity ids of a member's feed, as that member sees it.
 *
 * @param int    $user_id Member.
 * @param string $scope   Scope.
 * @return int[]
 */
function tfeed_stream( $user_id, $scope = 'buddy_extras_feed' ) {
	wp_set_current_user( $user_id );
	if ( function_exists( 'buddy_extras_visibility_flush_members' ) ) {
		buddy_extras_visibility_flush_members();
	}
	$result = bp_activity_get(
		array(
			'scope'    => $scope,
			'filter'   => array( 'user_id' => $user_id ),
			'per_page' => 100,
		)
	);
	return array_map(
		function ( $a ) {
			return (int) $a->id;
		},
		$result['activities']
	);
}

/**
 * Creates a group.
 *
 * @param int    $creator Creator.
 * @param string $status  Status.
 * @return int
 */
function tfeed_group( $creator, $status ) {
	global $t_created;
	$id                    = (int) groups_create_group(
		array(
			'creator_id' => $creator,
			'name'       => 'Feedtest ' . $status . ' ' . wp_rand(),
			'status'     => $status,
		)
	);
	$t_created['groups'][] = $id;
	return $id;
}

/**
 * Restores everything (also after a fatal error).
 */
function t_restore() {
	global $t_backup, $t_created, $t_restored;
	if ( $t_restored ) {
		return;
	}
	$t_restored = true;
	foreach ( $t_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $t_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $t_created['users'] as $id ) {
		wp_delete_user( $id );
	}
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $t_backup['settings'] );
	wp_set_current_user( 0 );
	remove_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
}

$t_backup = array(
	'settings' => get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ),
);
register_shutdown_function( 't_restore' );
// BuddyPress's logged-in member follows wp_set_current_user() (the scopes ask).
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );

try {
	require_once ABSPATH . 'wp-admin/includes/user.php';

	if ( ! bp_is_active( 'activity' ) || ! bp_is_active( 'friends' ) || ! bp_is_active( 'groups' ) ) {
		WP_CLI::success( 'Activity Feed tests skipped: needs the activity, friends and groups components.' );
		return;
	}

	/*
	 * Registration.
	 */
	$module = buddy_extras_get_module( 'feed' );
	t_assert( is_array( $module ), 'registration: the module is registered' );
	t_equals( false, $module['default'], 'registration: off by default' );
	t_equals( true, $module['experimental'], 'registration: experimental' );
	t_equals( array( 'feed_infinite', 'feed_autoload_limit', 'feed_refresh', 'feed_title_count', 'feed_personal', 'feed_default_tab', 'feed_top' ), array_keys( $module['settings'] ), 'registration: a setting per part' );
	t_equals( array(), $module['options'], 'registration: no option of its own (the preference is user meta)' );
	t_equals( null, $module['tables'], 'registration: no table of its own' );
	t_assert( isset( $module['exporters']['buddy-extras-feed'], $module['erasers']['buddy-extras-feed'] ), 'registration: the preference\'s exporter and eraser' );
	$defaults = buddy_extras_default_settings();
	t_equals( false, $defaults['feed'], 'registration: the switch defaults to off' );
	t_equals( 3, $defaults['feed_autoload_limit'], 'registration: three automatic loads by default' );
	t_equals( false, $defaults['feed_top'], 'registration: Top is off by default' );
	t_equals( false, $defaults['feed_default_tab'], 'registration: All Members stays the first tab by default' );
	t_equals( 20, buddy_extras_sanitize_setting( 'feed_autoload_limit', '99' ), 'settings: the limit is at most 20' );
	t_equals( 3, buddy_extras_sanitize_setting( 'feed_autoload_limit', 'x' ), 'settings: a bad limit is the default' );

	/*
	 * The module off: nothing.
	 */
	$loaded_active = function_exists( 'buddy_extras_feed_setup' );
	tfeed_settings( array( 'feed' => false ) );
	t_equals( false, buddy_extras_is_module_active( 'feed' ), 'off: not active' );
	if ( ! $loaded_active ) {
		t_equals( false, has_filter( 'bp_activity_set_buddy_extras_feed_scope_args' ), 'off: no scope' );
		t_equals( false, has_action( 'bp_before_activity_type_tab_friends', 'buddy_extras_feed_legacy_tabs' ), 'off: no tab' );
		t_equals( false, has_action( 'wp_enqueue_scripts', 'buddy_extras_feed_enqueue' ), 'off: no script' );
		require_once BUDDY_EXTRAS_DIR . 'includes/feed/feed-scope.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/feed/feed-refresh.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/feed/feed-assets.php';
	}

	// The module on, every part on (Following on too, for its part, and
	// Block and Mute, whose blocks and mutes the feed leaves out).
	tfeed_settings(
		array(
			'feed'                => true,
			'feed_infinite'       => true,
			'feed_autoload_limit' => 3,
			'feed_refresh'        => true,
			'feed_title_count'    => true,
			'feed_personal'       => true,
			'feed_default_tab'    => false,
			'feed_top'            => true,
			'following'           => true,
			// Blocks and mutes apply only while Block and Mute is on.
			'privacy'             => true,
		)
	);
	t_equals( true, buddy_extras_is_module_active( 'feed' ), 'on: active' );
	// Block and Mute was off when WordPress loaded: its "off" filter, which
	// empties the block and mute lists, goes as it would on a load with it on.
	remove_filter( 'buddy_extras_visibility_member_relations', 'buddy_extras_privacy_relations_off', 1 );
	if ( function_exists( 'buddy_extras_visibility_flush_members' ) ) {
		buddy_extras_visibility_flush_members();
	}
	if ( ! $loaded_active ) {
		buddy_extras_feed_setup();
	} else {
		// Loaded on with the site's own settings (every module on, say): the
		// scope hooks were added for the parts that were on then, so add them
		// for the parts switched on above (adding a hook twice is a no-op).
		buddy_extras_feed_scope_setup();
	}
	if ( ! function_exists( 'buddy_extras_following_scope_args' ) && buddy_extras_is_module_active( 'following' ) ) {
		require_once BUDDY_EXTRAS_DIR . 'includes/following/following-buttons.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/following/following-profile.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/following/following-activity.php';
		buddy_extras_following_setup();
	}

	/*
	 * Members: Rea reads. Fri is a friend, Fol is followed, Str is a
	 * stranger, Blk a friend Rea blocks, Mut a friend Rea mutes, Out a
	 * friend who blocked Rea.
	 */
	$rea = tfeed_user( 'Rea' );
	$fri = tfeed_user( 'Fri' );
	$fol = tfeed_user( 'Fol' );
	$str = tfeed_user( 'Str' );
	$blk = tfeed_user( 'Blk' );
	$mut = tfeed_user( 'Mut' );
	$out = tfeed_user( 'Out' );
	$new = tfeed_user( 'New' );
	foreach ( array( $fri, $blk, $mut, $out ) as $friend ) {
		friends_add_friend( $rea, $friend, true );
	}
	$following_on = function_exists( 'buddy_extras_following_follow' ) && buddy_extras_is_module_active( 'following' );
	if ( $following_on ) {
		buddy_extras_following_follow( $rea, $fol );
	}

	$public_in     = tfeed_group( $str, 'public' );
	$hidden_in     = tfeed_group( $str, 'hidden' );
	$hidden_out    = tfeed_group( $fri, 'hidden' );
	$private_out   = tfeed_group( $fri, 'private' );
	$public_not_in = tfeed_group( $str, 'public' );
	groups_join_group( $public_in, $rea );
	groups_join_group( $hidden_in, $rea );

	$p = array(
		'friend'            => tfeed_post( $fri, 'Fri public' ),
		'followed'          => tfeed_post( $fol, 'Fol public' ),
		'stranger'          => tfeed_post( $str, 'Str public' ),
		'own'               => tfeed_post( $rea, 'Rea own' ),
		'group_in_public'   => tfeed_post( $str, 'Str in Rea\'s public group', $public_in ),
		'group_in_hidden'   => tfeed_post( $str, 'Str in Rea\'s hidden group', $hidden_in ),
		'friend_hidden_out' => tfeed_post( $fri, 'Fri in a hidden group Rea is not in', $hidden_out ),
		'friend_private'    => tfeed_post( $fri, 'Fri in a private group Rea is not in', $private_out ),
		'group_not_in'      => tfeed_post( $str, 'Str in a public group Rea is not in', $public_not_in ),
		'mention'           => tfeed_post( $str, 'Hello' ),
		'mention_hidden'    => tfeed_post( $fri, 'Psst', $hidden_out ),
		'blocked'           => tfeed_post( $blk, 'Blk public' ),
		'muted'             => tfeed_post( $mut, 'Mut public' ),
		'blocker'           => tfeed_post( $out, 'Out public' ),
	);
	// The mentions as BuddyPress stores them (a link: "@name<").
	global $wpdb;
	$table = bp_core_get_table_prefix() . 'bp_activity';
	foreach ( array( 'mention', 'mention_hidden' ) as $key ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test data.
		$wpdb->update( $table, array( 'content' => 'Hi <a href="#">@' . bp_activity_get_user_mentionname( $rea ) . '</a>' ), array( 'id' => $p[ $key ] ) );
	}
	buddy_extras_member_relation_add( $rea, $blk, 'block' );
	buddy_extras_member_relation_add( $rea, $mut, 'mute' );
	buddy_extras_member_relation_add( $out, $rea, 'block' );

	/*
	 * The personal feed's contents.
	 */
	$feed = tfeed_stream( $rea );
	t_assert( in_array( $p['friend'], $feed, true ), 'feed: a friend\'s post' );
	if ( $following_on ) {
		t_assert( in_array( $p['followed'], $feed, true ), 'feed: a followed member\'s post' );
	}
	t_assert( in_array( $p['own'], $feed, true ), 'feed: the member\'s own post' );
	t_assert( in_array( $p['group_in_public'], $feed, true ), 'feed: a post in the member\'s public group' );
	t_assert( in_array( $p['group_in_hidden'], $feed, true ), 'feed: a post in the member\'s hidden group' );
	t_assert( in_array( $p['mention'], $feed, true ), 'feed: a post that mentions the member' );
	t_assert( ! in_array( $p['stranger'], $feed, true ), 'feed: not a stranger\'s post' );
	t_assert( ! in_array( $p['group_not_in'], $feed, true ), 'feed: not a post in a group the member is not in' );
	t_assert( ! in_array( $p['friend_hidden_out'], $feed, true ), 'feed: not a friend\'s post in a hidden group the member is not in' );
	t_assert( ! in_array( $p['friend_private'], $feed, true ), 'feed: not a friend\'s post in a private group the member is not in' );
	t_assert( ! in_array( $p['mention_hidden'], $feed, true ), 'feed: not a mention in a hidden group the member is not in' );
	t_assert( ! in_array( $p['blocked'], $feed, true ), 'feed: not a member the reader blocked' );
	t_assert( ! in_array( $p['muted'], $feed, true ), 'feed: not a member the reader muted' );
	t_assert( ! in_array( $p['blocker'], $feed, true ), 'feed: not a member who blocked the reader' );
	t_equals( $feed, array_values( array_unique( $feed ) ), 'feed: each post once (a friend\'s post in the member\'s group too)' );

	// Another member, other relations: Fri sees her own hidden group's
	// posts and her friend Rea's own post, not Rea's hidden group.
	$feed_fri = tfeed_stream( $fri );
	t_assert( in_array( $p['friend_hidden_out'], $feed_fri, true ), 'feed: a member\'s own hidden group' );
	t_assert( in_array( $p['own'], $feed_fri, true ), 'feed: a friend\'s post, for the other member' );
	t_assert( ! in_array( $p['group_in_hidden'], $feed_fri, true ), 'feed: not the friend\'s hidden group' );
	t_equals( array(), tfeed_stream( $new ), 'feed: nothing for a member without friends, follows, groups or posts' );

	// The query: one BP_Activity_Query with the indexed columns, no list
	// of activity ids worked out in PHP.
	$sql = '';
	$spy = function ( $query ) use ( &$sql ) {
		$sql = $query;
		return $query;
	};
	add_filter( 'bp_activity_paged_activities_sql', $spy, 99 );
	tfeed_stream( $rea );
	remove_filter( 'bp_activity_paged_activities_sql', $spy, 99 );
	t_assert( false !== strpos( $sql, 'a.user_id IN' ) && false !== strpos( $sql, "a.component = 'groups'" ) && false !== strpos( $sql, 'a.item_id IN' ), 'query: friends and groups by indexed columns' );
	t_assert( false !== strpos( $sql, 'a.user_id NOT IN' ), 'query: hidden members left out in SQL' );
	t_assert( false === strpos( $sql, 'a.id IN' ), 'query: no id list' );

	/*
	 * Top: the last days, ranked by (1 + 2 x replies + likes) x 100 / (1 + days).
	 */
	$top_a = tfeed_post( $new, 'Top A: five days old, ten replies', 0, 5 * DAY_IN_SECONDS + 600 );
	$top_b = tfeed_post( $new, 'Top B: new, nothing', 0, 60 );
	$top_c = tfeed_post( $new, 'Top C: a day old, two likes', 0, DAY_IN_SECONDS + 600 );
	$top_d = tfeed_post( $new, 'Top D: ten days old, many replies', 0, 10 * DAY_IN_SECONDS );
	for ( $i = 0; $i < 10; $i++ ) {
		$t_created['activities'][] = (int) bp_activity_new_comment(
			array(
				'activity_id' => $top_a,
				'content'     => 'Reply ' . $i,
				'user_id'     => $new,
			)
		);
	}
	for ( $i = 0; $i < 20; $i++ ) {
		$t_created['activities'][] = (int) bp_activity_new_comment(
			array(
				'activity_id' => $top_d,
				'content'     => 'Old reply ' . $i,
				'user_id'     => $new,
			)
		);
	}
	bp_activity_update_meta( $top_c, 'favorite_count', 2 );
	// A: 21 x 16 = 336; C: 3 x 50 = 150; B: 1 x 100 = 100; D: outside the 7 days.
	t_equals( array( $top_a, $top_c, $top_b ), tfeed_stream( $new, 'buddy_extras_feed_top' ), 'top: ranked by the score, the last 7 days only' );
	t_equals( array( $top_b, $top_c, $top_a, $top_d ), tfeed_stream( $new ), 'top: My Feed stays newest first' );
	t_equals( 'scope=buddy_extras_feed_top&page=2', buddy_extras_feed_top_querystring( 'scope=buddy_extras_feed_top&offset_lower=123&page=2', 'activity' ), 'top: bp-legacy\'s offset_lower is left out' );
	t_equals( 'scope=all&offset_lower=123', buddy_extras_feed_top_querystring( 'scope=all&offset_lower=123', 'activity' ), 'top: other streams keep offset_lower' );

	/*
	 * New posts on profiles and in the Wall's feeds (feed-refresh.php):
	 * what Heartbeat answers is what reloading the page would add, and
	 * nothing else. The page is set up as BuddyPress sets it up from the
	 * request's referer.
	 */
	$tfeed_page   = array(
		'user'   => 0,
		'action' => '',
	);
	$tfeed_shown  = function () use ( &$tfeed_page ) {
		return $tfeed_page['user'];
	};
	$tfeed_action = function () use ( &$tfeed_page ) {
		return $tfeed_page['action'];
	};
	$tfeed_is     = function ( $is, $component ) {
		return 'activity' === $component;
	};
	// BuddyPress's own copies of both members, too (addresses read them).
	$tfeed_copy   = function ( $which, $member = null ) {
		$bp = buddypress();
		if ( $member ) {
			$bp->{$which} = $member;
		}
		return $bp->{$which};
	};
	$tfeed_member = $tfeed_copy( 'displayed_user' );
	$tfeed_viewer = $tfeed_copy( 'loggedin_user' );
	add_filter( 'bp_displayed_user_id', $tfeed_shown );
	add_filter( 'bp_current_action', $tfeed_action );
	add_filter( 'bp_is_current_component', $tfeed_is, 10, 2 );
	$tfeed_open = function ( $user, $viewer, $action, $access = true ) use ( &$tfeed_page, $tfeed_copy ) {
		$tfeed_page = array(
			'user'   => $user,
			'action' => $action,
		);
		foreach ( array(
			'displayed_user' => $user,
			'loggedin_user'  => $viewer,
		) as $which => $id ) {
			$tfeed_copy(
				$which,
				(object) array(
					'id'       => $id,
					'userdata' => bp_core_get_core_userdata( $id ),
				)
			);
		}
		wp_set_current_user( $viewer );
		if ( function_exists( 'buddy_extras_visibility_flush_members' ) ) {
			buddy_extras_visibility_flush_members();
		}
		buddypress()->members->nav->add_nav(
			array(
				'name'            => $action,
				'slug'            => $action,
				'parent_slug'     => bp_get_activity_slug(),
				'link'            => home_url( '/' ),
				'user_has_access' => $access,
			)
		);
	};
	// Asks as the page's script does; the ids of the posts in the answer.
	$tfeed_ask = function ( $since, $changes = array() ) use ( &$tfeed_page ) {
		$answer = buddy_extras_feed_heartbeat(
			array(),
			array(
				'buddy_extras_feed' => array_merge(
					array(
						'user'   => $tfeed_page['user'],
						'stream' => $tfeed_page['action'],
						'since'  => $since,
						'search' => '',
					),
					$changes
				),
			)
		);
		if ( empty( $answer['buddy_extras_feed'] ) ) {
			return array();
		}
		preg_match_all( '/<li class="[^"]*activity-item[^"]*" id="activity-(\d+)"/', $answer['buddy_extras_feed']['html'], $m );
		$ids = array_map( 'intval', $m[1] );
		t_equals( count( $ids ), $answer['buddy_extras_feed']['count'], 'refresh: the count is the number of posts' );
		sort( $ids );
		return $ids;
	};
	tfeed_settings(
		array(
			'feed_refresh' => true,
			'feed_top'     => true,
			'following'    => true,
			'privacy'      => true,
		)
	);
	if ( ! function_exists( 'buddy_extras_privacy_activity_where' ) ) {
		require_once BUDDY_EXTRAS_DIR . 'includes/privacy/privacy-enforce.php';
	}
	add_filter( 'bp_before_has_activities_parse_args', 'buddy_extras_privacy_display_on' );
	add_filter( 'bp_has_activities', 'buddy_extras_privacy_display_off' );
	add_filter( 'bp_activity_get_where_conditions', 'buddy_extras_privacy_activity_where' );
	add_filter( 'buddy_extras_wall_ids_where', 'buddy_extras_privacy_wall_where', 10, 2 );

	// Posts of a minute from now, so nothing made above counts as new.
	$since = time() + 30;
	$n     = array(
		'fri'         => tfeed_post( $fri, 'New Fri', 0, -60 ),
		'fol'         => tfeed_post( $fol, 'New Fol', 0, -60 ),
		'str'         => tfeed_post( $str, 'New Str', 0, -60 ),
		'own'         => tfeed_post( $rea, 'New own', 0, -60 ),
		'blk'         => tfeed_post( $blk, 'New Blk', 0, -60 ),
		'mut'         => tfeed_post( $mut, 'New Mut', 0, -60 ),
		'out'         => tfeed_post( $out, 'New Out', 0, -60 ),
		'in_public'   => tfeed_post( $str, 'New in the public group', $public_in, -60 ),
		'in_hidden'   => tfeed_post( $str, 'New in the hidden group', $hidden_in, -60 ),
		'out_hidden'  => tfeed_post( $fri, 'New in a hidden group Rea is not in', $hidden_out, -60 ),
		'out_private' => tfeed_post( $fri, 'New in a private group Rea is not in', $private_out, -60 ),
		'mention'     => tfeed_post( $str, 'Hello again', 0, -60 ),
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test data.
	$wpdb->update( $table, array( 'content' => 'Hi <a href="' . esc_url( bp_members_get_user_url( $rea ) ) . '">@' . bp_activity_get_user_mentionname( $rea ) . '</a>' ), array( 'id' => $n['mention'] ) );
	bp_core_reset_incrementor( 'bp_activity' );
	$tfeed_ids = function ( $keys ) use ( $n ) {
		$ids = array_map(
			function ( $key ) use ( $n ) {
				return $n[ $key ];
			},
			$keys
		);
		sort( $ids );
		return $ids;
	};

	// The sub-tabs BuddyPress has (the Wall off).
	$wall_on = has_filter( 'bp_ajax_querystring', 'buddy_extras_wall_qs_filter' );
	remove_filter( 'bp_ajax_querystring', 'buddy_extras_wall_qs_filter', 111 );
	$tfeed_open( $fri, $rea, 'just-me' );
	t_equals( $tfeed_ids( array( 'fri' ) ), $tfeed_ask( $since ), 'refresh: Personal has the member\'s new post, not those in groups the reader is not in' );
	t_equals( array(), $tfeed_ask( $since + 60 ), 'refresh: nothing newer, no answer' );
	t_equals( array(), $tfeed_ask( 0 ), 'refresh: no answer without a time' );
	t_equals( array(), $tfeed_ask( $since, array( 'user' => $str ) ), 'refresh: no answer when the page is another member\'s' );
	t_equals( array(), $tfeed_ask( $since, array( 'stream' => 'friends' ) ), 'refresh: no answer when the page is another stream' );
	t_equals( array(), $tfeed_ask( $since, array( 'search' => 'nothing has this' ) ), 'refresh: the search counts' );
	t_equals( $tfeed_ids( array( 'fri' ) ), $tfeed_ask( $since, array( 'search' => 'New Fri' ) ), 'refresh: a post that matches the search' );
	$tfeed_open( $rea, $rea, 'just-me' );
	t_equals( array(), $tfeed_ask( $since ), 'refresh: the member\'s own new post is not announced to them' );
	$tfeed_open( $rea, $rea, 'friends' );
	t_equals( $tfeed_ids( array( 'fri' ) ), $tfeed_ask( $since ), 'refresh: Friends, without blocked, muted and blocking members and hidden groups' );
	$tfeed_open( $rea, $rea, 'groups' );
	t_equals( $tfeed_ids( array( 'in_public', 'in_hidden' ) ), $tfeed_ask( $since ), 'refresh: Groups, the member\'s own groups, hidden ones too' );
	$tfeed_open( $rea, $fri, 'groups' );
	t_equals( $tfeed_ids( array( 'in_public' ) ), $tfeed_ask( $since ), 'refresh: Groups of another member, without their hidden group' );
	$tfeed_open( $rea, $rea, 'mentions' );
	t_equals( $tfeed_ids( array( 'mention' ) ), $tfeed_ask( $since ), 'refresh: Mentions' );
	if ( $following_on ) {
		$tfeed_open( $rea, $rea, 'following' );
		t_equals( $tfeed_ids( array( 'fol' ) ), $tfeed_ask( $since ), 'refresh: Following' );
	}
	$tfeed_open( $blk, $rea, 'just-me' );
	t_equals( array(), $tfeed_ask( $since ), 'refresh: nothing from a blocked member\'s profile' );
	$tfeed_open( $rea, $rea, 'favorites' );
	t_equals( '', buddy_extras_feed_profile_stream(), 'refresh: Favorites announces nothing' );
	t_equals( array(), $tfeed_ask( $since ), 'refresh: Favorites is not answered' );
	$tfeed_open( $fri, 0, 'just-me' );
	t_equals( array(), $tfeed_ask( $since ), 'refresh: a visitor gets nothing' );
	$tfeed_open( $fri, $rea, 'friends', false );
	t_equals( array(), $tfeed_ask( $since ), 'refresh: a sub-tab the reader may not open is not answered' );
	$tfeed_open( $fri, $rea, 'just-me' );
	tfeed_settings( array( 'feed_refresh' => false ) );
	t_equals( array(), $tfeed_ask( $since ), 'refresh: the setting off, no answer' );
	tfeed_settings(
		array(
			'following' => true,
			'privacy'   => true,
			'feed_top'  => true,
		)
	);

	// One query when there is nothing new.
	$tfeed_open( $fri, $rea, 'just-me' );
	$queries = 0;
	$counter = function ( $query ) use ( &$queries, $table ) {
		if ( preg_match( '/\b' . $table . '\b/', $query ) ) {
			++$queries;
		}
		return $query;
	};
	bp_core_reset_incrementor( 'bp_activity' );
	add_filter( 'query', $counter );
	$tfeed_ask( $since + 61 );
	t_equals( 1, $queries, 'refresh: one activity query when nothing is new' );
	remove_filter( 'query', $counter );

	// The Wall's own lists.
	if ( false !== $wall_on && function_exists( 'buddy_extras_wall' ) && buddy_extras_wall() ) {
		add_filter( 'bp_ajax_querystring', 'buddy_extras_wall_qs_filter', 111 );
		$tfeed_open( $rea, $rea, 'just-me' );
		t_equals( $tfeed_ids( array( 'mention' ) ), $tfeed_ask( $since ), 'refresh: the Wall, a post that mentions the member, not their own' );
		$tfeed_open( $fri, $rea, 'just-me' );
		t_equals( $tfeed_ids( array( 'fri' ) ), $tfeed_ask( $since ), 'refresh: a friend\'s Wall, without their posts in hidden groups' );
		$queries = 0;
		bp_core_reset_incrementor( 'bp_activity' );
		add_filter( 'query', $counter );
		t_equals( array(), $tfeed_ask( $since + 60 ), 'refresh: the Wall, nothing newer' );
		remove_filter( 'query', $counter );
		t_equals( 1, $queries, 'refresh: one activity query on the Wall when nothing is new' );
		t_equals( false, has_filter( 'bp_has_activities', 'buddy_extras_wall_no_activities' ), 'refresh: the Wall\'s "nothing here" does not stay behind' );
		$tfeed_open( $rea, $rea, 'news-feed' );
		$expect = array( 'fri', 'in_public', 'in_hidden' );
		if ( $following_on && has_filter( 'buddy_extras_wall_feed_member_ids', 'buddy_extras_following_wall_feed_ids' ) && buddy_extras_get_setting( 'following_news_feed' ) ) {
			$expect[] = 'fol';
		}
		t_equals( $tfeed_ids( $expect ), $tfeed_ask( $since ), 'refresh: the News Feed, friends and own groups, no blocked or muted member, no hidden group the member is not in' );
		$tfeed_open( $rea, $fri, 'news-feed', false );
		t_equals( array(), $tfeed_ask( $since ), 'refresh: another member\'s News Feed is not answered' );
	}

	// The page: what the script is told, and the entries' dates.
	$tfeed_open( $fri, $rea, 'just-me' );
	$config = buddy_extras_feed_script_config();
	t_equals( true, $config['refresh'], 'refresh: the bar is on for a profile' );
	t_equals( $fri, $config['stream']['user'], 'refresh: the script is told whose profile' );
	t_equals( 'just-me', $config['stream']['name'], 'refresh: and which stream' );
	wp_set_current_user( 0 );
	t_equals( false, buddy_extras_feed_script_config()['refresh'], 'refresh: no bar for a visitor' );

	remove_filter( 'bp_displayed_user_id', $tfeed_shown );
	remove_filter( 'bp_current_action', $tfeed_action );
	remove_filter( 'bp_is_current_component', $tfeed_is, 10 );
	$tfeed_copy( 'displayed_user', $tfeed_member );
	$tfeed_copy( 'loggedin_user', $tfeed_viewer );
	buddypress()->members->nav = new BP_Core_Nav();
	if ( false !== $wall_on ) {
		add_filter( 'bp_ajax_querystring', 'buddy_extras_wall_qs_filter', 111 );
	}
	remove_filter( 'bp_has_activities', 'buddy_extras_wall_no_activities' );

	// Top has no "newer": BuddyPress's own check stays out of it.
	$tfeed_scope = 'buddy_extras_feed_top';
	$tfeed_qs    = function () use ( &$tfeed_scope ) {
		return 'scope=' . $tfeed_scope;
	};
	$bp_check    = array( 'bp_activity_last_recorded' => time() );
	wp_set_current_user( $rea );
	add_filter( 'bp_ajax_querystring', $tfeed_qs, 999 );
	foreach ( array( 'buddy_extras_feed_top' => false, 'trending' => false, 'buddy_extras_feed' => 10, 'all' => 10 ) as $tfeed_scope => $left ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test.
		add_filter( 'heartbeat_received', 'bp_activity_heartbeat_last_recorded', 10, 2 );
		buddy_extras_feed_heartbeat( array(), $bp_check );
		t_equals( $left, has_filter( 'heartbeat_received', 'bp_activity_heartbeat_last_recorded' ), 'refresh: BuddyPress\'s check in the scope ' . $tfeed_scope );
	}
	remove_filter( 'bp_ajax_querystring', $tfeed_qs, 999 );
	add_filter( 'heartbeat_received', 'bp_activity_heartbeat_last_recorded', 10, 2 );
	add_filter( 'heartbeat_nopriv_received', 'bp_activity_heartbeat_last_recorded', 10, 2 );

	/*
	 * The tabs.
	 */
	wp_set_current_user( $rea );
	$items = buddy_extras_feed_nouveau_tabs( array() );
	t_equals( array( 'buddy_extras_feed', 'buddy_extras_feed_top' ), array_keys( $items ), 'tabs: Nouveau, My Feed and Top' );
	t_equals( 'My Feed', $items['buddy_extras_feed']['text'], 'tabs: the label' );
	ob_start();
	buddy_extras_feed_legacy_tabs();
	$html = (string) ob_get_clean();
	t_assert( false !== strpos( $html, 'id="activity-buddy_extras_feed"' ) && false !== strpos( $html, 'buddy_extras_scope=feed' ), 'tabs: bp-legacy, id and address' );
	// The tab says what the "New posts" bar does: at the very top the posts
	// move down to make room for it (it said nothing ever moved).
	ob_start();
	buddy_extras_feed_render_settings_tab( 'feed' );
	$tfeed_tab = (string) ob_get_clean();
	t_assert( false !== strpos( $tfeed_tab, 'At the very top of the stream the posts move down to make room for it' ) && false === strpos( $tfeed_tab, 'Nothing moves while the member reads' ), 'tab: the "New posts" bar description is true at the top of the stream' );
	tfeed_settings( array( 'feed_top' => false ) );
	t_equals( array( 'buddy_extras_feed' ), array_keys( buddy_extras_feed_nouveau_tabs( array() ) ), 'tabs: no Top with its setting off' );
	wp_set_current_user( 0 );
	t_equals( array(), buddy_extras_feed_nouveau_tabs( array() ), 'tabs: none for visitors' );
	ob_start();
	buddy_extras_feed_legacy_tabs();
	t_equals( '', (string) ob_get_clean(), 'tabs: none for visitors (bp-legacy)' );

	/*
	 * The member's preference and the parts' switches.
	 */
	tfeed_settings( array( 'feed_infinite' => true ) );
	t_equals( true, buddy_extras_feed_autoload_enabled( $rea ), 'preference: on by default' );
	update_user_meta( $rea, BUDDY_EXTRAS_FEED_AUTOLOAD_META, 'no' );
	t_equals( false, buddy_extras_feed_autoload_enabled( $rea ), 'preference: off when the member says no' );
	t_equals( true, buddy_extras_feed_autoload_enabled( $fri ), 'preference: other members unaffected' );
	tfeed_settings( array( 'feed_infinite' => false ) );
	t_equals( false, buddy_extras_feed_autoload_enabled( $fri ), 'parts: scrolling off for everyone' );
	wp_set_current_user( $fri );
	$config = buddy_extras_feed_script_config();
	t_equals( false, $config['infinite'], 'parts: the script is told scrolling is off' );
	tfeed_settings( array( 'feed_refresh' => false ) );
	t_equals( false, buddy_extras_feed_script_config()['refresh'], 'parts: the bar off' );
	t_equals( false, buddy_extras_feed_script_config()['titleCount'], 'parts: no title count without the bar' );
	tfeed_settings( array( 'feed_personal' => false ) );
	remove_filter( 'bp_activity_set_buddy_extras_feed_scope_args', 'buddy_extras_feed_scope_args', 10 );
	remove_filter( 'bp_nouveau_get_activity_directory_nav_items', 'buddy_extras_feed_nouveau_tabs' );
	buddy_extras_feed_scope_setup();
	t_equals( false, has_filter( 'bp_activity_set_buddy_extras_feed_scope_args', 'buddy_extras_feed_scope_args' ), 'parts: no scope with My Feed off' );
	t_equals( false, has_filter( 'bp_nouveau_get_activity_directory_nav_items', 'buddy_extras_feed_nouveau_tabs' ), 'parts: no tab with My Feed off' );
	tfeed_settings( array( 'feed_personal' => true ) );
	buddy_extras_feed_scope_setup();

	/*
	 * Personal data, and a deleted member.
	 */
	$export = buddy_extras_feed_export_personal_data( get_userdata( $rea )->user_email );
	t_equals( 1, count( $export['data'] ), 'export: the preference' );
	t_equals( 'No', $export['data'][0]['data'][0]['value'], 'export: its value' );
	t_equals( array(), buddy_extras_feed_export_personal_data( get_userdata( $fri )->user_email )['data'], 'export: nothing without a preference' );
	$erase = buddy_extras_feed_erase_personal_data( get_userdata( $rea )->user_email );
	t_equals( true, $erase['items_removed'], 'erase: removed' );
	t_equals( '', get_user_meta( $rea, BUDDY_EXTRAS_FEED_AUTOLOAD_META, true ), 'erase: gone' );
	update_user_meta( $out, BUDDY_EXTRAS_FEED_AUTOLOAD_META, 'no' );
	wp_delete_user( $out );
	t_equals( array(), get_user_meta( $out, BUDDY_EXTRAS_FEED_AUTOLOAD_META ), 'deleted member: the preference goes with them' );
	t_assert( ! in_array( $p['blocker'], tfeed_stream( $rea ), true ), 'deleted member: their posts are gone from the feed' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

t_restore();
t_equals( $t_backup['settings'], get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ), 'cleanup: settings restored' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Activity Feed tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Activity Feed tests: %d passed.', $t_passes ) );
