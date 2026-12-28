<?php
/**
 * Visibility layer: an activity's audience, behind one storage object, and
 * the rule "who may see this post" in PHP and as SQL
 * (docs/foundation/visibility.md, docs/features/audience.md).
 *
 * Nothing here is hooked: the module Post Audience (includes/audience/)
 * enforces the rule, while it is on or limited posts exist. Until then every
 * answer below is "public" and "yes", without a query.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The option with what has to be known on every request: `column` (ok, or
 * why the level can't be stored) and `limited` (whether a post for less than
 * everyone exists). Autoloaded; a network option on multisite, where the
 * activity table is the network's.
 */
const COMMUNITYKIT_AUDIENCE_OPTION = 'communitykit_audience';

/**
 * One value of the audience option.
 *
 * @since 1.6.0
 *
 * @param string $key column or limited.
 * @return string|bool '' (column) or false (limited) when nothing is kept.
 */
function communitykit_activity_audience_state( $key ) {
	$state = is_multisite() ? get_site_option( COMMUNITYKIT_AUDIENCE_OPTION, array() ) : get_option( COMMUNITYKIT_AUDIENCE_OPTION, array() );
	$state = is_array( $state ) ? $state : array();

	if ( 'limited' === $key ) {
		return ! empty( $state['limited'] );
	}

	return isset( $state[ $key ] ) ? (string) $state[ $key ] : '';
}

/**
 * Changes values of the audience option; writes only when one differs.
 *
 * @since 1.6.0
 * @access private
 *
 * @param array<string, string|bool> $changes Key => value.
 */
function communitykit_activity_audience_update_state( $changes ) {
	$state = array(
		'column'  => communitykit_activity_audience_state( 'column' ),
		'limited' => communitykit_activity_audience_state( 'limited' ),
	);
	$new   = array_merge( $state, $changes );
	if ( $new === $state ) {
		return;
	}

	if ( is_multisite() ) {
		update_site_option( COMMUNITYKIT_AUDIENCE_OPTION, $new );
	} else {
		update_option( COMMUNITYKIT_AUDIENCE_OPTION, $new, true );
	}
}

/**
 * Whether the audience of posts counts on this site: the level can be
 * stored, and the module Post Audience is on, posts can wait for a moderator,
 * or limited or waiting posts exist. While it does, the enforcement of
 * includes/audience/ is loaded.
 *
 * @since 1.6.0
 * @since 1.7.0 Also while approval is on, before the first post waits.
 *
 * @return bool
 */
function communitykit_activity_audience_enforced() {
	return 'ok' === communitykit_activity_audience_state( 'column' )
		&& ( communitykit_activity_audience_state( 'limited' ) || communitykit_is_module_active( 'audience' ) || communitykit_approval_enabled() );
}

/**
 * Whether new posts can wait for a moderator on this site: the database can
 * store that a post waits, and CommunityKit Pro holds posts (Posting Rules
 * and its approval are on, and Reporting and Moderation is there to decide
 * about them). Only settings: no query. Posts that wait already go on
 * waiting when this becomes false, until they are approved or published
 * (Tools, communitykit_publish_waiting()).
 *
 * @since 1.7.0
 * @since 4.0.0 Pro answers with the filter communitykit_approval_enabled.
 *
 * @return bool
 */
function communitykit_approval_enabled() {
	/**
	 * Filters whether new posts can wait for a moderator.
	 *
	 * @since 4.0.0
	 *
	 * @param bool $enabled Default false: nothing here holds a post.
	 */
	return 'ok' === communitykit_activity_audience_state( 'column' ) && (bool) apply_filters( 'communitykit_approval_enabled', false );
}

/**
 * Whether a post or reply itself waits for a moderator, or was refused by
 * one: only its author and the moderators see it, and nothing can be done to
 * it but delete and, by its author, edit. The answer is for code; whoever
 * may not see the row must not be told.
 *
 * @since 1.7.0
 *
 * @param int|object $activity Activity id, object or row.
 * @return bool
 */
function communitykit_activity_is_waiting( $activity ) {
	if ( ! communitykit_activity_audience_enforced() ) {
		return false;
	}
	// Always the stored row: an object in hand may be older.
	$row = CommunityKit_Activity_Audience_Column::row( is_object( $activity ) ? ( isset( $activity->id ) ? (int) $activity->id : 0 ) : (int) $activity );

	return $row && CommunityKit_Activity_Audience_Column::is_waiting( $row );
}

/**
 * The sentence for a member who tries to do something to a post or reply
 * that waits (or to a reply whose post does): '' when nothing waits, and
 * when the member may not see it, so that nobody learns that it exists.
 *
 * @since 1.7.0
 *
 * @param int|object $activity Activity id, object or row.
 * @param int|null   $user_id  Member; null = the current one.
 * @return string Plain text.
 */
function communitykit_activity_waiting_refusal( $activity, $user_id = null ) {
	if ( ! communitykit_activity_audience_enforced() ) {
		return '';
	}
	$row = CommunityKit_Activity_Audience_Column::row( is_object( $activity ) ? ( isset( $activity->id ) ? (int) $activity->id : 0 ) : (int) $activity );
	if ( ! $row ) {
		return '';
	}
	$post = CommunityKit_Activity_Audience_Column::deciding_row( $row );
	if ( ! CommunityKit_Activity_Audience_Column::is_waiting( $row ) && ( ! $post || ! CommunityKit_Activity_Audience_Column::is_waiting( $post ) ) ) {
		return '';
	}

	return communitykit_user_can_see_activity( $row, $user_id ) ? __( 'This post is waiting for approval.', 'communitykit-for-buddypress' ) : '';
}

/**
 * "And does not wait for a moderator", for a query of its own that counts or
 * lists replies whatever their post's audience is: such a count is the same
 * for everybody, so no reply that waits is in it. '' while audiences don't
 * count on this site.
 *
 * @since 1.7.0
 *
 * @param string $alias Alias of the activity table; '' in a query without one.
 * @return string SQL that starts with " AND ", or ''.
 */
function communitykit_activity_not_waiting_sql( $alias = '' ) {
	if ( ! communitykit_activity_audience_enforced() ) {
		return '';
	}

	return ' AND ' . ( '' === $alias ? '' : preg_replace( '/[^A-Za-z0-9_]/', '', $alias ) . '.' ) . CommunityKit_Activity_Audience_Column::COLUMN . " <> '" . CommunityKit_Activity_Audience_Column::WAITING . "'";
}

/**
 * The storage of activity audiences in use: the column `privacy` of the
 * activity table while audiences count on this site, else the default
 * (stores nothing, everything public), unless a filter supplies another.
 *
 * @since 1.5.0
 *
 * @return CommunityKit_Activity_Audience_Storage
 */
function communitykit_activity_audience_storage() {
	static $default = null, $column = null;

	if ( null === $default ) {
		$default = new CommunityKit_Activity_Audience_Default();
		$column  = new CommunityKit_Activity_Audience_Column();
	}

	$used = communitykit_activity_audience_enforced() ? $column : $default;

	/**
	 * Filters the storage of activity audiences. The enforcement
	 * (includes/audience/) works on the column: a replacement answers
	 * communitykit_get_activity_audience() and _set_activity_audience() only.
	 *
	 * @since 1.5.0
	 *
	 * @param object $storage Storage: a CommunityKit_Activity_Audience_Storage (anything else is ignored).
	 */
	$storage = apply_filters( 'communitykit_activity_audience_storage', $used );

	return $storage instanceof CommunityKit_Activity_Audience_Storage ? $storage : $used;
}

/**
 * The audience of an activity: a level of communitykit_visibility_levels()
 * (context activity). A reply has the audience of its post. Nothing stored
 * is public; a stored value nobody knows is onlyme.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Activity id.
 * @return string
 */
function communitykit_get_activity_audience( $activity_id ) {
	return communitykit_visibility_sanitize( communitykit_activity_audience_storage()->get( (int) $activity_id ), 'activity' );
}

/**
 * Sets the audience of a post with everything that belongs to it, without
 * asking whether its author may (an invalid level becomes onlyme, the safe
 * choice). For a change a member makes use
 * communitykit_change_activity_audience(), which checks the rules and says
 * why not.
 *
 * @since 1.5.0
 *
 * @param int    $activity_id Activity id (a post: a reply follows its post).
 * @param string $level       Level.
 * @return bool Whether it was stored; always false while audiences don't count on this site.
 */
function communitykit_set_activity_audience( $activity_id, $level ) {
	$activity_id = (int) $activity_id;
	if ( $activity_id <= 0 ) {
		return false;
	}

	$level   = communitykit_visibility_sanitize( $level, 'activity' );
	$storage = communitykit_activity_audience_storage();
	if ( $storage instanceof CommunityKit_Activity_Audience_Column ) {
		return function_exists( 'communitykit_change_activity_audience' ) && true === communitykit_change_activity_audience( $activity_id, $level, array( 'force' => true ) );
	}

	return (bool) $storage->set( $activity_id, $level );
}

/**
 * Loads the audiences of a page of activities at once (their rows, and the
 * posts of the replies), so asking for each costs no query. A loop of
 * BuddyPress has its rows already; this is for lists of ids.
 *
 * @since 1.6.0
 *
 * @param int[] $activity_ids Activity ids.
 */
function communitykit_prime_activity_audiences( $activity_ids ) {
	if ( communitykit_activity_audience_enforced() ) {
		CommunityKit_Activity_Audience_Column::prime( $activity_ids );
	}
}

/**
 * Whether a member's choice of audience lets someone see a post or reply.
 * Only this rule: what BuddyPress allows, blocks, mutes and spam are asked
 * separately (bp_activity_user_can_read() asks them all).
 *
 * The author and moderators always may; else the level decides, and for a
 * limited post in a group also what the group allows. A reply is judged by
 * its post, and the friends are those of the post's author.
 *
 * What waits for a moderator is seen by its own author (a reply: while they
 * may see its post) and by every moderator, also one without bp_moderate.
 * That is asked of the reply's own row too, before its post.
 * communitykit_activity_audience_sql() is the same rule; keep them in step.
 *
 * @since 1.6.0
 *
 * @param int|object $activity Activity id, object or row.
 * @param int|null   $user_id  User id, 0 for a visitor, null for the current user.
 * @return bool False for an activity that does not exist.
 */
function communitykit_user_can_see_activity( $activity, $user_id = null ) {
	if ( ! communitykit_activity_audience_enforced() ) {
		return true;
	}

	// Always the stored row: an object in hand does not carry the level.
	$id  = is_object( $activity ) ? ( isset( $activity->id ) ? (int) $activity->id : 0 ) : (int) $activity;
	$row = CommunityKit_Activity_Audience_Column::row( $id );
	if ( ! $row ) {
		return false;
	}

	$post = CommunityKit_Activity_Audience_Column::deciding_row( $row );
	foreach ( array_filter( array( $row, $post ) ) as $waits ) {
		if ( CommunityKit_Activity_Audience_Column::is_waiting( $waits ) ) {
			$user_id = communitykit_visibility_resolve_viewer( $user_id );
			if ( communitykit_member_is_moderator( $user_id ) ) {
				return true;
			}
			if ( $user_id <= 0 || (int) $waits->user_id !== $user_id ) {
				return false;
			}
		}
	}

	$level = CommunityKit_Activity_Audience_Column::level( $post ? $post : $row );
	if ( 'public' === $level ) {
		return true;
	}

	$user_id = communitykit_visibility_resolve_viewer( $user_id );
	if ( ! $post ) {
		// A limited reply whose post is gone: nobody's friends to ask.
		return communitykit_visibility_is_moderator( $user_id );
	}

	return communitykit_activity_audience_allows( $level, $post, $user_id );
}

/**
 * Whether a level lets someone see a post, whatever level the post has now:
 * for a post that is being saved, or a change being weighed.
 *
 * @since 1.6.0
 *
 * @param string   $level   Level.
 * @param object   $post    The post (not a reply): its user_id, component and item_id count.
 * @param int|null $user_id User id, 0 for a visitor, null for the current user.
 * @return bool
 */
function communitykit_activity_audience_allows( $level, $post, $user_id = null ) {
	if ( 'public' === $level ) {
		return true;
	}

	$args = array( 'context' => 'activity' );
	if ( 'groups' === $post->component ) {
		if ( (int) $post->item_id <= 0 ) {
			// A group post of no group: nobody can be checked.
			$level = 'onlyme';
		}
		$args['group_id'] = (int) $post->item_id;
	}

	return communitykit_visibility_allows( $level, (int) $post->user_id, $user_id, $args );
}

/**
 * The rule for one post's columns as SQL, without the reply branch: the
 * same answers as communitykit_visibility_sql(), in a form for the activity
 * table, where the directory asks it of every limited post. The viewer's
 * friends and groups do not depend on the row, so they are sets the database
 * works out once (`IN ( SELECT … )`), not lookups per row. Whether a group is
 * public stays a lookup by key: that set is not the viewer's and can be large.
 *
 * NULL in a set or a column makes a test unknown, which shows nothing.
 *
 * @since 1.6.0
 * @access private
 *
 * @param string $alias   Alias or name of the activity table.
 * @param int    $user_id Viewer.
 * @return string
 */
function communitykit_activity_audience_post_sql( $alias, $user_id ) {
	global $wpdb;

	$level = $alias . '.' . CommunityKit_Activity_Audience_Column::COLUMN;
	$owner = $alias . '.user_id';
	// What waits: moderators without bp_moderate see it too (those with it
	// never get here). Its author does by the author's branch below.
	$waiting = "{$level} = '" . CommunityKit_Activity_Audience_Column::WAITING . "'";
	$judge   = communitykit_member_is_moderator( $user_id );

	if ( has_filter( 'communitykit_visibility_sql' ) ) {
		// Other code changes the layer's rule: use its own fragment, so that
		// counts here too. item_id is a group only in a group's activity, so
		// the group rule can't be asked of every row.
		$args  = array( 'context' => 'activity' );
		$plain = communitykit_visibility_sql( $level, $owner, $user_id, $args );
		$group = communitykit_visibility_sql( $level, $owner, $user_id, array_merge( $args, array( 'group_column' => $alias . '.item_id' ) ) );

		// A filter that widens the levels never widens what waits.
		$mine = $judge ? '1 = 1' : "{$owner} = " . max( 0, (int) $user_id ) . " AND {$owner} > 0";

		return "( {$level} = 'public' OR ( {$waiting} AND {$mine} ) OR ( {$level} <> '" . CommunityKit_Activity_Audience_Column::WAITING . "' AND ( ( {$alias}.component <> 'groups' AND {$plain} ) OR ( {$alias}.component = 'groups' AND {$group} ) ) ) )";
	}

	if ( $user_id <= 0 ) {
		return "( {$level} = 'public' )";
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $alias is a validated name, the column a constant; the rest is prepared.
	$levels = array( "{$level} = 'loggedin'" );
	if ( bp_is_active( 'friends' ) ) {
		$levels[] = "( {$level} = 'friends' AND " . communitykit_visibility_friend_sql( $owner, $user_id ) . ' )';
	}

	$place = "{$alias}.component <> 'groups'";
	if ( bp_is_active( 'groups' ) ) {
		$mine     = communitykit_visibility_group_member_sql( "{$alias}.item_id", $user_id );
		$place   .= $wpdb->prepare( " OR EXISTS ( SELECT 1 FROM %i bcx_g WHERE bcx_g.id = {$alias}.item_id AND bcx_g.status = 'public' )", buddypress()->groups->table_name ) . " OR {$mine}";
		$levels[] = "( {$level} = 'grouponly' AND {$alias}.component = 'groups' AND {$mine} )";
	}

	return $wpdb->prepare( "( {$level} = 'public' OR {$owner} = %d" . ( $judge ? " OR {$waiting}" : '' ) . ' OR ( ', $user_id ) . '( ' . implode( ' OR ', $levels ) . " ) AND ( {$place} ) ) )";
	// phpcs:enable
}

/**
 * The rule of communitykit_user_can_see_activity() as a complete WHERE
 * fragment for a query on the activity table: prepared, in brackets, with
 * the branch for replies. Always use it together with your own test of
 * hide_sitewide; a limited post has hide_sitewide = 1, see
 * communitykit_activity_audience_unhidden_sql().
 *
 * Its subqueries use the aliases bcx_aud_r, bcx_g, bcx_m and bcx_f, so the
 * table must not have one of those.
 *
 * @since 1.6.0
 *
 * @param string               $alias   Alias of the activity table, or its full name in a query without one.
 * @param int|null             $user_id User id, 0 for a visitor, null for the current user.
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type bool $replies False when the query holds no replies: leaves their branch out. Default true.
 * }
 * @return string "( 1 = 1 )" when there is nothing to leave out (moderators, or audiences don't count on this site).
 */
function communitykit_activity_audience_sql( $alias, $user_id = null, $args = array() ) {
	global $wpdb;

	if ( ! communitykit_activity_audience_enforced() ) {
		return '( 1 = 1 )';
	}
	if ( ! communitykit_visibility_valid_column( $alias ) || false !== strpos( $alias, '.' ) || in_array( $alias, array( 'bcx_aud_r', 'bcx_g', 'bcx_m', 'bcx_f' ), true ) ) {
		return '( 1 = 0 )';
	}

	$user_id = communitykit_visibility_resolve_viewer( $user_id );
	if ( communitykit_visibility_is_moderator( $user_id ) ) {
		return '( 1 = 1 )';
	}

	$post = communitykit_activity_audience_post_sql( $alias, $user_id );
	if ( isset( $args['replies'] ) && ! $args['replies'] ) {
		return $post;
	}

	$table  = CommunityKit_Activity_Audience_Column::table();
	$column = CommunityKit_Activity_Audience_Column::COLUMN;
	$root   = communitykit_activity_audience_post_sql( 'bcx_aud_r', $user_id );

	// The post of a reply, by its id: 1 or 0, or no row when the post is gone
	// (then only a reply for everyone shows). One value and not an EXISTS:
	// MariaDB turns that into a set, and read the whole activity table for the
	// first page of a list with replies.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $alias is a validated name; $root is prepared; the column is a constant.
	$reply = $wpdb->prepare( "COALESCE( ( SELECT CASE WHEN {$root} THEN 1 ELSE 0 END FROM %i bcx_aud_r WHERE bcx_aud_r.id = {$alias}.item_id ), CASE WHEN {$alias}.{$column} = 'public' THEN 1 ELSE 0 END ) = 1", $table );

	// A reply that waits itself, whatever its post: its author, while they may
	// see the post, and the moderators.
	$waiting = "{$alias}.{$column} = '" . CommunityKit_Activity_Audience_Column::WAITING . "'";
	if ( communitykit_member_is_moderator( $user_id ) ) {
		$reply = "( {$waiting} OR {$reply} )";
	} elseif ( $user_id > 0 ) {
		$reply = "( {$alias}.{$column} <> '" . CommunityKit_Activity_Audience_Column::WAITING . "' OR {$alias}.user_id = " . (int) $user_id . " ) AND {$reply}";
	} else {
		$reply = "{$alias}.{$column} <> '" . CommunityKit_Activity_Audience_Column::WAITING . "' AND {$reply}";
	}

	return "( ( {$alias}.type <> 'activity_comment' AND {$post} ) OR ( {$alias}.type = 'activity_comment' AND {$reply} ) )";
}

/**
 * The activity meta of a limited post that was hidden from site-wide
 * streams before it was limited (a private group, or other code).
 */
const COMMUNITYKIT_AUDIENCE_HIDDEN_META = 'communitykit_audience_hidden';

/**
 * "Not hidden from site-wide streams" for a query on the activity table, in
 * the place of `hide_sitewide = 0`: also a limited post, which carries
 * hide_sitewide = 1 only so that it stays closed without this plugin. A post
 * that was hidden before it was limited stays hidden. Never use it without
 * communitykit_activity_audience_sql().
 *
 * @since 1.6.0
 *
 * @param string $alias Alias of the activity table, or its full name in a query without one.
 * @return string
 */
function communitykit_activity_audience_unhidden_sql( $alias ) {
	global $wpdb;

	if ( ! communitykit_visibility_valid_column( $alias ) || false !== strpos( $alias, '.' ) || 'bcx_aud_h' === $alias ) {
		return '( 1 = 0 )';
	}
	if ( ! communitykit_activity_audience_enforced() ) {
		return "{$alias}.hide_sitewide = 0";
	}

	$column = CommunityKit_Activity_Audience_Column::COLUMN;

	// The few posts hidden before they were limited are a set, read once by
	// the key on meta_key: not a lookup for every limited post of a count.
	return $wpdb->prepare(
		"( {$alias}.hide_sitewide = 0 OR ( {$alias}.{$column} <> 'public' AND CASE WHEN {$alias}.type = 'activity_comment' THEN {$alias}.item_id ELSE {$alias}.id END NOT IN ( SELECT bcx_aud_h.activity_id FROM %i bcx_aud_h WHERE bcx_aud_h.meta_key = %s ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A validated name and a constant.
		CommunityKit_Activity_Audience_Column::table() . '_meta',
		COMMUNITYKIT_AUDIENCE_HIDDEN_META
	);
}

/**
 * Whether a post or reply is hidden from site-wide streams for another
 * reason than its audience: the PHP side of
 * communitykit_activity_audience_unhidden_sql(), for code that tests
 * `hide_sitewide`.
 *
 * @since 1.6.0
 *
 * @param int|object $activity Activity id, object or row.
 * @return bool
 */
function communitykit_activity_is_hidden( $activity ) {
	if ( ! communitykit_activity_audience_enforced() ) {
		if ( ! is_object( $activity ) && function_exists( 'bp_is_active' ) && bp_is_active( 'activity' ) ) {
			$activity = new BP_Activity_Activity( (int) $activity );
		}

		return ! is_object( $activity ) || empty( $activity->id ) || ! empty( $activity->hide_sitewide );
	}

	$row = CommunityKit_Activity_Audience_Column::row( is_object( $activity ) ? (int) $activity->id : (int) $activity );
	if ( ! $row ) {
		return true;
	}
	if ( ! (int) $row->hide_sitewide ) {
		return false;
	}

	return 'public' === CommunityKit_Activity_Audience_Column::level( $row )
		|| (bool) bp_activity_get_meta( 'activity_comment' === $row->type ? (int) $row->item_id : (int) $row->id, COMMUNITYKIT_AUDIENCE_HIDDEN_META );
}
