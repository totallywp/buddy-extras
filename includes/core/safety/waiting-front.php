<?php
/**
 * Safety: what people see on the site of a post or reply that waits for a
 * moderator, or that a moderator refused: the mark after the time, the lines
 * under the text, and which buttons are left. Who sees such a post is decided
 * by the visibility layer; whoever this prints for may see it: its author, or
 * a moderator. The moderators' own buttons are Posting Rules', a module of
 * CommunityKit Pro.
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
 * Hooks the marks, the lines and the buttons. Called by
 * communitykit_waiting_setup(), while something can wait.
 *
 * @since 3.0.0
 * @access private
 */
function communitykit_waiting_front_setup() {
	// The mark. Of a post in the place of the audience's (15), whose mark
	// leaves out what waits.
	add_filter( 'bp_get_activity_action', 'communitykit_approval_post_mark', 15, 3 );
	add_filter( 'bp_nouveau_get_activity_comment_action', 'communitykit_approval_reply_mark' );
	add_action( 'bp_before_activity_comment', 'communitykit_approval_legacy_reply_mark', 99 );

	// The lines under the text, after a poll, a GIF or a link's card.
	add_action( 'bp_activity_entry_content', 'communitykit_approval_print_lines', 50 );
	add_filter( 'bp_activity_comment_content', 'communitykit_approval_reply_lines', 99, 2 );
	add_filter( 'bp_get_activity_css_class', 'communitykit_approval_css_class' );

	// The buttons.
	add_filter( 'bp_activity_can_comment', 'communitykit_approval_can_comment', 99 );
	add_filter( 'bp_activity_can_comment_reply', 'communitykit_approval_can_comment_reply', 99, 2 );
	add_filter( 'bp_activity_can_favorite', 'communitykit_approval_can_comment', 99 );
	// Everything is registered by then (30 at the latest), and not yet what
	// a suspended member may not press (99).
	add_action( 'bp_init', 'communitykit_approval_hide_actions', 98 );
}

/**
 * Loads the style: printed in the footer when the page has begun.
 *
 * @since 3.0.0
 * @access private
 */
function communitykit_waiting_enqueue_style() {
	wp_enqueue_style( 'communitykit_waiting', COMMUNITYKIT_URL . 'assets/css/waiting.css', array(), COMMUNITYKIT_VERSION );
}

/**
 * The state of a post or reply for the people who see it.
 *
 * @since 1.7.0
 *
 * @param int $activity_id Post or reply.
 * @return string `waiting`, `refused`, or '' for one that is simply there.
 */
function communitykit_approval_state( $activity_id ) {
	if ( (int) $activity_id <= 0 || ! communitykit_activity_is_waiting( (int) $activity_id ) ) {
		return '';
	}

	return null === communitykit_refused_details( (int) $activity_id ) ? 'waiting' : 'refused';
}

/**
 * The mark's words.
 *
 * @since 1.7.0
 *
 * @param int $activity_id Post or reply.
 * @return string Plain text, '' when it needs no mark.
 */
function communitykit_approval_mark_words( $activity_id ) {
	$words = array(
		'waiting' => __( 'Waiting for approval', 'communitykit-for-buddypress' ),
		'refused' => __( 'Not approved', 'communitykit-for-buddypress' ),
	);

	return $words[ communitykit_approval_state( $activity_id ) ] ?? '';
}

/**
 * The lines under the text of what waits or was refused: who sees it, and
 * for its author why it was refused.
 *
 * @since 1.7.0
 *
 * @param object $activity Post or reply (id, user_id).
 * @return string HTML, '' when there is nothing to say.
 */
function communitykit_approval_lines_html( $activity ) {
	$id    = (int) $activity->id;
	$state = communitykit_approval_state( $id );
	if ( '' === $state ) {
		return '';
	}

	$own = get_current_user_id() === (int) $activity->user_id;
	if ( 'waiting' === $state ) {
		$line = $own
			? __( 'Only you can see this until a moderator approves it.', 'communitykit-for-buddypress' )
			/* translators: %s: the author's name. */
			: sprintf( __( 'Only %s and the moderators can see this until a moderator approves it.', 'communitykit-for-buddypress' ), communitykit_safety_member_name( (int) $activity->user_id ) );

		return '<div class="communitykit-approval-lines"><p>' . esc_html( $line ) . '</p></div>';
	}

	$refused = communitykit_refused_details( $id );
	/* translators: %s: the reason ("Spam"). */
	$html = '<p>' . esc_html( sprintf( __( 'Reason: %s', 'communitykit-for-buddypress' ), communitykit_safety_reason_label( $refused['reason'] ) ) ) . '</p>';
	if ( '' !== $refused['message'] ) {
		/* translators: %s: what a moderator wrote. The quotation marks of your language. */
		$html .= '<p class="communitykit-approval-words">' . nl2br( esc_html( sprintf( _x( '“%s”', 'quote', 'communitykit-for-buddypress' ), $refused['message'] ) ) ) . '</p>';
	}
	$line = $own ? __( 'Only you can see this.', 'communitykit-for-buddypress' ) : __( 'Only its author and the moderators can see this.', 'communitykit-for-buddypress' );
	// Posting Rules removes it after a while; without Pro it stays.
	if ( function_exists( 'communitykit_approval_removed_day' ) ) {
		/* translators: %s: day and month ("16 January"). */
		$line .= ' ' . sprintf( __( 'It is removed on %s.', 'communitykit-for-buddypress' ), communitykit_approval_removed_day( $refused ) );
	}
	$html .= '<p>' . esc_html( $line ) . '</p>';

	return '<div class="communitykit-approval-lines is-refused">' . $html . '</div>';
}

/**
 * The entry that is being printed.
 *
 * @since 1.7.0
 * @access private
 *
 * @return object|null
 */
function communitykit_approval_current() {
	$activity = $GLOBALS['activities_template']->activity ?? null;

	return is_object( $activity ) && ! empty( $activity->id ) ? $activity : null;
}

/**
 * The mark after the time of a post.
 *
 * @since 1.7.0
 *
 * @param string               $action   HTML of the line.
 * @param object|null          $activity Activity.
 * @param array<string, mixed> $args     Arguments of bp_get_activity_action().
 * @return string
 */
function communitykit_approval_post_mark( $action, $activity = null, $args = array() ) {
	if ( ! is_object( $activity ) || empty( $activity->id ) || ! empty( $args['no_timestamp'] ) || '' === trim( (string) $action ) ) {
		return $action;
	}
	$words = communitykit_approval_mark_words( (int) $activity->id );
	if ( '' === $words ) {
		return $action;
	}

	// bp_activity_action() keeps only classes; the dot stays with the words.
	$mark = ' <span class="communitykit-approval-mark">·&nbsp;' . esc_html( $words ) . '</span>';

	// BuddyPress puts the line in a paragraph (wpautop, 10): inside it.
	if ( preg_match( '#</p>\s*$#', $action, $end, PREG_OFFSET_CAPTURE ) ) {
		return substr( $action, 0, $end[0][1] ) . $mark . substr( $action, $end[0][1] );
	}

	return $action . $mark;
}

/**
 * Prints the lines under a post.
 *
 * @since 1.7.0
 */
function communitykit_approval_print_lines() {
	$activity = communitykit_approval_current();
	$html     = $activity ? communitykit_approval_lines_html( $activity ) : '';
	if ( '' === $html ) {
		return;
	}

	communitykit_waiting_enqueue_style();
	echo wp_kses( $html, communitykit_allowed_html() );
}

/**
 * A class on the entry of what waits, for the styles.
 *
 * @since 1.7.0
 *
 * @param string $classes Classes.
 * @return string
 */
function communitykit_approval_css_class( $classes ) {
	$activity = communitykit_approval_current();
	$state    = $activity ? communitykit_approval_state( (int) $activity->id ) : '';

	return '' !== $state ? $classes . ' communitykit-is-' . $state : $classes;
}

/**
 * The mark after the time of a reply, in Nouveau: plain text, because the
 * template keeps only links and the time.
 *
 * @since 1.7.0
 *
 * @param string $action HTML of the line.
 * @return string
 */
function communitykit_approval_reply_mark( $action ) {
	$words = communitykit_approval_mark_words( (int) bp_get_activity_comment_id() );

	return '' !== $words ? $action . ' ·&nbsp;' . esc_html( $words ) : $action;
}

/**
 * The same with the Legacy pack, whose template prints the line with one
 * translated sentence and asks no filter: the mark goes behind that sentence,
 * for this reply only.
 *
 * @since 1.7.0
 */
function communitykit_approval_legacy_reply_mark() {
	// The sentence of an earlier reply whose template did not use it.
	communitykit_approval_legacy_sentence( '' );
	if ( communitykit_is_nouveau() ) {
		return;
	}
	$words = communitykit_approval_mark_words( (int) bp_get_activity_comment_id() );
	if ( '' !== $words ) {
		communitykit_approval_legacy_sentence( $words );
	}
}

/**
 * Keeps the mark for the Legacy pack's next "… replied …", '' to forget it.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string|null $set New words; null only asks.
 * @return string The words.
 */
function communitykit_approval_legacy_sentence( $set = null ) {
	static $words = '';

	if ( null !== $set ) {
		$words = $set;
		if ( '' !== $set ) {
			add_filter( 'gettext_buddypress', 'communitykit_approval_legacy_gettext', 99, 2 );
		} else {
			remove_filter( 'gettext_buddypress', 'communitykit_approval_legacy_gettext', 99 );
		}
	}

	return $words;
}

/**
 * Adds the mark to BuddyPress's sentence, once.
 *
 * @since 1.7.0
 *
 * @param string $translation Translated sentence.
 * @param string $text        Original.
 * @return string
 */
function communitykit_approval_legacy_gettext( $translation, $text ) {
	if ( '%1$s replied %2$s' !== $text ) {
		return $translation;
	}
	$words = communitykit_approval_legacy_sentence();
	communitykit_approval_legacy_sentence( '' );

	// It is the format of a printf().
	return $translation . " ·\u{00A0}" . str_replace( '%', '%%', $words );
}

/**
 * The lines under the text of a reply.
 *
 * @since 1.7.0
 *
 * @param string $content Text.
 * @param string $context `get` when a template prints it.
 * @return string
 */
function communitykit_approval_reply_lines( $content, $context = '' ) {
	$reply = 'get' === $context ? bp_activity_current_comment() : null;
	$html  = is_object( $reply ) && ! empty( $reply->id ) ? communitykit_approval_lines_html( $reply ) : '';
	if ( '' === $html ) {
		return $content;
	}
	communitykit_waiting_enqueue_style();

	return $content . $html;
}

/**
 * No Comment and no Like under a post that waits.
 *
 * @since 1.7.0
 *
 * @param bool $can Whether the button shows.
 * @return bool
 */
function communitykit_approval_can_comment( $can ) {
	$activity = $can ? communitykit_approval_current() : null;

	return $activity && '' !== communitykit_approval_state( (int) $activity->id ) ? false : $can;
}

/**
 * No Reply under a reply that waits.
 *
 * @since 1.7.0
 *
 * @param bool   $can     Whether the link shows.
 * @param object $comment Reply.
 * @return bool
 */
function communitykit_approval_can_comment_reply( $can, $comment = null ) {
	return $can && is_object( $comment ) && ! empty( $comment->id ) && '' !== communitykit_approval_state( (int) $comment->id ) ? false : $can;
}

/**
 * Takes this plugin's other buttons (and those of other plugins in the same
 * registry) away from what waits: its author can edit and delete it, a
 * moderator approve and refuse it.
 *
 * @since 1.7.0
 */
function communitykit_approval_hide_actions() {
	/**
	 * Filters the buttons under posts and replies (ids of
	 * communitykit_register_entry_action()) that also show on what waits for
	 * a moderator.
	 *
	 * @since 1.7.0
	 *
	 * @param string[] $ids Ids. Each still asks whether the member may.
	 */
	$stay = (array) apply_filters( 'communitykit_waiting_entry_actions', array( 'edit', 'approve', 'refuse' ) );
	foreach ( communitykit_entry_actions() as $id => $action ) {
		$posts = in_array( $id, $stay, true );
		if ( $posts && 'edit' !== $id ) {
			continue;
		}
		$show = $action['show'];
		$undo = $action['undo'];

		// What its author may change while it waits is a post, not a reply.
		$action['show'] = static function ( $activity, $user_id ) use ( $show, $posts ) {
			$state = communitykit_approval_state( (int) $activity->id );

			return ( '' === $state || ( $posts && 'waiting' === $state && 'activity_comment' !== $activity->type ) )
				&& ( $show ? (bool) call_user_func( $show, $activity, $user_id ) : $user_id > 0 );
		};
		if ( $undo ) {
			$action['undo'] = static function ( $activity, $user_id ) use ( $undo ) {
				return call_user_func( $undo, $activity, $user_id ) && '' === communitykit_approval_state( (int) $activity->id );
			};
		}
		communitykit_register_entry_action( $id, $action );
	}
}
