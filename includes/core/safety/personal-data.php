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
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'buddy_extras_safety_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'buddy_extras_safety_erasers' );
add_action( 'deleted_user', 'buddy_extras_safety_user_deleted' );

/**
 * Adds the exporter.
 *
 * @since 1.7.0
 *
 * @param array $exporters Exporters.
 * @return array
 */
function buddy_extras_safety_exporters( $exporters ) {
	$exporters['buddy-extras-safety'] = array(
		'exporter_friendly_name' => __( 'Buddy Extras Warnings and Suspensions', 'buddy-extras' ),
		'callback'               => 'buddy_extras_safety_export',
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
function buddy_extras_safety_erasers( $erasers ) {
	$erasers['buddy-extras-safety'] = array(
		'eraser_friendly_name' => __( 'Buddy Extras Warnings and Suspensions', 'buddy-extras' ),
		'callback'             => 'buddy_extras_safety_erase',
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
function buddy_extras_safety_export( $email, $page = 1 ) {
	unset( $page );
	$user = get_user_by( 'email', $email );
	$data = array();

	foreach ( $user ? Buddy_Extras_Member_Actions::of_member( $user->ID ) : array() as $row ) {
		$suspension = Buddy_Extras_Member_Actions::SUSPENSION === $row->kind;
		$values     = array(
			__( 'What', 'buddy-extras' )    => $suspension ? __( 'Suspension', 'buddy-extras' ) : __( 'Warning', 'buddy-extras' ),
			__( 'Date', 'buddy-extras' )    => buddy_extras_safety_date( $row->date_created ),
			__( 'Reason', 'buddy-extras' )  => buddy_extras_safety_reason_label( $row->reason ),
			__( 'Message', 'buddy-extras' ) => $row->message,
		);
		if ( $suspension ) {
			$end = $row->date_lifted ?? $row->date_end;

			$values[ __( 'End', 'buddy-extras' ) ] = null !== $end ? buddy_extras_safety_date( $end ) : __( 'No end date', 'buddy-extras' );
		}

		$item = array();
		foreach ( $values as $name => $value ) {
			$item[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}
		$data[] = array(
			'group_id'    => 'buddy-extras-safety',
			'group_label' => __( 'Warnings and suspensions', 'buddy-extras' ),
			'item_id'     => 'buddy-extras-safety-' . $row->id,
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
function buddy_extras_safety_erase( $email, $page = 1 ) {
	unset( $page );
	$user    = get_user_by( 'email', $email );
	$changed = 0;
	$keep    = array();

	if ( $user ) {
		// One that is over ends first; what still runs stays.
		buddy_extras_stored_suspension( $user->ID );
		$keep    = wp_list_pluck( Buddy_Extras_Member_Actions::running( $user->ID ), 'id' );
		$changed = buddy_extras_safety_forget( $user->ID, $keep );
	}

	return array(
		'items_removed'  => $changed > 0,
		'items_retained' => (bool) $keep,
		'messages'       => $keep ? array( __( 'This member is suspended. The suspension, with its reason and message, was kept, because erasing it would lift it. Erase again when it is over.', 'buddy-extras' ) ) : array(),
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
function buddy_extras_safety_user_deleted( $user_id ) {
	buddy_extras_safety_forget( (int) $user_id );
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
function buddy_extras_safety_forget( $user_id, array $keep = array() ) {
	$changed = Buddy_Extras_Member_Actions::erase( $user_id, $keep ) + Buddy_Extras_Moderation_Log::erase( $user_id, $keep );
	delete_user_meta( $user_id, BUDDY_EXTRAS_WARNING_META );

	return $changed;
}
