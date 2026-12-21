<?php
/**
 * Notification Preferences: grouping on the Notifications screen (NTF-08).
 *
 * BuddyPress groups unread notifications by component and action in the
 * Toolbar (and Buddy Classic's header, which reads the same list), and the
 * service then gives a grouped event's format the actors ("A, B and 3
 * others"). The Notifications screen lists every row on its own. While the
 * module is on, the unread list shows one line per grouped event (per item
 * for events whose items are activities): the newest row, worded for all
 * of them. The other rows stay stored and unread, so the counts do not
 * change, and they show on their own once read. Loaded only while the
 * module is active.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the grouping.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_grouping_setup() {
	add_filter( 'bp_after_has_notifications_parse_args', 'buddy_extras_notification_prefs_grouping_arm' );
	add_filter( 'bp_notifications_get_where_conditions', 'buddy_extras_notification_prefs_grouping_where', 20, 2 );
	add_filter( 'buddy_extras_notification_format_data', 'buddy_extras_notification_prefs_grouping_data', 10, 2 );
}

/**
 * The grouped events that are active.
 *
 * @since 1.5.0
 *
 * @return array<string, array> Event id => its arguments.
 */
function buddy_extras_notification_prefs_grouped_events() {
	$events = array();
	foreach ( buddy_extras_notification_events() as $event => $args ) {
		if ( $args['group'] && buddy_extras_notification_event_active( $event ) ) {
			$events[ $event ] = $args;
		}
	}

	/**
	 * Filters the events collapsed into one line on the unread
	 * Notifications screen.
	 *
	 * @since 1.5.0
	 *
	 * @param array $events Event id => its arguments.
	 */
	return (array) apply_filters( 'buddy_extras_notification_prefs_grouped_events', $events );
}

/**
 * Arms the grouping for the next notifications loop when it lists one
 * member's unread notifications (the loop runs two queries: the rows and
 * their count).
 *
 * @since 1.5.0
 *
 * @param mixed $args bp_has_notifications() arguments.
 * @return mixed
 */
function buddy_extras_notification_prefs_grouping_arm( $args ) {
	$GLOBALS['buddy_extras_notification_prefs_grouping'] = 0;

	if ( is_array( $args ) && ! empty( $args['user_id'] ) && ! empty( $args['is_new'] ) && empty( $args['component_action'] ) && empty( $args['id'] ) ) {
		$GLOBALS['buddy_extras_notification_prefs_grouping'] = 2;
	}

	return $args;
}

/**
 * Leaves out all but the newest unread row of each grouped event (or of
 * each item, for activity events) from the armed loop's queries.
 *
 * @since 1.5.0
 *
 * @param mixed $conditions WHERE conditions.
 * @param mixed $args       Query arguments.
 * @return mixed
 */
function buddy_extras_notification_prefs_grouping_where( $conditions, $args ) {
	if ( empty( $GLOBALS['buddy_extras_notification_prefs_grouping'] ) || ! is_array( $conditions ) || ! is_array( $args ) || empty( $args['user_id'] ) ) {
		return $conditions;
	}

	--$GLOBALS['buddy_extras_notification_prefs_grouping'];

	global $wpdb;
	$table   = buddypress()->notifications->table_name;
	$user_id = (int) ( is_array( $args['user_id'] ) ? reset( $args['user_id'] ) : $args['user_id'] );

	foreach ( buddy_extras_notification_prefs_grouped_events() as $event ) {
		$group_by = 'activity' === $event['item_type'] ? 'GROUP BY bxn.item_id' : '';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is BuddyPress's and the GROUP BY a constant; the values are prepared.
		$conditions[] = $wpdb->prepare(
			"NOT ( component_name = %s AND component_action = %s AND is_new = 1 AND id NOT IN ( SELECT MAX(bxn.id) FROM {$table} bxn WHERE bxn.user_id = %d AND bxn.component_name = %s AND bxn.component_action = %s AND bxn.is_new = 1 {$group_by} ) )",
			$event['component'],
			$event['action'],
			$user_id,
			$event['component'],
			$event['action']
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	return $conditions;
}

/**
 * The line of a grouped event on the Notifications screen (one row, total
 * 1): gives the format every actor of the member's unread rows of the
 * event (of the item, for activity events) and their number.
 *
 * @since 1.5.0
 *
 * @param array $data See buddy_extras_notification_format().
 * @param array $args The event.
 * @return array
 */
function buddy_extras_notification_prefs_grouping_data( $data, $args ) {
	if ( empty( $args['group'] ) || 'string' !== $data['format'] || 1 !== (int) $data['total'] || empty( $data['notification_id'] ) || empty( $data['recipient_id'] ) ) {
		return $data;
	}

	$query = array(
		'user_id'          => (int) $data['recipient_id'],
		'component_name'   => $args['component'],
		'component_action' => $args['action'],
		'is_new'           => true,
		'order_by'         => 'date_notified',
		'sort_order'       => 'DESC',
	);
	if ( 'activity' === $args['item_type'] ) {
		$query['item_id'] = (int) $data['item_id'];
	}

	$rows = BP_Notifications_Notification::get( $query );
	$ids  = wp_list_pluck( (array) $rows, 'id' );
	if ( count( $ids ) < 2 || ! in_array( (int) $data['notification_id'], array_map( 'intval', $ids ), true ) ) {
		return $data;
	}

	$actors = array();
	foreach ( (array) $rows as $row ) {
		$actor = (int) $row->secondary_item_id;
		if ( $actor > 0 && ! in_array( $actor, $actors, true ) ) {
			$actors[] = $actor;
		}
	}

	$data['actors'] = $actors;
	$data['total']  = count( $ids );

	return $data;
}
