<?php
/**
 * Member Privacy in lists of members: who is in them, in which order, and
 * whether "last active" shows. Everything that lists members goes through
 * BP_User_Query, so the work is done there, in SQL: pages stay full and
 * totals right. Loaded only while the module is active.
 *
 * @package Buddy_Extras
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the lists.
 *
 * @since 1.6.0
 */
function buddy_extras_member_privacy_lists_setup() {
	// After BuddyPress's profile field search (10), which it narrows.
	add_filter( 'bp_user_query_uid_clauses', 'buddy_extras_member_privacy_user_query', 20, 2 );
	// Last of all: the profile field query adds its clauses there (10).
	add_action( 'bp_pre_user_query', 'buddy_extras_member_privacy_user_order', 1000 );
	// First, so that other plugins still filter what is counted.
	add_filter( 'bp_found_user_query', 'buddy_extras_member_privacy_user_total', 1, 2 );
	add_filter( 'bp_core_get_users', 'buddy_extras_member_privacy_users' );
	add_filter( 'bp_groups_member_suggestions_query_args', 'buddy_extras_member_privacy_group_suggestions' );
	add_filter( 'buddy_extras_mentions_where', 'buddy_extras_member_privacy_mentions_where', 10, 2 );
	add_filter( 'bp_core_get_total_member_count', 'buddy_extras_member_privacy_total' );
	add_filter( 'bp_core_get_active_member_count', 'buddy_extras_member_privacy_total' );
	// "Recently active members": the block, and the widget of the BP Classic plugin.
	add_filter( 'bp_before_recently_active_members_widget_settings_parse_args', 'buddy_extras_member_privacy_recent_on' );
	add_filter( 'widget_display_callback', 'buddy_extras_member_privacy_recent_widget', 10, 2 );
	// Last active, wherever it is printed.
	add_filter( 'bp_get_user_last_activity', 'buddy_extras_member_privacy_last_activity', 10, 2 );
	add_filter( 'bp_get_last_activity', 'buddy_extras_member_privacy_last_activity', 10, 2 );
	add_filter( 'bp_member_last_active', 'buddy_extras_member_privacy_loop_last_active' );
	add_filter( 'bp_get_group_invite_user_last_active', 'buddy_extras_member_privacy_invite_last_active' );
	add_filter( 'bp_members_render_members_block_output', 'buddy_extras_member_privacy_members_block' );
	add_filter( 'bp_activity_get_where_conditions', 'buddy_extras_member_privacy_activity_where' );
	foreach ( array( 'added', 'updated', 'deleted' ) as $change ) {
		add_action( $change . '_user_meta', 'buddy_extras_member_privacy_forget', 10, 3 );
	}
	// Friends and groups of a member whose profile is closed.
	add_filter( 'bp_after_has_groups_parse_args', 'buddy_extras_member_privacy_groups_args' );
}

/**
 * Whether the query about to run is a "Recently active members" one, where
 * a member who hides their activity does not belong at all.
 *
 * @since 1.6.0
 * @access private
 *
 * @param bool|null $set New state, null to read.
 * @return bool
 */
function buddy_extras_member_privacy_recent( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = $set;
	}

	return $on;
}

/**
 * The block "Recently active members" is about to ask for its members (a
 * filter: returns its argument).
 *
 * @since 1.6.0
 *
 * @param mixed $args Passed through.
 * @return mixed
 */
function buddy_extras_member_privacy_recent_on( $args ) {
	buddy_extras_member_privacy_recent( true );

	return $args;
}

/**
 * The same for the widget of that name.
 *
 * @since 1.6.0
 *
 * @param mixed     $instance Passed through.
 * @param WP_Widget $widget   Widget.
 * @return mixed
 */
function buddy_extras_member_privacy_recent_widget( $instance, $widget ) {
	if ( 'bp_core_recently_active_widget' === $widget->id_base ) {
		buddy_extras_member_privacy_recent( true );
	}

	return $instance;
}

/**
 * Member lists: leaves out who does not want to be found. For a list ordered
 * by last activity, see buddy_extras_member_privacy_user_order().
 *
 * Not narrowed: a group's members (its moderators must reach everyone); the
 * members named by id on the viewer's own profile (friend requests, whom
 * they follow: people they already deal with).
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $sql   Clauses.
 * @param BP_User_Query        $query Query.
 * @return array<string, mixed>
 */
function buddy_extras_member_privacy_user_query( $sql, $query ) {
	$vars   = $query->query_vars;
	$recent = 'active' === $vars['type'] && buddy_extras_member_privacy_recent();
	if ( $recent ) {
		buddy_extras_member_privacy_recent( false );
	}

	$viewer_id = buddy_extras_member_privacy_viewer();
	if ( null === $viewer_id ) {
		return $sql;
	}

	// The friends of somebody whose profile is closed.
	if ( ! empty( $vars['user_id'] ) && ! buddy_extras_member_can_open_profile( (int) $vars['user_id'], $viewer_id ) ) {
		$sql['where'][] = '0 = 1';

		return $sql;
	}

	$column = 'u.' . ( 'user_id' === $query->uid_name ? 'user_id' : 'ID' );
	$group  = $query instanceof BP_Group_Member_Query && empty( $vars['buddy_extras_suggestions'] );
	$own    = ! empty( $vars['include'] ) && bp_is_my_profile() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	if ( ! $group && ! $own ) {
		$unlisted = buddy_extras_member_unlisted_sql( $column, $viewer_id );
		if ( '' !== $unlisted ) {
			$sql['where'][] = 'NOT ' . $unlisted;
		}
	}

	$closed = buddy_extras_member_closed_sql( $column, $viewer_id );
	if ( '' !== $closed ) {
		// What a closed profile says is not found by it, its name is.
		if ( ! empty( $vars['search_terms'] ) && isset( $sql['where']['search'] ) ) {
			$sql['where'][] = '( NOT ' . $closed . ' OR ' . buddy_extras_member_privacy_name_sql( $column, $vars ) . ' )';
		}
		if ( ! empty( $vars['xprofile_query'] ) ) {
			$sql['where'][] = 'NOT ' . $closed;
		}
	}

	// The table the other types read has no date of last activity.
	if ( ! in_array( $vars['type'], array( 'online', 'active', 'newest', 'random' ), true ) ) {
		return $sql;
	}
	$hidden = buddy_extras_member_inactive_sql( $column, $viewer_id );
	if ( '' === $hidden ) {
		return $sql;
	}
	if ( $recent || 'online' === $vars['type'] || isset( $sql['where']['date_query'] ) ) {
		$sql['where'][] = 'NOT ' . $hidden;
	} elseif ( 'active' === $vars['type'] ) {
		// Put in order once all clauses are there.
		$query->query_vars['buddy_extras_inactive'] = $hidden;
	}

	return $sql;
}

/**
 * Orders a list by last activity with those who hide it at the end (by the
 * age of their row, which tells nothing about when they were here).
 *
 * Sorting everyone that way cannot use the index BuddyPress's own order uses,
 * and this is the page every members directory opens with. So the page is
 * first looked up without those who hide it, which reads the index. Is it
 * full, then these are its members, and BuddyPress's query only fetches those
 * rows; only the pages at the end, where the two meet, sort. Both give the
 * visible members the same order, also those with the same date, so no member
 * is on two pages or on none. The total stays that of the whole list.
 *
 * On bp_pre_user_query: the clauses are complete, other plugins' too.
 *
 * @since 1.6.0
 *
 * @param BP_User_Query $query Query.
 */
function buddy_extras_member_privacy_user_order( $query ) {
	global $wpdb;

	$hidden  = $query->query_vars['buddy_extras_inactive'] ?? '';
	$clauses = $query->uid_clauses;
	// Another order was asked for since: nothing to hide in it.
	if ( '' === $hidden || 'ORDER BY u.date_recorded' !== $clauses['orderby'] || 'DESC' !== $clauses['order'] ) {
		return;
	}

	$query->uid_clauses['orderby'] = "ORDER BY ( CASE WHEN {$hidden} THEN NULL ELSE u.date_recorded END ) DESC, u.id";

	// Only for BuddyPress's own statement: one row for each member.
	$from = "FROM {$query->uid_table} u";
	if ( "SELECT u.{$query->uid_name} as id {$from}" !== trim( $clauses['select'] ) || ! preg_match( '/^\s*LIMIT\s+\d+\s*,\s*(\d+)\s*$/i', $clauses['limit'], $limit ) ) {
		return;
	}

	$where = 'WHERE ( ' . preg_replace( '/^\s*WHERE\s/i', '', $clauses['where'] ) . ' ) AND NOT ' . $hidden;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- BuddyPress's own clauses of BP_User_Query (already prepared by BuddyPress, and the LIMIT checked above to be numbers) and the prepared privacy condition.
	$rows = wp_parse_id_list( $wpdb->get_col( "SELECT u.id {$from} {$where} ORDER BY u.date_recorded DESC, u.id DESC {$clauses['limit']}" ) );
	if ( ! $rows || count( $rows ) < (int) $limit[1] ) {
		return;
	}

	// The count BuddyPress would make, of everyone.
	$query->query_vars['buddy_extras_total'] = "SELECT COUNT(u.{$query->uid_name}) {$from} {$clauses['where']}";
	$query->uid_clauses['where']             = 'WHERE u.id IN ( ' . implode( ',', $rows ) . ' )';
	$query->uid_clauses['orderby']           = 'ORDER BY u.date_recorded DESC, u.id';
	$query->uid_clauses['limit']             = 'LIMIT 0, ' . count( $rows );
}

/**
 * The total of such a page: of the whole list.
 *
 * @since 1.6.0
 *
 * @param string        $sql   Statement.
 * @param BP_User_Query $query Query.
 * @return string
 */
function buddy_extras_member_privacy_user_total( $sql, $query ) {
	return $query->query_vars['buddy_extras_total'] ?? $sql;
}

/**
 * SQL that is true for members whose name (login, mention name, display
 * name) matches a member query's search.
 *
 * @since 1.6.0
 * @access private
 *
 * @param string               $column Member id column.
 * @param array<string, mixed> $vars   The query's arguments.
 * @return string
 */
function buddy_extras_member_privacy_name_sql( $column, $vars ) {
	global $wpdb;

	$term  = bp_esc_like( wp_kses_normalize_entities( $vars['search_terms'] ) );
	$start = 'right' === $vars['search_wildcard'] ? '' : '%';
	$end   = 'left' === $vars['search_wildcard'] ? '' : '%';
	$like  = $start . $term . $end;
	$word  = '% ' . $term . $end;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The column is checked (buddy_extras_visibility_valid_column()) by the caller's condition.
	return $wpdb->prepare( "{$column} IN ( SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s OR user_nicename LIKE %s OR display_name LIKE %s OR display_name LIKE %s )", $like, $like, $like, $word );
}

/**
 * Takes the last activity and the latest update off the members a list
 * returns, where the viewer may not see them.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $result users, total.
 * @return array<string, mixed>
 */
function buddy_extras_member_privacy_users( $result ) {
	$viewer_id = buddy_extras_member_privacy_viewer();
	if ( null === $viewer_id || empty( $result['users'] ) ) {
		return $result;
	}

	// One query for the whole page.
	update_meta_cache( 'user', wp_list_pluck( $result['users'], 'ID' ) );
	foreach ( $result['users'] as $user ) {
		if ( isset( $user->last_activity ) && ! buddy_extras_member_shows_last_active( (int) $user->ID, $viewer_id ) ) {
			$user->last_activity = '';
		}
		if ( ! empty( $user->latest_update ) && ! buddy_extras_member_can_open_profile( (int) $user->ID, $viewer_id ) ) {
			$user->latest_update = '';
		}
	}

	return $result;
}

/**
 * Marks BuddyPress's suggestions of a group's members (an @mention in a
 * group): these are suggestions, not the group's member list.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed>|WP_Error $args Query arguments.
 * @return array<string, mixed>|WP_Error
 */
function buddy_extras_member_privacy_group_suggestions( $args ) {
	if ( is_array( $args ) ) {
		$args['buddy_extras_suggestions'] = true;
	}

	return $args;
}

/**
 * Mentions' own suggestions, which do not go through BP_User_Query.
 *
 * @since 1.6.0
 *
 * @param string $where     Condition, '' for none.
 * @param int    $viewer_id Who is typing.
 * @return string
 */
function buddy_extras_member_privacy_mentions_where( $where, $viewer_id ) {
	$unlisted = buddy_extras_visibility_is_moderator( $viewer_id ) ? '' : buddy_extras_member_unlisted_sql( 'ID', $viewer_id );
	if ( '' === $unlisted ) {
		return $where;
	}

	return ( '' === $where ? '' : $where . ' AND ' ) . 'NOT ' . $unlisted;
}

/**
 * The number of members of the site ("All Members 6"), less those the viewer
 * does not find: it agrees with the list under it.
 *
 * @since 1.6.0
 *
 * @param int $count Count.
 * @return int
 */
function buddy_extras_member_privacy_total( $count ) {
	global $wpdb;

	$viewer_id = buddy_extras_member_privacy_viewer();
	$sql       = null === $viewer_id ? '' : buddy_extras_member_unlisted_sql( 'u.user_id', $viewer_id );
	if ( '' === $sql ) {
		return $count;
	}

	$hidden = buddy_extras_member_privacy_memory( 'total:' . $sql );
	if ( null === $hidden ) {
		$table = bp_core_get_table_prefix() . 'bp_activity';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Kept for the request; $sql is the condition of buddy_extras_member_closed_sql() and friends, prepared where it is built.
		$hidden = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i u WHERE u.component = %s AND u.type = 'last_activity' AND {$sql}", $table, buddypress()->members->id ) );
		buddy_extras_member_privacy_memory( 'total:' . $sql, $hidden );
	}

	return max( 0, (int) $count - $hidden );
}

/**
 * A member's last activity (the date, or "Active 5 minutes ago"): '' for who
 * may not see it.
 *
 * @since 1.6.0
 *
 * @param string $value   Date or text.
 * @param int    $user_id Member.
 * @return string
 */
function buddy_extras_member_privacy_last_activity( $value, $user_id ) {
	$viewer_id = buddy_extras_member_privacy_viewer();

	return null === $viewer_id || buddy_extras_member_shows_last_active( (int) $user_id, $viewer_id ) ? $value : '';
}

/**
 * The same in a members loop, where BuddyPress would say "Not recently
 * active".
 *
 * @since 1.6.0
 *
 * @param string $value Text.
 * @return string
 */
function buddy_extras_member_privacy_loop_last_active( $value ) {
	global $members_template;

	return isset( $members_template->member->ID ) ? buddy_extras_member_privacy_last_activity( $value, (int) $members_template->member->ID ) : $value;
}

/**
 * The same for a member being invited to a group (Legacy).
 *
 * @since 1.6.0
 *
 * @param string $value Text.
 * @return string
 */
function buddy_extras_member_privacy_invite_last_active( $value ) {
	global $invites_template;

	return isset( $invites_template->invite->user->id ) ? buddy_extras_member_privacy_last_activity( $value, (int) $invites_template->invite->user->id ) : $value;
}

/**
 * The Members block with "last active": no "Active sometime ago" for a
 * member whose date was taken away.
 *
 * @since 1.6.0
 *
 * @param string $html Block.
 * @return string
 */
function buddy_extras_member_privacy_members_block( $html ) {
	return (string) preg_replace( '#<time datetime="">[^<]*</time>#', '', (string) $html );
}

/**
 * BuddyPress keeps the last activity as rows of its activity table, and a
 * stream limited to a component (`object=members`, also in the REST API) has
 * them: not those of members who hide it.
 *
 * @since 1.6.0
 *
 * @param string[] $where Conditions.
 * @return string[]
 */
function buddy_extras_member_privacy_activity_where( $where ) {
	// Every other stream: BuddyPress left those rows out itself.
	if ( isset( $where['excluded_types'] ) && false !== strpos( $where['excluded_types'], "'last_activity'" ) ) {
		return $where;
	}

	$viewer_id = buddy_extras_member_privacy_viewer();
	$hidden    = null === $viewer_id ? '' : buddy_extras_member_inactive_sql( 'a.user_id', $viewer_id );
	if ( '' !== $hidden ) {
		$where['buddy_extras_member_privacy'] = "NOT ( a.type = 'last_activity' AND {$hidden} )";
	}

	return $where;
}

/**
 * No list of the groups of a member whose profile is closed.
 *
 * @since 1.6.0
 *
 * @param array<string, mixed> $args bp_has_groups() arguments.
 * @return array<string, mixed>
 */
function buddy_extras_member_privacy_groups_args( $args ) {
	$viewer_id = buddy_extras_member_privacy_viewer();
	if ( null !== $viewer_id && ! empty( $args['user_id'] ) && ! buddy_extras_member_can_open_profile( (int) $args['user_id'], $viewer_id ) ) {
		$args['include'] = array( 0 );
	}

	return $args;
}
