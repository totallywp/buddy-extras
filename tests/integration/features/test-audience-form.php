<?php
/**
 * Integration test of what members see of Post Audience
 * (includes/audience/audience-form.php, docs/features/audience.md, "In the
 * form" and "On a post"):
 * - the list in the post form: its choices and start, the script's answers
 *   for the profile, the Wall, public and private groups;
 * - a moved post never reaches more people (buddy_extras_activity_audience_move());
 * - the question about mentioned members tells only friendship and group
 *   membership, and is refused without its nonce or for a closed group;
 * - the words after the time: per level and viewer, inside BuddyPress's
 *   paragraph, nothing for everyone or replies, no query per post, and
 *   still there with the module off while limited posts exist.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride, WordPress.DB.DirectDatabaseQuery, WordPress.Security.NonceVerification -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $wpdb, $taf_failures, $taf_passes, $taf_created, $taf_settings, $taf_state;

$taf_failures = array();
$taf_passes   = 0;
$taf_created  = array(
	'users'      => array(),
	'activities' => array(),
	'groups'     => array(),
);
$taf_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, null );
$taf_state    = get_option( BUDDY_EXTRAS_AUDIENCE_OPTION, null );

if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity, groups and friends components.' );
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function taf_assert( $condition, $message ) {
	global $taf_failures, $taf_passes;
	if ( $condition ) {
		++$taf_passes;
	} else {
		$taf_failures[] = $message;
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
function taf_equals( $expected, $actual, $message ) {
	taf_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name (one word).
 * @param string $full Display name, when not the name.
 * @return int
 */
function taf_user( $name, $full = '' ) {
	global $taf_created;
	$login = 'bxaudf' . strtolower( $name );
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
			'display_name' => $full ? $full : $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	if ( $full && function_exists( 'xprofile_set_field_data' ) ) {
		xprofile_set_field_data( 1, $id, $full );
	}
	bp_update_user_last_activity( $id );
	$taf_created['users'][] = (int) $id;

	return (int) $id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member, 0 for a visitor.
 */
function taf_as( $user_id ) {
	wp_set_current_user( $user_id );
}
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );

/**
 * Shows a member's profile, 0 for none.
 *
 * @param int $user_id Member.
 */
function taf_show( $user_id ) {
	remove_all_filters( 'bp_displayed_user_id' );
	add_filter(
		'bp_displayed_user_id',
		static function () use ( $user_id ) {
			return $user_id;
		}
	);
}

/**
 * The line of each post as a viewer sees it in an activity loop.
 *
 * @param int[] $ids     Activities.
 * @param int   $queries Set to the queries the lines cost.
 * @return array<int, string> Id => the line.
 */
function taf_lines( $ids, &$queries = 0 ) {
	global $wpdb;
	$lines = array();
	if ( bp_has_activities(
		array(
			'include'          => implode( ',', $ids ),
			'show_hidden'      => true,
			'display_comments' => 'stream',
			'per_page'         => 50,
		)
	) ) {
		$before = $wpdb->num_queries;
		while ( bp_activities() ) {
			bp_the_activity();
			$lines[ (int) bp_get_activity_id() ] = bp_get_activity_action();
		}
		$queries = (int) $wpdb->num_queries - (int) $before;
	}

	return $lines;
}

/**
 * The words after the time in a line ('' for none).
 *
 * @param string $line HTML.
 * @return string
 */
function taf_words( $line ) {
	return preg_match( '#buddy-extras-audience-mark__words">·&nbsp;([^<]*)<#', $line, $m ) ? $m[1] : '';
}

/**
 * Calls an AJAX handler; returns its JSON answer.
 *
 * @param string               $handler Function.
 * @param array<string, mixed> $post    The request.
 * @return array<string, mixed>
 */
function taf_ajax( $handler, $post ) {
	$_POST    = $post;
	$_REQUEST = $post;
	add_filter( 'wp_doing_ajax', '__return_true' );
	$die = static function () {
		return static function () {
			throw new RuntimeException( 'die' );
		};
	};
	add_filter( 'wp_die_ajax_handler', $die );
	ob_start();
	try {
		call_user_func( $handler );
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	$out = (string) ob_get_clean();
	remove_filter( 'wp_die_ajax_handler', $die );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	$_POST    = array();
	$_REQUEST = array();

	return (array) json_decode( $out, true );
}

/**
 * Changes settings (merged).
 *
 * @param array<string, mixed> $values Values.
 */
function taf_settings( $values ) {
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( (array) get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ), $values ) );
}

/**
 * Deletes what the test made and puts the options back.
 */
function taf_restore() {
	global $taf_created, $taf_settings, $taf_state;
	taf_as( 0 );
	foreach ( $taf_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $taf_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $taf_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	$taf_created = array(
		'users'      => array(),
		'activities' => array(),
		'groups'     => array(),
	);
	if ( null === $taf_settings ) {
		delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	} else {
		update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $taf_settings );
	}
	if ( null !== $taf_state ) {
		update_option( BUDDY_EXTRAS_AUDIENCE_OPTION, $taf_state );
	}
}
register_shutdown_function( 'taf_restore' );

$_SERVER['HTTP_HOST'] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
// WP-CLI is exempt from the list rule: the test asks as a page would.
add_filter( 'buddy_extras_audience_list_exempt', '__return_false' );

try {
	taf_settings(
		array(
			'audience'         => true,
			'audience_default' => 'public',
			'privacy'          => false,
		)
	);
	call_user_func( buddy_extras_get_module( 'audience' )['load'], true );
	taf_assert( function_exists( 'buddy_extras_audience_print_form' ), 'on: the form part is loaded' );
	taf_equals( 20, has_action( 'bp_activity_post_form_options', 'buddy_extras_audience_print_form' ), 'after the toolbar in the form' );
	taf_equals( 15, has_filter( 'bp_get_activity_action', 'buddy_extras_audience_mark' ), 'the words after the time' );

	$ann   = taf_user( 'Ann' );
	$bea   = taf_user( 'Bea' );
	$cas   = taf_user( 'Cas' );
	$mod   = taf_user( 'Gus' );
	$hater = taf_user( 'Hal' );
	( new WP_User( $mod ) )->add_cap( 'bp_moderate' );
	clean_user_cache( $mod );
	friends_add_friend( $ann, $bea, true );
	$open                  = (int) groups_create_group(
		array(
			'creator_id' => $ann,
			'name'       => 'Open & Hikers',
			'slug'       => 'bxaudf-open',
			'status'     => 'public',
		)
	);
	$shut                  = (int) groups_create_group(
		array(
			'creator_id' => $ann,
			'name'       => 'Book Club',
			'slug'       => 'bxaudf-shut',
			'status'     => 'private',
		)
	);
	$taf_created['groups'] = array( $open, $shut );
	groups_join_group( $open, $cas );

	/*
	 * -----------------------------------------------------------------------
	 * The list and the script's answers.
	 * -----------------------------------------------------------------------
	 */
	taf_as( $ann );
	taf_settings( array( 'audience_default' => 'friends' ) );
	ob_start();
	buddy_extras_audience_print_form();
	$html = (string) ob_get_clean();
	preg_match_all( '#<option value="([a-z]+)"\s*(selected=.selected.)?#', $html, $m );
	taf_equals( array( 'public', 'loggedin', 'friends', 'onlyme' ), $m[1], 'the own profile: four choices in order' );
	taf_equals( 'friends', $m[1][ (int) array_search( "selected='selected'", $m[2], true ) ], 'starting with the site\'s default' );
	taf_assert( false !== strpos( $html, 'name="buddy_extras_audience"' ) && false !== strpos( $html, 'aria-describedby="buddy-extras-audience-means buddy-extras-audience-warning"' ), 'the field, described by its lines' );
	taf_assert( false !== strpos( $html, 'Who can see it:' ), 'its label' );

	$data           = buddy_extras_audience_form_data();
	$data['groups'] = (array) $data['groups'];
	taf_equals( array( 'public', 'loggedin', 'friends', 'onlyme' ), $data['profile']['levels'], 'the profile\'s answer' );
	taf_equals( array( 'public', 'loggedin', 'grouponly' ), $data['open']['levels'], 'the answer for public groups' );
	taf_equals( array( 'grouponly', 'grouponly' ), array( $data['open']['start'], $data['open']['move']['onlyme'] ), 'in a group: My friends starts as its members, Only me moves to them' );
	taf_equals( 'friends', $data['profile']['move']['grouponly'], 'from a group to the profile: My friends' );
	taf_equals(
		array(
			'name' => 'Open & Hikers',
			'open' => true,
		),
		$data['groups'][ 'g' . $open ] ?? null,
		'the groups the member is in, with their names as text'
	);
	taf_equals( false, $data['groups'][ 'g' . $shut ]['open'] ?? null, 'a private group is marked closed' );

	// The Wall of a friend and of somebody else.
	taf_show( $bea );
	taf_equals( array( 'public', 'loggedin', 'friends' ), buddy_extras_audience_form_data()['profile']['levels'], 'a friend\'s Wall: no Only me' );
	taf_show( $cas );
	$wall = buddy_extras_audience_form_data();
	taf_equals( array( array( 'public', 'loggedin' ), 'Cas' ), array( $wall['profile']['levels'], $wall['where'] ), 'another member\'s Wall: no My friends either, and its name' );
	taf_equals( 'loggedin', $wall['profile']['move']['grouponly'], 'Group members there becomes the smallest it has' );
	taf_show( 0 );

	/*
	 * -----------------------------------------------------------------------
	 * Moving never reaches more people.
	 * -----------------------------------------------------------------------
	 */
	$no_friends = static function ( $active, $component ) {
		return 'friends' === $component ? false : $active;
	};
	add_filter( 'bp_is_active', $no_friends, 10, 2 );
	$moved = buddy_extras_activity_audience_move( 'grouponly', array( 'user_id' => $ann ) );
	remove_filter( 'bp_is_active', $no_friends, 10 );
	taf_equals( array( 'onlyme', true ), array( $moved['level'], $moved['changed'] ), 'without friends, Group members on the profile becomes Only me, not Logged-in members' );
	taf_equals( 'grouponly', buddy_extras_activity_audience_move( 'onlyme', array( 'group_id' => $open ) )['level'], 'Only me in a group still becomes its members (as approved)' );
	taf_equals( 'loggedin', buddy_extras_activity_audience_move( 'loggedin', array( 'group_id' => $open ) )['level'], 'a choice the place has stays' );

	/*
	 * -----------------------------------------------------------------------
	 * Mentioned members.
	 * -----------------------------------------------------------------------
	 */
	$found = buddy_extras_audience_mentioned( array( 'bxaudfbea', 'bxaudfcas', 'bxaudfgus', 'bxaudfann', 'nobody-here' ), $open );
	taf_equals( array( 'bxaudfbea', 'bxaudfcas' ), array_keys( $found ), 'only members who are no moderator, not oneself, and exist' );
	taf_equals(
		array(
			'name'   => 'Bea',
			'first'  => 'Bea',
			'friend' => true,
			'member' => false,
		),
		$found['bxaudfbea'],
		'a friend outside the group'
	);
	taf_equals( array( false, true ), array( $found['bxaudfcas']['friend'], $found['bxaudfcas']['member'] ), 'a group member who is no friend' );
	taf_user( 'Dan', 'Dave Smith' );
	taf_user( 'Dov', 'Dave Jones' );
	$found = buddy_extras_audience_mentioned( array( 'bxaudfdan', 'bxaudfdov' ) );
	taf_equals(
		array( array( 'Dave Smith', 'Dave' ), array( 'Dave Jones', 'Dave' ) ),
		array( array( $found['bxaudfdan']['name'], $found['bxaudfdan']['first'] ), array( $found['bxaudfdov']['name'], $found['bxaudfdov']['first'] ) ),
		'the full name and the first name, as BuddyPress greets (the script uses the full one when two share it)'
	);
	taf_settings( array( 'privacy' => true ) );
	buddy_extras_member_relation_add( $hater, $ann, 'block' );
	taf_equals( array(), buddy_extras_audience_mentioned( array( 'bxaudfhal' ) ), 'somebody who blocked the writer is left out, as if unknown' );
	taf_settings( array( 'privacy' => false ) );

	$nonce  = wp_create_nonce( BUDDY_EXTRAS_AUDIENCE_NONCE );
	$answer = taf_ajax(
		'buddy_extras_audience_ajax_mentions',
		array(
			'nonce' => $nonce,
			'group' => (string) $open,
			'names' => 'bxaudfbea bxaudfcas',
		)
	);
	taf_equals( array( true, array( 'bxaudfbea', 'bxaudfcas' ) ), array( $answer['success'] ?? null, array_keys( (array) ( $answer['data'] ?? array() ) ) ), 'the AJAX answer' );
	taf_equals( false, taf_ajax( 'buddy_extras_audience_ajax_mentions', array( 'names' => 'bxaudfbea' ) )['success'] ?? null, 'refused without the nonce' );
	taf_as( $cas );
	$closed = taf_ajax(
		'buddy_extras_audience_ajax_mentions',
		array(
			'nonce' => wp_create_nonce( BUDDY_EXTRAS_AUDIENCE_NONCE ),
			'group' => (string) $shut,
			'names' => 'bxaudfbea',
		)
	);
	taf_equals( false, $closed['success'] ?? null, 'nobody learns who is in a private group they are not in' );
	taf_as( $ann );

	/*
	 * -----------------------------------------------------------------------
	 * The words after the time.
	 * -----------------------------------------------------------------------
	 */
	$posts = array();
	foreach ( array( 'public', 'loggedin', 'friends', 'onlyme' ) as $level ) {
		$posts[ $level ] = (int) bp_activity_post_update(
			array(
				'user_id' => $ann,
				'content' => 'Words ' . $level,
			)
		);
		if ( 'public' !== $level ) {
			buddy_extras_set_activity_audience( $posts[ $level ], $level );
		}
	}
	$posts['grouponly'] = (int) groups_post_update(
		array(
			'user_id'  => $ann,
			'group_id' => $open,
			'content'  => 'Words grouponly',
		)
	);
	buddy_extras_set_activity_audience( $posts['grouponly'], 'grouponly' );
	$reply                     = (int) bp_activity_new_comment(
		array(
			'activity_id' => $posts['friends'],
			'user_id'     => $bea,
			'content'     => 'A reply',
		)
	);
	$taf_created['activities'] = array_values( $posts );
	$ids                       = array_merge( array_values( $posts ), array( $reply ) );

	$queries = 0;
	$own     = taf_lines( $ids, $queries );
	taf_equals( array( '', 'Logged-in members', 'My friends', 'Only me', 'Group members' ), array_map( 'taf_words', array( $own[ $posts['public'] ], $own[ $posts['loggedin'] ], $own[ $posts['friends'] ], $own[ $posts['onlyme'] ], $own[ $posts['grouponly'] ] ) ), 'the author\'s words' );
	taf_equals( '', taf_words( $own[ $reply ] ?? '' ), 'nothing on a reply' );
	taf_equals( 0, $queries, 'no query per post' );
	taf_assert( (bool) preg_match( '#audience-mark__words">·&nbsp;My friends</span><span class="bp-screen-reader-text">\. Only your friends can see this\.</span></span></p>#', $own[ $posts['friends'] ] ), 'inside the paragraph, after the time, with the sentence for screen readers' );
	taf_assert( false !== strpos( $own[ $posts['grouponly'] ], 'Only members of Open &amp; Hikers can see this' ), 'the group by name, escaped' );

	taf_as( $bea );
	$friend = taf_lines( $ids );
	taf_equals( array( 'Friends', false, false ), array( taf_words( $friend[ $posts['friends'] ] ?? '' ), isset( $friend[ $posts['onlyme'] ] ), isset( $friend[ $posts['grouponly'] ] ) ), 'a friend sees "Friends", and not what is not theirs' );
	taf_assert( false !== strpos( $friend[ $posts['friends'] ], 'Only Ann&#039;s friends can see this' ) || false !== strpos( $friend[ $posts['friends'] ], 'Only Ann\'s friends can see this' ), 'named after the author' );
	taf_as( $mod );
	$moderator = taf_lines( $ids );
	taf_equals( array( 'Friends', 'Only me' ), array( taf_words( $moderator[ $posts['friends'] ] ), taf_words( $moderator[ $posts['onlyme'] ] ) ), 'a moderator sees what the author chose' );

	taf_settings( array( 'audience' => false ) );
	taf_as( $ann );
	taf_equals( 'Only me', taf_words( taf_lines( $ids )[ $posts['onlyme'] ] ), 'module off with limited posts: the words stay' );
} catch ( Throwable $e ) {
	taf_assert( false, 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

taf_restore();

$taf_failed = count( (array) $GLOBALS['taf_failures'] );
if ( $taf_failed > 0 ) {
	WP_CLI::error( sprintf( 'Post Audience form: %d failed, %d passed.', $taf_failed, $taf_passes ) );
}
WP_CLI::success( sprintf( 'Post Audience form: all %d checks passed.', $taf_passes ) );
