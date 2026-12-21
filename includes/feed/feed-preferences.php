<?php
/**
 * Activity Feed: the member's "Load more posts as I scroll" preference on
 * BuddyPress's Settings > Email screen. Loaded with BuddyPress; the section
 * shows only while the module is active and its scrolling part is on.
 *
 * The field is named notifications[buddy_extras_feed_autoload], so
 * BuddyPress's own Settings > Email handler saves it (it saves every key
 * printed on the bp_notification_settings action), as the notifications
 * layer's preferences do.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'bp_setup_nav', 'buddy_extras_feed_preferences_hook', 1 );

/**
 * Hooks the section while the module and its scrolling part are on (and
 * the Settings component is there to show it).
 *
 * @since 1.5.0
 */
function buddy_extras_feed_preferences_hook() {
	if ( buddy_extras_is_module_active( 'feed' ) && buddy_extras_get_setting( 'feed_infinite' ) && bp_is_active( 'settings' ) ) {
		add_action( 'bp_notification_settings', 'buddy_extras_feed_preferences_section', 30 );
	}
}

/**
 * The section: one Yes/No row, in BuddyPress's table format.
 *
 * @since 1.5.0
 */
function buddy_extras_feed_preferences_section() {
	$user_id = (int) bp_displayed_user_id();
	$key     = BUDDY_EXTRAS_FEED_AUTOLOAD_META;
	$current = 'no' === get_user_meta( $user_id, $key, true ) ? 'no' : 'yes';
	?>
	<table class="notification-settings" id="buddy-extras-feed-settings">
		<thead>
			<tr>
				<th class="icon"></th>
				<th class="title"><?php esc_html_e( 'Activity feed', 'buddy-extras' ); ?></th>
				<th class="yes"><?php esc_html_e( 'Yes', 'buddy-extras' ); ?></th>
				<th class="no"><?php esc_html_e( 'No', 'buddy-extras' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr id="buddy-extras-feed-autoload">
				<td></td>
				<td id="buddy-extras-feed-autoload-label"><?php esc_html_e( 'Load more posts as I scroll', 'buddy-extras' ); ?></td>
				<td class="yes"><input type="radio" name="notifications[<?php echo esc_attr( $key ); ?>]" id="buddy-extras-feed-autoload-yes" value="yes" <?php checked( $current, 'yes' ); ?>/><label for="buddy-extras-feed-autoload-yes" class="bp-screen-reader-text"><?php esc_html_e( 'Yes, load more posts as I scroll', 'buddy-extras' ); ?></label></td>
				<td class="no"><input type="radio" name="notifications[<?php echo esc_attr( $key ); ?>]" id="buddy-extras-feed-autoload-no" value="no" <?php checked( $current, 'no' ); ?>/><label for="buddy-extras-feed-autoload-no" class="bp-screen-reader-text"><?php esc_html_e( 'No, wait until I press Load More', 'buddy-extras' ); ?></label></td>
			</tr>
		</tbody>
	</table>
	<?php
}
