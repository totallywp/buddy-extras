<?php
/**
 * BuddyPress's Nouveau template pack (the default of a new BuddyPress site).
 *
 * The Wall and Edit Activity use hooks that both of BuddyPress's
 * template packs fire, so most of them works in Nouveau as it does in
 * Legacy. Nouveau differs in two ways, which this file covers:
 *
 * - It posts updates through its own AJAX handler (which answers in JSON),
 *   so the Wall's handler steps aside and the mention of the profile's owner
 *   is added to the request instead.
 * - It loads the activity stream after the page (in an AJAX request), so a
 *   script that Legacy loads when the first button is printed has to be
 *   loaded with the page. Since 1.5.0 the interface layer does this for
 *   every entry action (communitykit_ui_enqueue_assets()).
 *
 * Loaded on bp_include; every hook checks the template pack when it runs
 * (communitykit_is_nouveau()), because the pack is only known once the theme
 * is set up.
 *
 * @package CommunityKit
 * @since 1.4.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_post_update', 'communitykit_nouveau_wall_mention', 2 );

/**
 * A post from another member's profile mentions that member, so it shows on
 * their Wall: adds the mention to the request before Nouveau's handler
 * (bp_nouveau_ajax_post_update(), priority 10) posts it.
 *
 * In Legacy the Wall's own handler does this (communitykit_wall_post_update()).
 * Runs after the Photos module read the photos of the request (priority 1).
 *
 * @since 1.4.0
 * @since 1.7.0 Refuses such a post by a member who is not a friend.
 */
function communitykit_nouveau_wall_mention() {
	if ( ! communitykit_is_nouveau() || ! communitykit_is_module_active( 'wall' ) || ! is_user_logged_in() ) {
		return;
	}

	if ( ! isset( $_POST['_wpnonce_post_update'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce_post_update'] ) ), 'post_update' ) ) {
		return;
	}

	// Only posts to a member's profile: Nouveau sends "user" for them.
	$object = isset( $_POST['object'] ) ? sanitize_key( wp_unslash( $_POST['object'] ) ) : '';
	if ( 'user' !== $object || ! bp_is_user() || bp_is_my_profile() ) {
		return;
	}

	$refusal = communitykit_wall_post_refusal();
	if ( '' !== $refusal ) {
		wp_send_json_error( array( 'message' => $refusal ) );
	}

	if ( empty( $_POST['content'] ) || ! is_string( $_POST['content'] ) ) {
		return;
	}

	// Left as posted (slashed): BuddyPress's handler reads it next and
	// filters it with kses before saving, as it does without the mention.
	$_POST['content'] = '@' . bp_get_displayed_user_username() . ' ' . $_POST['content']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passed on to bp_nouveau_ajax_post_update(), which sanitises it (bp_activity_filter_kses).
}

/**
 * Loads Edit Activity's script and style with every page that can show
 * activity entries.
 *
 * Nouveau prints the entries in an AJAX request after the page loaded, so
 * the Edit buttons cannot load the script when they are printed, as they do
 * in Legacy (communitykit_edit_activity_button()).
 *
 * @since 1.4.0
 * @since 1.5.0 No longer hooked: the interface layer loads every entry
 *              action's assets with the page in Nouveau
 *              (communitykit_ui_enqueue_assets()). Kept for code that calls it.
 */
function communitykit_nouveau_edit_activity_assets() {
	if ( ! communitykit_is_nouveau() || ! is_user_logged_in() || ! communitykit_is_module_active( 'edit_activity' ) ) {
		return;
	}

	if ( communitykit_ui_is_screen() ) {
		communitykit_edit_activity_enqueue();
	}
}
