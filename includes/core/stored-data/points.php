<?php
/**
 * Stored data: the points members earned with Points and Levels, a module of
 * Buddy Extras Pro.
 *
 * Every change of a member's points is a row of the ledger
 * `{bp prefix}buddy_extras_points` (schema number in the option
 * `buddy_extras_points_schema`); the total and the level are the user meta
 * `buddy_extras_points_total` and `buddy_extras_points_level`, which go with
 * the account and, being `buddy_extras_` meta, with the uninstall.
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
 * @package Buddy_Extras
 * @since 3.1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'buddy_extras_stored_points_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'buddy_extras_stored_points_erasers' );
add_action( 'deleted_user', 'buddy_extras_stored_points_user_deleted' );

/**
 * The ledger, or '' on a site that has none.
 *
 * @since 3.1.0
 * @access private
 *
 * @return string
 */
function buddy_extras_stored_points_table() {
	return (int) get_option( 'buddy_extras_points_schema', 0 ) >= 1 ? bp_core_get_table_prefix() . 'buddy_extras_points' : '';
}

/**
 * Adds the exporter.
 *
 * @since 3.1.0
 *
 * @param array $exporters Exporters.
 * @return array
 */
function buddy_extras_stored_points_exporters( $exporters ) {
	$exporters['buddy-extras-points'] = array(
		'exporter_friendly_name' => __( 'Buddy Extras Points', 'buddy-extras' ),
		'callback'               => 'buddy_extras_stored_points_export',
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
function buddy_extras_stored_points_erasers( $erasers ) {
	$erasers['buddy-extras-points'] = array(
		'eraser_friendly_name' => __( 'Buddy Extras Points', 'buddy-extras' ),
		'callback'             => 'buddy_extras_stored_points_erase',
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
function buddy_extras_stored_points_action_words( $action ) {
	$words = array(
		'like'   => __( 'A like on a post or reply', 'buddy-extras' ),
		'post'   => __( 'A post', 'buddy-extras' ),
		'lesson' => __( 'A lesson', 'buddy-extras' ),
		'course' => __( 'A course', 'buddy-extras' ),
		'event'  => __( 'An event', 'buddy-extras' ),
		'manual' => __( 'Changed by an administrator', 'buddy-extras' ),
		'import' => __( 'Brought over from another site', 'buddy-extras' ),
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
function buddy_extras_stored_points_export( $email, $page = 1 ) {
	global $wpdb;

	$user  = get_user_by( 'email', $email );
	$table = buddy_extras_stored_points_table();
	if ( ! $user || '' === $table ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$per  = 100;
	$page = max( 1, (int) $page );
	$data = array();

	if ( 1 === $page && '' !== (string) get_user_meta( $user->ID, 'buddy_extras_points_total', true ) ) {
		$data[] = array(
			'group_id'    => 'buddy-extras-points',
			'group_label' => __( 'Points', 'buddy-extras' ),
			'item_id'     => 'buddy-extras-points-total',
			'data'        => array(
				array(
					'name'  => __( 'Points of all time', 'buddy-extras' ),
					'value' => (int) get_user_meta( $user->ID, 'buddy_extras_points_total', true ),
				),
			),
		);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Pro's table, read once for an export.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, points, action, note, date_recorded FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d", (int) $user->ID, $per, ( $page - 1 ) * $per ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table's name.

	foreach ( $rows as $row ) {
		$item = array(
			array(
				'name'  => __( 'Points', 'buddy-extras' ),
				'value' => (int) $row->points,
			),
			array(
				'name'  => __( 'For', 'buddy-extras' ),
				'value' => buddy_extras_stored_points_action_words( (string) $row->action ),
			),
			array(
				'name'  => __( 'Date', 'buddy-extras' ),
				'value' => get_date_from_gmt( (string) $row->date_recorded ),
			),
		);
		if ( '' !== (string) $row->note ) {
			$item[] = array(
				'name'  => __( 'Note', 'buddy-extras' ),
				'value' => (string) $row->note,
			);
		}

		$data[] = array(
			'group_id'    => 'buddy-extras-points',
			'group_label' => __( 'Points', 'buddy-extras' ),
			'item_id'     => 'buddy-extras-points-' . (int) $row->id,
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
function buddy_extras_stored_points_erase( $email ) {
	$user    = get_user_by( 'email', $email );
	$removed = $user ? buddy_extras_stored_points_forget( (int) $user->ID ) : false;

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
function buddy_extras_stored_points_user_deleted( $user_id ) {
	buddy_extras_stored_points_forget( (int) $user_id );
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
function buddy_extras_stored_points_forget( $user_id ) {
	global $wpdb;

	$removed = (bool) delete_user_meta( $user_id, 'buddy_extras_points_total' );
	delete_user_meta( $user_id, 'buddy_extras_points_level' );

	$table = buddy_extras_stored_points_table();
	if ( '' === $table || $user_id <= 0 ) {
		return $removed;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Pro's table; nothing is cached.
	$rows = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d", $user_id ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET item_id = 0 WHERE item_id = %d AND action IN ( 'like', 'manual' )", $user_id ) );
	// phpcs:enable

	delete_transient( 'buddy_extras_points_levels_share' );

	return $removed || $rows > 0;
}
