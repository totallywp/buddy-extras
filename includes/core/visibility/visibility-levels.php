<?php
/**
 * Visibility layer: audience levels, the check for one item and the same
 * rule as SQL (docs/foundation/visibility.md).
 *
 * The rule is the one Photos has had since 1.1.0, generalised:
 * - Moderators (bp_moderate: site admins, and anyone given that capability)
 *   see everything, unless a caller turns that off (moderator_bypass).
 * - The owner sees their own item at every level.
 * - An item posted in a group that is not public (private or hidden), or in
 *   a group that no longer exists, is seen by the group's confirmed members
 *   only, whatever its level. With the Groups component off nobody but the
 *   owner (and moderators) sees a group item: membership can't be checked.
 * - Levels: public (everyone), loggedin (logged-in members), friends (the
 *   owner's confirmed friends; with Friends off nobody else, as onlyme),
 *   onlyme (the owner), grouponly (confirmed, not banned members of the
 *   item's group). Anything unknown is seen by nobody else.
 *
 * buddy_extras_visibility_allows() and buddy_extras_visibility_sql() give the
 * same answer; tests/integration/core/test-visibility.php checks every level
 * against every kind of viewer in both. Nothing here calls BuddyPress at
 * file load: this file is loaded before BuddyPress.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalises a context: a context name, or an array with
 * - name     (string) who asks, e.g. photos_album; passed to the filters,
 * - group    (bool|null) whether the item belongs to a group: true or null
 *            offer grouponly, false leaves it out,
 * - levels   (string[]|null) the only levels the caller offers,
 * - default  (string) what an invalid level becomes (onlyme, the safe choice).
 *
 * @since 1.5.0
 * @access private
 *
 * @param mixed $context Context (a name or an array; anything else is the empty context).
 * @return array{name: string, group: bool|null, levels: string[]|null, default: string}
 */
function buddy_extras_visibility_context( $context ) {
	if ( is_string( $context ) ) {
		$context = array( 'name' => $context );
	}
	$context = is_array( $context ) ? $context : array();

	return array(
		'name'    => isset( $context['name'] ) ? (string) $context['name'] : '',
		'group'   => isset( $context['group'] ) ? (bool) $context['group'] : null,
		'levels'  => isset( $context['levels'] ) && is_array( $context['levels'] ) ? array_map( 'strval', $context['levels'] ) : null,
		'default' => isset( $context['default'] ) ? (string) $context['default'] : 'onlyme',
	);
}

/**
 * The audience levels, in the order a selector offers them. The names are
 * stored (Photos albums keep them in their privacy column): never rename one.
 *
 * A module restricts the set through the context: `group => false` for an
 * item outside a group leaves out grouponly (Photos offers it for group
 * albums only), `levels` keeps only the levels it lists.
 *
 * @since 1.5.0
 *
 * @param string|array<string, mixed> $context Optional. See buddy_extras_visibility_context().
 * @return string[]
 */
function buddy_extras_visibility_levels( $context = array() ) {
	$context = buddy_extras_visibility_context( $context );
	$levels  = array( 'public', 'loggedin', 'friends', 'onlyme', 'grouponly' );

	if ( false === $context['group'] ) {
		$levels = array_diff( $levels, array( 'grouponly' ) );
	}
	if ( null !== $context['levels'] ) {
		$levels = array_intersect( $levels, $context['levels'] );
	}

	/**
	 * Filters the audience levels offered in a context. A level added here
	 * must also be answered through the buddy_extras_visibility_allows and
	 * buddy_extras_visibility_sql filters (otherwise nobody but the owner
	 * and moderators sees it).
	 *
	 * @since 1.5.0
	 *
	 * @param string[]             $levels  Level names.
	 * @param array<string, mixed> $context Normalised context.
	 */
	return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'buddy_extras_visibility_levels', array_values( $levels ), $context ) ) ) );
}

/**
 * A valid level for the context: trimmed and lower-cased; anything unknown,
 * empty or not offered in the context becomes the context's default
 * (onlyme unless the context says otherwise).
 *
 * @since 1.5.0
 *
 * @param mixed                       $level   Level.
 * @param string|array<string, mixed> $context Optional. See buddy_extras_visibility_context().
 * @return string
 */
function buddy_extras_visibility_sanitize( $level, $context = array() ) {
	$context = buddy_extras_visibility_context( $context );
	$levels  = buddy_extras_visibility_levels( $context );
	$level   = is_string( $level ) ? strtolower( trim( $level ) ) : '';

	if ( in_array( $level, $levels, true ) ) {
		return $level;
	}

	return in_array( $context['default'], $levels, true ) ? $context['default'] : 'onlyme';
}

/**
 * The viewer's user id: the given one, or the current user for null.
 *
 * @since 1.5.0
 *
 * @param int|null $viewer_id User id, 0 for a logged-out visitor, null for the current user.
 * @return int
 */
function buddy_extras_visibility_resolve_viewer( $viewer_id ) {
	return null === $viewer_id ? (int) get_current_user_id() : max( 0, (int) $viewer_id );
}

/**
 * Whether a member is a moderator: has bp_moderate (site admins, and on
 * single sites anyone given that capability). Moderators see everything and
 * are never hidden by the member gates.
 *
 * @since 1.5.0
 *
 * @param int $user_id User id (0 = logged out).
 * @return bool
 */
function buddy_extras_visibility_is_moderator( $user_id ) {
	$user_id = (int) $user_id;
	return $user_id > 0 && function_exists( 'bp_user_can' ) && bp_user_can( $user_id, 'bp_moderate' );
}

/**
 * Whether two members are confirmed friends (false with Friends off).
 *
 * @since 1.5.0
 *
 * @param int $user_id  User id.
 * @param int $other_id Other user id.
 * @return bool
 */
function buddy_extras_visibility_are_friends( $user_id, $other_id ) {
	return $user_id > 0 && $other_id > 0 && bp_is_active( 'friends' ) && (bool) friends_check_friendship( (int) $user_id, (int) $other_id );
}

/**
 * Whether the viewer is a confirmed, not banned, member of a group.
 *
 * @since 1.5.0
 *
 * @param int $viewer_id User id.
 * @param int $group_id  Group id.
 * @return bool
 */
function buddy_extras_visibility_in_group( $viewer_id, $group_id ) {
	return $viewer_id > 0 && $group_id > 0 && bp_is_active( 'groups' ) && (bool) groups_is_user_member( $viewer_id, $group_id );
}

/**
 * The group rule: an item in no group passes; in a public group everyone,
 * otherwise (private, hidden, gone, or Groups off) its members only.
 *
 * @since 1.5.0
 *
 * @param int      $viewer_id User id.
 * @param int|null $group_id  Group id, or null/0 for none.
 * @return bool
 */
function buddy_extras_visibility_group_allows( $viewer_id, $group_id ) {
	$group_id = (int) $group_id;

	if ( $group_id <= 0 ) {
		return true;
	}

	if ( ! bp_is_active( 'groups' ) ) {
		return false;
	}

	$group = groups_get_group( $group_id );
	if ( empty( $group->id ) ) {
		return false;
	}

	return 'public' === $group->status || buddy_extras_visibility_in_group( $viewer_id, $group_id );
}

/**
 * Whether a viewer may see an item of a level and owner.
 *
 * @since 1.5.0
 *
 * @param string               $level     Level (see buddy_extras_visibility_levels()).
 * @param int                  $owner_id  The item's owner.
 * @param int|null             $viewer_id User id, 0 for a logged-out visitor, null for the current user.
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type int    $group_id         The item's group (0 for none): the group rule and grouponly use it.
 *     @type bool   $moderator_bypass Whether moderators see everything. Default true.
 *     @type string $context          Who asks (e.g. photos_album), for the filter.
 * }
 * @return bool
 */
function buddy_extras_visibility_allows( $level, $owner_id, $viewer_id = null, $args = array() ) {
	$viewer_id = buddy_extras_visibility_resolve_viewer( $viewer_id );
	$owner_id  = (int) $owner_id;
	$group_id  = isset( $args['group_id'] ) ? (int) $args['group_id'] : 0;
	$bypass    = ! isset( $args['moderator_bypass'] ) || (bool) $args['moderator_bypass'];

	if ( $bypass && buddy_extras_visibility_is_moderator( $viewer_id ) ) {
		$allowed = true;
	} elseif ( $viewer_id > 0 && $owner_id === $viewer_id ) {
		$allowed = true;
	} elseif ( ! buddy_extras_visibility_group_allows( $viewer_id, $group_id ) ) {
		$allowed = false;
	} else {
		switch ( $level ) {
			case 'public':
				$allowed = true;
				break;
			case 'loggedin':
				$allowed = $viewer_id > 0;
				break;
			case 'friends':
				$allowed = buddy_extras_visibility_are_friends( $viewer_id, $owner_id );
				break;
			case 'grouponly':
				$allowed = buddy_extras_visibility_in_group( $viewer_id, $group_id );
				break;
			default:
				// onlyme, and anything unknown.
				$allowed = false;
		}
	}

	/**
	 * Filters whether a viewer may see an item. Listings use
	 * buddy_extras_visibility_sql (filter of the same name): change both.
	 *
	 * @since 1.5.0
	 *
	 * @param bool                 $allowed   Whether the viewer may see it.
	 * @param string               $level     Level.
	 * @param int                  $owner_id  Owner.
	 * @param int                  $viewer_id User id (0 = logged out).
	 * @param array<string, mixed> $args      Arguments.
	 */
	return (bool) apply_filters( 'buddy_extras_visibility_allows', $allowed, $level, $owner_id, $viewer_id, $args );
}

/**
 * Whether a string is a column name, optionally qualified (alias.column).
 *
 * @since 1.5.0
 * @access private
 *
 * @param mixed $column Column.
 * @return bool
 */
function buddy_extras_visibility_valid_column( $column ) {
	return is_string( $column ) && (bool) preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column );
}

/**
 * The group rule as SQL, for a group id column (NULL = no group).
 *
 * @since 1.5.0
 *
 * @param string $column    Qualified column, already validated (alias.group_id).
 * @param int    $viewer_id User id.
 * @return string
 */
function buddy_extras_visibility_group_sql( $column, $viewer_id ) {
	global $wpdb;

	if ( ! bp_is_active( 'groups' ) ) {
		return "{$column} IS NULL";
	}

	$parts = array(
		"{$column} IS NULL",
		$wpdb->prepare( "EXISTS ( SELECT 1 FROM %i bcx_g WHERE bcx_g.id = {$column} AND bcx_g.status = 'public' )", buddypress()->groups->table_name ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a validated alias.column.
	);

	if ( $viewer_id > 0 ) {
		$parts[] = buddy_extras_visibility_group_member_sql( $column, $viewer_id );
	}

	return '( ' . implode( ' OR ', $parts ) . ' )';
}

/**
 * "The viewer is a confirmed, not banned member of the group in this
 * column" as SQL. A set the database works out once, not a lookup per row;
 * without a group (NULL) the answer is NULL, which shows nothing.
 *
 * @since 1.5.0
 *
 * @param string $column    Qualified column, already validated.
 * @param int    $viewer_id User id (> 0).
 * @return string
 */
function buddy_extras_visibility_group_member_sql( $column, $viewer_id ) {
	global $wpdb;

	return $wpdb->prepare(
		"{$column} IN ( SELECT bcx_m.group_id FROM %i bcx_m WHERE bcx_m.user_id = %d AND bcx_m.is_confirmed = 1 AND bcx_m.is_banned = 0 )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a validated alias.column.
		bp_core_get_table_prefix() . 'bp_groups_members',
		$viewer_id
	);
}

/**
 * "The member in this column is a confirmed friend of the viewer" as SQL.
 *
 * The friends are two sets (asked by the viewer, asked by the other), which
 * do not depend on the row: the database works each out once for the whole
 * statement, by its index. Asked per row with an OR of the two directions,
 * MySQL read all friendships of the viewer again for every row: 20,000 photos
 * took a member with 300 friends over a second.
 *
 * @since 1.6.0
 * @access private
 *
 * @param string $column    Qualified column of a user id, already validated.
 * @param int    $viewer_id User id (> 0).
 * @return string
 */
function buddy_extras_visibility_friend_sql( $column, $viewer_id ) {
	global $wpdb;

	$friends = buddypress()->friends->table_name;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a validated alias.column.
	return $wpdb->prepare(
		"( {$column} IN ( SELECT bcx_f.friend_user_id FROM %i bcx_f WHERE bcx_f.initiator_user_id = %d AND bcx_f.is_confirmed = 1 ) OR {$column} IN ( SELECT bcx_f.initiator_user_id FROM %i bcx_f WHERE bcx_f.friend_user_id = %d AND bcx_f.is_confirmed = 1 ) )",
		$friends,
		$viewer_id,
		$friends,
		$viewer_id
	);
	// phpcs:enable
}

/**
 * A WHERE fragment that keeps only the rows the viewer may see: the rule of
 * buddy_extras_visibility_allows() for a level column and an owner column.
 * Complete SQL (values prepared), wrapped in parentheses; it uses the
 * subquery aliases bcx_g, bcx_m and bcx_f. Columns that are not plain
 * (alias.)column names give "( 1 = 0 )".
 *
 * @since 1.5.0
 *
 * @param string               $level_column Column holding the level, e.g. a.privacy.
 * @param string               $owner_column Column holding the owner's user id, e.g. a.user_id.
 * @param int|null             $viewer_id    User id, 0 for a logged-out visitor, null for the current user.
 * @param array<string, mixed> $args {
 *     Optional.
 *
 *     @type string $group_column     Column holding the group id (NULL for none). Without it the group rule is left out and grouponly matches nothing.
 *     @type bool   $moderator_bypass Whether moderators see everything ("( 1 = 1 )"). Default true.
 *     @type string $context          Who asks (e.g. photos_album), for the filter.
 * }
 * @return string
 */
function buddy_extras_visibility_sql( $level_column, $owner_column, $viewer_id = null, $args = array() ) {
	global $wpdb;

	$viewer_id    = buddy_extras_visibility_resolve_viewer( $viewer_id );
	$group_column = isset( $args['group_column'] ) ? $args['group_column'] : '';
	$bypass       = ! isset( $args['moderator_bypass'] ) || (bool) $args['moderator_bypass'];

	if ( ! buddy_extras_visibility_valid_column( $level_column ) || ! buddy_extras_visibility_valid_column( $owner_column ) || ( '' !== $group_column && ! buddy_extras_visibility_valid_column( $group_column ) ) ) {
		$sql = '( 1 = 0 )';
	} elseif ( $bypass && buddy_extras_visibility_is_moderator( $viewer_id ) ) {
		$sql = '( 1 = 1 )';
	} else {
		$levels = array( "{$level_column} = 'public'" );

		if ( $viewer_id > 0 ) {
			$levels[] = "{$level_column} = 'loggedin'";

			if ( bp_is_active( 'friends' ) ) {
				$levels[] = "( {$level_column} = 'friends' AND " . buddy_extras_visibility_friend_sql( $owner_column, $viewer_id ) . ' )';
			}

			if ( '' !== $group_column && bp_is_active( 'groups' ) ) {
				$levels[] = "( {$level_column} = 'grouponly' AND " . buddy_extras_visibility_group_member_sql( $group_column, $viewer_id ) . ' )';
			}
		}

		$group   = '' !== $group_column ? buddy_extras_visibility_group_sql( $group_column, $viewer_id ) . ' AND ' : '';
		$visible = '( ' . $group . '( ' . implode( ' OR ', $levels ) . ' ) )';

		$sql = $viewer_id > 0
			? $wpdb->prepare( "( {$owner_column} = %d OR {$visible} )", $viewer_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The column is validated; $visible is built from prepared parts.
			: $visible;
	}

	/**
	 * Filters the visibility WHERE fragment. Keep it in step with the
	 * buddy_extras_visibility_allows filter.
	 *
	 * @since 1.5.0
	 *
	 * @param string               $sql          WHERE fragment.
	 * @param string               $level_column Level column.
	 * @param string               $owner_column Owner column.
	 * @param int                  $viewer_id    User id (0 = logged out).
	 * @param array<string, mixed> $args         Arguments.
	 */
	return (string) apply_filters( 'buddy_extras_visibility_sql', $sql, $level_column, $owner_column, $viewer_id, $args );
}
