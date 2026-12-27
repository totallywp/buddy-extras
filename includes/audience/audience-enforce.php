<?php
/**
 * Post Audience: the hooks, and the two central rules: LIST (activity
 * queries) and READ (one activity). docs/features/audience.md lists every
 * hook with its reason.
 *
 * Loaded while the module is on or limited posts exist.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks everything. Safe to call twice.
 *
 * @since 1.6.0
 */
function communitykit_audience_setup() {
	// Saving. Before mentions are told and after everything else settled.
	add_action( 'bp_activity_before_save', 'communitykit_audience_before_save', 90 );
	add_action( 'bp_activity_after_save', 'communitykit_audience_after_save', 1 );

	// LIST. BuddyPress 15 hands over all clauses at once (bbPress does the same).
	if ( version_compare( bp_get_version(), '15.0.0-alpha', '>=' ) ) {
		add_filter( 'bp_activity_get_sql_clauses', 'communitykit_audience_sql_clauses', 20 );
	}
	add_filter( 'bp_activity_get_where_conditions', 'communitykit_audience_where', 20 );
	add_filter( 'bp_after_activity_get_specific_parse_args', 'communitykit_audience_specific_on' );
	add_filter( 'bp_activity_get_specific', 'communitykit_audience_specific_off', 1 );

	// Replies that wait for a moderator, out of the trees under posts: after
	// BuddyPress cached them for everybody.
	add_filter( 'bp_activity_get', 'communitykit_audience_prune_waiting', 20 );
	add_filter( 'bp_activity_get_specific', 'communitykit_audience_prune_waiting', 20 );

	// READ.
	add_filter( 'bp_activity_user_can_read', 'communitykit_audience_can_read', 20, 3 );
	add_filter( 'bp_activity_user_can_delete', 'communitykit_audience_can_delete', 20, 2 );
	add_filter( 'rest_request_after_callbacks', 'communitykit_audience_oembed', 10, 3 );
	add_filter( 'bp_activity_permalink_redirect_url', 'communitykit_audience_permalink_redirect', 20, 2 );

	// Lists are cached by their SQL, which names the viewer but not their
	// friends and groups: start over when those change.
	foreach ( array( 'friends_friendship_accepted', 'friends_friendship_deleted', 'friends_friendship_post_delete', 'groups_member_after_save', 'groups_member_after_remove', 'bp_groups_member_after_delete', 'groups_group_after_save', 'bp_groups_delete_group' ) as $hook ) {
		add_action( $hook, 'communitykit_audience_reset_lists' );
	}

	// Copies of a post: latest update, mentions, notices, emails, export.
	add_action( 'bp_activity_before_save', 'communitykit_audience_mentions', 95 );
	add_filter( 'bp_activity_at_name_do_notifications', 'communitykit_audience_mention_notification', 20, 4 );
	add_action( 'bp_activity_posted_update', 'communitykit_audience_posted_update', 1, 3 );
	add_filter( 'bp_get_activity_latest_update', 'communitykit_audience_profile_latest_update', 20, 2 );
	add_filter( 'bp_get_member_latest_update', 'communitykit_audience_member_latest_update', 20, 3 );
	add_filter( 'bp_core_get_users', 'communitykit_audience_users_latest_update' );
	add_filter( 'bp_rest_members_prepare_value', 'communitykit_audience_rest_latest_update', 10, 3 );
	add_action( 'bp_notification_after_save', 'communitykit_audience_notification_after_save' );
	add_filter( 'communitykit_notification_allowed', 'communitykit_audience_notification_allowed', 10, 4 );
	add_filter( 'bp_email_validate', 'communitykit_audience_email_validate', 20, 2 );
	add_filter( 'bp_activity_personal_data_export_item_data', 'communitykit_audience_export', 10, 2 );

	// The REST API and the Activity screen of wp-admin.
	add_action( 'bp_rest_api_init', 'communitykit_audience_rest_field', 20 );
	add_filter( 'rest_request_before_callbacks', 'communitykit_audience_rest_before', 10, 3 );
	add_filter( 'rest_request_after_callbacks', 'communitykit_audience_rest_after' );
	add_filter( 'bp_rest_activity_create_item_permissions_check', 'communitykit_audience_rest_can_create', 20, 2 );
	add_filter( 'bp_activity_list_table_get_columns', 'communitykit_audience_admin_columns' );
	add_filter( 'bp_activity_admin_get_custom_column', 'communitykit_audience_admin_column', 10, 3 );

	// Switching the module: whether limited posts exist is asked again.
	add_action( 'update_option_' . COMMUNITYKIT_SETTINGS_OPTION, 'communitykit_audience_settings_changed', 10, 0 );
}

/**
 * After a change of the settings (the module may have been switched off):
 * asks again whether limited posts exist, so the checks stay as long as they
 * are needed.
 *
 * @since 1.6.0
 */
function communitykit_audience_settings_changed() {
	CommunityKit_Activity_Audience_Column::refresh_limited();
}

/**
 * Whether the running activity query is work of BuddyPress or the server,
 * not a list for someone to read: those must see every post.
 *
 * In wp-admin nothing is exempt: the Activity screen is for moderators, who
 * see everything anyway.
 *
 * @since 1.6.0
 *
 * @return bool
 */
function communitykit_audience_list_exempt() {
	$exempt = wp_doing_cron()
		|| ( defined( 'WP_CLI' ) && WP_CLI )
		// A member marked as spam or not: all their items are marked.
		|| doing_action( 'bp_make_spam_user' )
		|| doing_action( 'bp_make_ham_user' )
		// Personal data: the member's own posts, asked for by whoever handles the request.
		|| doing_action( 'wp_ajax_wp-privacy-export-personal-data' );

	/**
	 * Filters whether an activity query runs without the audience rule.
	 * Exempt queries still leave out limited posts unless they ask for
	 * hidden ones (`show_hidden`).
	 *
	 * @since 1.6.0
	 *
	 * @param bool $exempt Whether the rule is left out: cron, WP-CLI, the spam sweeps and the personal data export.
	 */
	return (bool) apply_filters( 'communitykit_audience_list_exempt', $exempt );
}

/**
 * Whether the next activity query is bp_activity_get_specific() for one post.
 * Whoever asks for one asks bp_activity_user_can_read() next: so a visitor
 * with a link to a limited post gets the login page, not "not found".
 *
 * @since 1.6.0
 * @access private
 *
 * @param bool|null $set New value, or null to read.
 * @return bool
 */
function communitykit_audience_specific( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = (bool) $set;
	}

	return $on;
}

/**
 * Marks the query of bp_activity_get_specific() (a filter: passes its value on).
 *
 * @since 1.6.0
 *
 * @param mixed $args Arguments.
 * @return mixed
 */
function communitykit_audience_specific_on( $args ) {
	// Several ids, or a loop (bp_has_activities( 'include=…' ), which is what
	// passes count_total here): a list like any other, nobody asks per post.
	$ids = is_array( $args ) && isset( $args['activity_ids'] ) ? wp_parse_id_list( $args['activity_ids'] ) : array();
	communitykit_audience_specific( 1 === count( $ids ) && ! isset( $args['count_total'] ) );

	return $args;
}

/**
 * And ends the mark, also when no query ran (a filter: passes its value on).
 *
 * @since 1.6.0
 *
 * @param mixed $result Result.
 * @return mixed
 */
function communitykit_audience_specific_off( $result ) {
	communitykit_audience_specific( false );

	return $result;
}

/**
 * Opens the tests of hide_sitewide in a piece of BuddyPress's SQL for
 * limited posts (the LIST rule decides about those). BuddyPress writes the
 * test in one form, `a.hide_sitewide = 0`, alone and inside the scopes; if
 * that ever changes nothing is replaced and limited posts stay hidden, and
 * test-audience.php fails.
 *
 * Text in quotes is skipped: it is what somebody typed, and the replacement
 * holds quotes.
 *
 * @since 1.6.0
 *
 * @param string $sql Condition.
 * @return string
 */
function communitykit_audience_open_hidden( $sql ) {
	if ( false === strpos( $sql, 'a.hide_sitewide = 0' ) ) {
		return $sql;
	}

	$open   = communitykit_activity_audience_unhidden_sql( 'a' );
	$opened = preg_replace_callback(
		'/\'(?:[^\'\\\\]|\\\\.|\'\')*+\'(*SKIP)(*FAIL)|(?<![\w.])a\.hide_sitewide = 0(?!\d)/s',
		function () use ( $open ) {
			return $open;
		},
		$sql
	);

	return is_string( $opened ) ? $opened : $sql;
}

/**
 * LIST: every activity query leaves out what the viewer may not see, in
 * SQL, so pages stay full and totals right. On for every query, also
 * bp_activity_get() of other code, except those of
 * communitykit_audience_list_exempt().
 *
 * @since 1.6.0
 *
 * @param array<string|int, string> $where Conditions, joined with AND.
 * @return array<string|int, string>
 */
function communitykit_audience_where( $where ) {
	// Only the next query: one that runs inside it is judged by itself.
	$specific = communitykit_audience_specific();
	communitykit_audience_specific( false );
	if ( isset( $where['communitykit_audience'] ) || communitykit_audience_list_exempt() ) {
		return $where;
	}

	$viewer = (int) get_current_user_id();
	if ( $specific ) {
		// READ is asked about a reply's post, never about the reply, and
		// "you may not read this" would say that something waits here: for
		// others, what waits does not exist.
		if ( ! communitykit_member_is_moderator( $viewer ) ) {
			$where['communitykit_waiting'] = "( a.privacy <> 'waiting' OR a.user_id = " . $viewer . ' )';
		}

		return $where;
	}
	if ( $viewer > 0 ) {
		// A visitor sees no limited post, so for them nothing is opened.
		foreach ( array( 'hidden_sql', 'scope_query_sql', 'filter_query_sql' ) as $key ) {
			if ( isset( $where[ $key ] ) ) {
				$where[ $key ] = communitykit_audience_open_hidden( $where[ $key ] );
			}
		}
	}
	if ( isset( $where['search_sql'] ) ) {
		// BuddyPress may add "OR a.user_id = …" here without brackets.
		$where['search_sql'] = '( ' . $where['search_sql'] . ' )';
	}

	// Most streams leave the replies out: then the part of the rule about them
	// only makes the count of the whole stream slower.
	$replies = ! isset( $where['excluded_types'] ) || ! preg_match( "/^\s*a\.type NOT IN \([^()]*'activity_comment'[^()]*\)\s*$/", $where['excluded_types'] );
	$sql     = communitykit_activity_audience_sql( 'a', $viewer, array( 'replies' => $replies ) );
	if ( '( 1 = 1 )' !== $sql ) {
		// Should other code bring the replies back after this, none shows.
		$where['communitykit_audience'] = $replies ? $sql : "( {$sql} AND a.type <> 'activity_comment' )";
	}

	return $where;
}

/**
 * LIST for BuddyPress 15, which hands over the clauses in one array.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $clauses Clauses.
 * @return array<string, mixed>
 */
function communitykit_audience_sql_clauses( $clauses ) {
	if ( isset( $clauses['where_conditions'] ) && is_array( $clauses['where_conditions'] ) ) {
		$clauses['where_conditions'] = communitykit_audience_where( $clauses['where_conditions'] );
	}

	return $clauses;
}

/**
 * Takes the replies that wait for a moderator, with everything under them,
 * out of the trees of a page of posts, for everyone but their author and the
 * moderators. With them go their counts: BuddyPress counts what is in the
 * tree. No query: every reply in a tree is a whole row.
 *
 * @since 1.7.0
 *
 * @param mixed $result bp_activity_get() or bp_activity_get_specific() result.
 * @return mixed
 */
function communitykit_audience_prune_waiting( $result ) {
	if ( ! is_array( $result ) || empty( $result['activities'] ) || ! is_array( $result['activities'] ) || communitykit_member_is_moderator( get_current_user_id() ) ) {
		return $result;
	}

	$viewer = (int) get_current_user_id();
	foreach ( $result['activities'] as $key => $activity ) {
		if ( ! is_object( $activity ) || empty( $activity->children ) ) {
			continue;
		}
		$children = communitykit_audience_without_waiting( (array) $activity->children, $viewer );
		if ( $children !== $activity->children ) {
			// A copy: the objects may be those of BuddyPress's shared cache.
			$activity                     = clone $activity;
			$activity->children           = $children;
			$result['activities'][ $key ] = $activity;
		}
	}

	return $result;
}

/**
 * A tree of replies without those that wait, for one viewer. Objects are
 * copied where something under them goes, never changed.
 *
 * @since 1.7.0
 * @access private
 *
 * @param object[] $children Replies, each with its own children.
 * @param int      $viewer   Viewer, 0 for a visitor.
 * @return object[]
 */
function communitykit_audience_without_waiting( $children, $viewer ) {
	$kept = array();
	foreach ( $children as $key => $child ) {
		// The tree may have been cached without the column (a cache from before it).
		$row = isset( $child->privacy ) ? $child : CommunityKit_Activity_Audience_Column::row( (int) $child->id );
		if ( $row && CommunityKit_Activity_Audience_Column::is_waiting( $row ) && ( $viewer <= 0 || (int) $child->user_id !== $viewer ) ) {
			continue;
		}
		if ( ! empty( $child->children ) ) {
			$below = communitykit_audience_without_waiting( (array) $child->children, $viewer );
			if ( $below !== $child->children ) {
				$child           = clone $child;
				$child->children = $below;
			}
		}
		$kept[ $key ] = $child;
	}

	return $kept;
}

/**
 * READ: one activity, for the member it is asked for. BuddyPress lets a
 * moderator's request pass for anyone; this does not.
 *
 * @since 1.6.0
 *
 * @param bool         $can_read Whether BuddyPress and other plugins allow it.
 * @param int          $user_id  Member (0 = a visitor).
 * @param object|mixed $activity Activity; the REST API passes '' for one that does not exist.
 * @return bool
 */
function communitykit_audience_can_read( $can_read, $user_id, $activity ) {
	if ( ! $can_read || ! is_object( $activity ) || empty( $activity->id ) ) {
		return $can_read;
	}

	return communitykit_user_can_see_activity( $activity, (int) $user_id );
}

/**
 * The oEmbed answer for the address of a reply. BuddyPress asks there whether
 * the reply's post may be read, so a reply that waits under a post for
 * everyone was confirmed, with its author: who may not see it gets the answer
 * of an address that does not exist.
 *
 * @since 1.7.0
 *
 * @param mixed           $response Answer.
 * @param array           $handler  Endpoint.
 * @param WP_REST_Request $request  Request.
 * @return mixed
 */
function communitykit_audience_oembed( $response, $handler, $request ) {
	unset( $handler );
	if ( is_wp_error( $response ) || '/oembed/1.0/embed/activity' !== untrailingslashit( $request->get_route() ) ) {
		return $response;
	}

	// BuddyPress notes there what it answers about. It answers for the member
	// of the cookie also without a REST nonce, when WordPress knows no user.
	$id = (int) ( buddypress()->activity->embedid_in_progress ?? 0 );
	if ( $id > 0 && communitykit_activity_is_waiting( $id ) && ! communitykit_user_can_see_activity( $id, (int) bp_loggedin_user_id() ) ) {
		return new WP_Error( 'oembed_invalid_url', get_status_header_desc( 404 ), array( 'status' => 404 ) );
	}

	return $response;
}

/**
 * /activity/p/<id>/ sends everybody on to the author's profile before it
 * asks whether they may read the post, so any number gave away an author.
 * Who may not read it goes to the login page (visitors) or the activity
 * directory.
 *
 * @since 1.6.0
 *
 * @param string|false $redirect Address.
 * @param object       $activity Activity.
 * @return string|false
 */
function communitykit_audience_permalink_redirect( $redirect, $activity ) {
	// BuddyPress answers "no" for every reply: a reply's post is what counts.
	$post = 'activity_comment' === $activity->type ? new BP_Activity_Activity( (int) $activity->item_id ) : $activity;
	if ( empty( $post->id ) || bp_activity_user_can_read( $post ) ) {
		return $redirect;
	}

	if ( ! is_user_logged_in() ) {
		return wp_login_url( bp_activity_get_permalink( (int) $activity->id ) );
	}
	bp_core_add_message( __( 'You do not have access to this activity.', 'communitykit-for-buddypress' ), 'error' );

	return bp_get_activity_directory_permalink();
}

/**
 * Who may not see a post may not manage it either: a group's administrators
 * may delete what is posted in the group, and the REST API answers an update
 * or a deletion with the text. Everyone keeps the right to delete their own
 * reply, also after its post was closed to them.
 *
 * @since 1.6.0
 *
 * @param bool             $can      Whether the current member may delete (and through the REST API edit) it.
 * @param object|bool|null $activity Activity.
 * @return bool
 */
function communitykit_audience_can_delete( $can, $activity ) {
	if ( ! $can || ! is_object( $activity ) || empty( $activity->id ) || get_current_user_id() === (int) $activity->user_id ) {
		return $can;
	}

	return communitykit_user_can_see_activity( $activity );
}

/**
 * Starts BuddyPress's cached activity lists over.
 *
 * @since 1.6.0
 */
function communitykit_audience_reset_lists() {
	bp_activity_reset_cache_incrementor();
}
