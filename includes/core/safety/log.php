<?php
/**
 * Safety: the moderation log.
 *
 * Who did what to whom, as ids; names are looked up when a line is shown.
 * Refusals of a limit are not logged: one script could write thousands of
 * lines. Reading the log, and deleting old lines by the setting "Keep the log
 * for", are CommunityKit Pro's (Reporting and Moderation); export and erasure
 * of a member's lines are here (personal-data.php).
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron event of the daily cleanup, which CommunityKit Pro schedules and runs
 * (CommunityKit_Plugin::deactivate() and uninstall.php stop it).
 */
const COMMUNITYKIT_LOG_CLEANUP_HOOK = 'communitykit_log_cleanup';

/**
 * Every event, with its label, in the order the log's filter shows them.
 *
 * @since 1.7.0
 *
 * @return array<string, string> Key (stored) => label.
 */
function communitykit_moderation_log_events() {
	return array(
		'warned'            => __( 'Warned', 'communitykit-for-buddypress' ),
		'suspended'         => __( 'Suspended', 'communitykit-for-buddypress' ),
		'suspension_lifted' => __( 'Lifted the suspension', 'communitykit-for-buddypress' ),
		'suspension_ended'  => __( 'Suspension ended', 'communitykit-for-buddypress' ),
		'post_approved'     => __( 'Approved a post', 'communitykit-for-buddypress' ),
		'post_refused'      => __( 'Refused a post', 'communitykit-for-buddypress' ),
		'approval_on'       => __( 'Put on approval', 'communitykit-for-buddypress' ),
		'approval_off'      => __( 'Took off approval', 'communitykit-for-buddypress' ),
		'trusted'           => __( 'Trusted early', 'communitykit-for-buddypress' ),
		'reports_resolved'  => __( 'Resolved reports', 'communitykit-for-buddypress' ),
		'reports_dismissed' => __( 'Dismissed reports', 'communitykit-for-buddypress' ),
		'reports_closed'    => __( 'Closed reports: deleted', 'communitykit-for-buddypress' ),
		'post_deleted'      => __( 'Deleted a post', 'communitykit-for-buddypress' ),
		'post_spammed'      => __( 'Marked as spam', 'communitykit-for-buddypress' ),
		'post_held'         => __( 'Held a post', 'communitykit-for-buddypress' ),
	);
}

/**
 * Whether the log is written. The one place that decides. Without CommunityKit
 *  Pro it is: the only lines are then those of what happens here (a
 * suspension lifted or ended, posts published). Pro writes it while members
 * can be warned or suspended, or Posting Rules is on.
 *
 * @since 1.7.0
 * @since 4.0.0 Filtered; on without Pro.
 *
 * @return bool
 */
function communitykit_moderation_log_enabled() {
	/**
	 * Filters whether the moderation log is written.
	 *
	 * @since 4.0.0
	 *
	 * @param bool $enabled Default true.
	 */
	return (bool) apply_filters( 'communitykit_moderation_log_enabled', true );
}

/**
 * Writes a line to the log. Does nothing while the log is off.
 *
 * @since 1.7.0
 *
 * @param string $event One of communitykit_moderation_log_events().
 * @param array  $args {
 *     The line.
 *
 *     @type int        $actor_id    Who did it; default the current user, 0 = a rule.
 *     @type int        $user_id     Whom it is about.
 *     @type string     $object_type The thing it is about (a reportable type), or ''.
 *     @type int        $object_id   Its id.
 *     @type int        $related_id  The row behind it: the warning or suspension, or the first report.
 *     @type string     $note        For moderators.
 *     @type int|string $date        When, if not now: unix time or a UTC date.
 * }
 * @return int Line id; 0 when nothing was written.
 */
function communitykit_moderation_log( $event, $args = array() ) {
	if ( ! array_key_exists( (string) $event, communitykit_moderation_log_events() ) || ! communitykit_moderation_log_enabled() ) {
		return 0;
	}

	$args = wp_parse_args(
		$args,
		array(
			'actor_id'    => get_current_user_id(),
			'user_id'     => 0,
			'object_type' => '',
			'object_id'   => 0,
			'related_id'  => 0,
			'note'        => '',
			'date'        => time(),
		)
	);

	$id = CommunityKit_Moderation_Log::add(
		array(
			'actor_id'      => (int) $args['actor_id'],
			'event'         => (string) $event,
			'user_id'       => (int) $args['user_id'],
			'object_type'   => sanitize_key( (string) $args['object_type'] ),
			'object_id'     => (int) $args['object_id'],
			'related_id'    => (int) $args['related_id'],
			'note'          => trim( sanitize_textarea_field( (string) $args['note'] ) ),
			'date_recorded' => communitykit_moderation_log_utc( $args['date'] ),
		)
	);
	if ( $id > 0 ) {
		/**
		 * Fires after a line was written to the moderation log.
		 *
		 * @since 4.0.0
		 *
		 * @param int    $id    Line id.
		 * @param string $event Event key.
		 */
		do_action( 'communitykit_moderation_logged', $id, (string) $event );
	}

	return $id;
}

/**
 * A moment as the log stores it.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int|string $date Unix time or a UTC date.
 * @return string
 */
function communitykit_moderation_log_utc( $date ) {
	return is_numeric( $date ) ? gmdate( 'Y-m-d H:i:s', (int) $date ) : (string) $date;
}
