<?php
/**
 * Notification Preferences: the rows a member can set (the CommunityKit
 * events and BuddyPress's own notification types), the site's defaults and
 * locks, the members' choices and the master pause, the vetoes, and the
 * personal data. Loaded whenever BuddyPress is active; the hooks are added
 * by communitykit_notification_prefs_setup() only while the module is on.
 *
 * Stored names: user meta communitykit_notify_<row>_<channel> ('yes' or
 * 'no'; for a CommunityKit event the service's own key, for a BuddyPress
 * type the row id starts with "bp-") and communitykit_notify_paused-<channel>
 * ('yes'), all under the service's prefix, so the plugin's uninstall
 * removes them; the setting notifications_policy in communitykit_settings.
 * A hyphen never appears in an event id, so these keys cannot collide with
 * an event's.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the module (screen, vetoes, pause, grouping).
 *
 * @since 1.5.0
 */
function communitykit_notification_prefs_setup() {
	add_filter( 'communitykit_notification_enabled', 'communitykit_notification_prefs_filter_enabled', 5, 4 );
	add_action( 'bp_notification_before_save', 'communitykit_notification_prefs_before_save', 1 );
	add_action( 'bp_notification_after_save', 'communitykit_notification_prefs_after_save', 1 );
	add_filter( 'bp_email_validate', 'communitykit_notification_prefs_email_validate', 10, 2 );

	communitykit_notification_prefs_screen_setup();
	communitykit_notification_prefs_grouping_setup();
}

/*
 * ---------------------------------------------------------------------------
 * The rows
 * ---------------------------------------------------------------------------
 */

/**
 * BuddyPress's own notification types a member can switch off on this site.
 *
 * BuddyPress 14 has no veto before a notification is stored; the module
 * stops the insert itself (communitykit_notification_prefs_before_save()),
 * so every type stored through bp_notifications_add_notification() can be
 * covered. These are the ones members receive from BuddyPress's components.
 *
 * @since 1.5.0
 *
 * @return array<string, array{component: string, actions: string[], label: string, available: bool}> Row id => the row.
 */
function communitykit_notification_prefs_bp_types() {
	$active = static function ( $component ) {
		return function_exists( 'bp_is_active' ) && bp_is_active( $component );
	};

	$types = array(
		'bp-mention'              => array(
			'component' => 'activity',
			'actions'   => array( 'new_at_mention' ),
			'label'     => __( 'A member mentions you', 'communitykit-for-buddypress' ),
			'available' => $active( 'activity' ) && function_exists( 'bp_activity_do_mentions' ) && bp_activity_do_mentions(),
		),
		'bp-update-reply'         => array(
			'component' => 'activity',
			'actions'   => array( 'update_reply' ),
			'label'     => __( 'A member replies to your post', 'communitykit-for-buddypress' ),
			'available' => $active( 'activity' ),
		),
		'bp-comment-reply'        => array(
			'component' => 'activity',
			'actions'   => array( 'comment_reply' ),
			'label'     => __( 'A member replies to your comment', 'communitykit-for-buddypress' ),
			'available' => $active( 'activity' ),
		),
		'bp-friendship-request'   => array(
			'component' => 'friends',
			'actions'   => array( 'friendship_request' ),
			'label'     => __( 'A member asks to be your friend', 'communitykit-for-buddypress' ),
			'available' => $active( 'friends' ),
		),
		'bp-friendship-accepted'  => array(
			'component' => 'friends',
			'actions'   => array( 'friendship_accepted' ),
			'label'     => __( 'A member accepts your friendship request', 'communitykit-for-buddypress' ),
			'available' => $active( 'friends' ),
		),
		'bp-new-message'          => array(
			'component' => 'messages',
			'actions'   => array( 'new_message' ),
			'label'     => __( 'A member sends you a message', 'communitykit-for-buddypress' ),
			'available' => $active( 'messages' ),
		),
		'bp-group-invite'         => array(
			'component' => 'groups',
			'actions'   => array( 'group_invite' ),
			'label'     => __( 'You are invited to a group', 'communitykit-for-buddypress' ),
			'available' => $active( 'groups' ),
		),
		'bp-group-request'        => array(
			'component' => 'groups',
			'actions'   => array( 'new_membership_request' ),
			'label'     => __( 'A member asks to join a group you manage', 'communitykit-for-buddypress' ),
			'available' => $active( 'groups' ),
		),
		'bp-group-request-answer' => array(
			'component' => 'groups',
			'actions'   => array( 'membership_request_accepted', 'membership_request_rejected' ),
			'label'     => __( 'Your request to join a group is answered', 'communitykit-for-buddypress' ),
			'available' => $active( 'groups' ),
		),
		'bp-group-promoted'       => array(
			'component' => 'groups',
			'actions'   => array( 'member_promoted_to_admin', 'member_promoted_to_mod' ),
			'label'     => __( 'You are promoted in a group', 'communitykit-for-buddypress' ),
			'available' => $active( 'groups' ),
		),
	);

	/**
	 * Filters BuddyPress's notification types members can switch off on
	 * this site. A type is component + actions as stored in BuddyPress's
	 * notifications table; the row id must start with "bp-".
	 *
	 * @since 1.5.0
	 *
	 * @param array $types Row id => component, actions, label, available.
	 */
	return (array) apply_filters( 'communitykit_notification_prefs_bp_types', $types );
}

/**
 * The BuddyPress row of a stored component and action.
 *
 * @since 1.5.0
 *
 * @param string $component Component name.
 * @param string $action    Action name.
 * @return string Row id, or ''.
 */
function communitykit_notification_prefs_bp_row( $component, $action ) {
	foreach ( communitykit_notification_prefs_bp_types() as $row => $type ) {
		if ( $type['component'] === $component && in_array( $action, (array) $type['actions'], true ) ) {
			return $row;
		}
	}

	return '';
}

/**
 * Whether a member can ever receive a CommunityKit event (rows for events
 * they can never get are not shown): the moderators' report notice only to
 * moderators.
 *
 * @since 1.5.0
 *
 * @param string $event   Event id.
 * @param int    $user_id Member.
 * @return bool
 */
function communitykit_notification_prefs_can_receive( $event, $user_id ) {
	$can = true;
	if ( 'moderation_report' === $event ) {
		$can = function_exists( 'communitykit_moderation_moderator_ids' ) && in_array( (int) $user_id, array_map( 'intval', (array) communitykit_moderation_moderator_ids() ), true );
	}

	/**
	 * Filters whether a member can ever receive an event (whether its row
	 * shows on their Notifications screen).
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $can     Whether they can.
	 * @param string $event   Event id.
	 * @param int    $user_id Member.
	 */
	return (bool) apply_filters( 'communitykit_notification_prefs_can_receive', $can, $event, (int) $user_id );
}

/**
 * The rows of a member's Notifications screen, grouped: one group per module
 * with active events (in the modules' order), then BuddyPress's types.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member (0: every row of the active modules, for the settings page).
 * @return array<string, array{title: string, rows: array}> Group id => title and rows
 *         (row id => label, email (bool), kind 'event' or 'bp').
 */
function communitykit_notification_prefs_rows( $user_id = 0 ) {
	$modules = communitykit_modules();
	$groups  = array();

	foreach ( communitykit_notification_events() as $event => $args ) {
		if ( $args['required'] || ! communitykit_notification_event_active( $event ) || ( $user_id > 0 && ! communitykit_notification_prefs_can_receive( $event, $user_id ) ) ) {
			continue;
		}

		$group = '' !== $args['module'] && isset( $modules[ $args['module'] ] ) ? $args['module'] : 'other';
		if ( ! isset( $groups[ $group ] ) ) {
			$groups[ $group ] = array(
				'title' => 'other' === $group ? __( 'Other notifications', 'communitykit-for-buddypress' ) : $modules[ $group ],
				'rows'  => array(),
			);
		}

		$groups[ $group ]['rows'][ $event ] = array(
			'label' => (string) call_user_func( $args['label'] ),
			'email' => null !== $args['email'],
			'kind'  => 'event',
		);
	}

	// The modules' order, "other" last.
	$ordered = array();
	foreach ( array_keys( $modules ) as $module ) {
		if ( isset( $groups[ $module ] ) ) {
			$ordered[ $module ] = $groups[ $module ];
		}
	}
	if ( isset( $groups['other'] ) ) {
		$ordered['other'] = $groups['other'];
	}

	$bp_rows = array();
	foreach ( communitykit_notification_prefs_bp_types() as $row => $type ) {
		if ( ! empty( $type['available'] ) ) {
			$bp_rows[ $row ] = array(
				'label' => (string) $type['label'],
				'email' => false,
				'kind'  => 'bp',
			);
		}
	}
	if ( array() !== $bp_rows ) {
		$ordered['buddypress'] = array(
			'title' => __( 'Community', 'communitykit-for-buddypress' ),
			'rows'  => $bp_rows,
		);
	}

	return $ordered;
}

/*
 * ---------------------------------------------------------------------------
 * The site's defaults and locks
 * ---------------------------------------------------------------------------
 */

/**
 * The stored site policy: row id => web, email, locked (0 or 1).
 *
 * @since 1.5.0
 *
 * @return array<string, array{web: int, email: int, locked: int}>
 */
function communitykit_notification_prefs_policy() {
	$settings = communitykit_get_settings();
	$raw      = isset( $settings['notifications_policy'] ) && is_string( $settings['notifications_policy'] ) ? $settings['notifications_policy'] : '';
	$decoded  = '' !== $raw ? json_decode( $raw, true ) : array();

	return is_array( $decoded ) ? $decoded : array();
}

/**
 * A row's site default per channel and whether it is locked: the stored
 * policy, else the event's own default (BuddyPress types: on).
 *
 * @since 1.5.0
 *
 * @param string $row Event id or BuddyPress row id.
 * @return array{web: bool, email: bool, locked: bool}
 */
function communitykit_notification_prefs_row_policy( $row ) {
	$event  = communitykit_get_notification_event( $row );
	$result = array(
		'web'    => null !== $event ? ! empty( $event['default']['web'] ) : true,
		'email'  => null !== $event && null !== $event['email'] ? ! empty( $event['default']['email'] ) : false,
		'locked' => false,
	);

	$policy = communitykit_notification_prefs_policy();
	if ( isset( $policy[ $row ] ) ) {
		$result['web']    = ! empty( $policy[ $row ]['web'] );
		$result['email']  = null !== $event && null !== $event['email'] && ! empty( $policy[ $row ]['email'] );
		$result['locked'] = ! empty( $policy[ $row ]['locked'] );
	}

	return $result;
}

/*
 * ---------------------------------------------------------------------------
 * Members' choices and the pause
 * ---------------------------------------------------------------------------
 */

/**
 * Reads a member's notification user meta.
 *
 * @since 1.5.0
 * @access private
 *
 * @param int    $user_id Member.
 * @param string $key     Meta key.
 * @return string
 */
function communitykit_notification_prefs_meta( $user_id, $key ) {
	$value = function_exists( 'bp_get_user_meta' ) ? bp_get_user_meta( (int) $user_id, $key, true ) : get_user_meta( (int) $user_id, $key, true );
	return is_string( $value ) ? $value : '';
}

/**
 * A member's own choice for a row and channel: 'yes', 'no' or '' (none).
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $row     Event id or BuddyPress row id.
 * @param string $channel web or email.
 * @return string
 */
function communitykit_notification_prefs_choice( $user_id, $row, $channel ) {
	$value = communitykit_notification_prefs_meta( $user_id, communitykit_notification_preference_key( $row, $channel ) );
	return 'yes' === $value || 'no' === $value ? $value : '';
}

/**
 * Whether a member gets a row on a channel, before the pause: the site's
 * value when locked, else their choice, else the site's default.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $row     Event id or BuddyPress row id.
 * @param string $channel web or email.
 * @return bool
 */
function communitykit_notification_prefs_wanted( $user_id, $row, $channel ) {
	$policy = communitykit_notification_prefs_row_policy( $row );
	if ( ! isset( $policy[ $channel ] ) ) {
		return false;
	}

	if ( ! $policy['locked'] && $user_id > 0 ) {
		$choice = communitykit_notification_prefs_choice( $user_id, $row, $channel );
		if ( '' !== $choice ) {
			return 'yes' === $choice;
		}
	}

	return (bool) $policy[ $channel ];
}

/**
 * Stores a member's choice; a choice equal to the site's default is not
 * stored (the default then still follows the site's setting).
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $row     Event id or BuddyPress row id.
 * @param string $channel web or email.
 * @param bool   $enabled Whether they want it.
 */
function communitykit_notification_prefs_set_choice( $user_id, $row, $channel, $enabled ) {
	$key    = communitykit_notification_preference_key( $row, $channel );
	$policy = communitykit_notification_prefs_row_policy( $row );

	if ( (bool) $enabled === (bool) $policy[ $channel ] ) {
		bp_delete_user_meta( (int) $user_id, $key );
		return;
	}

	bp_update_user_meta( (int) $user_id, $key, $enabled ? 'yes' : 'no' );
}

/**
 * The meta key of the master pause of a channel.
 *
 * @since 1.5.0
 *
 * @param string $channel web or email.
 * @return string
 */
function communitykit_notification_prefs_pause_key( $channel ) {
	return 'communitykit_notify_paused-' . $channel;
}

/**
 * Whether a member paused every notification of a channel.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $channel web or email.
 * @return bool
 */
function communitykit_notification_prefs_paused( $user_id, $channel ) {
	return (int) $user_id > 0 && 'yes' === communitykit_notification_prefs_meta( $user_id, communitykit_notification_prefs_pause_key( $channel ) );
}

/**
 * Pauses or resumes a channel for a member.
 *
 * @since 1.5.0
 *
 * @param int    $user_id Member.
 * @param string $channel web or email.
 * @param bool   $paused  Whether to pause.
 */
function communitykit_notification_prefs_set_paused( $user_id, $channel, $paused ) {
	$key = communitykit_notification_prefs_pause_key( $channel );
	if ( $paused ) {
		bp_update_user_meta( (int) $user_id, $key, 'yes' );
	} else {
		bp_delete_user_meta( (int) $user_id, $key );
	}
}

/*
 * ---------------------------------------------------------------------------
 * Applying them
 * ---------------------------------------------------------------------------
 */

/**
 * The service's preference check, with the site's defaults and locks and the
 * pause (filter communitykit_notification_enabled, early, so later filters
 * still see the result).
 *
 * @since 1.5.0
 *
 * @param bool   $enabled The service's answer (stored choice or event default).
 * @param string $event   Event id.
 * @param int    $user_id Member.
 * @param string $channel web or email.
 * @return bool
 */
function communitykit_notification_prefs_filter_enabled( $enabled, $event, $user_id, $channel ) {
	if ( communitykit_notification_prefs_paused( (int) $user_id, (string) $channel ) ) {
		return false;
	}

	return communitykit_notification_prefs_wanted( (int) $user_id, (string) $event, (string) $channel );
}

/**
 * Before BuddyPress stores a new notification: stops it when the member
 * paused notifications on this site, or switched the BuddyPress type off.
 *
 * BuddyPress 14 offers no veto here, only this action with the object. The
 * insert that follows is cancelled through WordPress's `query` filter (an
 * empty query is not run, in wpdb and in the SQLite drop-in alike);
 * communitykit_notification_prefs_after_save() deletes the row should a
 * database layer run it anyway.
 *
 * @since 1.5.0
 *
 * @param mixed $notification BP_Notifications_Notification (by reference).
 */
function communitykit_notification_prefs_before_save( $notification ) {
	if ( ! is_object( $notification ) || ! empty( $notification->id ) || empty( $notification->user_id ) ) {
		return;
	}

	// What a member must know about their own account comes through a pause too.
	$event = communitykit_notification_event_by_action( (string) $notification->component_name, (string) $notification->component_action );
	if ( null !== $event && $event['required'] ) {
		return;
	}

	$user_id = (int) $notification->user_id;
	$veto    = communitykit_notification_prefs_paused( $user_id, 'web' );

	if ( ! $veto ) {
		$row  = communitykit_notification_prefs_bp_row( (string) $notification->component_name, (string) $notification->component_action );
		$veto = '' !== $row && ! communitykit_notification_prefs_wanted( $user_id, $row, 'web' );
	}

	/**
	 * Filters whether a BuddyPress notification about to be stored is
	 * dropped (the member does not want it on this site).
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $veto         Whether to drop it.
	 * @param object $notification The notification.
	 */
	if ( apply_filters( 'communitykit_notification_prefs_veto', $veto, $notification ) ) {
		$GLOBALS['communitykit_notification_prefs_vetoed'] = true;
		add_filter( 'query', 'communitykit_notification_prefs_cancel_insert', 1 );
	}
}

/**
 * Cancels the next INSERT into BuddyPress's notifications table (once).
 *
 * @since 1.5.0
 * @access private
 *
 * @param mixed $query SQL.
 * @return mixed
 */
function communitykit_notification_prefs_cancel_insert( $query ) {
	if ( is_string( $query ) && preg_match( '/^\s*INSERT\s+INTO\s+`?' . preg_quote( buddypress()->notifications->table_name, '/' ) . '`?[\s(]/i', $query ) ) {
		remove_filter( 'query', 'communitykit_notification_prefs_cancel_insert', 1 );
		return '';
	}

	return $query;
}

/**
 * After a vetoed save: removes the query filter, and the row if one was
 * written after all.
 *
 * @since 1.5.0
 *
 * @param mixed $notification BP_Notifications_Notification.
 */
function communitykit_notification_prefs_after_save( $notification ) {
	if ( empty( $GLOBALS['communitykit_notification_prefs_vetoed'] ) ) {
		return;
	}

	unset( $GLOBALS['communitykit_notification_prefs_vetoed'] );
	remove_filter( 'query', 'communitykit_notification_prefs_cancel_insert', 1 );

	if ( is_object( $notification ) && ! empty( $notification->id ) ) {
		BP_Notifications_Notification::delete( array( 'id' => (int) $notification->id ) );
		$notification->id = 0;
	}
}

/**
 * BuddyPress's emails to a member who paused email: not sent, for the
 * types a member may unsubscribe from (BuddyPress's notification emails;
 * account emails such as activation always go).
 *
 * @since 1.5.0
 *
 * @param mixed $valid True or a WP_Error.
 * @param mixed $email BP_Email.
 * @return mixed
 */
function communitykit_notification_prefs_email_validate( $valid, $email ) {
	if ( true !== $valid || ! $email instanceof BP_Email || ! function_exists( 'bp_email_get_unsubscribe_type_schema' ) ) {
		return $valid;
	}

	$type = (string) $email->get( 'type' );
	if ( ! array_key_exists( $type, bp_email_get_unsubscribe_type_schema() ) && 0 !== strpos( $type, 'communitykit-' ) ) {
		return $valid;
	}

	foreach ( communitykit_notification_events() as $event ) {
		if ( $event['required'] && $event['email'] === $type ) {
			return $valid;
		}
	}

	foreach ( $email->get_to() as $recipient ) {
		$user = $recipient->get_user();
		if ( $user instanceof WP_User && communitykit_notification_prefs_paused( (int) $user->ID, 'email' ) ) {
			return new WP_Error( 'communitykit_notifications_paused', 'The member paused email notifications.' );
		}
	}

	return $valid;
}

/*
 * ---------------------------------------------------------------------------
 * Personal data
 * ---------------------------------------------------------------------------
 */

/**
 * A member's stored notification preferences: meta key => value.
 *
 * @since 1.5.0
 * @access private
 *
 * @param int $user_id Member.
 * @return array<string, string>
 */
function communitykit_notification_prefs_stored( $user_id ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One member's keys by prefix; the meta API cannot list by prefix.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s ORDER BY meta_key", (int) $user_id, $wpdb->esc_like( 'communitykit_notify_' ) . '%' ) );

	$stored = array();
	foreach ( (array) $rows as $row ) {
		$stored[ (string) $row->meta_key ] = (string) $row->meta_value;
	}

	return $stored;
}

/**
 * The readable name of a stored preference key.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $key Meta key.
 * @return string
 */
function communitykit_notification_prefs_key_name( $key ) {
	$channels = array(
		'web'   => __( 'On this site', 'communitykit-for-buddypress' ),
		'email' => __( 'Email', 'communitykit-for-buddypress' ),
	);

	$rest = substr( $key, strlen( 'communitykit_notify_' ) );
	if ( 0 === strpos( $rest, 'paused-' ) ) {
		$channel = substr( $rest, strlen( 'paused-' ) );
		/* translators: %s: a channel ("On this site", "Email"). */
		return sprintf( __( 'All notifications paused: %s', 'communitykit-for-buddypress' ), isset( $channels[ $channel ] ) ? $channels[ $channel ] : $channel );
	}

	$pos     = strrpos( $rest, '_' );
	$row     = false !== $pos ? substr( $rest, 0, $pos ) : $rest;
	$channel = false !== $pos ? substr( $rest, $pos + 1 ) : '';
	$label   = $row;

	$event = communitykit_get_notification_event( $row );
	if ( null !== $event ) {
		$label = (string) call_user_func( $event['label'] );
	} else {
		$types = communitykit_notification_prefs_bp_types();
		if ( isset( $types[ $row ] ) ) {
			$label = (string) $types[ $row ]['label'];
		}
	}

	/* translators: 1: a kind of notification, 2: a channel ("On this site", "Email"). */
	return sprintf( __( '%1$s (%2$s)', 'communitykit-for-buddypress' ), $label, isset( $channels[ $channel ] ) ? $channels[ $channel ] : $channel );
}

/**
 * Personal data exporter: "Notification preferences".
 *
 * @since 1.5.0
 *
 * @param string $email_address Member's email.
 * @param int    $page          Page (one page).
 * @return array
 */
function communitykit_notification_prefs_export( $email_address, $page = 1 ) {
	$user = get_user_by( 'email', $email_address );
	if ( ! $user ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	$data = array();
	foreach ( communitykit_notification_prefs_stored( (int) $user->ID ) as $key => $value ) {
		$data[] = array(
			'name'  => communitykit_notification_prefs_key_name( $key ),
			'value' => 'yes' === $value ? __( 'Yes', 'communitykit-for-buddypress' ) : ( 'no' === $value ? __( 'No', 'communitykit-for-buddypress' ) : $value ),
		);
	}

	return array(
		'data' => array() === $data ? array() : array(
			array(
				'group_id'    => 'communitykit-notification-preferences',
				'group_label' => __( 'Notification preferences', 'communitykit-for-buddypress' ),
				'item_id'     => 'communitykit-notification-preferences-' . $user->ID,
				'data'        => $data,
			),
		),
		'done' => true,
	);
}

/**
 * Personal data eraser: removes the member's notification preferences.
 *
 * @since 1.5.0
 *
 * @param string $email_address Member's email.
 * @param int    $page          Page (one page).
 * @return array
 */
function communitykit_notification_prefs_erase( $email_address, $page = 1 ) {
	$user    = get_user_by( 'email', $email_address );
	$removed = false;

	if ( $user ) {
		foreach ( array_keys( communitykit_notification_prefs_stored( (int) $user->ID ) ) as $key ) {
			$removed = delete_user_meta( (int) $user->ID, $key ) || $removed;
		}
	}

	return array(
		'items_removed'  => $removed,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

/*
 * ---------------------------------------------------------------------------
 * The settings page
 * ---------------------------------------------------------------------------
 */

/**
 * The site's defaults and locks: one table per module, a row per event and
 * BuddyPress type, a default per channel and a lock.
 *
 * @since 1.5.0
 */
function communitykit_notification_prefs_render_policy_form() {
	$base = COMMUNITYKIT_SETTINGS_OPTION . '[notifications_policy]';
	$rows = communitykit_notification_prefs_rows( 0 );
	?>
	<form class="communitykit-admin-main" action="options.php" method="post">
		<?php settings_fields( CommunityKit_Settings::GROUP ); ?>
		<input type="hidden" name="<?php echo esc_attr( COMMUNITYKIT_SETTINGS_OPTION . '[_tab]' ); ?>" value="notifications" />
		<section class="communitykit-admin-card" id="communitykit-notifications-policy" aria-labelledby="communitykit-admin-notifications-title">
			<h2 id="communitykit-admin-notifications-title"><?php esc_html_e( 'Defaults for members', 'communitykit-for-buddypress' ); ?></h2>
			<p class="communitykit-admin-muted"><?php esc_html_e( 'What members get until they choose otherwise on their Settings > Notifications screen. A member\'s own choice wins, unless you tick "Locked": members may not change a locked notification.', 'communitykit-for-buddypress' ); ?></p>
			<?php if ( array() === $rows ) : ?>
				<p><?php esc_html_e( 'No notifications to set: switch on the modules that send them, or BuddyPress\'s components.', 'communitykit-for-buddypress' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $rows as $group ) : ?>
				<?php // One table per group: fixed column widths line the channels up from table to table. ?>
				<table class="widefat striped communitykit-notifications-policy" style="table-layout: fixed;">
					<caption class="screen-reader-text"><?php echo esc_html( $group['title'] ); ?></caption>
					<colgroup>
						<col />
						<col style="width: 9em;" />
						<col style="width: 7em;" />
						<col style="width: 7em;" />
					</colgroup>
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html( $group['title'] ); ?></th>
							<th scope="col"><?php esc_html_e( 'On this site', 'communitykit-for-buddypress' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Email', 'communitykit-for-buddypress' ); ?></th>
							<th scope="col" title="<?php esc_attr_e( 'Members may not change this', 'communitykit-for-buddypress' ); ?>"><span aria-hidden="true"><?php esc_html_e( 'Locked', 'communitykit-for-buddypress' ); ?></span><span class="screen-reader-text"><?php esc_html_e( 'Locked: members may not change this', 'communitykit-for-buddypress' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $group['rows'] as $row => $info ) : ?>
							<?php
							$policy = communitykit_notification_prefs_row_policy( $row );
							$name   = $base . '[' . $row . ']';
							$id     = 'communitykit-np-policy-' . $row;
							?>
							<tr>
								<th scope="row" id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $info['label'] ); ?><input type="hidden" name="<?php echo esc_attr( $name . '[shown]' ); ?>" value="1" /></th>
								<td><input type="checkbox" name="<?php echo esc_attr( $name . '[web]' ); ?>" value="1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a kind of notification. */ __( 'On this site: %s', 'communitykit-for-buddypress' ), $info['label'] ) ); ?>" <?php checked( $policy['web'] ); ?> /></td>
								<td>
									<?php if ( $info['email'] ) : ?>
										<input type="checkbox" name="<?php echo esc_attr( $name . '[email]' ); ?>" value="1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a kind of notification. */ __( 'Email: %s', 'communitykit-for-buddypress' ), $info['label'] ) ); ?>" <?php checked( $policy['email'] ); ?> />
									<?php else : ?>
										<span aria-hidden="true">&ndash;</span><span class="screen-reader-text"><?php esc_html_e( 'No email', 'communitykit-for-buddypress' ); ?></span>
									<?php endif; ?>
								</td>
								<td><input type="checkbox" name="<?php echo esc_attr( $name . '[locked]' ); ?>" value="1" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a kind of notification. */ __( 'Members may not change: %s', 'communitykit-for-buddypress' ), $info['label'] ) ); ?>" <?php checked( $policy['locked'] ); ?> /></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endforeach; ?>
			<div class="communitykit-admin-section">
				<h3><?php esc_html_e( 'Good to know', 'communitykit-for-buddypress' ); ?></h3>
				<ul class="communitykit-admin-facts">
					<li><?php esc_html_e( 'Only the notifications of modules that are switched on are listed. Defaults set for a module stay when it is switched off.', 'communitykit-for-buddypress' ); ?></li>
					<li><?php esc_html_e( 'BuddyPress\'s own notifications (Community) can be switched off on the site only; their emails stay on BuddyPress\'s Settings > Email screen.', 'communitykit-for-buddypress' ); ?></li>
					<li><?php esc_html_e( 'Switching the module off keeps every choice. Members\' choices for CommunityKit notifications still apply; the defaults, locks, pauses and Community choices apply again when it is switched back on.', 'communitykit-for-buddypress' ); ?></li>
				</ul>
			</div>
		</section>
		<div class="communitykit-admin-savebar">
			<?php submit_button( __( 'Save changes', 'communitykit-for-buddypress' ), 'primary', 'submit', false ); ?>
		</div>
	</form>
	<?php
}
