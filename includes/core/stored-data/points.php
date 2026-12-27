<?php
/**
 * Stored data: the points members earned with Points and Levels, a module of
 * CommunityKit Pro.
 *
 * Every change of a member's points is a row of the ledger
 * `{bp prefix}communitykit_points` (schema number in the option
 * `communitykit_points_schema`); the total and the level are the user meta
 * `communitykit_points_total` and `communitykit_points_level`, which go with
 * the account and, being `communitykit_` meta, with the uninstall.
 *
 * - Export: the member's rows (points, what for, the note, the date) and their
 *   total.
 * - Erasure and a deleted account: the member's rows and totals go. Where the
 *   member is the one who caused points of someone else (a like they gave, a
 *   change an administrator made), their id leaves that row; the points stay
 *   with whoever earned them.
 *
 * A site that never had the module has no table, and then nothing here asks
 * the database.
 *
 * @package CommunityKit
 * @since 3.1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'communitykit_stored_points_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'communitykit_stored_points_erasers' );
add_action( 'deleted_user', 'communitykit_stored_points_user_deleted' );

/**
 * The ledger, or '' on a site that has none.
 *
 * @since 3.1.0
 * @access private
 *
 * @return string
 */
function communitykit_stored_points_table() {
	return (int) get_option( 'communitykit_points_schema', 0 ) >= 1 ? bp_core_get_table_prefix() . 'communitykit_points' : '';
}

/**
 * Adds the exporter.
 *
 * @since 3.1.0
 *
 * @param array $exporters Exporters.
 * @return array
 */
function communitykit_stored_points_exporters( $exporters ) {
	$exporters['communitykit-points'] = array(
		'exporter_friendly_name' => __( 'CommunityKit Points', 'communitykit-for-buddypress' ),
		'callback'               => 'communitykit_stored_points_export',
	);

	return $exporters;
}

/**
 * Adds the eraser.
 *
 * @since 3.1.0
 *
 * @param array $erasers Erasers.
 * @return array
 */
function communitykit_stored_points_erasers( $erasers ) {
	$erasers['communitykit-points'] = array(
		'eraser_friendly_name' => __( 'CommunityKit Points', 'communitykit-for-buddypress' ),
		'callback'             => 'communitykit_stored_points_erase',
	);

	return $erasers;
}

/**
 * What a row was for, in words.
 *
 * @since 3.1.0
 * @access private
 *
 * @param string $action The row's action.
 * @return string
 */
function communitykit_stored_points_action_words( $action ) {
	$words = array(
		'like'   => __( 'A like on a post or reply', 'communitykit-for-buddypress' ),
		'post'   => __( 'A post', 'communitykit-for-buddypress' ),
		'lesson' => __( 'A lesson', 'communitykit-for-buddypress' ),
		'course' => __( 'A course', 'communitykit-for-buddypress' ),
		'event'  => __( 'An event', 'communitykit-for-buddypress' ),
		'manual' => __( 'Changed by an administrator', 'communitykit-for-buddypress' ),
		'import' => __( 'Brought over from another site', 'communitykit-for-buddypress' ),
	);

	return isset( $words[ $action ] ) ? $words[ $action ] : $action;
}

/**
 * Exports a member's points, 100 rows a page; the total with the first.
 *
 * @since 3.1.0
 *
 * @param string $email Email address.
 * @param int    $page  Page, from 1.
 * @return array{data: array, done: bool}
 */
function communitykit_stored_points_export( $email, $page = 1 ) {
	global $wpdb;

	$user  = get_user_by( 'email', $email );
	$table = communitykit_stored_points_table();
	if ( ! $user || '' === $table ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$per  = 100;
	$page = max( 1, (int) $page );
	$data = array();

	if ( 1 === $page && '' !== (string) get_user_meta( $user->ID, 'communitykit_points_total', true ) ) {
		$data[] = array(
			'group_id'    => 'communitykit-points',
			'group_label' => __( 'Points', 'communitykit-for-buddypress' ),
			'item_id'     => 'communitykit-points-total',
			'data'        => array(
				array(
					'name'  => __( 'Points of all time', 'communitykit-for-buddypress' ),
					'value' => (int) get_user_meta( $user->ID, 'communitykit_points_total', true ),
				),
			),
		);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Pro's table, read once for an export.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, points, action, note, date_recorded FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d", (int) $user->ID, $per, ( $page - 1 ) * $per ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table's name.

	foreach ( $rows as $row ) {
		$item = array(
			array(
				'name'  => __( 'Points', 'communitykit-for-buddypress' ),
				'value' => (int) $row->points,
			),
			array(
				'name'  => __( 'For', 'communitykit-for-buddypress' ),
				'value' => communitykit_stored_points_action_words( (string) $row->action ),
			),
			array(
				'name'  => __( 'Date', 'communitykit-for-buddypress' ),
				'value' => get_date_from_gmt( (string) $row->date_recorded ),
			),
		);
		if ( '' !== (string) $row->note ) {
			$item[] = array(
				'name'  => __( 'Note', 'communitykit-for-buddypress' ),
				'value' => (string) $row->note,
			);
		}

		$data[] = array(
			'group_id'    => 'communitykit-points',
			'group_label' => __( 'Points', 'communitykit-for-buddypress' ),
			'item_id'     => 'communitykit-points-' . (int) $row->id,
			'data'        => $item,
		);
	}

	return array(
		'data' => $data,
		'done' => count( $rows ) < $per,
	);
}

/**
 * Erases a member's points: their rows and totals; their id leaves the rows
 * of others.
 *
 * @since 3.1.0
 *
 * @param string $email Email address.
 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
 */
function communitykit_stored_points_erase( $email ) {
	$user    = get_user_by( 'email', $email );
	$removed = $user ? communitykit_stored_points_forget( (int) $user->ID ) : false;

	return array(
		'items_removed'  => $removed,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

/**
 * A deleted account takes its points along.
 *
 * @since 3.1.0
 *
 * @param int $user_id Deleted user.
 */
function communitykit_stored_points_user_deleted( $user_id ) {
	communitykit_stored_points_forget( (int) $user_id );
}

/**
 * Removes a member's rows and totals, and their id from the rows of others.
 *
 * @since 3.1.0
 * @access private
 *
 * @param int $user_id Member.
 * @return bool Whether anything was removed.
 */
function communitykit_stored_points_forget( $user_id ) {
	global $wpdb;

	$removed = (bool) delete_user_meta( $user_id, 'communitykit_points_total' );
	delete_user_meta( $user_id, 'communitykit_points_level' );

	$table = communitykit_stored_points_table();
	if ( '' === $table || $user_id <= 0 ) {
		return $removed;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Pro's table; nothing is cached.
	$rows = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d", $user_id ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET item_id = 0 WHERE item_id = %d AND action IN ( 'like', 'manual' )", $user_id ) );
	// phpcs:enable

	delete_transient( 'communitykit_points_levels_share' );

	return $removed || $rows > 0;
}
