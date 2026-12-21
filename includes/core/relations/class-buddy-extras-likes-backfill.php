<?php
/**
 * Relations: copies the likes made before the mirror existed (BuddyPress
 * favorites, user meta bp_favorite_activities) into like rows.
 *
 * BuddyPress keeps no index from an item to the members who liked it, so
 * this walks members: the bp_favorite_activities rows of the user meta table,
 * by user id, a batch of members at a time (one query for the batch's meta,
 * one for the types of the items they liked, one for the rows they already
 * have, one insert). After each batch the last user id is stored as the
 * cursor (a network option: the tables and the user meta are network-wide),
 * so an interrupted run goes on from the last finished batch; a batch that
 * was cut short is simply done again, since rows that exist are skipped.
 * Favorites of deleted items are skipped. It only adds rows, never deletes.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The resumable, idempotent copy of favorites into like rows.
 *
 * @since 1.5.0
 */
final class Buddy_Extras_Likes_Backfill {

	/**
	 * Network option: the last user id of the last finished batch, while
	 * the copy is not finished.
	 */
	const CURSOR_OPTION = 'buddy_extras_likes_backfill_cursor';

	/**
	 * Network option: when the copy last finished (a timestamp).
	 */
	const DONE_OPTION = 'buddy_extras_likes_backfill_done';

	/**
	 * Members per batch.
	 */
	const BATCH = 500;

	/**
	 * Whether the copy has finished once (the automatic runs then skip it).
	 *
	 * @return bool
	 */
	public static function is_done() {
		return (bool) get_site_option( self::DONE_OPTION, false ) && false === get_site_option( self::CURSOR_OPTION, false );
	}

	/**
	 * Copies favorites into like rows.
	 *
	 * @param array<string, mixed> $args batch_size (members per batch, default 500), max_batches (0, the default: until finished),
	 *                                   restart (from the first member, also when finished before; default false: from the cursor),
	 *                                   dry_run (only count).
	 * @return array{copied: int, existing: int, stale: int, members: int, complete: bool}
	 */
	public static function run( $args = array() ) {
		global $wpdb;

		$args   = wp_parse_args(
			(array) $args,
			array(
				'batch_size'  => self::BATCH,
				'max_batches' => 0,
				'restart'     => false,
				'dry_run'     => false,
			)
		);
		$size   = max( 1, (int) $args['batch_size'] );
		$max    = max( 0, (int) $args['max_batches'] );
		$dry    = (bool) $args['dry_run'];
		$result = array(
			'copied'   => 0,
			'existing' => 0,
			'stale'    => 0,
			'members'  => 0,
			'complete' => false,
		);

		$cursor = $args['restart'] ? 0 : (int) get_site_option( self::CURSOR_OPTION, 0 );
		$passes = 0;

		while ( 0 === $max || $passes < $max ) {
			++$passes;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A batch of the one-off copy.
			$metas = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_value FROM %i WHERE meta_key = %s AND user_id > %d ORDER BY user_id ASC LIMIT %d', $wpdb->usermeta, 'bp_favorite_activities', $cursor, $size ) );
			if ( ! $metas ) {
				$result['complete'] = true;
				break;
			}

			self::copy_batch( $metas, $dry, $result );
			$result['members'] += count( $metas );
			$cursor             = (int) end( $metas )->user_id;
			if ( ! $dry ) {
				update_site_option( self::CURSOR_OPTION, $cursor );
			}

			if ( count( $metas ) < $size ) {
				$result['complete'] = true;
				break;
			}
		}

		if ( $result['complete'] && ! $dry ) {
			delete_site_option( self::CURSOR_OPTION );
			update_site_option( self::DONE_OPTION, time() );
		}
		if ( ! $dry && $result['copied'] > 0 ) {
			Buddy_Extras_Relations::flush_cache();
		}

		return $result;
	}

	/**
	 * Copies the favorites of one batch of members.
	 *
	 * @param array<int, object>      $metas  Rows: user_id, meta_value.
	 * @param bool                    $dry    Only count.
	 * @param array<string, int|bool> $result Counts (copied, existing, stale), added to.
	 */
	private static function copy_batch( $metas, $dry, &$result ) {
		global $wpdb;

		$table     = Buddy_Extras_Relations_Schema::content_table();
		$favorites = array();
		foreach ( $metas as $meta ) {
			$ids = buddy_extras_relations_favorite_ids( $meta->meta_value );
			if ( $ids ) {
				$favorites[ (int) $meta->user_id ] = $ids;
			}
		}
		if ( ! $favorites ) {
			return;
		}

		$objects = buddy_extras_relations_activity_objects( array_unique( array_merge( ...array_values( $favorites ) ) ) );

		$have = array();
		if ( Buddy_Extras_Relations_Schema::tables_exist() ) {
			$user_ids = array_keys( $favorites );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A batch of the one-off copy.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, object_type, object_id FROM %i WHERE type = %s AND user_id IN ( ' . implode( ', ', array_fill( 0, count( $user_ids ), '%d' ) ) . ' )', array_merge( array( $table, 'like' ), $user_ids ) ) );
			foreach ( (array) $rows as $row ) {
				$have[ (int) $row->user_id . ':' . $row->object_type . ':' . (int) $row->object_id ] = true;
			}
		}

		$insert = array();
		foreach ( $favorites as $user_id => $ids ) {
			foreach ( $ids as $activity_id ) {
				if ( ! isset( $objects[ $activity_id ] ) ) {
					++$result['stale'];
					continue;
				}
				$object_type = $objects[ $activity_id ]['object_type'];
				if ( isset( $have[ $user_id . ':' . $object_type . ':' . $activity_id ] ) ) {
					++$result['existing'];
					continue;
				}
				$insert[] = array( $user_id, $object_type, $activity_id, $objects[ $activity_id ]['date'] );
			}
		}
		if ( ! $insert ) {
			return;
		}
		if ( $dry ) {
			$result['copied'] += count( $insert );
			return;
		}

		foreach ( array_chunk( $insert, 200 ) as $chunk ) {
			$values = array();
			$params = array( $table );
			foreach ( $chunk as $row ) {
				$values[] = '(%d, %s, %d, %s, %s, %s)';
				array_push( $params, $row[0], $row[1], $row[2], 'like', '', $row[3] );
			}
			// The date of a copied like is unknown: the item's date stands in (never later than the like).
			$sql = 'INSERT INTO %i (user_id, object_type, object_id, type, value, date_recorded) VALUES ' . implode( ', ', $values );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table; the cache group is dropped after the run; $sql is a literal with one placeholder group per row, all values go through prepare().
			$done = $wpdb->query( $wpdb->prepare( $sql, $params ) );
			if ( $done ) {
				$result['copied'] += (int) $done;
				continue;
			}

			// A member liked one of these meanwhile (the unique key refused the
			// whole insert): one row at a time, through the API.
			foreach ( $chunk as $row ) {
				if ( ! Buddy_Extras_Relations::content_get( $row[0], $row[1], $row[2], 'like' ) && Buddy_Extras_Relations::content_set( $row[0], $row[1], $row[2], 'like', '', false, $row[3] ) ) {
					++$result['copied'];
				}
			}
		}
	}
}
