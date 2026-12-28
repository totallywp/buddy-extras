<?php
/**
 * Photo safety: the notice in wp-admin of a site whose photos nobody shows.
 *
 * Photos is the plugin MediaKit since 2.0.0. A site that had photos and
 * updates sees them disappear: this says that they are still there and what
 * brings them back, on the Dashboard, the Plugins screen and this plugin's
 * settings page. Each user can dismiss it on the first two; on the settings
 * page it stays. It goes away when a plugin runs Photos, or when the site has
 * no photos.
 *
 * Loaded by CommunityKit_Plugin::load_photo_safety(), so never while another
 * plugin runs Photos.
 *
 * @package CommunityKit
 * @since 2.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Action of admin-post.php that dismisses the notice, and the user meta that
 * remembers it.
 */
const COMMUNITYKIT_PHOTOS_MOVED_DISMISS = 'communitykit_photos_moved_dismissed';

add_action( 'admin_notices', 'communitykit_photos_moved_notice' );
add_action( 'admin_post_' . COMMUNITYKIT_PHOTOS_MOVED_DISMISS, 'communitykit_photos_moved_dismiss' );

/**
 * Whether the site has photos that are not shown.
 *
 * Not with a BuddyBoss 3.x theme, which shows its photos itself.
 *
 * @since 2.0.0
 * @access private
 *
 * @return bool
 */
function communitykit_photos_moved_concerns_site() {
	global $wpdb;

	if ( communitykit_buddyboss_theme_active() ) {
		return false;
	}

	if ( communitykit_photos_library_active() ) {
		return true;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One row of the photos table, only in wp-admin.
	return communitykit_photos_library_has_table() && null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', communitykit_photos_library_table() ) );
}

/**
 * The main file of MediaKit, whatever its folder is called, or ''.
 *
 * @since 2.0.0
 * @access private
 *
 * @return string
 */
function communitykit_photos_moved_plugin_file() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	foreach ( get_plugins() as $file => $data ) {
		if ( 'mediakit-for-buddypress' === $data['TextDomain'] ) {
			return (string) $file;
		}
	}

	return '';
}

/**
 * Prints the notice, for whoever can manage plugins, on the Dashboard, the
 * Plugins screen and this plugin's settings page.
 *
 * @since 2.0.0
 * @since 4.0.0 Only on those three screens; can be dismissed on the first two.
 * @access private
 */
function communitykit_photos_moved_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( null !== $screen && ! in_array( $screen->id, array( 'dashboard', 'dashboard-network', 'plugins', 'plugins-network', 'settings_page_' . CommunityKit_Settings::PAGE ), true ) ) {
		return;
	}
	$stays = null !== $screen && 'settings_page_' . CommunityKit_Settings::PAGE === $screen->id;
	if ( ! current_user_can( 'activate_plugins' ) || ( ! $stays && get_user_meta( get_current_user_id(), COMMUNITYKIT_PHOTOS_MOVED_DISMISS, true ) ) || ! communitykit_photos_moved_concerns_site() ) {
		return;
	}

	$file = communitykit_photos_moved_plugin_file();
	$text = __( 'Your photos are safe, but not shown. Install MediaKit to show them.', 'communitykit-for-buddypress' );
	$link = '';

	if ( '' === $file ) {
		/**
		 * Filters the address where a site owner gets MediaKit. With one,
		 * the notice has a button that goes there.
		 *
		 * @since 2.0.0
		 *
		 * @param string $url Address. Empty by default: no button.
		 */
		$url = esc_url( (string) apply_filters( 'communitykit_photos_moved_url', '' ) );
		if ( '' !== $url ) {
			$link = '<a class="button button-primary" href="' . $url . '">' . esc_html__( 'Get MediaKit', 'communitykit-for-buddypress' ) . '</a>';
		}
	} elseif ( is_plugin_active( $file ) ) {
		// It runs, but not Photos: it is still taking over, or misses
		// something. Its own screens say what.
		$text = __( 'Your photos are safe, but not shown. MediaKit is active, but it does not show photos yet. Its settings page tells you why.', 'communitykit-for-buddypress' );
	} elseif ( current_user_can( 'activate_plugin', $file ) ) {
		$link = '<a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file ) ) . '">' . esc_html__( 'Activate MediaKit', 'communitykit-for-buddypress' ) . '</a>';
	}

	if ( ! $stays ) {
		$link .= ( '' !== $link ? ' ' : '' ) . '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . COMMUNITYKIT_PHOTOS_MOVED_DISMISS ), COMMUNITYKIT_PHOTOS_MOVED_DISMISS ) ) . '">' . esc_html__( 'Dismiss this notice', 'communitykit-for-buddypress' ) . '</a>';
	}

	printf(
		'<div class="notice notice-warning communitykit-photos-moved"><p>%1$s</p>%2$s</div>',
		esc_html( $text ),
		wp_kses_post( '' !== $link ? '<p>' . $link . '</p>' : '' )
	);
}

/**
 * Remembers that this user has dismissed the notice, and goes back.
 *
 * @since 4.0.0
 * @access private
 */
function communitykit_photos_moved_dismiss() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'communitykit-for-buddypress' ), 403 );
	}
	check_admin_referer( COMMUNITYKIT_PHOTOS_MOVED_DISMISS );

	update_user_meta( get_current_user_id(), COMMUNITYKIT_PHOTOS_MOVED_DISMISS, '1' );

	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
