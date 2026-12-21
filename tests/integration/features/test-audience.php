<?php
/**
 * Integration test of Post Audience (includes/audience/, docs/features/audience.md):
 * - registration, the column, off = nothing hooked and no condition;
 * - the matrix: every level (and one nobody knows) x every kind of viewer x
 *   every surface that is enforced, for posts, replies and group posts; the
 *   expected answers are written out below, not taken from the code; PHP and
 *   SQL must give the same;
 * - how a new post gets its level; replies; edits; moving; `hidden` in REST;
 * - changing: smaller, bigger, refused and why, who loses it, both starting
 *   values of hide_sitewide, the latest update, notices, mention counts;
 * - mention and reply emails; caches when friendships and groups change;
 * - the form of BuddyPress's SQL that is rewritten;
 * - the module off with limited posts; replies written with the plugin off.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride, WordPress.DB.DirectDatabaseQuery, WordPress.Security.NonceVerification -- Test script run by wp eval-file (inside a function: these are no globals), not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $wpdb, $tau_failures, $tau_passes, $tau_created, $tau_settings, $tau_mails, $tau_state, $tau_exempt;

$tau_failures = array();
$tau_passes   = 0;
$tau_mails    = array();
$tau_exempt   = false;
$tau_created  = array(
	'users'      => array(),
	'activities' => array(),
	'groups'     => array(),
);
$tau_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, null );
$tau_state    = get_option( BUDDY_EXTRAS_AUDIENCE_OPTION, null );

if ( ! function_exists( 'buddy_extras_activity_audience_sql' ) || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! bp_is_active( 'groups' ) || ! bp_is_active( 'friends' ) || ! bp_is_active( 'notifications' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity, groups, friends and notifications components.' );
}

/**
 * Records a check.
 *
 * @param bool   $condition Passed.
 * @param string $message   What.
 */
function tau_assert( $condition, $message ) {
	global $tau_failures, $tau_passes;
	if ( $condition ) {
		++$tau_passes;
	} else {
		$tau_failures[] = $message;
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
function tau_equals( $expected, $actual, $message ) {
	tau_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Creates a member.
 *
 * @param string $name Name (one word).
 * @return int
 */
function tau_user( $name ) {
	global $tau_created;
	$login = 'bxaud' . strtolower( $name );
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password(),
			'user_email'   => $login . '@example.invalid',
			'display_name' => $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not create ' . $login . ': ' . $id->get_error_message() );
	}
	bp_update_user_last_activity( $id );
	$tau_created['users'][] = (int) $id;

	return (int) $id;
}

/**
 * Tells BuddyPress who is logged in, or whose profile is shown.
 *
 * @param string $which   loggedin_user or displayed_user.
 * @param int    $user_id Member, 0 for nobody.
 */
function tau_bp_user( $which, $user_id ) {
	$bp               = buddypress();
	$bp->{$which}->id = $user_id;
}

/**
 * Acts as a member.
 *
 * @param int $user_id Member, 0 for a visitor.
 */
function tau_as( $user_id ) {
	wp_set_current_user( $user_id );
	tau_bp_user( 'loggedin_user', $user_id );
}

/**
 * Makes a post the way a member's form does: as the author, with the nonce
 * of the form and, unless null, the field.
 *
 * @param int         $author Author.
 * @param string      $text   Text.
 * @param mixed       $field  Value of the field, null to leave it out.
 * @param int         $group  Group, 0 for the profile.
 * @param int         $wall   Displayed member.
 * @param string|null $nonce  Nonce; null for a valid one.
 * @return int
 */
function tau_form( $author, $text, $field = null, $group = 0, $wall = 0, $nonce = null ) {
	global $tau_created;
	tau_as( $author );
	$_POST = array( '_wpnonce_post_update' => null === $nonce ? wp_create_nonce( 'post_update' ) : $nonce );
	if ( null !== $field ) {
		$_POST['buddy_extras_audience'] = $field;
	}
	tau_bp_user( 'displayed_user', $wall );
	$args = array(
		'content' => $text,
		'user_id' => $author,
	);
	$id   = (int) ( $group ? groups_post_update( array_merge( $args, array( 'group_id' => $group ) ) ) : bp_activity_post_update( $args ) );

	$_POST = array();
	tau_bp_user( 'displayed_user', 0 );
	$tau_created['activities'][] = $id;

	return $id;
}

/**
 * Makes a post by code, without a form.
 *
 * @param int                  $author Author.
 * @param string               $text   Text.
 * @param array<string, mixed> $more   More arguments of bp_activity_add().
 * @return int
 */
function tau_add( $author, $text, $more = array() ) {
	global $tau_created;
	$id = (int) bp_activity_add(
		array_merge(
			array(
				'user_id'   => $author,
				'content'   => $text,
				'component' => 'activity',
				'type'      => 'activity_update',
			),
			$more
		)
	);

	$tau_created['activities'][] = $id;

	return $id;
}

/**
 * Replies as a member, like BuddyPress's handlers.
 *
 * @param int    $author Who replies.
 * @param int    $post   Post.
 * @param string $text   Text.
 * @param int    $parent_id Reply answered, 0 for the post.
 * @return int 0 when refused.
 */
function tau_reply( $author, $post, $text, $parent_id = 0 ) {
	tau_as( $author );
	$id = bp_activity_new_comment(
		array(
			'activity_id' => $post,
			'parent_id'   => $parent_id ? $parent_id : $post,
			'user_id'     => $author,
			'content'     => $text,
		)
	);

	return is_numeric( $id ) ? (int) $id : 0;
}

/**
 * The stored columns of an activity.
 *
 * @param int $id Activity.
 * @return array{0: string, 1: int} Level, hide_sitewide.
 */
function tau_stored( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT privacy, hide_sitewide FROM %i WHERE id = %d', Buddy_Extras_Activity_Audience_Column::table(), $id ) );

	return array( (string) $row->privacy, (int) $row->hide_sitewide );
}

/**
 * Writes a value nobody knows, as no code of the plugin would.
 *
 * @param int    $id    Post.
 * @param string $value Value.
 */
function tau_raw( $id, $value ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET privacy = %s WHERE id = %d OR ( type = %s AND item_id = %d )', Buddy_Extras_Activity_Audience_Column::table(), $value, $id, 'activity_comment', $id ) );
	buddy_extras_activity_audience_forget( $id );
}

/**
 * The ids of an activity loop, as the current viewer, of ours.
 *
 * @param array<string, mixed> $args bp_has_activities() arguments.
 * @param int[]                $ours Ids that count.
 * @return int[]
 */
function tau_loop( $args, $ours ) {
	global $activities_template;
	if ( isset( $args['include'] ) ) {
		$args['include'] = implode( ',', $args['include'] );
	}
	$ids = array();
	if ( bp_has_activities( array_merge( array( 'per_page' => 500 ), $args ) ) ) {
		$ids = array_map( 'intval', wp_list_pluck( $activities_template->activities, 'id' ) );
	}
	$ids = array_values( array_intersect( $ids, $ours ) );
	sort( $ids );

	return $ids;
}

/**
 * A REST request as the current member.
 *
 * @param string               $method Method.
 * @param string               $route  Below /buddypress/<version>/.
 * @param array<string, mixed> $params Parameters.
 * @return array{0: int, 1: mixed} Status, data.
 */
function tau_rest( $method, $route, $params = array() ) {
	$request = new WP_REST_Request( $method, '/' . bp_rest_namespace() . '/' . bp_rest_version() . '/' . $route );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	$response = rest_do_request( $request );

	return array( (int) $response->get_status(), $response->get_data() );
}

/**
 * The members (short names) reached by emails since the last call, sorted.
 *
 * @return string[]
 */
function tau_mailed() {
	global $tau_mails;
	$names = array();
	foreach ( $tau_mails as $to ) {
		foreach ( $to as $address ) {
			if ( preg_match( '/bxaud([a-z]+)@/', $address, $m ) ) {
				$names[] = $m[1];
			}
		}
	}
	$tau_mails = array();
	sort( $names );

	return $names;
}

/**
 * The unread notices of a member about some activities.
 *
 * @param int   $user_id Member.
 * @param int[] $items   Activity ids.
 * @return int
 */
function tau_notices( $user_id, $items ) {
	$found = BP_Notifications_Notification::get(
		array(
			'user_id' => $user_id,
			'is_new'  => 1,
		)
	);

	return count( array_intersect( array_map( 'intval', wp_list_pluck( $found, 'item_id' ) ), $items ) );
}

/**
 * Changes settings (merged).
 *
 * @param array<string, mixed> $values Values.
 */
function tau_settings( $values ) {
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( (array) get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() ), $values ) );
}

/**
 * Deletes what the test made and puts the options back.
 */
function tau_restore() {
	global $tau_created, $tau_settings, $tau_state, $tau_exempt;
	$tau_exempt = true;
	tau_as( 0 );
	foreach ( $tau_created['activities'] as $id ) {
		if ( $id ) {
			bp_activity_delete( array( 'id' => $id ) );
		}
	}
	foreach ( $tau_created['groups'] as $id ) {
		groups_delete_group( $id );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $tau_created['users'] as $id ) {
		if ( get_userdata( $id ) ) {
			wp_delete_user( $id );
		}
	}
	$tau_created = array(
		'users'      => array(),
		'activities' => array(),
		'groups'     => array(),
	);
	if ( null === $tau_settings ) {
		delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	} else {
		update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tau_settings );
	}
	if ( null !== $tau_state ) {
		update_option( BUDDY_EXTRAS_AUDIENCE_OPTION, $tau_state );
	}
}
register_shutdown_function( 'tau_restore' );

// BuddyPress reads the address; WP-CLI has none.
$_SERVER['HTTP_HOST'] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
add_filter( 'bp_email_use_wp_mail', '__return_true' );
add_filter(
	'pre_wp_mail',
	static function ( $sent, $atts ) {
		$to = array_map( 'strtolower', (array) $atts['to'] );
		foreach ( (array) $atts['headers'] as $header ) {
			if ( 0 === stripos( $header, 'bcc:' ) ) {
				$to[] = strtolower( trim( substr( $header, 4 ) ) );
			}
		}
		$GLOBALS['tau_mails'][] = $to;

		return true;
	},
	10,
	2
);
// WP-CLI is exempt from the list rule: the test asks as a page would.
add_filter(
	'buddy_extras_audience_list_exempt',
	static function ( $exempt ) {
		global $tau_exempt;
		return null === $tau_exempt ? $exempt : $tau_exempt;
	}
);

try {
	/*
	 * -----------------------------------------------------------------------
	 * Registration; off.
	 * -----------------------------------------------------------------------
	 */
	$module = buddy_extras_get_module( 'audience' );
	tau_assert( is_array( $module ), 'the module is registered' );
	tau_equals( array( false, true, '1.6.0', 'audience' ), array( $module['default'], $module['experimental'], $module['since'], $module['tab']['id'] ), 'off by default, experimental, its tab' );
	tau_equals( 'public', buddy_extras_default_settings()['audience_default'], 'a new post starts with everyone' );
	tau_equals( 'public', buddy_extras_sanitize_setting( 'audience_default', 'onlyme' ), 'the default can not be only me' );
	tau_equals( 'friends', buddy_extras_sanitize_setting( 'audience_default', 'friends' ), 'the default can be friends' );
	tau_assert( in_array( 'buddy_extras_audience', buddy_extras_uninstall_options(), true ), 'the option is declared for uninstall' );

	tau_settings( array( 'audience' => false ) );
	if ( ! function_exists( 'buddy_extras_audience_setup' ) ) {
		tau_equals( false, buddy_extras_activity_audience_enforced(), 'off and nothing limited: not enforced' );
		tau_equals( '( 1 = 1 )', buddy_extras_activity_audience_sql( 'a', 0 ), 'off: no condition' );
		tau_equals( 'a.hide_sitewide = 0', buddy_extras_activity_audience_unhidden_sql( 'a' ), 'off: the plain test' );
		tau_assert( false === has_filter( 'bp_activity_get_where_conditions', 'buddy_extras_audience_where' ), 'off: no hook on activity queries' );
		$queries = $wpdb->num_queries;
		buddy_extras_user_can_see_activity( 1, 0 );
		buddy_extras_get_activity_audience( 1 );
		tau_equals( $queries, $wpdb->num_queries, 'off: asking costs no query' );
	} else {
		WP_CLI::log( 'This site has the module on or limited posts: the checks for "off" are skipped.' );
	}

	tau_equals( 'exists', Buddy_Extras_Activity_Audience_Column::install(), 'the column is there; installing again changes nothing' );
	tau_equals( 'ok', buddy_extras_activity_audience_state( 'column' ), 'and that is recorded' );

	tau_settings(
		array(
			'audience'         => true,
			'audience_default' => 'public',
			'wall'             => true,
			'privacy'          => false,
			'photos'           => false,
		)
	);
	call_user_func( $module['load'], true );
	tau_equals( true, buddy_extras_activity_audience_enforced(), 'on: enforced' );
	tau_equals( 20, has_filter( 'bp_activity_get_where_conditions', 'buddy_extras_audience_where' ), 'on: the list rule is hooked' );
	$storage = buddy_extras_activity_audience_storage();
	tau_assert( $storage instanceof Buddy_Extras_Activity_Audience_Column && $storage->stores() && 'a.privacy' === $storage->column( 'a' ), 'the column is the storage' );

	/*
	 * -----------------------------------------------------------------------
	 * People and groups.
	 * -----------------------------------------------------------------------
	 */
	$author = tau_user( 'Ann' );
	$friend = tau_user( 'Bea' );
	$ex     = tau_user( 'Cas' );
	$other  = tau_user( 'Dan' );
	$member = tau_user( 'Eli' );
	$banned = tau_user( 'Fay' );
	$mod    = tau_user( 'Gus' );
	( new WP_User( $mod ) )->add_cap( 'bp_moderate' );
	clean_user_cache( $mod );

	friends_add_friend( $author, $friend, true );
	friends_add_friend( $ex, $author, true );
	$groups = array();
	foreach ( array( 'public', 'private' ) as $status ) {
		$groups[ $status ]       = (int) groups_create_group(
			array(
				'creator_id' => $author,
				'name'       => 'Audience ' . $status,
				'slug'       => 'bxaud-' . $status . '-' . wp_generate_password( 6, false ),
				'status'     => $status,
			)
		);
		$tau_created['groups'][] = $groups[ $status ];
		groups_join_group( $groups[ $status ], $member );
		groups_join_group( $groups[ $status ], $banned );
		( new BP_Groups_Member( $banned, $groups[ $status ] ) )->ban();
	}
	$viewers = array(
		'visitor' => 0,
		'author'  => $author,
		'friend'  => $friend,
		'ex'      => $ex,
		'other'   => $other,
		'member'  => $member,
		'banned'  => $banned,
		'mod'     => $mod,
	);
	$in      = array_diff( array_keys( $viewers ), array( 'visitor' ) );

	// Who sees what: written by hand from the contract.
	$who = array(
		'profile' => array(
			'public'    => array_keys( $viewers ),
			'loggedin'  => $in,
			'friends'   => array( 'author', 'friend', 'mod' ),
			'onlyme'    => array( 'author', 'mod' ),
			'grouponly' => array( 'author', 'mod' ),
			'nonsense'  => array( 'author', 'mod' ),
		),
		'public'  => array(
			'public'    => array_keys( $viewers ),
			'loggedin'  => $in,
			'friends'   => array( 'author', 'friend', 'mod' ),
			'onlyme'    => array( 'author', 'mod' ),
			'grouponly' => array( 'author', 'member', 'mod' ),
			'nonsense'  => array( 'author', 'mod' ),
		),
		// A public level is BuddyPress's business: our rule alone lets it pass.
		'private' => array(
			'public'    => array_keys( $viewers ),
			'loggedin'  => array( 'author', 'member', 'mod' ),
			'friends'   => array( 'author', 'mod' ),
			'onlyme'    => array( 'author', 'mod' ),
			'grouponly' => array( 'author', 'member', 'mod' ),
			'nonsense'  => array( 'author', 'mod' ),
		),
	);

	$tag   = 'audmatrix' . strtolower( wp_generate_password( 6, false ) );
	$posts = array();
	$meta  = array(); // id => place, level, reply or not.
	foreach ( $who as $place => $levels ) {
		foreach ( array_keys( $levels ) as $level ) {
			$text  = $tag . ' ' . $place . ' ' . $level . ' @bxauddan and @bxaudeli';
			$post  = tau_add(
				$author,
				$text,
				'profile' === $place ? array() : array(
					'component'     => 'groups',
					'item_id'       => $groups[ $place ],
					'hide_sitewide' => 'private' === $place,
				)
			);
			$reply = tau_reply( $author, $post, $tag . ' reply ' . $place . ' ' . $level );
			$last  = (string) $level;
			if ( 'public' !== $level ) {
				tau_assert( buddy_extras_set_activity_audience( $post, 'nonsense' === $last ? 'onlyme' : $last ), 'set ' . $place . ' ' . $level );
			}
			if ( 'nonsense' === $last ) {
				tau_raw( $post, 'nonsense' );
			}
			$meta[ $post ]  = array( $place, $level, 0 );
			$meta[ $reply ] = array( $place, $level, $post );
			foreach ( array( $friend, $ex, $other, $member, $banned, $mod, $author ) as $fan ) {
				bp_activity_add_user_favorite( $post, $fan );
			}
		}
	}
	$all = array_keys( $meta );
	tau_equals( 36, count( $all ), 'the matrix is there: 18 posts with a reply each' );
	$hidden_before = static function ( $id ) use ( $meta ) {
		return 'private' === $meta[ $id ][0];
	};

	// Now the ex is an ex: in the same request, lists cached before.
	tau_as( $ex );
	$before = tau_loop( array( 'search_terms' => $tag . ' profile friends' ), $all );
	tau_equals( 1, count( $before ), 'a friend finds the friends post' );
	friends_remove_friend( $ex, $author );
	tau_equals( array(), tau_loop( array( 'search_terms' => $tag . ' profile friends' ), $all ), 'and no longer at once when the friendship ends (the cached list is dropped)' );

	/*
	 * -----------------------------------------------------------------------
	 * The matrix.
	 * -----------------------------------------------------------------------
	 */
	$table = Buddy_Extras_Activity_Audience_Column::table();
	$list  = implode( ',', $all );
	rest_get_server();
	tau_as( 0 );
	$home = bp_members_get_user_url( $author );
	foreach ( $viewers as $name => $viewer ) {
		$sees = array(); // What our rule lets them see.
		foreach ( $meta as $id => $facts ) {
			if ( in_array( $name, $who[ $facts[0] ][ $facts[1] ], true ) ) {
				$sees[] = $id;
			}
		}
		sort( $sees );
		$only_posts = array_values( array_filter( $sees, static fn( $id ) => ! $meta[ $id ][2] ) );

		// PHP and SQL, asked for someone else than the current member.
		tau_as( 'mod' === $name ? $other : $mod );
		$php = array_values( array_filter( $all, static fn( $id ) => buddy_extras_user_can_see_activity( $id, $viewer ) ) );
		sort( $php );
		tau_equals( $sees, $php, $name . ': the rule in PHP' );
		$sql = array_map( 'intval', $wpdb->get_col( "SELECT a.id FROM {$table} a WHERE a.id IN ( {$list} ) AND " . buddy_extras_activity_audience_sql( 'a', $viewer ) . ' ORDER BY a.id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		tau_equals( $sees, $sql, $name . ': the rule in SQL' );
		$sql = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$table} WHERE id IN ( {$list} ) AND " . buddy_extras_activity_audience_sql( $table, $viewer ) . ' ORDER BY id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		tau_equals( $sees, $sql, $name . ': the rule in SQL without an alias' );
		// The layer's own fragment, used when other code filters it.
		add_filter( 'buddy_extras_visibility_sql', 'strval' );
		$sql = array_map( 'intval', $wpdb->get_col( "SELECT a.id FROM {$table} a WHERE a.id IN ( {$list} ) AND " . buddy_extras_activity_audience_sql( 'a', $viewer ) . ' ORDER BY a.id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		remove_filter( 'buddy_extras_visibility_sql', 'strval' );
		tau_equals( $sees, $sql, $name . ': the rule in SQL, in the form for a filtered layer' );

		// READ for a given member, while a moderator asks.
		foreach ( $meta as $id => $facts ) {
			if ( $facts[2] || 0 === $viewer || 'mod' === $name ) {
				continue;
			}
			$may = in_array( $id, $sees, true ) && ( 'private' !== $facts[0] || in_array( $name, array( 'author', 'member' ), true ) );
			if ( 'private' !== $facts[0] || 'public' !== $facts[1] ) {
				tau_equals( $may, bp_activity_user_can_read( new BP_Activity_Activity( $id ), $viewer ), "{$name}: a moderator asks whether they may read {$facts[0]} {$facts[1]}" );
			}
		}

		tau_as( $viewer );
		foreach ( $meta as $id => $facts ) {
			if ( $facts[2] ) {
				continue;
			}
			// BuddyPress itself refuses a private group to who is not in it.
			$may  = in_array( $id, $sees, true ) && ( 'private' !== $facts[0] || in_array( $name, array( 'author', 'member', 'mod' ), true ) );
			$what = "{$name}: {$facts[0]} {$facts[1]}";
			$post = new BP_Activity_Activity( $id );
			tau_equals( $may, bp_activity_user_can_read( $post ), $what . ', read' );

			// One post by id is still found: READ decides, so a visitor gets the login page.
			$found = bp_activity_get_specific( array( 'activity_ids' => $id ) );
			tau_equals( 1, count( $found['activities'] ), $what . ', bp_activity_get_specific() finds it' );

			list( $status ) = tau_rest( 'GET', 'activity/' . $id );
			tau_equals( $may ? 200 : rest_authorization_required_code(), $status, $what . ', REST single' );
			$oembed = new WP_REST_Request( 'GET', '/oembed/1.0/embed/activity' );
			$oembed->set_param( 'url', $home . bp_get_activity_slug() . '/' . $id . '/' );
			tau_equals( $may ? 200 : 404, (int) rest_do_request( $oembed )->get_status(), $what . ', oEmbed' );

			if ( $viewer && 'author' !== $name ) {
				// A reply: through BuddyPress's function and through REST. Groups
				// have rules of their own about who may reply, so there only "no" counts.
				$may_reply = in_array( $id, $sees, true );
				if ( ! $may_reply || 'profile' === $facts[0] ) {
					$made = tau_reply( $viewer, $id, 'reply of ' . $name );
					tau_equals( $may_reply, $made > 0, $what . ', reply' );
					list( $status, $data ) = tau_rest(
						'POST',
						'activity',
						array(
							'type'              => 'activity_comment',
							'primary_item_id'   => $id,
							'secondary_item_id' => $id,
							'content'           => 'REST reply of ' . $name,
						)
					);
					tau_equals( $may_reply ? 200 : rest_authorization_required_code(), $status, $what . ', REST reply' );
					foreach ( array_filter( array( $made, 200 === $status ? (int) $data[0]['id'] : 0 ) ) as $extra ) {
						tau_equals( array( 'nonsense' === $facts[1] ? 'onlyme' : $facts[1], 'public' === $facts[1] ? 0 : 1 ), tau_stored( $extra ), $what . ', the reply has the audience of its post' );
						bp_activity_delete_comment( $id, $extra );
					}
				}
				// BuddyPress's endpoint keeps the favorites of the first member who asks.
				$GLOBALS['wp_rest_server'] = null;
				list( $status )            = tau_rest( 'POST', 'activity/' . $id . '/favorite' );
				tau_equals( $may, 200 === $status, $what . ', REST favorite' );
				if ( $may ) {
					// It was a favorite: that took it away. Put it back.
					bp_activity_add_user_favorite( $id, $viewer );
				}
			}
		}

		// Lists. Hidden before its level (a private group): out of site-wide lists for everyone.
		$wide       = static fn( $ids ) => array_values( array_filter( $ids, static fn( $id ) => ! $hidden_before( $id ) ) );
		$wide_posts = $wide( $only_posts );
		tau_equals( $wide_posts, tau_loop( array( 'search_terms' => $tag ), $all ), $name . ': the directory, searched' );
		tau_equals( $wide_posts, tau_loop( array( 'include' => $all ), $all ), $name . ': a list of ids' );
		$wide_stream = $wide( $sees );
		tau_equals(
			$wide_stream,
			tau_loop(
				array(
					'include'          => $all,
					'display_comments' => 'stream',
				),
				$all
			),
			$name . ': a stream with replies as rows (feeds)'
		);
		$counted = bp_activity_get(
			array(
				'in'          => $all,
				'per_page'    => 3,
				'page'        => 1,
				'count_total' => true,
			)
		);
		tau_equals( array( min( 3, count( $wide_posts ) ), count( $wide_posts ) ), array( count( $counted['activities'] ), (int) $counted['total'] ), $name . ': the page is full and the total right' );

		// The author's profile. They themselves see everything of theirs there.
		$profile = tau_loop(
			array(
				'user_id' => $author,
				'scope'   => 'just-me',
			),
			$all
		);
		tau_equals( 'author' === $name ? $sees : $wide_stream, $profile, $name . ": the author's profile" );
		if ( $viewer ) {
			$friends_scope = tau_loop(
				array(
					'user_id' => $viewer,
					'scope'   => 'friends',
				),
				$all
			);
			tau_equals( 'friend' === $name ? $wide_posts : array(), $friends_scope, $name . ': their friends\' posts' );
			$group_posts = array_values( array_filter( $only_posts, static fn( $id ) => 'profile' !== $meta[ $id ][0] ) );
			tau_equals(
				in_array( $name, array( 'author', 'member' ), true ) ? $group_posts : array(),
				tau_loop(
					array(
						'user_id' => $viewer,
						'scope'   => 'groups',
					),
					$all
				),
				$name . ': their groups'
			);
			// Own favorites: BuddyPress shows hidden posts there too.
			$favorites = tau_loop(
				array(
					'user_id' => $viewer,
					'scope'   => 'favorites',
				),
				$all
			);
			tau_equals( $only_posts, $favorites, $name . ': their favorites' );
			if ( in_array( $name, array( 'other', 'member' ), true ) ) {
				$mentions = tau_loop(
					array(
						'user_id' => $viewer,
						'scope'   => 'mentions',
					),
					$all
				);
				tau_equals( $only_posts, $mentions, $name . ': where they are mentioned' );
			}
		}
		list( , $data ) = tau_rest(
			'GET',
			'activity',
			array(
				'include'  => $all,
				'per_page' => 100,
			)
		);
		$rest           = array_map( 'intval', wp_list_pluck( (array) $data, 'id' ) );
		sort( $rest );
		tau_equals( 'mod' === $name ? array_values( array_intersect( $only_posts, $rest ) ) : $wide_posts, $rest, $name . ': the REST list' );
		if ( $rest ) {
			$levels = array_unique( wp_list_pluck( $data, 'buddy_extras_audience' ) );
			tau_assert( in_array( 'public', $levels, true ), $name . ': REST says the audience' );
		}
	}

	// A loop of ids that also asks for hidden posts (a saved list of posts): still the rule.
	tau_as( $other );
	$saved = tau_loop(
		array(
			'include'     => $all,
			'show_hidden' => true,
		),
		$all
	);
	foreach ( $saved as $id ) {
		tau_assert( buddy_extras_user_can_see_activity( $id, $other ), 'a list of ids with show_hidden shows nothing closed' );
	}
	$one = (int) array_search( array( 'profile', 'friends', 0 ), $meta, true );
	tau_equals(
		array(),
		tau_loop(
			array(
				'include'     => array( $one ),
				'show_hidden' => true,
			),
			$all
		),
		'also when it is one id'
	);

	// A trick reader: "OR the author is …" of BuddyPress's search can't get around the rule.
	tau_as( $other );
	add_filter( 'bp_activity_get_include_user_search', '__return_true' );
	$found = tau_loop( array( 'search_terms' => 'bxaudann' ), $all );
	remove_filter( 'bp_activity_get_include_user_search', '__return_true' );
	foreach ( $found as $id ) {
		tau_assert( buddy_extras_user_can_see_activity( $id, $other ), 'a search for the author shows nothing closed' );
	}
	tau_assert( count( $found ) > 0, 'and does find the open posts' );

	// Banned and joined since, in the same request.
	$group_post = array_search( array( 'public', 'grouponly', 0 ), $meta, true );
	tau_as( $member );
	$ask = array( 'include' => array( $group_post ) );
	tau_equals( array( $group_post ), tau_loop( $ask, $all ), 'a member of the group finds its post' );
	groups_leave_group( $groups['public'], $member );
	tau_equals( array(), tau_loop( $ask, $all ), 'not after leaving' );
	groups_join_group( $groups['public'], $member );
	tau_equals( array( $group_post ), tau_loop( $ask, $all ), 'again after joining' );

	// The priming: a page of posts and replies asks one query, or two with the posts of replies.
	wp_cache_flush_group( 'bp_activity' );
	foreach ( $all as $id ) {
		wp_cache_delete( $id, 'bp_activity' );
	}
	$queries = $wpdb->num_queries;
	buddy_extras_prime_activity_audiences( $all );
	foreach ( $all as $id ) {
		buddy_extras_get_activity_audience( $id );
	}
	tau_assert( $wpdb->num_queries - $queries <= 2, 'a page of audiences takes at most two queries (took ' . ( $wpdb->num_queries - $queries ) . ')' );
	bp_activity_get( array( 'in' => $all ) );
	$queries = $wpdb->num_queries;
	foreach ( $all as $id ) {
		if ( ! $meta[ $id ][2] ) {
			buddy_extras_get_activity_audience( $id );
		}
	}
	tau_equals( $queries, $wpdb->num_queries, 'after a loop of BuddyPress none' );

	/*
	 * -----------------------------------------------------------------------
	 * The SQL of BuddyPress that is rewritten.
	 * -----------------------------------------------------------------------
	 */
	$seen  = array();
	$catch = static function ( $where ) use ( &$seen ) {
		$seen = $where;
		return $where;
	};
	add_filter( 'bp_activity_get_where_conditions', $catch, 5 );
	bp_activity_get( array( 'per_page' => 1 ) );
	tau_equals( 'a.hide_sitewide = 0', $seen['hidden_sql'] ?? '', "BuddyPress's own test of hide_sitewide still has the form we open" );
	tau_as( $other );
	bp_activity_get(
		array(
			'per_page' => 1,
			'scope'    => 'just-me',
			'filter'   => array( 'user_id' => $author ),
		)
	);
	tau_assert( false !== strpos( $seen['scope_query_sql'] ?? '', 'a.hide_sitewide = 0' ), 'and so has the one in its scopes' );
	remove_filter( 'bp_activity_get_where_conditions', $catch, 5 );
	$open = buddy_extras_activity_audience_unhidden_sql( 'a' );
	tau_equals( "( {$open} AND b = 'a.hide_sitewide = 0' AND c = 'it\\'s a.hide_sitewide = 0' )", buddy_extras_audience_open_hidden( "( a.hide_sitewide = 0 AND b = 'a.hide_sitewide = 0' AND c = 'it\\'s a.hide_sitewide = 0' )" ), 'what someone typed in quotes is never rewritten' );
	tau_equals( 'aa.hide_sitewide = 0 AND a.hide_sitewide = 01', buddy_extras_audience_open_hidden( 'aa.hide_sitewide = 0 AND a.hide_sitewide = 01' ), 'nor something that looks like it' );
	tau_equals( '( 1 = 0 )', buddy_extras_activity_audience_sql( 'a; DROP', $other ), 'a strange alias gives nothing' );
	$clauses = buddy_extras_audience_sql_clauses( array( 'where_conditions' => array( 'hidden_sql' => 'a.hide_sitewide = 0' ) ) );
	tau_assert( isset( $clauses['where_conditions']['buddy_extras_audience'] ) && $open === $clauses['where_conditions']['hidden_sql'], "BuddyPress 15's clauses get the same" );

	/*
	 * -----------------------------------------------------------------------
	 * What a new post gets.
	 * -----------------------------------------------------------------------
	 */
	$cases = array(
		// field, group, wall, expected stored.
		array( 'loggedin', '', 0, array( 'loggedin', 1 ) ),
		array( 'friends', '', 0, array( 'friends', 1 ) ),
		array( 'onlyme', '', 0, array( 'onlyme', 1 ) ),
		array( 'public', '', 0, array( 'public', 0 ) ),
		array( 'grouponly', '', 0, array( 'onlyme', 1 ) ),
		array( 'everybody!', '', 0, array( 'onlyme', 1 ) ),
		array( array( 'public' ), '', 0, array( 'onlyme', 1 ) ),
		array( 'grouponly', 'public', 0, array( 'grouponly', 1 ) ),
		array( 'friends', 'public', 0, array( 'grouponly', 1 ) ),
		array( 'onlyme', 'public', 0, array( 'grouponly', 1 ) ),
		array( 'loggedin', 'private', 0, array( 'grouponly', 1 ) ),
		array( 'public', 'private', 0, array( 'public', 1 ) ),
		array( 'onlyme', '', $friend, array( 'friends', 1 ) ),
		array( 'friends', '', $friend, array( 'friends', 1 ) ),
		array( 'friends', '', $other, array( 'loggedin', 1 ) ),
		array( null, '', 0, array( 'public', 0 ) ),
	);
	foreach ( $cases as $case ) {
		$id = tau_form( $author, 'A choice', $case[0], $case[1] ? $groups[ $case[1] ] : 0, $case[2] );
		tau_equals( $case[3], tau_stored( $id ), 'a form with ' . wp_json_encode( array_slice( $case, 0, 3 ) ) );
		tau_equals( (string) ( $case[2] ? $case[2] : '' ), (string) bp_activity_get_meta( $id, BUDDY_EXTRAS_AUDIENCE_WALL_META ), 'and whose Wall it is on is kept' );
	}
	$id = tau_form( $author, 'Forged', 'friends', 0, 0, 'wrong' );
	tau_equals( array( 'public', 0 ), tau_stored( $id ), 'without the nonce of the form the field is not read' );
	tau_settings( array( 'audience_default' => 'friends' ) );
	tau_equals( array( 'friends', 1 ), tau_stored( tau_form( $author, 'Default' ) ), "a form without the field gets the site's default" );
	tau_equals( array( 'grouponly', 1 ), tau_stored( tau_form( $author, 'Default', null, $groups['public'] ) ), 'narrowed to the group' );
	tau_as( $author );
	tau_equals( array( 'public', 0 ), tau_stored( tau_add( $author, 'By code' ) ), 'a post made by code stays public' );
	$_POST = array(
		'_wpnonce_post_update'  => wp_create_nonce( 'post_update' ),
		'buddy_extras_audience' => 'onlyme',
	);
	tau_equals( array( 'public', 0 ), tau_stored( tau_add( $other, "Someone else's, in the same request" ) ), 'so does one by somebody else during the request' );
	tau_equals( array( 'public', 0 ), tau_stored( tau_add( $author, 'Another type', array( 'type' => 'new_avatar' ) ) ), 'and another kind of activity' );
	$_POST = array();
	tau_settings( array( 'audience_default' => 'public' ) );

	$level_names = static fn( $args ) => array_keys( buddy_extras_activity_audience_levels( $args )['levels'] );
	tau_equals( array( 'public', 'loggedin', 'friends', 'onlyme' ), $level_names( array( 'user_id' => $author ) ), 'offered on the own profile' );
	tau_equals(
		array( 'public', 'loggedin', 'grouponly' ),
		$level_names(
			array(
				'user_id'  => $author,
				'group_id' => $groups['public'],
			)
		),
		'in a public group'
	);
	tau_equals(
		array( 'public', 'loggedin', 'friends' ),
		$level_names(
			array(
				'user_id'      => $author,
				'wall_user_id' => $friend,
			)
		),
		"on a friend's profile"
	);
	$private = buddy_extras_activity_audience_levels(
		array(
			'user_id'  => $author,
			'group_id' => $groups['private'],
		)
	);
	tau_equals( array( array(), true, 'Audience private is a private group: only its members can see this post.' ), array( $private['levels'], $private['locked'], $private['sentence'] ), 'nothing to choose in a private group' );
	$moved = buddy_extras_activity_audience_move(
		'onlyme',
		array(
			'user_id'  => $author,
			'group_id' => $groups['public'],
		)
	);
	tau_equals( array( 'grouponly', true, '“Only me” does not exist in Audience public. This post is now for Group members.' ), array_values( $moved ), 'the words when the place changes' );
	$visibility = bp_get_option( '_bp_community_visibility' );
	bp_update_option( '_bp_community_visibility', array( 'global' => 'members' ) );
	tau_equals( array( 'public', 'friends', 'onlyme' ), $level_names( array( 'user_id' => $author ) ), 'a site for members only does not offer logged-in members' );
	tau_equals( array( 'loggedin', 1 ), tau_stored( tau_form( $author, 'Members only', 'loggedin' ) ), 'but keeps it for who asks' );
	if ( false === $visibility ) {
		bp_delete_option( '_bp_community_visibility' );
	} else {
		bp_update_option( '_bp_community_visibility', $visibility );
	}

	/*
	 * -----------------------------------------------------------------------
	 * The latest update.
	 * -----------------------------------------------------------------------
	 */
	$latest  = static function () use ( $author ) {
		$update = bp_get_user_meta( $author, 'bp_latest_update', true );
		return is_array( $update ) ? (int) $update['id'] : 0;
	};
	$open_id = tau_form( $author, 'Seen by all ' . $tag, 'public' );
	tau_equals( $open_id, $latest(), 'a post for everyone is the latest update' );
	$closed = tau_form( $author, 'SECRET ' . $tag, 'friends' );
	tau_equals( $open_id, $latest(), 'one for friends is not, also not for friends' );
	// The net: a value someone else left behind.
	$secret = array(
		'id'      => $closed,
		'content' => 'SECRET ' . $tag,
	);
	bp_update_user_meta( $author, 'bp_latest_update', $secret );
	tau_as( 0 );
	tau_equals( '', bp_get_activity_latest_update( $author ), 'the profile header does not print it' );
	$people = bp_core_get_users( array( 'include' => array( $author ) ) );
	tau_assert( empty( $people['users'][0]->latest_update ), 'member lists and the Members block do not get it' );
	if ( bp_has_members( array( 'include' => array( $author ) ) ) ) {
		bp_the_member();
		tau_equals( '', (string) bp_get_member_latest_update(), 'the members directory does not print it' );
		$GLOBALS['members_template']->member->latest_update = maybe_serialize( $secret );
		tau_equals( '', (string) bp_get_member_latest_update(), 'also when a list of other code holds it' );
	}
	list( , $data ) = tau_rest( 'GET', 'members/' . $author, array( 'populate_extras' => true ) );
	tau_assert( false === strpos( (string) wp_json_encode( $data ), 'SECRET' ), 'REST members does not give it' );

	tau_as( $author );
	bp_update_user_meta(
		$author,
		'bp_latest_update',
		array(
			'id'      => $open_id,
			'content' => 'Seen by all',
		)
	);
	tau_equals( true, buddy_extras_change_activity_audience( $open_id, 'onlyme' ), 'made smaller' );
	tau_assert( $latest() > 0 && $open_id !== $latest() && 'public' === buddy_extras_get_activity_audience( $latest() ), 'the latest update becomes the newest post for everyone' );
	tau_equals( true, buddy_extras_change_activity_audience( $open_id, 'public' ), 'made bigger again: nobody replied' );
	tau_equals( $open_id, $latest(), 'and is the latest update again' );
	tau_equals( array( 'public', 0 ), tau_stored( $open_id ), 'open again as it was' );

	/*
	 * -----------------------------------------------------------------------
	 * Mentions, emails, notices.
	 * -----------------------------------------------------------------------
	 */
	$mentions = static fn( $user_id ) => array_map( 'intval', (array) bp_get_user_meta( $user_id, 'bp_new_mentions', true ) );
	tau_mailed();
	$id       = tau_form( $author, 'Hi @bxaudbea and @bxauddan ' . $tag, 'friends' );
	tau_equals( array( 'bea' ), tau_mailed(), 'a mention is emailed only to who may see the post' );
	tau_equals( array( 1, 0 ), array( tau_notices( $friend, array( $id ) ), tau_notices( $other, array( $id ) ) ), 'and only they get a notice' );
	tau_equals( array( true, false ), array( in_array( $id, $mentions( $friend ), true ), in_array( $id, $mentions( $other ), true ) ), 'and a count' );
	$id = tau_form( $author, 'Hi @bxauddan again ' . $tag, 'public' );
	tau_equals( array( 'dan' ), tau_mailed(), 'a post for everyone tells everyone mentioned' );

	// Replies: dan and bea reply, then the post is for friends only; bea replies to dan.
	$dan_reply = tau_reply( $other, $id, 'Thanks @bxaudeli' );
	tau_assert( $dan_reply > 0, 'a reply is possible' );
	$mailed = tau_mailed();
	tau_equals( array( 'ann', 'eli' ), $mailed, 'the author and the member mentioned in the reply are told' );
	tau_assert( tau_notices( $member, array( $dan_reply ) ) > 0 && in_array( $dan_reply, $mentions( $member ), true ), 'with a notice and a count' );
	tau_as( $author );
	$rules = buddy_extras_activity_audience_change_rules( $id, $author );
	tau_equals( array( 'public', 'loggedin', 'friends', 'onlyme' ), array_keys( $rules ), 'the choices for this post' );
	tau_equals( array( true, true, '', 'Dan replied and will no longer see this post.', array( $other ) ), array( $rules['public']['current'], $rules['friends']['allowed'], $rules['friends']['reason'], $rules['friends']['note'], $rules['friends']['lost'] ), 'who loses it is said' );
	tau_equals( '', $rules['loggedin']['note'], 'nobody loses it when logged-in members keep it' );
	$fired = array();
	$watch = static function ( $post, $new, $old ) use ( &$fired ) {
		$fired[] = array( $post, $new, $old );
	};
	add_action( 'buddy_extras_activity_audience_changed', $watch, 10, 3 );
	tau_equals( true, buddy_extras_change_activity_audience( $id, 'friends' ), 'the author makes it smaller' );
	tau_equals( array( array( $id, 'friends', 'public' ) ), $fired, 'the action says so, once' );
	tau_equals( array( array( 'friends', 1 ), array( 'friends', 1 ) ), array( tau_stored( $id ), tau_stored( $dan_reply ) ), 'the reply follows' );
	tau_equals( array( 0, false ), array( tau_notices( $other, array( $id, $dan_reply ) ), in_array( $id, $mentions( $other ), true ) ), 'the unread notice and the count of dan are gone' );
	tau_equals( array( 0, false ), array( tau_notices( $member, array( $dan_reply ) ), in_array( $dan_reply, $mentions( $member ), true ) ), 'and those of eli about the reply' );
	tau_equals( 0, tau_reply( $other, $id, 'Once more' ), 'dan can not reply any more' );
	tau_mailed();
	$bea_reply = tau_reply( $friend, $id, 'For dan @bxauddan', $dan_reply );
	tau_assert( $bea_reply > 0, 'bea can' );
	tau_equals( array( 'ann' ), tau_mailed(), 'the author hears of it, dan, whose reply it answers, does not' );
	tau_equals( 0, tau_notices( $other, array( $bea_reply ) ), 'also not by a notice' );

	/*
	 * -----------------------------------------------------------------------
	 * Changing.
	 * -----------------------------------------------------------------------
	 */
	$rules = buddy_extras_activity_audience_change_rules( $id, $author );
	tau_equals( array( false, 'Bea replied when only your friends could see this.' ), array( $rules['public']['allowed'], $rules['public']['reason'] ), 'bigger is refused: bea replied for friends' );
	tau_equals( array( false, true ), array( $rules['loggedin']['allowed'], $rules['onlyme']['allowed'] ), 'also logged-in members; smaller always' );
	tau_as( $author );
	$refused = buddy_extras_change_activity_audience( $id, 'public' );
	tau_assert( is_wp_error( $refused ) && 'Bea replied when only your friends could see this.' === $refused->get_error_message(), 'and the member reads why' );
	tau_equals( true, buddy_extras_change_activity_audience( $id, 'onlyme' ), 'down to only me' );
	$refused = buddy_extras_change_activity_audience( $id, 'loggedin' );
	tau_assert( is_wp_error( $refused ) && 'Bea replied when only your friends could see this.' === $refused->get_error_message(), 'what she wrote for is remembered through changes' );
	tau_equals( true, buddy_extras_change_activity_audience( $id, 'friends' ), 'back to friends is fine: dan wrote for everyone, bea for friends' );
	$refused = buddy_extras_change_activity_audience( $id, 'onlyme', array( 'user_id' => $friend ) );
	tau_assert( is_wp_error( $refused ) && 403 === $refused->get_error_data()['status'], 'nobody else can change it' );
	$refused = buddy_extras_change_activity_audience( $id, 'grouponly' );
	tau_assert( is_wp_error( $refused ), 'nor to what the place does not offer' );
	$refused = buddy_extras_change_activity_audience( $bea_reply, 'onlyme', array( 'force' => true ) );
	tau_assert( is_wp_error( $refused ), 'a reply has no audience of its own' );
	tau_assert( is_wp_error( buddy_extras_change_activity_audience( 999999999, 'onlyme', array( 'force' => true ) ) ), 'nor has a post that does not exist' );
	tau_equals( true, buddy_extras_change_activity_audience( $id, 'public', array( 'force' => true ) ), 'a moderator can' );
	tau_equals( array( array( 'public', 0 ), array( 'public', 0 ) ), array( tau_stored( $id ), tau_stored( $bea_reply ) ), 'with the replies' );
	remove_action( 'buddy_extras_activity_audience_changed', $watch, 10 );

	// A post that was hidden for another reason stays hidden, also while limited, and after.
	$hidden = tau_add( $author, 'Hidden by other code ' . $tag, array( 'hide_sitewide' => 1 ) );
	tau_as( $author );
	buddy_extras_change_activity_audience( $hidden, 'friends' );
	tau_as( $friend );
	tau_equals( array(), tau_loop( array( 'include' => array( $hidden ) ), array( $hidden ) ), 'limiting a hidden post does not bring it into the streams of friends' );
	tau_equals( true, buddy_extras_activity_is_hidden( $hidden ), 'and code can ask that' );
	tau_equals( false, buddy_extras_activity_is_hidden( $closed ), 'which is not so for a post that is only limited' );
	tau_as( $author );
	buddy_extras_change_activity_audience( $hidden, 'onlyme' );
	buddy_extras_change_activity_audience( $hidden, 'public' );
	tau_equals( array( 'public', 1 ), tau_stored( $hidden ), 'for everyone again it is as hidden as before' );

	/*
	 * -----------------------------------------------------------------------
	 * Saving again, moving, REST.
	 * -----------------------------------------------------------------------
	 */
	$activity                = new BP_Activity_Activity( $closed );
	$activity->content       = 'Edited ' . $tag;
	$activity->hide_sitewide = 0;
	$activity->save();
	tau_equals( array( 'friends', 1 ), tau_stored( $closed ), 'saving a limited post again leaves it closed' );
	bp_activity_add(
		array(
			'id'        => $closed,
			'user_id'   => $author,
			'component' => 'activity',
			'type'      => 'activity_update',
			'content'   => 'Written again ' . $tag,
		)
	);
	tau_equals( array( 'friends', 1 ), tau_stored( $closed ), 'also through bp_activity_add()' );

	$in_group            = tau_form( $author, 'For the group', 'grouponly', $groups['public'] );
	$in_group_reply      = tau_reply( $member, $in_group, 'In the group' );
	$activity            = new BP_Activity_Activity( $in_group );
	$activity->component = 'activity';
	$activity->item_id   = 0;
	$activity->save();
	tau_equals( array( array( 'onlyme', 1 ), array( 'onlyme', 1 ) ), array( tau_stored( $in_group ), tau_stored( $in_group_reply ) ), 'a post for group members that leaves the group is for nobody new' );
	$in_private          = tau_form( $author, 'In private', null, $groups['private'] );
	$activity            = new BP_Activity_Activity( $in_private );
	$activity->component = 'activity';
	$activity->item_id   = 0;
	$activity->save();
	tau_equals( array( 'onlyme', 1 ), tau_stored( $in_private ), 'nor is one that leaves a private group' );

	tau_as( $author );
	tau_mailed();
	list( $status, $data ) = tau_rest(
		'POST',
		'activity',
		array(
			'content'               => 'By REST @bxauddan',
			'buddy_extras_audience' => 'friends',
		)
	);
	tau_equals( array( 200, 'friends' ), array( $status, $data[0]['buddy_extras_audience'] ?? '' ), 'REST makes a limited post' );
	$rest_id                     = (int) $data[0]['id'];
	$tau_created['activities'][] = $rest_id;
	tau_equals( array( 'friends', 1 ), tau_stored( $rest_id ), 'stored' );
	tau_equals( array(), tau_mailed(), 'before the mention goes out' );
	list( $status ) = tau_rest(
		'PUT',
		'activity/' . $rest_id,
		array(
			'type'    => 'activity_update',
			'content' => 'Changed',
			'hidden'  => false,
		)
	);
	tau_equals( array( 200, 'friends', 1 ), array_merge( array( $status ), tau_stored( $rest_id ) ), 'the hidden of REST can not reopen it' );
	list( $status, $data ) = tau_rest(
		'PUT',
		'activity/' . $rest_id,
		array(
			'type'                  => 'activity_update',
			'content'               => 'Changed again',
			'buddy_extras_audience' => 'onlyme',
		)
	);
	tau_equals( array( 200, 'onlyme' ), array( $status, $data[0]['buddy_extras_audience'] ?? '' ), 'REST changes the audience' );
	list( $status ) = tau_rest(
		'PUT',
		'activity/' . $rest_id,
		array(
			'type'                  => 'activity_update',
			'content'               => 'x',
			'buddy_extras_audience' => 'mars',
		)
	);
	tau_equals( 400, $status, 'to one of the levels only' );
	tau_equals( true, buddy_extras_change_activity_audience( $rest_id, 'friends' ), 'opened to friends' );
	tau_reply( $friend, $rest_id, 'A friend replies' );
	tau_as( $author );
	list( $status, $data ) = tau_rest(
		'PUT',
		'activity/' . $rest_id,
		array(
			'type'                  => 'activity_update',
			'content'               => 'NOT SAVED',
			'buddy_extras_audience' => 'public',
		)
	);
	tau_equals( array( 403, 'Bea replied when only your friends could see this.' ), array( $status, $data['message'] ?? '' ), 'REST refuses with the reason' );
	tau_assert( false === strpos( ( new BP_Activity_Activity( $rest_id ) )->content, 'NOT SAVED' ), 'and saves nothing of the request' );
	list( $status ) = tau_rest(
		'POST',
		'activity',
		array(
			'content' => 'No field',
		)
	);
	tau_equals( 200, $status, 'a REST post without the field' );
	$no_field                    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE user_id = %d', $table, $author ) );
	$tau_created['activities'][] = $no_field;
	tau_equals( array( 'public', 0 ), tau_stored( $no_field ), 'is for everyone: no choice is left over from the request before' );

	/*
	 * -----------------------------------------------------------------------
	 * Links, export, wp-admin.
	 * -----------------------------------------------------------------------
	 */
	$go      = static fn( $id ) => apply_filters_ref_array( 'bp_activity_permalink_redirect_url', array( 'the-profile', new BP_Activity_Activity( $id ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.
	$a_reply = tau_reply( $friend, $closed, 'A reply under a closed post' );
	tau_as( 0 );
	tau_assert( 0 === strpos( (string) $go( $closed ), wp_login_url() ), '/activity/p/<id>/ sends a visitor to the login page' );
	tau_assert( 0 === strpos( (string) $go( $a_reply ), wp_login_url() ), 'also for a reply' );
	tau_as( $other );
	tau_equals( bp_get_activity_directory_permalink(), $go( $closed ), 'and a member who may not see it to the directory' );
	tau_as( $friend );
	tau_equals( array( 'the-profile', 'the-profile', 'the-profile' ), array( $go( $closed ), $go( $a_reply ), $go( $no_field ) ), 'a friend goes on' );

	$tau_exempt = null;
	tau_as( 0 );
	$export     = bp_activity_personal_data_exporter( 'bxaudann@example.invalid', 1 );
	$tau_exempt = false;
	$found      = array();
	foreach ( $export['data'] as $item ) {
		$found[ $item['item_id'] ] = wp_list_pluck( $item['data'], 'value', 'name' );
	}
	tau_equals( 'My friends', $found[ 'bp-activity-' . $closed ]['Who can see it'] ?? '', 'the personal data export holds the limited posts and says who can see them' );
	tau_equals( array( 'Friends', 'Everyone' ), array( buddy_extras_audience_admin_column( '', 'buddy_extras_audience', array( 'id' => $closed ) ), buddy_extras_audience_admin_column( '', 'buddy_extras_audience', array( 'id' => $no_field ) ) ), 'the Activity screen of wp-admin says it' );
	tau_assert( isset( apply_filters( 'bp_activity_list_table_get_columns', array() )['buddy_extras_audience'] ), 'in a column' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's.

	/*
	 * -----------------------------------------------------------------------
	 * A group's administrator and a closed post.
	 * -----------------------------------------------------------------------
	 */
	groups_join_group( $groups['public'], $other );
	( new BP_Groups_Member( $other, $groups['public'] ) )->promote( 'admin' );
	$for_one = array_search( array( 'public', 'onlyme', 0 ), $meta, true );
	tau_as( $other );
	tau_equals( false, bp_activity_user_can_delete( new BP_Activity_Activity( $for_one ) ), 'a group admin can not manage a post they may not see' );
	list( $status ) = tau_rest(
		'PUT',
		'activity/' . $for_one,
		array(
			'content' => 'x',
			'type'    => 'activity_update',
		)
	);
	tau_equals( rest_authorization_required_code(), $status, 'nor read it through a REST update' );
	tau_as( $friend );
	buddy_extras_set_activity_audience( $closed, 'onlyme' );
	tau_equals( true, bp_activity_user_can_delete( new BP_Activity_Activity( $a_reply ) ), 'but everyone can still delete their own reply' );

	/*
	 * -----------------------------------------------------------------------
	 * The module off, and the plugin off.
	 * -----------------------------------------------------------------------
	 */
	tau_settings( array( 'audience' => false ) );
	tau_equals( true, buddy_extras_activity_audience_enforced(), 'off with limited posts: still enforced' );
	tau_as( $other );
	$tau_friends = (int) array_search( array( 'profile', 'friends', 0 ), $meta, true );
	tau_equals( array( false, false, array() ), array( buddy_extras_user_can_see_activity( $tau_friends ), bp_activity_user_can_read( new BP_Activity_Activity( $tau_friends ) ), tau_loop( array( 'include' => array( $tau_friends ) ), $all ) ), 'and limited posts stay closed' );
	tau_settings( array( 'audience_default' => 'friends' ) );
	tau_equals( array( 'public', 0 ), tau_stored( tau_form( $author, 'While off' ) ), 'a new post has no default any more' );
	tau_equals( array( 'onlyme', 1 ), tau_stored( tau_form( $author, 'From a form that was open', 'onlyme' ) ), 'but a choice that was made is kept' );
	$refused = buddy_extras_change_activity_audience( $no_field, 'onlyme' );
	tau_assert( is_wp_error( $refused ), 'nothing can be changed by members' );
	tau_settings( array( 'audience' => true ) );

	// A reply written while the plugin was not running: no level, only hidden by BuddyPress.
	$late = tau_reply( $friend, $tau_friends, 'While the plugin was off' );
	$wpdb->update( $table, array( 'privacy' => 'public' ), array( 'id' => $late ) );
	bp_activity_delete_meta( $late, BUDDY_EXTRAS_AUDIENCE_WRITTEN_META );
	buddy_extras_activity_audience_forget( $tau_friends );
	tau_equals( false, buddy_extras_user_can_see_activity( $late, $other ), 'a reply that lost its level is still judged by its post' );
	$sql = $wpdb->get_col( "SELECT a.id FROM {$table} a WHERE a.id = {$late} AND " . buddy_extras_activity_audience_sql( 'a', $other ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	tau_equals( array(), $sql, 'in SQL too' );
	tau_as( $author );
	$rules = buddy_extras_activity_audience_change_rules( $tau_friends, $author );
	tau_equals( false, $rules['public']['allowed'], 'and counts as written for friends' );
	tau_equals( true, buddy_extras_change_activity_audience( $tau_friends, 'onlyme' ), 'a change' );
	tau_equals( array( 'onlyme', 'friends' ), array( tau_stored( $late )[0], bp_activity_get_meta( $late, BUDDY_EXTRAS_AUDIENCE_WRITTEN_META ) ), 'puts it in step and remembers that' );

	// The option is right, whatever it said.
	buddy_extras_activity_audience_update_state( array( 'limited' => false ) );
	tau_equals( true, Buddy_Extras_Activity_Audience_Column::refresh_limited(), 'asking the database finds the limited posts' );
	tau_equals( true, buddy_extras_activity_audience_state( 'limited' ), 'and keeps that' );
	ob_start();
	require_once BUDDY_EXTRAS_DIR . 'includes/class-buddy-extras-settings.php';
	buddy_extras_audience_render_tab( 'audience' );
	$tab = (string) ob_get_clean();
	tau_assert( false !== strpos( $tab, 'buddy-extras-audience-default' ) && false === strpos( $tab, 'buddy-extras-audience-problem' ), 'the settings tab shows the setting' );
	buddy_extras_activity_audience_update_state( array( 'column' => 'refused' ) );
	tau_equals( array( false, 'public', false ), array( buddy_extras_activity_audience_storage()->stores(), buddy_extras_get_activity_audience( $closed ), buddy_extras_set_activity_audience( $closed, 'friends' ) ), 'without the column nothing is offered or stored' );
	buddy_extras_activity_audience_update_state( array( 'column' => 'ok' ) );
} catch ( Throwable $e ) {
	tau_assert( false, 'uncaught ' . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

$tau_exempt = true;
tau_restore();

$tau_failed = count( (array) $GLOBALS['tau_failures'] );
if ( $tau_failed > 0 ) {
	WP_CLI::error( sprintf( 'Post Audience: %d failed, %d passed.', $tau_failed, $tau_passes ) );
}
WP_CLI::success( sprintf( 'Post Audience: all %d checks passed.', $tau_passes ) );
