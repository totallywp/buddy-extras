<?php
/**
 * Block and Mute: the enforcement points of docs/foundation/visibility.md
 * ("Enforcement points"), each hooked to the gates of the Visibility layer.
 * Loaded only while the module is active. The point numbers in the comments
 * are the list's; docs/features/privacy.md ticks them off with their tests.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks every enforcement point.
 *
 * @since 1.5.0
 */
function communitykit_privacy_enforce_setup() {
	// 1.1 Activity loops, only while a display query runs; 5.1 the same for REST.
	add_filter( 'bp_before_has_activities_parse_args', 'communitykit_privacy_display_on' );
	add_filter( 'bp_has_activities', 'communitykit_privacy_display_off' );
	add_filter( 'bp_rest_activity_get_items_query_args', 'communitykit_privacy_display_on' );
	add_action( 'bp_rest_activity_get_items', 'communitykit_privacy_display_end' );
	add_filter( 'bp_activity_get_where_conditions', 'communitykit_privacy_activity_where' );
	// 1.2 The Wall's and News Feed's id pre-queries.
	add_filter( 'communitykit_wall_ids_where', 'communitykit_privacy_wall_where', 10, 2 );
	// 1.3 Single activity, favorites, replies to a hidden post, REST single item.
	add_filter( 'bp_activity_user_can_read', 'communitykit_privacy_can_read', 10, 3 );
	// 1.4 Comments inside threads.
	add_filter( 'bp_activity_get', 'communitykit_privacy_prune_loop', 20 );
	add_filter( 'bp_activity_get_specific', 'communitykit_privacy_prune_specific', 20 );
	// 1.5 Posting a reply; the Reply buttons.
	add_action( 'bp_activity_before_save', 'communitykit_privacy_before_activity_save' );
	add_filter( 'bp_activity_can_comment', 'communitykit_privacy_can_comment' );
	add_filter( 'bp_activity_can_comment_reply', 'communitykit_privacy_can_comment_reply', 10, 2 );
	// 1.6 The Favorite button.
	add_filter( 'bp_activity_can_favorite', 'communitykit_privacy_can_favorite' );
	// 1.7 Mentions.
	add_filter( 'bp_activity_mentioned_users', 'communitykit_privacy_mentioned_users' );
	add_filter( 'bp_activity_at_name_do_notifications', 'communitykit_privacy_mention_notifications', 10, 4 );
	// 2.1-2.4 Photos.
	add_filter( 'mediakit_bp_photos_member_can_be_tagged', 'communitykit_privacy_can_be_tagged', 10, 3 );
	add_filter( 'mediakit_bp_photos_display_tags', 'communitykit_privacy_display_tags', 10, 3 );
	add_filter( 'mediakit_bp_photos_privacy_sql', 'communitykit_privacy_photos_sql', 10, 3 );
	add_filter( 'mediakit_bp_photos_viewer_can_see', 'communitykit_privacy_photos_viewer_can_see', 10, 3 );
	// 3.1 Friend requests.
	add_action( 'wp_ajax_friends_add_friend', 'communitykit_privacy_ajax_friend_request', 1 );
	add_action( 'wp_ajax_addremove_friend', 'communitykit_privacy_ajax_friend_request', 1 );
	add_action( 'bp_actions', 'communitykit_privacy_action_friend_request', 1 );
	add_filter( 'bp_rest_friends_create_item_permissions_check', 'communitykit_privacy_rest_friend_request', 10, 2 );
	add_action( 'friends_friendship_requested', 'communitykit_privacy_friendship_requested', 1, 3 );
	add_filter( 'bp_get_add_friend_button', 'communitykit_privacy_add_friend_button' );
	// 3.2 Private messages; the message buttons.
	add_action( 'messages_message_before_save', 'communitykit_privacy_before_message_save' );
	add_filter( 'bp_get_send_message_button_args', 'communitykit_privacy_message_button_args' );
	add_filter( 'bp_get_send_public_message_button', 'communitykit_privacy_message_button_args' );
	// 3.5 Notifications; 3.6 emails.
	add_action( 'bp_notification_after_save', 'communitykit_privacy_notification_after_save' );
	add_filter( 'bp_email_validate', 'communitykit_privacy_email_validate', 10, 2 );
	add_action( 'messages_message_sent', 'communitykit_privacy_message_sender_on', 1 );
	add_action( 'messages_message_sent', 'communitykit_privacy_message_sender_off', 100 );
	// 4.1-4.3 Member lists, search, suggestions, friends, group members.
	add_filter( 'bp_user_query_uid_clauses', 'communitykit_privacy_user_query', 10, 2 );
	// 4.5 Profiles; 5.2 REST.
	add_filter( 'bp_core_set_uri_globals_member_slug', 'communitykit_privacy_profile_slug' );
	add_filter( 'bp_rest_members_get_item_permissions_check', 'communitykit_privacy_rest_member', 10, 2 );
	foreach ( array( 'attachments_member_avatar_get_item', 'attachments_member_cover_get_item', 'xprofile_data_get_item', 'xprofile_fields_get_items', 'xprofile_fields_get_item', 'xprofile_field_groups_get_items', 'xprofile_field_groups_get_item', 'friends_get_items', 'groups_get_items' ) as $route ) {
		add_filter( 'bp_rest_' . $route . '_permissions_check', 'communitykit_privacy_rest_member_data', 10, 2 );
	}
	add_action( 'bp_rest_friends_get_items', 'communitykit_privacy_rest_friends', 10, 2 );
	// 4.6 Group invitations.
	add_filter( 'bp_after_add_invitation_parse_args', 'communitykit_privacy_invitation_args' );
	// 6.1 bbPress.
	add_filter( 'bbp_after_has_topics_parse_args', 'communitykit_privacy_forum_args' );
	add_filter( 'bbp_after_has_replies_parse_args', 'communitykit_privacy_forum_args' );
	add_filter( 'bbp_after_has_search_results_parse_args', 'communitykit_privacy_forum_args' );
	add_filter( 'bbp_after_add_sticky_topics_parse_args', 'communitykit_privacy_forum_stickies' );
	add_filter( 'bbp_has_replies', 'communitykit_privacy_forum_thread', 10, 2 );
	add_filter( 'bbp_topic_widget_title', 'communitykit_privacy_forum_widget' );
	add_filter( 'bbp_replies_widget_title', 'communitykit_privacy_forum_widget' );
	add_action( 'bbp_template_redirect', 'communitykit_privacy_forum_page', 1 );
	add_filter( 'bbp_request', 'communitykit_privacy_forum_feed', 9 );
	add_filter( 'oembed_request_post_id', 'communitykit_privacy_forum_oembed' );
	add_action( 'bbp_new_reply_pre_extras', 'communitykit_privacy_forum_reply_check' );
	add_filter( 'bbp_topic_subscription_user_ids', 'communitykit_privacy_forum_subscribers', 10, 2 );
	add_filter( 'bbp_forum_subscription_user_ids', 'communitykit_privacy_forum_subscribers', 10, 2 );
}

/**
 * The viewer the hidden lists are for, or 0 when nothing is to be filtered
 * (logged out, moderators, wp-admin screens outside AJAX).
 *
 * @since 1.5.0
 *
 * @return int
 */
function communitykit_privacy_filtered_viewer() {
	$viewer = (int) bp_loggedin_user_id();
	if ( $viewer < 1 || communitykit_visibility_is_moderator( $viewer ) || ( is_admin() && ! wp_doing_ajax() ) ) {
		return 0;
	}

	return $viewer;
}

/*
 * ---------------------------------------------------------------------------
 * 1. Activity
 * ---------------------------------------------------------------------------
 */

/**
 * Whether an activity display query is running (see the intro of the list:
 * internal activity queries must not be filtered).
 *
 * @since 1.5.0
 *
 * @param bool|null $set New state, or null to read.
 * @return bool
 */
function communitykit_privacy_display( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = (bool) $set;
	}

	return $on;
}

/**
 * Turns the display flag on (a filter: returns its first argument).
 *
 * @since 1.5.0
 *
 * @param mixed $value Passed through.
 * @return mixed
 */
function communitykit_privacy_display_on( $value = null ) {
	communitykit_privacy_display( true );

	return $value;
}

/**
 * Turns the display flag off (a filter: returns its first argument).
 *
 * @since 1.5.0
 *
 * @param mixed $value Passed through.
 * @return mixed
 */
function communitykit_privacy_display_off( $value = null ) {
	communitykit_privacy_display( false );

	return $value;
}

/**
 * Turns the display flag off (an action).
 *
 * @since 1.5.0
 */
function communitykit_privacy_display_end() {
	communitykit_privacy_display( false );
}

/**
 * 1.1: leaves hidden members' items out of activity display queries, in
 * SQL, so pages stay full and counts right. The query cache is keyed by the
 * SQL, so one member's filtered result is never served to another.
 *
 * @since 1.5.0
 *
 * @param string[] $where Conditions.
 * @return string[]
 */
function communitykit_privacy_activity_where( $where ) {
	$viewer = communitykit_privacy_filtered_viewer();
	if ( $viewer && communitykit_privacy_display() ) {
		$sql = communitykit_hidden_members_sql( 'a.user_id', $viewer );
		if ( '( 1 = 1 )' !== $sql ) {
			$where['communitykit_privacy'] = $sql;
		}
	}

	return $where;
}

/**
 * 1.2: the same for the Wall's and News Feed's id pre-queries.
 *
 * @since 1.5.0
 *
 * @param string $sql    WHERE fragment.
 * @param string $column Author column.
 * @return string
 */
function communitykit_privacy_wall_where( $sql, $column ) {
	$viewer = communitykit_privacy_filtered_viewer();
	if ( $viewer ) {
		$hidden = communitykit_hidden_members_sql( $column, $viewer );
		if ( '( 1 = 1 )' !== $hidden ) {
			$sql = '( ' . $sql . ' AND ' . $hidden . ' )';
		}
	}

	return $sql;
}

/**
 * 1.3: a hidden member's item can't be read (permalink, Nouveau "read
 * more", REST, and every favorite and reply handler that asks first).
 *
 * @since 1.5.0
 *
 * @param bool                      $retval   Whether the member may read it.
 * @param int                       $user_id  Member.
 * @param BP_Activity_Activity|null $activity Item.
 * @return bool
 */
function communitykit_privacy_can_read( $retval, $user_id, $activity ) {
	if ( $retval && ! empty( $activity->user_id ) && communitykit_member_hides( (int) $user_id, (int) $activity->user_id ) ) {
		return false;
	}

	return $retval;
}

/**
 * Removes, recursively, the comments of members hidden from the viewer and
 * everything under them.
 *
 * @since 1.5.0
 *
 * @param object[] $children Comments.
 * @param int[]    $hidden   Hidden member ids.
 * @return object[]
 */
function communitykit_privacy_prune_children( $children, $hidden ) {
	$kept = array();
	foreach ( (array) $children as $key => $child ) {
		if ( in_array( (int) $child->user_id, $hidden, true ) ) {
			continue;
		}
		if ( ! empty( $child->children ) ) {
			$child->children = communitykit_privacy_prune_children( $child->children, $hidden );
		}
		$kept[ $key ] = $child;
	}

	return $kept;
}

/**
 * 1.4: prunes the comment trees of a page of items. The trees are cached for
 * every viewer, so this works on the result, never in the comment query.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $result bp_activity_get() / _get_specific() result.
 * @param bool                 $always Whether to prune outside a display query.
 * @return array<string, mixed>
 */
function communitykit_privacy_prune( $result, $always ) {
	$viewer = communitykit_privacy_filtered_viewer();
	if ( ! $viewer || ( ! $always && ! communitykit_privacy_display() ) || empty( $result['activities'] ) ) {
		return $result;
	}

	$hidden = communitykit_hidden_member_ids( $viewer );
	if ( ! $hidden ) {
		return $result;
	}

	foreach ( $result['activities'] as $activity ) {
		if ( ! empty( $activity->children ) ) {
			$activity->children = communitykit_privacy_prune_children( $activity->children, $hidden );
		}
	}

	return $result;
}

/**
 * 1.4 for bp_activity_get().
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $result Result.
 * @return array<string, mixed>
 */
function communitykit_privacy_prune_loop( $result ) {
	return communitykit_privacy_prune( $result, false );
}

/**
 * 1.4 for bp_activity_get_specific() (single items, the photo viewer): a
 * front-end read, so pruned whenever the viewer has hidden members.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $result Result.
 * @return array<string, mixed>
 */
function communitykit_privacy_prune_specific( $result ) {
	return communitykit_privacy_prune( $result, true );
}

/**
 * 1.5: a reply can't be posted under a post or a reply of a member either
 * side blocked. Mutes stop nothing.
 *
 * @since 1.5.0
 *
 * @param BP_Activity_Activity $activity Item about to be saved.
 */
function communitykit_privacy_before_activity_save( $activity ) {
	if ( 'activity_comment' !== $activity->type || empty( $activity->user_id ) || ! empty( $activity->id ) ) {
		return;
	}

	$targets = array();
	foreach ( array_unique( array( (int) $activity->item_id, (int) $activity->secondary_item_id ) ) as $parent_id ) {
		if ( $parent_id > 0 ) {
			$parent = new BP_Activity_Activity( $parent_id );
			if ( ! empty( $parent->user_id ) ) {
				$targets[] = (int) $parent->user_id;
			}
		}
	}

	foreach ( $targets as $target ) {
		if ( ! communitykit_can_interact( (int) $activity->user_id, $target, 'comment' ) ) {
			if ( 'wp_error' === $activity->error_type ) {
				$activity->errors->add( 'bp_activity_missing_component', __( 'Your reply could not be posted.', 'communitykit-for-buddypress' ) );
			} else {
				$activity->component = '';
			}

			return;
		}
	}
}

/**
 * The author of the activity loop's current item, or 0 outside a loop
 * (Photos asks bp_activity_can_favorite() and bp_activity_can_comment() as
 * site-wide checks, outside any loop).
 *
 * @since 1.5.0
 *
 * @return int
 */
function communitykit_privacy_loop_author() {
	global $activities_template;

	return isset( $activities_template->activity->user_id ) ? (int) $activities_template->activity->user_id : 0;
}

/**
 * 1.5: no Reply button under a post of a blocked member.
 *
 * @since 1.5.0
 *
 * @param bool $can Whether replies are possible.
 * @return bool
 */
function communitykit_privacy_can_comment( $can ) {
	if ( $can && is_user_logged_in() && ! communitykit_can_interact( bp_loggedin_user_id(), communitykit_privacy_loop_author(), 'comment' ) ) {
		return false;
	}

	return $can;
}

/**
 * 1.5: no Reply button under a reply of a blocked member.
 *
 * @since 1.5.0
 *
 * @param bool        $can     Whether replies are possible.
 * @param object|bool $comment The reply.
 * @return bool
 */
function communitykit_privacy_can_comment_reply( $can, $comment = false ) {
	if ( $can && ! empty( $comment->user_id ) && ! communitykit_can_interact( bp_loggedin_user_id(), (int) $comment->user_id, 'comment' ) ) {
		return false;
	}

	return $can;
}

/**
 * 1.6: no Favorite (Like) button on a blocked member's post.
 *
 * @since 1.5.0
 *
 * @param bool $can Whether the button shows.
 * @return bool
 */
function communitykit_privacy_can_favorite( $can ) {
	if ( $can && is_user_logged_in() && ! communitykit_can_interact( bp_loggedin_user_id(), communitykit_privacy_loop_author(), 'react' ) ) {
		return false;
	}

	return $can;
}

/**
 * 1.7: members either side blocked are not mentioned (no link, no
 * notification, no mention count). The author is the logged-in member; for
 * a post made without one (WP-CLI, an import) the list is left alone, see
 * docs/features/privacy.md.
 *
 * @since 1.5.0
 *
 * @param array<int, string> $users User id => username.
 * @return array<int, string>
 */
function communitykit_privacy_mentioned_users( $users ) {
	$author = (int) bp_loggedin_user_id();
	if ( $author < 1 ) {
		return $users;
	}

	foreach ( array_keys( $users ) as $user_id ) {
		if ( ! communitykit_can_interact( $author, (int) $user_id, 'mention' ) ) {
			unset( $users[ $user_id ] );
		}
	}

	return $users;
}

/**
 * 1.7, second line: no mention notification between blocked members, with
 * the post's real author (covers posts made on someone's behalf).
 *
 * @since 1.5.0
 *
 * @param bool                 $send      Whether to notify.
 * @param string[]             $usernames Mentioned usernames.
 * @param int                  $user_id   Mentioned member.
 * @param BP_Activity_Activity $activity  The post.
 * @return bool
 */
function communitykit_privacy_mention_notifications( $send, $usernames, $user_id, $activity ) {
	if ( $send && ! communitykit_can_interact( (int) $activity->user_id, (int) $user_id, 'mention' ) ) {
		return false;
	}

	return $send;
}

/*
 * ---------------------------------------------------------------------------
 * 2. Photos
 * ---------------------------------------------------------------------------
 */

/**
 * 2.1: a member either side blocked can't be tagged (candidates and saving).
 *
 * @since 1.5.0
 *
 * @param bool   $can       Whether the member can be tagged.
 * @param object $activity  The photo post.
 * @param int    $member_id Member.
 * @return bool
 */
function communitykit_privacy_can_be_tagged( $can, $activity, $member_id ) {
	if ( $can && ! communitykit_can_interact( (int) $activity->user_id, (int) $member_id, 'tag' ) ) {
		return false;
	}

	if ( $can && ! communitykit_can_interact( (int) bp_loggedin_user_id(), (int) $member_id, 'tag' ) ) {
		return false;
	}

	return $can;
}

/**
 * 2.2: tags of members hidden from the viewer are not shown to them (tags
 * made before a block stay stored).
 *
 * @since 1.5.0
 *
 * @param int[] $tags        Tagged members.
 * @param int   $activity_id Post.
 * @param int   $viewer_id   Viewer.
 * @return int[]
 */
function communitykit_privacy_display_tags( $tags, $activity_id, $viewer_id ) {
	$hidden = communitykit_hidden_member_ids( (int) $viewer_id );

	return $hidden ? array_values( array_diff( array_map( 'intval', (array) $tags ), $hidden ) ) : $tags;
}

/**
 * 2.3: photo and album listings (global page, profile and group tabs, counts)
 * leave out hidden members' photos and albums, in SQL.
 *
 * @since 1.5.0
 *
 * @param string               $sql       WHERE fragment.
 * @param int                  $viewer_id Viewer.
 * @param array<string, mixed> $args      type, alias.
 * @return string
 */
function communitykit_privacy_photos_sql( $sql, $viewer_id, $args ) {
	$viewer_id = (int) $viewer_id;
	if ( $viewer_id < 1 || communitykit_visibility_is_moderator( $viewer_id ) ) {
		return $sql;
	}

	$alias  = isset( $args['alias'] ) ? (string) $args['alias'] : 'p';
	$hidden = communitykit_hidden_members_sql( $alias . '.user_id', $viewer_id );

	return '( 1 = 1 )' === $hidden ? $sql : '( ' . $sql . ' AND ' . $hidden . ' )';
}

/**
 * 2.4: a hidden member's photo does not open in the viewer.
 *
 * @since 1.5.0
 *
 * @param bool   $can_see   Whether the viewer sees it.
 * @param object $item      Photo or album.
 * @param int    $viewer_id Viewer.
 * @return bool
 */
function communitykit_privacy_photos_viewer_can_see( $can_see, $item, $viewer_id ) {
	if ( $can_see && ! empty( $item->user_id ) && communitykit_member_hides( (int) $viewer_id, (int) $item->user_id ) ) {
		return false;
	}

	return $can_see;
}

/*
 * ---------------------------------------------------------------------------
 * 3. Friends, messages, notifications, emails
 * ---------------------------------------------------------------------------
 */

/**
 * 3.1: refuses a friend request sent by AJAX (Nouveau friends_add_friend,
 * Legacy addremove_friend) to or from a blocked member, with the answer
 * BuddyPress gives for a request that could not be made. Before BuddyPress's
 * own handler (priority 1).
 *
 * @since 1.5.0
 */
function communitykit_privacy_ajax_friend_request() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only reads the target; BuddyPress's handler checks the nonce, and this only refuses.
	$target = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : ( isset( $_POST['fid'] ) ? absint( $_POST['fid'] ) : 0 );
	if ( ! $target || communitykit_can_interact( (int) bp_loggedin_user_id(), $target, 'friend_request' ) ) {
		return;
	}

	// Only a new request: removing or cancelling stays possible.
	if ( bp_is_active( 'friends' ) && BP_Friends_Friendship::get_friendship_id( (int) bp_loggedin_user_id(), $target ) ) {
		return;
	}

	$message = __( 'Friendship could not be requested.', 'communitykit-for-buddypress' );
	if ( 'friends_add_friend' === current_action() ) {
		wp_send_json_error( array( 'feedback' => '<div class="bp-feedback error"><span class="bp-icon" aria-hidden="true"></span><p>' . esc_html( $message ) . '</p></div>' ) );
	}

	echo esc_html( $message );
	exit;
}

/**
 * 3.1: refuses the no-JavaScript friend request link (friends/add-friend/<id>/).
 *
 * @since 1.5.0
 */
function communitykit_privacy_action_friend_request() {
	if ( ! bp_is_active( 'friends' ) || ! bp_is_friends_component() || ! bp_is_current_action( 'add-friend' ) ) {
		return;
	}

	$target = (int) bp_action_variable( 0 );
	if ( $target && ! communitykit_can_interact( (int) bp_loggedin_user_id(), $target, 'friend_request' ) ) {
		bp_core_add_message( __( 'Friendship could not be requested.', 'communitykit-for-buddypress' ), 'error' );
		bp_core_redirect( wp_get_referer() ? wp_get_referer() : bp_loggedin_user_url() );
	}
}

/**
 * 3.1: refuses a friend request through the REST API.
 *
 * @since 1.5.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_privacy_rest_friend_request( $retval, $request ) {
	if ( true !== $retval ) {
		return $retval;
	}

	$initiator = $request->get_param( 'initiator_id' ) ? (int) $request->get_param( 'initiator_id' ) : (int) bp_loggedin_user_id();
	$friend    = (int) $request->get_param( 'friend_id' );
	if ( ! communitykit_can_interact( $initiator, $friend, 'friend_request' ) ) {
		return new WP_Error( 'bp_rest_friends_create_item_failed', __( 'Friendship could not be requested.', 'communitykit-for-buddypress' ), array( 'status' => 500 ) );
	}

	return $retval;
}

/**
 * 3.1, last line: a request that got through another path between blocked
 * members is withdrawn at once (its notification and email are stopped by
 * 3.5 and 3.6).
 *
 * @since 1.5.0
 *
 * @param int $id        Friendship id.
 * @param int $initiator Who asked.
 * @param int $friend    Whom.
 */
function communitykit_privacy_friendship_requested( $id, $initiator, $friend ) {
	if ( ! communitykit_can_interact( (int) $initiator, (int) $friend, 'friend_request' ) ) {
		$friendship = new BP_Friends_Friendship( (int) $id );
		$friendship->delete();
	}
}

/**
 * 3.1: no Add Friend button towards a blocked member.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $button Button arguments.
 * @return array<string, mixed>
 */
function communitykit_privacy_add_friend_button( $button ) {
	$target = function_exists( 'bp_get_potential_friend_id' ) ? (int) bp_get_potential_friend_id() : 0;
	if ( $target && ! communitykit_can_interact( (int) bp_loggedin_user_id(), $target, 'friend_request' ) ) {
		return array();
	}

	return $button;
}

/**
 * 3.2: a private message (new thread or reply) to or from a blocked member
 * is not sent at all: BuddyPress then answers its usual "could not be sent".
 * One block in a group thread stops replies to the whole thread.
 *
 * @since 1.5.0
 *
 * @param BP_Messages_Message $message Message about to be saved.
 */
function communitykit_privacy_before_message_save( $message ) {
	foreach ( (array) $message->recipients as $recipient ) {
		$recipient_id = is_object( $recipient ) ? (int) $recipient->user_id : (int) $recipient;
		if ( ! communitykit_can_interact( (int) $message->sender_id, $recipient_id, 'message' ) ) {
			$message->recipients = array();

			return;
		}
	}
}

/**
 * 3.2: no Private Message or Public Message button towards a blocked member.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $args Button arguments.
 * @return array<string, mixed>
 */
function communitykit_privacy_message_button_args( $args ) {
	$target = (int) bp_displayed_user_id();
	if ( ! $target && function_exists( 'bp_get_member_user_id' ) ) {
		$target = (int) bp_get_member_user_id();
	}
	if ( $target && ! communitykit_can_interact( (int) bp_loggedin_user_id(), $target, 'message' ) ) {
		return array();
	}

	return $args;
}

/**
 * The member a BuddyPress notification is about (who did it), per
 * component and action (see the list, 3.5).
 *
 * @since 1.5.0
 *
 * @param object $notification Notification.
 * @return int
 */
function communitykit_privacy_notification_actor( $notification ) {
	$map = array(
		'activity' => array(
			'new_at_mention' => 'secondary_item_id',
			'update_reply'   => 'secondary_item_id',
			'comment_reply'  => 'secondary_item_id',
		),
		'friends'  => array(
			'friendship_request'  => 'item_id',
			'friendship_accepted' => 'item_id',
		),
		'messages' => array(
			'new_message' => 'secondary_item_id',
		),
		'groups'   => array(
			'new_membership_request' => 'secondary_item_id',
		),
	);

	$component = (string) $notification->component_name;
	$action    = (string) $notification->component_action;

	// bbPress: the action ends in the topic's id. The reply's author is the
	// actor; the second field holds the topic's author in half of them.
	if ( 'forums' === $component && 0 === strpos( $action, 'bbp_new_reply' ) ) {
		return (int) get_post_field( 'post_author', (int) $notification->item_id );
	}

	if ( ! isset( $map[ $component ][ $action ] ) ) {
		return 0;
	}

	$field = $map[ $component ][ $action ];

	return (int) $notification->$field;
}

/**
 * 3.5: a BuddyPress notification from a member the recipient does not see
 * (blocked either way, or muted) is deleted as soon as it is saved.
 *
 * @since 1.5.0
 *
 * @param BP_Notifications_Notification $notification Notification.
 */
function communitykit_privacy_notification_after_save( $notification ) {
	if ( empty( $notification->id ) ) {
		return;
	}

	$actor = communitykit_privacy_notification_actor( $notification );
	$hides = $actor && communitykit_member_hides( (int) $notification->user_id, $actor );
	if ( 'groups' === $notification->component_name && 'group_invite' === $notification->component_action ) {
		$hides = communitykit_privacy_invitation_hidden( (int) $notification->user_id, (int) $notification->item_id );
	}
	if ( $hides ) {
		BP_Notifications_Notification::delete( array( 'id' => (int) $notification->id ) );
	}
}

/**
 * 3.5: whether everyone who invited a member to a group is hidden from them.
 * BuddyPress stores the group with the notification, not the inviter.
 *
 * @since 1.5.0
 *
 * @param int $user_id  Invited member.
 * @param int $group_id Group.
 * @return bool
 */
function communitykit_privacy_invitation_hidden( $user_id, $group_id ) {
	$invites = groups_get_invites(
		array(
			'user_id'     => $user_id,
			'item_id'     => $group_id,
			'invite_sent' => 'all',
		)
	);
	foreach ( $invites as $invite ) {
		if ( ! communitykit_member_hides( $user_id, (int) $invite->inviter_id ) ) {
			return false;
		}
	}

	return (bool) $invites;
}

/**
 * 3.6: the sender of the private message being announced. BuddyPress's email
 * about it names them but holds no id.
 *
 * @since 1.5.0
 *
 * @param int|null $set Sender, or null to read.
 * @return int
 */
function communitykit_privacy_message_sender( $set = null ) {
	static $sender = 0;
	if ( null !== $set ) {
		$sender = (int) $set;
	}

	return $sender;
}

/**
 * 3.6: keeps the sender, before BuddyPress sends the emails.
 *
 * @since 1.5.0
 *
 * @param BP_Messages_Message $message Message.
 */
function communitykit_privacy_message_sender_on( $message ) {
	communitykit_privacy_message_sender( (int) $message->sender_id );
}

/**
 * 3.6: forgets the sender, after them.
 *
 * @since 1.5.0
 */
function communitykit_privacy_message_sender_off() {
	communitykit_privacy_message_sender( 0 );
}

/**
 * 3.6: the member who caused a BuddyPress email, or 0 when it has none (an
 * account email) or does not say. Which token holds them differs per kind.
 *
 * @since 1.5.0
 *
 * @param BP_Email $email Email.
 * @return int
 */
function communitykit_privacy_email_actor( $email ) {
	/**
	 * The activity token holds the post itself.
	 *
	 * @var array<string, mixed> $tokens
	 */
	$tokens = $email->get_tokens();
	switch ( (string) $email->get( 'type' ) ) {
		case 'activity-at-message':
		case 'groups-at-message':
			return isset( $tokens['activity']->user_id ) ? (int) $tokens['activity']->user_id : 0;
		case 'friends-request-accepted':
			// The initiator asked, and gets this email; the friend accepted.
			return isset( $tokens['friend.id'] ) ? (int) $tokens['friend.id'] : 0;
		case 'messages-unread':
			return communitykit_privacy_message_sender();
	}

	foreach ( array( 'commenter.id', 'initiator.id', 'inviter.id', 'requesting-user.id' ) as $token ) {
		if ( ! empty( $tokens[ $token ] ) ) {
			return (int) $tokens[ $token ];
		}
	}

	return 0;
}

/**
 * 3.6: a BuddyPress email caused by a member the recipient does not see is
 * not sent.
 *
 * @since 1.5.0
 *
 * @param bool|WP_Error $retval Whether the email is valid.
 * @param BP_Email      $email  Email.
 * @return bool|WP_Error
 */
function communitykit_privacy_email_validate( $retval, $email ) {
	if ( is_wp_error( $retval ) ) {
		return $retval;
	}

	$actor = communitykit_privacy_email_actor( $email );
	if ( ! $actor ) {
		return $retval;
	}

	foreach ( $email->get_to() as $recipient ) {
		$user = $recipient->get_user();
		if ( $user && communitykit_member_hides( (int) $user->ID, $actor ) ) {
			return new WP_Error( 'communitykit_privacy_hidden', 'The recipient does not see the member who caused this email.' );
		}
	}

	return $retval;
}

/*
 * ---------------------------------------------------------------------------
 * 4. Members, groups, search
 * ---------------------------------------------------------------------------
 */

/**
 * 4.1-4.3: member lists (directory, search, friends, group members, invite
 * lists, mention and message suggestions) leave out members either side
 * blocked, in SQL (mutes don't hide people). Not on a group's Manage
 * screens, where group admins must reach everyone to ban them.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $sql   Clauses.
 * @param BP_User_Query        $query Query.
 * @return array<string, mixed>
 */
function communitykit_privacy_user_query( $sql, $query ) {
	$viewer = communitykit_privacy_filtered_viewer();
	if ( ! $viewer || ( function_exists( 'bp_is_group_admin_page' ) && bp_is_group_admin_page() ) ) {
		return $sql;
	}

	$column = 'u.' . ( 'user_id' === $query->uid_name ? 'user_id' : 'ID' );
	$hidden = communitykit_hidden_members_sql( $column, $viewer, array( 'mutes' => false ) );
	if ( '( 1 = 1 )' !== $hidden ) {
		$sql['where'][] = $hidden;
	}

	return $sql;
}

/**
 * 4.5: a profile between blocked members is "not found" for both of them,
 * through BuddyPress's own path for a member who does not exist (the slug
 * is answered as matching nobody), so the page is byte for byte the one a
 * missing member gets: no body class, asset or title tells them apart. The
 * blocker reviews and undoes the block under their own Settings. Mutes
 * don't hide profiles. Covers every profile subpage and its RSS feed.
 *
 * @since 1.5.0
 *
 * @param string $slug The displayed member's slug in the address.
 * @return string
 */
function communitykit_privacy_profile_slug( $slug ) {
	$viewer = communitykit_privacy_filtered_viewer();
	if ( ! $viewer || '' === (string) $slug ) {
		return $slug;
	}

	$member = get_user_by( 'slug', $slug );
	if ( ! $member ) {
		$member = get_user_by( 'login', $slug );
	}

	if ( $member && ! communitykit_can_interact( $viewer, (int) $member->ID, 'profile' ) ) {
		return '';
	}

	return $slug;
}

/**
 * 4.5: the same for the REST members endpoint.
 *
 * @since 1.5.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_privacy_rest_member( $retval, $request ) {
	return communitykit_privacy_rest_check_member( $retval, (int) $request->get_param( 'id' ) );
}

/**
 * 4.5: what BuddyPress serves of one member at other REST addresses, named
 * by `user_id` (avatar, cover image, profile fields, friends, groups): not
 * found either, as the tabs of their profile are.
 *
 * @since 1.5.0
 *
 * @param true|WP_Error   $retval  Permission.
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function communitykit_privacy_rest_member_data( $retval, $request ) {
	return communitykit_privacy_rest_check_member( $retval, (int) $request->get_param( 'user_id' ) );
}

/**
 * Answers a REST permission check with BuddyPress's "Invalid member ID" when
 * the member is blocked either way.
 *
 * @since 1.5.0
 *
 * @param true|WP_Error $retval    Permission so far.
 * @param int           $member_id Member asked for, 0 for none.
 * @return true|WP_Error
 */
function communitykit_privacy_rest_check_member( $retval, $member_id ) {
	$viewer = communitykit_privacy_filtered_viewer();
	if ( true === $retval && $viewer && ! communitykit_can_interact( $viewer, $member_id, 'profile' ) ) {
		return new WP_Error( 'bp_rest_member_invalid_id', __( 'Invalid member ID.', 'communitykit-for-buddypress' ), array( 'status' => 404 ) );
	}

	return $retval;
}

/**
 * 4.1 for the REST list of someone's friends, which is not a member query
 * and has no filter for its SQL: the rows naming a blocked member are taken
 * out of the answer (a page can come back short).
 *
 * @since 1.5.0
 *
 * @param object[]         $friendships Friendships.
 * @param WP_REST_Response $response    Answer.
 */
function communitykit_privacy_rest_friends( $friendships, $response ) {
	$viewer = communitykit_privacy_filtered_viewer();
	$hidden = $viewer ? communitykit_hidden_member_ids( $viewer, array( 'mutes' => false ) ) : array();
	$rows   = (array) $response->get_data();
	$kept   = array();
	foreach ( $rows as $row ) {
		if ( ! array_intersect( array( (int) $row['initiator_id'], (int) $row['friend_id'] ), $hidden ) ) {
			$kept[] = $row;
		}
	}
	if ( count( $kept ) === count( $rows ) ) {
		return;
	}

	$headers = $response->get_headers();
	$response->set_data( $kept );
	if ( isset( $headers['X-WP-Total'] ) ) {
		$response->header( 'X-WP-Total', (string) max( 0, (int) $headers['X-WP-Total'] - count( $rows ) + count( $kept ) ) );
	}
}

/**
 * 4.6: no group invitation between blocked members (every path goes
 * through the invitation manager).
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $r Invitation arguments.
 * @return array<string, mixed>
 */
function communitykit_privacy_invitation_args( $r ) {
	if ( isset( $r['type'], $r['inviter_id'], $r['user_id'] ) && 'invite' === $r['type']
		&& ! communitykit_can_interact( (int) $r['inviter_id'], (int) $r['user_id'], 'group_invite' ) ) {
		$r['inviter_id'] = 0;
	}

	return $r;
}

/*
 * ---------------------------------------------------------------------------
 * 6. bbPress
 * ---------------------------------------------------------------------------
 */

/**
 * The members whose forum posts the viewer does not see.
 *
 * @since 1.5.0
 *
 * @return int[]
 */
function communitykit_privacy_forum_hidden() {
	$viewer = communitykit_privacy_filtered_viewer();

	return $viewer ? communitykit_hidden_member_ids( $viewer ) : array();
}

/**
 * 6.1: topic and reply loops and the forum search leave out hidden members'
 * posts. WP_Query drops `author` and `author__in` as soon as there is an
 * `author__not_in`, so a list of one member's posts (the Forums tab of a
 * profile) is narrowed instead, or it would list everybody's.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $r WP_Query arguments.
 * @return array<string, mixed>
 */
function communitykit_privacy_forum_args( $r ) {
	$hidden = communitykit_privacy_forum_hidden();
	if ( ! $hidden ) {
		return $r;
	}

	$authors = isset( $r['author__in'] ) ? wp_parse_id_list( $r['author__in'] ) : array();
	if ( ! empty( $r['author'] ) && is_numeric( $r['author'] ) && (int) $r['author'] > 0 ) {
		$authors[] = (int) $r['author'];
	}
	if ( $authors ) {
		unset( $r['author'] );
		$authors = array_values( array_diff( $authors, $hidden ) );
		// No author has id 0 but anonymous posts do: post 0 matches nothing.
		if ( $authors ) {
			$r['author__in'] = $authors;
		} else {
			unset( $r['author__in'] );
			$r['post__in'] = array( 0 );
		}

		return $r;
	}

	$r['author__not_in'] = array_values( array_unique( array_merge( isset( $r['author__not_in'] ) ? wp_parse_id_list( $r['author__not_in'] ) : array(), $hidden ) ) );

	return $r;
}

/**
 * 6.1: bbPress adds the sticky topics the list does not hold with a query of
 * its own: hidden members' are kept out of it.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $r Arguments of bbp_add_sticky_topics().
 * @return array<string, mixed>
 */
function communitykit_privacy_forum_stickies( $r ) {
	$hidden = communitykit_privacy_forum_hidden();
	if ( ! $hidden ) {
		return $r;
	}

	$stickies = bbp_get_super_stickies();
	if ( ! empty( $r['post_parent'] ) && is_numeric( $r['post_parent'] ) ) {
		$stickies = array_merge( $stickies, bbp_get_stickies( (int) $r['post_parent'] ) );
	}
	$not_in = isset( $r['post__not_in'] ) ? wp_parse_id_list( $r['post__not_in'] ) : array();
	foreach ( array_filter( array_map( 'intval', $stickies ) ) as $topic_id ) {
		if ( in_array( (int) get_post_field( 'post_author', $topic_id ), $hidden, true ) ) {
			$not_in[] = $topic_id;
		}
	}
	$r['post__not_in'] = $not_in; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Only the few sticky topics of blocked members, added to bbPress's own list.

	return $r;
}

/**
 * 6.1: with threaded replies, the replies under a hidden one go with it, as
 * in the activity stream (1.4); bbPress would put them loose at the end.
 *
 * @since 1.5.0
 *
 * @param bool     $have_posts Whether there are replies.
 * @param WP_Query $query      The replies.
 * @return bool
 */
function communitykit_privacy_forum_thread( $have_posts, $query ) {
	$hidden = $query->get( 'hierarchical' ) ? communitykit_privacy_forum_hidden() : array();
	if ( ! $hidden || empty( $query->posts ) ) {
		return $have_posts;
	}

	$gone = array();
	$kept = array();
	// Oldest first: a reply comes after the one it answers.
	foreach ( $query->posts as $post ) {
		$parent = isset( $post->reply_to ) ? (int) $post->reply_to : 0;
		if ( $parent && ( isset( $gone[ $parent ] ) || in_array( (int) get_post_field( 'post_author', $parent ), $hidden, true ) ) ) {
			$gone[ (int) $post->ID ] = true;
		} else {
			$kept[] = $post;
		}
	}
	if ( $gone ) {
		$query->posts      = $kept;
		$query->post_count = count( $kept );
	}

	return $query->have_posts();
}

/**
 * 6.1: the Recent Topics and Recent Replies widgets query without a filter
 * of their own, right after the one on their title: from there the next
 * forum query leaves hidden members out, once.
 *
 * @since 1.5.0
 *
 * @param string $title Title.
 * @return string
 */
function communitykit_privacy_forum_widget( $title ) {
	// Not in the widget's form in wp-admin, where no query follows.
	if ( communitykit_privacy_forum_hidden() ) {
		add_action( 'pre_get_posts', 'communitykit_privacy_forum_widget_query' );
	}

	return $title;
}

/**
 * 6.1: leaves hidden members out of a widget's query (see above).
 *
 * @since 1.5.0
 *
 * @param WP_Query $query Query.
 */
function communitykit_privacy_forum_widget_query( $query ) {
	if ( ! in_array( $query->get( 'post_type' ), array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return;
	}

	remove_action( 'pre_get_posts', 'communitykit_privacy_forum_widget_query' );
	$query->set( 'author__not_in', communitykit_privacy_forum_hidden() );
}

/**
 * 6.1: a hidden member's topic or reply is not found at its own address, as
 * their activity post is not (1.3); a group's forum answers the same by
 * itself, through its topic query. Nor is the bbPress profile of a blocked
 * member (4.5; a mute hides no profile).
 *
 * @since 1.5.0
 */
function communitykit_privacy_forum_page() {
	$hidden = communitykit_privacy_forum_hidden();
	if ( ! $hidden ) {
		return;
	}

	$authors = array();
	if ( bbp_is_single_user() ) {
		$hidden    = communitykit_hidden_member_ids( communitykit_privacy_filtered_viewer(), array( 'mutes' => false ) );
		$authors[] = (int) bbp_get_displayed_user_id();
	} elseif ( bbp_is_single_topic() || bbp_is_single_reply() ) {
		$authors = communitykit_privacy_forum_authors( (int) get_queried_object_id() );
	}

	if ( array_intersect( $authors, $hidden ) ) {
		bbp_set_404();
	}
}

/**
 * The authors a topic or reply is hidden with: its own and, of a reply, the
 * topic's.
 *
 * @since 1.1.0
 * @access private
 *
 * @param int $post_id Post.
 * @return int[] Empty for any other post.
 */
function communitykit_privacy_forum_authors( $post_id ) {
	$type = get_post_type( $post_id );
	if ( ! in_array( $type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) {
		return array();
	}

	$authors = array( (int) get_post_field( 'post_author', $post_id ) );
	if ( bbp_get_reply_post_type() === $type ) {
		$authors[] = (int) get_post_field( 'post_author', bbp_get_reply_topic_id( $post_id ) );
	}

	return $authors;
}

/**
 * 6.1: nor is the feed of such a topic or reply, which would still name it.
 * bbPress prints its feeds on this filter (10), before there is a page.
 *
 * @since 1.1.0
 *
 * @param array<string, mixed> $query_vars Of the request.
 * @return array<string, mixed>
 */
function communitykit_privacy_forum_feed( $query_vars ) {
	if ( ! isset( $query_vars['feed'] ) || empty( $query_vars['post_type'] ) ) {
		return $query_vars;
	}

	$hidden = communitykit_privacy_forum_hidden();
	$types  = array_intersect( array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), (array) $query_vars['post_type'] );
	if ( ! $hidden || ! $types ) {
		return $query_vars;
	}

	$post_id = absint( $query_vars['p'] ?? 0 );
	foreach ( $post_id ? array() : $types as $type ) {
		$name = $query_vars['name'] ?? ( $query_vars[ $type ] ?? '' );
		if ( is_string( $name ) && '' !== $name ) {
			$found   = get_posts(
				array(
					'name'        => $name,
					'post_type'   => $type,
					'post_status' => 'any',
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			$post_id = $found ? (int) $found[0] : $post_id;
		}
	}

	return $post_id && array_intersect( communitykit_privacy_forum_authors( $post_id ), $hidden ) ? array( 'error' => '404' ) : $query_vars;
}

/**
 * 6.1: nor what other pages embed of it (WordPress's oEmbed answer has its
 * title).
 *
 * @since 1.1.0
 *
 * @param int $post_id Post found for the address.
 * @return int -1 for a hidden topic or reply: no post has it, while WordPress
 *             takes 0 for the current post, if there is one.
 */
function communitykit_privacy_forum_oembed( $post_id ) {
	return array_intersect( communitykit_privacy_forum_authors( (int) $post_id ), communitykit_privacy_forum_hidden() ) ? -1 : $post_id;
}

/**
 * 6.1: a reply can't be posted into the topic, or to a reply, of a member
 * either side blocked. bbPress fires this action just before it bails out on
 * errors, so an error added here refuses the reply cleanly, with its usual
 * form error.
 *
 * @since 1.5.0
 *
 * @param int $topic_id Topic.
 */
function communitykit_privacy_forum_reply_check( $topic_id ) {
	$author = (int) bbp_get_current_user_id();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- bbPress's handler checked the nonce; this only refuses.
	$reply_to = isset( $_REQUEST['bbp_reply_to'] ) ? absint( $_REQUEST['bbp_reply_to'] ) : 0;
	foreach ( array_filter( array( (int) $topic_id, $reply_to ) ) as $post_id ) {
		$owner = (int) get_post_field( 'post_author', $post_id );
		if ( $author && $owner && ! communitykit_can_interact( $author, $owner, 'comment' ) ) {
			bbp_add_error( 'bbp_reply_blocked', __( '<strong>Error</strong>: Your reply cannot be created at this time.', 'communitykit-for-buddypress' ) );

			return;
		}
	}
}

/**
 * 6.1: bbPress's emails about a new topic or reply do not go to subscribers
 * who do not see its author.
 *
 * @since 1.5.0
 *
 * @param int[] $user_ids Subscribers.
 * @param int   $post_id  The new topic or reply.
 * @return int[]
 */
function communitykit_privacy_forum_subscribers( $user_ids, $post_id ) {
	$author = (int) get_post_field( 'post_author', (int) $post_id );

	return array_values(
		array_filter(
			(array) $user_ids,
			static function ( $user_id ) use ( $author ) {
				return ! communitykit_member_hides( (int) $user_id, $author );
			}
		)
	);
}
