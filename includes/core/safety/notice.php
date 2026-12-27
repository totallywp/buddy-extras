<?php
/**
 * Safety: the sentences a member reads about a warning or a suspension.
 *
 * One place for them: the notice at the top of every page prints
 * communitykit_safety_notice_lines(), and the preview a moderator sees while
 * writing is filled from the same function and the same sentences
 * (moderation-forms.php), so the two cannot say different things.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sentences, with %s where something of the warning or the suspension
 * goes. The preview's script fills the same ones.
 *
 * @since 1.7.0
 *
 * @return array<string, string> Plain texts.
 */
function communitykit_safety_notice_sentences() {
	return array(
		'warned'          => __( 'A moderator sent you a warning.', 'communitykit-for-buddypress' ),
		/* translators: %s: day of the week, date and time. */
		'suspended_until' => __( 'Your account is suspended until %s.', 'communitykit-for-buddypress' ),
		'suspended_open'  => __( 'Your account is suspended until a moderator lifts the suspension.', 'communitykit-for-buddypress' ),
		/* translators: %s: the reason of a warning or a suspension ("Spam"). */
		'reason'          => __( 'Reason: %s', 'communitykit-for-buddypress' ),
		/* translators: %s: a moderator's message to a member, between quotation marks. */
		'message'         => _x( '“%s”', 'quote', 'communitykit-for-buddypress' ),
		'still_until'     => __( 'Until then you can read, but you cannot post, reply, react, send messages or add friends. Reporting, blocking and your account settings still work.', 'communitykit-for-buddypress' ),
		'still_open'      => __( 'While it lasts you can read, but you cannot post, reply, react, send messages or add friends. Reporting, blocking and your account settings still work.', 'communitykit-for-buddypress' ),
	);
}

/**
 * What a member reads about a warning or a suspension, line by line and in
 * this order. A line that has nothing to say is not there. Escape them.
 *
 * @since 1.7.0
 *
 * @param object|array $row Row of the table of warnings and suspensions (CommunityKit_Member_Actions::get(), communitykit_get_suspension()): kind, reason, message, object_type, object_id, date_end (UTC, null = no end).
 * @return array<string, string> `title`, `reason`, `message` (may have line breaks), `about`, `still` (only a suspension), `contact` (the site owner's line). Plain texts.
 */
function communitykit_safety_notice_lines( $row ) {
	$row       = (array) $row;
	$sentences = communitykit_safety_notice_sentences();
	$suspended = CommunityKit_Member_Actions::SUSPENSION === ( $row['kind'] ?? '' );
	$end       = (string) ( $row['date_end'] ?? '' );
	$reason    = (string) ( $row['reason'] ?? '' );
	$message   = (string) ( $row['message'] ?? '' );

	if ( ! $suspended ) {
		$title = $sentences['warned'];
	} else {
		$title = '' !== $end ? sprintf( $sentences['suspended_until'], communitykit_safety_date( $end, true ) ) : $sentences['suspended_open'];
	}

	return array_filter(
		array(
			'title'   => $title,
			'reason'  => '' !== $reason ? sprintf( $sentences['reason'], communitykit_safety_reason_label( $reason ) ) : '',
			'message' => '' !== $message ? sprintf( $sentences['message'], $message ) : '',
			'about'   => communitykit_safety_about_line( (string) ( $row['object_type'] ?? '' ), (int) ( $row['object_id'] ?? 0 ) ),
			'still'   => $suspended ? $sentences[ '' !== $end ? 'still_until' : 'still_open' ] : '',
			'contact' => trim( (string) communitykit_stored_setting( 'moderation_contact_line' ) ),
		),
		function ( $line ) {
			return '' !== $line;
		}
	);
}

/**
 * What a warning or a suspension is about, said to the member: "About your
 * post of 16 December: “Huge sale …”", "About your profile", or only "About
 * your post" when it is deleted.
 *
 * @since 1.7.0
 *
 * @param string $type Reportable type, '' for nothing.
 * @param int    $id   Object id.
 * @return string Plain text, '' for nothing.
 */
function communitykit_safety_about_line( $type, $id ) {
	$yours = array(
		'activity'         => _x( 'your post', 'about', 'communitykit-for-buddypress' ),
		'activity_comment' => _x( 'your reply', 'about', 'communitykit-for-buddypress' ),
		'member'           => _x( 'your profile', 'about', 'communitykit-for-buddypress' ),
		'group'            => _x( 'your group', 'about', 'communitykit-for-buddypress' ),
		'forum_topic'      => _x( 'your forum topic', 'about', 'communitykit-for-buddypress' ),
		'forum_reply'      => _x( 'your forum reply', 'about', 'communitykit-for-buddypress' ),
	)[ $type ] ?? '';
	if ( '' === $type ) {
		return '';
	}

	$thing = communitykit_safety_thing( $type, $id );
	if ( '' === $yours ) {
		/* translators: %s: the start of something a member made. */
		return '' !== $thing['text'] ? sprintf( __( 'About “%s”', 'communitykit-for-buddypress' ), communitykit_safety_shorten( $thing['text'], 60 ) ) : '';
	}
	if ( 'member' === $type || '' === $thing['text'] ) {
		/* translators: %s: "your profile", "your post". */
		return sprintf( __( 'About %s', 'communitykit-for-buddypress' ), $yours );
	}
	$text = communitykit_safety_shorten( $thing['text'], 60 );
	if ( '' === $thing['day'] ) {
		/* translators: 1: "your group", 2: the start of its text. */
		return sprintf( __( 'About %1$s: “%2$s”', 'communitykit-for-buddypress' ), $yours, $text );
	}

	/* translators: 1: "your post", 2: a day ("16 December"), 3: the start of its text. */
	return sprintf( __( 'About %1$s of %2$s: “%3$s”', 'communitykit-for-buddypress' ), $yours, $thing['day'], $text );
}

/**
 * The text of a reportable thing and the day it was written.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $type Reportable type.
 * @param int    $id   Object id.
 * @return array{text: string, day: string, gone: bool} Plain texts, '' for what is not known; `gone` when it is deleted.
 */
function communitykit_safety_thing( $type, $id ) {
	// The types of things are Reporting and Moderation's (CommunityKit Pro):
	// without it nothing is known, also not that it is gone.
	if ( ! function_exists( 'communitykit_reportable_load' ) || ! function_exists( 'communitykit_reportable_call' ) ) {
		return array(
			'text' => '',
			'day'  => '',
			'gone' => false,
		);
	}
	$thing = communitykit_reportable_load( $type, $id );
	if ( null === $thing ) {
		return array(
			'text' => '',
			'day'  => '',
			'gone' => true,
		);
	}

	// Activity entries and forum posts; a group's or a member's date says nothing here.
	$written = is_object( $thing ) ? (string) ( $thing->date_recorded ?? ( $thing->post_date_gmt ?? '' ) ) : '';
	$time    = '' !== $written ? (int) strtotime( $written . ' UTC' ) : 0;

	return array(
		'text' => (string) communitykit_reportable_call( $type, 'excerpt', $thing ),
		'day'  => $time > 0 ? communitykit_safety_short_day( $time ) : '',
		'gone' => false,
	);
}

/**
 * A day in the site's format, without the year when it is this year and the
 * year can be left out ("16 December", not "12-16").
 *
 * @since 1.7.0
 *
 * @param int $time Unix time.
 * @return string Plain text.
 */
function communitykit_safety_short_day( $time ) {
	$format = (string) get_option( 'date_format' );
	$short  = (string) preg_replace( '/[\s,]*[Yyo]$/', '', $format );
	// Only with the month as a word, and no words of the language around the year.
	if ( wp_date( 'Y' ) === wp_date( 'Y', $time ) && preg_match( '/[FM]/', $short ) && false === strpos( $short, '\\' ) ) {
		$format = $short;
	}

	return (string) wp_date( $format, $time );
}

/**
 * The start of a text, cut after a whole word.
 *
 * @since 1.7.0
 *
 * @param string $text   Plain text.
 * @param int    $length Most characters.
 * @return string
 */
function communitykit_safety_shorten( $text, $length ) {
	if ( mb_strlen( $text ) <= $length ) {
		return $text;
	}
	$start = mb_substr( $text, 0, $length );
	$cut   = (string) preg_replace( '/[\s,.!?:…]*\S*$/u', '', $start );

	return ( '' !== $cut ? $cut : $start ) . '…';
}
