<?php
/**
 * Stored data: the reports members sent with Reporting and Moderation, a
 * module of CommunityKit Pro.
 *
 * A member gets the reports they sent. Reports about them are the moderators'
 * record. Erasing keeps a report without its reporter and note, because the
 * moderators may still need it; a deleted account takes its reports along.
 * Open reports of something that is deleted are closed: nothing is left to
 * act on.
 *
 * The table is Pro's (`{bp prefix}communitykit_reports`, schema number in the
 * option `communitykit_moderation_schema`); a site that never had the module
 * has none, and then nothing here asks the database.
 *
 * @package CommunityKit
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'communitykit_stored_reports_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'communitykit_stored_reports_erasers' );
add_action( 'deleted_user', 'communitykit_stored_reports_user_deleted' );
add_action( 'bp_activity_deleted_activities', 'communitykit_stored_reports_activities_deleted' );
add_action( 'groups_delete_group', 'communitykit_stored_reports_group_deleted' );
add_action( 'deleted_post', 'communitykit_stored_reports_post_deleted' );
add_action( 'communitykit_moderation_thing_gone', 'communitykit_stored_reports_log_gone', 10, 3 );

/**
 * The reports table, or '' on a site that has none.
 *
 * @since 3.0.0
 * @access private
 *
 * @return string
 */
function communitykit_stored_reports_table() {
	return (int) get_option( 'communitykit_moderation_schema', 0 ) >= 1 ? bp_core_get_table_prefix() . 'communitykit_reports' : '';
}

/**
 * Adds the exporter, under the name it had as Pro's.
 *
 * @since 3.0.0
 *
 * @param array $exporters Exporters.
 * @return array
 */
function communitykit_stored_reports_exporters( $exporters ) {
	$exporters['communitykit-moderation'] = array(
		'exporter_friendly_name' => __( 'CommunityKit Reports', 'communitykit-for-buddypress' ),
		'callback'               => 'communitykit_stored_reports_export',
	);

	return $exporters;
}

/**
 * Adds the eraser, under the name it had as Pro's.
 *
 * @since 3.0.0
 *
 * @param array $erasers Erasers.
 * @return array
 */
function communitykit_stored_reports_erasers( $erasers ) {
	$erasers['communitykit-moderation'] = array(
		'eraser_friendly_name' => __( 'CommunityKit Reports', 'communitykit-for-buddypress' ),
		'callback'             => 'communitykit_stored_reports_erase',
	);

	return $erasers;
}

/**
 * What was reported, in words and with its address.
 *
 * @since 3.0.0
 * @access private
 *
 * @param string $type      Type of the thing.
 * @param int    $object_id Its id.
 * @return array{label: string, link: string} `link` is '' when it is gone.
 */
function communitykit_stored_reports_thing( $type, $object_id ) {
	$thing = array(
		'label' => $type,
		'link'  => '',
	);

	switch ( $type ) {
		case 'activity':
		case 'activity_comment':
			$thing['label'] = 'activity' === $type ? __( 'Post', 'communitykit-for-buddypress' ) : __( 'Reply', 'communitykit-for-buddypress' );
			if ( bp_is_active( 'activity' ) && ! empty( ( new BP_Activity_Activity( $object_id ) )->id ) ) {
				$thing['link'] = (string) bp_activity_get_permalink( $object_id );
			}
			break;
		case 'member':
			$thing['label'] = __( 'Member', 'communitykit-for-buddypress' );
			$thing['link']  = get_userdata( $object_id ) ? (string) bp_members_get_user_url( $object_id ) : '';
			break;
		case 'group':
			$thing['label'] = __( 'Group', 'communitykit-for-buddypress' );
			$group          = bp_is_active( 'groups' ) ? groups_get_group( $object_id ) : null;
			$thing['link']  = $group && ! empty( $group->id ) ? (string) bp_get_group_url( $group ) : '';
			break;
		case 'forum_topic':
		case 'forum_reply':
			$thing['label'] = 'forum_topic' === $type ? __( 'Forum topic', 'communitykit-for-buddypress' ) : __( 'Forum reply', 'communitykit-for-buddypress' );
			$post           = get_post( $object_id );
			$thing['link']  = $post && 'trash' !== $post->post_status ? (string) get_permalink( $post ) : '';
			break;
	}

	/**
	 * Filters how a reported thing is named in the export of a member's
	 * personal data, for a type another plugin registered with Reporting and
	 * Moderation.
	 *
	 * @since 3.0.0
	 *
	 * @param array{label: string, link: string} $thing     Its name and address ('' when it is gone).
	 * @param string                             $type      Type.
	 * @param int                                $object_id Id.
	 */
	return apply_filters( 'communitykit_stored_reports_thing', $thing, $type, $object_id );
}

/**
 * Exports the reports a member sent.
 *
 * @since 3.0.0
 *
 * @param string $email Email address.
 * @param int    $page  Page, from 1; 100 reports each.
 * @return array
 */
function communitykit_stored_reports_export( $email, $page = 1 ) {
	global $wpdb;

	$user  = get_user_by( 'email', $email );
	$table = communitykit_stored_reports_table();
	$rows  = array();
	$data  = array();
	if ( $user && '' !== $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A personal data export, read once.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, object_type, object_id, reason, note, date_updated FROM %i WHERE reporter_id = %d ORDER BY id ASC LIMIT %d, 100', $table, $user->ID, ( max( 1, (int) $page ) - 1 ) * 100 ) );
	}

	foreach ( $rows as $row ) {
		$thing  = communitykit_stored_reports_thing( (string) $row->object_type, (int) $row->object_id );
		$data[] = array(
			'group_id'    => 'communitykit-reports',
			'group_label' => __( 'Reports', 'communitykit-for-buddypress' ),
			'item_id'     => 'communitykit-report-' . (int) $row->id,
			'data'        => array(
				array(
					'name'  => __( 'Reported', 'communitykit-for-buddypress' ),
					'value' => $thing['label'] . ' (' . ( '' !== $thing['link'] ? $thing['link'] : __( 'deleted', 'communitykit-for-buddypress' ) ) . ')',
				),
				array(
					'name'  => __( 'Reason', 'communitykit-for-buddypress' ),
					'value' => communitykit_safety_reason_label( (string) $row->reason ),
				),
				array(
					'name'  => __( 'Note', 'communitykit-for-buddypress' ),
					'value' => (string) $row->note,
				),
				array(
					'name'  => __( 'Date', 'communitykit-for-buddypress' ),
					'value' => communitykit_safety_date( (string) $row->date_updated ),
				),
			),
		);
	}

	return array(
		'data' => $data,
		'done' => count( $rows ) < 100,
	);
}

/**
 * Takes a member out of the reports they sent: the note goes and the reporter
 * becomes nobody (0). The report (what, why, when) stays for the moderators.
 *
 * @since 3.0.0
 *
 * @param string $email Email address.
 * @param int    $page  Page (all at once).
 * @return array
 */
function communitykit_stored_reports_erase( $email, $page = 1 ) {
	global $wpdb;

	unset( $page );
	$user    = get_user_by( 'email', $email );
	$table   = communitykit_stored_reports_table();
	$changed = 0;
	if ( $user && '' !== $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Personal data tools; nothing caches a row.
		$changed = (int) $wpdb->update(
			$table,
			array(
				'note'        => '',
				'reporter_id' => 0,
			),
			array( 'reporter_id' => $user->ID ),
			array( '%s', '%d' ),
			array( '%d' )
		);
		communitykit_stored_notifications_delete( 'moderation_reviewed', array( 'user_id' => $user->ID ) );
	}

	return array(
		'items_removed'  => $changed > 0,
		'items_retained' => $changed > 0,
		'messages'       => $changed > 0 ? array( __( 'Reports this member sent were kept for the moderators without their name or note.', 'communitykit-for-buddypress' ) ) : array(),
		'done'           => true,
	);
}

/**
 * A deleted account: the reports it sent go, and with them what the
 * moderators were told about those. Reports about the member stay.
 *
 * @since 3.0.0
 *
 * @param int $user_id User id.
 */
function communitykit_stored_reports_user_deleted( $user_id ) {
	global $wpdb;

	$table = communitykit_stored_reports_table();
	if ( '' === $table || (int) $user_id <= 0 ) {
		return;
	}
	$wpdb->delete( $table, array( 'reporter_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pro's table; its count is forgotten next.
	wp_cache_delete( 'open_count', 'communitykit_reports' );
	communitykit_stored_notifications_delete( 'moderation_report', array( 'secondary_item_id' => (int) $user_id ) );
}

/**
 * Deleted posts and replies, also those of a deleted account.
 *
 * @since 3.0.0
 *
 * @param int[] $activity_ids Activity ids.
 */
function communitykit_stored_reports_activities_deleted( $activity_ids ) {
	communitykit_stored_reports_close( array( 'activity', 'activity_comment' ), (array) $activity_ids );
}

/**
 * A deleted group.
 *
 * @since 3.0.0
 *
 * @param int $group_id Group id.
 */
function communitykit_stored_reports_group_deleted( $group_id ) {
	communitykit_stored_reports_close( array( 'group' ), array( $group_id ) );
}

/**
 * A deleted forum topic or reply (emptied from the Trash).
 *
 * @since 3.0.0
 *
 * @param int $post_id Post id.
 */
function communitykit_stored_reports_post_deleted( $post_id ) {
	communitykit_stored_reports_close( array( 'forum_topic', 'forum_reply' ), array( $post_id ) );
}

/**
 * Tells the reports that a thing is gone: its open ones are closed. For the
 * things of other plugins, which call this when they delete one (MediaKit
 * for a file); what WordPress and BuddyPress delete is seen here already.
 * Works with and without Pro, as the reports stay either way.
 *
 * @since 1.5.0
 * @since 3.0.0 Here; before, in Reporting and Moderation.
 *
 * @param string $type      Type id, as registered with `communitykit_moderation_types`.
 * @param int    $object_id Object id.
 */
function communitykit_moderation_thing_gone( $type, $object_id ) {
	communitykit_stored_reports_close( array( (string) $type ), array( (int) $object_id ) );
}

/**
 * Closes the open reports of things that are gone: resolved by nobody, with
 * the action `deleted`. The reporters are not told: no moderator looked at
 * it. Handled reports stay as the record of what happened.
 *
 * While a moderator deletes the thing from Pro's queue, the queue closes them
 * itself and says so with the global below.
 *
 * @since 3.0.0
 * @access private
 *
 * @param string[] $types      Types the ids may be of.
 * @param int[]    $object_ids Ids.
 */
function communitykit_stored_reports_close( array $types, array $object_ids ) {
	global $wpdb;

	$table = communitykit_stored_reports_table();
	if ( '' === $table || ! empty( $GLOBALS['communitykit_moderation_handling'] ) ) {
		return;
	}

	$gone = array();
	foreach ( array_chunk( array_unique( array_filter( array_map( 'intval', $object_ids ) ) ), 500 ) as $some ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pro's table, which has no API without Pro.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, object_type, object_id FROM %i WHERE status = 'open' AND object_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND object_id IN (' . implode( ',', array_fill( 0, count( $some ), '%d' ) ) . ') ORDER BY id ASC', array_merge( array( $table ), $types, $some ) ) ) as $row ) {
			$gone[ $row->object_type . ':' . (int) $row->object_id ][] = (int) $row->id;
		}
	}

	foreach ( $gone as $thing => $ids ) {
		list( $type, $object_id ) = explode( ':', $thing );
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pro's table; its count is forgotten next.
			$wpdb->update(
				$table,
				array(
					'status'         => 'resolved',
					'handled_by'     => 0,
					'handled_action' => 'deleted',
					'handled_note'   => '',
					'date_handled'   => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => $id ),
				array( '%s', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			communitykit_stored_notifications_delete( 'moderation_report', array( 'item_id' => $id ) );
		}
		wp_cache_delete( 'open_count', 'communitykit_reports' );

		/**
		 * Fires after the open reports of a thing were closed because the
		 * thing was deleted outside the queue.
		 *
		 * @since 1.7.0
		 * @since 3.0.0 Fired by CommunityKit, also without Pro.
		 *
		 * @param string $type      Type id.
		 * @param int    $object_id Object id.
		 * @param int[]  $ids       Report ids, the first one first.
		 */
		do_action( 'communitykit_moderation_thing_gone', $type, (int) $object_id, $ids );
	}
}

/**
 * Writes the closed reports of a deleted thing to the moderation log, while
 * the log is written. By a rule: who deleted it did not handle the reports.
 *
 * @since 3.0.0
 *
 * @param string $type      Type id.
 * @param int    $object_id Object id.
 * @param int[]  $ids       Report ids.
 */
function communitykit_stored_reports_log_gone( $type, $object_id, $ids ) {
	global $wpdb;

	if ( ! $ids || ! communitykit_moderation_log_enabled() ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Pro's table; written just now.
	$report = $wpdb->get_row( $wpdb->prepare( 'SELECT id, object_author, date_handled FROM %i WHERE id = %d', communitykit_stored_reports_table(), (int) reset( $ids ) ) );
	if ( ! $report ) {
		return;
	}

	communitykit_moderation_log(
		'reports_closed',
		array(
			'actor_id'    => 0,
			'user_id'     => (int) $report->object_author,
			'object_type' => $type,
			'object_id'   => $object_id,
			'related_id'  => (int) $report->id,
			// The log counts the reports of a line by this date.
			'date'        => $report->date_handled,
		)
	);
}
