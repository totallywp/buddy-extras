<?php
/**
 * Integration test of the sets the visibility rules are asked with
 * (docs/features/audience.md, "Cost"; docs/features/member-privacy.md, "Speed"):
 * - friends: both directions of a friendship, a request that waits, a viewer
 *   with no friends and one with 5,000: PHP and SQL give the same, and the
 *   statement does not grow with the number of friends;
 * - groups: a member, a banned one, a request that waits, no group (NULL);
 * - a post that was hidden before it was limited;
 * - a stream without replies, and replies brought back by other code;
 * - photos: no post, a post that is gone, a reply;
 * - Member Privacy: several questions at once, and nobody who answered;
 * - Saved: the number of queries does not grow with the posts saved.
 *
 * The expected answers are written out, not taken from the code.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $wpdb, $tas_failures, $tas_passes, $tas_created, $tas_settings, $tas_state;

$tas_failures = 0;
$tas_passes   = 0;
$tas_created  = array(
	'users'      => array(),
	'activities' => array(),
);
$tas_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, null );
$tas_state    = get_option( BUDDY_EXTRAS_AUDIENCE_OPTION, null );

// Friends and groups nobody else on the site has: ids far above any real one.
const TAS_FIRST = 900000000;

/**
 * Records an equality check.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What.
 */
function tas_equals( $expected, $actual, $message ) {
	global $tas_failures, $tas_passes;
	if ( $expected === $actual ) {
		++$tas_passes;
		return;
	}
	++$tas_failures;
	WP_CLI::warning( 'FAIL: ' . $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name (one word).
 * @return int
 */
function tas_user( $name ) {
	global $tas_created;
	$login = 'bxsets' . $name;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '@example.invalid',
			'role'       => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	$tas_created['users'][] = (int) $id;

	return (int) $id;
}

/**
 * Tells BuddyPress who is logged in.
 *
 * @param string $which   loggedin_user or displayed_user.
 * @param int    $user_id Member (0 = logged out).
 */
function tas_bp_user( $which, $user_id ) {
	$bp               = buddypress();
	$bp->{$which}->id = $user_id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member (0 = logged out).
 */
function tas_as( $user_id ) {
	wp_set_current_user( $user_id );
	tas_bp_user( 'loggedin_user', $user_id );
}

/**
 * Writes a row of activity with a level, as it is stored.
 *
 * @param int                  $author Author.
 * @param string               $level  Level.
 * @param array<string, mixed> $more   More columns.
 * @return int
 */
function tas_post( $author, $level, $more = array() ) {
	global $wpdb, $tas_created;
	$wpdb->insert(
		buddypress()->activity->table_name,
		array_merge(
			array(
				'user_id'       => $author,
				'component'     => 'activity',
				'type'          => 'activity_update',
				'action'        => '',
				'content'       => 'sets',
				'primary_link'  => '',
				'item_id'       => 0,
				'date_recorded' => bp_core_current_time(),
				'hide_sitewide' => 'public' === $level ? 0 : 1,
				'privacy'       => $level,
			),
			$more
		)
	);
	$id                          = (int) $wpdb->insert_id;
	$tas_created['activities'][] = $id;

	return $id;
}

/**
 * Writes friendships straight into the table.
 *
 * @param array<int, array{int, int, int}> $rows Asked by, asked, confirmed.
 */
function tas_friends( $rows ) {
	global $wpdb;
	foreach ( array_chunk( $rows, 500 ) as $some ) {
		$values = array();
		foreach ( $some as $row ) {
			$values[] = $wpdb->prepare( '( %d, %d, %d, 0, %s )', $row[0], $row[1], $row[2], bp_core_current_time() );
		}
		$wpdb->query( 'INSERT INTO ' . buddypress()->friends->table_name . ' ( initiator_user_id, friend_user_id, is_confirmed, is_limited, date_created ) VALUES ' . implode( ', ', $values ) );
	}
}

/**
 * Which of some rows a condition lets through.
 *
 * @param string $sql Condition on alias a.
 * @param int[]  $ids Activity ids.
 * @return int[]
 */
function tas_seen( $sql, $ids ) {
	global $wpdb;

	return array_map( 'intval', $wpdb->get_col( 'SELECT a.id FROM ' . buddypress()->activity->table_name . ' a WHERE a.id IN ( ' . implode( ', ', $ids ) . " ) AND {$sql} ORDER BY a.id" ) );
}

/**
 * Deletes what the test made and puts the options back.
 */
function tas_restore() {
	global $wpdb, $tas_created, $tas_settings, $tas_state;
	tas_as( 0 );
	$activity = buddypress()->activity;
	if ( $tas_created['activities'] ) {
		$ids = implode( ', ', $tas_created['activities'] );
		$wpdb->query( "DELETE FROM {$activity->table_name} WHERE id IN ( {$ids} )" );
		$wpdb->query( "DELETE FROM {$activity->table_name}_meta WHERE activity_id IN ( {$ids} )" );
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE initiator_user_id >= %d OR friend_user_id >= %d', buddypress()->friends->table_name, TAS_FIRST, TAS_FIRST ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE group_id >= %d', bp_core_get_table_prefix() . 'bp_groups_members', TAS_FIRST ) );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tas_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	$tas_created = array(
		'users'      => array(),
		'activities' => array(),
	);
	foreach ( array(
		BUDDY_EXTRAS_SETTINGS_OPTION => $tas_settings,
		BUDDY_EXTRAS_AUDIENCE_OPTION => $tas_state,
	) as $option => $value ) {
		if ( null === $value ) {
			delete_option( $option );
		} else {
			update_option( $option, $value );
		}
	}
	wp_cache_flush();
}
register_shutdown_function( 'tas_restore' );

add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
add_filter( 'pre_wp_mail', '__return_true' );
// WP-CLI is exempt from the list rule: the test asks as a page would.
add_filter( 'buddy_extras_audience_list_exempt', '__return_false', 99 );

update_option(
	BUDDY_EXTRAS_SETTINGS_OPTION,
	array_merge(
		(array) $tas_settings,
		array(
			'audience'                => true,
			'member_privacy'          => true,
			'member_privacy_profile'  => true,
			'member_privacy_requests' => true,
			'member_privacy_messages' => true,
			'member_privacy_listed'   => true,
			'member_privacy_active'   => true,
		)
	)
);
foreach ( array(
	'audience'       => 'buddy_extras_audience_setup',
	'member_privacy' => 'buddy_extras_member_privacy_lists_setup',
) as $name => $loaded ) {
	if ( ! function_exists( $loaded ) ) {
		call_user_func( buddy_extras_get_module( $name )['load'], true );
	}
}
tas_equals( true, buddy_extras_activity_audience_enforced(), 'the rule is on' );

$viewer = tas_user( 'viewer' );
$lone   = tas_user( 'lone' );
$asked  = tas_user( 'asked' );
$asks   = tas_user( 'asks' );
$waits  = tas_user( 'waits' );
$wants  = tas_user( 'wants' );
$none   = tas_user( 'none' );

tas_friends(
	array(
		array( $viewer, $asked, 1 ),
		array( $asks, $viewer, 1 ),
		array( $viewer, $waits, 0 ),
		array( $wants, $viewer, 0 ),
	)
);
wp_cache_flush();

/*
 * Friends.
 */
$posts = array();
foreach ( array( $asked, $asks, $waits, $wants, $none, $viewer, $lone ) as $author ) {
	$posts[ $author ] = tas_post( $author, 'friends' );
}
$expected = array(
	$viewer => array( $posts[ $asked ], $posts[ $asks ], $posts[ $viewer ] ),
	$lone   => array( $posts[ $lone ] ),
	0       => array(),
);
$length   = array();
foreach ( array( 'a few friends', '5,000 friends' ) as $round ) {
	if ( '5,000 friends' === $round ) {
		$many = array();
		for ( $i = 0; $i < 5000; $i++ ) {
			$many[] = $i % 2 ? array( $viewer, TAS_FIRST + $i, 1 ) : array( TAS_FIRST + $i, $viewer, 1 );
		}
		tas_friends( $many );
		wp_cache_flush();
	}
	foreach ( $expected as $who => $seen ) {
		tas_as( $who );
		$sql = buddy_extras_activity_audience_sql( 'a', $who );
		tas_equals( $seen, tas_seen( $sql, $posts ), "$round, viewer $who: SQL" );
		$php = array();
		foreach ( $posts as $id ) {
			if ( buddy_extras_user_can_see_activity( $id, $who ) ) {
				$php[] = $id;
			}
		}
		tas_equals( $seen, $php, "$round, viewer $who: PHP" );
		$length[ $who ][ $round ] = strlen( $sql );
	}
	$sql = buddy_extras_visibility_sql( 'a.privacy', 'a.user_id', $viewer );
	tas_equals( $expected[ $viewer ], tas_seen( $sql, $posts ), "$round: the general rule" );
}
tas_equals( $length[ $viewer ]['a few friends'], $length[ $viewer ]['5,000 friends'], 'the statement does not grow with the friends' );

/*
 * Groups: the rule of a level column with a group column.
 */
$members = bp_core_get_table_prefix() . 'bp_groups_members';
foreach ( array(
	1 => array( 1, 0 ),
	2 => array( 1, 1 ),
	3 => array( 0, 0 ),
) as $n => $how ) {
	$wpdb->insert(
		$members,
		array(
			'group_id'      => TAS_FIRST + $n,
			'user_id'       => $viewer,
			'inviter_id'    => 0,
			'user_title'    => '',
			'date_modified' => bp_core_current_time(),
			'comments'      => '',
			'is_confirmed'  => $how[0],
			'is_banned'     => $how[1],
		)
	);
}
$is = static function ( $group, $user_id ) use ( $wpdb ) {
	$sql = buddy_extras_visibility_group_member_sql( 'x.g', $user_id );
	return (int) $wpdb->get_var( "SELECT CASE WHEN {$sql} THEN 1 ELSE 0 END FROM ( SELECT {$group} AS g ) x" );
};
tas_equals( 1, $is( TAS_FIRST + 1, $viewer ), 'a member of the group' );
tas_equals( 0, $is( TAS_FIRST + 1, $lone ), 'not a member' );
tas_equals( 0, $is( TAS_FIRST + 2, $viewer ), 'banned' );
tas_equals( 0, $is( TAS_FIRST + 3, $viewer ), 'a request that waits' );
tas_equals( 0, $is( 'NULL', $viewer ), 'no group' );

/*
 * Hidden before it was limited: hide_sitewide still counts.
 */
$limited = tas_post( $asked, 'loggedin' );
$before  = tas_post( $asked, 'loggedin' );
$reply   = tas_post(
	$asked,
	'loggedin',
	array(
		'type'              => 'activity_comment',
		'item_id'           => $before,
		'secondary_item_id' => $before,
	)
);
$hidden  = tas_post( $asked, 'public', array( 'hide_sitewide' => 1 ) );
$open    = tas_post( $asked, 'public' );
$five    = array( $limited, $before, $reply, $hidden, $open );
tas_equals( array( $limited, $before, $reply, $open ), tas_seen( buddy_extras_activity_audience_unhidden_sql( 'a' ), $five ), 'nothing hidden before' );
bp_activity_update_meta( $before, BUDDY_EXTRAS_AUDIENCE_HIDDEN_META, 1 );
tas_equals( array( $limited, $open ), tas_seen( buddy_extras_activity_audience_unhidden_sql( 'a' ), $five ), 'hidden before: the post and its reply stay hidden' );

/*
 * A stream without replies, and one that has them.
 */
tas_as( $viewer );
$answer = tas_post(
	$asked,
	'loggedin',
	array(
		'type'              => 'activity_comment',
		'item_id'           => $limited,
		'secondary_item_id' => $limited,
	)
);
$two    = array( $limited, $answer );
$stream = static function ( $where ) {
	$where = buddy_extras_audience_where( $where );
	return $where['buddy_extras_audience'];
};
tas_equals( $two, tas_seen( $stream( array() ), $two ), 'a list with replies shows them' );
tas_equals( array( $limited ), tas_seen( $stream( array( 'excluded_types' => "a.type NOT IN ('activity_comment', 'last_activity')" ) ), $two ), 'a list without replies shows none, whatever is added after it' );
tas_equals( $two, tas_seen( $stream( array( 'excluded_types' => "a.type NOT IN ('last_activity')" ) ), $two ), 'another type left out: replies stay' );
tas_equals( $two, tas_seen( $stream( array( 'excluded_types' => "( a.type NOT IN ('activity_comment') OR 1 = 1 )" ) ), $two ), 'a condition that is not BuddyPress\'s: the full rule' );

/*
 * Replies: the post decides, not the reply's own level; without the post only
 * a reply for everyone shows.
 */
$lost  = (int) $wpdb->get_var( 'SELECT MAX( id ) FROM ' . buddypress()->activity->table_name ) + 1000;
$under = static function ( $post_id, $level ) use ( $asked ) {
	return tas_post(
		$asked,
		$level,
		array(
			'type'              => 'activity_comment',
			'item_id'           => $post_id,
			'secondary_item_id' => $post_id,
		)
	);
};
$three = array( $under( $posts[ $asks ], 'public' ), $under( $lost, 'public' ), $under( $lost, 'loggedin' ) );
foreach ( array(
	$viewer => array( $three[0], $three[1] ),
	$lone   => array( $three[1] ),
	0       => array( $three[1] ),
) as $who => $seen ) {
	tas_as( $who );
	tas_equals( $seen, tas_seen( buddy_extras_activity_audience_sql( 'a', $who ), $three ), "replies, viewer $who: SQL" );
	$php = array();
	foreach ( $three as $id ) {
		if ( buddy_extras_user_can_see_activity( $id, $who ) ) {
			$php[] = $id;
		}
	}
	tas_equals( $seen, $php, "replies, viewer $who: PHP" );
}
tas_equals( '', $wpdb->last_error, 'no statement failed' );
tas_as( $viewer );

/*
 * The post rule of photos.
 */
if ( function_exists( 'buddy_extras_audience_photos_post_sql' ) ) {
	$gone  = (int) $wpdb->get_var( 'SELECT MAX( id ) FROM ' . buddypress()->activity->table_name ) + 1000;
	$only  = tas_post( $asked, 'onlyme' );
	$deep  = tas_post(
		$asked,
		'onlyme',
		array(
			'type'              => 'activity_comment',
			'item_id'           => $only,
			'secondary_item_id' => $only,
		)
	);
	$photo = static function ( $activity_id, $who ) use ( $wpdb ) {
		$sql = buddy_extras_audience_photos_post_sql( 'x.activity_id', $who );
		return '' === $sql ? 1 : (int) $wpdb->get_var( "SELECT CASE WHEN {$sql} THEN 1 ELSE 0 END FROM ( SELECT {$activity_id} AS activity_id ) x" );
	};
	foreach ( array(
		// What, then: a friend, a member, a visitor.
		array( 'no post', 0, 1, 1, 1 ),
		array( 'a post that is gone', $gone, 1, 1, 1 ),
		array( 'a post for everyone', $open, 1, 1, 1 ),
		array( 'a post for members', $limited, 1, 1, 0 ),
		array( 'a reply to a post for members', $answer, 1, 1, 0 ),
		array( 'a post for friends', $posts[ $asks ], 1, 0, 0 ),
		array( 'a post only for its author', $only, 0, 0, 0 ),
		array( 'a reply to a post only for its author', $deep, 0, 0, 0 ),
	) as $case ) {
		foreach ( array( $viewer, $lone, 0 ) as $i => $who ) {
			tas_as( $who );
			tas_equals( $case[ $i + 2 ], $photo( $case[1], $who ), "photo of {$case[0]}, viewer $who" );
		}
	}
}

/*
 * Member Privacy: no answers, then several questions at once.
 */
$everybody = array( $asked, $asks, $waits, $none );
$asks_for  = array( array( 'listed', 'nobody' ), array( 'active', 'nobody' ) );
$possible  = buddy_extras_member_privacy_answers();
foreach ( $asks_for as $i => $ask ) {
	$asks_for[ $i ][1] = end( $possible[ $ask[0] ] );
}
$named = static function ( $sql ) use ( $wpdb, $everybody ) {
	return '' === $sql ? array() : array_map( 'intval', $wpdb->get_col( "SELECT u.ID FROM {$wpdb->users} u WHERE u.ID IN ( " . implode( ', ', $everybody ) . " ) AND {$sql} ORDER BY u.ID" ) );
};
$given = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( BUDDY_EXTRAS_MEMBER_PRIVACY_META ) . '%' ) );
if ( 0 === $given ) {
	buddy_extras_member_privacy_answers_sql( 'u.ID', $asks_for, $viewer );
	$queries = $wpdb->num_queries;
	tas_equals( '', buddy_extras_member_privacy_answers_sql( 'u.ID', $asks_for, $viewer ), 'nobody answered: no condition' );
	tas_equals( $queries, $wpdb->num_queries, 'nobody answered: asked once for the request' );
}
buddy_extras_member_privacy_set( $asked, $asks_for[0][0], $asks_for[0][1] );
tas_equals( array( $asked ), $named( buddy_extras_member_privacy_answers_sql( 'u.ID', $asks_for, $viewer ) ), 'the first answer of all counts in the same request' );
buddy_extras_member_privacy_set( $none, $asks_for[1][0], $asks_for[1][1] );
tas_equals( array( $asked, $none ), $named( buddy_extras_member_privacy_answers_sql( 'u.ID', $asks_for, $viewer ) ), 'two questions: the members of both' );
tas_equals( array( $asked ), $named( buddy_extras_member_privacy_answers_sql( 'u.ID', $asks_for, $none ) ), 'the viewer is left out' );
buddy_extras_member_privacy_set( $asked, $asks_for[0][0], $possible[ $asks_for[0][0] ][0] );
tas_equals( array( $none ), $named( buddy_extras_member_privacy_answers_sql( 'u.ID', $asks_for, $viewer ) ), 'an answer taken back' );

/*
 * Saved: queries for 4 and for 40 posts by as many members' worth of rows.
 */
if ( function_exists( 'buddy_extras_bookmarks_visible_ids' ) ) {
	buddy_extras_bookmarks_register_type();
	$count = array();
	$shown = array();
	foreach ( array( 4, 36 ) as $n ) {
		for ( $i = 0; $i < $n; $i++ ) {
			$id = tas_post( $i % 2 ? $asked : $asks, $i % 4 ? 'friends' : 'public' );
			buddy_extras_content_relation_set( $viewer, 'activity', $id, 'bookmark' );
		}
		wp_cache_flush();
		tas_as( $viewer );
		$queries     = $wpdb->num_queries;
		$visible     = buddy_extras_bookmarks_visible_ids( $viewer );
		$count[ $n ] = $wpdb->num_queries - $queries;
		$shown[ $n ] = count( $visible );
	}
	tas_equals(
		array(
			4  => 4,
			36 => 40,
		),
		$shown,
		'every saved post shows'
	);
	// Not "as many": the first list also asks what is kept for the request.
	tas_equals( true, $count[36] <= $count[4], "Saved: no more queries for 40 posts ({$count[36]}) than for 4 ({$count[4]})" );
}

tas_restore();

$tas_failed = (int) $GLOBALS['tas_failures'];
if ( $tas_failed > 0 ) {
	WP_CLI::error( sprintf( 'Visibility sets: %d failed, %d passed.', $tas_failed, $tas_passes ) );
}
WP_CLI::success( sprintf( 'Visibility sets: all %d checks passed.', $tas_passes ) );
