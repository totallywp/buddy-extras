<?php
/**
 * The suggestion list of the activity forms, shared by the modules that
 * suggest something while a member types: Mentions (@) and Hashtags (#).
 *
 * - `communitykit_suggestions` (assets/js/suggestions.js, global
 *   communityKit.suggestions): the list, its keyboard and screen-reader
 *   behaviour; a module's script registers what it suggests.
 * - `communitykit_suggestions_style` (assets/css/suggestions.css): its look.
 *
 * Only functions: each module requires this file and registers the assets
 * itself, so it works with the other module off.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the shared script and style (again is harmless).
 *
 * @since 1.5.0
 */
function communitykit_suggestions_register_assets() {
	// The interface layer's composer script: the text field, and ownEscape() keeps Escape the list's own.
	wp_register_script( 'communitykit_suggestions', COMMUNITYKIT_URL . 'assets/js/suggestions.js', array( 'communitykit_composer' ), COMMUNITYKIT_VERSION, true );
	wp_register_style( 'communitykit_suggestions_style', COMMUNITYKIT_URL . 'assets/css/suggestions.css', array(), COMMUNITYKIT_VERSION );
}

/**
 * The text fields of the activity forms, as CSS selectors.
 *
 * @since 1.5.0
 *
 * @return string[]
 */
function communitykit_suggestions_fields() {
	return array(
		'#whats-new',                     // The post form (both packs, Buddy Classic, the Wall).
		'textarea.ac-input',              // Reply forms (both packs, also those loaded later).
		'.communitykit-edit-form__text',  // Edit Activity's edit box.
		'textarea.bp-suggestions',        // Any other activity field that asks BuddyPress for suggestions.
	);
}
