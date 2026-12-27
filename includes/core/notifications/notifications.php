<?php
/**
 * Notifications: the event registry, communitykit_notify() and its checks,
 * the deliverer, BuddyPress's format route, deleting and marking read.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Component of new events (stored in BuddyPress's notifications table).
 */
const COMMUNITYKIT_NOTIFICATION_COMPONENT = 'communitykit';

// BuddyPress: which components list notifications, their text, hidden events.
add_filter( 'bp_notifications_get_registered_components', 'communitykit_notification_components' );
add_filter( 'bp_notifications_get_notifications_for_user', 'communitykit_notification_format_filter', 10, 8 );
add_filter( 'bp_notifications_get_where_conditions', 'communitykit_notification_hide_unavailable', 10, 2 );

// Cleanup and reading, for every event whose items are activities.
add_action( 'bp_activity_deleted_activities', 'communitykit_notification_activities_deleted' );
add_action( 'bp_activity_screen_single_activity_permalink', 'communitykit_notification_activity_viewed' );

/*
 * ---------------------------------------------------------------------------
 * The registry
 * ---------------------------------------------------------------------------
 */

/**
 * Registers a notification event.
 *
 * Register when the module's files load (any time before the first
 * notification is sent or shown; `bp_include` is fine). Register events
 * whose notifications must be cleaned up while their module is off from a
 * file that loads whether or not the module is on (as photos-common.php
 * does for the photo tag).
 *
 * @since 1.5.0
 *
 * @param mixed $event Event id (a string): lower-case letters, digits and
 *                     underscores, at most 40 characters (it is part of user meta keys).
 * @param array  $args {
 *     The event.
 *
 *     @type string        $component    Stored BuddyPress component name. Default 'communitykit'.
 *     @type string        $action       Stored BuddyPress action name. Default the event id.
 *     @type string        $module       Module id whose switch must be on ('' for none). Default ''.
 *     @type callable|null $active       Extra condition (returns bool), e.g. a module's own setting.
 *     @type callable      $label        Returns the translated label (preferences screen). Required.
 *     @type callable      $format       Receives an array (see communitykit_notification_format())
 *                                       and returns array( 'text' => string, 'link' => string ),
 *                                       plain text and a URL ('' for none). Required.
 *     @type bool          $group        Repeated events collapse ("A, B and 3 others"): the
 *                                       format receives the actors. Default false.
 *     @type string        $item_type    'activity' when the item id is an activity id: the
 *                                       service then deletes the event's notifications with
 *                                       the activity and marks them read on its page. Default ''.
 *     @type string        $context      Context passed to communitykit_can_interact(). Default the event id.
 *     @type string|null   $email        BuddyPress email type, or null for none. Default null.
 *     @type callable|null $email_schema Returns array( 'post_title', 'post_content', 'post_excerpt',
 *                                       'description' ) to install the email's post (see
 *                                       communitykit_notification_install_email()).
 *     @type callable|null $email_tokens Receives the delivery array, returns the email's tokens.
 *     @type array         $default      Per channel: array( 'web' => bool, 'email' => bool ).
 *                                       Default both true.
 *     @type bool          $required     Members cannot switch it off or pause it, and no preferences
 *                                       screen lists it: for what a member must know about their own
 *                                       account. It then goes to the channels of `default`. Default
 *                                       false. Since 1.7.0.
 * }
 * @return bool Whether the event was registered (false for a bad or duplicate event).
 */
function communitykit_register_notification( $event, array $args ) {
	$event = is_scalar( $event ) ? (string) $event : '';
	$error = '';

	$args = wp_parse_args(
		$args,
		array(
			'component'    => COMMUNITYKIT_NOTIFICATION_COMPONENT,
			'action'       => $event,
			'module'       => '',
			'active'       => null,
			'label'        => null,
			'format'       => null,
			'group'        => false,
			'item_type'    => '',
			'context'      => $event,
			'email'        => null,
			'email_schema' => null,
			'email_tokens' => null,
			'default'      => array(),
			'required'     => false,
		)
	);

	$args['default'] = array_merge(
		array(
			'web'   => true,
			'email' => true,
		),
		is_array( $args['default'] ) ? array_map( 'boolval', $args['default'] ) : array()
	);

	$events = communitykit_notification_events();

	if ( ! preg_match( '/^[a-z0-9_]{1,40}$/', $event ) ) {
		$error = 'The event id must be 1 to 40 lower-case letters, digits or underscores.';
	} elseif ( isset( $events[ $event ] ) ) {
		$error = 'The event is already registered.';
	} elseif ( ! is_string( $args['component'] ) || ! preg_match( '/^[a-z0-9_]{1,75}$/', $args['component'] ) || ! is_string( $args['action'] ) || ! preg_match( '/^[a-z0-9_]{1,75}$/', $args['action'] ) ) {
		$error = 'The component and action must be 1 to 75 lower-case letters, digits or underscores.';
	} elseif ( ! is_callable( $args['label'] ) || ! is_callable( $args['format'] ) ) {
		$error = 'The label and format must be callable.';
	} elseif ( null !== $args['active'] && ! is_callable( $args['active'] ) ) {
		$error = 'The active condition must be callable or null.';
	} elseif ( null !== $args['email'] && ( ! is_string( $args['email'] ) || '' === $args['email'] ) ) {
		$error = 'The email must be a BuddyPress email type or null.';
	} elseif ( ! in_array( $args['item_type'], array( '', 'activity' ), true ) ) {
		$error = 'The item type must be "activity" or empty.';
	} else {
		foreach ( $events as $other => $registered ) {
			if ( $registered['component'] === $args['component'] && $registered['action'] === $args['action'] ) {
				$error = sprintf( 'The component and action are those of the event "%s".', $other );
				break;
			}
		}
	}

	if ( '' !== $error ) {
		_doing_it_wrong( __FUNCTION__, esc_html( $error . ' (' . $event . ')' ), '1.5.0' );
		return false;
	}

	$args['id']       = $event;
	$args['group']    = (bool) $args['group'];
	$args['required'] = (bool) $args['required'];

	$GLOBALS['communitykit_notification_events'][ $event ] = $args;

	return true;
}

/**
 * Removes a registered event (its stored notifications stay).
 *
 * @since 1.5.0
 *
 * @param string $event Event id.
 * @return bool Whether it was registered.
 */
function communitykit_unregister_notification( $event ) {
	if ( ! isset( $GLOBALS['communitykit_notification_events'][ $event ] ) ) {
		return false;
	}

	unset( $GLOBALS['communitykit_notification_events'][ $event ] );
	return true;
}

/**
 * The registered events.
 *
 * @since 1.5.0
 *
 * @return array<string, array> Event id => its arguments.
 */
function communitykit_notification_events() {
	return isset( $GLOBALS['communitykit_notification_events'] ) && is_array( $GLOBALS['communitykit_notification_events'] ) ? $GLOBALS['communitykit_notification_events'] : array();
}

/**
 * A registered event.
 *
 * @since 1.5.0
 *
 * @param mixed $event Event id (a string).
 * @return array|null Its arguments, or null.
 */
function communitykit_get_notification_event( $event ) {
	$events = communitykit_notification_events();
	return is_string( $event ) && isset( $events[ $event ] ) ? $events[ $event ] : null;
}

/**
 * The event stored under a BuddyPress component and action.
 *
 * @since 1.5.0
 *
 * @param string $component Component name.
 * @param string $action    Action name.
 * @return array|null The event's arguments, or null.
 */
function communitykit_notification_event_by_action( $component, $action ) {
	foreach ( communitykit_notification_events() as $args ) {
		if ( $args['component'] === $component && $args['action'] === $action ) {
			return $args;
		}
	}

	return null;
}

/**
 * Whether BuddyPress's Notifications component is there.
 *
 * @since 1.5.0
 *
 * @return bool
 */
function communitykit_notifications_available() {
	return function_exists( 'bp_is_active' ) && bp_is_active( 'notifications' ) && function_exists( 'bp_notifications_add_notification' );
}

/**
 * Whether an event's notifications are sent and shown: its module is active
 * and its own condition holds.
 *
 * @since 1.5.0
 *
 * @param string $event Event id.
 * @return bool
 */
function communitykit_notification_event_active( $event ) {
	$args = communitykit_get_notification_event( $event );
	if ( null === $args ) {
		return false;
	}

	if ( '' !== $args['module'] && ! communitykit_is_module_active( $args['module'] ) ) {
		return false;
	}

	return null === $args['active'] || (bool) call_user_func( $args['active'] );
}

/*
 * ---------------------------------------------------------------------------
 * Sending
 * ---------------------------------------------------------------------------
 */

/**
 * Tells a member that something happened.
 *
 * Checks, in this order (the first that fails ends it; the action
 * communitykit_notification_refused receives which): BuddyPress's
 * Notifications component and the event exist (`unavailable`, `unknown`);
 * the recipient is a member and not the actor (`self`); the event's module
 * is active (`inactive`); communitykit_can_interact() of the Visibility layer,
 * when it exists (`gate`); communitykit_member_hides() (the recipient muted
 * or blocked the actor), when it exists (`hidden`); the member's preference
 * for each channel (`preference` when no channel is left); the filter
 * communitykit_notification_allowed (`filter`). What passes goes to the
 * deliverer (see communitykit_notification_deliver()).
 *
 * @since 1.5.0
 *
 * @param string $event        Event id.
 * @param int    $recipient_id Member to tell.
 * @param array  $args {
 *     What happened.
 *
 *     @type int $actor_id          Member who did it (0 for nobody).
 *     @type int $item_id           Item (an activity id for events of item type 'activity').
 *     @type int $secondary_item_id Second item. Default the actor id.
 *     @type int $date              When it happened, unix time. Default now. Since 1.7.0.
 * }
 * @return bool Whether it was delivered on at least one channel.
 */
function communitykit_notify( $event, $recipient_id, array $args = array() ) {
	$delivery = communitykit_notification_decide( $event, $recipient_id, $args );

	if ( is_string( $delivery ) ) {
		/**
		 * Fires when a notification is not delivered.
		 *
		 * @since 1.5.0
		 *
		 * @param string $reason       unavailable, unknown, self, inactive, gate, hidden, preference or filter.
		 * @param string $event        Event id.
		 * @param int    $recipient_id Recipient.
		 * @param array  $args         The arguments of communitykit_notify().
		 */
		do_action( 'communitykit_notification_refused', $delivery, $event, (int) $recipient_id, $args );
		return false;
	}

	return communitykit_notification_deliver( $delivery );
}

/**
 * Whether and on which channels an event is delivered to a member.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $event        Event id.
 * @param int    $recipient_id Recipient.
 * @param array  $args         The arguments of communitykit_notify().
 * @return array|string The delivery (see communitykit_notification_deliver()), or why not.
 */
function communitykit_notification_decide( $event, $recipient_id, array $args ) {
	if ( ! communitykit_notifications_available() ) {
		return 'unavailable';
	}

	$registered = communitykit_get_notification_event( $event );
	if ( null === $registered ) {
		return 'unknown';
	}

	$recipient_id = (int) $recipient_id;
	$actor_id     = isset( $args['actor_id'] ) ? (int) $args['actor_id'] : 0;
	$item_id      = isset( $args['item_id'] ) ? (int) $args['item_id'] : 0;
	$secondary_id = isset( $args['secondary_item_id'] ) ? (int) $args['secondary_item_id'] : $actor_id;

	if ( $recipient_id <= 0 || $recipient_id === $actor_id ) {
		return 'self';
	}

	if ( ! communitykit_notification_event_active( $event ) ) {
		return 'inactive';
	}

	if ( $actor_id > 0 ) {
		if ( function_exists( 'communitykit_can_interact' ) && ! communitykit_can_interact( $actor_id, $recipient_id, $registered['context'] ) ) {
			return 'gate';
		}

		if ( function_exists( 'communitykit_member_hides' ) && communitykit_member_hides( $recipient_id, $actor_id ) ) {
			return 'hidden';
		}
	}

	$channels = array();
	if ( communitykit_notification_enabled( $event, $recipient_id, 'web' ) ) {
		$channels[] = 'web';
	}
	if ( null !== $registered['email'] && communitykit_notification_enabled( $event, $recipient_id, 'email' ) ) {
		$channels[] = 'email';
	}
	if ( array() === $channels ) {
		return 'preference';
	}

	/**
	 * Filters whether a notification is delivered, after every other check.
	 *
	 * @since 1.5.0
	 *
	 * @param bool     $allowed      Default true.
	 * @param string   $event        Event id.
	 * @param int      $recipient_id Recipient.
	 * @param array    $args         The arguments of communitykit_notify().
	 * @param string[] $channels     The channels it would go to (web, email).
	 */
	if ( ! apply_filters( 'communitykit_notification_allowed', true, $event, $recipient_id, $args, $channels ) ) {
		return 'filter';
	}

	return array(
		'event'             => $event,
		'recipient_id'      => $recipient_id,
		'actor_id'          => $actor_id,
		'item_id'           => $item_id,
		'secondary_item_id' => $secondary_id,
		'channels'          => $channels,
		'date'              => ! empty( $args['date'] ) ? gmdate( 'Y-m-d H:i:s', (int) $args['date'] ) : bp_core_current_time(),
	);
}

/**
 * Hands a delivery to the deliverer.
 *
 * The default deliverer (communitykit_notification_deliver_now()) writes the
 * BuddyPress notification and sends the email at once. A queue (digests,
 * quiet hours) replaces it through the filter, stores the array and calls
 * communitykit_notification_deliver_now() with it later.
 *
 * @since 1.5.0
 * @access private
 *
 * @param array $delivery {
 *     @type string   $event             Event id.
 *     @type int      $recipient_id      Recipient.
 *     @type int      $actor_id          Actor.
 *     @type int      $item_id           Item.
 *     @type int      $secondary_item_id Secondary item.
 *     @type string[] $channels          web and/or email.
 *     @type string   $date              MySQL date (GMT) of the event.
 * }
 * @return bool
 */
function communitykit_notification_deliver( array $delivery ) {
	/**
	 * Filters the deliverer of notifications.
	 *
	 * @since 1.5.0
	 *
	 * @param mixed $deliverer A callable: receives the delivery array, returns whether it was delivered (or queued).
	 * @param array    $delivery  The delivery.
	 */
	$deliverer = apply_filters( 'communitykit_notification_deliverer', 'communitykit_notification_deliver_now', $delivery );

	if ( ! is_callable( $deliverer ) ) {
		$deliverer = 'communitykit_notification_deliver_now';
	}

	return (bool) call_user_func( $deliverer, $delivery );
}

/**
 * The default deliverer: writes the BuddyPress notification (channel web)
 * and sends the email (channel email) now.
 *
 * @since 1.5.0
 *
 * @param array $delivery See communitykit_notification_deliver().
 * @return bool Whether at least one channel delivered.
 */
function communitykit_notification_deliver_now( array $delivery ) {
	$event = communitykit_get_notification_event( isset( $delivery['event'] ) ? $delivery['event'] : '' );
	if ( null === $event || ! communitykit_notifications_available() ) {
		return false;
	}

	$channels  = isset( $delivery['channels'] ) ? (array) $delivery['channels'] : array( 'web' );
	$delivered = false;

	if ( in_array( 'web', $channels, true ) ) {
		$delivered = (bool) bp_notifications_add_notification(
			array(
				'user_id'           => (int) $delivery['recipient_id'],
				'item_id'           => (int) $delivery['item_id'],
				'secondary_item_id' => (int) $delivery['secondary_item_id'],
				'component_name'    => $event['component'],
				'component_action'  => $event['action'],
				'date_notified'     => ! empty( $delivery['date'] ) ? $delivery['date'] : bp_core_current_time(),
				'is_new'            => 1,
			)
		);
	}

	if ( in_array( 'email', $channels, true ) && null !== $event['email'] ) {
		$delivered = communitykit_notification_send_email( $delivery ) || $delivered;
	}

	return $delivered;
}

/*
 * ---------------------------------------------------------------------------
 * BuddyPress: the components and the text
 * ---------------------------------------------------------------------------
 */

/**
 * Adds the components of active events to the components whose
 * notifications BuddyPress lists (an inactive event's notifications stay
 * stored but hidden).
 *
 * @since 1.5.0
 *
 * @param mixed $components Component names (an array).
 * @return string[]
 */
function communitykit_notification_components( $components ) {
	$components = is_array( $components ) ? $components : array();

	foreach ( communitykit_notification_events() as $event => $args ) {
		if ( ! in_array( $args['component'], $components, true ) && communitykit_notification_event_active( $event ) ) {
			$components[] = $args['component'];
		}
	}

	return $components;
}

/**
 * Hides the notifications of inactive events that share a component with an
 * active one (the component list alone cannot: BuddyPress lists components,
 * not actions).
 *
 * @since 1.5.0
 *
 * @param mixed $conditions WHERE conditions of BP_Notifications_Notification.
 * @param mixed $args       Query arguments.
 * @return mixed
 */
function communitykit_notification_hide_unavailable( $conditions, $args ) {
	if ( ! is_array( $conditions ) || ! is_array( $args ) || empty( $args['component_name'] ) || ! empty( $args['component_action'] ) ) {
		return $conditions;
	}

	$listed = (array) $args['component_name'];
	$hide   = array();

	foreach ( communitykit_notification_events() as $event => $event_args ) {
		if ( in_array( $event_args['component'], $listed, true ) && ! communitykit_notification_event_active( $event ) ) {
			$hide[ $event_args['component'] ][] = $event_args['action'];
		}
	}

	global $wpdb;

	// This plugin's own component also holds the notifications of events that
	// are not registered, such as those of CommunityKit Pro while it is
	// switched off: nothing could say what they mean. They stay stored. Not
	// before every event is there (bp_init, 20 at the latest).
	if ( in_array( COMMUNITYKIT_NOTIFICATION_COMPONENT, $listed, true ) && did_action( 'bp_init' ) && ! doing_action( 'bp_init' ) ) {
		unset( $hide[ COMMUNITYKIT_NOTIFICATION_COMPONENT ] );
		$known = array( '' );
		foreach ( communitykit_notification_events() as $event => $event_args ) {
			if ( COMMUNITYKIT_NOTIFICATION_COMPONENT === $event_args['component'] && communitykit_notification_event_active( $event ) ) {
				$known[] = $event_args['action'];
			}
		}
		$conditions[] = $wpdb->prepare(
			'NOT ( component_name = %s AND component_action NOT IN ( ' . implode( ', ', array_fill( 0, count( $known ), '%s' ) ) . ' ) )',
			array_merge( array( COMMUNITYKIT_NOTIFICATION_COMPONENT ), $known )
		);
	}

	foreach ( $hide as $component => $actions ) {
		$conditions[] = $wpdb->prepare(
			'NOT ( component_name = %s AND component_action IN ( ' . implode( ', ', array_fill( 0, count( $actions ), '%s' ) ) . ' ) )',
			array_merge( array( $component ), $actions )
		);
	}

	return $conditions;
}

/**
 * The text of a registered event's notification: BuddyPress's filter for
 * components without a notification callback (it calls it for every such
 * component; anything that is not a registered event is returned untouched).
 *
 * BuddyPress (12 to 14) passes 'string' or 'object' as the format and
 * expects HTML for 'string' (the Notifications screen, the Toolbar's
 * strings) and array( 'text', 'link' ) otherwise.
 *
 * @since 1.5.0
 *
 * @param mixed  $content           What other filters returned (the action name when none did).
 * @param int    $item_id           Item id.
 * @param int    $secondary_item_id Secondary item id.
 * @param int    $total_items       Unread notifications of this component and action (1 on the Notifications screen).
 * @param string $format            'string', or 'object' / 'array'.
 * @param mixed  $action            Notification action (a string).
 * @param mixed  $component         Notification component (a string).
 * @param int    $id                Notification id.
 * @return mixed
 */
function communitykit_notification_format_filter( $content, $item_id = 0, $secondary_item_id = 0, $total_items = 1, $format = 'string', $action = '', $component = '', $id = 0 ) {
	$event = is_string( $component ) && is_string( $action ) ? communitykit_notification_event_by_action( $component, $action ) : null;
	if ( null === $event ) {
		return $content;
	}

	return communitykit_notification_format( $event['id'], (int) $item_id, (int) $secondary_item_id, (int) $total_items, (string) $format, (int) $id );
}

/**
 * Formats a notification of a registered event.
 *
 * The event's format callback receives an array with `event`,
 * `recipient_id` (read from the notification; the logged-in member when
 * there is no id), `item_id`, `secondary_item_id`, `actor_id` (the
 * secondary item), `total`, `notification_id`, `format` ('string' or
 * 'object') and, for grouped events with more than one unread, `actors`
 * (the distinct actors of the recipient's unread notifications of the
 * event, newest first; communitykit_notification_actors_text() makes "A, B
 * and 3 others" of them). It returns plain text and a link.
 *
 * @since 1.5.0
 *
 * @param string $event             Event id.
 * @param int    $item_id           Item id.
 * @param int    $secondary_item_id Secondary item id.
 * @param int    $total             Notifications of the event at once.
 * @param string $format            'string' (HTML) or 'object' / 'array'.
 * @param int    $notification_id   Notification id (0 when unknown).
 * @return string|array{text: string, link: string} HTML, or text and link
 *                                                 (the member's notifications when the event has no link).
 */
function communitykit_notification_format( $event, $item_id, $secondary_item_id, $total = 1, $format = 'string', $notification_id = 0 ) {
	$args = communitykit_get_notification_event( $event );
	if ( null === $args ) {
		return 'string' === $format ? '' : array(
			'text' => '',
			'link' => '',
		);
	}

	$notification = $notification_id && function_exists( 'bp_notifications_get_notification' ) ? bp_notifications_get_notification( (int) $notification_id ) : null;
	$recipient    = ! empty( $notification->user_id ) ? (int) $notification->user_id : (int) bp_loggedin_user_id();
	$total        = max( 1, (int) $total );

	$data = array(
		'event'             => $event,
		'recipient_id'      => $recipient,
		'item_id'           => (int) $item_id,
		'secondary_item_id' => (int) $secondary_item_id,
		'actor_id'          => (int) $secondary_item_id,
		'total'             => $total,
		'notification_id'   => (int) $notification_id,
		'format'            => 'string' === $format ? 'string' : 'object',
		'actors'            => array( (int) $secondary_item_id ),
	);

	if ( $args['group'] && $total > 1 && $recipient > 0 ) {
		$data['actors'] = communitykit_notification_unread_actors( $event, $recipient );
	}

	/**
	 * Filters what an event's format callback receives (e.g. the actors and
	 * total of a line that stands for several notifications).
	 *
	 * @since 1.5.0
	 *
	 * @param array $data The notification (see above).
	 * @param array $args The event's arguments.
	 */
	$data = (array) apply_filters( 'communitykit_notification_format_data', $data, $args );

	$result = call_user_func( $args['format'], $data );
	$text   = is_array( $result ) && isset( $result['text'] ) ? (string) $result['text'] : '';
	$link   = is_array( $result ) && isset( $result['link'] ) ? (string) $result['link'] : '';

	if ( 'string' !== $format ) {
		return array(
			'text' => $text,
			'link' => '' !== $link ? $link : ( $recipient > 0 ? bp_get_notifications_permalink( $recipient ) : '' ),
		);
	}

	return '' !== $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text );
}

/**
 * The distinct actors (secondary item ids) of a member's unread
 * notifications of an event, newest first.
 *
 * @since 1.5.0
 *
 * @param string $event        Event id.
 * @param int    $recipient_id Member.
 * @return int[]
 */
function communitykit_notification_unread_actors( $event, $recipient_id ) {
	$args = communitykit_get_notification_event( $event );
	if ( null === $args || ! communitykit_notifications_available() ) {
		return array();
	}

	$rows = BP_Notifications_Notification::get(
		array(
			'user_id'          => (int) $recipient_id,
			'component_name'   => $args['component'],
			'component_action' => $args['action'],
			'is_new'           => true,
			'order_by'         => 'date_notified',
			'sort_order'       => 'DESC',
		)
	);

	$actors = array();
	foreach ( (array) $rows as $row ) {
		$actor = (int) $row->secondary_item_id;
		if ( $actor > 0 && ! in_array( $actor, $actors, true ) ) {
			$actors[] = $actor;
		}
	}

	return $actors;
}

/**
 * "A", "A and B", "A, B and C", "A, B and 3 others": the names of the
 * members who did something, for a grouped notification. Plain text.
 *
 * @since 1.5.0
 *
 * @param int[] $actor_ids Members, the ones to name first.
 * @param int   $total     How many did it (default the count of $actor_ids;
 *                         more when not all are listed).
 * @return string
 */
function communitykit_notification_actors_text( array $actor_ids, $total = 0 ) {
	$actor_ids = array_values( array_unique( array_filter( array_map( 'intval', $actor_ids ) ) ) );
	$total     = max( count( $actor_ids ), (int) $total );

	$name = static function ( $user_id ) {
		return html_entity_decode( (string) bp_core_get_user_displayname( $user_id ), ENT_QUOTES, 'UTF-8' );
	};

	if ( 0 === $total ) {
		return '';
	}

	if ( 1 === $total ) {
		return $name( $actor_ids[0] );
	}

	if ( 2 === $total && 2 === count( $actor_ids ) ) {
		/* translators: 1: a member's name, or several names joined by the list separator, 2: the last name. */
		return sprintf( __( '%1$s and %2$s', 'communitykit-for-buddypress' ), $name( $actor_ids[0] ), $name( $actor_ids[1] ) );
	}

	if ( 3 === $total && 3 === count( $actor_ids ) ) {
		/* translators: 1, 2, 3: members' names. */
		return sprintf( __( '%1$s, %2$s and %3$s', 'communitykit-for-buddypress' ), $name( $actor_ids[0] ), $name( $actor_ids[1] ), $name( $actor_ids[2] ) );
	}

	if ( 1 === count( $actor_ids ) ) {
		$others = $total - 1;
		/* translators: 1: a member's name, 2: how many others. */
		return sprintf( _n( '%1$s and %2$s other', '%1$s and %2$s others', $others, 'communitykit-for-buddypress' ), $name( $actor_ids[0] ), number_format_i18n( $others ) );
	}

	$others = $total - 2;
	/* translators: 1: a member's name, 2: another member's name, 3: how many others. */
	return sprintf( _n( '%1$s, %2$s and %3$s other', '%1$s, %2$s and %3$s others', $others, 'communitykit-for-buddypress' ), $name( $actor_ids[0] ), $name( $actor_ids[1] ), number_format_i18n( $others ) );
}

/*
 * ---------------------------------------------------------------------------
 * Deleting and marking read
 * ---------------------------------------------------------------------------
 */

/**
 * The WHERE arguments of an event's notifications.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $event Event id.
 * @param array  $args  user_id (recipient), item_id, secondary_item_id (actor) or actor_id; each optional.
 * @return array|null Null for an unknown event or without the Notifications component.
 */
function communitykit_notification_where( $event, array $args ) {
	$registered = communitykit_get_notification_event( $event );
	if ( null === $registered || ! communitykit_notifications_available() ) {
		return null;
	}

	$where = array(
		'component_name'   => $registered['component'],
		'component_action' => $registered['action'],
	);

	if ( isset( $args['actor_id'] ) && ! isset( $args['secondary_item_id'] ) ) {
		$args['secondary_item_id'] = $args['actor_id'];
	}

	foreach ( array( 'user_id', 'item_id', 'secondary_item_id' ) as $key ) {
		if ( isset( $args[ $key ] ) ) {
			$where[ $key ] = (int) $args[ $key ];
		}
	}

	return $where;
}

/**
 * Deletes an event's notifications (read and unread) by item, by actor, by
 * recipient, or a combination.
 *
 * @since 1.5.0
 *
 * @param string $event Event id.
 * @param array  $args  Any of user_id (recipient), item_id, secondary_item_id
 *                      or actor_id. At least one is required.
 * @return bool Whether the query ran.
 */
function communitykit_notification_delete( $event, array $args ) {
	$where = communitykit_notification_where( $event, $args );
	if ( null === $where || count( $where ) < 3 ) {
		return false;
	}

	return false !== BP_Notifications_Notification::delete( $where );
}

/**
 * Marks an event's notifications read (or unread again).
 *
 * @since 1.5.0
 *
 * @param string $event  Event id.
 * @param array  $args   Any of user_id (recipient), item_id, secondary_item_id
 *                       or actor_id. At least one is required.
 * @param bool   $is_new False to mark read (default), true to mark unread.
 * @return bool Whether the query ran.
 */
function communitykit_notification_mark_read( $event, array $args, $is_new = false ) {
	$where = communitykit_notification_where( $event, $args );
	if ( null === $where || count( $where ) < 3 ) {
		return false;
	}

	return false !== BP_Notifications_Notification::update( array( 'is_new' => $is_new ? 1 : 0 ), $where );
}

/**
 * Marks a member's notifications about an item read, for every event whose
 * items are of that type: call it when the member views the item. The
 * service calls it itself for activities (on an activity's page).
 *
 * @since 1.5.0
 *
 * @param string $item_type Item type ('activity').
 * @param int    $item_id   Item id.
 * @param int    $user_id   Member (default the logged-in member).
 * @return bool Whether anything was asked.
 */
function communitykit_notification_mark_item_viewed( $item_type, $item_id, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : (int) get_current_user_id();
	$item_id = (int) $item_id;
	if ( $user_id <= 0 || $item_id <= 0 || ! communitykit_notifications_available() ) {
		return false;
	}

	$asked = false;
	foreach ( communitykit_notification_events() as $event => $args ) {
		if ( $args['item_type'] === $item_type ) {
			$asked = communitykit_notification_mark_read(
				$event,
				array(
					'user_id' => $user_id,
					'item_id' => $item_id,
				)
			) || $asked;
		}
	}

	return $asked;
}

/**
 * Marks the logged-in member's notifications about an activity read on the
 * activity's page.
 *
 * @since 1.5.0
 *
 * @param object|null $activity Activity item.
 */
function communitykit_notification_activity_viewed( $activity ) {
	if ( is_user_logged_in() && is_object( $activity ) && ! empty( $activity->id ) ) {
		communitykit_notification_mark_item_viewed( 'activity', (int) $activity->id, (int) bp_loggedin_user_id() );
	}
}

/**
 * Deletes the notifications about deleted activities, for every event whose
 * items are activities, whether or not its module is on.
 *
 * @since 1.5.0
 *
 * @param int[] $activity_ids Deleted activity ids.
 */
function communitykit_notification_activities_deleted( $activity_ids ) {
	if ( ! communitykit_notifications_available() ) {
		return;
	}

	$activity_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $activity_ids ) ) ) );
	if ( array() === $activity_ids ) {
		return;
	}

	foreach ( communitykit_notification_events() as $event => $args ) {
		if ( 'activity' !== $args['item_type'] ) {
			continue;
		}

		foreach ( $activity_ids as $activity_id ) {
			communitykit_notification_delete( $event, array( 'item_id' => $activity_id ) );
		}
	}
}
