<?php
/**
 * Activity Feed: the personal feed (roadmap ACT-04). Two activity scopes,
 * `communitykit_feed` (My Feed, newest first) and `communitykit_feed_top`
 * (Top: the same posts of the last days, ranked), their tabs on the
 * activity directory in both packs, and opening the directory on My Feed.
 *
 * The scope is built from BuddyPress's own scope clauses (friends, groups,
 * mentions, just-me) and Following's, joined with OR, so the query stays
 * one indexed BP_Activity_Query (user_id IN, component + item_id IN) and
 * BuddyPress paginates it. Blocked and muted members are left out in the
 * same WHERE (user_id NOT IN).
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The My Feed scope.
 *
 * @since 1.5.0
 */
const COMMUNITYKIT_FEED_SCOPE = 'communitykit_feed';

/**
 * The Top scope.
 *
 * @since 1.5.0
 */
const COMMUNITYKIT_FEED_TOP_SCOPE = 'communitykit_feed_top';

/**
 * Hooks the scopes and tabs while the personal feed is on.
 *
 * @since 1.5.0
 */
function communitykit_feed_scope_setup() {
	if ( ! communitykit_get_setting( 'feed_personal' ) ) {
		return;
	}

	add_filter( 'bp_activity_set_' . COMMUNITYKIT_FEED_SCOPE . '_scope_args', 'communitykit_feed_scope_args', 10, 2 );
	add_action( 'bp_before_activity_type_tab_friends', 'communitykit_feed_legacy_tabs' );
	add_filter( 'bp_nouveau_get_activity_directory_nav_items', 'communitykit_feed_nouveau_tabs' );
	add_action( 'bp_actions', 'communitykit_feed_legacy_start_scope' );
	add_action( 'wp_enqueue_scripts', 'communitykit_feed_nouveau_start_scope', 20 );

	if ( communitykit_get_setting( 'feed_top' ) ) {
		add_filter( 'bp_activity_set_' . COMMUNITYKIT_FEED_TOP_SCOPE . '_scope_args', 'communitykit_feed_top_scope_args', 10, 2 );
		add_filter( 'bp_activity_paged_activities_sql', 'communitykit_feed_top_order_sql', 10, 2 );
		add_filter( 'bp_legacy_theme_ajax_querystring', 'communitykit_feed_top_querystring', 10, 2 );
	}
}

/**
 * The scopes the personal feed is made of, by name. Each is BuddyPress's
 * (or Following's) own scope function, so they keep their rules: friends'
 * and followed members' posts only as shown site-wide, everything of the
 * member's own groups (also private and hidden ones), the member's own
 * posts.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function communitykit_feed_parts() {
	$parts = array();
	if ( bp_is_active( 'friends' ) ) {
		$parts[] = 'friends';
	}
	if ( bp_is_active( 'groups' ) ) {
		$parts[] = 'groups';
	}
	if ( function_exists( 'communitykit_following_scope_args' ) && communitykit_is_module_active( 'following' ) ) {
		$parts[] = 'following';
	}
	if ( bp_activity_do_mentions() ) {
		$parts[] = 'mentions';
	}
	$parts[] = 'just-me';

	/**
	 * Filters the activity scopes the personal feed joins (with OR).
	 *
	 * @since 1.5.0
	 *
	 * @param string[] $parts Scope names.
	 */
	return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'communitykit_feed_parts', $parts ) ) ) );
}

/**
 * The My Feed scope's clauses: the parts joined with OR, without the
 * members hidden from the member (blocks and mutes).
 *
 * @since 1.5.0
 *
 * @param array $retval Scope arguments (empty).
 * @param array $filter The query's arguments.
 * @return array
 */
function communitykit_feed_scope_args( $retval = array(), $filter = array() ) {
	unset( $retval );
	$user_id = ! empty( $filter['user_id'] ) ? (int) $filter['user_id'] : (int) bp_loggedin_user_id();
	$filter  = (array) $filter;

	$override = array(
		'filter'      => array( 'user_id' => 0 ),
		'show_hidden' => true,
	);

	// Nobody's feed: nothing (activity ids start at 1).
	if ( ! $user_id ) {
		return array(
			array(
				'column' => 'id',
				'value'  => 0,
			),
			'override' => $override,
		);
	}

	// The parts read the member from the filter's user_id.
	$filter['user_id'] = $user_id;
	$either            = array( 'relation' => 'OR' );

	foreach ( communitykit_feed_parts() as $part ) {
		if ( 'following' === $part ) {
			$clauses = communitykit_following_scope_args( array(), $filter );
		} else {
			// BuddyPress's own scope filter, as BP_Activity_Activity::get_scope_query_sql() runs it.
			$clauses = apply_filters( "bp_activity_set_{$part}_scope_args", array(), $filter ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's hook.
		}
		if ( empty( $clauses ) || ! is_array( $clauses ) ) {
			continue;
		}
		unset( $clauses['override'] );

		// A mention in a group the member is not in must not reach them:
		// mentions count only as shown site-wide (their groups' posts come
		// in with the groups part).
		if ( 'mentions' === $part ) {
			$clauses = array(
				'relation' => 'AND',
				$clauses,
				array(
					'column' => 'hide_sitewide',
					'value'  => 0,
				),
			);
		}
		$either[] = $clauses;
	}

	$args = array(
		'relation' => 'AND',
		$either,
	);

	$hidden = function_exists( 'communitykit_hidden_member_ids' ) ? array_values( array_filter( array_map( 'intval', (array) communitykit_hidden_member_ids( $user_id ) ) ) ) : array();
	if ( $hidden ) {
		$args[] = array(
			'column'  => 'user_id',
			'compare' => 'NOT IN',
			'value'   => $hidden,
		);
	}

	$args['override'] = $override;

	/**
	 * Filters the personal feed's query clauses (BP_Activity_Query format,
	 * with `override`).
	 *
	 * @since 1.5.0
	 *
	 * @param array $args    Clauses.
	 * @param int   $user_id Member whose feed it is.
	 * @param array $filter  The query's arguments.
	 */
	return (array) apply_filters( 'communitykit_feed_scope_clauses', $args, $user_id, $filter );
}

/**
 * How many days the Top order ranks.
 *
 * @since 1.5.0
 *
 * @return int
 */
function communitykit_feed_top_days() {
	/**
	 * Filters how many days back the Top tab looks (1 to 30, default 7).
	 *
	 * @since 1.5.0
	 *
	 * @param int $days Days.
	 */
	return max( 1, min( 30, (int) apply_filters( 'communitykit_feed_top_days', 7 ) ) );
}

/**
 * The Top scope's clauses: My Feed's, within the last days (BuddyPress's
 * `date_query`, on the indexed `date_recorded`).
 *
 * @since 1.5.0
 *
 * @param array $retval Scope arguments (empty).
 * @param array $filter The query's arguments.
 * @return array
 */
function communitykit_feed_top_scope_args( $retval = array(), $filter = array() ) {
	$args = communitykit_feed_scope_args( $retval, $filter );

	// BP_Activity_Query has no date column: the window goes in as the
	// query's own date_query, which BuddyPress applies after the scope's
	// overrides.
	$args['override']['date_query'] = array(
		// BP_Date_Query's column is date_recorded (naming it here would make
		// WP_Date_Query fall back to the posts table's).
		array(
			'after'     => gmdate( 'Y-m-d H:i:s', time() - communitykit_feed_top_days() * DAY_IN_SECONDS ),
			'inclusive' => true,
		),
	);

	return $args;
}

/**
 * The Top order's score as SQL, over the activity row `a`:
 *
 *     ( 1 + 2 × replies + likes ) × 100 / ( 1 + age in whole days )
 *
 * Replies are the post's comments (not spam, not waiting for a moderator), likes BuddyPress's favorite
 * count. The age is bucketed by comparing `date_recorded` with times worked
 * out here, so the SQL needs no date functions (MySQL and SQLite alike).
 *
 * @since 1.5.0
 *
 * @return string
 */
function communitykit_feed_top_score_sql() {
	$prefix = bp_core_get_table_prefix();
	$now    = time();
	$cases  = '';
	$days   = communitykit_feed_top_days();

	for ( $day = 0; $day < $days; $day++ ) {
		$cases .= sprintf( " WHEN a.date_recorded >= '%s' THEN %d", gmdate( 'Y-m-d H:i:s', $now - ( $day + 1 ) * DAY_IN_SECONDS ), (int) floor( 100 / ( $day + 1 ) ) );
	}

	return sprintf(
		"( ( 1 + 2 * ( SELECT COUNT(*) FROM %1\$s c WHERE c.item_id = a.id AND c.type = 'activity_comment' AND c.is_spam = 0%5\$s ) + COALESCE( ( SELECT m.meta_value + 0 FROM %2\$s m WHERE m.activity_id = a.id AND m.meta_key = 'favorite_count' LIMIT 1 ), 0 ) ) * ( CASE%3\$s ELSE %4\$d END ) )",
		esc_sql( $prefix . 'bp_activity' ),
		esc_sql( $prefix . 'bp_activity_meta' ),
		$cases,
		(int) floor( 100 / ( $days + 1 ) ),
		communitykit_activity_not_waiting_sql( 'c' )
	);
}

/**
 * Whether an activity query is the Top scope's.
 *
 * @since 1.5.0
 *
 * @param array $r Query arguments.
 * @return bool
 */
function communitykit_feed_is_top_query( $r ) {
	$scope = isset( $r['scope'] ) ? $r['scope'] : '';
	$scope = is_array( $scope ) ? $scope : explode( ',', (string) $scope );

	return in_array( COMMUNITYKIT_FEED_TOP_SCOPE, array_map( 'trim', $scope ), true );
}

/**
 * Orders the Top scope's page by the score, then newest first.
 *
 * @since 1.5.0
 *
 * @param string $sql The paged ids query.
 * @param array  $r   Query arguments.
 * @return string
 */
function communitykit_feed_top_order_sql( $sql, $r ) {
	if ( ! communitykit_feed_is_top_query( (array) $r ) ) {
		return $sql;
	}

	$order = 'ORDER BY ' . communitykit_feed_top_score_sql() . ' DESC, a.date_recorded DESC, a.id DESC';

	return (string) preg_replace( '/ORDER BY a\.[a-z_]+ (?:ASC|DESC), a\.id (?:ASC|DESC)/', $order, $sql, 1 );
}

/**
 * bp-legacy pages "Load More" with `offset_lower` (only posts older than the
 * first one shown), which suits a stream by date, not a ranked one: the Top
 * tab pages by page number alone.
 *
 * @since 1.5.0
 *
 * @param string $query_string Query string.
 * @param string $object       Object.
 * @return string
 */
function communitykit_feed_top_querystring( $query_string, $object ) {
	if ( 'activity' !== $object || false === strpos( (string) $query_string, 'scope=' . COMMUNITYKIT_FEED_TOP_SCOPE ) ) {
		return $query_string;
	}

	return (string) preg_replace( '/(^|&)offset_lower=\d+/', '', (string) $query_string );
}

/**
 * The tabs: id/scope => label.
 *
 * @since 1.5.0
 *
 * @return array
 */
function communitykit_feed_tabs() {
	$tabs = array( COMMUNITYKIT_FEED_SCOPE => __( 'My Feed', 'communitykit-for-buddypress' ) );
	if ( communitykit_get_setting( 'feed_top' ) ) {
		$tabs[ COMMUNITYKIT_FEED_TOP_SCOPE ] = _x( 'Top', 'Activity directory tab: the most popular posts', 'communitykit-for-buddypress' );
	}

	return $tabs;
}

/**
 * The address of a feed tab: the activity directory with the scope, which
 * opens it on that tab (also without JavaScript in bp-legacy).
 *
 * @since 1.5.0
 *
 * @param string $scope Scope.
 * @return string
 */
function communitykit_feed_tab_url( $scope ) {
	return add_query_arg( 'communitykit_scope', COMMUNITYKIT_FEED_TOP_SCOPE === $scope ? 'top' : 'feed', bp_get_activity_directory_permalink() );
}

/**
 * The tabs in bp-legacy and Buddy Classic: after All Members. Legacy's
 * script reads the scope from the id (`activity-<scope>`).
 *
 * @since 1.5.0
 */
function communitykit_feed_legacy_tabs() {
	if ( ! is_user_logged_in() ) {
		return;
	}

	foreach ( communitykit_feed_tabs() as $scope => $label ) {
		printf(
			'<li id="%1$s"><a href="%2$s">%3$s</a></li>',
			esc_attr( 'activity-' . $scope ),
			esc_url( communitykit_feed_tab_url( $scope ) ),
			esc_html( $label )
		);
	}
}

/**
 * The tabs in Nouveau: after All Members (position 5).
 *
 * @since 1.5.0
 *
 * @param array $items Nav items.
 * @return array
 */
function communitykit_feed_nouveau_tabs( $items ) {
	if ( ! is_user_logged_in() ) {
		return $items;
	}

	$position = 6;
	foreach ( communitykit_feed_tabs() as $scope => $label ) {
		$items[ $scope ] = array(
			'component' => 'activity',
			'slug'      => $scope,
			'li_class'  => array( 'dynamic' ),
			'link'      => communitykit_feed_tab_url( $scope ),
			'text'      => $label,
			'count'     => '',
			'position'  => $position++,
		);
	}

	return $items;
}

/**
 * The scope the activity directory should open on for this request: the
 * one asked for in the address, else My Feed when the site chose it as the
 * default tab and the member has not picked one yet; '' to leave it.
 *
 * @since 1.5.0
 *
 * @param bool $has_choice Whether the member already has a tab stored.
 * @return string
 */
function communitykit_feed_start_scope( $has_choice ) {
	if ( ! is_user_logged_in() || ! bp_is_activity_directory() ) {
		return '';
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a tab to show; changes nothing.
	$asked = isset( $_GET['communitykit_scope'] ) ? sanitize_key( wp_unslash( $_GET['communitykit_scope'] ) ) : '';
	$tabs  = communitykit_feed_tabs();
	if ( 'top' === $asked && isset( $tabs[ COMMUNITYKIT_FEED_TOP_SCOPE ] ) ) {
		return COMMUNITYKIT_FEED_TOP_SCOPE;
	}
	if ( 'feed' === $asked ) {
		return COMMUNITYKIT_FEED_SCOPE;
	}

	return ! $has_choice && communitykit_get_setting( 'feed_default_tab' ) ? COMMUNITYKIT_FEED_SCOPE : '';
}

/**
 * bp-legacy and Buddy Classic keep the tab in the cookie
 * `bp-activity-scope`: set it for this page (the first page of the stream
 * is printed with the page) and for the script.
 *
 * @since 1.5.0
 */
function communitykit_feed_legacy_start_scope() {
	if ( communitykit_is_nouveau() ) {
		return;
	}

	$scope = communitykit_feed_start_scope( ! empty( $_COOKIE['bp-activity-scope'] ) );
	if ( '' === $scope ) {
		return;
	}

	$_COOKIE['bp-activity-scope'] = $scope;
	if ( ! headers_sent() ) {
		// The packs' script sets the same cookie at path '/'.
		setcookie( 'bp-activity-scope', $scope, 0, '/', COOKIE_DOMAIN, is_ssl(), false );
	}
}

/**
 * Nouveau keeps the tab in the browser's session storage (`bp-activity`):
 * a line before its script sets it.
 *
 * @since 1.5.0
 */
function communitykit_feed_nouveau_start_scope() {
	if ( ! communitykit_is_nouveau() || ! wp_script_is( 'bp-nouveau', 'enqueued' ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a tab to show.
	$asked = isset( $_GET['communitykit_scope'] );
	$scope = communitykit_feed_start_scope( false );
	if ( '' === $scope ) {
		return;
	}

	// An address asks for the tab outright; the default only when the
	// member has no tab stored yet.
	$script = sprintf(
		'(function(){try{var s=JSON.parse(window.sessionStorage.getItem("bp-activity")||"{}")||{};if(%1$s||!s.scope){s.scope=%2$s;window.sessionStorage.setItem("bp-activity",JSON.stringify(s));}}catch(e){}})();',
		$asked ? 'true' : 'false',
		wp_json_encode( $scope )
	);
	wp_add_inline_script( 'bp-nouveau', $script, 'before' );
}
