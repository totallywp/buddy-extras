<?php
/**
 * Relations: personal data export and erasure (Tools > Export Personal Data
 * and Tools > Erase Personal Data).
 *
 * Exporters (paginated, 100 rows a page), grouped by type:
 *
 * - "Member relations" (buddy-extras-member-relations): the relations the
 *   member made to other members (whom they follow, block, mute) with the
 *   date. Relations others made to them are not exported: they are the
 *   other member's data (a block must not be revealed to the blocked).
 * - "Likes, reactions and other relations to posts"
 *   (buddy-extras-content-relations): the member's rows on posts and
 *   comments: the item and its address, the value (a reaction), the date.
 *
 * Eraser "Relations" (buddy-extras-relations): removes the member's rows in
 * both tables and the member relations of others to them. Likes are
 * BuddyPress favorites mirrored here: the eraser removes the favorites
 * through BuddyPress (bp_activity_remove_user_favorite(), so the counts
 * stay right and the mirror follows), 100 per request, then the rows.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'buddy_extras_relations_register_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'buddy_extras_relations_register_erasers' );

/**
 * Rows per exporter page, or favorites removed per eraser request.
 *
 * @since 1.5.0
 *
 * @return int
 */
function buddy_extras_relations_personal_data_per_page() {
	/**
	 * Filters how many rows one exporter page has, and how many likes one
	 * eraser request removes (100).
	 *
	 * @since 1.5.0
	 *
	 * @param int $per_page Rows.
	 */
	return max( 1, (int) apply_filters( 'buddy_extras_relations_personal_data_per_page', 100 ) );
}

/**
 * Registers the exporters.
 *
 * @since 1.5.0
 *
 * @param array<string, array<string, mixed>> $exporters Exporters.
 * @return array<string, array<string, mixed>>
 */
function buddy_extras_relations_register_exporters( $exporters ) {
	$exporters['buddy-extras-member-relations']  = array(
		'exporter_friendly_name' => __( 'Member relations', 'buddy-extras' ),
		'callback'               => 'buddy_extras_relations_export_member',
	);
	$exporters['buddy-extras-content-relations'] = array(
		'exporter_friendly_name' => __( 'Likes, reactions and other relations to posts', 'buddy-extras' ),
		'callback'               => 'buddy_extras_relations_export_content',
	);

	return $exporters;
}

/**
 * Registers the eraser.
 *
 * @since 1.5.0
 *
 * @param array<string, array<string, mixed>> $erasers Erasers.
 * @return array<string, array<string, mixed>>
 */
function buddy_extras_relations_register_erasers( $erasers ) {
	$erasers['buddy-extras-relations'] = array(
		'eraser_friendly_name' => __( 'Relations', 'buddy-extras' ),
		'callback'             => 'buddy_extras_relations_erase_personal_data',
	);

	return $erasers;
}

/**
 * A date of the relation tables (GMT) in the site's format and time zone.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $date_gmt MySQL date, GMT.
 * @return string
 */
function buddy_extras_relations_personal_data_date( $date_gmt ) {
	return get_date_from_gmt( (string) $date_gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
}

/**
 * Exports the member's member relations.
 *
 * @since 1.5.0
 *
 * @param string $email_address Email address.
 * @param int    $page          Page, from 1.
 * @return array{data: array<int, array<string, mixed>>, done: bool}
 */
function buddy_extras_relations_export_member( $email_address, $page = 1 ) {
	global $wpdb;

	$user     = get_user_by( 'email', (string) $email_address );
	$per_page = buddy_extras_relations_personal_data_per_page();
	if ( ! $user instanceof WP_User || ! Buddy_Extras_Relations_Schema::ready() ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A personal data export, read once.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, target_id, type, date_recorded FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d, %d', Buddy_Extras_Relations_Schema::member_table(), (int) $user->ID, ( max( 1, (int) $page ) - 1 ) * $per_page, $per_page ) );
	$data = array();
	foreach ( (array) $rows as $row ) {
		$target = get_userdata( (int) $row->target_id );
		$data[] = array(
			'group_id'    => 'buddy-extras-relations-member-' . $row->type,
			'group_label' => Buddy_Extras_Relations::type_label( 'member', (string) $row->type ),
			'item_id'     => 'buddy-extras-member-relation-' . (int) $row->id,
			'data'        => array(
				array(
					'name'  => __( 'Member', 'buddy-extras' ),
					'value' => $target ? $target->display_name : '#' . (int) $row->target_id,
				),
				array(
					'name'  => __( 'Since', 'buddy-extras' ),
					'value' => buddy_extras_relations_personal_data_date( $row->date_recorded ),
				),
			),
		);
	}

	return array(
		'data' => $data,
		'done' => count( (array) $rows ) < $per_page,
	);
}

/**
 * Exports the member's content relations.
 *
 * @since 1.5.0
 *
 * @param string $email_address Email address.
 * @param int    $page          Page, from 1.
 * @return array{data: array<int, array<string, mixed>>, done: bool}
 */
function buddy_extras_relations_export_content( $email_address, $page = 1 ) {
	global $wpdb;

	$user     = get_user_by( 'email', (string) $email_address );
	$per_page = buddy_extras_relations_personal_data_per_page();
	if ( ! $user instanceof WP_User || ! Buddy_Extras_Relations_Schema::ready() ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A personal data export, read once.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, object_type, object_id, type, value, date_recorded FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d, %d', Buddy_Extras_Relations_Schema::content_table(), (int) $user->ID, ( max( 1, (int) $page ) - 1 ) * $per_page, $per_page ) );
	$data = array();
	foreach ( (array) $rows as $row ) {
		$item = array(
			array(
				'name'  => __( 'Item', 'buddy-extras' ),
				'value' => buddy_extras_relations_personal_data_object( (string) $row->object_type, (int) $row->object_id ),
			),
		);
		if ( '' !== (string) $row->value ) {
			$item[] = array(
				'name'  => __( 'Value', 'buddy-extras' ),
				'value' => (string) $row->value,
			);
		}
		$item[] = array(
			'name'  => __( 'Date', 'buddy-extras' ),
			'value' => buddy_extras_relations_personal_data_date( $row->date_recorded ),
		);

		/**
		 * Filters one relation to a post in the export of a member's personal
		 * data.
		 *
		 * @since 3.0.0
		 *
		 * @param array<string, mixed> $item Item: group_id, group_label, item_id, data.
		 * @param object               $row  Its row: id, object_type, object_id, type, value, date_recorded.
		 */
		$data[] = apply_filters(
			'buddy_extras_relations_export_item',
			array(
				'group_id'    => 'buddy-extras-relations-content-' . $row->type,
				'group_label' => Buddy_Extras_Relations::type_label( 'content', (string) $row->type ),
				'item_id'     => 'buddy-extras-content-relation-' . (int) $row->id,
				'data'        => $item,
			),
			$row
		);
	}

	return array(
		'data' => $data,
		'done' => count( (array) $rows ) < $per_page,
	);
}

/**
 * What an object is, for the export: an activity item's address, or the
 * object type and id.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $object_type Object type.
 * @param int    $object_id   Object id.
 * @return string
 */
function buddy_extras_relations_personal_data_object( $object_type, $object_id ) {
	if ( in_array( $object_type, array( 'activity', 'activity_comment' ), true ) && function_exists( 'bp_activity_get_permalink' ) && function_exists( 'bp_is_active' ) && bp_is_active( 'activity' ) ) {
		$url = bp_activity_get_permalink( $object_id );
		if ( $url ) {
			return esc_url( $url );
		}
	}

	return $object_type . ' #' . $object_id;
}

/**
 * Erases the member's relations (see the file header).
 *
 * @since 1.5.0
 *
 * @param string $email_address Email address.
 * @param int    $page          Page (not used: each request starts again from what is left).
 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
 */
function buddy_extras_relations_erase_personal_data( $email_address, $page = 1 ) {
	unset( $page );

	$result = array(
		'items_removed'  => false,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
	$user   = get_user_by( 'email', (string) $email_address );
	if ( ! $user instanceof WP_User ) {
		return $result;
	}
	$user_id = (int) $user->ID;

	// Likes: BuddyPress's favorites go first, so its counts stay right.
	if ( function_exists( 'bp_activity_get_user_favorites' ) && function_exists( 'bp_activity_remove_user_favorite' ) ) {
		$favorites = array_values( array_diff( wp_parse_id_list( bp_activity_get_user_favorites( $user_id ) ), array( 0 ) ) );
		$batch     = array_slice( $favorites, 0, buddy_extras_relations_personal_data_per_page() );
		$removed   = 0;
		foreach ( $batch as $activity_id ) {
			if ( bp_activity_remove_user_favorite( $activity_id, $user_id ) ) {
				++$removed;
			}
		}
		if ( $removed > 0 ) {
			$result['items_removed'] = true;
		}
		if ( count( $favorites ) > count( $batch ) && $removed > 0 ) {
			$result['done'] = false;
			return $result;
		}
		// Favorites of deleted items BuddyPress cannot remove one by one.
		if ( count( $favorites ) > $removed ) {
			bp_update_user_meta( $user_id, 'bp_favorite_activities', array() );
		}
	}

	if ( Buddy_Extras_Relations::delete_member_rows( $user_id ) > 0 ) {
		$result['items_removed'] = true;
	}

	return $result;
}
