<?php
/**
 * Photos, run by another plugin.
 *
 * Until 1.6.0 Photos was a module of this plugin. Since 2.0.0 it is the
 * plugin Buddy Media, which shows and keeps the same photos, in the same
 * tables. This file is how the two meet: once per request, before any module
 * loads, Buddy Extras asks whether a plugin runs Photos
 * (buddy_extras_photos_run_elsewhere).
 *
 * With a yes, the features that work together with photos (Block and Mute,
 * Post Audience, Profile & Group Tabs, ...) go through that plugin's filters.
 * With a no, nobody shows the photos, and includes/photo-safety/ keeps them
 * private until somebody does.
 *
 * The answer is asked on plugins_loaded, priority 1: every plugin's main file
 * has loaded by then, so it does not matter which came first.
 *
 * Notes: docs/features/photos-elsewhere.md.
 *
 * @package Buddy_Extras
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option (autoloaded): "1" once this plugin has left Photos. Nothing of 2.0.0
 * reads it but buddy_extras_photos_step_aside(); it is for a site that goes
 * back to 1.6.0, which then looks at all photos again before it shows one.
 *
 * @since 1.6.0
 */
const BUDDY_EXTRAS_PHOTOS_ELSEWHERE_OPTION = 'buddy_extras_photos_elsewhere';

// Before buddy_extras_register_modules (the same priority, hooked later).
add_action( 'plugins_loaded', 'buddy_extras_photos_ask_elsewhere', 1 );

/**
 * The answer of this request: null until it was asked.
 *
 * @since 1.6.0
 * @access private
 *
 * @return bool|null
 */
function &buddy_extras_photos_elsewhere_answer() {
	static $answer = null;

	return $answer;
}

/**
 * Asks whether another plugin runs Photos, once.
 *
 * @since 1.6.0
 * @access private
 */
function buddy_extras_photos_ask_elsewhere() {
	$answer = &buddy_extras_photos_elsewhere_answer();

	if ( null !== $answer ) {
		return;
	}

	/**
	 * Filters whether another plugin runs Photos in this request.
	 *
	 * Asked once, on plugins_loaded priority 1. Add the filter while your
	 * plugin's main file loads. With true, your plugin answers for every
	 * photo of the site, also for where WordPress itself shows them; see
	 * buddy_extras_is_module_active (answer for `photos` whether photos are
	 * on), buddy_extras_photos_component, buddy_extras_photos_tab_slug and
	 * buddy_extras_photos_elsewhere_settings.
	 *
	 * @since 1.6.0
	 *
	 * @param bool $elsewhere Whether another plugin runs Photos.
	 */
	$answer = (bool) apply_filters( 'buddy_extras_photos_run_elsewhere', false );
}

/**
 * Whether another plugin runs Photos: the fixed answer of this request.
 *
 * Known from plugins_loaded priority 1 on. Asked earlier, it is false and
 * reported to the developer.
 *
 * @since 1.6.0
 *
 * @return bool
 */
function buddy_extras_photos_run_elsewhere() {
	$answer = buddy_extras_photos_elsewhere_answer();

	if ( null === $answer ) {
		_doing_it_wrong( __FUNCTION__, 'Who runs Photos is known from plugins_loaded priority 1 on.', '1.6.0' );
		return false;
	}

	return $answer;
}

/**
 * The slug the Photos tab had in this plugin: a constant the site defined, or
 * the stored "Photos slug".
 *
 * @since 2.0.0
 * @access private
 *
 * @return string
 */
function buddy_extras_photos_stored_slug() {
	$slug = buddy_extras_legacy_defined_photos_slug();
	if ( '' === $slug && defined( 'BUDDY_EXTRAS_PHOTOS_SLUG' ) ) {
		$slug = sanitize_title( (string) constant( 'BUDDY_EXTRAS_PHOTOS_SLUG' ) );
	}
	if ( '' === $slug ) {
		$settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() );
		$slug     = is_array( $settings ) && is_string( $settings['photos_slug'] ?? null ) ? sanitize_title( $settings['photos_slug'] ) : '';
	}

	return '' !== $slug ? $slug : 'photos';
}

/**
 * The slug of the Photos tab on profiles and in groups, in the plugin that
 * runs Photos.
 *
 * @since 1.6.0
 *
 * @return string
 */
function buddy_extras_photos_tab_slug() {
	$stored = buddy_extras_photos_stored_slug();
	if ( ! buddy_extras_photos_run_elsewhere() ) {
		return $stored;
	}

	/**
	 * Filters the slug of the Photos tab while another plugin runs Photos.
	 * Profile & Group Tabs knows the tab by it, so the tab keeps its place.
	 *
	 * @since 1.6.0
	 *
	 * @param string $slug The "Photos slug" Photos had in this plugin.
	 */
	$slug = sanitize_title( (string) apply_filters( 'buddy_extras_photos_tab_slug', $stored ) );

	return '' !== $slug ? $slug : $stored;
}

/**
 * The stored Photos settings, exactly as they are stored.
 *
 * @since 2.0.0
 * @access private
 *
 * @return array<string, mixed> Only the keys that are stored.
 */
function buddy_extras_photos_stored_settings() {
	$settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() );

	return is_array( $settings ) ? array_intersect_key( $settings, array_flip( buddy_extras_photos_setting_keys() ) ) : array();
}

/**
 * Leaves Photos, once per site, whether or not another plugin runs it yet:
 * the daily clean-up of 1.6.0 goes, and the rewrite rules are built again
 * without its photos page.
 *
 * @since 1.6.0
 * @since 2.0.0 Also while no plugin runs Photos.
 * @access private
 */
function buddy_extras_photos_step_aside() {
	if ( isset( wp_load_alloptions()[ BUDDY_EXTRAS_PHOTOS_ELSEWHERE_OPTION ] ) ) {
		return;
	}

	update_option( BUDDY_EXTRAS_PHOTOS_ELSEWHERE_OPTION, '1', true );
	wp_clear_scheduled_hook( 'bc_extras_photos_cleanup_pending_uploads' );
	delete_option( 'rewrite_rules' );
}
