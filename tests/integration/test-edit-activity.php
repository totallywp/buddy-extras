<?php
/**
 * Integration test for Edit Activity (1.2.0): who may edit what (own posts,
 * others' posts, admins, "Only admins", updates and replies switched off,
 * spam, posts of other types), the time limit (members, admins with and
 * without "No time limit for admins"), the text in the edit box and back
 * (CJK, emoji, quotes, @mentions as plain text),
 * what a save stores (BuddyPress's filters, the "edited" meta, the marker),
 * and notifications only for newly mentioned members. Photos while editing
 * belong to the plugin that runs Photos, through the hooks of
 * core/test-edit-hooks.php.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress (activity and notifications components) are active,
 * with the legacy template pack. It creates its own members and posts and
 * removes them at the end (also after a fatal error); the settings are
 * restored.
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
 * @param string $name Login suffix (also the start of the display name).
 * @param string $role Role.
 * @return int
 */
function te_user( $name, $role = 'subscriber' ) {
	global $t_created;
	$login = 'bcx-ea-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Edittest',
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
 * Creates a post through BuddyPress (its filters run).
 *
 * @param int    $user_id Author.
 * @param string $text    Text.
 * @return int Activity id.
 */
function te_post( $user_id, $text ) {
	global $t_created;
	$id                        = (int) bp_activity_post_update(
		array(
			'user_id' => $user_id,
			'content' => $text,
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * Creates a reply.
 *
 * @param int    $user_id Author.
 * @param int    $parent  Post.
 * @param string $text    Text.
 * @return int Activity id.
 */
function te_reply( $user_id, $parent, $text ) {
	global $t_created;
	$id                        = (int) bp_activity_new_comment(
		array(
			'user_id'     => $user_id,
			'activity_id' => $parent,
			'parent_id'   => $parent,
			'content'     => $text,
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * The activity item, read fresh.
 *
 * @param int $id Activity id.
 * @return BP_Activity_Activity
 */
function te_activity( $id ) {
	wp_cache_delete( $id, 'bp_activity' );
	return new BP_Activity_Activity( $id );
}

/**
 * Whether a member may edit an item.
 *
 * @param int $id      Activity id.
 * @param int $user_id Member.
 * @return bool
 */
function te_can( $id, $user_id ) {
	return buddy_extras_edit_activity_user_can( te_activity( $id ), $user_id );
}

/**
 * Mention notifications of a member for an item.
 *
 * @param int $user_id Member.
 * @param int $item_id Activity id.
 * @return int
 */
function te_mentions( $user_id, $item_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test reads the table as it is.
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND item_id = %d AND component_name = %s AND component_action = %s', buddypress()->notifications->table_name, $user_id, $item_id, 'activity', 'new_at_mention' ) );
}

/**
 * Sets the time an item was posted.
 *
 * @param int $id      Activity id.
 * @param int $minutes Minutes ago.
 */
function te_age( $id, $minutes ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test changes the row as it is.
	$wpdb->update( buddypress()->activity->table_name, array( 'date_recorded' => gmdate( 'Y-m-d H:i:s', time() - $minutes * MINUTE_IN_SECONDS ) ), array( 'id' => $id ) );
	wp_cache_delete( $id, 'bp_activity' );
}

/**
 * The error code of a result, or 'ok'.
 *
 * @param mixed $result Result.
 * @return string
 */
function te_code( $result ) {
	return is_wp_error( $result ) ? $result->get_error_code() : 'ok';
}

if ( ! function_exists( 'buddy_extras_edit_activity_save' ) || ! function_exists( 'bp_activity_add' ) || ! bp_is_active( 'notifications' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity and notifications components.' );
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
	foreach ( $t_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	foreach ( $t_backup as $name => $value ) {
		t_set_option( $name, $value );
	}
	wp_cache_flush();
}
register_shutdown_function( 't_restore' );

/**
 * Stores settings over the defaults.
 *
 * @param array $values Settings.
 */
function te_settings( $values = array() ) {
	t_set_option(
		BUDDY_EXTRAS_SETTINGS_OPTION,
		array_merge(
			buddy_extras_default_settings(),
			array(
				'edit_activity' => true,
			),
			$values
		)
	);
}

try {
	te_settings();
	$ann   = te_user( 'Ann' );
	$ben   = te_user( 'Ben' );
	$cleo  = te_user( 'Cleo' );
	$admin = te_user( 'Admin', 'administrator' );
	if ( is_multisite() ) {
		grant_super_admin( $admin );
	}

	/*
	 * -----------------------------------------------------------------------
	 * 1. Who may edit what.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '1. Permissions' );
	$ea_post = te_post( $ann, 'Ann\'s post' );
	$reply   = te_reply( $ben, $ea_post, 'Ben\'s reply' );

	t_equals( true, te_can( $ea_post, $ann ), 'own post' );
	t_equals( false, te_can( $ea_post, $ben ), 'someone else\'s post' );
	t_equals( true, te_can( $reply, $ben ), 'own reply' );
	t_equals( false, te_can( $reply, $ann ), 'a reply on your post by someone else' );
	t_equals( true, te_can( $ea_post, $admin ), 'admin: any post' );
	t_equals( true, te_can( $reply, $admin ), 'admin: any reply' );
	t_equals( false, te_can( $ea_post, 0 ), 'logged out' );

	te_settings( array( 'edit_activity_access' => 'admin' ) );
	t_equals( false, te_can( $ea_post, $ann ), 'only admins: not the author' );
	t_equals( true, te_can( $ea_post, $admin ), 'only admins: an admin' );

	te_settings( array( 'edit_activity_updates' => false ) );
	t_equals( false, te_can( $ea_post, $ann ), 'updates off: post' );
	t_equals( false, te_can( $ea_post, $admin ), 'updates off: not even an admin' );
	t_equals( true, te_can( $reply, $ben ), 'updates off: replies still' );

	te_settings( array( 'edit_activity_comments' => false ) );
	t_equals( false, te_can( $reply, $ben ), 'replies off: reply' );
	t_equals( true, te_can( $ea_post, $ann ), 'replies off: posts still' );

	te_settings();
	$other                     = (int) bp_activity_add(
		array(
			'user_id'   => $ann,
			'component' => 'activity',
			'type'      => 'new_member',
			'content'   => 'Joined',
		)
	);
	$t_created['activities'][] = $other;
	t_equals( false, te_can( $other, $ann ), 'other types: no' );

	$spam = te_activity( $ea_post );
	bp_activity_mark_as_spam( $spam );
	$spam->save();
	t_equals( false, te_can( $ea_post, $ann ), 'spam: no' );
	bp_activity_mark_as_ham( $spam );
	$spam->save();
	t_equals( true, te_can( $ea_post, $ann ), 'ham again: yes' );
	// Saving an existing item turns BuddyPress's mention notifications off
	// for the rest of the request; this test posts new mentions later.
	remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );

	/*
	 * -----------------------------------------------------------------------
	 * 2. The time limit.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '2. Time limit' );
	te_settings( array( 'edit_activity_timeout' => 30 ) );
	te_age( $ea_post, 10 );
	t_equals( true, te_can( $ea_post, $ann ), 'limit 30: after 10 minutes' );
	te_age( $ea_post, 31 );
	t_equals( false, te_can( $ea_post, $ann ), 'limit 30: after 31 minutes' );
	t_equals( true, te_can( $ea_post, $admin ), 'limit 30: admins without limit' );
	te_settings(
		array(
			'edit_activity_timeout'          => 30,
			'edit_activity_admins_unlimited' => false,
		)
	);
	t_equals( false, te_can( $ea_post, $admin ), 'limit 30: admins limited too' );
	te_settings( array( 'edit_activity_timeout' => 0 ) );
	te_age( $ea_post, 60 * 24 * 400 );
	t_equals( true, te_can( $ea_post, $ann ), 'no limit: after 400 days' );
	te_settings();
	t_equals( 'buddy_extras_edit_forbidden', te_code( buddy_extras_edit_activity_save( $ea_post, 'x', null, array(), $ben ) ), 'save: checked again on the server' );

	/*
	 * -----------------------------------------------------------------------
	 * 3. The text: into the edit box and back.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '3. Text' );
	$text  = "日本語のテキスト、中文、한국어 😀👍🏽 \"quoted\" & 'single' <3 – Ünïcödé";
	$intl  = te_post( $ann, $text );
	$saved = te_activity( $intl );
	t_equals( $text, buddy_extras_edit_activity_text( $saved ), 'edit box: CJK, emoji, quotes and entities as written' );

	$result = buddy_extras_edit_activity_save( $intl, $text . ' edited', null, array(), $ann );
	t_equals( 'ok', te_code( $result ), 'save: CJK and emoji' );
	t_equals( $text . ' edited', buddy_extras_edit_activity_text( te_activity( $intl ) ), 'edit box after saving: unchanged characters' );
	t_assert( false !== strpos( stripslashes( te_activity( $intl )->content ), '日本語のテキスト、中文、한국어' ), 'stored: CJK as UTF-8, not "?"' );
	t_assert( false === strpos( te_activity( $intl )->content, '??' ), 'stored: no question marks' );

	// Mentions and links. (The edit above turned BuddyPress's mention
	// notifications off for the rest of the request, as any save of an
	// existing item does; this test posts a new mention next.)
	remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );
	$mention = te_post( $ann, 'Hello @' . get_userdata( $ben )->user_nicename . ' see https://example.com/a?b=c' );
	$box     = buddy_extras_edit_activity_text( te_activity( $mention ) );
	t_equals( 'Hello @' . get_userdata( $ben )->user_nicename . ' see https://example.com/a?b=c', $box, 'edit box: mention link back to @name' );
	t_equals( 1, te_mentions( $ben, $mention ), 'mention: notified once when posted' );

	buddy_extras_edit_activity_save( $mention, $box . ' and @' . get_userdata( $cleo )->user_nicename, null, array(), $ann );
	$stored = stripslashes( te_activity( $mention )->content );
	t_assert( false !== strpos( $stored, 'bp-suggestions-mention' ), 'save: mentions linked again' );
	t_equals( 1, te_mentions( $ben, $mention ), 'edit: a member mentioned before is not notified again' );
	t_equals( 1, te_mentions( $cleo, $mention ), 'edit: a newly mentioned member is notified' );
	t_assert( false !== has_filter( 'bp_activity_at_name_do_notifications', '__return_false' ), 'edit: BuddyPress\'s own rule for later saves is back' );
	remove_filter( 'bp_activity_at_name_do_notifications', '__return_false' );

	// Filtered by BuddyPress (kses).
	buddy_extras_edit_activity_save( $mention, 'Safe <script>alert(1)</script><b onclick="x()">bold</b>', null, array(), $ann );
	$stored = stripslashes( te_activity( $mention )->content );
	t_assert( false === stripos( $stored, '<script' ) && false === stripos( $stored, 'onclick' ), 'save: scripts and handlers removed' );

	// The "edited" record and marker.
	t_assert( '' !== (string) bp_activity_get_meta( $mention, BUDDY_EXTRAS_EDITED_META ), 'edited: time recorded' );
	t_equals( (string) $ann, (string) bp_activity_get_meta( $mention, BUDDY_EXTRAS_EDITED_BY_META ), 'edited: editor recorded' );
	t_assert( false !== strpos( buddy_extras_edit_activity_marker( $mention ), '<time datetime="' ), 'marker: a time element' );
	t_equals( '', buddy_extras_edit_activity_marker( $ea_post ), 'marker: none for an unedited post' );

	// Empty posts are refused.
	t_equals( 'buddy_extras_edit_empty', te_code( buddy_extras_edit_activity_save( $mention, "  \n ", null, array(), $ann ) ), 'save: empty text refused' );
	t_equals( 'buddy_extras_edit_empty', te_code( buddy_extras_edit_activity_save( $mention, '<p></p>', null, array(), $ann ) ), 'save: only tags refused' );
	t_equals( 'buddy_extras_edit_missing', te_code( buddy_extras_edit_activity_save( 999999999, 'x', null, array(), $ann ) ), 'save: missing post' );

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
	WP_CLI::error( sprintf( 'Edit Activity tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Edit Activity tests: %d passed.', $t_passes ) );
