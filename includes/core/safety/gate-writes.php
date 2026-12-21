<?php
/**
 * Safety: the second line. The gate (gate.php) refuses requests; this file
 * refuses inside the functions that write, for code that calls BuddyPress,
 * bbPress or WordPress directly for the member who is logged in.
 *
 * It only looks at that member, writing for themselves
 * (buddy_extras_gate_stops()). WP-CLI, cron, imports and a moderator who
 * works on a suspended member's content have another current member, or
 * none, and are not refused. Taking away is never refused here: an account
 * that is deleted takes its likes, friendships and groups along.
 *
 * Where a write function has no way to refuse (a friend request, accepting
 * one), the row is taken back at once, before anybody is told, as Block and
 * Mute does.
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// BuddyPress: posts, replies, edits, shares; messages; groups; friends.
add_action( 'bp_activity_before_save', 'buddy_extras_gate_activity_save', 1 );
// After BuddyPress's own filter at 10, which drops the answer it was given.
add_filter( 'update_user_metadata', 'buddy_extras_gate_favorite', 99, 4 );
add_filter( 'update_activity_metadata', 'buddy_extras_gate_favorite_count', 10, 3 );
add_action( 'messages_message_before_save', 'buddy_extras_gate_message_save', 1 );
add_action( 'groups_group_before_save', 'buddy_extras_gate_group_save', 1 );
add_action( 'groups_member_before_save', 'buddy_extras_gate_group_member_save', 1 );
add_filter( 'bp_after_add_invitation_parse_args', 'buddy_extras_gate_invitation' );
add_filter( 'bp_after_add_request_parse_args', 'buddy_extras_gate_membership_request' );
add_action( 'friends_friendship_requested', 'buddy_extras_gate_friend_requested', 1, 2 );
add_action( 'friends_friendship_accepted', 'buddy_extras_gate_friend_accepted', 1, 3 );
// The profile: fields, pictures, and the name and texts of the account.
add_action( 'xprofile_data_before_save', 'buddy_extras_gate_profile_field', 1 );
add_filter( 'bp_attachments_current_user_can', 'buddy_extras_gate_attachments' );
add_filter( 'bp_avatar_upload_prefilter', 'buddy_extras_gate_upload' );
add_filter( 'bp_cover_image_upload_prefilter', 'buddy_extras_gate_upload' );
add_filter( 'wp_pre_insert_user_data', 'buddy_extras_gate_account_names', 10, 3 );
add_filter( 'insert_user_meta', 'buddy_extras_gate_account_texts', 10, 3 );
// Forums and comments on blog posts.
add_action( 'bbp_new_topic_pre_extras', 'buddy_extras_gate_forum_post' );
add_action( 'bbp_new_reply_pre_extras', 'buddy_extras_gate_forum_post' );
add_action( 'bbp_edit_topic_pre_extras', 'buddy_extras_gate_forum_post' );
add_action( 'bbp_edit_reply_pre_extras', 'buddy_extras_gate_forum_post' );
add_filter( 'wp_insert_post_empty_content', 'buddy_extras_gate_insert_post', 10, 2 );
add_filter( 'pre_comment_approved', 'buddy_extras_gate_comment', 10, 2 );
// This plugin: follows; likes, reactions, votes, bookmarks, pins; photos.
add_filter( 'buddy_extras_member_relation_allowed', 'buddy_extras_gate_member_relation', 10, 5 );
add_filter( 'buddy_extras_content_relation_allowed', 'buddy_extras_gate_content_relation', 10, 7 );
add_filter( 'buddy_media_photos_user_can_upload', 'buddy_extras_gate_can', 99, 2 );
add_filter( 'buddy_media_photos_group_user_can_post', 'buddy_extras_gate_can_third', 99, 3 );
add_filter( 'buddy_media_photos_user_can_create_album', 'buddy_extras_gate_can_fourth', 99, 4 );
add_filter( 'buddy_media_photos_user_can_edit_album', 'buddy_extras_gate_can_third', 99, 3 );
add_filter( 'buddy_media_photos_user_can_post_to_album', 'buddy_extras_gate_can_third', 99, 3 );
add_filter( 'buddy_media_photos_user_can_move_photo', 'buddy_extras_gate_can_third', 99, 3 );
add_filter( 'buddy_media_photos_user_can_delete', 'buddy_extras_gate_can_third', 99, 3 );
add_filter( 'buddy_media_photos_user_can_tag', 'buddy_extras_gate_can_third', 99, 3 );
add_filter( 'buddy_extras_edit_activity_user_can', 'buddy_extras_gate_can_third', 99, 3 );
add_filter( 'buddy_extras_following_can_follow', 'buddy_extras_gate_can', 99, 2 );
add_filter( 'buddy_extras_sharing_cannot_share', 'buddy_extras_gate_cannot_share', 99, 2 );

/**
 * Whether a write is refused: the member it is by is the one logged in, and
 * suspended.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int|string|null $author_id Who writes; null = whoever is logged in.
 * @return bool
 */
function buddy_extras_gate_stops( $author_id = null ) {
	$current = get_current_user_id();

	return $current > 0 && ( null === $author_id || (int) $author_id === $current ) && buddy_extras_is_suspended( $current );
}

/**
 * A permission filter whose second argument is the member.
 *
 * @since 1.7.0
 * @access private
 *
 * @param bool $can     Whether they may.
 * @param int  $user_id Member.
 * @return bool
 */
function buddy_extras_gate_can( $can, $user_id ) {
	return $can && ! buddy_extras_gate_stops( $user_id );
}

/**
 * A permission filter whose third argument is the member.
 *
 * @since 1.7.0
 * @access private
 *
 * @param bool  $can     Whether they may.
 * @param mixed $thing   Album, photo, post or group.
 * @param int   $user_id Member.
 * @return bool
 */
function buddy_extras_gate_can_third( $can, $thing, $user_id ) {
	return $can && ! buddy_extras_gate_stops( $user_id );
}

/**
 * A permission filter whose fourth argument is the member.
 *
 * @since 1.7.0
 * @access private
 *
 * @param bool  $can     Whether they may.
 * @param mixed $owner   Owner.
 * @param mixed $group   Group.
 * @param int   $user_id Member.
 * @return bool
 */
function buddy_extras_gate_can_fourth( $can, $owner, $group, $user_id ) {
	return $can && ! buddy_extras_gate_stops( $user_id );
}

/**
 * The activity types that hold what a member wrote or did to take part.
 * Others pass: "became a registered member", a blog post of an author, the
 * types of other plugins.
 *
 * @since 1.7.0
 * @access private
 *
 * @return string[]
 */
function buddy_extras_gate_activity_types() {
	/** This filter is documented in includes/activity-types/activity-types-functions.php */
	$written = (array) apply_filters( 'buddy_extras_activity_types_protected', array( 'activity_update', 'activity_comment' ) );

	return array_merge( $written, array( 'activity_update', 'activity_comment', 'buddy_extras_share', 'bbp_topic_create', 'bbp_reply_create' ) );
}

/**
 * Refuses a post, reply, share or edit.
 *
 * @since 1.7.0
 *
 * @param BP_Activity_Activity $activity Item about to be saved.
 */
function buddy_extras_gate_activity_save( $activity ) {
	if ( ! buddy_extras_gate_stops( $activity->user_id ) || ! in_array( $activity->type, buddy_extras_gate_activity_types(), true ) ) {
		return;
	}

	$sentence = buddy_extras_suspension_sentence();
	if ( 'wp_error' === $activity->error_type ) {
		$activity->errors->add( 'buddy_extras_suspended', $sentence );
	} else {
		if ( 'activity_comment' === $activity->type ) {
			// The packs read the reason of a refused reply here.
			$GLOBALS['bp']->activity->errors['new_comment'] = new WP_Error( 'buddy_extras_suspended', $sentence );
		}
		$activity->component = '';
	}
}

/**
 * Refuses a new favorite (a like): the member's list would grow. Removing
 * one passes, for an account that is deleted.
 *
 * @since 1.7.0
 *
 * @param mixed  $check    Null to go on.
 * @param int    $user_id  Member.
 * @param string $meta_key Key.
 * @param mixed  $value    New list.
 * @return mixed False to refuse.
 */
function buddy_extras_gate_favorite( $check, $user_id, $meta_key, $value ) {
	if ( false === strpos( (string) $meta_key, 'bp_favorite_activities' ) || ! buddy_extras_gate_stops( $user_id ) ) {
		return $check;
	}

	if ( count( (array) $value ) <= count( array_filter( (array) get_user_meta( $user_id, $meta_key, true ) ) ) ) {
		return $check;
	}
	buddy_extras_gate_favorite_refused( true );

	return false;
}

/**
 * Whether a favorite was just refused: BuddyPress raises the post's count
 * right after the member's list, whatever came of that.
 *
 * @since 1.7.0
 * @access private
 *
 * @param bool $set The new answer.
 * @return bool The answer before.
 */
function buddy_extras_gate_favorite_refused( $set ) {
	static $refused = false;

	$was     = $refused;
	$refused = $set;

	return $was;
}

/**
 * The second half of a refused favorite: the post's count stays.
 *
 * @since 1.7.0
 *
 * @param mixed  $check       Null to go on.
 * @param int    $activity_id Post.
 * @param string $meta_key    Key.
 * @return mixed False to refuse.
 */
function buddy_extras_gate_favorite_count( $check, $activity_id, $meta_key ) {
	return 'favorite_count' === $meta_key && buddy_extras_gate_favorite_refused( false ) ? false : $check;
}

/**
 * Refuses a private message or a reply to one.
 *
 * @since 1.7.0
 *
 * @param BP_Messages_Message $message Message about to be saved.
 */
function buddy_extras_gate_message_save( $message ) {
	if ( buddy_extras_gate_stops( $message->sender_id ) ) {
		$message->recipients = array();
	}
}

/**
 * Refuses creating a group, and changing one that exists.
 *
 * @since 1.7.0
 *
 * @param BP_Groups_Group $group Group about to be saved.
 */
function buddy_extras_gate_group_save( $group ) {
	if ( buddy_extras_gate_stops() ) {
		$group->name = '';
	}
}

/**
 * Refuses joining a group, and changing anybody's place in one.
 *
 * @since 1.7.0
 *
 * @param BP_Groups_Member $member Membership about to be saved.
 */
function buddy_extras_gate_group_member_save( $member ) {
	if ( buddy_extras_gate_stops() ) {
		$member->user_id = 0;
	}
}

/**
 * Refuses an invitation to a group or to the site.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $args Arguments of the invitation.
 * @return array<string, mixed>
 */
function buddy_extras_gate_invitation( $args ) {
	if ( buddy_extras_gate_stops( $args['inviter_id'] ?? 0 ) ) {
		$args['inviter_id'] = 0;
	}

	return $args;
}

/**
 * Refuses asking to join a group.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $args Arguments of the request.
 * @return array<string, mixed>
 */
function buddy_extras_gate_membership_request( $args ) {
	if ( buddy_extras_gate_stops( $args['user_id'] ?? 0 ) ) {
		$args['user_id']       = 0;
		$args['invitee_email'] = '';
	}

	return $args;
}

/**
 * Keeps BuddyPress from telling anybody about a friendship that is being
 * taken back; its callbacks return when the hook has run.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string   $hook      Hook that is running.
 * @param string[] $callbacks BuddyPress's callbacks on it, at 10.
 */
function buddy_extras_gate_hush( $hook, $callbacks ) {
	foreach ( $callbacks as $callback ) {
		if ( ! remove_action( $hook, $callback, 10 ) ) {
			continue;
		}
		add_action(
			$hook,
			function () use ( $hook, $callback ) {
				if ( ! has_action( $hook, $callback ) ) {
					add_action( $hook, $callback, 10, 3 );
				}
			},
			PHP_INT_MAX
		);
	}
}

/**
 * Takes back a friend request: BuddyPress has no place to refuse one.
 *
 * @since 1.7.0
 *
 * @param int $id        Friendship.
 * @param int $initiator Who asked.
 */
function buddy_extras_gate_friend_requested( $id, $initiator ) {
	if ( ! buddy_extras_gate_stops( $initiator ) ) {
		return;
	}

	buddy_extras_gate_hush( 'friends_friendship_requested', array( 'friends_notification_new_request', 'bp_friends_friendship_requested_notification' ) );
	$friendship = new BP_Friends_Friendship( (int) $id, false, false );
	$friendship->delete();
}

/**
 * Takes back an acceptance: the request waits again. A friendship the
 * member made at once, without asking, goes.
 *
 * @since 1.7.0
 *
 * @param int $id        Friendship.
 * @param int $initiator Who asked.
 * @param int $friend    Who accepted.
 */
function buddy_extras_gate_friend_accepted( $id, $initiator, $friend ) {
	global $wpdb;

	if ( ! buddy_extras_gate_stops( $friend ) && ! buddy_extras_gate_stops( $initiator ) ) {
		return;
	}

	buddy_extras_gate_hush( 'friends_friendship_accepted', array( 'friends_notification_accepted_request', 'bp_friends_friendship_accepted_activity', 'bp_friends_add_friendship_accepted_notification' ) );
	friends_update_friend_totals( (int) $initiator, (int) $friend, 'remove' );
	if ( buddy_extras_gate_stops( $friend ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- BuddyPress has no function that undoes an acceptance; its caches are cleared by its own callbacks on this hook.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET is_confirmed = 0 WHERE id = %d', buddypress()->friends->table_name, (int) $id ) );
		wp_cache_delete( (int) $id, 'bp_friends_friendships' );
		return;
	}

	$friendship = new BP_Friends_Friendship( (int) $id, false, false );
	$friendship->delete();
}

/**
 * Refuses a change of a profile field.
 *
 * @since 1.7.0
 *
 * @param BP_XProfile_ProfileData $data Field about to be saved.
 */
function buddy_extras_gate_profile_field( $data ) {
	if ( buddy_extras_gate_stops( $data->user_id ) ) {
		$data->field_id = 0;
	}
}

/**
 * Refuses a profile photo or cover image, the member's or a group's.
 *
 * @since 1.7.0
 *
 * @param bool $can Whether the current member may.
 * @return bool
 */
function buddy_extras_gate_attachments( $can ) {
	return $can && ! buddy_extras_gate_stops();
}

/**
 * Refuses the file of a profile photo or cover image.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $file The upload.
 * @return array<string, mixed>
 */
function buddy_extras_gate_upload( $file ) {
	if ( buddy_extras_gate_stops() ) {
		$file['error'] = buddy_extras_suspension_sentence();
	}

	return $file;
}

/**
 * Keeps the name and website of the account while its email or password is
 * changed: others see them on the profile.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $data    Columns to be saved.
 * @param bool                 $update  Whether the account exists.
 * @param int|null             $user_id Member.
 * @return array<string, mixed>
 */
function buddy_extras_gate_account_names( $data, $update, $user_id ) {
	if ( ! $update || ! buddy_extras_gate_stops( $user_id ) ) {
		return $data;
	}

	$user = get_userdata( (int) $user_id );
	foreach ( array( 'display_name', 'user_nicename', 'user_url' ) as $column ) {
		if ( $user && isset( $data[ $column ] ) ) {
			$data[ $column ] = $user->$column;
		}
	}

	return $data;
}

/**
 * Keeps the names and the description of the account, as above.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $meta   Meta to be saved.
 * @param WP_User              $user   Member.
 * @param bool                 $update Whether the account exists.
 * @return array<string, mixed>
 */
function buddy_extras_gate_account_texts( $meta, $user, $update ) {
	if ( ! $update || ! buddy_extras_gate_stops( $user->ID ) ) {
		return $meta;
	}

	foreach ( array( 'nickname', 'first_name', 'last_name', 'description' ) as $key ) {
		if ( isset( $meta[ $key ] ) ) {
			$meta[ $key ] = wp_slash( (string) get_user_meta( $user->ID, $key, true ) );
		}
	}

	return $meta;
}

/**
 * Refuses a topic or reply with the sentence in bbPress's form.
 *
 * @since 1.7.0
 */
function buddy_extras_gate_forum_post() {
	if ( buddy_extras_gate_stops() ) {
		bbp_add_error( 'buddy_extras_suspended', esc_html( buddy_extras_suspension_sentence() ) );
	}
}

/**
 * Refuses a forum, topic or reply that code inserts or changes directly:
 * WordPress then answers as for a post without content. The Trash passes.
 *
 * @since 1.7.0
 *
 * @param bool                 $is_empty Whether the post has no content.
 * @param array<string, mixed> $post     Post.
 * @return bool
 */
function buddy_extras_gate_insert_post( $is_empty, $post ) {
	if ( $is_empty || ! function_exists( 'bbp_get_topic_post_type' ) || ! in_array( $post['post_type'] ?? '', array( bbp_get_forum_post_type(), bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return $is_empty;
	}

	return 'trash' !== ( $post['post_status'] ?? '' ) && buddy_extras_gate_stops( $post['post_author'] ?? 0 );
}

/**
 * Refuses a comment, whatever sends it: WordPress shows the sentence.
 *
 * @since 1.7.0
 *
 * @param int|string|WP_Error  $approved Answer so far.
 * @param array<string, mixed> $comment  Comment.
 * @return int|string|WP_Error
 */
function buddy_extras_gate_comment( $approved, $comment ) {
	if ( is_wp_error( $approved ) || ! buddy_extras_gate_stops( $comment['user_id'] ?? 0 ) ) {
		return $approved;
	}

	return new WP_Error( 'buddy_extras_suspended', buddy_extras_suspension_sentence(), 403 );
}

/**
 * Refuses a new follow. Blocking and muting pass.
 *
 * @since 1.7.0
 *
 * @param bool   $allowed   Answer so far.
 * @param int    $user_id   Who.
 * @param int    $target_id Whom.
 * @param string $type      Type.
 * @param string $action    `add` or `remove`.
 * @return bool
 */
function buddy_extras_gate_member_relation( $allowed, $user_id, $target_id, $type, $action ) {
	if ( 'add' !== $action || in_array( $type, array( 'block', 'mute' ), true ) ) {
		return $allowed;
	}

	return $allowed && ! buddy_extras_gate_stops( $user_id );
}

/**
 * Refuses a new like, reaction, vote, bookmark or pin.
 *
 * @since 1.7.0
 *
 * @param bool        $allowed     Answer so far.
 * @param int         $user_id     Member.
 * @param string      $object_type Object type.
 * @param int         $object_id   Object.
 * @param string      $type        Type.
 * @param string|null $value       Value.
 * @param string      $action      `set` or `remove`.
 * @return bool
 */
function buddy_extras_gate_content_relation( $allowed, $user_id, $object_type, $object_id, $type, $value, $action ) {
	return $allowed && ( 'set' !== $action || ! buddy_extras_gate_stops( $user_id ) );
}

/**
 * Refuses a share.
 *
 * @since 1.7.0
 *
 * @param string $reason  Why they may not share, '' when they may.
 * @param int    $user_id Member.
 * @return string
 */
function buddy_extras_gate_cannot_share( $reason, $user_id ) {
	return buddy_extras_gate_stops( $user_id ) ? 'suspended' : $reason;
}
