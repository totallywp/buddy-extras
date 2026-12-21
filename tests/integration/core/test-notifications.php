<?php
/**
 * Integration test of the notifications service (docs/foundation.md, "4.
 * Notifications"): registering events (bad and duplicate ones refused),
 * buddy_extras_notify() through each check in order, what it stores in
 * BuddyPress's table, the text for one and several actors (string and
 * object formats, "A, B and 3 others" with plurals), deleting and marking
 * read by item and by actor, the cleanup when an activity is deleted (also
 * while the event's module is off), members' preferences (defaults, saving
 * through BuddyPress's Settings > Email handler, the section printing only
 * for active events with an email), the email path with a test-only event
 * (captured, never sent), a replaced deliverer, and the service without
 * BuddyPress's Notifications component.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress (activity and notifications components) are active.
 * It creates its own members, posts and email, and removes them at the end
 * (also after a fatal error); the options it touches are restored.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once __DIR__ . '/../leave-nothing.php';

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $t_backup, $t_created, $t_restored, $tn_refused, $tn_mails;

$t_failures = array();
$t_passes   = 0;
$tn_refused = array();
$tn_mails   = array();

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
 * @return int
 */
function t_user( $name ) {
	global $t_created;
	$login = 'bcx-ntf-' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		bx_delete_old_member( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name . ' Notetest',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create test member ' . $login . ': ' . $id->get_error_message() );
	}
	if ( bp_is_active( 'xprofile' ) ) {
		xprofile_set_field_data( bp_xprofile_fullname_field_id(), $id, $name . ' Notetest' );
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
function tn_post( $user_id ) {
	global $t_created;
	$id                        = (int) bp_activity_add(
		array(
			'user_id'   => $user_id,
			'component' => 'activity',
			'type'      => 'activity_update',
			'content'   => 'Notification test post',
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * A member's notifications of an event (read and unread), as
 * "item:secondary:is_new" strings in the order they were stored.
 *
 * @param int    $user_id Member.
 * @param string $event   Event id.
 * @return string[]
 */
function tn_rows( $user_id, $event ) {
	global $wpdb;
	$args = buddy_extras_get_notification_event( $event );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test reads the table as it is.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT item_id, secondary_item_id, is_new FROM %i WHERE user_id = %d AND component_name = %s AND component_action = %s ORDER BY id', buddypress()->notifications->table_name, $user_id, $args['component'], $args['action'] ) );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[] = $row->item_id . ':' . $row->secondary_item_id . ':' . $row->is_new;
	}
	return $out;
}

/**
 * Sends and returns the result and the reason of a refusal ('' when delivered).
 *
 * @param string $event     Event id.
 * @param int    $recipient Recipient.
 * @param array  $args      Arguments.
 * @return string 'delivered', 'not delivered' or the reason.
 */
function tn_notify( $event, $recipient, $args ) {
	$GLOBALS['tn_refused'] = array();
	$delivered             = buddy_extras_notify( $event, $recipient, $args );
	if ( $delivered ) {
		return 'delivered';
	}
	return empty( $GLOBALS['tn_refused'] ) ? 'not delivered' : $GLOBALS['tn_refused'][0];
}

/**
 * Sets the date of a member's notifications of an item (to order them).
 *
 * @param int    $user_id Member.
 * @param int    $item_id Item.
 * @param string $date    MySQL date.
 */
function tn_date( $user_id, $item_id, $date ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test sets the order of its rows.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET date_notified = %s WHERE user_id = %d AND item_id = %d', buddypress()->notifications->table_name, $date, $user_id, $item_id ) );
	bp_notifications_clear_all_for_user_cache( $user_id );
}

if ( ! function_exists( 'buddy_extras_notify' ) || ! function_exists( 'bp_activity_add' ) || ! bp_is_active( 'notifications' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity and notifications components.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

// BuddyPress keeps its own copy of the logged-in member.
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
// The refusals tested below are deliberate: no notices in debug.log.
add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
add_action(
	'buddy_extras_notification_refused',
	function ( $reason ) {
		$GLOBALS['tn_refused'][] = $reason;
	}
);

// The gates of the Visibility layer, built in parallel: a stub with the
// layer's filter when it is not there yet.
if ( ! function_exists( 'buddy_extras_can_interact' ) ) {
	/**
	 * Stub of the Visibility layer's gate.
	 *
	 * @param int    $actor_id  Actor.
	 * @param int    $target_id Target.
	 * @param string $context   Context.
	 * @return bool
	 */
	function buddy_extras_can_interact( $actor_id, $target_id, $context ) {
		return (bool) apply_filters( 'buddy_extras_can_interact', true, $actor_id, $target_id, $context );
	}
}
if ( ! function_exists( 'buddy_extras_member_hides' ) ) {
	/**
	 * Stub of the Visibility layer's mute and block gate.
	 *
	 * @param int $viewer_id Viewer.
	 * @param int $author_id Author.
	 * @return bool
	 */
	function buddy_extras_member_hides( $viewer_id, $author_id ) {
		return (bool) apply_filters( 'buddy_extras_member_hides', false, $viewer_id, $author_id );
	}
}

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
	'posts'      => array(),
	'events'     => array(),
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
	remove_all_filters( 'bp_is_active' );
	foreach ( array_reverse( $t_created['activities'] ) as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $t_created['posts'] as $id ) {
		wp_delete_post( $id, true );
	}
	$term = get_term_by( 'slug', 'buddy-extras-core-test', bp_get_email_tax_type() );
	if ( $term ) {
		wp_delete_term( $term->term_id, bp_get_email_tax_type() );
	}
	// Deleting the members deletes their notifications and preferences.
	foreach ( $t_created['users'] as $id ) {
		wp_delete_user( $id );
	}
	// But not their messages and invitations, nor the emails installed meanwhile.
	bx_put_site_back( $t_created['users'] );
	foreach ( $t_created['events'] as $event ) {
		buddy_extras_unregister_notification( $event );
	}
	foreach ( $t_backup as $name => $value ) {
		t_set_option( $name, $value );
	}
}
bx_note_site();
register_shutdown_function( 't_restore' );

try {
	t_set_option( BUDDY_EXTRAS_SETTINGS_OPTION, array( 'edit_activity' => true ) );

	$rita  = t_user( 'Rita' );
	$actor = array(
		1 => t_user( 'Ann' ),
		2 => t_user( 'Bob' ),
		3 => t_user( 'Cid' ),
		4 => t_user( 'Dee' ),
		5 => t_user( 'Eve' ),
	);

	// The test events' format: "<actors> did a test thing", linking to a
	// page about the item.
	$format = function ( $n ) {
		$text = sprintf( '%s did a test thing', buddy_extras_notification_actors_text( $n['actors'], $n['total'] ) );
		return array(
			'text' => $text,
			'link' => $n['item_id'] > 0 ? home_url( '/test-thing/' . $n['item_id'] . '/' ) : '',
		);
	};
	$label  = function () {
		return 'A member does a test thing';
	};

	/*
	 * -----------------------------------------------------------------------
	 * 1. Registering.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '1. Registering' );
	t_equals(
		true,
		buddy_extras_register_notification(
			'core_test',
			array(
				'label'     => $label,
				'format'    => $format,
				'group'     => true,
				'item_type' => 'activity',
			)
		),
		'register: a good event'
	);
	$t_created['events'][] = 'core_test';
	$registered            = buddy_extras_get_notification_event( 'core_test' );
	t_equals( array( 'buddy_extras', 'core_test', '', 'core_test' ), array( $registered['component'], $registered['action'], $registered['module'], $registered['context'] ), 'register: the defaults (component buddy_extras, action = event, no module, context = event)' );
	t_equals(
		array(
			'web'   => true,
			'email' => true,
		),
		$registered['default'],
		'register: on for both channels by default'
	);
	t_equals(
		false,
		buddy_extras_register_notification(
			'core_test',
			array(
				'label'  => $label,
				'format' => $format,
			)
		),
		'register: not twice'
	);
	t_equals(
		false,
		buddy_extras_register_notification(
			'Core-Test',
			array(
				'label'  => $label,
				'format' => $format,
			)
		),
		'register: not a bad id'
	);
	t_equals(
		false,
		buddy_extras_register_notification(
			str_repeat( 'a', 41 ),
			array(
				'label'  => $label,
				'format' => $format,
			)
		),
		'register: not a long id'
	);
	t_equals( false, buddy_extras_register_notification( 'core_test_noformat', array( 'label' => $label ) ), 'register: not without a format' );
	t_equals( false, buddy_extras_register_notification( 'core_test_nolabel', array( 'format' => $format ) ), 'register: not without a label' );
	buddy_extras_register_notification(
		'core_test_first',
		array(
			'label'     => $label,
			'format'    => $format,
			'component' => 'core_test_part',
			'action'    => 'core_test_done',
		)
	);
	$t_created['events'][] = 'core_test_first';
	t_equals(
		false,
		buddy_extras_register_notification(
			'core_test_clash',
			array(
				'label'     => $label,
				'format'    => $format,
				'component' => 'core_test_part',
				'action'    => 'core_test_done',
			)
		),
		'register: not the component and action of another event'
	);
	t_equals(
		false,
		buddy_extras_register_notification(
			'core_test_mailbad',
			array(
				'label'  => $label,
				'format' => $format,
				'email'  => '',
			)
		),
		'register: not an empty email type'
	);
	t_equals(
		false,
		buddy_extras_register_notification(
			'core_test_item',
			array(
				'label'     => $label,
				'format'    => $format,
				'item_type' => 'post',
			)
		),
		'register: not an unknown item type'
	);
	t_equals( null, buddy_extras_get_notification_event( 'core_test_noformat' ), 'register: a refused event is not there' );

	buddy_extras_register_notification(
		'core_test_module',
		array(
			'label'  => $label,
			'format' => $format,
			'module' => 'edit_activity',
		)
	);
	$t_created['events'][] = 'core_test_module';
	$core_test_on          = true;
	buddy_extras_register_notification(
		'core_test_cond',
		array(
			'label'  => $label,
			'format' => $format,
			'active' => function () use ( &$core_test_on ) {
				return $core_test_on;
			},
		)
	);
	$t_created['events'][] = 'core_test_cond';

	/*
	 * -----------------------------------------------------------------------
	 * 2. The checks of buddy_extras_notify(), in order.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '2. The checks, in order' );
	$post1 = tn_post( $actor[1] );
	$send  = array(
		'actor_id' => $actor[1],
		'item_id'  => $post1,
	);
	$no    = function () {
		return false;
	};
	$yes   = function () {
		return true;
	};

	t_equals( 'unknown', tn_notify( 'core_test_nothing', $rita, $send ), 'notify: not an unknown event' );
	t_equals( 'self', tn_notify( 'core_test', $actor[1], $send ), 'notify: not to the actor' );
	t_equals( 'self', tn_notify( 'core_test', 0, $send ), 'notify: not to nobody' );

	// The module is off.
	t_set_option( BUDDY_EXTRAS_SETTINGS_OPTION, array( 'edit_activity' => false ) );
	t_equals( 'inactive', tn_notify( 'core_test_module', $rita, $send ), 'notify: not while the event\'s module is off' );
	add_filter( 'buddy_extras_can_interact', $no );
	t_equals( 'self', tn_notify( 'core_test_module', $actor[1], $send ), 'notify: "self" comes before the module and the gate' );
	t_equals( 'inactive', tn_notify( 'core_test_module', $rita, $send ), 'notify: the module comes before the gate' );
	remove_filter( 'buddy_extras_can_interact', $no );
	t_set_option( BUDDY_EXTRAS_SETTINGS_OPTION, array( 'edit_activity' => true ) );
	t_equals( 'delivered', tn_notify( 'core_test_module', $rita, $send ), 'notify: delivered with the module on' );
	$core_test_on = false;
	t_equals( 'inactive', tn_notify( 'core_test_cond', $rita, $send ), 'notify: not while the event\'s own condition says no' );
	$core_test_on = true;

	// The gates.
	$contexts = array();
	$gate     = function ( $allowed, $actor_id, $target_id, $context ) use ( &$contexts ) {
		$contexts[] = array( $actor_id, $target_id, $context );
		return false;
	};
	add_filter( 'buddy_extras_can_interact', $gate, 10, 4 );
	t_equals( 'gate', tn_notify( 'core_test', $rita, $send ), 'notify: not when the gate says the actor may not reach the member' );
	t_equals( array( array( $actor[1], $rita, 'core_test' ) ), $contexts, 'notify: the gate gets the actor, the recipient and the event as context' );
	buddy_extras_notification_set_enabled( 'core_test', $rita, 'web', false );
	t_equals( 'gate', tn_notify( 'core_test', $rita, $send ), 'notify: the gate comes before the preference' );
	buddy_extras_notification_set_enabled( 'core_test', $rita, 'web', true );
	remove_filter( 'buddy_extras_can_interact', $gate, 10 );
	add_filter( 'buddy_extras_member_hides', $yes );
	t_equals( 'hidden', tn_notify( 'core_test', $rita, $send ), 'notify: not when the member muted or blocked the actor' );
	remove_filter( 'buddy_extras_member_hides', $yes );

	// The preference.
	buddy_extras_notification_set_enabled( 'core_test', $rita, 'web', false );
	t_equals( 'preference', tn_notify( 'core_test', $rita, $send ), 'notify: not when the member switched the event off' );
	add_filter( 'buddy_extras_notification_allowed', '__return_false' );
	t_equals( 'preference', tn_notify( 'core_test', $rita, $send ), 'notify: the preference comes before the filter' );
	buddy_extras_notification_set_enabled( 'core_test', $rita, 'web', true );

	// The filter, last.
	$filtered = array();
	$allowed  = function ( $allowed, $event, $recipient, $args, $channels ) use ( &$filtered ) {
		$filtered = array( $event, $recipient, $args['item_id'], $channels );
		return $allowed;
	};
	add_filter( 'buddy_extras_notification_allowed', $allowed, 20, 5 );
	t_equals( 'filter', tn_notify( 'core_test', $rita, $send ), 'notify: not when buddy_extras_notification_allowed says no' );
	t_equals( array( 'core_test', $rita, $post1, array( 'web' ) ), $filtered, 'notify: the filter gets the event, recipient, arguments and channels' );
	remove_filter( 'buddy_extras_notification_allowed', '__return_false' );
	remove_filter( 'buddy_extras_notification_allowed', $allowed, 20 );
	t_equals( array(), tn_rows( $rita, 'core_test' ), 'notify: nothing stored while refused' );

	/*
	 * -----------------------------------------------------------------------
	 * 3. What is stored.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '3. Stored' );
	t_equals( 'delivered', tn_notify( 'core_test', $rita, $send ), 'notify: delivered' );
	t_equals( array( $post1 . ':' . $actor[1] . ':1' ), tn_rows( $rita, 'core_test' ), 'stored: item, secondary item = actor, unread, under buddy_extras / core_test' );
	t_equals( 'not delivered', tn_notify( 'core_test', $rita, $send ), 'notify: BuddyPress refuses a duplicate unread one' );
	t_equals( 1, count( tn_rows( $rita, 'core_test' ) ), 'stored: once' );
	t_equals(
		'delivered',
		tn_notify(
			'core_test_cond',
			$rita,
			array(
				'actor_id'          => $actor[1],
				'item_id'           => $post1,
				'secondary_item_id' => 77,
			)
		),
		'notify: with a secondary item of its own'
	);
	t_equals( array( $post1 . ':77:1' ), tn_rows( $rita, 'core_test_cond' ), 'stored: the secondary item given' );
	t_assert( in_array( 'buddy_extras', bp_notifications_get_registered_components(), true ), 'components: buddy_extras is listed while one of its events is active' );

	/*
	 * -----------------------------------------------------------------------
	 * 4. The text: one, two and five actors, string and object.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '4. Text and grouping' );
	wp_set_current_user( $rita );
	buddy_extras_notification_mark_read( 'core_test_module', array( 'user_id' => $rita ) );
	buddy_extras_notification_mark_read( 'core_test_cond', array( 'user_id' => $rita ) );
	$first = BP_Notifications_Notification::get(
		array(
			'user_id'          => $rita,
			'component_action' => 'core_test',
		)
	);
	$nid   = $first ? (int) $first[0]->id : 0;
	$link1 = home_url( '/test-thing/' . $post1 . '/' );
	t_equals( '<a href="' . esc_url( $link1 ) . '">Ann Notetest did a test thing</a>', buddy_extras_notification_format_filter( 'core_test', $post1, $actor[1], 1, 'string', 'core_test', 'buddy_extras', $nid ), 'text: one actor, as a link' );
	t_equals(
		array(
			'text' => 'Ann Notetest did a test thing',
			'link' => $link1,
		),
		buddy_extras_notification_format_filter( 'core_test', $post1, $actor[1], 1, 'object', 'core_test', 'buddy_extras', $nid ),
		'text: one actor, object format'
	);
	t_equals( array( 'Ann Notetest did a test thing' ), bp_notifications_get_notifications_for_user( $rita, 'object' ) ? wp_list_pluck( bp_notifications_get_notifications_for_user( $rita, 'object' ), 'content' ) : array(), 'BuddyPress: the Toolbar\'s list (object format) has it' );
	t_equals( 'other', buddy_extras_notification_format_filter( 'other', $post1, $actor[1], 1, 'string', 'other', 'friends', 0 ), 'text: other components are left alone' );
	t_equals( 'core_test', buddy_extras_notification_format_filter( 'core_test', $post1, $actor[1], 1, 'string', 'core_test', 'some_plugin', 0 ), 'text: the same action of another component is left alone' );

	// Bob on a second post, later: "Bob and Ann" (newest first), grouped by BuddyPress.
	$post2 = tn_post( $actor[2] );
	buddy_extras_notify(
		'core_test',
		$rita,
		array(
			'actor_id' => $actor[2],
			'item_id'  => $post2,
		)
	);
	tn_date( $rita, $post1, '2026-01-01 10:00:00' );
	tn_date( $rita, $post2, '2026-01-01 11:00:00' );
	$listed = bp_notifications_get_notifications_for_user( $rita, 'string' );
	t_equals( 1, is_array( $listed ) ? count( $listed ) : 0, 'grouping: BuddyPress lists the two as one' );
	t_assert( is_array( $listed ) && 1 === preg_match( '/>Bob Notetest and Ann Notetest did a test thing</', $listed[0] ), 'grouping: "Bob and Ann", newest first (' . wp_json_encode( $listed ) . ')' );
	$objects = bp_notifications_get_notifications_for_user( $rita, 'object' );
	t_equals( 'Bob Notetest and Ann Notetest did a test thing', is_array( $objects ) ? $objects[0]->content : '', 'grouping: the object format too' );

	// Five actors: "Eve, Dee and 3 others".
	$items = array(
		1 => $post1,
		2 => $post2,
	);
	for ( $i = 3; $i <= 5; $i++ ) {
		$items[ $i ] = tn_post( $actor[ $i ] );
		buddy_extras_notify(
			'core_test',
			$rita,
			array(
				'actor_id' => $actor[ $i ],
				'item_id'  => $items[ $i ],
			)
		);
		tn_date( $rita, $items[ $i ], '2026-01-01 1' . ( $i + 1 ) . ':00:00' );
	}
	$listed = bp_notifications_get_notifications_for_user( $rita, 'string' );
	t_assert( is_array( $listed ) && 1 === count( $listed ) && 1 === preg_match( '/>Eve Notetest, Dee Notetest and 3 others did a test thing</', $listed[0] ), 'grouping: five actors (' . wp_json_encode( $listed ) . ')' );
	t_equals( array( $actor[5], $actor[4], $actor[3], $actor[2], $actor[1] ), buddy_extras_notification_unread_actors( 'core_test', $rita ), 'grouping: the actors, newest first' );

	// The sentence.
	t_equals( '', buddy_extras_notification_actors_text( array() ), 'actors: nobody' );
	t_equals( 'Ann Notetest', buddy_extras_notification_actors_text( array( $actor[1] ) ), 'actors: one' );
	t_equals( 'Ann Notetest and Bob Notetest', buddy_extras_notification_actors_text( array( $actor[1], $actor[2] ) ), 'actors: two' );
	t_equals( 'Ann Notetest, Bob Notetest and Cid Notetest', buddy_extras_notification_actors_text( array( $actor[1], $actor[2], $actor[3] ) ), 'actors: three are named' );
	t_equals( 'Ann Notetest, Bob Notetest and 3 others', buddy_extras_notification_actors_text( array_values( $actor ) ), 'actors: five' );
	t_equals( 'Ann Notetest, Bob Notetest and 1 other', buddy_extras_notification_actors_text( array( $actor[1], $actor[2] ), 3 ), 'actors: "1 other", singular' );
	t_equals( 'Ann Notetest and 1 other', buddy_extras_notification_actors_text( array( $actor[1] ), 2 ), 'actors: one named of two' );
	t_equals( 'Ann Notetest and 4 others', buddy_extras_notification_actors_text( array( $actor[1], $actor[1] ), 5 ), 'actors: repeated ids count once' );

	/*
	 * -----------------------------------------------------------------------
	 * 5. Marking read and deleting.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '5. Read and delete' );
	t_equals( false, buddy_extras_notification_mark_read( 'core_test', array() ), 'read: not without an item, actor or member' );
	t_equals( false, buddy_extras_notification_delete( 'core_test', array() ), 'delete: not without an item, actor or member' );
	t_equals( false, buddy_extras_notification_delete( 'core_test_nothing', array( 'item_id' => $post1 ) ), 'delete: not an unknown event' );

	buddy_extras_notification_mark_read(
		'core_test',
		array(
			'user_id' => $rita,
			'item_id' => $items[1],
		)
	);
	t_equals( $items[1] . ':' . $actor[1] . ':0', tn_rows( $rita, 'core_test' )[0], 'read: by item' );
	t_equals( $items[2] . ':' . $actor[2] . ':1', tn_rows( $rita, 'core_test' )[1], 'read: the others stay unread' );
	buddy_extras_notification_mark_read( 'core_test', array( 'actor_id' => $actor[2] ) );
	t_equals( $items[2] . ':' . $actor[2] . ':0', tn_rows( $rita, 'core_test' )[1], 'read: by actor' );
	buddy_extras_notification_mark_read( 'core_test', array( 'actor_id' => $actor[2] ), true );
	t_equals( $items[2] . ':' . $actor[2] . ':1', tn_rows( $rita, 'core_test' )[1], 'read: and unread again' );
	buddy_extras_notification_mark_item_viewed( 'activity', $items[3], $rita );
	t_equals( $items[3] . ':' . $actor[3] . ':0', tn_rows( $rita, 'core_test' )[2], 'read: the member viewed the item' );
	do_action( 'bp_activity_screen_single_activity_permalink', new BP_Activity_Activity( $items[4] ), true );
	t_equals( $items[4] . ':' . $actor[4] . ':0', tn_rows( $rita, 'core_test' )[3], 'read: on the activity\'s page' );
	t_equals( $items[5] . ':' . $actor[5] . ':1', tn_rows( $rita, 'core_test' )[4], 'read: not another activity' );

	buddy_extras_notification_delete(
		'core_test',
		array(
			'user_id' => $rita,
			'item_id' => $items[5],
		)
	);
	t_equals( 4, count( tn_rows( $rita, 'core_test' ) ), 'delete: by member and item' );
	buddy_extras_notification_delete( 'core_test', array( 'secondary_item_id' => $actor[4] ) );
	t_equals( 3, count( tn_rows( $rita, 'core_test' ) ), 'delete: by actor' );

	// A deleted activity takes its notifications, also while the event's
	// module is off.
	$module_post = tn_post( $actor[3] );
	buddy_extras_notify(
		'core_test_module',
		$rita,
		array(
			'actor_id' => $actor[3],
			'item_id'  => $module_post,
		)
	);
	buddy_extras_unregister_notification( 'core_test_module' );
	buddy_extras_register_notification(
		'core_test_module',
		array(
			'label'     => $label,
			'format'    => $format,
			'module'    => 'edit_activity',
			'item_type' => 'activity',
		)
	);
	t_equals( 2, count( tn_rows( $rita, 'core_test_module' ) ), 'cleanup: two notifications before' );
	t_set_option( BUDDY_EXTRAS_SETTINGS_OPTION, array( 'edit_activity' => false ) );
	bp_activity_delete( array( 'id' => $module_post ) );
	t_equals( array( $post1 . ':' . $actor[1] . ':0' ), tn_rows( $rita, 'core_test_module' ), 'cleanup: the deleted activity\'s notification is gone with the module off' );
	bp_activity_delete( array( 'id' => $items[3] ) );
	t_equals( 2, count( tn_rows( $rita, 'core_test' ) ), 'cleanup: and of the event that was on' );
	t_set_option( BUDDY_EXTRAS_SETTINGS_OPTION, array( 'edit_activity' => true ) );

	// An inactive event that shares the component of an active one is hidden.
	$core_test_on = false;
	bp_notifications_mark_notifications_by_item_id( $rita, $post1, 'buddy_extras', 'core_test_cond', false, 1 );
	t_equals( array( $post1 . ':77:1' ), tn_rows( $rita, 'core_test_cond' ), 'hidden: an unread notification of an inactive event is stored' );
	$listed = bp_notifications_get_notifications_for_user( $rita, 'object' );
	t_equals( array( 'core_test' ), is_array( $listed ) ? wp_list_pluck( $listed, 'component_action' ) : array(), 'hidden: but not listed' );
	t_equals( 1, (int) bp_notifications_get_unread_notification_count( $rita ), 'hidden: nor counted (one unread of core_test)' );
	$core_test_on = true;
	bp_notifications_clear_all_for_user_cache( $rita );
	t_equals( 2, (int) bp_notifications_get_unread_notification_count( $rita ), 'hidden: counted again once active' );

	/*
	 * -----------------------------------------------------------------------
	 * 6. Preferences.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '6. Preferences' );
	$ann = $actor[1];
	t_equals( true, buddy_extras_notification_enabled( 'core_test', $ann, 'web' ), 'preference: on by default' );
	t_equals( false, buddy_extras_notification_enabled( 'core_test', $ann, 'email' ), 'preference: no email for an event without one' );
	t_equals( false, buddy_extras_notification_enabled( 'core_test', $ann, 'sms' ), 'preference: not an unknown channel' );
	t_equals( false, buddy_extras_notification_enabled( 'core_test_nothing', $ann, 'web' ), 'preference: not an unknown event' );
	t_equals( true, buddy_extras_notification_set_enabled( 'core_test', $ann, 'web', false ), 'preference: saved' );
	t_equals( 'no', get_user_meta( $ann, 'buddy_extras_notify_core_test_web', true ), 'preference: stored as buddy_extras_notify_<event>_<channel> = no' );
	t_equals( false, buddy_extras_notification_enabled( 'core_test', $ann, 'web' ), 'preference: read back' );
	update_user_meta( $ann, 'buddy_extras_notify_core_test_web', 'maybe' );
	t_equals( true, buddy_extras_notification_enabled( 'core_test', $ann, 'web' ), 'preference: a value other than yes/no is the default' );
	buddy_extras_register_notification(
		'core_test_off',
		array(
			'label'   => $label,
			'format'  => $format,
			'default' => array( 'web' => false ),
		)
	);
	$t_created['events'][] = 'core_test_off';
	t_equals( false, buddy_extras_notification_enabled( 'core_test_off', $ann, 'web' ), 'preference: the event\'s default' );
	t_equals( 'preference', tn_notify( 'core_test_off', $ann, array( 'actor_id' => $rita ) ), 'preference: an event off by default is not sent' );
	buddy_extras_notification_set_enabled( 'core_test_off', $ann, 'web', true );
	t_equals( 'delivered', tn_notify( 'core_test_off', $ann, array( 'actor_id' => $rita ) ), 'preference: until the member switches it on' );

	// Without an active event with an email, the Settings > Email section is not hooked.
	remove_action( 'bp_notification_settings', 'buddy_extras_notification_settings_section', 20 );
	t_equals( array(), buddy_extras_notification_email_events(), 'settings: no event with an email yet' );
	buddy_extras_notification_settings_hook();
	t_equals( false, has_action( 'bp_notification_settings', 'buddy_extras_notification_settings_section' ), 'settings: so the section is not hooked' );

	/*
	 * -----------------------------------------------------------------------
	 * 7. A test event with an email: the section, saving, the email.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '7. Email' );
	$mail_on = true;
	buddy_extras_register_notification(
		'core_test_mail',
		array(
			'label'        => function () {
				return 'A member mails a test thing';
			},
			'format'       => $format,
			'module'       => 'edit_activity',
			'active'       => function () use ( &$mail_on ) {
				return $mail_on;
			},
			'email'        => 'buddy-extras-core-test',
			'email_schema' => function () {
				return array(
					'post_title'   => '[{{{site.name}}}] {{actor.name}} did a test thing',
					'post_content' => '{{actor.name}} did a test thing: <a href="{{{thing.url}}}">see it</a>.',
					'post_excerpt' => '{{actor.name}} did a test thing: {{{thing.url}}}',
					'description'  => 'A member did a test thing (Buddy Extras test).',
				);
			},
			'email_tokens' => function ( $delivery ) {
				return array( 'thing.url' => home_url( '/test-thing/' . $delivery['item_id'] . '/' ) );
			},
		)
	);
	$t_created['events'][] = 'core_test_mail';
	t_equals( array( 'edit_activity' => array( 'core_test_mail' ) ), buddy_extras_notification_email_events(), 'settings: the event with an email is listed under its module' );
	$mail_on = false;
	t_equals( array(), buddy_extras_notification_email_events(), 'settings: not while the event is inactive' );
	$mail_on = true;
	buddy_extras_notification_settings_hook();
	t_equals( 20, has_action( 'bp_notification_settings', 'buddy_extras_notification_settings_section' ), 'settings: the section is hooked' );

	$key = 'buddy_extras_notify_core_test_mail_email';
	ob_start();
	buddy_extras_notification_settings_section();
	$section = ob_get_clean();
	t_assert( false !== strpos( $section, '<table class="notification-settings" id="buddy-extras-edit-activity-notification-settings">' ), 'settings: a table like BuddyPress\'s' );
	t_assert( false !== strpos( $section, '<th class="title">Edit Activity</th>' ), 'settings: titled with the module' );
	t_assert( false !== strpos( $section, 'A member mails a test thing' ), 'settings: the event\'s label' );
	t_assert( 1 === preg_match( '/name="notifications\[' . $key . '\]" id="[^"]+-yes" value="yes"\s+checked=/', $section ), 'settings: Yes is checked by default' );
	t_assert( in_array( $key, bp_settings_get_registered_notification_keys(), true ), 'settings: BuddyPress knows the key' );

	// BuddyPress's own handler saves it.
	bp_settings_update_notification_settings( $rita, array( $key => 'no' ) );
	t_equals( 'no', bp_get_user_meta( $rita, $key, true ), 'settings: saved by BuddyPress' );
	t_equals( false, buddy_extras_notification_enabled( 'core_test_mail', $rita, 'email' ), 'settings: the preference is off' );

	// The email: captured, never sent.
	add_filter( 'bp_email_use_wp_mail', '__return_true' );
	add_filter(
		'pre_wp_mail',
		function ( $short, $atts ) {
			$GLOBALS['tn_mails'][] = $atts;
			return true;
		},
		10,
		2
	);
	$mail_post  = tn_post( $actor[2] );
	$deliveries = array();
	$spy        = function ( $deliverer, $delivery ) use ( &$deliveries ) {
		$deliveries[] = $delivery['channels'];
		return $deliverer;
	};
	add_filter( 'buddy_extras_notification_deliverer', $spy, 10, 2 );
	t_equals(
		'delivered',
		tn_notify(
			'core_test_mail',
			$rita,
			array(
				'actor_id' => $actor[2],
				'item_id'  => $mail_post,
			)
		),
		'email off: still delivered on the web'
	);
	t_equals( array( array( 'web' ) ), $deliveries, 'email off: only the web channel' );
	t_equals( array(), $GLOBALS['tn_mails'], 'email off: no email' );

	bp_settings_update_notification_settings( $rita, array( $key => 'yes' ) );
	$GLOBALS['tn_mails']  = array();
	$deliveries           = array();
	$email_id             = buddy_extras_notification_install_email( 'core_test_mail' );
	$t_created['posts'][] = $email_id;
	t_assert( $email_id > 0, 'email: installed' );
	t_equals( $email_id, buddy_extras_notification_install_email( 'core_test_mail' ), 'email: installed once' );
	$situation = get_term_by( 'slug', 'buddy-extras-core-test', bp_get_email_tax_type() );
	t_equals( 'A member did a test thing (Buddy Extras test).', $situation ? $situation->description : '', 'email: its situation, with the description' );
	t_assert( ! is_wp_error( bp_get_email( 'buddy-extras-core-test' ) ), 'email: BuddyPress finds it' );
	buddy_extras_notification_delete( 'core_test_mail', array( 'user_id' => $rita ) );
	t_equals(
		'delivered',
		tn_notify(
			'core_test_mail',
			$rita,
			array(
				'actor_id' => $actor[2],
				'item_id'  => $mail_post,
			)
		),
		'email on: delivered'
	);
	t_equals( array( array( 'web', 'email' ) ), $deliveries, 'email on: both channels' );
	t_equals( 1, count( $GLOBALS['tn_mails'] ), 'email on: one email' );
	$mail = $GLOBALS['tn_mails'] ? $GLOBALS['tn_mails'][0] : array();
	t_equals( 'bcx-ntf-rita@example.invalid', isset( $mail['to'] ) ? $mail['to'] : '', 'email: to the member' );
	t_assert( isset( $mail['subject'] ) && false !== strpos( $mail['subject'], 'Bob Notetest did a test thing' ), 'email: the subject with the actor\'s name (' . ( isset( $mail['subject'] ) ? $mail['subject'] : '' ) . ')' );
	t_assert( isset( $mail['message'] ) && false !== strpos( $mail['message'], home_url( '/test-thing/' . $mail_post . '/' ) ), 'email: the event\'s own token' );

	// Web off, email on: the email alone.
	buddy_extras_notification_set_enabled( 'core_test_mail', $rita, 'web', false );
	buddy_extras_notification_delete( 'core_test_mail', array( 'user_id' => $rita ) );
	$GLOBALS['tn_mails'] = array();
	t_equals(
		'delivered',
		tn_notify(
			'core_test_mail',
			$rita,
			array(
				'actor_id' => $actor[2],
				'item_id'  => $mail_post,
			)
		),
		'web off: delivered by email'
	);
	t_equals( array(), tn_rows( $rita, 'core_test_mail' ), 'web off: nothing stored' );
	t_equals( 1, count( $GLOBALS['tn_mails'] ), 'web off: the email' );
	buddy_extras_notification_set_enabled( 'core_test_mail', $rita, 'email', false );
	t_equals(
		'preference',
		tn_notify(
			'core_test_mail',
			$rita,
			array(
				'actor_id' => $actor[2],
				'item_id'  => $mail_post,
			)
		),
		'both off: not delivered'
	);

	// A missing email is installed when it is first sent.
	wp_delete_post( $email_id, true );
	wp_cache_flush();
	buddy_extras_notification_set_enabled( 'core_test_mail', $rita, 'email', true );
	$GLOBALS['tn_mails'] = array();
	t_equals(
		'delivered',
		tn_notify(
			'core_test_mail',
			$rita,
			array(
				'actor_id' => $actor[2],
				'item_id'  => $mail_post,
			)
		),
		'email: sent after its post was deleted'
	);
	t_equals( 1, count( $GLOBALS['tn_mails'] ), 'email: installed again and sent' );
	$t_created['posts'][] = buddy_extras_notification_install_email( 'core_test_mail' );
	remove_filter( 'buddy_extras_notification_deliverer', $spy, 10 );

	/*
	 * -----------------------------------------------------------------------
	 * 8. The deliverer can be replaced (a queue).
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '8. Deliverer' );
	$queue           = array();
	$queue_deliverer = function () use ( &$queue ) {
		return function ( $delivery ) use ( &$queue ) {
			$queue[] = $delivery;
			return true;
		};
	};
	add_filter( 'buddy_extras_notification_deliverer', $queue_deliverer );
	$queued_post = tn_post( $actor[5] );
	t_equals(
		'delivered',
		tn_notify(
			'core_test',
			$ann,
			array(
				'actor_id' => $actor[5],
				'item_id'  => $queued_post,
			)
		),
		'deliverer: the replacement answers'
	);
	remove_filter( 'buddy_extras_notification_deliverer', $queue_deliverer );
	t_equals( array(), tn_rows( $ann, 'core_test' ), 'deliverer: nothing stored by the default one' );
	t_equals( 1, count( $queue ), 'deliverer: the delivery is queued' );
	$queued = $queue ? $queue[0] : array();
	unset( $queued['date'] );
	t_equals(
		array(
			'event'             => 'core_test',
			'recipient_id'      => $ann,
			'actor_id'          => $actor[5],
			'item_id'           => $queued_post,
			'secondary_item_id' => $actor[5],
			'channels'          => array( 'web' ),
		),
		$queued,
		'deliverer: the delivery array'
	);
	t_equals( true, buddy_extras_notification_deliver_now( $queue[0] ), 'deliverer: delivered later from the queue' );
	t_equals( array( $queued_post . ':' . $actor[5] . ':1' ), tn_rows( $ann, 'core_test' ), 'deliverer: stored then' );

	/*
	 * -----------------------------------------------------------------------
	 * 9. Without BuddyPress's Notifications component.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '9. Without the Notifications component' );
	$off = function ( $active, $component ) {
		return 'notifications' === $component ? false : $active;
	};
	add_filter( 'bp_is_active', $off, 10, 2 );
	t_equals( false, buddy_extras_notifications_available(), 'off: not available' );
	t_equals(
		'unavailable',
		tn_notify(
			'core_test',
			$ann,
			array(
				'actor_id' => $actor[4],
				'item_id'  => $queued_post,
			)
		),
		'off: notify returns false'
	);
	t_equals( false, buddy_extras_notification_delete( 'core_test', array( 'user_id' => $ann ) ), 'off: delete does nothing' );
	t_equals( false, buddy_extras_notification_mark_read( 'core_test', array( 'user_id' => $ann ) ), 'off: mark read does nothing' );
	t_equals( false, buddy_extras_notification_mark_item_viewed( 'activity', $queued_post, $ann ), 'off: viewing does nothing' );
	remove_action( 'bp_notification_settings', 'buddy_extras_notification_settings_section', 20 );
	buddy_extras_notification_settings_hook();
	t_equals( false, has_action( 'bp_notification_settings', 'buddy_extras_notification_settings_section' ), 'off: no Settings > Email section' );
	$GLOBALS['tn_mails'] = array();
	t_equals( false, buddy_extras_notification_deliver_now( $queue[0] ), 'off: the deliverer does nothing' );
	t_equals( array(), $GLOBALS['tn_mails'], 'off: no email' );
	remove_filter( 'bp_is_active', $off, 10 );
	t_equals( array( $queued_post . ':' . $actor[5] . ':1' ), tn_rows( $ann, 'core_test' ), 'off: nothing was touched' );
} catch ( Throwable $e ) {
	t_assert( false, 'Uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

t_restore();

WP_CLI::log( sprintf( '%d passed, %d failed', $t_passes, count( $t_failures ) ) );
// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( count( $t_failures ) . ' notification check(s) failed.' );
}
WP_CLI::success( 'Notifications service checks passed.' );
