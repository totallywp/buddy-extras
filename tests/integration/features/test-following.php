<?php
/**
 * Integration test for Following (roadmap FOL-01, FOL-02, FOL-03, FOL-06,
 * NTF-04, ACT-05): the registration, the module off, follow / unfollow /
 * duplicates / oneself, the gate and the block side effect, counts and lists
 * as different viewers see them, the `following` activity scope against
 * private and hidden group posts and hidden members, the News Feed
 * setting, the notifications (single, grouped, removed, read, the email and
 * its preference), the tabs in Profile & Group Tabs (order, private tabs,
 * the label without its count), cleanup of a deleted member, personal data,
 * and the stand-down for the BuddyPress Followers plugin (last: its stub
 * function stays defined in this process).
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress (activity, groups, notifications) are active. It
 * creates its own members, groups and posts and removes them at the end
 * (also after a fatal error); the settings are restored.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $t_backup, $t_created, $t_restored, $tf_mails;

$t_failures = array();
$t_passes   = 0;
$tf_mails   = array();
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
 * @param string $role Role.
 * @return int
 */
function tfol_user( $name, $role = 'subscriber' ) {
	global $t_created;
	$login = 'bcx-fol-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Foltest',
			'role'         => $role,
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
function tfol_settings( $changes = array() ) {
	global $t_backup;
	$settings = is_array( $t_backup['settings'] ) ? $t_backup['settings'] : array();
	// Blocks apply only while Block and Mute is on (it is off on a new site).
	update_option(
		COMMUNITYKIT_SETTINGS_OPTION,
		array_merge(
			$settings,
			array(
				'following' => true,
				'privacy'   => true,
			),
			$changes
		)
	);
}

/**
 * A post by a member, optionally in a group.
 *
 * @param int    $user_id  Author.
 * @param string $text     Text.
 * @param int    $group_id Group, 0 for none.
 * @return int
 */
function tfol_post( $user_id, $text, $group_id = 0 ) {
	global $t_created;
	if ( $group_id ) {
		$id = (int) groups_post_update(
			array(
				'user_id'  => $user_id,
				'group_id' => $group_id,
				'content'  => $text,
			)
		);
	} else {
		$id = (int) bp_activity_post_update(
			array(
				'user_id' => $user_id,
				'content' => $text,
			)
		);
	}
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * The follow notifications of a member (id, is_new, item).
 *
 * @param int $user_id Member.
 * @return array
 */
function tfol_notifications( $user_id ) {
	global $wpdb;
	$table = buddypress()->notifications->table_name;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test.
	return $wpdb->get_results( $wpdb->prepare( 'SELECT id, item_id, secondary_item_id, is_new FROM %i WHERE user_id = %d AND component_name = %s AND component_action = %s ORDER BY id', $table, $user_id, 'communitykit', 'follow' ) );
}

/**
 * How many of the notifications are about a follower.
 *
 * @param array $rows    Notifications (tfol_notifications()).
 * @param int   $user_id Follower.
 * @return int
 */
function tfol_count_from( $rows, $user_id ) {
	$count = 0;
	foreach ( $rows as $row ) {
		if ( (int) $row->item_id === (int) $user_id ) {
			++$count;
		}
	}
	return $count;
}

/**
 * The activity ids of a member's Following stream.
 *
 * @param int $user_id Member.
 * @return int[]
 */
function tfol_stream( $user_id ) {
	$result = bp_activity_get(
		array(
			'scope'       => 'following',
			'filter'      => array( 'user_id' => $user_id ),
			'per_page'    => 100,
			'show_hidden' => false,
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
	update_option( COMMUNITYKIT_SETTINGS_OPTION, $t_backup['settings'] );
	if ( null === $t_backup['tabs'] ) {
		delete_option( 'communitykit_tabs' );
	} else {
		update_option( 'communitykit_tabs', $t_backup['tabs'] );
	}
	wp_set_current_user( 0 );
}

$t_backup = array(
	'settings' => get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ),
	'tabs'     => get_option( 'communitykit_tabs', null ),
);
register_shutdown_function( 't_restore' );

try {
	require_once ABSPATH . 'wp-admin/includes/user.php';

	/*
	 * Registration.
	 */
	$module = communitykit_get_module( 'following' );
	t_assert( is_array( $module ), 'registration: the module is registered' );
	t_equals( false, $module['default'], 'registration: off by default' );
	t_equals( true, $module['experimental'], 'registration: experimental' );
	t_equals( array(), $module['options'], 'registration: no option of its own (totals are user meta, see the notes)' );
	t_equals( null, $module['tables'], 'registration: no table of its own (the relations layer\'s)' );
	t_equals( array( 'following_private_lists', 'following_news_feed' ), array_keys( $module['settings'] ), 'registration: its settings' );
	$defaults = communitykit_default_settings();
	t_equals( false, $defaults['following'], 'registration: the switch defaults to off' );
	t_equals( true, $defaults['following_news_feed'], 'registration: the News Feed setting defaults to on' );
	t_equals( false, $defaults['following_private_lists'], 'registration: lists are public by default' );
	t_assert( is_array( communitykit_get_relation_type( 'member', 'follow' ) ), 'registration: the follow relation type exists' );
	t_assert( null !== communitykit_get_notification_event( 'follow' ), 'registration: the follow notification event exists' );

	$ann   = tfol_user( 'Ann' );
	$ben   = tfol_user( 'Ben' );
	$cyd   = tfol_user( 'Cyd' );
	$dan   = tfol_user( 'Dan' );
	$eve   = tfol_user( 'Eve' );
	$admin = tfol_user( 'Boss', 'administrator' );

	/*
	 * The module off: nothing.
	 */
	$loaded_active = function_exists( 'communitykit_following_setup' );
	tfol_settings( array( 'following' => false ) );
	t_equals( false, communitykit_is_module_active( 'following' ), 'off: not active' );
	t_equals( false, communitykit_following_follow( $ben, $ann ), 'off: following refused' );
	t_equals( false, communitykit_following_is_following( $ben, $ann ), 'off: nothing stored' );
	t_equals( false, communitykit_notification_event_active( 'follow' ), 'off: the notification is inactive' );
	if ( ! $loaded_active ) {
		t_equals( false, has_action( 'bp_member_header_actions', 'communitykit_following_header_button' ), 'off: no header button hooked' );
		t_equals( false, has_filter( 'bp_nouveau_get_members_buttons', 'communitykit_following_nouveau_buttons' ), 'off: no Nouveau button hooked' );
		t_equals( false, has_action( 'bp_setup_nav', 'communitykit_following_setup_nav' ), 'off: no profile tabs' );
		t_equals( false, has_filter( 'bp_activity_set_following_scope_args', 'communitykit_following_scope_args' ), 'off: no activity scope' );
		t_equals( false, has_action( 'wp_enqueue_scripts', 'communitykit_following_assets' ), 'off: no script or style' );
	}

	// On, and the front end loaded as bp_include would.
	tfol_settings();
	t_equals( true, communitykit_is_module_active( 'following' ), 'on: active' );
	if ( ! $loaded_active ) {
		require_once COMMUNITYKIT_DIR . 'includes/following/following-buttons.php';
		require_once COMMUNITYKIT_DIR . 'includes/following/following-profile.php';
		require_once COMMUNITYKIT_DIR . 'includes/following/following-activity.php';
		communitykit_following_setup();
	}

	/*
	 * Follow, unfollow, duplicates, oneself.
	 */
	t_equals( true, communitykit_following_follow( $ben, $ann ), 'follow: Ben follows Ann' );
	t_equals( true, communitykit_following_is_following( $ben, $ann ), 'follow: stored' );
	t_equals( false, communitykit_following_is_following( $ann, $ben ), 'follow: one-way' );
	t_equals( true, communitykit_following_follow( $ben, $ann ), 'follow: again is fine' );
	t_equals( 1, communitykit_following_count( $ann, 'followers', false ), 'follow: no duplicate' );
	t_equals( 1, count( tfol_notifications( $ann ) ), 'follow: one notification, not two' );
	t_equals( false, communitykit_following_follow( $ben, $ben ), 'self: refused' );
	t_equals( false, communitykit_member_relation_add( $ben, $ben, 'follow' ), 'self: refused by the relations layer too' );
	t_equals( false, communitykit_following_follow( $ben, 99999999 ), 'a member who does not exist: refused' );
	t_equals( false, function_exists( 'friends_check_friendship' ) && friends_check_friendship( $ben, $ann ), 'no friendship made' );
	t_equals( true, communitykit_following_unfollow( $ben, $ann ), 'unfollow' );
	t_equals( false, communitykit_following_is_following( $ben, $ann ), 'unfollow: gone' );
	t_equals( 0, communitykit_following_count( $ann, 'followers', false ), 'unfollow: count back to 0' );
	t_equals( array(), tfol_notifications( $ann ), 'unfollow: the notification is gone' );

	/*
	 * The gate and the block side effect.
	 */
	communitykit_following_follow( $ben, $ann );
	communitykit_following_follow( $ann, $ben );
	communitykit_member_relation_add( $ann, $ben, 'block' );
	t_equals( false, communitykit_following_is_following( $ben, $ann ), 'block: Ben no longer follows Ann' );
	t_equals( false, communitykit_following_is_following( $ann, $ben ), 'block: Ann no longer follows Ben' );
	t_equals( false, communitykit_following_follow( $ben, $ann ), 'block: the blocked member cannot follow' );
	t_equals( false, communitykit_following_follow( $ann, $ben ), 'block: the blocker cannot follow either' );
	t_equals( false, communitykit_member_relation_add( $ben, $ann, 'follow' ), 'block: refused through the relations layer too' );
	t_equals( false, communitykit_can_interact( $ben, $ann, 'follow' ), 'block: the gate says no' );
	wp_set_current_user( $ben );
	t_equals( null, communitykit_following_button_args( $ann ), 'block: no button' );
	communitykit_member_relation_remove( $ann, $ben, 'block' );
	t_equals( true, communitykit_following_follow( $ben, $ann ), 'unblocked: following works again' );
	t_assert( is_array( communitykit_following_button_args( $ann ) ), 'button: shown for another member' );
	t_equals( 'true', communitykit_following_button_args( $ann )['button_attr']['aria-pressed'], 'button: pressed when followed' );
	t_equals( null, communitykit_following_button_args( $ben ), 'button: none for oneself' );
	wp_set_current_user( 0 );
	t_equals( null, communitykit_following_button_args( $ann ), 'button: none logged out' );
	communitykit_following_unfollow( $ben, $ann );
	// The block side effect holds while the module is off.
	communitykit_following_follow( $cyd, $dan );
	tfol_settings( array( 'following' => false ) );
	communitykit_member_relation_add( $dan, $cyd, 'block' );
	t_equals( false, communitykit_member_relation_exists( $cyd, $dan, 'follow' ), 'block while off: the follow goes' );
	communitykit_member_relation_remove( $dan, $cyd, 'block' );
	tfol_settings();

	/*
	 * Counts and lists as different viewers see them.
	 */
	communitykit_following_follow( $ben, $ann );
	communitykit_following_follow( $cyd, $ann );
	communitykit_following_follow( $dan, $ann );
	communitykit_following_follow( $ann, $cyd );
	t_equals( 3, communitykit_following_count( $ann, 'followers', false ), 'counts: Ann has 3 followers' );
	t_equals( 1, communitykit_following_count( $ann, 'following', false ), 'counts: Ann follows 1' );
	t_equals( '3', (string) get_user_meta( $ann, 'communitykit_followers_count', true ), 'counts: the total is stored' );
	t_equals( array( $dan, $cyd, $ben ), communitykit_following_get_followers( $ann, array( 'viewer_id' => $eve ) ), 'lists: followers, newest first' );
	// Eve and Dan block each other: Eve does not see Dan in lists or counts.
	communitykit_member_relation_add( $eve, $dan, 'block' );
	t_equals( array( $cyd, $ben ), communitykit_following_get_followers( $ann, array( 'viewer_id' => $eve ) ), 'lists: a member hidden from the viewer is left out' );
	t_equals( 2, communitykit_following_count( $ann, 'followers', $eve ), 'counts: and out of the viewer\'s count' );
	t_equals( 3, communitykit_following_count( $ann, 'followers', $ben ), 'counts: another viewer sees all 3' );
	t_equals( 3, communitykit_following_count( $ann, 'followers', 0 ), 'counts: a visitor sees all 3' );
	t_equals( 3, communitykit_following_count( $ann, 'followers', $admin ), 'counts: a moderator sees all 3' );
	t_equals( array( 0 => $dan ), array_values( array_intersect( communitykit_following_get_followers( $ann, array( 'viewer_id' => $admin ) ), array( $dan ) ) ), 'lists: a moderator sees the hidden member' );
	// The stored totals cost no query.
	global $wpdb;
	$before = $wpdb->num_queries;
	communitykit_following_count( $ann, 'followers', 0 );
	communitykit_following_count( $ann, 'following', 0 );
	t_equals( 0, $wpdb->num_queries - $before, 'counts: no query once stored' );
	t_equals( 0, communitykit_following_count( $eve, 'followers', 0 ), 'counts: a member without follows' );
	get_user_meta( $eve ); // A page loads the member's meta once; storing the total emptied that cache.
	$before = $wpdb->num_queries;
	communitykit_following_count( $eve, 'followers', 0 );
	t_equals( 0, $wpdb->num_queries - $before, 'counts: no query for a member without follows either, once stored' );
	// Private lists.
	tfol_settings( array( 'following_private_lists' => true ) );
	t_equals( true, communitykit_following_lists_visible( $ann, $ann ), 'private lists: the member sees theirs' );
	t_equals( false, communitykit_following_lists_visible( $ann, $ben ), 'private lists: another member does not' );
	t_equals( false, communitykit_following_lists_visible( $ann, 0 ), 'private lists: a visitor does not' );
	t_equals( true, communitykit_following_lists_visible( $ann, $admin ), 'private lists: a moderator does' );
	wp_set_current_user( $ben );
	t_equals( '', communitykit_following_counts_html( $ann ), 'private lists: no counts in another member\'s view' );
	t_assert( in_array( 'followers', communitykit_tabs_private_profile_keys(), true ), 'private lists: not offered as the default profile tab' );
	tfol_settings();
	t_assert( ! in_array( 'followers', communitykit_tabs_private_profile_keys(), true ), 'public lists: may be the default profile tab' );
	$html = communitykit_following_counts_html( $ann );
	t_assert( false !== strpos( $html, '3 followers' ) && false !== strpos( $html, '1 following' ), 'counts: the header line' );
	t_assert( false !== strpos( communitykit_following_counts_html( $cyd ), '1 follower<' ), 'counts: singular' );
	wp_set_current_user( 0 );

	/*
	 * The members loop arguments.
	 */
	communitykit_following_loop_ids( array( $ben, $cyd ) );
	$r = communitykit_following_members_args(
		array(
			'include'      => false,
			'user_id'      => 5,
			'search_terms' => 'x',
		)
	);
	t_equals( array( $ben, $cyd ), $r['include'], 'loop: the tab\'s members' );
	t_equals( 0, $r['user_id'], 'loop: not a friends list' );
	t_equals( false, $r['search_terms'], 'loop: no search' );
	communitykit_following_loop_ids( array() );
	t_equals( array( 0 ), communitykit_following_members_args( array() )['include'], 'loop: an empty list lists nobody' );
	communitykit_following_loop_ids( false );
	t_equals( array( 'scope' => 'all' ), communitykit_following_members_args( array( 'scope' => 'all' ) ), 'loop: other loops untouched' );
	wp_set_current_user( $ann );
	t_equals( array( $cyd ), communitykit_following_members_args( array( 'scope' => 'following' ) )['include'], 'directory: the Following tab lists whom the member follows' );
	wp_set_current_user( 0 );

	/*
	 * The `following` activity scope.
	 */
	$public_group        = (int) groups_create_group(
		array(
			'creator_id' => $ann,
			'name'       => 'Foltest public',
			'status'     => 'public',
		)
	);
	$private_group       = (int) groups_create_group(
		array(
			'creator_id' => $ann,
			'name'       => 'Foltest private',
			'status'     => 'private',
		)
	);
	$hidden_group        = (int) groups_create_group(
		array(
			'creator_id' => $ann,
			'name'       => 'Foltest hidden',
			'status'     => 'hidden',
		)
	);
	$t_created['groups'] = array( $public_group, $private_group, $hidden_group );
	$ann_post            = tfol_post( $ann, 'Ann public' );
	$ann_public          = tfol_post( $ann, 'Ann in a public group', $public_group );
	$ann_private         = tfol_post( $ann, 'Ann in a private group', $private_group );
	$ann_hidden          = tfol_post( $ann, 'Ann in a hidden group', $hidden_group );
	$cat_post            = tfol_post( $cyd, 'Cyd public' );
	$stream              = tfol_stream( $ben );
	t_assert( in_array( $ann_post, $stream, true ), 'scope: a followed member\'s post' );
	t_assert( in_array( $ann_public, $stream, true ), 'scope: their post in a public group' );
	t_assert( ! in_array( $ann_private, $stream, true ), 'scope: not their post in a private group' );
	t_assert( ! in_array( $ann_hidden, $stream, true ), 'scope: not their post in a hidden group' );
	t_assert( ! in_array( $cat_post, $stream, true ), 'scope: not a member who is not followed' );
	// Ben mutes Ann: her posts leave his stream (content: mutes count).
	communitykit_member_relation_add( $ben, $ann, 'mute' );
	t_assert( ! in_array( $ann_post, tfol_stream( $ben ), true ), 'scope: a muted member is left out' );
	communitykit_member_relation_remove( $ben, $ann, 'mute' );
	t_equals( array(), tfol_stream( $eve ), 'scope: nothing for a member who follows nobody' );

	/*
	 * The News Feed setting.
	 */
	t_equals( array( $dan, $ann ), communitykit_following_wall_feed_ids( array( $dan ), $ben ), 'news feed: the members followed are added' );
	t_equals( array( $ann ), apply_filters( 'communitykit_wall_feed_member_ids', array(), $ben ), 'news feed: through the Wall\'s filter' );
	tfol_settings( array( 'following_news_feed' => false ) );
	t_equals( array( $dan ), communitykit_following_wall_feed_ids( array( $dan ), $ben ), 'news feed: off leaves the friends alone' );
	tfol_settings();

	/*
	 * Notifications.
	 */
	add_action(
		'bp_send_email',
		function ( $email, $type, $to ) {
			global $tf_mails;
			$tf_mails[] = array( $type, $to );
		},
		10,
		3
	);
	add_filter( 'pre_wp_mail', '__return_true' );
	$tf_mails = array();
	BP_Notifications_Notification::delete( array( 'user_id' => $eve ) );
	communitykit_following_follow( $ann, $eve );
	$rows = tfol_notifications( $eve );
	t_equals( 1, count( $rows ), 'notification: one for Eve' );
	t_equals( $ann, (int) $rows[0]->item_id, 'notification: about Ann' );
	t_equals( array( 'communitykit-follow' ), wp_list_pluck( (array) $tf_mails, 0 ), 'email: sent once, of its type' );
	wp_set_current_user( $eve );
	$one = communitykit_notification_format( 'follow', $ann, $ann, 1, 'object', (int) $rows[0]->id );
	t_equals( 'Ann Foltest started following you', $one['text'] ?? '', 'notification: the text' );
	t_assert( false !== strpos( (string) ( $one['link'] ?? '' ), '/followers/' ), 'notification: links to the Followers tab' );
	communitykit_following_follow( $ben, $eve );
	communitykit_following_follow( $cyd, $eve );
	$last  = tfol_notifications( $eve );
	$last  = end( $last );
	$group = communitykit_notification_format( 'follow', $cyd, $cyd, 3, 'object', (int) $last->id );
	$text  = (string) ( $group['text'] ?? '' );
	t_assert( 1 === preg_match( '/^(Ann|Ben|Cyd) Foltest, (Ann|Ben|Cyd) Foltest and (Ann|Ben|Cyd) Foltest started following you$/', $text ) && false !== strpos( $text, 'Ann' ) && false !== strpos( $text, 'Ben' ) && false !== strpos( $text, 'Cyd' ), 'notification: grouped (' . $text . ')' );
	communitykit_following_unfollow( $ben, $eve );
	t_equals( 2, count( tfol_notifications( $eve ) ), 'notification: removed on unfollow' );
	communitykit_following_mark_read( $eve );
	t_equals( array( 0, 0 ), array_map( 'intval', wp_list_pluck( tfol_notifications( $eve ), 'is_new' ) ), 'notification: read once the Followers tab is seen' );
	// The email preference.
	$tf_mails = array();
	communitykit_notification_set_enabled( 'follow', $eve, 'email', false );
	communitykit_following_follow( $ben, $eve );
	t_equals( array(), $tf_mails, 'email: not sent when the member said no' );
	t_equals( 3, count( tfol_notifications( $eve ) ), 'email off: the notification still comes' );
	t_equals( array( 'follow' ), communitykit_notification_email_events()['following'] ?? null, 'email: listed on Settings > Email' );
	wp_set_current_user( 0 );
	remove_filter( 'pre_wp_mail', '__return_true' );

	/*
	 * The tabs in Profile & Group Tabs.
	 */
	$bp             = buddypress();
	$tfol_displayed = function () use ( $ann ) {
		return $ann;
	};
	add_filter( 'bp_displayed_user_id', $tfol_displayed );
	communitykit_following_setup_nav();
	$nav = array();
	foreach ( array( 'following', 'followers' ) as $slug ) {
		$items        = $bp->members->nav->get_primary( array( 'slug' => $slug ), false );
		$nav[ $slug ] = $items ? reset( $items ) : null;
	}
	t_assert( is_object( $nav['following'] ) && is_object( $nav['followers'] ), 'tabs: both on the profile' );
	if ( is_object( $nav['followers'] ) ) {
		t_equals( 'followers', communitykit_tabs_profile_key( $nav['followers'] ), 'tabs: keyed like BuddyPress\'s tabs (by slug)' );
		t_equals( 'Followers', communitykit_tabs_label( (string) $nav['followers']->name ), 'tabs: the label Profile & Group Tabs records has no count' );
		t_assert( false !== strpos( (string) $nav['followers']->name, '<span class="count">3</span>' ), 'tabs: the count in the label' );
		t_assert( false !== strpos( (string) $nav['following']->name, '<span class="count">2</span>' ), 'tabs: the Following count in the label (Cyd, Eve)' );
		update_option(
			'communitykit_tabs',
			array(
				'profile' => array(
					'order'   => array( 'followers', 'following', 'activity' ),
					'subnavs' => array(),
					'default' => '',
				),
			)
		);
		communitykit_tabs_apply_profile_order();
		$followers = $bp->members->nav->get_primary( array( 'slug' => 'followers' ), false );
		$following = $bp->members->nav->get_primary( array( 'slug' => 'following' ), false );
		t_assert( reset( $followers )->position < reset( $following )->position, 'tabs: Profile & Group Tabs\' order applies' );
	}
	remove_filter( 'bp_displayed_user_id', $tfol_displayed );

	/*
	 * Cleanup of a deleted member.
	 */
	t_equals( 1, tfol_count_from( tfol_notifications( $ann ), $dan ), 'delete: Dan\'s notification is there' );
	wp_delete_user( $dan );
	$t_created['users'] = array_values( array_diff( $t_created['users'], array( $dan ) ) );
	t_equals( 2, communitykit_following_count( $ann, 'followers', false ), 'delete: Ann\'s total follows' );
	t_equals( false, in_array( $dan, communitykit_following_get_followers( $ann, array( 'viewer_id' => false ) ), true ), 'delete: out of the list' );
	t_equals( 0, tfol_count_from( tfol_notifications( $ann ), $dan ), 'delete: their notifications go' );

	/*
	 * Personal data: whom I follow is exported, who follows me is not.
	 */
	$export = communitykit_relations_export_member( get_userdata( $ben )->user_email );
	$groups = wp_list_pluck( $export['data'], 'group_id' );
	t_assert( in_array( 'communitykit-relations-member-follow', $groups, true ), 'export: whom Ben follows' );
	$export_ann = communitykit_relations_export_member( get_userdata( $ann )->user_email );
	$ann_items  = array_filter(
		$export_ann['data'],
		function ( $item ) {
			return 'communitykit-relations-member-follow' === $item['group_id'];
		}
	);
	t_equals( 2, count( $ann_items ), 'export: Ann\'s own follows only (Cyd, Eve), not her followers' );

	/*
	 * Stand-down for the BuddyPress Followers plugin (last: the stub stays).
	 */
	if ( ! function_exists( 'bp_follow_start_following' ) ) {
		/**
		 * Stub of the BuddyPress Followers plugin's function.
		 */
		function bp_follow_start_following() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- The other plugin's name.
			return false;
		}
	}
	t_equals( true, communitykit_following_followers_plugin_active(), 'stand-down: the plugin is detected' );
	t_assert( in_array( 'buddypress-followers', communitykit_module_missing_requirements( 'following' ), true ), 'stand-down: a missing requirement' );
	t_equals( false, communitykit_is_module_active( 'following' ), 'stand-down: not active' );
	t_equals( false, communitykit_following_follow( $cyd, $ben ), 'stand-down: nothing is followed' );
	$module = communitykit_get_module( 'following' );
	t_assert( isset( $module['requirement_labels']['buddypress-followers'] ) && false !== strpos( (string) call_user_func( $module['requirement_labels']['buddypress-followers'] ), 'BuddyPress Followers' ), 'stand-down: the settings page says why' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

t_restore();
t_equals( $t_backup['settings'], get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ), 'cleanup: settings restored' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Following tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Following tests: %d passed.', $t_passes ) );
