<?php
/**
 * Activity Feed: setup and the stream script (infinite scrolling ACT-02,
 * the "new posts" bar ACT-03). Loaded while the module is active.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the module's parts.
 *
 * @since 1.5.0
 */
function buddy_extras_feed_setup() {
	buddy_extras_feed_scope_setup();
	buddy_extras_feed_refresh_setup();
	add_action( 'wp_enqueue_scripts', 'buddy_extras_feed_enqueue', 30 );
}

/**
 * Whether the page can show an activity stream: BuddyPress's pages of the
 * activity component, members' and groups' pages (their activity tabs, the
 * Wall's feeds).
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_feed_page_has_stream() {
	$has = function_exists( 'is_buddypress' ) && is_buddypress() && ( bp_is_activity_component() || bp_is_user() || bp_is_group() );

	/**
	 * Filters whether the stream script loads on this page.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $has Whether the page can show an activity stream.
	 */
	return (bool) apply_filters( 'buddy_extras_feed_page_has_stream', $has );
}

/**
 * The script's settings for the current member and page.
 *
 * @since 1.5.0
 *
 * @return array
 */
function buddy_extras_feed_script_config() {
	$flavour  = function_exists( 'buddy_extras_ui_flavour' ) ? buddy_extras_ui_flavour() : ( buddy_extras_is_nouveau() ? 'nouveau' : 'legacy' );
	$stream   = buddy_extras_feed_refresh_stream();
	$refresh  = '' !== $stream || ( (bool) buddy_extras_get_setting( 'feed_refresh' ) && is_user_logged_in() && function_exists( 'bp_activity_do_heartbeat' ) && bp_activity_do_heartbeat() );
	$infinite = buddy_extras_feed_autoload_enabled( (int) bp_loggedin_user_id() );

	return array(
		'infinite'   => $infinite,
		'limit'      => max( 1, (int) buddy_extras_get_setting( 'feed_autoload_limit' ) ),
		'refresh'    => $refresh,
		'titleCount' => $refresh && (bool) buddy_extras_get_setting( 'feed_title_count' ),
		'flavour'    => $flavour,
		// Buddy Classic's own stream script does not take part in
		// Heartbeat: the plugin asks for new posts itself there.
		'heartbeat'  => $refresh && 'theme' === $flavour,
		// A profile's stream, for which the module answers (feed-refresh.php).
		'stream'     => '' === $stream ? null : array(
			'name'  => $stream,
			'user'  => (int) bp_displayed_user_id(),
			'pulse' => buddy_extras_feed_refresh_pulse(),
		),
		'topScope'   => defined( 'BUDDY_EXTRAS_FEED_TOP_SCOPE' ) ? BUDDY_EXTRAS_FEED_TOP_SCOPE : '',
	);
}

/**
 * Enqueues the script and style where a stream can be, for what is on.
 *
 * @since 1.5.0
 */
function buddy_extras_feed_enqueue() {
	if ( ! buddy_extras_feed_page_has_stream() ) {
		return;
	}

	$config = buddy_extras_feed_script_config();
	if ( ! $config['infinite'] && ! $config['refresh'] ) {
		return;
	}

	$deps = array( 'wp-i18n' );
	if ( $config['refresh'] ) {
		$deps[] = 'jquery';
		$deps[] = 'heartbeat';
	}

	wp_enqueue_style( 'buddy-extras-feed', BUDDY_EXTRAS_URL . 'assets/css/feed.css', array(), BUDDY_EXTRAS_VERSION );
	wp_enqueue_script( 'buddy-extras-feed', BUDDY_EXTRAS_URL . 'assets/js/feed.js', $deps, BUDDY_EXTRAS_VERSION, true );
	wp_add_inline_script( 'buddy-extras-feed', 'window.buddyExtrasFeed = ' . wp_json_encode( $config ) . ';', 'before' );
	wp_set_script_translations( 'buddy-extras-feed', 'buddy-extras', BUDDY_EXTRAS_DIR . 'languages' );
}
