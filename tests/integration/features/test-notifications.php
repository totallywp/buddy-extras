<?php
/**
 * Integration test for Notification Preferences (roadmap NTF-07, NTF-08):
 * the registration, the module off (the service's stored choices still
 * apply, nothing of the module is hooked), the site's defaults and locks, a
 * member's choice, the master pause per channel, BuddyPress's own types
 * vetoed by triggering the real actions (friendship request and
 * acceptance, mention, message), the email of a follow with the site
 * channel off, the agreement of Settings > Email and the new screen (one
 * stored value), grouping on the Notifications screen, and personal data.
 *
 * Run through tests/integration/run.sh (wp eval-file). Creates its own
 * members and removes them at the end (also after a fatal error); the
 * settings are restored.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once __DIR__ . '/../leave-nothing.php';

global $t_failures, $t_passes, $t_backup, $t_created, $t_restored, $tnp_mails;

$t_failures = array();
$t_passes   = 0;
$tnp_mails  = array();
$t_created  = array(
	'users'      => array(),
	'activities' => array(),
	'threads'    => array(),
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
function tnp_user( $name, $role = 'subscriber' ) {
	global $t_created;
	$login = 'bcx-np-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		bx_delete_old_member( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Nptest',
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
function tnp_settings( $changes = array() ) {
	global $t_backup;
	$settings = is_array( $t_backup['settings'] ) ? $t_backup['settings'] : array();
	update_option(
		COMMUNITYKIT_SETTINGS_OPTION,
		array_merge(
			$settings,
			array(
				'notifications'        => true,
				'following'            => true,
				'notifications_policy' => '',
			),
			$changes
		)
	);
}

/**
 * A member's notifications of a component (and action).
 *
 * @param int    $user_id   Member.
 * @param string $component Component.
 * @param string $action    Action ('' for any).
 * @return array
 */
function tnp_rows( $user_id, $component, $action = '' ) {
	global $wpdb;
	$table = buddypress()->notifications->table_name;
	$sql   = $wpdb->prepare( 'SELECT id, item_id, secondary_item_id, component_action, is_new FROM %i WHERE user_id = %d AND component_name = %s', $table, $user_id, $component );
	if ( '' !== $action ) {
		$sql .= $wpdb->prepare( ' AND component_action = %s', $action );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Test; prepared above.
	return $wpdb->get_results( $sql . ' ORDER BY id' );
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
	foreach ( $t_created['threads'] as $id ) {
		if ( function_exists( 'messages_delete_thread' ) ) {
			BP_Messages_Thread::delete( (int) $id );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $t_created['users'] as $id ) {
		BP_Notifications_Notification::delete( array( 'user_id' => $id ) );
		wp_delete_user( $id );
	}
	// Their messages to others stay otherwise.
	bx_put_site_back( $t_created['users'] );
	update_option( COMMUNITYKIT_SETTINGS_OPTION, $t_backup['settings'] );
	wp_set_current_user( 0 );
}

$t_backup = array(
	'settings' => get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ),
);
bx_note_site();
register_shutdown_function( 't_restore' );
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );

try {
	require_once ABSPATH . 'wp-admin/includes/user.php';

	if ( ! bp_is_active( 'notifications' ) || ! bp_is_active( 'settings' ) ) {
		WP_CLI::success( 'Notification Preferences tests: skipped (needs the Notifications and Settings components).' );
		return;
	}

	/*
	 * Registration.
	 */
	$module = communitykit_get_module( 'notifications' );
	t_assert( is_array( $module ), 'registration: the module is registered' );
	t_equals( false, $module['default'], 'registration: off by default' );
	t_equals( true, $module['experimental'], 'registration: experimental' );
	t_equals( array( 'notifications_policy' ), array_keys( $module['settings'] ), 'registration: its one setting (in communitykit_settings, removed with it)' );
	t_equals( array(), $module['options'], 'registration: no option of its own' );
	t_equals( null, $module['tables'], 'registration: no table' );
	t_equals( array( 'communitykit-notification-preferences' ), array_keys( $module['exporters'] ), 'registration: the exporter' );
	t_equals( array( 'communitykit-notification-preferences' ), array_keys( $module['erasers'] ), 'registration: the eraser' );
	$defaults = communitykit_default_settings();
	t_equals( false, $defaults['notifications'], 'registration: the switch defaults to off' );
	t_equals( '', $defaults['notifications_policy'], 'registration: no policy by default' );
	t_equals( 0, strpos( communitykit_notification_prefs_pause_key( 'web' ), 'communitykit_notify_' ), 'stored names: the pause is under the service\'s prefix (uninstall removes it)' );
	t_equals( 0, strpos( communitykit_notification_preference_key( 'bp-mention', 'web' ), 'communitykit_notify_' ), 'stored names: BuddyPress choices too' );

	$ann = tnp_user( 'Ann' );
	$ben = tnp_user( 'Ben' );
	$cyd = tnp_user( 'Cyd' );
	$dan = tnp_user( 'Dan' );
	$eve = tnp_user( 'Eve' );

	/*
	 * The module off: the service's stored choices still apply, nothing of
	 * the module is hooked (only checked when this process booted with it
	 * off, the site's normal state).
	 */
	$loaded_active = function_exists( 'communitykit_notification_prefs_screen_setup' );
	tnp_settings( array( 'notifications' => false ) );
	if ( ! $loaded_active ) {
		t_equals( false, has_filter( 'communitykit_notification_enabled', 'communitykit_notification_prefs_filter_enabled' ), 'off: the preference filter is not hooked' );
		t_equals( false, has_action( 'bp_notification_before_save', 'communitykit_notification_prefs_before_save' ), 'off: no veto' );
		t_equals( 10, has_action( 'bp_setup_nav', 'communitykit_notification_settings_hook' ) ? 10 : 0, 'off: the service\'s Settings > Email section is in place' );
		communitykit_notification_set_enabled( 'follow', $ann, 'web', false );
		t_equals( false, communitykit_notification_enabled( 'follow', $ann, 'web' ), 'off: the member\'s stored choice still applies' );
		bp_update_user_meta( $ann, communitykit_notification_prefs_pause_key( 'email' ), 'yes' );
		t_equals( true, communitykit_notification_enabled( 'follow', $ann, 'email' ), 'off: the pause does not apply' );
		bp_delete_user_meta( $ann, communitykit_notification_prefs_pause_key( 'email' ) );
		bp_delete_user_meta( $ann, communitykit_notification_preference_key( 'follow', 'web' ) );
	} else {
		WP_CLI::log( 'The module was on when this process started: the "off" checks are skipped.' );
	}

	// Switch it on for the rest, as a request with the module on would load it.
	tnp_settings();
	if ( ! $loaded_active ) {
		require_once COMMUNITYKIT_DIR . 'includes/notifications/notifications-screen.php';
		require_once COMMUNITYKIT_DIR . 'includes/notifications/notifications-grouping.php';
		communitykit_notification_prefs_setup();
	}
	t_equals( true, communitykit_is_module_active( 'notifications' ), 'on: active' );
	t_equals( true, communitykit_is_module_active( 'following' ), 'on: Following active (its event is used below)' );

	/*
	 * Rows.
	 */
	$rows = communitykit_notification_prefs_rows( $ann );
	t_assert( isset( $rows['following']['rows']['follow'] ), 'rows: the follow event under Following' );
	t_equals( true, $rows['following']['rows']['follow']['email'] ?? null, 'rows: follow has an email column' );
	t_assert( isset( $rows['buddypress']['rows']['bp-friendship-request'] ), 'rows: BuddyPress\'s friendship request' );
	t_assert( ! isset( $rows['moderation']['rows']['moderation_report'] ), 'rows: no "reported" row for a member who is not a moderator' );
	tnp_settings( array( 'following' => false ) );
	t_assert( ! isset( communitykit_notification_prefs_rows( $ann )['following'] ), 'rows: none for a module that is off' );
	tnp_settings();

	/*
	 * Defaults, the member's choice, locks.
	 */
	t_equals( true, communitykit_notification_enabled( 'follow', $ann, 'web' ), 'default: the event\'s own default (on)' );
	tnp_settings(
		array(
			'notifications_policy' => communitykit_notification_prefs_sanitize_policy(
				array(
					'follow' => array(
						'shown' => 1,
						'web'   => 0,
						'email' => 1,
					),
				)
			),
		)
	);
	t_equals( false, communitykit_notification_enabled( 'follow', $ann, 'web' ), 'default: the site\'s default (off) applies without a choice' );
	t_equals( true, communitykit_notification_enabled( 'follow', $ann, 'email' ), 'default: email on' );
	communitykit_notification_prefs_set_choice( $ann, 'follow', 'web', true );
	t_equals( 'yes', bp_get_user_meta( $ann, 'communitykit_notify_follow_web', true ), 'choice: stored where the service reads it' );
	t_equals( true, communitykit_notification_enabled( 'follow', $ann, 'web' ), 'choice: the member\'s choice wins' );
	communitykit_notification_prefs_set_choice( $ann, 'follow', 'email', true );
	t_equals( '', bp_get_user_meta( $ann, 'communitykit_notify_follow_email', true ), 'choice: equal to the default is not stored' );
	tnp_settings(
		array(
			'notifications_policy' => communitykit_notification_prefs_sanitize_policy(
				array(
					'follow' => array(
						'shown'  => 1,
						'web'    => 0,
						'email'  => 1,
						'locked' => 1,
					),
				)
			),
		)
	);
	t_equals( false, communitykit_notification_enabled( 'follow', $ann, 'web' ), 'lock: the site\'s value wins over the member\'s choice' );
	t_equals( true, communitykit_notification_prefs_row_policy( 'follow' )['locked'], 'lock: read back' );
	// The sanitiser keeps rows not on the form.
	$kept = json_decode( communitykit_notification_prefs_sanitize_policy( array( 'photo_tag' => array( 'shown' => 1 ) ) ), true );
	t_assert( isset( $kept['follow'] ) && isset( $kept['photo_tag'] ), 'policy: rows not on the form are kept' );
	t_equals( '', communitykit_notification_prefs_sanitize_policy( 'not json' ), 'policy: rubbish is dropped' );
	tnp_settings();
	bp_delete_user_meta( $ann, 'communitykit_notify_follow_web' );

	/*
	 * The two screens agree: Settings > Email's field and this screen write
	 * the same user meta; while the module is on, Settings > Email links here.
	 */
	communitykit_notification_set_enabled( 'follow', $ann, 'email', false );
	t_equals( false, communitykit_notification_prefs_wanted( $ann, 'follow', 'email' ), 'agree: a "No" saved on Settings > Email shows here unticked' );
	communitykit_notification_prefs_set_choice( $ann, 'follow', 'email', true );
	t_equals( true, communitykit_notification_enabled( 'follow', $ann, 'email' ), 'agree: ticked here is "Yes" for the service and Settings > Email' );
	t_equals( false, has_action( 'bp_setup_nav', 'communitykit_notification_settings_hook' ), 'agree: the service\'s table on Settings > Email is replaced' );
	t_equals( 1, has_action( 'bp_setup_nav', 'communitykit_notification_prefs_email_hook' ), 'agree: by the link to this screen' );

	/*
	 * A follow with the site channel off and email on: no notification, one
	 * email. Then the pause.
	 */
	add_action(
		'bp_send_email',
		function ( $email, $type ) {
			$GLOBALS['tnp_counting'] = $type;
		},
		10,
		2
	);
	add_filter( 'bp_email_use_wp_mail', '__return_true' );
	add_filter(
		'pre_wp_mail',
		function () {
			global $tnp_mails;
			$tnp_mails[] = isset( $GLOBALS['tnp_counting'] ) ? $GLOBALS['tnp_counting'] : '';
			return true;
		}
	);

	communitykit_notification_prefs_set_choice( $ann, 'follow', 'web', false );
	$tnp_mails = array();
	communitykit_following_follow( $ben, $ann );
	t_equals( 0, count( tnp_rows( $ann, 'communitykit', 'follow' ) ), 'follow, site off: no notification stored' );
	t_equals( array( 'communitykit-follow' ), $tnp_mails, 'follow, site off: the email is sent' );
	communitykit_notification_prefs_set_choice( $ann, 'follow', 'web', true );

	communitykit_notification_prefs_set_paused( $ann, 'web', true );
	communitykit_notification_prefs_set_paused( $ann, 'email', true );
	$tnp_mails = array();
	communitykit_following_follow( $cyd, $ann );
	t_equals( 0, count( tnp_rows( $ann, 'communitykit', 'follow' ) ), 'pause: no notification' );
	t_equals( array(), $tnp_mails, 'pause: no email' );
	t_equals( true, communitykit_notification_prefs_paused( $ann, 'web' ), 'pause: stored' );

	// The pause also stops BuddyPress's own notifications and emails.
	$tnp_mails = array();
	friends_add_friend( $dan, $ann );
	t_equals( 0, count( tnp_rows( $ann, 'friends' ) ), 'pause: no BuddyPress friendship notification' );
	t_equals( array(), $tnp_mails, 'pause: BuddyPress\'s friendship email is not sent' );
	communitykit_notification_prefs_set_paused( $ann, 'web', false );
	communitykit_notification_prefs_set_paused( $ann, 'email', false );
	friends_remove_friend( $dan, $ann );
	BP_Notifications_Notification::delete( array( 'user_id' => $ann ) );

	/*
	 * BuddyPress's own types, vetoed through the real actions.
	 */
	// Friendship request.
	communitykit_notification_prefs_set_choice( $ann, 'bp-friendship-request', 'web', false );
	friends_add_friend( $eve, $ann );
	t_equals( 0, count( tnp_rows( $ann, 'friends', 'friendship_request' ) ), 'bp: a friendship request switched off is not stored' );
	t_equals( false, $GLOBALS['wpdb']->last_error ? true : false, 'bp: the cancelled insert leaves no database error' );
	communitykit_notification_prefs_set_choice( $ann, 'bp-friendship-request', 'web', true );
	friends_add_friend( $dan, $ann );
	t_equals( 1, count( tnp_rows( $ann, 'friends', 'friendship_request' ) ), 'bp: switched back on, a request is stored' );

	// Friendship accepted (to the one who asked: Dan).
	communitykit_notification_prefs_set_choice( $dan, 'bp-friendship-accepted', 'web', false );
	// BuddyPress lets only the asked member accept (bp_loggedin_user_id(),
	// which follows the current user through the filter added above).
	wp_set_current_user( $ann );
	t_equals( true, friends_accept_friendship( friends_get_friendship_id( $dan, $ann ) ), 'bp: Ann accepts Dan' );
	t_equals( 0, count( tnp_rows( $dan, 'friends', 'friendship_accepted' ) ), 'bp: an acceptance switched off is not stored' );
	friends_accept_friendship( friends_get_friendship_id( $eve, $ann ) );
	wp_set_current_user( 0 );
	t_equals( 1, count( tnp_rows( $eve, 'friends', 'friendship_accepted' ) ), 'bp: another member still gets theirs' );

	// Mention.
	if ( bp_is_active( 'activity' ) && bp_activity_do_mentions() ) {
		$ann_name = bp_activity_get_user_mentionname( $ann );
		communitykit_notification_prefs_set_choice( $ann, 'bp-mention', 'web', false );
		$t_created['activities'][] = (int) bp_activity_post_update(
			array(
				'user_id' => $ben,
				'content' => 'Hello @' . $ann_name . ' from a test',
			)
		);
		t_equals( 0, count( tnp_rows( $ann, 'activity', 'new_at_mention' ) ), 'bp: a mention switched off is not stored' );
		communitykit_notification_prefs_set_choice( $ann, 'bp-mention', 'web', true );
		$t_created['activities'][] = (int) bp_activity_post_update(
			array(
				'user_id' => $ben,
				'content' => 'Hello again @' . $ann_name,
			)
		);
		t_equals( 1, count( tnp_rows( $ann, 'activity', 'new_at_mention' ) ), 'bp: switched back on, a mention is stored' );
	}

	// Message.
	if ( bp_is_active( 'messages' ) ) {
		communitykit_notification_prefs_set_choice( $ann, 'bp-new-message', 'web', false );
		$thread = messages_new_message(
			array(
				'sender_id'  => $eve,
				'recipients' => array( $ann ),
				'subject'    => 'Test',
				'content'    => 'A test message',
			)
		);
		if ( $thread && ! is_wp_error( $thread ) ) {
			$t_created['threads'][] = (int) $thread;
		}
		t_equals( 0, count( tnp_rows( $ann, 'messages', 'new_message' ) ), 'bp: a message notification switched off is not stored' );
	}

	// Locked BuddyPress type: the member's choice does not count.
	tnp_settings(
		array(
			'notifications_policy' => communitykit_notification_prefs_sanitize_policy(
				array(
					'bp-friendship-request' => array(
						'shown'  => 1,
						'web'    => 1,
						'locked' => 1,
					),
				)
			),
		)
	);
	bp_update_user_meta( $cyd, communitykit_notification_preference_key( 'bp-friendship-request', 'web' ), 'no' );
	friends_add_friend( $ben, $cyd );
	t_equals( 1, count( tnp_rows( $cyd, 'friends', 'friendship_request' ) ), 'bp lock: a locked type is stored whatever the member chose' );
	tnp_settings();

	/*
	 * Grouping: three follows, one line on the unread Notifications screen,
	 * worded for all three; the Toolbar's grouped text too.
	 */
	BP_Notifications_Notification::delete( array( 'user_id' => $eve ) );
	foreach ( array( $ann, $ben, $cyd ) as $follower ) {
		communitykit_following_follow( $follower, $eve );
	}
	t_equals( 3, count( tnp_rows( $eve, 'communitykit', 'follow' ) ), 'grouping: three rows stored' );
	wp_set_current_user( $eve );
	$listed = array();
	if ( bp_has_notifications(
		array(
			'user_id'        => $eve,
			'is_new'         => 1,
			'component_name' => array( 'communitykit' ),
		)
	) ) {
		while ( bp_the_notifications() ) {
			bp_the_notification();
			$listed[] = wp_strip_all_tags( bp_get_the_notification_description() );
		}
	}
	t_equals( 1, count( $listed ), 'grouping: one line on the unread screen' );
	$line = (string) reset( $listed );
	t_assert( 1 === preg_match( '/^(Ann|Ben|Cyd) Nptest, (Ann|Ben|Cyd) Nptest and (Ann|Ben|Cyd) Nptest started following you$/', $line ), 'grouping: worded for all three (' . $line . ')' );
	t_equals( 3, (int) bp_notifications_get_unread_notification_count( $eve ), 'grouping: the unread count is unchanged' );
	$toolbar = bp_notifications_get_notifications_for_user( $eve, 'object' );
	$texts   = wp_list_pluck( (array) $toolbar, 'content' );
	t_assert( 1 === count( preg_grep( '/Nptest, .* Nptest and .* Nptest started following you/', $texts ) ), 'grouping: the Toolbar line too (' . implode( ' | ', $texts ) . ')' );
	wp_set_current_user( 0 );

	// The other events' grouped wording (the Toolbar passes the total).
	if ( null !== communitykit_get_notification_event( 'moderation_reviewed' ) ) {
		$reviewed = communitykit_notification_format( 'moderation_reviewed', 1, 0, 3, 'object' );
		t_equals( 'Thanks, we reviewed 3 of your reports.', is_array( $reviewed ) ? $reviewed['text'] : $reviewed, 'grouping: several reviewed reports in one line' );
	}

	/*
	 * Personal data.
	 */
	communitykit_notification_prefs_set_paused( $ann, 'email', true );
	$export = communitykit_notification_prefs_export( get_userdata( $ann )->user_email );
	t_equals( 'Notification preferences', $export['data'][0]['group_label'] ?? '', 'export: the group' );
	$export_names = wp_list_pluck( $export['data'][0]['data'] ?? array(), 'name' );
	t_assert( in_array( 'All notifications paused: Email', $export_names, true ), 'export: the pause (' . implode( ' | ', $export_names ) . ')' );
	t_assert( in_array( 'A member sends you a message (On this site)', $export_names, true ) || ! bp_is_active( 'messages' ), 'export: a BuddyPress choice (' . implode( ' | ', $export_names ) . ')' );
	$erased = communitykit_notification_prefs_erase( get_userdata( $ann )->user_email );
	t_equals( true, $erased['items_removed'], 'erase: removed' );
	t_equals( array(), communitykit_notification_prefs_stored( $ann ), 'erase: nothing left' );
	t_equals( array(), communitykit_notification_prefs_export( get_userdata( $ann )->user_email )['data'], 'export: empty afterwards' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

t_restore();
t_equals( $t_backup['settings'], get_option( COMMUNITYKIT_SETTINGS_OPTION, array() ), 'cleanup: settings restored' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Notification Preferences tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Notification Preferences tests: %d passed.', $t_passes ) );
