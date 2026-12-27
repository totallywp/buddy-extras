<?php
/**
 * Activity Feed: the member's "Load more posts as I scroll" preference on
 * BuddyPress's Settings > Email screen. Loaded with BuddyPress; the section
 * shows only while the module is active and its scrolling part is on.
 *
 * The field is named notifications[communitykit_feed_autoload], so
 * BuddyPress's own Settings > Email handler saves it (it saves every key
 * printed on the bp_notification_settings action), as the notifications
 * layer's preferences do.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'bp_setup_nav', 'communitykit_feed_preferences_hook', 1 );

/**
 * Hooks the section while the module and its scrolling part are on (and
 * the Settings component is there to show it).
 *
 * @since 1.5.0
 */
function communitykit_feed_preferences_hook() {
	if ( communitykit_is_module_active( 'feed' ) && communitykit_get_setting( 'feed_infinite' ) && bp_is_active( 'settings' ) ) {
		add_action( 'bp_notification_settings', 'communitykit_feed_preferences_section', 30 );
	}
}

/**
 * The section: one Yes/No row, in BuddyPress's table format.
 *
 * @since 1.5.0
 */
function communitykit_feed_preferences_section() {
	$user_id = (int) bp_displayed_user_id();
	$key     = COMMUNITYKIT_FEED_AUTOLOAD_META;
	$current = 'no' === get_user_meta( $user_id, $key, true ) ? 'no' : 'yes';
	?>
	<table class="notification-settings" id="communitykit-feed-settings">
		<thead>
			<tr>
				<th class="icon"></th>
				<th class="title"><?php esc_html_e( 'Activity feed', 'communitykit-for-buddypress' ); ?></th>
				<th class="yes"><?php esc_html_e( 'Yes', 'communitykit-for-buddypress' ); ?></th>
				<th class="no"><?php esc_html_e( 'No', 'communitykit-for-buddypress' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr id="communitykit-feed-autoload">
				<td></td>
				<td id="communitykit-feed-autoload-label"><?php esc_html_e( 'Load more posts as I scroll', 'communitykit-for-buddypress' ); ?></td>
				<td class="yes"><input type="radio" name="notifications[<?php echo esc_attr( $key ); ?>]" id="communitykit-feed-autoload-yes" value="yes" <?php checked( $current, 'yes' ); ?>/><label for="communitykit-feed-autoload-yes" class="bp-screen-reader-text"><?php esc_html_e( 'Yes, load more posts as I scroll', 'communitykit-for-buddypress' ); ?></label></td>
				<td class="no"><input type="radio" name="notifications[<?php echo esc_attr( $key ); ?>]" id="communitykit-feed-autoload-no" value="no" <?php checked( $current, 'no' ); ?>/><label for="communitykit-feed-autoload-no" class="bp-screen-reader-text"><?php esc_html_e( 'No, wait until I press Load More', 'communitykit-for-buddypress' ); ?></label></td>
			</tr>
		</tbody>
	</table>
	<?php
}
