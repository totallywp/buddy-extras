<?php
/**
 * Safety: tells a member about a warning and a suspension, with a
 * notification and an email that both lead to a page of their own
 * (tell-page.php).
 *
 * These are extra: the notice at the top of every page (tell-notice.php) is
 * what a member cannot miss, also without BuddyPress's notifications.
 *
 * | When | Notification | Email |
 * | --- | --- | --- |
 * | warned | yes | yes |
 * | suspended | yes | yes |
 * | a moderator lifts the suspension | yes | yes |
 * | the suspension ends by itself | yes, dated at its end | no |
 *
 * They are sent by nobody (actor 0), so that blocking a moderator does not
 * drop them, and cannot be switched off (`required`).
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'buddy_extras_member_warned', 'buddy_extras_safety_tell_warned', 10, 2 );
add_action( 'buddy_extras_member_suspended', 'buddy_extras_safety_tell_suspended', 10, 3 );
add_action( 'buddy_extras_suspension_lifted', 'buddy_extras_safety_tell_lifted', 10, 2 );
add_action( 'buddy_extras_suspension_ended', 'buddy_extras_safety_tell_ended', 10, 3 );

buddy_extras_safety_register_notifications();

/**
 * Registers the four events.
 *
 * @since 1.7.0
 * @access private
 */
function buddy_extras_safety_register_notifications() {
	$events = array(
		'member_warned'     => array(
			'label' => function () {
				return __( 'A moderator sends you a warning', 'buddy-extras' );
			},
			'email' => 'buddy-extras-member-warned',
		),
		'member_suspended'  => array(
			'label' => function () {
				return __( 'A moderator suspends your account', 'buddy-extras' );
			},
			'email' => 'buddy-extras-member-suspended',
		),
		'suspension_lifted' => array(
			'label' => function () {
				return __( 'A moderator lifts your suspension', 'buddy-extras' );
			},
			'email' => 'buddy-extras-suspension-lifted',
		),
		'suspension_ended'  => array(
			'label' => function () {
				return __( 'Your suspension ends', 'buddy-extras' );
			},
			'email' => null,
		),
	);

	foreach ( $events as $event => $args ) {
		buddy_extras_register_notification(
			$event,
			array(
				'label'        => $args['label'],
				'format'       => 'buddy_extras_safety_notification_text',
				'required'     => true,
				'email'        => $args['email'],
				'email_schema' => function () use ( $event ) {
					return buddy_extras_safety_email_schema( $event );
				},
				'email_tokens' => 'buddy_extras_safety_email_tokens',
			)
		);
	}
}

/*
 * ---------------------------------------------------------------------------
 * When
 * ---------------------------------------------------------------------------
 */

/**
 * Sends one of the events.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $event   Event id.
 * @param int    $user_id Member.
 * @param int    $id      Row of the warning or suspension.
 * @param int    $date    When it happened, unix time; 0 = now.
 */
function buddy_extras_safety_tell( $event, $user_id, $id, $date = 0 ) {
	// A suspension ends at the first look at the member, which can be before
	// BuddyPress knows its tables in this request.
	if ( ! did_action( 'bp_setup_globals' ) ) {
		add_action(
			'bp_setup_globals',
			function () use ( $event, $user_id, $id, $date ) {
				buddy_extras_safety_tell( $event, $user_id, $id, $date );
			},
			100
		);
		return;
	}

	if ( 'suspension_lifted' === $event || 'suspension_ended' === $event ) {
		// Over: that it began is no news any more.
		buddy_extras_notification_mark_read( 'member_suspended', array( 'user_id' => $user_id ) );
	}

	// The email in the site's language, not in that of the moderator at work.
	$locale   = get_locale();
	$switched = determine_locale() !== $locale && switch_to_locale( $locale );

	buddy_extras_notify(
		$event,
		$user_id,
		array(
			'actor_id' => 0,
			'item_id'  => $id,
			'date'     => $date,
		)
	);

	if ( $switched ) {
		restore_previous_locale();
	}
}

/**
 * A member was warned.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @param int $id      Row of the warning.
 */
function buddy_extras_safety_tell_warned( $user_id, $id ) {
	buddy_extras_safety_tell( 'member_warned', $user_id, $id );
}

/**
 * A member was suspended. What was said about earlier suspensions goes: "until
 * 24 December" and "Welcome back" are no longer true.
 *
 * @since 1.7.0
 *
 * @param int   $user_id Member.
 * @param int   $id      Row of the suspension.
 * @param array $args    See buddy_extras_suspend_member(); `replaced` is the row it replaced.
 */
function buddy_extras_safety_tell_suspended( $user_id, $id, $args = array() ) {
	if ( ! empty( $args['replaced'] ) ) {
		buddy_extras_notification_delete(
			'member_suspended',
			array(
				'user_id' => $user_id,
				'item_id' => (int) $args['replaced'],
			)
		);
	}
	foreach ( array( 'suspension_lifted', 'suspension_ended' ) as $event ) {
		buddy_extras_notification_delete( $event, array( 'user_id' => $user_id ) );
	}

	buddy_extras_safety_tell( 'member_suspended', $user_id, $id );
}

/**
 * A moderator lifted a suspension.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @param int $id      Row of the suspension.
 */
function buddy_extras_safety_tell_lifted( $user_id, $id ) {
	buddy_extras_safety_tell( 'suspension_lifted', $user_id, $id );
}

/**
 * A suspension ended by itself: the notification only, dated at its end.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @param int $id      Row of the suspension.
 * @param int $ended   When it ended, unix time.
 */
function buddy_extras_safety_tell_ended( $user_id, $id, $ended ) {
	buddy_extras_safety_tell( 'suspension_ended', $user_id, $id, (int) $ended );
}

/*
 * ---------------------------------------------------------------------------
 * The words
 * ---------------------------------------------------------------------------
 */

/**
 * The row of a warning or suspension when it is this member's.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int $id      Row id.
 * @param int $user_id Member.
 * @return object|null
 */
function buddy_extras_safety_row_of( $id, $user_id ) {
	$row = Buddy_Extras_Member_Actions::get( (int) $id );

	return null !== $row && $user_id > 0 && (int) $user_id === $row->user_id ? $row : null;
}

/**
 * The day a suspension ends ("24 December").
 *
 * @since 1.7.0
 * @access private
 *
 * @param object $row Row with an end.
 * @return string
 */
function buddy_extras_safety_end_day( $row ) {
	return buddy_extras_gate_ui_day( (int) strtotime( $row->date_end . ' UTC' ) );
}

/**
 * The text and the link of the four notifications.
 *
 * @since 1.7.0
 *
 * @param array $n See buddy_extras_notification_format().
 * @return array{text: string, link: string}
 */
function buddy_extras_safety_notification_text( array $n ) {
	$user_id = (int) $n['recipient_id'];
	$row     = buddy_extras_safety_row_of( (int) $n['item_id'], $user_id );
	$total   = max( 1, (int) $n['total'] );
	$reason  = null !== $row && '' !== $row->reason ? buddy_extras_safety_reason_label( $row->reason ) : '';
	$link    = null !== $row ? buddy_extras_safety_page_url( $user_id, $row->id ) : '';

	if ( 'member_warned' === $n['event'] ) {
		if ( $total > 1 ) {
			return array(
				/* translators: %s: number of warnings. */
				'text' => sprintf( _n( 'The moderators sent you %s warning', 'The moderators sent you %s warnings', $total, 'buddy-extras' ), number_format_i18n( $total ) ),
				'link' => '',
			);
		}

		/* translators: %s: the reason ("Spam"). */
		$text = '' !== $reason ? sprintf( __( 'A moderator sent you a warning: %s', 'buddy-extras' ), $reason ) : __( 'A moderator sent you a warning', 'buddy-extras' );
	} elseif ( 'member_suspended' === $n['event'] ) {
		if ( null !== $row && '' !== $reason && null !== $row->date_end ) {
			/* translators: 1: day and month ("24 December"), 2: the reason ("Spam"). */
			$text = sprintf( __( 'A moderator suspended your account until %1$s: %2$s', 'buddy-extras' ), buddy_extras_safety_end_day( $row ), $reason );
		} elseif ( '' !== $reason ) {
			/* translators: %s: the reason ("Spam"). */
			$text = sprintf( __( 'A moderator suspended your account: %s', 'buddy-extras' ), $reason );
		} else {
			$text = __( 'A moderator suspended your account', 'buddy-extras' );
		}
	} else {
		$text = __( 'Your suspension has ended. Welcome back.', 'buddy-extras' );
	}

	return array(
		'text' => $text,
		'link' => $link,
	);
}

/**
 * The sentences under a warning: what it changes for the member, which is
 * nothing. A suspended member cannot post, so they do not read that they can.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @return string Plain text.
 */
function buddy_extras_safety_warning_meaning( $user_id ) {
	$nobody = __( 'Nobody else sees this warning.', 'buddy-extras' );

	return buddy_extras_is_suspended( $user_id ) ? $nobody : __( 'You can post as usual.', 'buddy-extras' ) . ' ' . $nobody;
}

/**
 * The email of an event as BuddyPress stores it (Emails in wp-admin), where
 * the site can change it.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $event Event id.
 * @return array{post_title: string, post_content: string, post_excerpt: string, description: string}
 */
function buddy_extras_safety_email_schema( $event ) {
	if ( 'member_suspended' === $event ) {
		// Subject and first sentence are whole tokens: with or without an end.
		$title       = '[{{{site.name}}}] {{{moderation.subject}}}';
		$html        = "{{moderation.intro}}\n\n{{moderation.details}}";
		$text        = "{{{moderation.intro}}}\n\n{{{moderation.details}}}";
		$description = __( 'A moderator suspended the account of the recipient.', 'buddy-extras' );
	} elseif ( 'suspension_lifted' === $event ) {
		/* translators: do not remove {{{site.name}}}. */
		$title = __( '[{{{site.name}}}] Your suspension has ended', 'buddy-extras' );
		/* translators: do not remove {{site.name}} and {{moderation.details}}. */
		$html = __( "Your suspension has ended. Welcome back.\n\nA moderator of {{site.name}} lifted it. You can take part again.\n\n{{moderation.details}}", 'buddy-extras' );
		/* translators: keep the words in curly brackets as they are. */
		$text        = __( "Your suspension has ended. Welcome back.\n\nA moderator of {{{site.name}}} lifted it. You can take part again.\n\n{{{moderation.details}}}", 'buddy-extras' );
		$description = __( 'A moderator lifted the suspension of the recipient.', 'buddy-extras' );
	} else {
		/* translators: do not remove {{{site.name}}}. */
		$title = __( '[{{{site.name}}}] A moderator sent you a warning', 'buddy-extras' );
		/* translators: do not remove {{site.name}} and {{moderation.details}}. */
		$html = __( "A moderator of {{site.name}} sent you a warning.\n\n{{moderation.details}}", 'buddy-extras' );
		/* translators: keep the words in curly brackets as they are. */
		$text        = __( "A moderator of {{{site.name}}} sent you a warning.\n\n{{{moderation.details}}}", 'buddy-extras' );
		$description = __( 'A moderator sent the recipient a warning.', 'buddy-extras' );
	}

	return array(
		'post_title'   => $title,
		/* translators: do not remove the link around the words. */
		'post_content' => $html . "\n\n" . __( '<a href="{{{moderation.url}}}">Read it on the site</a>', 'buddy-extras' ),
		// The HTML template greets by itself.
		/* translators: keep the words in curly brackets as they are. */
		'post_excerpt' => __( 'Hi {{{recipient.name}}},', 'buddy-extras' ) . "\n\n" . $text . "\n\n" . __( 'Read it on the site: {{{moderation.url}}}', 'buddy-extras' ),
		'description'  => $description,
	);
}

/**
 * What an email's tokens stand for. Plain text: the HTML version escapes it.
 *
 * @since 1.7.0
 *
 * @param array $delivery See buddy_extras_notification_deliver().
 * @return array<string, string>
 */
function buddy_extras_safety_email_tokens( array $delivery ) {
	$user_id = (int) $delivery['recipient_id'];
	$row     = buddy_extras_safety_row_of( (int) $delivery['item_id'], $user_id );
	if ( null === $row ) {
		return array();
	}

	$lines   = buddy_extras_safety_notice_lines( $row );
	$contact = $lines['contact'] ?? '';
	$site    = wp_specialchars_decode( (string) bp_get_option( 'blogname' ), ENT_QUOTES );
	$tokens  = array( 'moderation.url' => buddy_extras_safety_page_url( $user_id, $row->id ) );
	unset( $lines['title'], $lines['contact'] );

	if ( 'suspension_lifted' === $delivery['event'] ) {
		$lines = array();
	} elseif ( 'member_warned' === $delivery['event'] ) {
		$lines[] = buddy_extras_safety_warning_meaning( $user_id ) . ' ' . __( 'It stays at the top of the site until you press “I understand”.', 'buddy-extras' );
	} elseif ( null !== $row->date_end ) {
		/* translators: %s: day and month ("24 December"). */
		$tokens['moderation.subject'] = sprintf( __( 'Your account is suspended until %s', 'buddy-extras' ), buddy_extras_safety_end_day( $row ) );
		/* translators: 1: name of the site, 2: day of the week, date and time. */
		$tokens['moderation.intro'] = sprintf( __( 'A moderator of %1$s suspended your account until %2$s.', 'buddy-extras' ), $site, buddy_extras_safety_date( $row->date_end, true ) );
	} else {
		$tokens['moderation.subject'] = __( 'Your account is suspended', 'buddy-extras' );
		/* translators: %s: name of the site. */
		$tokens['moderation.intro'] = sprintf( __( 'A moderator of %s suspended your account until a moderator lifts the suspension.', 'buddy-extras' ), $site );
	}

	if ( '' !== $contact ) {
		$lines[] = $contact;
	}
	$tokens['moderation.details'] = implode( "\n\n", $lines );

	return $tokens;
}
