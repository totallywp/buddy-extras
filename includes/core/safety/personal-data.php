<?php
/**
 * Safety: personal data (Tools > Export / Erase Personal Data) and deleted
 * accounts.
 *
 * A member gets the warnings and suspensions about them, never the
 * moderator's name or the moderators' note. Erasing takes them out of both
 * tables, but does not end a suspension: that row, and its line in the log,
 * stay until it is over, or erasing would be the way out of one.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'communitykit_safety_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'communitykit_safety_erasers' );
add_action( 'deleted_user', 'communitykit_safety_user_deleted' );

/**
 * Adds the exporter.
 *
 * @since 1.7.0
 *
 * @param array $exporters Exporters.
 * @return array
 */
function communitykit_safety_exporters( $exporters ) {
	$exporters['communitykit-safety'] = array(
		'exporter_friendly_name' => __( 'CommunityKit Warnings and Suspensions', 'communitykit-for-buddypress' ),
		'callback'               => 'communitykit_safety_export',
	);

	return $exporters;
}

/**
 * Adds the eraser.
 *
 * @since 1.7.0
 *
 * @param array $erasers Erasers.
 * @return array
 */
function communitykit_safety_erasers( $erasers ) {
	$erasers['communitykit-safety'] = array(
		'eraser_friendly_name' => __( 'CommunityKit Warnings and Suspensions', 'communitykit-for-buddypress' ),
		'callback'             => 'communitykit_safety_erase',
	);

	return $erasers;
}

/**
 * Exports the warnings and suspensions about a member.
 *
 * @since 1.7.0
 *
 * @param string $email Email address.
 * @param int    $page  Page (all at once).
 * @return array
 */
function communitykit_safety_export( $email, $page = 1 ) {
	unset( $page );
	$user = get_user_by( 'email', $email );
	$data = array();

	foreach ( $user ? CommunityKit_Member_Actions::of_member( $user->ID ) : array() as $row ) {
		$suspension = CommunityKit_Member_Actions::SUSPENSION === $row->kind;
		$values     = array(
			__( 'What', 'communitykit-for-buddypress' )    => $suspension ? __( 'Suspension', 'communitykit-for-buddypress' ) : __( 'Warning', 'communitykit-for-buddypress' ),
			__( 'Date', 'communitykit-for-buddypress' )    => communitykit_safety_date( $row->date_created ),
			__( 'Reason', 'communitykit-for-buddypress' )  => communitykit_safety_reason_label( $row->reason ),
			__( 'Message', 'communitykit-for-buddypress' ) => $row->message,
		);
		if ( $suspension ) {
			$end = $row->date_lifted ?? $row->date_end;

			$values[ __( 'End', 'communitykit-for-buddypress' ) ] = null !== $end ? communitykit_safety_date( $end ) : __( 'No end date', 'communitykit-for-buddypress' );
		}

		$item = array();
		foreach ( $values as $name => $value ) {
			$item[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		$data[] = array(
			'group_id'    => 'communitykit-safety',
			'group_label' => __( 'Warnings and suspensions', 'communitykit-for-buddypress' ),
			'item_id'     => 'communitykit-safety-' . $row->id,
			'data'        => $item,
		);
	}

	return array(
		'data' => $data,
		'done' => true,
	);
}

/**
 * Erases a member from the warnings, the suspensions and the log.
 *
 * @since 1.7.0
 *
 * @param string $email Email address.
 * @param int    $page  Page (all at once).
 * @return array
 */
function communitykit_safety_erase( $email, $page = 1 ) {
	unset( $page );
	$user    = get_user_by( 'email', $email );
	$changed = 0;
	$keep    = array();

	if ( $user ) {
		// One that is over ends first; what still runs stays.
		communitykit_stored_suspension( $user->ID );
		$keep    = wp_list_pluck( CommunityKit_Member_Actions::running( $user->ID ), 'id' );
		$changed = communitykit_safety_forget( $user->ID, $keep );
	}

	return array(
		'items_removed'  => $changed > 0,
		'items_retained' => (bool) $keep,
		'messages'       => $keep ? array( __( 'This member is suspended. The suspension, with its reason and message, was kept, because erasing it would lift it. Erase again when it is over.', 'communitykit-for-buddypress' ) ) : array(),
		'done'           => true,
	);
}

/**
 * A deleted account: as erasing, and nothing of it stays.
 *
 * @since 1.7.0
 *
 * @param int $user_id User id.
 */
function communitykit_safety_user_deleted( $user_id ) {
	communitykit_safety_forget( (int) $user_id );
}

/**
 * Takes a member out of both tables.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int   $user_id Member.
 * @param int[] $keep    Suspensions that stay.
 * @return int Rows and lines changed.
 */
function communitykit_safety_forget( $user_id, array $keep = array() ) {
	$changed = CommunityKit_Member_Actions::erase( $user_id, $keep ) + CommunityKit_Moderation_Log::erase( $user_id, $keep );
	delete_user_meta( $user_id, COMMUNITYKIT_WARNING_META );

	return $changed;
}
