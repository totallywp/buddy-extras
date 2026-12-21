<?php
/**
 * The look of formatted posts and replies in the stream
 * (assets/css/activity-content.css): lists, quotes, code and struck text.
 *
 * Always on, whatever module is: the formatting is part of the stored post.
 * Until 2.0.0 the Rich Text Editor loaded this while it was on; that editor is
 * in Buddy Extras Pro now (docs/pro.md) and loads nothing of its own for it.
 *
 * @package Buddy_Extras
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_enqueue_scripts', 'buddy_extras_activity_content_assets', 20 );
// A page that turns out to show entries: a block, a widget, another plugin's
// loop. The style is printed with the footer's then.
add_action( 'bp_before_activity_entry', 'buddy_extras_activity_content_style' );

/**
 * Whether this page shows posts, or gets them afterwards (Nouveau's stream
 * comes in a request of its own): the activity pages, a member's activity, a
 * group's, and a page another plugin says shows entries.
 *
 * @since 3.0.0
 *
 * @return bool
 */
function buddy_extras_activity_content_is_screen() {
	if ( ! is_buddypress() ) {
		return buddy_extras_ui_is_screen();
	}

	return bp_is_active( 'activity' ) && ( bp_is_activity_component() || bp_is_group_activity() );
}

/**
 * Loads the style in the head of the pages that show posts, for everyone.
 *
 * @since 3.0.0
 */
function buddy_extras_activity_content_assets() {
	wp_register_style( 'buddy_extras_activity_content', BUDDY_EXTRAS_URL . 'assets/css/activity-content.css', array(), BUDDY_EXTRAS_VERSION );
	if ( buddy_extras_activity_content_is_screen() ) {
		buddy_extras_activity_content_style();
	}
}

/**
 * Loads the style. A second call does nothing.
 *
 * @since 3.0.0
 */
function buddy_extras_activity_content_style() {
	wp_enqueue_style( 'buddy_extras_activity_content' );
}
