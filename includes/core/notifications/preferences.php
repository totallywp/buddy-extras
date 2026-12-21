<?php
/**
 * Notifications: members' preferences per event and channel, and their
 * section on BuddyPress's Settings > Email screen.
 *
 * Stored in user meta buddy_extras_notify_<event>_<channel> ('yes' or 'no';
 * no row = the event's default). The Settings > Email section names its
 * fields notifications[<meta key>], so BuddyPress's own form handler saves
 * them (it saves every key printed on the bp_notification_settings action).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Hooked only when there is something to list: BuddyPress shows the
// Settings > Email screen when anything hooks bp_notification_settings.
add_action( 'bp_setup_nav', 'buddy_extras_notification_settings_hook', 1 );

/**
 * The channels of a preference.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function buddy_extras_notification_channels() {
	return array( 'web', 'email' );
}

/**
 * The user meta key of a member's preference.
 *
 * @since 1.5.0
 *
 * @param string $event   Event id.
 * @param string $channel web or email.
 * @return string
 */
function buddy_extras_notification_preference_key( $event, $channel ) {
	return 'buddy_extras_notify_' . $event . '_' . $channel;
}

/**
 * Whether a member gets an event on a channel: their stored preference, or
 * the event's default (always the default for a `required` event).
 *
 * @since 1.5.0
 *
 * @param string $event   Event id.
 * @param int    $user_id Member.
 * @param string $channel web or email.
 * @return bool False for an unknown event or channel, and for email when the event has none.
 */
function buddy_extras_notification_enabled( $event, $user_id, $channel = 'web' ) {
	$args = buddy_extras_get_notification_event( $event );
	if ( null === $args || ! in_array( $channel, buddy_extras_notification_channels(), true ) || ( 'email' === $channel && null === $args['email'] ) ) {
		return false;
	}

	$enabled = ! empty( $args['default'][ $channel ] );
	$user_id = (int) $user_id;

	// Not a matter of preference: no stored choice, default or pause counts.
	if ( $args['required'] ) {
		return $enabled;
	}

	if ( $user_id > 0 ) {
		$key    = buddy_extras_notification_preference_key( $event, $channel );
		$stored = function_exists( 'bp_get_user_meta' ) ? bp_get_user_meta( $user_id, $key, true ) : get_user_meta( $user_id, $key, true );
		if ( 'yes' === $stored || 'no' === $stored ) {
			$enabled = 'yes' === $stored;
		}
	}

	/**
	 * Filters whether a member gets an event on a channel.
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $enabled Their preference, or the event's default.
	 * @param string $event   Event id.
	 * @param int    $user_id Member.
	 * @param string $channel web or email.
	 */
	return (bool) apply_filters( 'buddy_extras_notification_enabled', $enabled, $event, $user_id, $channel );
}

/**
 * Stores a member's preference.
 *
 * @since 1.5.0
 *
 * @param string $event   Event id.
 * @param int    $user_id Member.
 * @param string $channel web or email.
 * @param bool   $enabled Whether they get it.
 * @return bool Whether it was stored.
 */
function buddy_extras_notification_set_enabled( $event, $user_id, $channel, $enabled ) {
	if ( null === buddy_extras_get_notification_event( $event ) || ! in_array( $channel, buddy_extras_notification_channels(), true ) || (int) $user_id <= 0 ) {
		return false;
	}

	$key   = buddy_extras_notification_preference_key( $event, $channel );
	$value = $enabled ? 'yes' : 'no';

	return (bool) ( function_exists( 'bp_update_user_meta' ) ? bp_update_user_meta( (int) $user_id, $key, $value ) : update_user_meta( (int) $user_id, $key, $value ) );
}

/**
 * The events listed on Settings > Email: active events with an email,
 * grouped by module (in the order of buddy_extras_modules(), events without
 * a module last). Not the `required` ones: there is nothing to choose.
 *
 * @since 1.5.0
 *
 * @return array<string, string[]> Module id ('' for none) => event ids.
 */
function buddy_extras_notification_email_events() {
	$groups = array();
	foreach ( array_keys( buddy_extras_modules() ) as $module ) {
		$groups[ $module ] = array();
	}
	$groups[''] = array();

	foreach ( buddy_extras_notification_events() as $event => $args ) {
		if ( null !== $args['email'] && ! $args['required'] && buddy_extras_notification_event_active( $event ) ) {
			$groups[ isset( $groups[ $args['module'] ] ) ? $args['module'] : '' ][] = $event;
		}
	}

	return array_filter( $groups );
}

/**
 * Hooks the Settings > Email section when an active event has an email.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_settings_hook() {
	if ( buddy_extras_notifications_available() && array() !== buddy_extras_notification_email_events() ) {
		add_action( 'bp_notification_settings', 'buddy_extras_notification_settings_section', 20 );
	}
}

/**
 * Prints the Buddy Extras events on BuddyPress's Settings > Email screen,
 * one table per module, with the markup BuddyPress's components use (both
 * template packs style it). Nothing when no active event has an email.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_settings_section() {
	if ( ! buddy_extras_notifications_available() ) {
		return;
	}

	$user_id = (int) bp_displayed_user_id();
	$modules = buddy_extras_modules();

	foreach ( buddy_extras_notification_email_events() as $module => $events ) {
		$title = isset( $modules[ $module ] ) ? $modules[ $module ] : __( 'Other notifications', 'buddy-extras' );
		$slug  = '' !== $module ? $module : 'other';
		?>
		<table class="notification-settings" id="<?php echo esc_attr( 'buddy-extras-' . str_replace( '_', '-', $slug ) . '-notification-settings' ); ?>">
			<thead>
				<tr>
					<th class="icon"></th>
					<th class="title"><?php echo esc_html( $title ); ?></th>
					<th class="yes"><?php esc_html_e( 'Yes', 'buddy-extras' ); ?></th>
					<th class="no"><?php esc_html_e( 'No', 'buddy-extras' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $events as $event ) {
					$args    = buddy_extras_get_notification_event( $event );
					$key     = buddy_extras_notification_preference_key( $event, 'email' );
					$id      = str_replace( '_', '-', $key );
					$current = buddy_extras_notification_enabled( $event, $user_id, 'email' ) ? 'yes' : 'no';
					?>
					<tr id="<?php echo esc_attr( $id ); ?>">
						<td></td>
						<td><?php echo esc_html( (string) call_user_func( $args['label'] ) ); ?></td>
						<td class="yes"><input type="radio" name="notifications[<?php echo esc_attr( $key ); ?>]" id="<?php echo esc_attr( $id . '-yes' ); ?>" value="yes" <?php checked( $current, 'yes' ); ?>/><label for="<?php echo esc_attr( $id . '-yes' ); ?>" class="bp-screen-reader-text"><?php esc_html_e( 'Yes, send email', 'buddy-extras' ); ?></label></td>
						<td class="no"><input type="radio" name="notifications[<?php echo esc_attr( $key ); ?>]" id="<?php echo esc_attr( $id . '-no' ); ?>" value="no" <?php checked( $current, 'no' ); ?>/><label for="<?php echo esc_attr( $id . '-no' ); ?>" class="bp-screen-reader-text"><?php esc_html_e( 'No, do not send email', 'buddy-extras' ); ?></label></td>
					</tr>
					<?php
				}
				?>
			</tbody>
		</table>
		<?php
	}
}
