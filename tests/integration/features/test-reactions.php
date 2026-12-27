<?php
/**
 * Integration test of the Reactions module (includes/reactions/,
 * docs/features/reactions.md): the registration (off, experimental, its
 * option, relation type and notification event), the reaction types setting
 * (order, labels, like cannot be removed, a type switched off still shows but
 * cannot be chosen), the data model both ways (react, change, remove, a
 * favorite removed through BuddyPress, an old favorite is a like, the sync
 * check), reactions on replies and My Favorites / My Likes, counts and lists
 * with a blocked member, notifications (one, grouped, removed, own content,
 * preferences, deleted item), cleanup of deleted posts and members, the module
 * switched off (plain likes, the Wall's line unchanged, no buttons), and
 * personal data.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress (activity and notifications components) are active.
 * It creates its own members and posts and removes them at the end (also
 * after a fatal error); the options it touches are restored.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $wpdb, $t_failures, $t_passes, $t_backup, $t_created, $t_restored;

$t_failures = array();
$t_passes   = 0;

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
 * Switches modules on or off (merged into the settings).
 *
 * @param array $modules Module => bool.
 */
function tr_modules( array $modules ) {
	$settings = (array) t_option( COMMUNITYKIT_SETTINGS_OPTION );
	t_set_option( COMMUNITYKIT_SETTINGS_OPTION, array_merge( $settings, $modules ) );
}

/**
 * Creates a member.
 *
 * @param string $name Login suffix (also the start of the display name).
 * @return int
 */
function t_user( $name ) {
	global $t_created;
	$login = 'bcx-rea-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Reacttest',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create test member ' . $login . ': ' . $id->get_error_message() );
	}
	if ( bp_is_active( 'xprofile' ) ) {
		xprofile_set_field_data( bp_xprofile_fullname_field_id(), $id, $name . ' Reacttest' );
	}
	$t_created['users'][] = $id;
	return $id;
}

/**
 * Creates an activity update.
 *
 * @param int $user_id Author.
 * @return int
 */
function tr_post( $user_id ) {
	global $t_created;
	$id                        = (int) bp_activity_add(
		array(
			'user_id'   => $user_id,
			'component' => 'activity',
			'type'      => 'activity_update',
			'content'   => 'Reactions test post',
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * Creates a reply.
 *
 * @param int $post_id Post.
 * @param int $user_id Author.
 * @return int
 */
function tr_reply( $post_id, $user_id ) {
	return (int) bp_activity_new_comment(
		array(
			'activity_id' => $post_id,
			'parent_id'   => $post_id,
			'content'     => 'Reactions test reply',
			'user_id'     => $user_id,
		)
	);
}

/**
 * A member's reaction row (null for none), past the cache.
 *
 * @param int    $user_id     Member.
 * @param int    $id          Item.
 * @param string $object_type Object type.
 * @return string|null
 */
function tr_row( $user_id, $id, $object_type = 'activity' ) {
	wp_cache_flush();
	$value = communitykit_content_relation_get( $user_id, $object_type, $id, 'reaction' );
	return is_string( $value ) ? $value : null;
}

/**
 * Whether a member favorited an item, and the item's favorite count.
 *
 * @param int $user_id Member.
 * @param int $id      Item.
 * @return array{0: bool, 1: int}
 */
function tr_favorite( $user_id, $id ) {
	wp_cache_flush();
	return array( communitykit_reactions_is_favorite( $user_id, $id ), (int) bp_activity_get_meta( $id, 'favorite_count' ) );
}

/**
 * A member's reaction notifications as "item:actor:is_new".
 *
 * @param int $user_id Member.
 * @return string[]
 */
function tr_notes( $user_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test reads the table as it is.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT item_id, secondary_item_id, is_new FROM %i WHERE user_id = %d AND component_name = %s AND component_action = %s ORDER BY id', buddypress()->notifications->table_name, $user_id, 'communitykit', 'reaction' ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[] = $row->item_id . ':' . $row->secondary_item_id . ':' . $row->is_new;
	}
	return $out;
}

if ( ! function_exists( 'communitykit_reactions_react' ) || ! function_exists( 'bp_activity_add' ) || ! bp_is_active( 'notifications' ) || ! communitykit_relations_ready() ) {
	WP_CLI::error( 'CommunityKit must be active, with BuddyPress (activity and notifications components) and the relation tables.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

// BuddyPress keeps its own copy of the logged-in member.
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );

/*
 * ---------------------------------------------------------------------------
 * Back up the options the test touches; delete everything it creates at the
 * end, even after a fatal error.
 * ---------------------------------------------------------------------------
 */
$t_backup   = array();
$t_created  = array(
	'users'      => array(),
	'activities' => array(),
);
$t_restored = false;
foreach ( array( COMMUNITYKIT_SETTINGS_OPTION, 'communitykit_reactions_types' ) as $t_name ) {
	$t_backup[ $t_name ] = t_option( $t_name );
}
// Blocks apply only while Block and Mute is on (it is off on a new site).
update_option( COMMUNITYKIT_SETTINGS_OPTION, array_merge( (array) get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ), array( 'privacy' => true ) ) );

/**
 * Deletes what the test created and restores the options.
 */
function t_restore() {
	global $t_backup, $t_created, $t_restored;
	if ( $t_restored ) {
		return;
	}
	$t_restored = true;
	foreach ( array_reverse( $t_created['activities'] ) as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $t_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	foreach ( $t_backup as $name => $value ) {
		t_set_option( $name, $value );
	}
	wp_set_current_user( 0 );
}
register_shutdown_function( 't_restore' );

try {
	/*
	 * Registration.
	 */
	$module = communitykit_get_module( 'reactions' );
	t_assert( is_array( $module ), 'the module is registered' );
	t_equals( false, $module['default'], 'off by default' );
	t_equals( true, $module['experimental'], 'marked experimental' );
	t_assert( in_array( 'communitykit_reactions_types', (array) $module['options'], true ), 'the registration declares its option' );
	t_assert( in_array( 'communitykit_reactions_types', communitykit_uninstall_options(), true ), 'uninstall removes the option' );
	t_equals( array(), array_values( array_filter( (array) ( $module['tables'] ? call_user_func( $module['tables'] ) : array() ) ) ), 'no table of its own' );
	$rel_type = communitykit_get_relation_type( 'content', 'reaction' );
	t_assert( is_array( $rel_type ) && array( 'activity', 'activity_comment' ) === array_values( $rel_type['object_types'] ), 'relation type "reaction" on posts and replies' );
	t_assert( is_array( $rel_type ) && empty( $rel_type['multiple'] ), 'one reaction per member and item' );
	$event = communitykit_get_notification_event( 'reaction' );
	t_assert( is_array( $event ) && 'reactions' === $event['module'] && $event['group'], 'notification event "reaction", grouped' );
	t_assert(
		is_array( $event ) && array(
			'web'   => true,
			'email' => false,
		) === $event['default'],
		'web on, email off by default'
	);
	t_equals( 'communitykit-reaction', $event['email'], 'the event has an email' );

	// The module on, in this process too (its files load on bp_include).
	tr_modules( array( 'reactions' => true ) );
	if ( ! function_exists( 'communitykit_reactions_setup' ) ) {
		require_once COMMUNITYKIT_DIR . 'includes/reactions/reactions-functions.php';
		communitykit_reactions_setup();
	}
	t_equals( true, communitykit_is_module_active( 'reactions' ), 'the module is active' );

	/*
	 * Types.
	 */
	t_set_option( 'communitykit_reactions_types', null );
	t_equals( array( 'like', 'love', 'haha', 'wow', 'sad', 'angry' ), array_keys( communitykit_reactions_types() ), 'the default set, like first' );
	t_equals( "\u{1F602}", communitykit_reactions_type( 'haha' )['emoji'], 'haha is 😂' );
	$clean = communitykit_reactions_sanitize_types(
		array(
			'order'   => array( 'sad', 'nope', 'like', 'sad' ),
			'enabled' => array( 'sad', 'angry', '<b>' ),
			'labels'  => array(
				'sad'  => ' <i>Boo</i> ',
				'like' => '',
				'nope' => 'x',
			),
		)
	);
	t_equals( array( 'sad', 'like', 'love', 'haha', 'wow', 'angry' ), $clean['order'], 'order: known keys, the rest after' );
	t_equals( array( 'like', 'sad', 'angry' ), $clean['enabled'], 'like cannot be switched off; unknown keys dropped' );
	t_equals( array( 'sad' => 'Boo' ), $clean['labels'], 'labels are plain text; empty means the default' );
	t_set_option( 'communitykit_reactions_types', $clean );
	t_equals( array( 'sad', 'like', 'angry' ), array_keys( communitykit_reactions_types( true ) ), 'offered: the enabled ones in the site\'s order' );
	t_equals( 'Boo', communitykit_reactions_type( 'sad' )['label'], 'the site\'s label' );
	t_equals( 'Like', communitykit_reactions_type( 'like' )['label'], 'the default label' );

	$alice  = t_user( 'Alice' );
	$bob    = t_user( 'Bob' );
	$carol  = t_user( 'Carol' );
	$dave   = t_user( 'Dave' );
	$r_post = tr_post( $alice );

	t_assert( is_wp_error( communitykit_reactions_react( $bob, $r_post, 'haha' ) ), 'a type that is not offered cannot be chosen' );
	t_equals( array( false, 0 ), tr_favorite( $bob, $r_post ), 'a refused reaction leaves no favorite' );
	t_equals( null, tr_row( $bob, $r_post ), 'and no row' );
	t_set_option( 'communitykit_reactions_types', null );

	/*
	 * The model, both ways.
	 */
	t_equals( true, communitykit_reactions_react( $bob, $r_post, 'haha' ), 'react 😂' );
	t_equals( array( true, 1 ), tr_favorite( $bob, $r_post ), 'a reaction is a favorite' );
	t_equals( 'haha', tr_row( $bob, $r_post ), 'the row holds the reaction' );
	t_equals( 'haha', communitykit_reactions_get( $bob, $r_post ), 'read back' );
	t_equals( true, communitykit_reactions_react( $bob, $r_post, 'love' ), 'change to ❤️' );
	t_equals( array( true, 1 ), tr_favorite( $bob, $r_post ), 'changing keeps one favorite' );
	t_equals( 'love', tr_row( $bob, $r_post ), 'the row changed' );
	t_equals( true, communitykit_reactions_react( $bob, $r_post, 'like' ), 'change to a like' );
	t_equals( null, tr_row( $bob, $r_post ), 'a like has no row' );
	t_equals( 'like', communitykit_reactions_get( $bob, $r_post ), 'a favorite without a row is a like' );
	t_equals( true, communitykit_reactions_react( $bob, $r_post, '' ), 'remove' );
	t_equals( array( false, 0 ), tr_favorite( $bob, $r_post ), 'removing removes the favorite' );
	t_equals( '', communitykit_reactions_get( $bob, $r_post ), 'no reaction' );

	communitykit_reactions_react( $bob, $r_post, 'wow' );
	bp_activity_remove_user_favorite( $r_post, $bob );
	t_equals( null, tr_row( $bob, $r_post ), 'a favorite removed through BuddyPress takes the row' );

	bp_activity_add_user_favorite( $r_post, $carol );
	t_equals( 'like', communitykit_reactions_get( $carol, $r_post ), 'an old-style favorite is a like' );
	t_equals( true, communitykit_reactions_in_sync( array( $bob, $carol ) ), 'favorites, likes and reactions in sync' );
	communitykit_content_relation_set( $dave, 'activity', $r_post, 'reaction', 'sad' );
	t_equals( false, communitykit_reactions_in_sync( array( $dave ) ), 'the sync check finds a row without its favorite' );
	t_equals( array( $dave => array( $r_post ) ), communitykit_reactions_orphans( array( $dave ) ), 'and names it' );
	communitykit_content_relation_remove( $dave, 'activity', $r_post, 'reaction' );

	/*
	 * Summary and list, with a blocked member.
	 */
	communitykit_reactions_react( $bob, $r_post, 'haha' );
	communitykit_reactions_react( $dave, $r_post, 'haha' );
	$summary = communitykit_reactions_summary( $r_post, $alice );
	t_equals( 3, $summary['total'], 'the total' );
	t_equals(
		array(
			'haha' => 2,
			'like' => 1,
		),
		$summary['counts'],
		'counts per type, largest first'
	);
	$summary = communitykit_reactions_summary( $r_post, $bob );
	t_equals( 'haha', $summary['mine'], 'the viewer\'s own' );
	t_equals( 'You and 2 others', communitykit_reactions_summary_text( $summary ), '"You and 2 others"' );
	$list = communitykit_reactions_members( $r_post, $alice );
	t_equals( 3, $list['total'], 'the list has everyone' );
	$list = communitykit_reactions_members( $r_post, $alice, array( 'type' => 'like' ) );
	t_equals( array( $carol ), wp_list_pluck( $list['members'], 'id' ), 'the list per type' );
	$list = communitykit_reactions_members(
		$r_post,
		$alice,
		array(
			'per_page' => 2,
			'page'     => 2,
		)
	);
	t_equals( array( 1, false ), array( count( $list['members'] ), $list['more'] ), 'paginated' );

	communitykit_member_relation_add( $alice, $dave, 'block' );
	if ( function_exists( 'communitykit_visibility_flush_members' ) ) {
		communitykit_visibility_flush_members();
	}
	$summary = communitykit_reactions_summary( $r_post, $alice );
	t_equals( 2, $summary['total'], 'a blocked member is not counted' );
	t_equals(
		array(
			'like' => 1,
			'haha' => 1,
		),
		$summary['counts'],
		'nor in their type (ties in the site\'s order)'
	);
	$list = communitykit_reactions_members( $r_post, $alice );
	t_assert( ! in_array( $dave, wp_list_pluck( $list['members'], 'id' ), true ) && 2 === $list['total'], 'nor listed' );
	$summary = communitykit_reactions_summary( $r_post, $dave );
	t_equals( 3, communitykit_reactions_summary( $r_post, $carol )['total'], 'others still count them' );
	t_equals( 3, $summary['total'], 'the blocked member\'s own view: the blocker did not react, so all three' );
	wp_set_current_user( $bob );
	$html = communitykit_reactions_summary_html( $r_post );
	t_assert( false !== strpos( $html, 'You and 2 others' ) && false !== strpos( $html, "\u{1F602}" ), 'the summary markup' );
	wp_set_current_user( 0 );
	communitykit_member_relation_remove( $alice, $dave, 'block' );
	if ( function_exists( 'communitykit_visibility_flush_members' ) ) {
		communitykit_visibility_flush_members();
	}

	/*
	 * Replies, and My Favorites / My Likes.
	 */
	$reply = tr_reply( $r_post, $alice );
	t_equals( true, communitykit_reactions_react( $bob, $reply, 'wow' ), 'react to a reply' );
	t_equals( 'wow', tr_row( $bob, $reply, 'activity_comment' ), 'object type activity_comment' );
	t_equals( array( true, 1 ), tr_favorite( $bob, $reply ), 'a reply\'s reaction is a favorite too' );
	t_equals( 1, (int) bp_get_total_favorite_count_for_user( $bob ), 'My Likes counts the post, not the reply' );
	$found = bp_activity_get(
		array(
			'scope'  => 'favorites',
			'filter' => array( 'user_id' => $bob ),
		)
	);
	t_equals( array( $r_post ), array_map( 'intval', wp_list_pluck( $found['activities'], 'id' ) ), 'My Likes lists the post only' );

	/*
	 * Notifications.
	 */
	// Start from no reaction notifications (the sections above sent some).
	communitykit_notification_delete( 'reaction', array( 'user_id' => $alice ) );
	communitykit_notification_delete( 'reaction', array( 'user_id' => $carol ) );
	$n_post = tr_post( $alice );
	communitykit_reactions_react( $bob, $n_post, 'haha' );
	t_equals( array( $n_post . ':' . $bob . ':1' ), tr_notes( $alice ), 'the author is told' );
	$text = communitykit_notification_format( 'reaction', $n_post, $bob, 1, 'object' );
	t_assert( is_array( $text ) && false !== strpos( $text['text'], 'Bob Reacttest reacted ' . "\u{1F602}" . ' to your post' ), 'one: "Bob reacted 😂 to your post"' );
	t_assert( is_array( $text ) && bp_activity_get_permalink( $n_post ) === $text['link'], 'it links to the post' );
	communitykit_reactions_react( $bob, $n_post, 'love' );
	t_equals( array( $n_post . ':' . $bob . ':1' ), tr_notes( $alice ), 'changing the reaction sends nothing new' );
	bp_activity_add_user_favorite( $n_post, $carol );
	t_equals( 2, count( tr_notes( $alice ) ), 'a plain like made with the module on notifies too' );
	wp_set_current_user( $alice );
	$text = communitykit_notification_format( 'reaction', $n_post, $carol, 2, 'object' );
	t_assert( is_array( $text ) && false !== strpos( $text['text'], 'reacted to your post' ) && false !== strpos( $text['text'], 'Bob Reacttest' ) && false !== strpos( $text['text'], 'Carol Reacttest' ), 'grouped: "Carol and Bob reacted to your post"' );
	wp_set_current_user( 0 );
	communitykit_reactions_react( $alice, $n_post, 'wow' );
	t_equals( 2, count( tr_notes( $alice ) ), 'not for one\'s own post' );
	communitykit_reactions_react( $bob, $n_post, '' );
	t_equals( array( $n_post . ':' . $carol . ':1' ), tr_notes( $alice ), 'removed with the reaction' );
	$reply_note = tr_reply( $n_post, $carol );
	communitykit_reactions_react( $bob, $reply_note, 'sad' );
	$text = communitykit_notification_format( 'reaction', $reply_note, $bob, 1, 'object' );
	t_assert( is_array( $text ) && false !== strpos( $text['text'], 'to your reply' ), 'a reply\'s author: "reacted … to your reply"' );
	communitykit_notification_set_enabled( 'reaction', $carol, 'web', false );
	communitykit_reactions_react( $dave, $reply_note, 'like' );
	t_equals( 1, count( tr_notes( $carol ) ), 'the member\'s preference is respected' );
	t_equals( false, communitykit_notification_enabled( 'reaction', $dave, 'email' ), 'email is off unless the member switches it on' );
	bp_activity_delete( array( 'id' => $n_post ) );
	t_equals( array(), tr_notes( $alice ), 'removed with the post' );
	t_equals( array(), tr_notes( $carol ), 'and with its replies' );

	/*
	 * Cleanup: deleted posts and members.
	 */
	$c_post = tr_post( $alice );
	communitykit_reactions_react( $carol, $c_post, 'sad' );
	bp_activity_delete( array( 'id' => $c_post ) );
	t_equals( null, tr_row( $carol, $c_post ), 'a deleted post takes its reactions' );
	$gone   = t_user( 'Gone' );
	$g_post = tr_post( $alice );
	communitykit_reactions_react( $gone, $g_post, 'angry' );
	wp_delete_user( $gone );
	t_equals( null, tr_row( $gone, $g_post ), 'a deleted member takes their reactions' );

	/*
	 * Personal data.
	 */
	$export = communitykit_relations_export_content( 'bcx-rea-bob@example.invalid', 1 );
	$groups = array_unique( wp_list_pluck( (array) $export['data'], 'group_label' ) );
	t_assert( in_array( 'Reactions', $groups, true ), 'the export has a "Reactions" group' );
	$values = array();
	foreach ( (array) $export['data'] as $item ) {
		if ( 'Reactions' === $item['group_label'] ) {
			$values = array_merge( $values, wp_list_pluck( $item['data'], 'value' ) );
		}
	}
	t_assert( in_array( 'haha', $values, true ) || in_array( 'wow', $values, true ), 'with the reaction' );
	$erased = communitykit_relations_erase_personal_data( 'bcx-rea-bob@example.invalid', 1 );
	for ( $i = 2; ! $erased['done'] && $i < 10; $i++ ) {
		$erased = communitykit_relations_erase_personal_data( 'bcx-rea-bob@example.invalid', $i );
	}
	t_equals( null, tr_row( $bob, $r_post ), 'erasing removes the reactions' );
	t_equals( false, tr_favorite( $bob, $r_post )[0], 'and the favorites behind them' );
	t_equals( true, communitykit_reactions_in_sync( array( $bob ) ), 'still in sync' );

	/*
	 * A page of posts and replies: the reactions are read at once.
	 */
	$p_posts   = array( tr_post( $alice ), tr_post( $alice ), tr_post( $alice ) );
	$p_replies = array_map(
		function ( $id ) use ( $bob ) {
			return tr_reply( $id, $bob );
		},
		$p_posts
	);
	communitykit_reactions_react( $bob, $p_posts[1], 'haha' );
	communitykit_reactions_react( $alice, $p_replies[2], 'wow' );
	wp_set_current_user( $bob );
	wp_cache_flush();
	bp_has_activities(
		array(
			'include'          => implode( ',', $p_posts ),
			'display_comments' => 'threaded',
			'show_hidden'      => true,
		)
	);
	t_equals( 3, count( $GLOBALS['activities_template']->activities ), 'the page has the three posts' );
	$p_queries = $wpdb->num_queries;
	foreach ( $p_posts as $p_id ) {
		communitykit_content_relation_counts( 'activity', $p_id, 'reaction' );
		communitykit_content_relation_get( $bob, 'activity', $p_id, 'reaction' );
	}
	foreach ( $p_replies as $p_id ) {
		communitykit_content_relation_counts( 'activity_comment', $p_id, 'reaction' );
		communitykit_content_relation_get( $bob, 'activity_comment', $p_id, 'reaction' );
	}
	t_equals( 0, $wpdb->num_queries - $p_queries, 'no query for each post or reply of a page' );
	t_equals( array( 'haha' => 1 ), communitykit_content_relation_counts( 'activity', $p_posts[1], 'reaction' ), 'a post\'s reaction is in it' );
	t_equals( array( 'wow' => 1 ), communitykit_content_relation_counts( 'activity_comment', $p_replies[2], 'reaction' ), 'and a reply\'s' );
	wp_set_current_user( 0 );

	/*
	 * The module off: plain likes, the Wall's line and the buttons as before.
	 */
	$o_post = tr_post( $alice );
	communitykit_reactions_react( $bob, $o_post, 'haha' );
	tr_modules( array( 'reactions' => false ) );
	t_equals( false, communitykit_is_module_active( 'reactions' ), 'switched off' );
	t_equals( array( true, 1 ), tr_favorite( $bob, $o_post ), 'the reaction is still a favorite (a like)' );
	wp_set_current_user( $bob );
	$activity = new BP_Activity_Activity( $o_post );
	t_assert( false === strpos( communitykit_ui_entry_actions_html( $activity, 'activity', $bob ), 'communitykit-reactions' ), 'no reaction buttons' );
	t_equals( '', apply_filters( 'communitykit_wall_likes_html', '', $o_post, 1 ), 'the filter is idle' );
	t_equals( '<li>x</li>', apply_filters( 'communitykit_wall_likes_html', '<li>x</li>', $o_post, 1 ), 'the Wall\'s line passes unchanged' );
	ob_start();
	$GLOBALS['activities_template'] = (object) array( 'activity' => $activity );
	communitykit_reactions_print_summary();
	t_equals( '', ob_get_clean(), 'no summary' );
	bp_activity_remove_user_favorite( $o_post, $bob );
	t_equals( null, tr_row( $bob, $o_post ), 'a like removed while off still takes the reaction row' );
	tr_modules( array( 'reactions' => true ) );
	t_assert( false !== strpos( communitykit_ui_entry_actions_html( $activity, 'activity', $bob ), 'communitykit-reactions' ), 'on again: the buttons are back' );
	t_equals( '', apply_filters( 'communitykit_wall_likes_html', '<li>x</li>', $o_post, 1 ), 'on: the Wall\'s line gives way' );
	wp_set_current_user( 0 );
	/*
	 * The settings tab: the table inside a card, "Save changes" as on every tab.
	 */
	require_once COMMUNITYKIT_DIR . 'includes/reactions/reactions-admin.php';
	ob_start();
	communitykit_reactions_render_types_form();
	$tr_tab = (string) ob_get_clean();
	t_assert( false !== strpos( $tr_tab, 'class="communitykit-admin-card"' ) && false !== strpos( $tr_tab, 'Reaction types</h2>' ), 'tab: the table is in a card with its heading' );
	t_assert( strpos( $tr_tab, '</table>' ) < strpos( $tr_tab, '</section>' ), 'tab: the table is inside the card' );
	t_assert( false !== strpos( $tr_tab, 'value="Save changes"' ) && false !== strpos( $tr_tab, 'Saves the reaction types.' ), 'tab: Save changes and what it saves' );
} catch ( Throwable $e ) {
	t_assert( false, 'Uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

t_restore();

WP_CLI::log( sprintf( '%d passed, %d failed', $t_passes, count( $t_failures ) ) );
// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( count( $t_failures ) . ' reaction check(s) failed.' );
}
WP_CLI::success( 'Reactions checks passed.' );
