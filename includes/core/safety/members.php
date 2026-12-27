<?php
/**
 * Safety: who is who, who may act on whom, and the words for members and
 * dates that every safety screen uses.
 *
 * An administrator has bp_moderate (or is a super admin); a moderator has
 * communitykit_moderate, which every administrator and the roles of the
 * setting `moderation_roles` have while Reporting and Moderation is on.
 * Nobody acts on an administrator or on themselves; only an administrator
 * acts on a moderator. Warning and suspending are CommunityKit Pro's.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a member is a moderator or an administrator: never suspended in
 * effect, never new, never limited. Asked when a state is read, so somebody
 * who becomes a moderator later counts at once.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @return bool
 */
function communitykit_member_is_moderator( $user_id ) {
	$user_id = (int) $user_id;

	// The capability's name, not its constant: the module that defines it loads later.
	return $user_id > 0 && ( communitykit_member_is_administrator( $user_id ) || user_can( $user_id, 'communitykit_moderate' ) );
}

/**
 * Whether a moderator may warn or suspend a member, or lift their
 * suspension; else the sentence that says why not. Warning and suspending
 * are CommunityKit Pro's, which adds its switches with the filter
 * communitykit_moderation_can_act.
 *
 * An administrator may always lift, also while suspensions or the whole
 * module are off, and without Pro. Code that acts for nobody (a rule,
 * WP-CLI) passes 0: it needs no capability, but cannot act on a moderator
 * either.
 *
 * @since 1.7.0
 * @since 4.0.0 The switches come from the filter communitykit_moderation_can_act.
 *
 * @param int      $member_id    Member.
 * @param int|null $moderator_id Who acts; null = the current user, 0 = a rule.
 * @param string   $what         `warn`, `suspend` or `lift`.
 * @return true|WP_Error
 */
function communitykit_moderation_can_act_on( $member_id, $moderator_id = null, $what = 'warn' ) {
	$member_id    = (int) $member_id;
	$rule         = null !== $moderator_id && 0 === (int) $moderator_id;
	$moderator_id = null === $moderator_id ? get_current_user_id() : (int) $moderator_id;
	$member       = $member_id > 0 ? get_userdata( $member_id ) : false;

	if ( ! $member ) {
		return new WP_Error( 'communitykit_act_gone', __( 'This member does not exist.', 'communitykit-for-buddypress' ) );
	}
	if ( ! $rule && ! communitykit_member_is_moderator( $moderator_id ) ) {
		return new WP_Error( 'communitykit_act_cap', __( 'Sorry, you are not allowed to moderate.', 'communitykit-for-buddypress' ) );
	}
	if ( $member_id === $moderator_id ) {
		return new WP_Error( 'communitykit_act_self', __( 'This is your own record. You cannot warn or suspend yourself.', 'communitykit-for-buddypress' ) );
	}

	$administrator = ! $rule && communitykit_member_is_administrator( $moderator_id );
	if ( 'lift' === $what && ( $administrator || $rule ) ) {
		return true;
	}
	if ( communitykit_member_is_administrator( $member_id ) ) {
		/* translators: %s: name of a member. */
		return new WP_Error( 'communitykit_act_administrator', sprintf( __( '%s is an administrator. Nobody can warn or suspend an administrator.', 'communitykit-for-buddypress' ), $member->display_name ) );
	}
	if ( ! $administrator && communitykit_member_is_moderator( $member_id ) ) {
		/* translators: %s: name of a member. */
		return new WP_Error( 'communitykit_act_moderator', sprintf( __( '%s is a moderator. Only an administrator can warn or suspend a moderator.', 'communitykit-for-buddypress' ), $member->display_name ) );
	}

	$allowed = 'lift' === $what ? new WP_Error( 'communitykit_act_off', __( 'Only an administrator can lift a suspension on this site.', 'communitykit-for-buddypress' ) ) : true;

	/**
	 * Filters whether a moderator may warn or suspend a member, or lift
	 * their suspension, once who acts on whom has been checked: the module
	 * that warns and suspends (Reporting and Moderation) adds its switches.
	 * An administrator who lifts, and a rule that lifts, never get here.
	 *
	 * @since 4.0.0
	 *
	 * @param true|WP_Error $allowed      True, or the sentence that says why not (for a moderator who lifts).
	 * @param int           $member_id    Member.
	 * @param int           $moderator_id Who acts, 0 = a rule.
	 * @param string        $what         `warn`, `suspend` or `lift`.
	 */
	return apply_filters( 'communitykit_moderation_can_act', $allowed, $member_id, $rule ? 0 : $moderator_id, $what );
}

/**
 * A member's name on the moderators' side; "Deleted member" for an account
 * that is gone (or 0).
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @return string Plain text.
 */
function communitykit_safety_member_name( $user_id ) {
	$user = (int) $user_id > 0 ? get_userdata( (int) $user_id ) : false;

	return $user ? $user->display_name : __( 'Deleted member', 'communitykit-for-buddypress' );
}

/**
 * The name of who did something: "A rule" for 0.
 *
 * @since 1.7.0
 *
 * @param int $actor_id Who.
 * @return string Plain text.
 */
function communitykit_safety_actor_name( $actor_id ) {
	return 0 === (int) $actor_id ? __( 'A rule', 'communitykit-for-buddypress' ) : communitykit_safety_member_name( $actor_id );
}

/**
 * The label of a reason; its key when the site removed that reason.
 *
 * @since 1.7.0
 *
 * @param string $reason Key.
 * @return string Plain text.
 */
function communitykit_safety_reason_label( $reason ) {
	return (string) ( communitykit_moderation_reasons()[ $reason ] ?? $reason );
}

/**
 * A moment in the site's own date and time format and time zone.
 *
 * @since 1.7.0
 *
 * @param int|string $date    Unix time, or a UTC date from the tables.
 * @param bool       $weekday With the day of the week in front ("Thursday ..."), unless the site's format has one.
 * @return string
 */
function communitykit_safety_date( $date, $weekday = false ) {
	$time   = is_string( $date ) && ! is_numeric( $date ) ? (int) strtotime( $date . ' UTC' ) : (int) $date;
	$format = communitykit_safety_date_format( $weekday );

	/* translators: 1: date, 2: time. */
	return sprintf( _x( '%1$s, %2$s', 'date and time', 'communitykit-for-buddypress' ), wp_date( $format, $time ), wp_date( (string) get_option( 'time_format' ), $time ) );
}

/**
 * The site's date format, with the day of the week in front when asked and
 * when it has none. On its own for a script that writes the same dates.
 *
 * @since 1.7.0
 *
 * @param bool $weekday With the day of the week.
 * @return string PHP date format.
 */
function communitykit_safety_date_format( $weekday = false ) {
	$format = (string) get_option( 'date_format' );

	return $weekday && ! preg_match( '/(?<!\\\\)[lD]/', $format ) ? 'l ' . $format : $format;
}

/**
 * The note on Features while nobody can suspend: how many members still are.
 *
 * @since 1.7.0
 * @access private
 *
 * @return string Plain text, '' when nobody is suspended.
 */
function communitykit_moderation_running_note() {
	$count = CommunityKit_Member_Actions::running_count();

	return $count > 0 ? sprintf(
		/* translators: %s: number of members. */
		_n( '%s member is suspended. Suspensions keep running when this is off; an administrator can lift them from the member\'s page in Users.', '%s members are suspended. Suspensions keep running when this is off; an administrator can lift them from the member\'s page in Users.', $count, 'communitykit-for-buddypress' ),
		number_format_i18n( $count )
	) : '';
}
