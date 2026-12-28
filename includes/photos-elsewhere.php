<?php
/**
 * Photos, run by another plugin.
 *
 * Until 1.6.0 Photos was a module of this plugin. Since 2.0.0 it is the
 * plugin MediaKit, which shows and keeps the same photos, in the same
 * tables. This file is how the two meet: once per request, before any module
 * loads, CommunityKit asks whether a plugin runs Photos
 * (communitykit_photos_run_elsewhere).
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
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Before communitykit_register_modules (the same priority, hooked later).
add_action( 'plugins_loaded', 'communitykit_photos_ask_elsewhere', 1 );

/**
 * The answer of this request: null until it was asked.
 *
 * @since 1.6.0
 * @access private
 *
 * @return bool|null
 */
function &communitykit_photos_elsewhere_answer() {
	static $answer = null;

	return $answer;
}

/**
 * Asks whether another plugin runs Photos, once.
 *
 * @since 1.6.0
 * @access private
 */
function communitykit_photos_ask_elsewhere() {
	$answer = &communitykit_photos_elsewhere_answer();

	if ( null !== $answer ) {
		return;
	}

	/**
	 * Filters whether another plugin runs Photos in this request.
	 *
	 * Asked once, on plugins_loaded priority 1. Add the filter while your
	 * plugin's main file loads. With true, your plugin answers for every
	 * photo of the site, also for where WordPress itself shows them; see
	 * communitykit_is_module_active (answer for `photos` whether photos are
	 * on), communitykit_photos_component, communitykit_photos_tab_slug and
	 * communitykit_photos_elsewhere_settings.
	 *
	 * @since 1.6.0
	 *
	 * @param bool $elsewhere Whether another plugin runs Photos.
	 */
	$answer = (bool) apply_filters( 'communitykit_photos_run_elsewhere', false );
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
function communitykit_photos_run_elsewhere() {
	$answer = communitykit_photos_elsewhere_answer();

	if ( null === $answer ) {
		_doing_it_wrong( __FUNCTION__, 'Who runs Photos is known from plugins_loaded priority 1 on.', '1.6.0' );
		return false;
	}

	return $answer;
}

/**
 * The slug of the Photos tab on profiles and in groups, in the plugin that
 * runs Photos; `photos` while none does.
 *
 * @since 1.6.0
 *
 * @return string
 */
function communitykit_photos_tab_slug() {
	if ( ! communitykit_photos_run_elsewhere() ) {
		return 'photos';
	}

	/**
	 * Filters the slug of the Photos tab while another plugin runs Photos.
	 * Profile & Group Tabs knows the tab by it, so the tab keeps its place.
	 *
	 * @since 1.6.0
	 *
	 * @param string $slug The slug, `photos` unless the plugin that runs Photos says otherwise.
	 */
	$slug = sanitize_title( (string) apply_filters( 'communitykit_photos_tab_slug', 'photos' ) );

	return '' !== $slug ? $slug : 'photos';
}
