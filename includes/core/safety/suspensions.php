<?php
/**
 * Safety: suspensions.
 *
 * Suspending a member is CommunityKit Pro's (communitykit_suspend_member());
 * a suspension holds, ends and can be lifted here, also without Pro.
 *
 * A suspended member can read but not take part. What they may not do is not
 * refused here: the gate does that, and asks communitykit_is_suspended().
 *
 * The state of now is one user meta, `communitykit_suspended`
 * (array( 'id' => row id, 'until' => unix time, 0 = no end )), so asking
 * costs no query for the member who is logged in. The table is the record.
 *
 * A suspension ends by itself. Nothing scheduled does it: the first time
 * anybody asks about a member whose time is over, the meta goes, and the log
 * gets "Suspension ended" with the date it ended.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User meta with the suspension that runs.
 */
const COMMUNITYKIT_SUSPENDED_META = 'communitykit_suspended';

/**
 * Whether a member is suspended now. No query when their user meta is
 * loaded. Never an administrator or a moderator, also when they were
 * suspended before they became one.
 *
 * @since 1.7.0
 *
 * @param int|null $user_id Member; null = the current user.
 * @return bool
 */
function communitykit_is_suspended( $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;

	return null !== communitykit_stored_suspension( $user_id ) && ! communitykit_member_is_moderator( $user_id );
}

/**
 * The suspension a member has now: its row, with `until` as a unix time (0 =
 * no end). Null when they are not suspended, without a query; the row is
 * read (once per request) only for a member who is.
 *
 * @since 1.7.0
 *
 * @param int|null $user_id Member; null = the current user.
 * @return array|null id, user_id, kind, reason, message, note, object_type, object_id, created_by, date_created, date_end, date_lifted, lifted_by, date_seen, until.
 */
function communitykit_get_suspension( $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;

	return communitykit_is_suspended( $user_id ) ? communitykit_suspension_row( $user_id ) : null;
}

/**
 * The row of the suspension in a member's user meta, whoever they are now
 * (a moderator too). When the row is gone the suspension still holds: the
 * array then has the dates and empty texts.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $user_id Member.
 * @return array|null
 */
function communitykit_suspension_row( $user_id ) {
	$stored = communitykit_stored_suspension( $user_id );
	if ( null === $stored ) {
		return null;
	}

	$row = CommunityKit_Member_Actions::get( $stored['id'] );

	return array_merge(
		array(
			'user_id'      => (int) $user_id,
			'kind'         => CommunityKit_Member_Actions::SUSPENSION,
			'reason'       => '',
			'message'      => '',
			'note'         => '',
			'object_type'  => '',
			'object_id'    => 0,
			'created_by'   => 0,
			'date_created' => null,
			'date_end'     => $stored['until'] > 0 ? gmdate( 'Y-m-d H:i:s', $stored['until'] ) : null,
			'date_lifted'  => null,
			'lifted_by'    => 0,
			'date_seen'    => null,
		),
		null !== $row ? get_object_vars( $row ) : array(),
		$stored
	);
}

/**
 * The suspension in a member's user meta; null when there is none or its
 * time is over, and then this is where it ends.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $user_id Member.
 * @return array{id: int, until: int}|null
 */
function communitykit_stored_suspension( $user_id ) {
	$user_id = (int) $user_id;
	$stored  = $user_id > 0 ? get_user_meta( $user_id, COMMUNITYKIT_SUSPENDED_META, true ) : '';
	if ( ! is_array( $stored ) || ! isset( $stored['id'], $stored['until'] ) ) {
		return null;
	}

	$until = (int) $stored['until'];
	if ( 0 === $until || $until > time() ) {
		return array(
			'id'    => (int) $stored['id'],
			'until' => $until,
		);
	}

	// Two requests can meet it at the same moment. The database decides who
	// was first: WordPress deletes exactly this value, and answers false when
	// no row was left to delete. Only the first one logs and tells.
	if ( delete_user_meta( $user_id, COMMUNITYKIT_SUSPENDED_META, $stored ) ) {
		communitykit_moderation_log(
			'suspension_ended',
			array(
				'actor_id'   => 0,
				'user_id'    => $user_id,
				'related_id' => (int) $stored['id'],
				'date'       => $until,
			)
		);

		/**
		 * Fires once when a suspension ended by itself, at the first request
		 * that asks about the member after its end (so maybe much later).
		 *
		 * @since 1.7.0
		 *
		 * @param int $user_id   Member.
		 * @param int $action_id Row of the suspension (CommunityKit_Member_Actions::get()).
		 * @param int $ended     When it ended, unix time.
		 */
		do_action( 'communitykit_suspension_ended', $user_id, (int) $stored['id'], $until );
	} else {
		// This request still had the old copy.
		wp_cache_delete( $user_id, 'user_meta' );
	}

	return null;
}

/**
 * Makes the user meta say what the table says: the member's newest running
 * suspension, or none. Older ones that still run are lifted, so there is
 * never more than one, also when two moderators suspend at the same moment.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $user_id Member.
 * @param int $by      Who acts, 0 = a rule.
 */
function communitykit_sync_suspension( $user_id, $by ) {
	$running = CommunityKit_Member_Actions::running( $user_id, 1 );
	if ( ! $running ) {
		delete_user_meta( $user_id, COMMUNITYKIT_SUSPENDED_META );
		return;
	}

	update_user_meta(
		$user_id,
		COMMUNITYKIT_SUSPENDED_META,
		array(
			'id'    => $running[0]->id,
			'until' => null !== $running[0]->date_end ? (int) strtotime( $running[0]->date_end . ' UTC' ) : 0,
		)
	);
	CommunityKit_Member_Actions::lift( $user_id, $by, $running[0]->id );
}

/**
 * Lifts a member's suspension. An administrator can do it whatever is
 * switched off, also without CommunityKit Pro; a moderator while they could
 * also suspend.
 *
 * @since 1.7.0
 *
 * @param int      $user_id Member.
 * @param int|null $by      Who lifts it; null = the current user, 0 = a rule.
 * @return true|WP_Error
 */
function communitykit_lift_suspension( $user_id, $by = null ) {
	$user_id = (int) $user_id;
	$allowed = communitykit_moderation_can_act_on( $user_id, $by, 'lift' );
	if ( is_wp_error( $allowed ) ) {
		return $allowed;
	}
	$by = null === $by ? get_current_user_id() : (int) $by;

	// Its own meta first: one that is over ends here, and is not lifted.
	$stored = communitykit_stored_suspension( $user_id );
	$rows   = CommunityKit_Member_Actions::running( $user_id, 1 );
	$id     = $rows ? $rows[0]->id : (int) ( $stored['id'] ?? 0 );
	$lifted = $rows ? CommunityKit_Member_Actions::lift( $user_id, $by ) > 0 : null !== $stored;
	communitykit_sync_suspension( $user_id, $by );

	if ( ! $lifted ) {
		return new WP_Error( 'communitykit_act_not_suspended', __( 'This member is not suspended.', 'communitykit-for-buddypress' ) );
	}

	communitykit_moderation_log(
		'suspension_lifted',
		array(
			'actor_id'   => $by,
			'user_id'    => $user_id,
			'related_id' => $id,
		)
	);

	/**
	 * Fires after a suspension was lifted (not when a new one replaced it,
	 * and not when it ended by itself).
	 *
	 * @since 1.7.0
	 *
	 * @param int $user_id   Member.
	 * @param int $action_id Row of the suspension.
	 * @param int $by        Who lifted it, 0 = a rule.
	 */
	do_action( 'communitykit_suspension_lifted', $user_id, $id, $by );

	return true;
}
