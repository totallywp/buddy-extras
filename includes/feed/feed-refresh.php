<?php
/**
 * Activity Feed: the "new posts" check of the streams BuddyPress has none
 * for (roadmap ACT-03): a member's profile activity and the Wall's feeds.
 *
 * BuddyPress runs its Heartbeat check on the activity directory and in
 * groups only. On a profile the module's script sends which stream it shows
 * (`buddy_extras_feed`), with BuddyPress's own `bp_heartbeat` (the pack's
 * filter). BuddyPress sets up the page of an AJAX request from its referer,
 * so the stream is asked for here exactly as the page asks for it
 * (bp_ajax_querystring() and bp_has_activities(), through every filter that
 * guards them: the Wall's lists, blocks and mutes, hidden posts), only
 * newer than what the page shows.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the check.
 *
 * @since 1.5.0
 */
function buddy_extras_feed_refresh_setup() {
	// Before BuddyPress's own answer (10), which must not run for these.
	add_filter( 'heartbeat_received', 'buddy_extras_feed_heartbeat', 9, 2 );
	add_filter( 'heartbeat_nopriv_received', 'buddy_extras_feed_heartbeat', 9, 2 );
	add_filter( 'bp_get_activity_css_class', 'buddy_extras_feed_date_class' );
}

/**
 * The profile stream of the request, when it is one new posts can be
 * announced in: `just-me`, `mentions`, `friends`, `groups`, `following` or
 * the Wall's `news-feed`; '' for any other page. Favorites and Saved are
 * left out: a post gets there when the member picks it, not by being new.
 *
 * In an AJAX request the page is the referer's. A sub-tab the profile does
 * not have for this viewer (another member's News Feed) is no stream, as
 * opening its address shows none.
 *
 * @since 1.5.0
 *
 * @return string
 */
function buddy_extras_feed_profile_stream() {
	if ( ! is_user_logged_in() || ! bp_is_user() || ! bp_is_activity_component() || bp_action_variables() ) {
		return '';
	}

	$action = (string) bp_current_action();
	$action = '' === $action ? 'just-me' : $action;

	// Friends and Groups by their component, as bp_has_activities() does.
	$loaded  = (array) buddypress()->loaded_components;
	$stream  = isset( $loaded[ $action ] ) ? (string) $loaded[ $action ] : $action;
	$streams = array( 'just-me', 'mentions', 'friends', 'groups', 'following' );
	if ( function_exists( 'buddy_extras_wall' ) && buddy_extras_wall() ) {
		$streams[] = 'news-feed';
	}

	/**
	 * Filters the profile activity sub-tabs that announce new posts. Only
	 * streams ordered newest first belong here.
	 *
	 * @since 1.5.0
	 *
	 * @param string[] $streams Sub-tab names.
	 */
	$streams = (array) apply_filters( 'buddy_extras_feed_profile_streams', $streams );
	if ( ! in_array( $stream, $streams, true ) ) {
		return '';
	}

	$tab = buddypress()->members->nav->get_secondary(
		array(
			'parent_slug'     => bp_get_activity_slug(),
			'slug'            => $action,
			'user_has_access' => true,
		),
		false
	);

	return $tab ? $stream : '';
}

/**
 * Whether the bar works on the profile stream of this request: there is one,
 * the module's setting is on and BuddyPress's "Activity auto-refresh" too.
 *
 * @since 1.5.0
 *
 * @return string The stream, or ''.
 */
function buddy_extras_feed_refresh_stream() {
	if ( ! buddy_extras_get_setting( 'feed_refresh' ) || ! bp_is_activity_heartbeat_active() ) {
		return '';
	}

	return buddy_extras_feed_profile_stream();
}

/**
 * How often to ask, in seconds: BuddyPress's own pace for its streams
 * (bp_activity_heartbeat_strings()).
 *
 * @since 1.5.0
 *
 * @return int
 */
function buddy_extras_feed_refresh_pulse() {
	$settings = (array) apply_filters( 'heartbeat_settings', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
	$pulse    = (int) apply_filters( 'bp_activity_heartbeat_pulse', 15 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's hook.

	if ( ! empty( $settings['interval'] ) && ! has_filter( 'bp_activity_heartbeat_pulse' ) ) {
		$pulse = is_numeric( $settings['interval'] ) ? absint( $settings['interval'] ) : 5;
	}

	return max( 5, $pulse );
}

/**
 * Marks the entries of these streams with their date, for the script:
 * BuddyPress adds its `date-recorded-` class only where it runs the check
 * itself. A class of our own, because bp-legacy's script acts on
 * BuddyPress's when the member posts.
 *
 * @since 1.5.0
 *
 * @param string $classes Classes.
 * @return string
 */
function buddy_extras_feed_date_class( $classes ) {
	$date = buddy_extras_feed_refresh_stream() ? strtotime( (string) bp_get_activity_date_recorded() ) : 0;

	return $date ? $classes . ' buddy-extras-feed-date-' . $date : $classes;
}

/**
 * Whether the request's stream is ranked instead of newest first (Top,
 * Trending), so "newer than the first post" says nothing there.
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_feed_is_ranked_stream() {
	if ( bp_displayed_user_id() || bp_is_group() ) {
		return false;
	}

	$args  = wp_parse_args( (string) bp_ajax_querystring( 'activity' ) );
	$scope = isset( $args['scope'] ) ? $args['scope'] : '';

	/**
	 * Filters the directory's scopes that are not ordered newest first.
	 *
	 * @since 1.5.0
	 *
	 * @param string[] $scopes Scopes.
	 */
	$ranked = (array) apply_filters( 'buddy_extras_feed_ranked_scopes', array( BUDDY_EXTRAS_FEED_TOP_SCOPE, 'trending' ) );

	return in_array( $scope, $ranked, true );
}

/**
 * Answers Heartbeat for the profile streams, and keeps BuddyPress from
 * answering there (it would not tell the Wall's old posts from new ones)
 * and in the ranked tabs.
 *
 * @since 1.5.0
 *
 * @param array $response Heartbeat's answer.
 * @param array $data     What the page sent.
 * @return array
 */
function buddy_extras_feed_heartbeat( $response, $data = array() ) {
	$ours = isset( $data['buddy_extras_feed'] ) && is_array( $data['buddy_extras_feed'] );

	if ( ! $ours && ( empty( $data['bp_activity_last_recorded'] ) || ! buddy_extras_feed_is_ranked_stream() ) ) {
		return $response;
	}

	remove_filter( 'heartbeat_received', 'bp_activity_heartbeat_last_recorded', 10 );
	remove_filter( 'heartbeat_nopriv_received', 'bp_activity_heartbeat_last_recorded', 10 );

	$newest = $ours ? buddy_extras_feed_newest( $data['buddy_extras_feed'] ) : array();
	if ( $newest ) {
		$response['buddy_extras_feed'] = $newest;
	}

	return $response;
}

/**
 * The posts of the request's profile stream that are newer than what the
 * page shows, without the member's own.
 *
 * @since 1.5.0
 *
 * @param array $asked What the page says it shows: `user` (the profile),
 *                     `stream`, `since` (the newest post's time) and
 *                     `search`.
 * @return array `html`, `count` and `last` (the newest one's time), or
 *               empty when there is nothing (or nothing to tell).
 */
function buddy_extras_feed_newest( $asked ) {
	$asked  = array_map( 'strval', array_filter( $asked, 'is_scalar' ) );
	$since  = isset( $asked['since'] ) ? (int) $asked['since'] : 0;
	$stream = buddy_extras_feed_refresh_stream();

	// The page must be the one it says it is: without a referer BuddyPress
	// does not know the profile, and would show the directory's posts.
	if ( $since < 1 || '' === $stream || ! isset( $asked['user'], $asked['stream'] ) || $stream !== $asked['stream'] || (int) bp_displayed_user_id() !== (int) $asked['user'] ) {
		return array();
	}
	foreach ( array( 'activity', 'members' ) as $component ) {
		if ( ! bp_current_user_can( 'bp_view', array( 'bp_component' => $component ) ) ) {
			return array();
		}
	}

	$viewer = (int) bp_loggedin_user_id();
	$after  = gmdate( 'Y-m-d H:i:s', $since );

	// The member's own posts are no news to them.
	$not_own = function ( $where ) use ( $viewer ) {
		$where['buddy_extras_feed_own'] = 'a.user_id != ' . $viewer;

		return $where;
	};
	// The Wall picks its posts itself, by id: only new ones.
	$wall_new = function ( $sql, $column = 'user_id' ) use ( $viewer, $after ) {
		global $wpdb;

		return '( ' . $sql . ' AND ' . $wpdb->prepare( '%i != %d AND date_recorded > %s', $column, $viewer, $after ) . ' )';
	};
	$had_none = has_filter( 'bp_has_activities', 'buddy_extras_wall_no_activities' );

	add_filter( 'buddy_extras_wall_ids_where', $wall_new, 10, 2 );
	$args = wp_parse_args( (string) bp_ajax_querystring( 'activity' ) );
	remove_filter( 'buddy_extras_wall_ids_where', $wall_new, 10 );

	// The Wall found nothing new: no second query.
	if ( isset( $args['include'] ) && '' === $args['include'] ) {
		if ( false === $had_none ) {
			remove_filter( 'bp_has_activities', 'buddy_extras_wall_no_activities' );
		}

		return array();
	}

	$args['since'] = $after;
	if ( empty( $args['include'] ) && empty( $args['search_terms'] ) && ! empty( $asked['search'] ) ) {
		// Slashed, as BuddyPress passes the search of its own check.
		$args['search_terms'] = addslashes( $asked['search'] );
	}

	add_filter( 'bp_activity_get_where_conditions', $not_own );
	$has = bp_has_activities( $args );
	remove_filter( 'bp_activity_get_where_conditions', $not_own );
	if ( ! $has ) {
		return array();
	}

	$newest = array(
		'html'  => '',
		'count' => 0,
		'last'  => 0,
	);

	// BuddyPress's mark of entries added to the stream ("Load more" leaves them out).
	add_filter( 'bp_get_activity_css_class', 'bp_activity_newest_class' );
	ob_start();
	while ( bp_activities() ) {
		bp_the_activity();
		++$newest['count'];
		$newest['last'] = max( $newest['last'], (int) strtotime( (string) bp_get_activity_date_recorded() ) );
		bp_get_template_part( 'activity/entry' );
	}
	$newest['html'] = trim( (string) ob_get_clean() );
	remove_filter( 'bp_get_activity_css_class', 'bp_activity_newest_class' );

	return $newest['count'] ? $newest : array();
}
