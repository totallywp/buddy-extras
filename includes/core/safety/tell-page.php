<?php
/**
 * Safety: the page of one warning or suspension, where its notification and
 * its email lead: {member}/notifications/from-moderators/{id}/.
 *
 * It is a screen under the member's Notifications without a tab of its own,
 * because it is about one thing and reached by its address. It stays when the
 * member deletes the notification. Only the member can open it: a moderator
 * has the record on the Moderation page.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slug of the page under Notifications.
 */
const COMMUNITYKIT_SAFETY_PAGE_SLUG = 'from-moderators';

add_action( 'bp_setup_nav', 'communitykit_safety_page_read', 1 );
add_action( 'bp_screens', 'communitykit_safety_page_screen' );

/**
 * The address of the page of a warning or suspension.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @param int $id      Row id.
 * @return string '' without BuddyPress's Notifications component.
 */
function communitykit_safety_page_url( $user_id, $id ) {
	if ( ! communitykit_notifications_available() ) {
		return '';
	}

	return bp_members_get_user_url( $user_id, bp_members_get_path_chunks( array( bp_get_notifications_slug(), COMMUNITYKIT_SAFETY_PAGE_SLUG, array( (string) $id ) ) ) );
}

/**
 * Whether this request asks for such a page.
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function communitykit_safety_is_letter() {
	return bp_is_active( 'notifications' ) && bp_is_user() && bp_is_notifications_component() && bp_is_current_action( COMMUNITYKIT_SAFETY_PAGE_SLUG );
}

/**
 * The warning or suspension whose page this is, when it is the current
 * member's own.
 *
 * @since 1.7.0
 *
 * @return object|null
 */
function communitykit_safety_page_row() {
	if ( ! communitykit_safety_is_letter() || ! bp_is_my_profile() ) {
		return null;
	}

	return communitykit_safety_row_of( (int) bp_action_variable( 0 ), get_current_user_id() );
}

/**
 * Shows the page. Anybody else gets BuddyPress's "not found"; who is logged
 * out (the link in the email) logs in first.
 *
 * @since 1.7.0
 */
function communitykit_safety_page_screen() {
	if ( ! communitykit_safety_is_letter() ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		bp_core_no_access();
		return;
	}

	$user_id = get_current_user_id();
	$row     = communitykit_safety_page_row();
	if ( null === $row ) {
		bp_do_404();
		return;
	}

	// A suspension that another one replaced (lifted the moment that one was
	// written) did not end: show the one that runs.
	$running = communitykit_is_suspended( $user_id ) ? communitykit_stored_suspension( $user_id ) : null;
	if ( null !== $running && CommunityKit_Member_Actions::SUSPENSION === $row->kind && $row->id < $running['id'] && null !== $row->date_lifted ) {
		$newer = communitykit_safety_row_of( $running['id'], $user_id );
		if ( null !== $newer && abs( (int) strtotime( $newer->date_created ) - (int) strtotime( $row->date_lifted ) ) <= 5 ) {
			bp_core_redirect( communitykit_safety_page_url( $user_id, $newer->id ) );
		}
	}

	add_action( 'bp_template_title', 'communitykit_safety_page_title' );
	add_action( 'bp_template_content', 'communitykit_safety_page_content' );
	bp_core_load_template( array( 'members/single/plugins' ) );
}

/**
 * Opening the page reads its notification. Before BuddyPress counts the
 * unread ones for the menu of the profile.
 *
 * @since 1.7.0
 */
function communitykit_safety_page_read() {
	$row = communitykit_safety_page_row();
	if ( null === $row ) {
		return;
	}

	$events = CommunityKit_Member_Actions::WARNING === $row->kind ? array( 'member_warned' ) : array( 'member_suspended', 'suspension_lifted', 'suspension_ended' );
	foreach ( $events as $event ) {
		communitykit_notification_mark_read(
			$event,
			array(
				'user_id' => $row->user_id,
				'item_id' => $row->id,
			)
		);
	}
}

/**
 * When a suspension ended.
 *
 * @since 1.7.0
 * @access private
 *
 * @param object $row Row.
 * @return string UTC date, '' while it runs.
 */
function communitykit_safety_ended_on( $row ) {
	if ( null !== $row->date_lifted ) {
		return (string) $row->date_lifted;
	}

	return null !== $row->date_end && $row->date_end <= CommunityKit_Member_Actions::now() ? (string) $row->date_end : '';
}

/**
 * The heading of a warning's or suspension's page.
 *
 * @since 1.7.0
 *
 * @param object $row Row.
 * @return string Plain text.
 */
function communitykit_safety_page_heading( $row ) {
	$ended = CommunityKit_Member_Actions::SUSPENSION === $row->kind ? communitykit_safety_ended_on( $row ) : '';
	if ( '' !== $ended ) {
		/* translators: %s: date and time. */
		return sprintf( __( 'Your suspension ended on %s', 'communitykit-for-buddypress' ), communitykit_safety_date( $ended ) );
	}

	// The notice's first sentence, as a heading.
	return rtrim( communitykit_safety_notice_lines( $row )['title'], '.。' );
}

/**
 * Prints the heading.
 *
 * @since 1.7.0
 */
function communitykit_safety_page_title() {
	$row = communitykit_safety_page_row();
	if ( null !== $row ) {
		echo esc_html( communitykit_safety_page_heading( $row ) );
	}
}

/**
 * That and when a member pressed "I understand".
 *
 * @since 1.7.0
 *
 * @param object|null $row Row of a warning.
 * @return string Plain text, '' while it is open.
 */
function communitykit_safety_answered_sentence( $row ) {
	return null === $row || null === $row->date_seen ? '' : sprintf(
		/* translators: %s: date. */
		__( 'You pressed “I understand” on %s.', 'communitykit-for-buddypress' ),
		wp_date( (string) get_option( 'date_format' ), (int) strtotime( $row->date_seen . ' UTC' ) )
	);
}

/**
 * Prints the page.
 *
 * @since 1.7.0
 */
function communitykit_safety_page_content() {
	$row = communitykit_safety_page_row();
	if ( null !== $row ) {
		echo wp_kses( communitykit_safety_page_html( $row ), communitykit_allowed_html() );
	}
}

/**
 * A warning's or suspension's page under its heading.
 *
 * @since 1.7.0
 *
 * @param object $row Row.
 * @return string HTML.
 */
function communitykit_safety_page_html( $row ) {
	$warning = CommunityKit_Member_Actions::WARNING === $row->kind;
	$over    = ! $warning && '' !== communitykit_safety_ended_on( $row );
	/* translators: %s: date. */
	$sent = sprintf( __( 'Sent on %s.', 'communitykit-for-buddypress' ), wp_date( (string) get_option( 'date_format' ), (int) strtotime( $row->date_created . ' UTC' ) ) );
	$html = '<p class="communitykit-safety-muted">' . esc_html( $sent ) . '</p>'
		. implode( '', communitykit_safety_notice_paragraphs( get_object_vars( $row ), $over ? array( 'title', 'still' ) : array( 'title' ) ) );

	if ( $warning ) {
		$html    .= '<p>' . esc_html( communitykit_safety_warning_meaning( $row->user_id ) ) . '</p>';
		$answered = communitykit_safety_answered_sentence( $row );
		if ( '' !== $answered ) {
			$html .= '<p class="communitykit-safety-muted">' . esc_html( $answered ) . '</p>';
		} elseif ( (int) get_user_meta( $row->user_id, COMMUNITYKIT_WARNING_META, true ) === $row->id ) {
			// Warnings are answered oldest first: a later one has no button yet.
			$html .= communitykit_safety_understand_form( $row->id );
		}
	}

	return '<div class="communitykit-safety-page communitykit-safety-page--' . esc_attr( communitykit_ui_flavour() ) . '">' . $html
		. '<p><a href="' . esc_url( bp_get_notifications_permalink( $row->user_id ) ) . '">' . esc_html__( 'Back to your notifications', 'communitykit-for-buddypress' ) . '</a></p></div>';
}
