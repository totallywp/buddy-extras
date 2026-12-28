<?php
/**
 * Safety: posts and replies that wait for a moderator stay closed.
 *
 * Who sees such a post is decided by the visibility layer
 * (includes/core/visibility/visibility-audience.php). This file holds what
 * must be true of it for as long as it waits, whatever is switched on or
 * installed: it goes on waiting when it is saved again, and nobody replies to
 * it, likes, saves or pins it. The marks and buttons are in waiting-front.php.
 *
 * Making posts wait, and approving or refusing them, is Posting Rules, a
 * module of CommunityKit Pro. Without Pro nothing new waits; what waits
 * already stays as it is, and its author or an administrator can delete it.
 *
 * In this plugin since 3.0.0; before, part of Posting Rules, whose function
 * names it keeps.
 *
 * @package CommunityKit
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activity meta of what waits: an array with `audience` (the level its author
 * chose; of a reply, its post's when it was written), `written` (unix time),
 * `why` (member, new, role, everyone or keywords), `hidden` (whether it was
 * hidden from site-wide streams anyway), `edited` (unix time, 0 = never) and
 * `poll` (whether its poll closes a time after the post appears).
 */
const COMMUNITYKIT_WAITING_META = 'communitykit_waiting';

/**
 * Activity meta of what a moderator refused: an array with `reason`,
 * `message`, `by` and `time`. The row goes on waiting.
 */
const COMMUNITYKIT_REFUSED_META = 'communitykit_refused';

/**
 * Hooks what cannot be done to what waits, on a site where something can
 * wait or may be waiting. Right before the modules load (bp_include 10).
 *
 * @since 3.0.0
 * @access private
 */
function communitykit_waiting_setup() {
	if ( ! bp_is_active( 'activity' ) || ! communitykit_activity_audience_enforced() ) {
		return;
	}

	// After every refusal, the mentions (10) and the audience (90).
	add_action( 'bp_activity_before_save', 'communitykit_approval_before_save_existing', 92 );
	// Before anything else looks at the row (the audience writes at 1).
	add_action( 'bp_activity_after_save', 'communitykit_approval_after_save_existing', 0 );

	add_action( 'bp_activity_before_save', 'communitykit_approval_refuse_reply', 1 );
	add_filter( 'bp_rest_activity_create_item_permissions_check', 'communitykit_approval_rest_create', 30, 2 );
	add_filter( 'bp_rest_activity_update_item_permissions_check', 'communitykit_approval_rest_update', 30, 2 );
	add_filter( 'bp_rest_activity_update_favorite_permissions_check', 'communitykit_approval_rest_favorite', 30, 2 );
	// After BuddyPress's own filter at 10, which drops the answer it was given.
	add_filter( 'update_user_metadata', 'communitykit_approval_refuse_favorite', 99, 4 );
	add_filter( 'update_activity_metadata', 'communitykit_approval_refuse_favorite_count', 10, 3 );
	add_filter( 'communitykit_content_relation_allowed', 'communitykit_approval_refuse_relation', 20, 7 );
	add_filter( 'communitykit_bookmarks_can_save', 'communitykit_approval_can_mark', 20, 2 );
	add_filter( 'communitykit_pinned_posts_can_pin', 'communitykit_approval_can_mark', 20, 2 );
	add_filter( 'communitykit_edit_activity_user_can', 'communitykit_approval_can_edit', 20, 3 );

	communitykit_waiting_front_setup();
}
add_action( 'bp_include', 'communitykit_waiting_setup', 9 );

/*
 * ---------------------------------------------------------------------------
 * What is kept about something that waits
 * ---------------------------------------------------------------------------
 */

/**
 * What is kept about a post or reply that waits (COMMUNITYKIT_WAITING_META).
 * Without it (the row was made to wait by other code) the audience is only
 * its author: the safe answer.
 *
 * @since 1.7.0
 *
 * @param int $activity_id Post or reply.
 * @return array{audience: string, written: int, why: string, hidden: bool, edited: int, poll: bool}
 */
function communitykit_waiting_details( $activity_id ) {
	$stored = bp_activity_get_meta( (int) $activity_id, COMMUNITYKIT_WAITING_META, true );
	$stored = is_array( $stored ) ? $stored : array();

	return array(
		'audience' => communitykit_visibility_sanitize( $stored['audience'] ?? 'onlyme', 'activity' ),
		'written'  => (int) ( $stored['written'] ?? 0 ),
		'why'      => (string) ( $stored['why'] ?? '' ),
		'hidden'   => ! empty( $stored['hidden'] ),
		'edited'   => (int) ( $stored['edited'] ?? 0 ),
		'poll'     => ! empty( $stored['poll'] ),
	);
}

/**
 * The audience a post that waits gets when it is approved.
 *
 * @since 1.7.0
 *
 * @param int $activity_id Post.
 * @return string Level.
 */
function communitykit_waiting_audience( $activity_id ) {
	return communitykit_waiting_details( $activity_id )['audience'];
}

/**
 * Keeps another audience for a post that waits: the author's change of who
 * can see it. The post goes on waiting.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int    $activity_id Post.
 * @param string $level       Level, checked by the caller.
 */
function communitykit_waiting_set_audience( $activity_id, $level ) {
	communitykit_waiting_update( $activity_id, array( 'audience' => communitykit_visibility_sanitize( $level, 'activity' ) ) );
}

/**
 * Changes what is kept about something that waits.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int                  $activity_id Post or reply.
 * @param array<string, mixed> $changes     Key => value.
 */
function communitykit_waiting_update( $activity_id, $changes ) {
	bp_activity_update_meta( (int) $activity_id, COMMUNITYKIT_WAITING_META, array_merge( communitykit_waiting_details( $activity_id ), $changes ) );
}

/**
 * What a moderator wrote when refusing a post or reply; null when it was not
 * refused.
 *
 * @since 1.7.0
 *
 * @param int $activity_id Post or reply.
 * @return array{reason: string, message: string, by: int, time: int}|null `reason` is a key of communitykit_moderation_reasons().
 */
function communitykit_refused_details( $activity_id ) {
	$stored = bp_activity_get_meta( (int) $activity_id, COMMUNITYKIT_REFUSED_META, true );
	if ( ! is_array( $stored ) ) {
		return null;
	}

	return array(
		'reason'  => (string) ( $stored['reason'] ?? '' ),
		'message' => (string) ( $stored['message'] ?? '' ),
		'by'      => (int) ( $stored['by'] ?? 0 ),
		'time'    => (int) ( $stored['time'] ?? 0 ),
	);
}

/**
 * What was decided before BuddyPress writes a row, for after it.
 *
 * @since 1.7.0
 * @access private
 *
 * @param object                          $activity The object that is saved.
 * @param array<string, mixed>|null|false $set      New value, null to forget; false to read.
 * @return array<string, mixed>|null
 */
function communitykit_approval_pending( $activity, $set = false ) {
	static $pending = array();

	// The object is kept with it, so its key is never another object's.
	$key = spl_object_hash( $activity );
	if ( null === $set ) {
		unset( $pending[ $key ] );
	} elseif ( false !== $set ) {
		$pending[ $key ] = array_merge( $set, array( 'object' => $activity ) );
	}

	return $pending[ $key ] ?? null;
}

/**
 * Closes the object that is saved: hidden, and nobody it mentions is told.
 *
 * @since 1.7.0
 * @access private
 *
 * @param BP_Activity_Activity $activity About to be saved.
 */
function communitykit_approval_close( $activity ) {
	$activity->hide_sitewide = 1;
	unset( buddypress()->activity->mentioned_users );
	if ( property_exists( 'BP_Activity_Activity', 'privacy' ) ) {
		// A later BuddyPress that keeps the level itself (#9327) writes the object's.
		$activity->privacy = CommunityKit_Activity_Audience_Column::WAITING; // @phpstan-ignore property.notFound (a later BuddyPress)
	}
}

/*
 * ---------------------------------------------------------------------------
 * Saved again
 * ---------------------------------------------------------------------------
 */

/**
 * Something that waits is saved again (an edit, the REST API with its
 * `hidden`, other code): it stays as closed as it was. Moved to another
 * place, it keeps no audience that meant the old one.
 *
 * @since 1.7.0
 *
 * @param BP_Activity_Activity $activity About to be saved.
 */
function communitykit_approval_before_save_existing( $activity ) {
	if ( empty( $activity->id ) ) {
		return;
	}
	communitykit_approval_pending( $activity, null );
	if ( empty( $activity->component ) || empty( $activity->type ) || $activity->errors->has_errors() ) {
		return;
	}
	$row = CommunityKit_Activity_Audience_Column::row( (int) $activity->id );
	if ( ! $row || ! CommunityKit_Activity_Audience_Column::is_waiting( $row ) ) {
		return;
	}

	communitykit_audience_pending( $activity, null );
	communitykit_approval_close( $activity );

	$pending = array(
		'new'    => false,
		'edited' => (string) $row->content !== (string) $activity->content,
	);
	$moved   = $row->component !== $activity->component || ( 'groups' === $row->component && (int) $row->item_id !== (int) $activity->item_id );
	if ( $moved && 'activity_comment' !== $row->type && ( 'grouponly' === communitykit_waiting_audience( (int) $row->id ) || communitykit_activity_audience_in_closed_group( $row ) ) ) {
		// As communitykit_audience_before_save_existing() has it for a post that is visible.
		$pending['audience'] = 'onlyme';
	}
	communitykit_approval_pending( $activity, $pending );
}

/**
 * It is saved: notes what changed.
 *
 * @since 3.0.0
 *
 * @param BP_Activity_Activity $activity Saved activity.
 */
function communitykit_approval_after_save_existing( $activity ) {
	$pending = communitykit_approval_pending( $activity );
	if ( null === $pending || $pending['new'] || empty( $activity->id ) ) {
		return;
	}
	communitykit_approval_pending( $activity, null );

	$changes = isset( $pending['audience'] ) ? array( 'audience' => $pending['audience'] ) : array();
	if ( $pending['edited'] ) {
		$changes['edited'] = time();
	}
	if ( $changes ) {
		communitykit_waiting_update( (int) $activity->id, $changes );
	}
}

/*
 * ---------------------------------------------------------------------------
 * What cannot be done to what waits
 * ---------------------------------------------------------------------------
 */

/**
 * No replies to a post or reply that waits, whoever writes them.
 *
 * @since 1.7.0
 *
 * @param BP_Activity_Activity $activity About to be saved.
 */
function communitykit_approval_refuse_reply( $activity ) {
	if ( 'activity_comment' !== $activity->type || ! empty( $activity->id ) ) {
		return;
	}
	$error = communitykit_approval_reply_refusal( (int) $activity->user_id, (int) $activity->item_id, (int) $activity->secondary_item_id );
	if ( $error ) {
		communitykit_approval_stop_save( $activity, $error );
	}
}

/**
 * Stops BuddyPress's save() of an activity, with a sentence for who wrote it.
 *
 * @since 3.0.0
 * @access private
 *
 * @param BP_Activity_Activity $activity About to be saved.
 * @param WP_Error             $error    Why.
 */
function communitykit_approval_stop_save( $activity, $error ) {
	if ( 'wp_error' === $activity->error_type ) {
		$activity->errors->add( $error->get_error_code(), $error->get_error_message() );
		return;
	}
	if ( 'activity_comment' === $activity->type ) {
		// The packs read the reason of a refused reply here.
		$GLOBALS['bp']->activity->errors['new_comment'] = $error;
	}
	// The way to stop BuddyPress's save() without an error object.
	$activity->component = '';
}

/**
 * Why nobody can reply here: the post or the reply that is answered waits.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $user_id   Who replies.
 * @param int $post_id   Post.
 * @param int $parent_id Reply that is answered, or the post.
 * @return WP_Error|null Null when nothing waits.
 */
function communitykit_approval_reply_refusal( $user_id, $post_id, $parent_id ) {
	foreach ( array_unique( array_filter( array( $post_id, $parent_id ) ) ) as $id ) {
		if ( communitykit_activity_is_waiting( $id ) ) {
			$sentence = communitykit_activity_waiting_refusal( $id, $user_id );

			// Who may not see it gets the words BuddyPress uses for something
			// that does not exist: anything else would give it away.
			return '' !== $sentence ? new WP_Error( 'communitykit_waiting', $sentence ) : new WP_Error( 'missing_activity', __( 'The item you were replying to no longer exists.', 'communitykit-for-buddypress' ) );
		}
	}

	return null;
}

/**
 * The REST API: no reply to what waits.
 *
 * @since 1.7.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_approval_rest_create( $retval, $request ) {
	if ( true !== $retval || 'activity_comment' !== $request->get_param( 'type' ) ) {
		return $retval;
	}
	$error = communitykit_approval_reply_refusal( get_current_user_id(), (int) $request->get_param( 'primary_item_id' ), (int) $request->get_param( 'secondary_item_id' ) );

	// Who may not see it gets BuddyPress's answer when it is not saved.
	return $error && 'missing_activity' !== $error->get_error_code() ? communitykit_approval_rest_refusal( $error->get_error_message() ) : $retval;
}

/**
 * A refusal for the REST API.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $sentence Plain text.
 * @return WP_Error
 */
function communitykit_approval_rest_refusal( $sentence ) {
	return new WP_Error( 'communitykit_waiting', $sentence, array( 'status' => 403 ) );
}

/**
 * Whether a member may edit a post or reply, as far as waiting goes, and why
 * not. What waits is edited by its author only, and not any more once it was
 * refused.
 *
 * @since 1.7.0
 * @access private
 *
 * @param object $activity Post or reply (its id, type and user_id count).
 * @param int    $user_id  Who edits.
 * @return string The sentence, '' when they may.
 */
function communitykit_approval_edit_refusal( $activity, $user_id ) {
	if ( communitykit_activity_is_waiting( $activity ) ) {
		if ( (int) $activity->user_id !== (int) $user_id ) {
			return __( 'This post is waiting for approval.', 'communitykit-for-buddypress' );
		}
		if ( null !== communitykit_refused_details( (int) $activity->id ) ) {
			return __( 'This post was not approved. You can only delete it.', 'communitykit-for-buddypress' );
		}

		return '';
	}

	/**
	 * Filters why a member cannot edit a post or reply that does not wait:
	 * Posting Rules refuses it to a member whose posts need approval.
	 *
	 * @since 3.0.0
	 *
	 * @param string $sentence Plain text, '' = they may.
	 * @param object $activity Post or reply (its id, type and user_id count).
	 * @param int    $user_id  Who edits.
	 */
	return (string) apply_filters( 'communitykit_approval_edit_refusal', '', $activity, (int) $user_id );
}

/**
 * Edit Activity: its button and its save both ask this.
 *
 * @since 1.7.0
 *
 * @param bool   $can      Whether they may.
 * @param mixed  $activity Post or reply (other code may pass anything).
 * @param int    $user_id  Member.
 * @return bool
 */
function communitykit_approval_can_edit( $can, $activity, $user_id ) {
	return $can && is_object( $activity ) && '' === communitykit_approval_edit_refusal( $activity, (int) $user_id );
}

/**
 * The same for an update through BuddyPress's REST API.
 *
 * @since 1.7.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_approval_rest_update( $retval, $request ) {
	if ( true !== $retval ) {
		return $retval;
	}
	$row = CommunityKit_Activity_Audience_Column::row( (int) $request->get_param( 'id' ) );
	if ( ! $row ) {
		return $retval;
	}
	$sentence = communitykit_approval_edit_refusal( $row, get_current_user_id() );

	return '' !== $sentence ? communitykit_approval_rest_refusal( $sentence ) : $retval;
}

/**
 * No like through the REST API, with the sentence.
 *
 * @since 1.7.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_approval_rest_favorite( $retval, $request ) {
	$sentence = true === $retval ? communitykit_activity_waiting_refusal( (int) $request->get_param( 'id' ) ) : '';

	return '' !== $sentence ? communitykit_approval_rest_refusal( $sentence ) : $retval;
}

/**
 * No like on what waits, whatever code adds it: the member's list does not
 * take it.
 *
 * @since 1.7.0
 *
 * @param mixed  $check    Null to go on.
 * @param int    $user_id  Member.
 * @param string $meta_key Key.
 * @param mixed  $value    New list.
 * @return mixed False to refuse.
 */
function communitykit_approval_refuse_favorite( $check, $user_id, $meta_key, $value ) {
	if ( null !== $check || false === strpos( (string) $meta_key, 'bp_favorite_activities' ) || ! is_array( $value ) ) {
		return $check;
	}

	$new = array_diff( array_map( 'intval', $value ), array_map( 'intval', array_filter( (array) get_user_meta( $user_id, $meta_key, true ), 'is_scalar' ) ) );
	foreach ( $new as $activity_id ) {
		if ( communitykit_activity_is_waiting( $activity_id ) ) {
			communitykit_approval_refused_favorite( $activity_id );
			return false;
		}
	}

	return $check;
}

/**
 * The post whose like was just refused: BuddyPress raises its count right
 * after, whatever came of the list.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $set The new answer.
 * @return int The answer before, 0 for none.
 */
function communitykit_approval_refused_favorite( $set ) {
	static $refused = 0;

	$was     = $refused;
	$refused = $set;

	return $was;
}

/**
 * The second half of a refused like: the count stays.
 *
 * @since 1.7.0
 *
 * @param mixed  $check       Null to go on.
 * @param int    $activity_id Post.
 * @param string $meta_key    Key.
 * @return mixed False to refuse.
 */
function communitykit_approval_refuse_favorite_count( $check, $activity_id, $meta_key ) {
	return 'favorite_count' === $meta_key && communitykit_approval_refused_favorite( 0 ) === (int) $activity_id ? false : $check;
}

/**
 * The plugin's own relations: no reaction, saved post, pin or vote on what
 * waits. Taking one away passes.
 *
 * @since 1.7.0
 *
 * @param bool        $allowed     Whether it is allowed.
 * @param int         $user_id     Member.
 * @param string      $object_type Object type.
 * @param int         $object_id   Object.
 * @param string      $type        Type.
 * @param string|null $value       Value.
 * @param string      $action      set or remove.
 * @return bool
 */
function communitykit_approval_refuse_relation( $allowed, $user_id, $object_type, $object_id, $type, $value, $action ) {
	unset( $user_id, $type, $value );

	return $allowed && ( 'remove' === $action || ! in_array( $object_type, array( 'activity', 'activity_comment' ), true ) || ! communitykit_activity_is_waiting( (int) $object_id ) );
}

/**
 * No saving and no pinning of what waits.
 *
 * @since 1.7.0
 *
 * @param bool        $can      Whether they may.
 * @param object|null $activity Post.
 * @return bool
 */
function communitykit_approval_can_mark( $can, $activity ) {
	return $can && ! ( is_object( $activity ) && communitykit_activity_is_waiting( $activity ) );
}
