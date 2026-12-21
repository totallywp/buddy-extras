<?php
/**
 * Photo safety: the notice in wp-admin of a site whose photos nobody shows.
 *
 * Photos is the plugin Buddy Media since 2.0.0. A site that had photos and
 * updates sees them disappear: this says that they are still there and what
 * brings them back, on the Dashboard, the Plugins screen and this plugin's
 * settings page. It cannot be dismissed; it goes away when a plugin runs
 * Photos, or when the site has no photos and Photos was off.
 *
 * Loaded by Buddy_Extras_Plugin::load_photo_safety(), so never while another
 * plugin runs Photos.
 *
 * @package Buddy_Extras
 * @since 2.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_notices', 'buddy_extras_photos_moved_notice' );

/**
 * Whether the site has photos that are not shown, or had Photos switched on.
 *
 * Not with a BuddyBoss 3.x theme, which shows its photos itself.
 *
 * @since 2.0.0
 * @access private
 *
 * @return bool
 */
function buddy_extras_photos_moved_concerns_site() {
	global $wpdb;

	if ( buddy_extras_buddyboss_theme_active() ) {
		return false;
	}

	$settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	if ( ( is_array( $settings ) && ! empty( $settings['photos'] ) ) || buddy_extras_photos_library_active() ) {
		return true;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One row of the photos table, only in wp-admin.
	return buddy_extras_photos_library_has_table() && null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', buddy_extras_photos_library_table() ) );
}

/**
 * The main file of Buddy Media, whatever its folder is called, or ''.
 *
 * @since 2.0.0
 * @access private
 *
 * @return string
 */
function buddy_extras_photos_moved_plugin_file() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	foreach ( get_plugins() as $file => $data ) {
		if ( 'buddy-media' === $data['TextDomain'] ) {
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
 * @since 4.0.0 Only on those three screens.
 * @access private
 */
function buddy_extras_photos_moved_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( null !== $screen && ! in_array( $screen->id, array( 'dashboard', 'dashboard-network', 'plugins', 'plugins-network', 'settings_page_' . Buddy_Extras_Settings::PAGE ), true ) ) {
		return;
	}
	if ( ! current_user_can( 'activate_plugins' ) || ! buddy_extras_photos_moved_concerns_site() ) {
		return;
	}

	$file = buddy_extras_photos_moved_plugin_file();
	$text = __( 'Your photos are safe, but not shown. Install Buddy Media to show them.', 'buddy-extras' );
	$link = '';

	if ( '' === $file ) {
		/**
		 * Filters the address where a site owner gets Buddy Media. With one,
		 * the notice has a button that goes there.
		 *
		 * @since 2.0.0
		 *
		 * @param string $url Address. Empty by default: no button.
		 */
		$url = esc_url( (string) apply_filters( 'buddy_extras_photos_moved_url', '' ) );
		if ( '' !== $url ) {
			$link = '<a class="button button-primary" href="' . $url . '">' . esc_html__( 'Get Buddy Media', 'buddy-extras' ) . '</a>';
		}
	} elseif ( is_plugin_active( $file ) ) {
		// It runs, but not Photos: it is still taking over, or misses
		// something. Its own screens say what.
		$text = __( 'Your photos are safe, but not shown. Buddy Media is active, but it does not show photos yet. Its settings page tells you why.', 'buddy-extras' );
	} elseif ( current_user_can( 'activate_plugin', $file ) ) {
		$link = '<a class="button button-primary" href="' . esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file ) ) . '">' . esc_html__( 'Activate Buddy Media', 'buddy-extras' ) . '</a>';
	}

	printf(
		'<div class="notice notice-warning buddy-extras-photos-moved"><p>%1$s</p>%2$s</div>',
		esc_html( $text ),
		wp_kses_post( '' !== $link ? '<p>' . $link . '</p>' : '' )
	);
}
