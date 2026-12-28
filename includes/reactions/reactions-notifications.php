<?php
/**
 * Reactions: the `reaction` notification (REA-05, NTF-03), through the
 * notifications service. Loaded whenever BuddyPress is, so a removed favorite
 * takes its notification with it also while the module is off; the service
 * itself sends only while the module is active.
 *
 * One notification per member, item and reacting member: item_id is the
 * post or reply, secondary_item_id the member who reacted. Its text is built
 * when it is shown, from the reaction the member has then, so changing a
 * reaction needs no new notification.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'communitykit_register_notification' ) && ! communitykit_get_notification_event( 'reaction' ) ) {
	communitykit_register_notification(
		'reaction',
		array(
			'module'       => 'reactions',
			'label'        => function () {
				return __( 'A member reacts to your post or reply', 'communitykit-for-buddypress' );
			},
			'format'       => 'communitykit_reactions_notification_text',
			'group'        => true,
			'item_type'    => 'activity',
			'context'      => 'react',
			'email'        => 'communitykit-reaction',
			'email_schema' => 'communitykit_reactions_email_schema',
			'email_tokens' => 'communitykit_reactions_email_tokens',
			'default'      => array(
				'web'   => true,
				'email' => false,
			),
		)
	);
}

add_action( 'bp_activity_add_user_favorite', 'communitykit_reactions_notify', 20, 2 );
add_action( 'bp_activity_remove_user_favorite', 'communitykit_reactions_unnotify', 20, 2 );
add_action( 'bp_activity_screen_single_activity_permalink', 'communitykit_reactions_mark_comments_read' );

/**
 * A favorite (a like or any reaction) was added: tell the item's author.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Activity id.
 * @param int $user_id     Member who reacted.
 */
function communitykit_reactions_notify( $activity_id, $user_id ) {
	if ( ! function_exists( 'communitykit_notify' ) ) {
		return;
	}
	$activity = communitykit_reactions_activity( (int) $activity_id );
	if ( ! $activity || (int) $activity->user_id <= 0 ) {
		return;
	}

	communitykit_notify(
		'reaction',
		(int) $activity->user_id,
		array(
			'actor_id'          => (int) $user_id,
			'item_id'           => (int) $activity->id,
			'secondary_item_id' => (int) $user_id,
		)
	);
}

/**
 * A favorite was removed: its notification goes.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Activity id.
 * @param int $user_id     Member who reacted.
 */
function communitykit_reactions_unnotify( $activity_id, $user_id ) {
	if ( function_exists( 'communitykit_notification_delete' ) ) {
		communitykit_notification_delete(
			'reaction',
			array(
				'item_id'  => (int) $activity_id,
				'actor_id' => (int) $user_id,
			)
		);
	}
}

/**
 * The page of a post shows its replies too: reactions to them are read.
 * (The service marks those of the post itself.)
 *
 * @since 1.5.0
 *
 * @param BP_Activity_Activity|null $activity The post shown.
 */
function communitykit_reactions_mark_comments_read( $activity ) {
	global $wpdb;

	if ( ! is_object( $activity ) || empty( $activity->id ) || ! is_user_logged_in() || ! function_exists( 'communitykit_notification_mark_read' ) || ! bp_is_active( 'notifications' ) ) {
		return;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The replies' ids of one post, on its own page.
	$comment_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s AND item_id = %d', buddypress()->activity->table_name, 'activity_comment', (int) $activity->id ) );
	foreach ( (array) $comment_ids as $comment_id ) {
		communitykit_notification_mark_read(
			'reaction',
			array(
				'user_id' => (int) get_current_user_id(),
				'item_id' => (int) $comment_id,
			)
		);
	}
}

/**
 * The notification's text and link.
 *
 * One: "Bob reacted 😂 to your post" (or "reply"), linking to the item.
 * Several (BuddyPress groups the unread ones): "Bob, Carol and 3 others
 * reacted to your post", linking to the item when they are all about one
 * item, else "… reacted to your posts" linking to the notifications.
 *
 * @since 1.5.0
 *
 * @param array $n The service's notification data.
 * @return array{text: string, link: string}
 */
function communitykit_reactions_notification_text( array $n ) {
	$activity  = communitykit_reactions_activity( (int) $n['item_id'] );
	$is_reply  = $activity && 'activity_comment' === $activity->type;
	$link      = $activity ? bp_activity_get_permalink( (int) $activity->id, $activity ) : '';
	$total     = max( 1, (int) $n['total'] );
	$actor_id  = (int) $n['actor_id'];
	$recipient = (int) $n['recipient_id'];

	if ( $total > 1 ) {
		$items = communitykit_reactions_unread_items( $recipient );
		$names = communitykit_notification_actors_text( (array) $n['actors'], $total );
		if ( count( $items ) > 1 ) {
			return array(
				/* translators: %s: members' names, e.g. "Bob, Carol and 3 others". */
				'text' => sprintf( __( '%s reacted to your posts', 'communitykit-for-buddypress' ), $names ),
				'link' => bp_get_notifications_permalink( $recipient ),
			);
		}

		return array(
			'text' => $is_reply
				? sprintf( /* translators: %s: members' names, e.g. "Bob, Carol and 3 others". */ __( '%s reacted to your reply', 'communitykit-for-buddypress' ), $names )
				: sprintf( /* translators: %s: members' names, e.g. "Bob, Carol and 3 others". */ __( '%s reacted to your post', 'communitykit-for-buddypress' ), $names ),
			'link' => (string) $link,
		);
	}

	$reaction = $activity ? communitykit_reactions_get( $actor_id, $activity ) : '';
	$emoji    = communitykit_reactions_type( '' === $reaction ? 'like' : $reaction )['emoji'];
	$name     = $actor_id ? bp_core_get_user_displayname( $actor_id ) : '';

	return array(
		'text' => $is_reply
			? sprintf( /* translators: 1: member's name, 2: the reaction's emoji. */ __( '%1$s reacted %2$s to your reply', 'communitykit-for-buddypress' ), $name, $emoji )
			: sprintf( /* translators: 1: member's name, 2: the reaction's emoji. */ __( '%1$s reacted %2$s to your post', 'communitykit-for-buddypress' ), $name, $emoji ),
		'link' => (string) $link,
	);
}

/**
 * The items of a member's unread reaction notifications.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 * @return int[]
 */
function communitykit_reactions_unread_items( $user_id ) {
	if ( ! class_exists( 'BP_Notifications_Notification' ) ) {
		return array();
	}
	$event = communitykit_get_notification_event( 'reaction' );
	$rows  = BP_Notifications_Notification::get(
		array(
			'user_id'          => (int) $user_id,
			'component_name'   => $event ? $event['component'] : COMMUNITYKIT_NOTIFICATION_COMPONENT,
			'component_action' => $event ? $event['action'] : 'reaction',
			'is_new'           => 1,
		)
	);

	return array_values( array_unique( array_map( 'intval', wp_list_pluck( (array) $rows, 'item_id' ) ) ) );
}

/**
 * The reaction email (off by default; members switch it on in Settings >
 * Email).
 *
 * @since 1.5.0
 *
 * @return array{post_title: string, post_content: string, post_excerpt: string, description: string}
 */
function communitykit_reactions_email_schema() {
	return array(
		/* translators: do not remove {} brackets or translate its contents. */
		'post_title'   => __( '[{{{site.name}}}] {{actor.name}} reacted to your post', 'communitykit-for-buddypress' ),
		/* translators: do not remove {} brackets or translate its contents. */
		'post_content' => __( "<a href=\"{{{actor.url}}}\">{{actor.name}}</a> reacted {{reaction.emoji}} to your post:\n\n<blockquote>{{item.excerpt}}</blockquote>\n\n<a href=\"{{{item.url}}}\">Go to the post</a>.", 'communitykit-for-buddypress' ),
		/* translators: do not remove {} brackets or translate its contents. */
		'post_excerpt' => __( "{{actor.name}} reacted {{reaction.emoji}} to your post:\n\n{{item.excerpt}}\n\nGo to the post: {{{item.url}}}", 'communitykit-for-buddypress' ),
		'description'  => __( 'A member reacts to the recipient\'s post or reply.', 'communitykit-for-buddypress' ),
	);
}

/**
 * The tokens of the reaction email.
 *
 * @since 1.5.0
 *
 * @param array $delivery The delivery (event, recipient_id, actor_id, item_id, ...).
 * @return array<string, string>
 */
function communitykit_reactions_email_tokens( array $delivery ) {
	$activity = communitykit_reactions_activity( isset( $delivery['item_id'] ) ? (int) $delivery['item_id'] : 0 );
	$reaction = $activity ? communitykit_reactions_get( isset( $delivery['actor_id'] ) ? (int) $delivery['actor_id'] : 0, $activity ) : '';

	return array(
		'reaction.emoji' => communitykit_reactions_type( '' === $reaction ? 'like' : $reaction )['emoji'],
		'item.url'       => $activity ? bp_activity_get_permalink( (int) $activity->id, $activity ) : '',
		'item.excerpt'   => $activity ? wp_trim_words( wp_strip_all_tags( (string) $activity->content ), 30 ) : '',
	);
}
