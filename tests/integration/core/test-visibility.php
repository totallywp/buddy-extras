<?php
/**
 * Integration test of the Visibility layer (includes/core/visibility/,
 * docs/foundation/visibility.md):
 * - a truth table of buddy_extras_visibility_allows() for every level, in no
 *   group, a public, private and hidden group and a group that is gone,
 *   against every kind of viewer, and the same table through
 *   buddy_extras_visibility_sql() on a scratch table, so PHP and SQL agree;
 *   with Friends off, Groups off and without the moderator bypass;
 * - the levels and buddy_extras_visibility_sanitize() with contexts;
 * - the member gates with and without block and mute relations, both
 *   directions, moderators, the request cache and priming;
 * - the activity audience storage's defaults and its replacement.
 *
 * Relations are seeded through the Relations layer when it exists, else
 * through the buddy_extras_visibility_member_relations filter.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The test builds and reads a scratch table.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require __DIR__ . '/visibility-helpers.php';

// This tests the gates themselves. While the Block and Mute module is off it
// tells the gates to read no block or mute (includes/privacy/: the rows are
// kept, nothing is enforced); take that switch out for this process.
remove_filter( 'buddy_extras_visibility_member_relations', 'buddy_extras_privacy_relations_off', 1 );

global $wpdb, $tvt_table, $tvt_rows;

if ( ! function_exists( 'buddy_extras_visibility_allows' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress.' );
}

$tvt_table = $wpdb->prefix . 'buddy_extras_vis_test';
$tvt_rows  = array();

$tv_cleanups[] = static function () {
	global $wpdb, $tvt_table, $tvt_rows;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tvt_table ) );
	if ( function_exists( 'buddy_extras_member_relation_remove' ) ) {
		foreach ( $tvt_rows as $row ) {
			buddy_extras_member_relation_remove( $row[0], $row[1], $row[2] );
		}
	}
	buddy_extras_visibility_flush_members();
};

/**
 * Names of the viewers in a list of ids.
 *
 * @param int[]              $ids     Ids.
 * @param array<string, int> $viewers Viewers.
 * @return string[]
 */
function tvt_names( $ids, $viewers ) {
	$names = array();
	foreach ( $viewers as $name => $id ) {
		if ( in_array( $id, $ids, true ) ) {
			$names[] = $name;
		}
	}
	return $names;
}

/**
 * Seeds block/mute relations: through the Relations layer when it exists,
 * else through the filter every gate reads.
 *
 * @param array<int, array{0: int, 1: int, 2: string}> $rows (user, target, type).
 */
function tvt_seed( $rows ) {
	global $tvt_rows;
	static $filter = null;

	if ( function_exists( 'buddy_extras_member_relation_add' ) && function_exists( 'buddy_extras_member_relation_remove' ) ) {
		foreach ( $tvt_rows as $row ) {
			buddy_extras_member_relation_remove( $row[0], $row[1], $row[2] );
		}
		foreach ( $rows as $row ) {
			buddy_extras_member_relation_add( $row[0], $row[1], $row[2] );
		}
	} else {
		if ( $filter ) {
			remove_filter( 'buddy_extras_visibility_member_relations', $filter );
		}
		$filter = static function ( $relations, $user_id ) use ( $rows ) {
			foreach ( $rows as $row ) {
				if ( $row[0] === $user_id ) {
					$relations[ 'block' === $row[2] ? 'blocks' : 'mutes' ][] = $row[1];
				}
				if ( 'block' === $row[2] && $row[1] === $user_id ) {
					$relations['blocked_by'][] = $row[0];
				}
			}
			return $relations;
		};
		add_filter( 'buddy_extras_visibility_member_relations', $filter, 10, 2 );
	}
	$tvt_rows = $rows;
	buddy_extras_visibility_flush_members();
}

try {
	$cast    = tv_cast();
	$viewers = $cast['viewers'];
	$groups  = $cast['groups'];
	$owner   = $viewers['owner'];
	$every   = array_keys( $viewers );
	$staff   = array( 'owner', 'moderator', 'admin' );

	/*
	 * -----------------------------------------------------------------------
	 * Levels and sanitize.
	 * -----------------------------------------------------------------------
	 */
	tv_equals( array( 'public', 'loggedin', 'friends', 'onlyme', 'grouponly' ), buddy_extras_visibility_levels(), 'levels, in order' );
	tv_equals( array( 'public', 'loggedin', 'friends', 'onlyme' ), buddy_extras_visibility_levels( array( 'group' => false ) ), 'no grouponly outside a group' );
	tv_equals( array( 'public', 'loggedin', 'friends', 'onlyme', 'grouponly' ), buddy_extras_visibility_levels( array( 'group' => true ) ), 'grouponly in a group' );
	tv_equals( array( 'public', 'onlyme' ), buddy_extras_visibility_levels( array( 'levels' => array( 'onlyme', 'public', 'bogus' ) ) ), 'a module keeps a subset, in the layer order' );
	foreach ( array(
		array( 'public', array(), 'public' ),
		array( ' FRIENDS ', array(), 'friends' ),
		array( 'grouponly', array(), 'grouponly' ),
		array( 'grouponly', array( 'group' => false ), 'onlyme' ),
		array( 'grouponly', array( 'group' => true ), 'grouponly' ),
		array( 'bogus', array(), 'onlyme' ),
		array( '', array(), 'onlyme' ),
		array( null, array(), 'onlyme' ),
		array( 3, array(), 'onlyme' ),
		array( array( 'public' ), array(), 'onlyme' ),
		array( 'bogus', array( 'default' => 'public' ), 'public' ),
		array( 'bogus', array( 'default' => 'nonsense' ), 'onlyme' ),
		array( 'friends', array( 'levels' => array( 'public', 'onlyme' ) ), 'onlyme' ),
		array( 'loggedin', 'activity', 'loggedin' ),
	) as $t_case ) {
		tv_equals( $t_case[2], buddy_extras_visibility_sanitize( $t_case[0], $t_case[1] ), 'sanitize ' . wp_json_encode( $t_case[0] ) . ' in ' . wp_json_encode( $t_case[1] ) );
	}
	$t_add = static function ( $levels, $context ) {
		if ( 'tv_test' === $context['name'] ) {
			$levels[] = 'mentioned';
		}
		return $levels;
	};
	add_filter( 'buddy_extras_visibility_levels', $t_add, 10, 2 );
	tv_equals( 'mentioned', buddy_extras_visibility_sanitize( 'mentioned', 'tv_test' ), 'a filter adds a level in its context' );
	tv_equals( 'onlyme', buddy_extras_visibility_sanitize( 'mentioned', 'photos_album' ), 'only in its context' );
	remove_filter( 'buddy_extras_visibility_levels', $t_add, 10 );

	/*
	 * -----------------------------------------------------------------------
	 * Truth table: allows() and visibility_sql() for every level, place and
	 * viewer.
	 * -----------------------------------------------------------------------
	 */
	$in_group           = array( 'owner', 'member', 'moderator', 'admin' );
	$expected           = array(
		'none'    => array(
			'public'    => $every,
			'loggedin'  => array_values( array_diff( $every, array( 'loggedout' ) ) ),
			'friends'   => array( 'owner', 'friend', 'moderator', 'admin' ),
			'onlyme'    => $staff,
			'grouponly' => $staff,
			'bogus'     => $staff,
		),
		'public'  => array(
			'public'    => $every,
			'loggedin'  => array_values( array_diff( $every, array( 'loggedout' ) ) ),
			'friends'   => array( 'owner', 'friend', 'moderator', 'admin' ),
			'onlyme'    => $staff,
			'grouponly' => $in_group,
			'bogus'     => $staff,
		),
		'private' => array(
			'public'    => $in_group,
			'loggedin'  => $in_group,
			'friends'   => $staff,
			'onlyme'    => $staff,
			'grouponly' => $in_group,
			'bogus'     => $staff,
		),
		'gone'    => array_fill_keys( array( 'public', 'loggedin', 'friends', 'onlyme', 'grouponly', 'bogus' ), $staff ),
	);
	$expected['hidden'] = $expected['private'];
	$places             = array(
		'none'    => null,
		'public'  => $groups['public'],
		'private' => $groups['private'],
		'hidden'  => $groups['hidden'],
		'gone'    => 99999999,
	);

	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tvt_table ) );
	$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id bigint(20) unsigned NOT NULL, group_id bigint(20) unsigned NULL, privacy varchar(20) NOT NULL, PRIMARY KEY  (id) )', $tvt_table ) );
	$items = array();
	foreach ( $expected as $place => $levels ) {
		foreach ( $levels as $level => $can ) {
			$wpdb->insert(
				$tvt_table,
				array(
					'user_id'  => $owner,
					'group_id' => $places[ $place ],
					'privacy'  => $level,
				)
			);
			$items[ "$place $level" ] = (int) $wpdb->insert_id;
		}
	}
	tv_equals( 30, count( array_filter( $items ) ), 'scratch table seeded' );

	/**
	 * Checks the whole table in PHP and SQL.
	 *
	 * @param array<string, array<string, string[]>> $expected Place => level => viewer names.
	 * @param string                                 $mode     Label.
	 * @param array<string, mixed>                   $args     allows() arguments (group_id added).
	 */
	$check = static function ( $expected, $mode, $args = array() ) use ( $viewers, $places, $items, $owner ) {
		global $wpdb, $tvt_table;
		$sql_args = array( 'group_column' => 't.group_id' ) + $args;
		foreach ( $viewers as $vname => $viewer ) {
			$where  = buddy_extras_visibility_sql( 't.privacy', 't.user_id', $viewer, $sql_args );
			$listed = array_map( 'intval', $wpdb->get_col( "SELECT t.id FROM {$tvt_table} t WHERE {$where}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test table; the fragment is prepared.
			foreach ( $expected as $place => $levels ) {
				foreach ( $levels as $level => $can ) {
					$want = in_array( $vname, $can, true );
					$what = "$level in $place group for $vname ($mode)";
					tv_equals( $want, buddy_extras_visibility_allows( $level, $owner, $viewer, array( 'group_id' => (int) $places[ $place ] ) + $args ), 'allows: ' . $what );
					tv_equals( $want, in_array( $items[ "$place $level" ], $listed, true ), 'sql: ' . $what );
				}
			}
		}
	};
	$check( $expected, 'all on' );

	// Friends off: the friends level is only me.
	tv_components_off( array( 'friends' ) );
	$t_exp = $expected;
	foreach ( $t_exp as $place => $levels ) {
		$t_exp[ $place ]['friends'] = $staff;
	}
	$check( $t_exp, 'Friends off' );

	// Groups off: group items are the owner's (and moderators').
	tv_components_off( array( 'groups' ) );
	$t_exp = $expected;
	foreach ( array( 'public', 'private', 'hidden', 'gone' ) as $place ) {
		$t_exp[ $place ] = array_fill_keys( array_keys( $expected[ $place ] ), $staff );
	}
	$t_exp['none']['grouponly'] = $staff;
	$check( $t_exp, 'Groups off' );
	tv_components_off( null );

	// Without the moderator bypass, moderators and admins are members like others.
	$t_exp = $expected;
	foreach ( $t_exp as $place => $levels ) {
		foreach ( $levels as $level => $can ) {
			$t_exp[ $place ][ $level ] = array_values( array_diff( $can, array( 'moderator', 'admin' ) ) );
			if ( in_array( 'stranger', $can, true ) ) {
				$t_exp[ $place ][ $level ] = array_merge( $t_exp[ $place ][ $level ], array( 'moderator', 'admin' ) );
			}
		}
	}
	$check( $t_exp, 'no moderator bypass', array( 'moderator_bypass' => false ) );

	// Defaults, the current user, bad columns, no group column.
	tv_equals( false, buddy_extras_visibility_allows( 'onlyme', $owner ), 'allows defaults to the current (logged-out) user' );
	wp_set_current_user( $owner );
	tv_equals( true, buddy_extras_visibility_allows( 'onlyme', $owner ), 'allows reads the current user' );
	wp_set_current_user( 0 );
	tv_equals( '( 1 = 1 )', buddy_extras_visibility_sql( 't.privacy', 't.user_id', $viewers['moderator'] ), 'moderators get no restriction in SQL' );
	tv_equals( '( 1 = 0 )', buddy_extras_visibility_sql( 't.privacy; DROP', 't.user_id', 0 ), 'a bad level column matches nothing' );
	tv_equals( '( 1 = 0 )', buddy_extras_visibility_sql( 't.privacy', 't.user_id', 0, array( 'group_column' => '1=1 OR t.group_id' ) ), 'a bad group column matches nothing' );
	$t_where = buddy_extras_visibility_sql( 't.privacy', 't.user_id', $viewers['member'] );
	$t_ids   = array_map( 'intval', $wpdb->get_col( "SELECT t.id FROM {$tvt_table} t WHERE t.group_id IS NULL AND {$t_where}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test table; the fragment is prepared.
	sort( $t_ids );
	tv_equals( array( $items['none public'], $items['none loggedin'] ), $t_ids, 'without a group column: no group rule, grouponly matches nothing' );

	// The filters.
	$t_allow = static function ( $allowed, $level ) {
		return 'bogus' === $level ? true : $allowed;
	};
	add_filter( 'buddy_extras_visibility_allows', $t_allow, 10, 2 );
	tv_equals( true, buddy_extras_visibility_allows( 'bogus', $owner, 0 ), 'buddy_extras_visibility_allows filter' );
	remove_filter( 'buddy_extras_visibility_allows', $t_allow, 10 );
	$t_sql = static function () {
		return '( 1 = 2 )';
	};
	add_filter( 'buddy_extras_visibility_sql', $t_sql );
	tv_equals( '( 1 = 2 )', buddy_extras_visibility_sql( 't.privacy', 't.user_id', 0 ), 'buddy_extras_visibility_sql filter' );
	remove_filter( 'buddy_extras_visibility_sql', $t_sql );

	/*
	 * -----------------------------------------------------------------------
	 * Member gates.
	 * -----------------------------------------------------------------------
	 */
	$friend    = $viewers['friend'];
	$stranger  = $viewers['stranger'];
	$member    = $viewers['member'];
	$moderator = $viewers['moderator'];
	$admin     = $viewers['admin'];

	// Nothing stored: nothing is blocked.
	tvt_seed( array() );
	foreach ( $viewers as $a_name => $a ) {
		foreach ( $viewers as $b_name => $b ) {
			if ( ! buddy_extras_members_blocked( $a, $b ) && ! buddy_extras_member_hides( $a, $b ) && buddy_extras_can_interact( $a, $b, 'mention' ) ) {
				continue;
			}
			tv_assert( false, "no relations: nothing blocked between $a_name and $b_name" );
		}
		tv_equals( array(), buddy_extras_hidden_member_ids( $a ), "no relations: nobody hidden from $a_name" );
	}
	tv_equals( '( 1 = 1 )', buddy_extras_hidden_members_sql( 'u.ID', $owner ), 'no relations: no SQL restriction' );

	// The owner blocks the stranger and mutes the friend; the member blocks
	// the moderator; the stranger mutes the admin.
	tvt_seed(
		array(
			array( $owner, $stranger, 'block' ),
			array( $owner, $friend, 'mute' ),
			array( $member, $moderator, 'block' ),
			array( $stranger, $admin, 'mute' ),
		)
	);
	tv_equals( true, buddy_extras_members_blocked( $owner, $stranger ), 'blocked: blocker first' );
	tv_equals( true, buddy_extras_members_blocked( $stranger, $owner ), 'blocked: blocked member first' );
	tv_equals( false, buddy_extras_members_blocked( $owner, $friend ), 'a mute is not a block' );
	tv_equals( true, buddy_extras_members_blocked( $member, $moderator ), 'blocked reports a block against a moderator (the fact)' );
	tv_equals( false, buddy_extras_members_blocked( $owner, $owner ), 'nobody blocks themself' );
	tv_equals( false, buddy_extras_members_blocked( 0, $owner ), 'logged out: no block' );

	foreach ( array(
		array( $owner, $stranger, true, 'the blocker does not see the blocked member' ),
		array( $stranger, $owner, true, 'the blocked member does not see the blocker' ),
		array( $owner, $friend, true, 'the muter does not see the muted member' ),
		array( $friend, $owner, false, 'the muted member still sees the muter' ),
		array( $member, $moderator, false, 'a moderator is never hidden' ),
		array( $moderator, $member, false, 'a moderator sees everyone' ),
		array( $stranger, $admin, false, 'an admin is never hidden, even muted' ),
		array( 0, $stranger, false, 'nothing is hidden from a logged-out visitor' ),
		array( $owner, $owner, false, 'nobody is hidden from themself' ),
		array( $friend, $stranger, false, 'no relation, not hidden' ),
	) as $t_case ) {
		tv_equals( $t_case[2], buddy_extras_member_hides( $t_case[0], $t_case[1] ), 'hides: ' . $t_case[3] );
	}

	foreach ( array(
		array( $owner, $stranger, false, 'the blocker may not reach the blocked member' ),
		array( $stranger, $owner, false, 'the blocked member may not reach the blocker' ),
		array( $owner, $friend, true, 'a mute stops nothing (muter)' ),
		array( $friend, $owner, true, 'a mute stops nothing (muted)' ),
		array( $member, $moderator, true, 'a block against a moderator is not enforced' ),
		array( $moderator, $member, true, 'a moderator may always act' ),
		array( $owner, $owner, true, 'a member may act on their own things' ),
	) as $t_case ) {
		tv_equals( $t_case[2], buddy_extras_can_interact( $t_case[0], $t_case[1], 'message' ), 'interact: ' . $t_case[3] );
	}

	$t_sorted = array( $friend, $stranger );
	sort( $t_sorted );
	tv_equals( $t_sorted, buddy_extras_hidden_member_ids( $owner ), 'hidden from the owner: the blocked and the muted member' );
	tv_equals( array( $stranger ), buddy_extras_hidden_member_ids( $owner, array( 'mutes' => false ) ), 'hidden from the owner, blocks only' );
	tv_equals( array( $owner ), buddy_extras_hidden_member_ids( $stranger ), 'hidden from the stranger: who blocked them (the muted admin is not)' );
	tv_equals( array(), buddy_extras_hidden_member_ids( $member ), 'a blocked moderator is not hidden' );
	tv_equals( array(), buddy_extras_hidden_member_ids( $moderator ), 'nothing is hidden from a moderator' );
	tv_equals( array(), buddy_extras_hidden_member_ids( 0 ), 'nothing is hidden from a logged-out visitor' );
	wp_set_current_user( $owner );
	tv_equals( $t_sorted, buddy_extras_hidden_member_ids(), 'hidden ids default to the current user' );
	wp_set_current_user( 0 );

	$t_sql = buddy_extras_hidden_members_sql( 'u.ID', $owner );
	tv_equals( '( u.ID NOT IN ( ' . implode( ', ', $t_sorted ) . ' ) )', $t_sql, 'hidden members SQL' );
	$t_cast = implode( ', ', array_map( 'intval', $viewers ) );
	$t_ids  = array_map( 'intval', $wpdb->get_col( "SELECT u.ID FROM {$wpdb->users} u WHERE u.ID IN ( {$t_cast} ) AND {$t_sql}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integers and a prepared fragment.
	sort( $t_ids );
	$t_want = array_values( array_diff( array_map( 'intval', $viewers ), array( 0, $friend, $stranger ) ) );
	sort( $t_want );
	tv_equals( $t_want, $t_ids, 'hidden members SQL leaves them out of a query' );
	tv_equals( '( 1 = 0 )', buddy_extras_hidden_members_sql( 'u.ID) OR (1', $owner ), 'a bad column matches nothing' );

	// Each gate's filter.
	foreach ( array(
		array( 'buddy_extras_members_blocked', static fn() => buddy_extras_members_blocked( $friend, $member ) ),
		array( 'buddy_extras_member_hides', static fn() => buddy_extras_member_hides( $friend, $member ) ),
	) as $t_case ) {
		add_filter( $t_case[0], '__return_true' );
		tv_equals( true, call_user_func( $t_case[1] ), $t_case[0] . ' filter' );
		remove_filter( $t_case[0], '__return_true' );
	}
	$t_ctx = static function ( $can, $actor, $target, $context ) {
		return 'wall_post' === $context ? false : $can;
	};
	add_filter( 'buddy_extras_can_interact', $t_ctx, 10, 4 );
	tv_equals( false, buddy_extras_can_interact( $friend, $member, 'wall_post' ), 'buddy_extras_can_interact filter gets the context' );
	tv_equals( true, buddy_extras_can_interact( $friend, $member, 'mention' ), 'only for its context' );
	remove_filter( 'buddy_extras_can_interact', $t_ctx, 10 );
	$t_more = static fn( $ids ) => array_merge( $ids, array( $member ) );
	add_filter( 'buddy_extras_hidden_member_ids', $t_more );
	tv_assert( in_array( $member, buddy_extras_hidden_member_ids( $owner ), true ), 'buddy_extras_hidden_member_ids filter' );
	tv_assert( false !== strpos( buddy_extras_hidden_members_sql( 'u.ID', $owner ), (string) $member ), 'the SQL follows the ids filter' );
	remove_filter( 'buddy_extras_hidden_member_ids', $t_more );
	$t_sqlf = static fn() => '( 2 = 2 )';
	add_filter( 'buddy_extras_hidden_members_sql', $t_sqlf );
	tv_equals( '( 2 = 2 )', buddy_extras_hidden_members_sql( 'u.ID', $owner ), 'buddy_extras_hidden_members_sql filter' );
	remove_filter( 'buddy_extras_hidden_members_sql', $t_sqlf );

	// Request cache: the relations are read once per member until a change.
	$t_reads = 0;
	$t_count = static function ( $relations ) use ( &$t_reads ) {
		++$t_reads;
		return $relations;
	};
	add_filter( 'buddy_extras_visibility_member_relations', $t_count, 5 );
	buddy_extras_visibility_flush_members();
	buddy_extras_member_hides( $owner, $stranger );
	buddy_extras_member_hides( $owner, $friend );
	buddy_extras_members_blocked( $owner, $member );
	buddy_extras_hidden_member_ids( $owner );
	tv_equals( 1, $t_reads, 'relations read once for the request' );
	do_action( 'buddy_extras_member_relation_added', $owner, $member, 'block' );
	buddy_extras_member_hides( $owner, $stranger );
	tv_equals( 2, $t_reads, 'a relation change clears the cache' );

	// Priming: a page of authors costs no query and no read per entry.
	buddy_extras_visibility_flush_members();
	wp_cache_flush();
	$t_reads   = 0;
	$t_authors = array_values( array_map( 'intval', $viewers ) );
	buddy_extras_visibility_prime_members( $owner, $t_authors );
	$t_queries = $wpdb->num_queries;
	foreach ( $t_authors as $t_author ) {
		buddy_extras_member_hides( $owner, $t_author );
		buddy_extras_can_interact( $owner, $t_author, 'react' );
	}
	tv_equals( 1, $t_reads, 'priming read the relations once' );
	tv_equals( $t_queries, $wpdb->num_queries, 'no query per author after priming' );
	remove_filter( 'buddy_extras_visibility_member_relations', $t_count, 5 );
	tvt_seed( array() );

	/*
	 * -----------------------------------------------------------------------
	 * Activity audience storage.
	 * -----------------------------------------------------------------------
	 */
	$t_storage = buddy_extras_activity_audience_storage();
	tv_assert( $t_storage instanceof Buddy_Extras_Activity_Audience_Default, 'default storage' );
	tv_equals( false, $t_storage->stores(), 'the default storage stores nothing' );
	tv_equals( 'public', buddy_extras_get_activity_audience( 123 ), 'every activity is public by default' );
	tv_equals( false, buddy_extras_set_activity_audience( 123, 'friends' ), 'setting stores nothing by default' );
	tv_equals( 'public', buddy_extras_get_activity_audience( 123 ), 'still public after set' );

	$t_memory = new class() implements Buddy_Extras_Activity_Audience_Storage {
		/**
		 * Stored levels.
		 *
		 * @var array<int, string>
		 */
		public $levels = array();
		/**
		 * Get.
		 *
		 * @param int $activity_id Id.
		 * @return string
		 */
		public function get( $activity_id ) {
			return $this->levels[ $activity_id ] ?? 'public';
		}
		/**
		 * Set.
		 *
		 * @param int    $activity_id Id.
		 * @param string $level       Level.
		 * @return bool
		 */
		public function set( $activity_id, $level ) {
			$this->levels[ $activity_id ] = $level;
			return true;
		}
		/**
		 * Stores.
		 *
		 * @return bool
		 */
		public function stores() {
			return true;
		}
	};
	$t_use    = static fn() => $t_memory;
	add_filter( 'buddy_extras_activity_audience_storage', $t_use );
	tv_equals( true, buddy_extras_set_activity_audience( 7, 'friends' ), 'a replacement storage stores' );
	tv_equals( 'friends', buddy_extras_get_activity_audience( 7 ), 'and reads back' );
	buddy_extras_set_activity_audience( 8, 'nonsense' );
	tv_equals( 'onlyme', $t_memory->levels[8], 'an invalid level is stored as onlyme' );
	$t_memory->levels[9] = 'nonsense';
	tv_equals( 'onlyme', buddy_extras_get_activity_audience( 9 ), 'a stored level nobody knows reads as onlyme' );
	tv_equals( false, buddy_extras_set_activity_audience( 0, 'public' ), 'no activity, nothing stored' );
	remove_filter( 'buddy_extras_activity_audience_storage', $t_use );
	$t_bad = static fn() => new stdClass();
	add_filter( 'buddy_extras_activity_audience_storage', $t_bad );
	tv_assert( buddy_extras_activity_audience_storage() instanceof Buddy_Extras_Activity_Audience_Default, 'a storage that is not one is ignored' );
	remove_filter( 'buddy_extras_activity_audience_storage', $t_bad );
} catch ( Throwable $e ) {
	tv_assert( false, 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

tv_finish( 'Visibility layer' );
