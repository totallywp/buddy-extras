<?php
/**
 * Following: the `follow` notification (roadmap FOL-06 / NTF-04), on the
 * notifications service (includes/core/notifications/).
 *
 * Item and secondary item are both the follower, so one member's follows
 * of the same member never stack, grouping reads the actor, and "delete by
 * actor" finds them. Web and email on by default; the email has a Yes/No
 * on Settings > Email (the service prints it while the module is active).
 *
 * Registered whether or not the module is on, so the notifications of a
 * deleted follower go too; the service shows and sends them only while
 * the module is active.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BuddyPress email type of the follow email.
 */
const BUDDY_EXTRAS_FOLLOWING_EMAIL = 'buddy-extras-follow';

/**
 * Registers the event.
 *
 * @since 1.5.0
 */
function buddy_extras_following_register_notification() {
	if ( ! function_exists( 'buddy_extras_register_notification' ) || null !== buddy_extras_get_notification_event( 'follow' ) ) {
		return;
	}

	buddy_extras_register_notification(
		'follow',
		array(
			'module'       => 'following',
			'label'        => function () {
				return __( 'A member starts following you', 'buddy-extras' );
			},
			'format'       => 'buddy_extras_following_notification_text',
			'group'        => true,
			'context'      => 'follow',
			'email'        => BUDDY_EXTRAS_FOLLOWING_EMAIL,
			'email_schema' => 'buddy_extras_following_email_schema',
			'email_tokens' => 'buddy_extras_following_email_tokens',
			'default'      => array(
				'web'   => true,
				'email' => true,
			),
		)
	);
}

/**
 * The text and link of a follow notification: "A started following you",
 * grouped "A, B and 3 others started following you", linking to the
 * member's Followers tab.
 *
 * @since 1.5.0
 *
 * @param array $n See buddy_extras_notification_format().
 * @return array{text: string, link: string}
 */
function buddy_extras_following_notification_text( array $n ) {
	$actors = ! empty( $n['actors'] ) ? array_map( 'intval', (array) $n['actors'] ) : array( (int) $n['actor_id'] );
	$total  = max( count( $actors ), (int) $n['total'] );
	$names  = buddy_extras_notification_actors_text( $actors, $total );

	/* translators: %s: a member's name, or several ("A, B and 3 others"). */
	$text = sprintf( __( '%s started following you', 'buddy-extras' ), $names );

	$recipient = ! empty( $n['recipient_id'] ) ? (int) $n['recipient_id'] : get_current_user_id();
	$link      = $recipient > 0 && function_exists( 'buddy_extras_following_tab_url' ) ? buddy_extras_following_tab_url( $recipient, 'followers' ) : '';
	if ( '' === $link && $recipient > 0 ) {
		$link = bp_members_get_user_url( $recipient, bp_members_get_path_chunks( array( 'followers' ) ) );
	}

	/**
	 * Filters a follow notification's text and link.
	 *
	 * @since 1.5.0
	 *
	 * @param array $result `text` (plain) and `link`.
	 * @param array $n      The notification (see buddy_extras_notification_format()).
	 */
	return (array) apply_filters(
		'buddy_extras_following_notification',
		array(
			'text' => $text,
			'link' => $link,
		),
		$n
	);
}

/**
 * The follow email's post (installed by the service at first send).
 *
 * @since 1.5.0
 *
 * @return array
 */
function buddy_extras_following_email_schema() {
	return array(
		/* translators: do not remove {} brackets or translate its contents. */
		'post_title'   => __( '[{{{site.name}}}] {{actor.name}} is now following you', 'buddy-extras' ),
		/* translators: do not remove {} brackets or translate its contents. */
		'post_content' => __( '<a href="{{{actor.url}}}">{{actor.name}}</a> is now following you.', 'buddy-extras' ) . "\n\n" . __( '<a href="{{{followers.url}}}">See who follows you</a>.', 'buddy-extras' ),
		/* translators: do not remove {} brackets or translate its contents. */
		'post_excerpt' => __( "{{actor.name}} is now following you.\n\nTo see their profile: {{{actor.url}}}\n\nTo see who follows you: {{{followers.url}}}", 'buddy-extras' ),
		'description'  => __( 'A member starts following another member.', 'buddy-extras' ),
	);
}

/**
 * The follow email's tokens (`actor.name`, `actor.url` and
 * `notifications.url` come from the service).
 *
 * @since 1.5.0
 *
 * @param array $delivery The delivery.
 * @return array
 */
function buddy_extras_following_email_tokens( array $delivery ) {
	$recipient = (int) $delivery['recipient_id'];

	return array(
		'followers.url' => function_exists( 'buddy_extras_following_tab_url' ) ? buddy_extras_following_tab_url( $recipient, 'followers' ) : bp_members_get_user_url( $recipient ),
		'actor.url'     => bp_members_get_user_url( (int) $delivery['actor_id'] ),
	);
}

/**
 * Tells a member someone follows them.
 *
 * @since 1.5.0
 *
 * @param int $follower_id Follower.
 * @param int $followed_id Member followed.
 * @return bool
 */
function buddy_extras_following_notify( $follower_id, $followed_id ) {
	if ( ! function_exists( 'buddy_extras_notify' ) ) {
		return false;
	}

	return buddy_extras_notify(
		'follow',
		(int) $followed_id,
		array(
			'actor_id'          => (int) $follower_id,
			'item_id'           => (int) $follower_id,
			'secondary_item_id' => (int) $follower_id,
		)
	);
}

/**
 * Removes the notification of a follow that ended.
 *
 * @since 1.5.0
 *
 * @param int $follower_id Follower.
 * @param int $followed_id Member followed.
 */
function buddy_extras_following_unnotify( $follower_id, $followed_id ) {
	if ( function_exists( 'buddy_extras_notification_delete' ) ) {
		buddy_extras_notification_delete(
			'follow',
			array(
				'user_id'  => (int) $followed_id,
				'actor_id' => (int) $follower_id,
			)
		);
	}
}

/**
 * Marks a member's follow notifications read (they look at their
 * Followers tab).
 *
 * @since 1.5.0
 *
 * @param int $user_id Member.
 */
function buddy_extras_following_mark_read( $user_id ) {
	if ( (int) $user_id > 0 && function_exists( 'buddy_extras_notification_mark_read' ) ) {
		buddy_extras_notification_mark_read( 'follow', array( 'user_id' => (int) $user_id ) );
	}
}
