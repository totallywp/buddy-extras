<?php
/**
 * Slides, the homepage slideshow, is part of the Buddy Classic theme.
 *
 * Until 1.6.0 it was a module of this plugin. The theme runs it from its
 * version 1.4.0 on, with the same slides. This file is for the sites where
 * nobody runs it: the shortcodes in their pages print nothing, and a notice
 * says where the slides went.
 *
 * Nothing of Slides is deleted here or in uninstall.php: not the slides (post
 * type buddy_classic_slides), not the switch in this plugin's settings
 * (buddy_extras_kept_setting_keys()), not the options with the ids of the
 * slides that came from BuddyBoss 3.x.
 *
 * The theme decides who runs Slides by two names, buddy_extras_slides_init()
 * and bc_extras_slides_init(): never declare them here, nor the template
 * functions and constants it declares for child themes (buddy_extras_slides(),
 * bc_extras_slides(), BUDDY_EXTRAS_SLIDES_*).
 *
 * @package Buddy_Extras
 * @since 2.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Action of the notice's Dismiss link (admin-post.php), and the user meta
 * that remembers it.
 *
 * @since 2.0.0
 */
const BUDDY_EXTRAS_SLIDES_MOVED_DISMISS = 'buddy_extras_slides_moved_dismissed';

add_action( 'init', 'buddy_extras_slides_moved_shortcodes', PHP_INT_MAX );
add_action( 'admin_notices', 'buddy_extras_slides_moved_notice' );
add_action( 'admin_post_' . BUDDY_EXTRAS_SLIDES_MOVED_DISMISS, 'buddy_extras_slides_moved_dismiss' );

/**
 * Gives the shortcode of the slideshow an empty answer where nobody else has
 * registered it, so that a page that holds one never shows it as text.
 *
 * The former name's [bc_extras_slides] is no longer registered here (4.0.0):
 * the plugin declares no name of its former prefix.
 *
 * @since 2.0.0
 * @access private
 */
function buddy_extras_slides_moved_shortcodes() {
	if ( ! shortcode_exists( 'buddy_extras_slides' ) ) {
		add_shortcode( 'buddy_extras_slides', '__return_empty_string' );
	}
}

/**
 * Whether the site has slides that nobody shows. From init on.
 *
 * Not while the active theme has Slides, also when they are switched off
 * there: that is the site's choice. Not with a BuddyBoss 3.x theme either,
 * which has its own.
 *
 * @since 2.0.0
 * @access private
 *
 * @return bool
 */
function buddy_extras_slides_moved_concerns_site() {
	global $wpdb;

	if ( post_type_exists( 'buddy_classic_slides' ) || function_exists( 'buddy_classic_slides_owner' ) || buddy_extras_buddyboss_theme_active() ) {
		return false;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One row, on three screens of wp-admin; WP_Query does not know the statuses of a post type that is not registered.
	return null !== $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ( 'trash', 'auto-draft' ) LIMIT 1", 'buddy_classic_slides' ) );
}

/**
 * Prints the notice on the Dashboard, the Plugins screen and this plugin's
 * settings page, for whoever can manage options, until they dismiss it.
 *
 * @since 2.0.0
 * @access private
 */
function buddy_extras_slides_moved_notice() {
	$screen = get_current_screen();

	if ( null === $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . Buddy_Extras_Settings::PAGE ), true ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), BUDDY_EXTRAS_SLIDES_MOVED_DISMISS, true ) || ! buddy_extras_slides_moved_concerns_site() ) {
		return;
	}

	printf(
		'<div class="notice notice-info buddy-extras-slides-moved"><p>%1$s</p><p><a href="%2$s">%3$s</a></p></div>',
		esc_html__( 'Slides are no longer part of Buddy Extras. Your slides are kept. The Buddy Classic theme, version 1.4.0 or newer, shows them.', 'buddy-extras' ),
		esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . BUDDY_EXTRAS_SLIDES_MOVED_DISMISS ), BUDDY_EXTRAS_SLIDES_MOVED_DISMISS ) ),
		esc_html__( 'Dismiss this notice', 'buddy-extras' )
	);
}

/**
 * Remembers that this user has dismissed the notice, and goes back.
 *
 * @since 2.0.0
 * @access private
 */
function buddy_extras_slides_moved_dismiss() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'buddy-extras' ), 403 );
	}
	check_admin_referer( BUDDY_EXTRAS_SLIDES_MOVED_DISMISS );

	update_user_meta( get_current_user_id(), BUDDY_EXTRAS_SLIDES_MOVED_DISMISS, '1' );

	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
