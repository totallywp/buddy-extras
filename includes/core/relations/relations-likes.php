<?php
/**
 * Relations: likes, the one relation that already exists.
 *
 * A like is a BuddyPress favorite: user meta bp_favorite_activities (the ids
 * a member liked) and activity meta favorite_count. Those stay the source
 * the Wall, BuddyPress and Buddy Classic read; nothing here changes how a
 * like looks or works, and nothing in the plugin reads the table yet. The
 * layer mirrors them into content relations of type 'like' (object type
 * 'activity' or 'activity_comment', by the item's type, value ''):
 *
 * - live, on BuddyPress's bp_activity_add_user_favorite and
 *   bp_activity_remove_user_favorite actions, which every path fires (the
 *   Wall's and Buddy Classic's AJAX handlers, bp-legacy's, Nouveau's, the
 *   REST API all call bp_activity_add_user_favorite() /
 *   bp_activity_remove_user_favorite());
 * - for the likes made before, by CommunityKit_Likes_Backfill, run by the
 *   migration step of data version 6 and by `wp communitykit migrate`.
 *
 * Deleted items and members lose their rows through relations-cleanup.php.
 * communitykit_relations_likes_in_sync() compares the two.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_relation_type(
	'content',
	'like',
	array(
		'label'        => 'communitykit_relations_like_label',
		'object_types' => array( 'activity', 'activity_comment' ),
	)
);

add_action( 'bp_activity_add_user_favorite', 'communitykit_relations_mirror_favorite', 10, 2 );
add_action( 'bp_activity_remove_user_favorite', 'communitykit_relations_mirror_unfavorite', 10, 2 );

/**
 * The label of the like type.
 *
 * @since 1.5.0
 *
 * @return string
 */
function communitykit_relations_like_label() {
	return __( 'Likes', 'communitykit-for-buddypress' );
}

/**
 * BuddyPress's activity table, or '' without the activity component.
 *
 * @since 1.5.0
 * @access private
 *
 * @return string
 */
function communitykit_relations_activity_table() {
	if ( ! function_exists( 'buddypress' ) || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || empty( buddypress()->activity->table_name ) ) {
		return '';
	}

	return (string) buddypress()->activity->table_name;
}

/**
 * The type and date of activity items that exist, in one query per 500.
 *
 * @since 1.5.0
 * @access private
 *
 * @param int[] $activity_ids Activity ids.
 * @return array<int, array{object_type: string, date: string}> Id => object type ('activity' or 'activity_comment') and date (GMT).
 */
function communitykit_relations_activity_objects( $activity_ids ) {
	global $wpdb;

	$table        = communitykit_relations_activity_table();
	$activity_ids = array_values( array_diff( wp_parse_id_list( $activity_ids ), array( 0 ) ) );
	$objects      = array();
	if ( '' === $table || ! $activity_ids ) {
		return $objects;
	}

	foreach ( array_chunk( $activity_ids, 500 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- BuddyPress's table, read once per batch.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, date_recorded FROM %i WHERE id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' )', array_merge( array( $table ), $chunk ) ) );
		foreach ( (array) $rows as $row ) {
			$objects[ (int) $row->id ] = array(
				'object_type' => 'activity_comment' === $row->type ? 'activity_comment' : 'activity',
				'date'        => (string) $row->date_recorded,
			);
		}
	}

	return $objects;
}

/**
 * Mirrors a favorite into a like row.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Activity id.
 * @param int $user_id     Member.
 */
function communitykit_relations_mirror_favorite( $activity_id, $user_id ) {
	if ( ! CommunityKit_Relations_Schema::ready() ) {
		return;
	}
	$objects = communitykit_relations_activity_objects( array( (int) $activity_id ) );
	if ( ! isset( $objects[ (int) $activity_id ] ) ) {
		return;
	}

	// No filter: the favorite is already stored, so the mirror must follow it.
	CommunityKit_Relations::content_set( (int) $user_id, $objects[ (int) $activity_id ]['object_type'], (int) $activity_id, 'like', '', false );
}

/**
 * Mirrors a removed favorite: the like row goes.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Activity id.
 * @param int $user_id     Member.
 */
function communitykit_relations_mirror_unfavorite( $activity_id, $user_id ) {
	if ( ! CommunityKit_Relations_Schema::ready() ) {
		return;
	}
	$objects     = communitykit_relations_activity_objects( array( (int) $activity_id ) );
	$object_type = $objects[ (int) $activity_id ]['object_type'] ?? null;

	foreach ( null === $object_type ? array( 'activity', 'activity_comment' ) : array( $object_type ) as $type ) {
		CommunityKit_Relations::content_remove( (int) $user_id, $type, (int) $activity_id, 'like', null, false );
	}
}

/**
 * A member's favorites as BuddyPress stores them (ids, possibly of deleted
 * items).
 *
 * @since 1.5.0
 * @access private
 *
 * @param mixed $meta_value The raw meta value.
 * @return int[]
 */
function communitykit_relations_favorite_ids( $meta_value ) {
	$value = maybe_unserialize( $meta_value );

	return is_array( $value ) ? array_values( array_unique( array_diff( wp_parse_id_list( $value ), array( 0 ) ) ) ) : array();
}

/**
 * Where favorites and like rows differ: favorites of existing items without
 * a row, and rows without a favorite. For the tests and a diagnostics page.
 *
 * @since 1.5.0
 *
 * @param int[]|null $user_ids Members to compare; null for everyone (in batches of 500 members).
 * @return array{missing: array<int, int[]>, extra: array<int, int[]>} Member => activity ids.
 */
function communitykit_relations_likes_differences( $user_ids = null ) {
	global $wpdb;

	$result = array(
		'missing' => array(),
		'extra'   => array(),
	);
	if ( ! CommunityKit_Relations_Schema::ready() ) {
		return $result;
	}
	$table = CommunityKit_Relations_Schema::content_table();

	if ( null === $user_ids ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A diagnostic, never on a page.
		$with_meta = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE meta_key = %s', $wpdb->usermeta, 'bp_favorite_activities' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A diagnostic, never on a page.
		$with_rows = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE type = %s', $table, 'like' ) );
		$user_ids  = array_merge( (array) $with_meta, (array) $with_rows );
	}
	$user_ids = array_values( array_unique( array_diff( wp_parse_id_list( $user_ids ), array( 0 ) ) ) );

	foreach ( array_chunk( $user_ids, 500 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A diagnostic.
		$metas = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_value FROM %i WHERE meta_key = %s AND user_id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' )', array_merge( array( $wpdb->usermeta, 'bp_favorite_activities' ), $chunk ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A diagnostic.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, object_id FROM %i WHERE type = %s AND object_type IN ( 'activity', 'activity_comment' ) AND user_id IN ( " . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' )', array_merge( array( $table, 'like' ), $chunk ) ) );

		$favorites = array();
		$all_ids   = array();
		foreach ( (array) $metas as $meta ) {
			$favorites[ (int) $meta->user_id ] = communitykit_relations_favorite_ids( $meta->meta_value );
			$all_ids                           = array_merge( $all_ids, $favorites[ (int) $meta->user_id ] );
		}
		$existing = communitykit_relations_activity_objects( array_unique( $all_ids ) );
		$liked    = array();
		foreach ( (array) $rows as $row ) {
			$liked[ (int) $row->user_id ][] = (int) $row->object_id;
		}

		foreach ( $chunk as $user_id ) {
			$should  = array_values( array_intersect( $favorites[ $user_id ] ?? array(), array_keys( $existing ) ) );
			$has     = $liked[ $user_id ] ?? array();
			$missing = array_values( array_diff( $should, $has ) );
			$extra   = array_values( array_diff( $has, $should ) );
			if ( $missing ) {
				$result['missing'][ $user_id ] = $missing;
			}
			if ( $extra ) {
				$result['extra'][ $user_id ] = $extra;
			}
		}
	}

	return $result;
}

/**
 * Whether the like rows match BuddyPress's favorites (of items that still
 * exist).
 *
 * @since 1.5.0
 *
 * @param int[]|null $user_ids Members to compare; null for everyone.
 * @return bool
 */
function communitykit_relations_likes_in_sync( $user_ids = null ) {
	$differences = communitykit_relations_likes_differences( $user_ids );

	return ! $differences['missing'] && ! $differences['extra'];
}
