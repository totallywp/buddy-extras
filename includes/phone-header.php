<?php
/**
 * The header of members and groups on a phone, with BuddyPress Nouveau.
 *
 * On screens up to 782 pixels Nouveau makes the avatar in a header with a
 * cover image as wide as the page (bp_nouveau_theme_cover_image()) and gives
 * it padding on top of that. A theme that does not set box-sizing, as most
 * block themes, then has a page wider than the screen: a phone zooms out, and
 * taps can land beside their button.
 *
 * Always on, whatever module is: our buttons are in that header too.
 *
 * @package Buddy_Extras
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// After BuddyPress loaded its styles (10).
add_action( 'wp_enqueue_scripts', 'buddy_extras_phone_header_style', 20 );

/**
 * Counts the padding of the avatar in its width. Goes with Nouveau's own
 * stylesheet: without that (the Legacy templates, a theme with styles of its
 * own) nothing is printed.
 *
 * @since 3.0.0
 */
function buddy_extras_phone_header_style() {
	if ( ! bp_is_user() && ! bp_is_group() ) {
		return;
	}

	wp_add_inline_style( 'bp-nouveau', '@media screen and (max-width: 782px) { #buddypress #item-header-cover-image #item-header-avatar { box-sizing: border-box; } }' );
}
