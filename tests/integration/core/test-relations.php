<?php
/**
 * Integration test for the relations layer (includes/core/relations/,
 * docs/foundation/relations.md): the tables, every API function and its
 * refusals, uniqueness, multi-valued types, counts and lists with paging,
 * priming (counted queries), cache invalidation, the actions, cleanup of
 * deleted members, activity items and comments, the personal data exporters
 * and eraser, the likes mirror and its backfill (stale ids, twice, resumed),
 * and that uninstall.php leaves the tables alone.
 *
 * Run through tests/integration/run.sh (wp eval-file) with BuddyPress's
 * activity component active. It creates its own members and posts and
 * removes them, and puts back every option it touches.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The test reads the tables directly to check them.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $t_created, $t_backup, $t_restored, $t_events, $wpdb;

$t_failures = array();
$t_passes   = 0;
$t_created  = array(
	'users'      => array(),
	'activities' => array(),
);
$t_events   = array();
$t_restored = false;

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
 * @param string $name Short name.
 * @return int
 */
function trl_user( $name ) {
	global $t_created;
	$login = 'bcx-rel-' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => 'Relations ' . $name,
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
 * Creates an activity update.
 *
 * @param int $user_id Author.
 * @return int
 */
function trl_post( $user_id ) {
	global $t_created;
	$id                        = (int) bp_activity_add(
		array(
			'user_id'   => $user_id,
			'component' => 'activity',
			'type'      => 'activity_update',
			'content'   => 'Relations test post',
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * Creates a comment on an activity update.
 *
 * @param int $activity_id Post.
 * @param int $user_id     Author.
 * @return int
 */
function trl_comment( $activity_id, $user_id ) {
	global $t_created;
	$id                        = (int) bp_activity_new_comment(
		array(
			'activity_id' => $activity_id,
			'parent_id'   => $activity_id,
			'content'     => 'Relations test comment',
			'user_id'     => $user_id,
		)
	);
	$t_created['activities'][] = $id;
	return $id;
}

/**
 * Content rows of a member, as "object_type:object_id:type:value".
 *
 * @param int $user_id Member.
 * @return string[]
 */
function trl_rows( $user_id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT object_type, object_id, type, value FROM %i WHERE user_id = %d ORDER BY id', Buddy_Extras_Relations_Schema::content_table(), $user_id ) );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[] = $row->object_type . ':' . (int) $row->object_id . ':' . $row->type . ':' . $row->value;
	}
	return $out;
}

/**
 * How many content rows an object has.
 *
 * @param int $object_id Object id.
 * @return int
 */
function trl_object_rows( $object_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE object_id = %d AND object_type IN ( %s, %s )', Buddy_Extras_Relations_Schema::content_table(), $object_id, 'activity', 'activity_comment' ) );
}

/**
 * How many member rows involve a member, either side.
 *
 * @param int $user_id Member.
 * @return int
 */
function trl_member_rows( $user_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d OR target_id = %d', Buddy_Extras_Relations_Schema::member_table(), $user_id, $user_id ) );
}

/**
 * Records the layer's actions.
 *
 * @param string $name Action.
 * @return callable
 */
function trl_listener( $name ) {
	return function () use ( $name ) {
		global $t_events;
		$t_events[] = $name . ' ' . implode( ',', array_map( 'strval', array_map( 'wp_json_encode', func_get_args() ) ) );
	};
}

/**
 * Runs an exporter through all its pages.
 *
 * @param string $key   Exporter key.
 * @param string $email Email address.
 * @return array<int, array<string, mixed>>
 */
function trl_export( $key, $email ) {
	$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
	$items     = array();
	$page      = 1;
	do {
		$result = call_user_func( $exporters[ $key ]['callback'], $email, $page );
		++$page;
		$items = array_merge( $items, $result['data'] );
	} while ( ! $result['done'] && $page < 50 );
	return $items;
}

/**
 * Runs the eraser until it is done.
 *
 * @param string $email Email address.
 * @return array{calls: int, removed: bool}
 */
function trl_erase( $email ) {
	$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
	$out     = array(
		'calls'   => 0,
		'removed' => false,
	);
	do {
		$result = call_user_func( $erasers['buddy-extras-relations']['callback'], $email, $out['calls'] + 1 );
		++$out['calls'];
		$out['removed'] = $out['removed'] || $result['items_removed'];
	} while ( ! $result['done'] && $out['calls'] < 50 );
	return $out;
}

/**
 * Puts the options back and removes what the test created.
 */
function t_restore() {
	global $t_backup, $t_created, $t_restored, $wpdb;
	if ( $t_restored ) {
		return;
	}
	$t_restored = true;

	foreach ( array_reverse( $t_created['activities'] ) as $activity_id ) {
		if ( $activity_id ) {
			bp_activity_delete( array( 'id' => $activity_id ) );
		}
	}
	foreach ( $t_created['users'] as $user_id ) {
		if ( get_userdata( $user_id ) ) {
			wp_delete_user( $user_id );
		}
	}
	foreach ( $t_backup['site'] as $name => $value ) {
		if ( null === $value ) {
			delete_site_option( $name );
		} else {
			update_site_option( $name, $value );
		}
	}
	foreach ( $t_backup['options'] as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	foreach ( $t_backup['favorites'] as $user_id => $value ) {
		update_user_meta( $user_id, 'bp_favorite_activities', $value );
	}
	delete_transient( Buddy_Extras_Migration::LOCK );
	Buddy_Extras_Relations::unregister_type( 'member', 'bxt-follow' );
	wp_cache_flush();
}

if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) ) {
	WP_CLI::error( 'The relations tests need BuddyPress with the activity component.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

$t_backup = array(
	'site'      => array(),
	'options'   => array(),
	'favorites' => array(),
);
foreach ( array( Buddy_Extras_Likes_Backfill::CURSOR_OPTION, Buddy_Extras_Likes_Backfill::DONE_OPTION, Buddy_Extras_Relations_Schema::SCHEMA_OPTION ) as $name ) {
	$t_backup['site'][ $name ] = get_site_option( $name, null );
}
foreach ( array( Buddy_Extras_Migration::VERSION_OPTION, Buddy_Extras_Migration::LOG_OPTION ) as $name ) {
	$t_backup['options'][ $name ] = get_option( $name, null );
}
register_shutdown_function( 't_restore' );

try {
	/*
	 * -----------------------------------------------------------------------
	 * 1. Schema.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '1. Schema' );
	t_equals( 7, Buddy_Extras_Migration::DB_VERSION, 'the data version is 7' );
	t_assert( Buddy_Extras_Relations_Schema::tables_exist(), 'both tables exist' );
	t_assert( buddy_extras_relations_ready(), 'ready() says so' );
	t_equals( bp_core_get_table_prefix() . 'buddy_extras_member_relations', Buddy_Extras_Relations_Schema::member_table(), 'member table has BuddyPress\'s prefix' );
	t_equals( bp_core_get_table_prefix() . 'buddy_extras_content_relations', Buddy_Extras_Relations_Schema::content_table(), 'content table has BuddyPress\'s prefix' );
	t_equals( array(), Buddy_Extras_Relations_Schema::install(), 'a second install changes nothing' );
	$queries = $wpdb->num_queries;
	buddy_extras_relations_ready();
	t_equals( $queries, $wpdb->num_queries, 'ready() asks no query' );

	/*
	 * -----------------------------------------------------------------------
	 * 2. Types.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '2. Types' );
	t_equals( false, buddy_extras_register_relation_type( 'group', 'bxt-x' ), 'unknown kind refused' );
	t_equals( false, buddy_extras_register_relation_type( 'member', 'Bad Type' ), 'invalid name refused' );
	t_equals( false, buddy_extras_register_relation_type( 'member', str_repeat( 'a', 21 ) ), 'name over 20 characters refused' );
	t_equals( false, buddy_extras_register_relation_type( 'content', 'bxt-none' ), 'content type without object types refused' );
	t_assert( buddy_extras_register_relation_type( 'member', 'bxt-follow' ), 'member type registered' );
	t_assert( buddy_extras_register_relation_type( 'member', 'bxt-self', array( 'self' => true ) ), 'member type allowing oneself registered' );
	t_assert(
		buddy_extras_register_relation_type(
			'content',
			'bxt-react',
			array(
				'multiple'     => true,
				'object_types' => array( 'activity', 'activity_comment' ),
			)
		),
		'multi-valued content type registered'
	);
	t_assert( buddy_extras_register_relation_type( 'content', 'bxt-mark', array( 'object_types' => array( 'activity' ) ) ), 'single-valued content type registered' );
	t_assert( null !== buddy_extras_get_relation_type( 'content', 'like' ), 'like is registered by the layer' );
	t_equals( array( 'activity', 'activity_comment' ), buddy_extras_get_relation_type( 'content', 'like' )['object_types'], 'like applies to items and comments' );

	$ann = trl_user( 'ann' );
	$ben = trl_user( 'ben' );
	$cal = trl_user( 'cat' );
	$dan = trl_user( 'dan' );
	$p1  = trl_post( $ben );
	$com = trl_comment( $p1, $cal );

	foreach ( array( 'buddy_extras_member_relation_added', 'buddy_extras_member_relation_removed', 'buddy_extras_content_relation_set', 'buddy_extras_content_relation_removed' ) as $hook ) {
		add_action( $hook, trl_listener( $hook ), 10, 6 );
	}

	/*
	 * -----------------------------------------------------------------------
	 * 3. Member relations.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '3. Member relations' );
	$t_events = array();
	t_equals( false, buddy_extras_member_relation_add( $ann, $ben, 'bxt-unknown' ), 'unknown type refused' );
	t_equals( false, buddy_extras_member_relation_add( $ann, $ann, 'bxt-follow' ), 'a relation to oneself refused' );
	t_equals( true, buddy_extras_member_relation_add( $ann, $ann, 'bxt-self' ), 'a relation to oneself where the type allows it' );
	t_equals( false, buddy_extras_member_relation_add( $ann, 0, 'bxt-follow' ), 'no target refused' );
	t_equals( false, buddy_extras_member_relation_exists( $ann, $ben, 'bxt-follow' ), 'exists: not yet' );
	t_equals( true, buddy_extras_member_relation_add( $ann, $ben, 'bxt-follow' ), 'add' );
	t_equals( true, buddy_extras_member_relation_exists( $ann, $ben, 'bxt-follow' ), 'exists after add (cache updated)' );
	t_equals( false, buddy_extras_member_relation_exists( $ben, $ann, 'bxt-follow' ), 'the other direction is separate' );
	t_equals( true, buddy_extras_member_relation_add( $ann, $ben, 'bxt-follow' ), 'adding again is fine' );
	t_equals( 1, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND target_id = %d', Buddy_Extras_Relations_Schema::member_table(), $ann, $ben ) ), 'unique: one row' );
	t_equals( 2, count( preg_grep( '/^buddy_extras_member_relation_added /', $t_events ) ), 'added fired once per new row' );

	$veto = function ( $allowed, $user_id, $target_id ) use ( $dan ) {
		return $target_id === $dan ? false : $allowed;
	};
	add_filter( 'buddy_extras_member_relation_allowed', $veto, 10, 3 );
	t_equals( false, buddy_extras_member_relation_add( $ann, $dan, 'bxt-follow' ), 'the filter vetoes' );
	remove_filter( 'buddy_extras_member_relation_allowed', $veto, 10 );
	t_equals( false, buddy_extras_member_relation_exists( $ann, $dan, 'bxt-follow' ), 'nothing stored after a veto' );

	t_equals( 0, buddy_extras_member_relation_count( $cal, 'bxt-follow', 'from' ), 'count before (cached)' );
	buddy_extras_member_relation_add( $ann, $cal, 'bxt-follow' );
	buddy_extras_member_relation_add( $ben, $cal, 'bxt-follow' );
	buddy_extras_member_relation_add( $dan, $cal, 'bxt-follow' );
	buddy_extras_member_relation_add( $cal, $ann, 'bxt-follow' );
	t_equals( 3, buddy_extras_member_relation_count( $cal, 'bxt-follow', 'from' ), 'followers counted (cache invalidated)' );
	t_equals( 2, buddy_extras_member_relation_count( $ann, 'bxt-follow', 'to' ), 'followings counted' );
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET date_recorded = %s WHERE user_id = %d AND target_id = %d', Buddy_Extras_Relations_Schema::member_table(), '2020-01-01 00:00:00', $ann, $cal ) );
	Buddy_Extras_Relations::flush_cache();
	t_equals( array( $dan, $ben, $ann ), buddy_extras_member_relation_ids( $cal, 'bxt-follow', 'from' ), 'followers newest first' );
	t_equals( array( $dan, $ben ), buddy_extras_member_relation_ids( $cal, 'bxt-follow', 'from', array( 'per_page' => 2 ) ), 'followers page 1' );
	t_equals(
		array( $ann ),
		buddy_extras_member_relation_ids(
			$cal,
			'bxt-follow',
			'from',
			array(
				'per_page' => 2,
				'page'     => 2,
			)
		),
		'followers page 2'
	);
	t_equals( array( $ben, $cal ), buddy_extras_member_relation_ids( $ann, 'bxt-follow', 'to' ), 'followings newest first' );

	// Priming: mutual checks for a page of members in one query.
	wp_cache_flush();
	buddy_extras_relations_ready(); // Loads the options again (the flush emptied them).
	$queries = $wpdb->num_queries;
	buddy_extras_member_relations_prime( $ann, array( $ben, $cal, $dan ), array( 'bxt-follow' ) );
	t_equals( 1, $wpdb->num_queries - $queries, 'prime: one query' );
	$queries = $wpdb->num_queries;
	$mutual  = array();
	foreach ( array( $ben, $cal, $dan ) as $member ) {
		$mutual[] = buddy_extras_member_relation_exists( $ann, $member, 'bxt-follow' ) && buddy_extras_member_relation_exists( $member, $ann, 'bxt-follow' );
	}
	t_equals( array( false, true, false ), $mutual, 'prime: mutual follows' );
	t_equals( 0, $wpdb->num_queries - $queries, 'prime: the loop asks no query' );

	$t_events = array();
	t_equals( true, buddy_extras_member_relation_remove( $ann, $cal, 'bxt-follow' ), 'remove' );
	t_equals( false, buddy_extras_member_relation_exists( $ann, $cal, 'bxt-follow' ), 'gone after remove (cache invalidated)' );
	t_equals( true, buddy_extras_member_relation_exists( $cal, $ann, 'bxt-follow' ), 'the other direction stays' );
	t_equals( array( $dan, $ben ), buddy_extras_member_relation_ids( $cal, 'bxt-follow', 'from' ), 'list after remove (salt bumped)' );
	t_equals( true, buddy_extras_member_relation_remove( $ann, $cal, 'bxt-follow' ), 'removing again is fine' );
	t_equals( array( 'buddy_extras_member_relation_removed ' . $ann . ',' . $cal . ',"bxt-follow"' ), $t_events, 'removed fired once' );

	/*
	 * -----------------------------------------------------------------------
	 * 4. Content relations.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '4. Content relations' );
	$t_events = array();
	t_equals( false, buddy_extras_content_relation_set( $ann, 'activity', $p1, 'bxt-unknown' ), 'unknown type refused' );
	t_equals( false, buddy_extras_content_relation_set( $ann, 'activity_comment', $com, 'bxt-mark' ), 'object type the type is not for refused' );
	t_equals( false, buddy_extras_content_relation_set( $ann, 'activity', $p1, 'bxt-react', str_repeat( 'x', 65 ) ), 'value over 64 characters refused' );
	t_equals( false, buddy_extras_content_relation_set( 0, 'activity', $p1, 'bxt-mark' ), 'no member refused' );
	t_equals( null, buddy_extras_content_relation_get( $ann, 'activity', $p1, 'bxt-mark' ), 'get: none (single-valued)' );
	t_equals( array(), buddy_extras_content_relation_get( $ann, 'activity', $p1, 'bxt-react' ), 'get: none (multi-valued)' );
	t_equals( true, buddy_extras_content_relation_set( $ann, 'activity', $p1, 'bxt-mark', 'red' ), 'set single-valued' );
	t_equals( 'red', buddy_extras_content_relation_get( $ann, 'activity', $p1, 'bxt-mark' ), 'get after set' );
	t_equals( true, buddy_extras_content_relation_set( $ann, 'activity', $p1, 'bxt-mark', 'blue' ), 'set another value' );
	t_equals( 'blue', buddy_extras_content_relation_get( $ann, 'activity', $p1, 'bxt-mark' ), 'single-valued: the value replaced' );
	t_equals( array( 'activity:' . $p1 . ':bxt-mark:blue' ), trl_rows( $ann ), 'single-valued: one row' );
	t_equals( 'buddy_extras_content_relation_set ' . $ann . ',"activity",' . $p1 . ',"bxt-mark","blue","red"', end( $t_events ), 'set fired with the old value' );
	t_equals( true, buddy_extras_content_relation_set( $ann, 'activity', $p1, 'bxt-react', '😀' ), 'multi-valued: emoji value' );
	t_equals( true, buddy_extras_content_relation_set( $ann, 'activity', $p1, 'bxt-react', '<b>wow</b>' ), 'multi-valued: second value (sanitised)' );
	t_equals( true, buddy_extras_content_relation_set( $ann, 'activity', $p1, 'bxt-react', '😀' ), 'multi-valued: same value again' );
	t_equals( array( '😀', 'wow' ), buddy_extras_content_relation_get( $ann, 'activity', $p1, 'bxt-react' ), 'multi-valued: both values, no duplicate' );
	buddy_extras_content_relation_set( $ben, 'activity', $p1, 'bxt-react', '😀' );
	buddy_extras_content_relation_set( $cal, 'activity', $p1, 'bxt-react', '😀' );
	t_equals(
		array(
			'😀'   => 3,
			'wow' => 1,
		),
		buddy_extras_content_relation_counts( 'activity', $p1, 'bxt-react' ),
		'counts per value, largest first'
	);
	t_equals( array( 'blue' => 1 ), buddy_extras_content_relation_counts( 'activity', $p1, 'bxt-mark' ), 'counts of the other type' );
	t_equals( array( $cal, $ben, $ann ), buddy_extras_content_relation_users( 'activity', $p1, 'bxt-react' ), 'users newest first' );
	t_equals(
		array( $ben ),
		buddy_extras_content_relation_users(
			'activity',
			$p1,
			'bxt-react',
			array(
				'per_page' => 1,
				'page'     => 2,
			)
		),
		'users page 2'
	);
	t_equals( array( $ann ), buddy_extras_content_relation_users( 'activity', $p1, 'bxt-react', array( 'value' => 'wow' ) ), 'users of one value' );

	$veto = function ( $allowed, $user_id ) use ( $dan ) {
		return $user_id === $dan ? false : $allowed;
	};
	add_filter( 'buddy_extras_content_relation_allowed', $veto, 10, 2 );
	t_equals( false, buddy_extras_content_relation_set( $dan, 'activity', $p1, 'bxt-react', '😀' ), 'the filter vetoes' );
	remove_filter( 'buddy_extras_content_relation_allowed', $veto, 10 );
	t_equals( array(), trl_rows( $dan ), 'nothing stored after a veto' );

	// A member's objects (bookmarks), newest first, with paging.
	$p2 = trl_post( $ben );
	$p3 = trl_post( $ben );
	buddy_extras_content_relation_set( $dan, 'activity', $p2, 'bxt-mark' );
	buddy_extras_content_relation_set( $dan, 'activity', $p1, 'bxt-mark' );
	buddy_extras_content_relation_set( $dan, 'activity', $p3, 'bxt-mark' );
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET date_recorded = %s WHERE user_id = %d AND object_id = %d', Buddy_Extras_Relations_Schema::content_table(), '2020-01-01 00:00:00', $dan, $p1 ) );
	Buddy_Extras_Relations::flush_cache();
	t_equals( array( $p3, $p2, $p1 ), buddy_extras_content_relation_objects( $dan, 'activity', 'bxt-mark' ), 'objects newest first' );
	t_equals(
		array( $p1 ),
		buddy_extras_content_relation_objects(
			$dan,
			'activity',
			'bxt-mark',
			array(
				'per_page' => 2,
				'page'     => 2,
			)
		),
		'objects page 2'
	);
	t_equals( array( $p1, $p2, $p3 ), buddy_extras_content_relation_objects( $dan, 'activity', 'bxt-mark', array( 'order' => 'ASC' ) ), 'objects oldest first' );
	buddy_extras_content_relation_remove( $dan, 'activity', $p2, 'bxt-mark' );
	t_equals( array( $p3, $p1 ), buddy_extras_content_relation_objects( $dan, 'activity', 'bxt-mark' ), 'objects after a remove (salt bumped)' );
	$top = buddy_extras_content_relation_top_objects( 'activity', 'bxt-react', array( 'since' => '2000-01-01 00:00:00' ) );
	t_equals( 4, $top[ $p1 ] ?? 0, 'top objects: counted in the window' );

	// Removing.
	$t_events = array();
	t_equals( true, buddy_extras_content_relation_remove( $ann, 'activity', $p1, 'bxt-react', 'wow' ), 'remove one value' );
	t_equals( array( '😀' ), buddy_extras_content_relation_get( $ann, 'activity', $p1, 'bxt-react' ), 'the other value stays' );
	t_equals( array( '😀' => 3 ), buddy_extras_content_relation_counts( 'activity', $p1, 'bxt-react' ), 'counts after remove (cache invalidated)' );
	t_equals( true, buddy_extras_content_relation_remove( $ann, 'activity', $p1, 'bxt-react' ), 'remove all values' );
	t_equals( array(), buddy_extras_content_relation_get( $ann, 'activity', $p1, 'bxt-react' ), 'none left' );
	t_equals( 2, count( preg_grep( '/^buddy_extras_content_relation_removed /', $t_events ) ), 'removed fired once per value' );

	// Priming: a page of items and their comments for the viewer.
	buddy_extras_content_relation_set( $ann, 'activity_comment', $com, 'bxt-react', '😀' );
	wp_cache_flush();
	buddy_extras_relations_ready(); // Loads the options again (the flush emptied them).
	$queries = $wpdb->num_queries;
	buddy_extras_content_relations_prime( 'activity', array( $p1, $p2, $p3 ), $ann );
	buddy_extras_content_relations_prime( 'activity_comment', array( $com ), $ann );
	t_equals( 4, $wpdb->num_queries - $queries, 'prime: two queries per object type' );
	$queries = $wpdb->num_queries;
	$seen    = array();
	foreach ( array( $p1, $p2, $p3 ) as $item ) {
		$seen[] = array( buddy_extras_content_relation_get( $ann, 'activity', $item, 'bxt-mark' ), array_sum( buddy_extras_content_relation_counts( 'activity', $item, 'bxt-react' ) ) );
	}
	$seen[] = array( buddy_extras_content_relation_get( $ann, 'activity_comment', $com, 'bxt-react' ), array_sum( buddy_extras_content_relation_counts( 'activity_comment', $com, 'bxt-react' ) ) );
	t_equals( 0, $wpdb->num_queries - $queries, 'prime: the loop asks no query' );
	t_equals( array( array( 'blue', 2 ), array( null, 0 ), array( null, 0 ), array( array( '😀' ), 1 ) ), $seen, 'prime: the right answers' );

	/*
	 * -----------------------------------------------------------------------
	 * 5. Likes mirror.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '5. Likes mirror' );
	t_assert( bp_activity_add_user_favorite( $p1, $ann ), 'favorite a post' );
	t_equals( '', buddy_extras_content_relation_get( $ann, 'activity', $p1, 'like' ), 'mirror: like row there' );
	t_assert( bp_activity_add_user_favorite( $com, $ann ), 'favorite a comment' );
	t_equals( '', buddy_extras_content_relation_get( $ann, 'activity_comment', $com, 'like' ), 'mirror: comment liked as activity_comment' );
	bp_activity_add_user_favorite( $p1, $dan );
	t_equals( array( '' => 2 ), buddy_extras_content_relation_counts( 'activity', $p1, 'like' ), 'mirror: two likes counted' );
	t_equals( 2, (int) bp_activity_get_meta( $p1, 'favorite_count' ), 'favorites: BuddyPress\'s count unchanged in meaning' );
	t_assert( buddy_extras_relations_likes_in_sync( array( $ann, $dan ) ), 'mirror: in sync' );
	t_assert( bp_activity_remove_user_favorite( $p1, $ann ), 'unfavorite' );
	t_equals( null, buddy_extras_content_relation_get( $ann, 'activity', $p1, 'like' ), 'mirror: like row gone' );
	t_assert( buddy_extras_relations_likes_in_sync( array( $ann, $dan ) ), 'mirror: still in sync' );

	$veto_all = '__return_false';
	add_filter( 'buddy_extras_content_relation_allowed', $veto_all );
	bp_activity_add_user_favorite( $p3, $ann );
	remove_filter( 'buddy_extras_content_relation_allowed', $veto_all );
	t_equals( '', buddy_extras_content_relation_get( $ann, 'activity', $p3, 'like' ), 'mirror: the veto filter cannot break the mirror' );

	/*
	 * -----------------------------------------------------------------------
	 * 6. Cleanup: comments, posts, members.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '6. Cleanup' );
	$com2 = trl_comment( $p1, $ben );
	bp_activity_add_user_favorite( $com2, $dan );
	buddy_extras_content_relation_set( $cal, 'activity_comment', $com2, 'bxt-react', '😀' );
	t_equals( 2, trl_object_rows( $com2 ), 'comment has rows' );
	bp_activity_delete_comment( $p1, $com2 );
	t_equals( 0, trl_object_rows( $com2 ), 'deleted comment: rows gone' );
	t_equals( array(), buddy_extras_content_relation_counts( 'activity_comment', $com2, 'bxt-react' ), 'deleted comment: no cached count' );

	t_assert( trl_object_rows( $p1 ) > 0 && trl_object_rows( $com ) > 0, 'post and its comment have rows' );
	bp_activity_delete( array( 'id' => $p1 ) );
	t_equals( array( 0, 0 ), array( trl_object_rows( $p1 ), trl_object_rows( $com ) ), 'deleted post: its rows and its comment\'s rows gone' );
	t_equals( array(), buddy_extras_content_relation_counts( 'activity', $p1, 'like' ), 'deleted post: no cached count' );
	t_assert( buddy_extras_relations_likes_in_sync( array( $ann, $dan ) ), 'deleted post: still in sync (favorites of deleted items do not count)' );

	buddy_extras_member_relation_add( $ann, $dan, 'bxt-follow' );
	buddy_extras_member_relation_add( $dan, $cal, 'bxt-follow' );
	t_assert( trl_member_rows( $dan ) >= 2 && trl_rows( $dan ), 'member has rows both ways' );
	wp_delete_user( $dan );
	t_equals( array( 0, array() ), array( trl_member_rows( $dan ), trl_rows( $dan ) ), 'deleted member: rows both ways gone' );
	t_equals( false, buddy_extras_member_relation_exists( $ann, $dan, 'bxt-follow' ), 'deleted member: cache dropped' );
	t_equals( array( $ben ), buddy_extras_member_relation_ids( $cal, 'bxt-follow', 'from' ), 'deleted member: others\' rows stay' );

	/*
	 * -----------------------------------------------------------------------
	 * 7. Personal data.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '7. Personal data' );
	$email = get_userdata( $ann )->user_email;
	buddy_extras_member_relation_add( $ben, $ann, 'bxt-follow' );
	$member_items = trl_export( 'buddy-extras-member-relations', $email );
	t_equals( array( 'buddy-extras-relations-member-bxt-self', 'buddy-extras-relations-member-bxt-follow' ), array_values( array_unique( wp_list_pluck( $member_items, 'group_id' ) ) ), 'export: member relations grouped by type' );
	$member_names = array();
	foreach ( $member_items as $item ) {
		$member_names[] = wp_list_pluck( $item['data'], 'value', 'name' )['Member'];
	}
	t_equals( array( 'Relations ann', 'Relations ben' ), $member_names, 'export: only the relations the member made' );
	buddy_extras_content_relation_set( $ann, 'activity', $p3, 'bxt-react', '😀' );
	$content_items = trl_export( 'buddy-extras-content-relations', $email );
	$groups        = array_count_values( wp_list_pluck( $content_items, 'group_label' ) );
	t_equals( 1, $groups['Likes'] ?? 0, 'export: likes grouped under their label (the deleted post\'s are gone)' );
	t_equals( 1, $groups['bxt-react'] ?? 0, 'export: a type without a label by its name' );
	$like_item = null;
	foreach ( $content_items as $item ) {
		if ( 'Likes' === $item['group_label'] ) {
			$like_item = wp_list_pluck( $item['data'], 'value', 'name' );
			break;
		}
	}
	t_assert( is_array( $like_item ) && false !== strpos( $like_item['Item'], 'http' ) && isset( $like_item['Date'] ) && ! isset( $like_item['Value'] ), 'export: a like has the item\'s address and date' );

	bp_activity_add_user_favorite( $p2, $ann );
	$ben_rows = trl_rows( $ben );
	$erased   = trl_erase( $email );
	t_assert( $erased['removed'], 'erase: reports removed items' );
	t_equals( array( 0, array() ), array( trl_member_rows( $ann ), trl_rows( $ann ) ), 'erase: the member\'s rows, and others\' rows about them, gone' );
	t_equals( array(), bp_activity_get_user_favorites( $ann ), 'erase: their favorites removed through BuddyPress' );
	t_equals( 0, (int) bp_activity_get_meta( $p3, 'favorite_count' ), 'erase: like counts lowered' );
	t_equals( $ben_rows, trl_rows( $ben ), 'erase: other members\' rows on content untouched' );
	t_equals( true, buddy_extras_member_relation_exists( $ben, $cal, 'bxt-follow' ), 'erase: unrelated relations untouched' );
	t_assert( buddy_extras_relations_likes_in_sync( array( $ann ) ), 'erase: in sync' );

	/*
	 * -----------------------------------------------------------------------
	 * 8. Backfill.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '8. Backfill' );
	$eve   = trl_user( 'eve' );
	$fay   = trl_user( 'fay' );
	$gil   = trl_user( 'gil' );
	$p4    = trl_post( $ben );
	$c4    = trl_comment( $p4, $ben );
	$gone  = trl_post( $ben );
	$stale = $gone;
	bp_activity_delete( array( 'id' => $gone ) );
	// Favorites written as BuddyPress stores them, without the mirror (as before 1.5.0).
	update_user_meta( $eve, 'bp_favorite_activities', array( $p4, $stale ) );
	update_user_meta( $fay, 'bp_favorite_activities', array( (string) $c4, $p4 ) );
	update_user_meta( $gil, 'bp_favorite_activities', array( $p3 ) );
	$seeded = array( $eve, $fay, $gil );
	t_assert( ! buddy_extras_relations_likes_in_sync( $seeded ), 'seeded favorites are missing from the table' );
	t_equals(
		array(
			$eve => array( $p4 ),
			$fay => array( $c4, $p4 ),
			$gil => array( $p3 ),
		),
		buddy_extras_relations_likes_differences( $seeded )['missing'],
		'differences: the missing likes, without the stale id'
	);

	// From just before our members, one member per pass.
	update_site_option( Buddy_Extras_Likes_Backfill::CURSOR_OPTION, $eve - 1 );
	$pass = Buddy_Extras_Likes_Backfill::run(
		array(
			'batch_size'  => 1,
			'max_batches' => 1,
		)
	);
	t_equals( array( 1, 1, false ), array( $pass['copied'], $pass['stale'], $pass['complete'] ), 'pass 1: one like copied, the stale id skipped, not finished' );
	t_equals( $eve, (int) get_site_option( Buddy_Extras_Likes_Backfill::CURSOR_OPTION ), 'pass 1: cursor at the first member' );
	t_equals( false, Buddy_Extras_Likes_Backfill::is_done(), 'pass 1: not done' );

	// An interrupted batch: one of fay's rows was written, then the request died.
	Buddy_Extras_Relations::content_set( $fay, 'activity_comment', $c4, 'like', '', false );
	$rest = Buddy_Extras_Likes_Backfill::run( array( 'batch_size' => 2 ) );
	t_equals( array( 2, true ), array( $rest['copied'], $rest['complete'] ), 'resumed: the rest copied, the row already there skipped' );
	t_equals( 1, $rest['existing'], 'resumed: the existing row counted as existing' );
	t_assert( $rest['members'] >= 2, 'resumed: went on after the cursor' );
	t_assert( buddy_extras_relations_likes_in_sync( $seeded ), 'resumed: in sync' );
	t_equals( array( 'activity_comment:' . $c4 . ':like:', 'activity:' . $p4 . ':like:' ), trl_rows( $fay ), 'resumed: no duplicate row' );
	t_equals( true, Buddy_Extras_Likes_Backfill::is_done(), 'resumed: done' );
	t_equals( false, get_site_option( Buddy_Extras_Likes_Backfill::CURSOR_OPTION, false ), 'resumed: cursor removed' );
	$p4_date = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT date_recorded FROM %i WHERE id = %d', buddypress()->activity->table_name, $p4 ) );
	t_equals( $p4_date, (string) $wpdb->get_var( $wpdb->prepare( 'SELECT date_recorded FROM %i WHERE user_id = %d AND object_id = %d', Buddy_Extras_Relations_Schema::content_table(), $eve, $p4 ) ), 'a copied like has the item\'s date' );

	$again = Buddy_Extras_Likes_Backfill::run( array( 'restart' => true ) );
	t_equals( array( 0, true ), array( $again['copied'], $again['complete'] ), 'second run from the start: nothing copied' );
	t_assert( buddy_extras_relations_likes_in_sync(), 'the whole site is in sync' );

	// Dry run counts without writing.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', Buddy_Extras_Relations_Schema::content_table(), $gil ) );
	Buddy_Extras_Relations::flush_cache();
	$dry = Buddy_Extras_Likes_Backfill::run(
		array(
			'restart' => true,
			'dry_run' => true,
		)
	);
	t_equals( 1, $dry['copied'], 'dry run: counts the missing like' );
	t_equals( array(), trl_rows( $gil ), 'dry run: writes nothing' );

	// Through the migration: a 1.4.0 site (data version 5), automatic run.
	update_option( Buddy_Extras_Migration::VERSION_OPTION, 5 );
	delete_site_option( Buddy_Extras_Likes_Backfill::DONE_OPTION );
	delete_transient( Buddy_Extras_Migration::LOCK );
	Buddy_Extras_Migration::maybe_run();
	t_equals( 7, (int) get_option( Buddy_Extras_Migration::VERSION_OPTION ), 'migration: data version 7' );
	t_equals( array( 'activity:' . $p3 . ':like:' ), trl_rows( $gil ), 'migration: the backfill ran' );
	$log   = get_option( Buddy_Extras_Migration::LOG_OPTION );
	$steps = wp_list_pluck( (array) ( $log['changes'] ?? array() ), 'result', 'step' );
	t_equals( 'copied', $steps['likes'] ?? null, 'migration: the log reports the copy' );

	// The migration step paused: the data version waits.
	update_option( Buddy_Extras_Migration::VERSION_OPTION, 5 );
	delete_site_option( Buddy_Extras_Likes_Backfill::DONE_OPTION );
	update_site_option( Buddy_Extras_Likes_Backfill::CURSOR_OPTION, $eve - 1 );
	$migration = new Buddy_Extras_Migration();
	$migration->set_likes_batches( 1, 1 );
	$migration->run();
	t_equals( false, $migration->is_complete(), 'paused migration: not complete' );
	t_equals( 5, (int) get_option( Buddy_Extras_Migration::VERSION_OPTION ), 'paused migration: data version not raised' );
	$migration = new Buddy_Extras_Migration();
	$migration->run();
	t_equals( 7, (int) get_option( Buddy_Extras_Migration::VERSION_OPTION ), 'finished migration: data version raised' );

	/*
	 * -----------------------------------------------------------------------
	 * 9. Uninstall drops the tables only when the site ticked "delete data"
	 * (test-uninstall.php runs it both ways and checks the tables).
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '9. Uninstall' );
	$uninstall = (string) file_get_contents( BUDDY_EXTRAS_DIR . 'uninstall.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file.
	$guard     = strpos( $uninstall, "empty( \$buddy_extras_settings['delete_data'] )" );
	$drop      = stripos( $uninstall, 'DROP TABLE' );
	t_assert( false !== $guard && false !== $drop && $guard < $drop, 'uninstall.php drops the relation tables only after its "delete data" check' );
	t_assert( false !== strpos( $uninstall, 'buddy_extras_uninstall_tables()' ) && array( Buddy_Extras_Relations_Schema::member_table(), Buddy_Extras_Relations_Schema::content_table() ) === array_slice( buddy_extras_uninstall_tables(), 0, 2 ), 'uninstall.php takes both tables from the list' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

t_restore();

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Relations tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Relations tests: %d passed.', $t_passes ) );
