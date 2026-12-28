<?php
/**
 * Integration test for includes/old-setups.php: the plugin reads what a site
 * set up for BuddyBoss 3.x or Buddy Classic, and declares none of the old
 * names (4.0.0).
 *
 * Run through tests/integration/run.sh, which loads legacy-constants-stub.php
 * with `wp --require`, so BUDDYBOSS_WALL_ENABLED (true) is defined before the
 * plugin loads, like in a BuddyBoss 3.x wp-config.php.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $d_failures, $d_passes;

$d_failures = array();
$d_passes   = 0;

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function d_assert( $condition, $message ) {
	global $d_failures, $d_passes;
	if ( $condition ) {
		++$d_passes;
	} else {
		$d_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

// What the site defined is read.
d_assert( true === communitykit_legacy_module_override( 'wall' ), 'the Wall constant the site defined is read' );
d_assert( communitykit_is_module_enabled( 'wall' ), 'and it switches the Wall on' );

// None of the old names is declared. Buddy Classic declares constants and globals of its own for child themes.
if ( 'buddy-classic' === get_template() ) {
	WP_CLI::log( '   (Buddy Classic is active: it declares the old constants and globals itself, not checked)' );
} else {
	foreach ( array( 'BUDDY_CLASSIC_WALL_ENABLED', 'BUDDYBOSS_PICS_ENABLED', 'BUDDY_CLASSIC_PICS_ENABLED', 'BUDDY_CLASSIC_PICS_SLUG' ) as $d_constant ) {
		d_assert( ! defined( $d_constant ), "{$d_constant} is not defined" );
	}
	foreach ( array( 'buddyboss_wall', 'buddy_classic_wall' ) as $d_global ) {
		d_assert( ! isset( $GLOBALS[ $d_global ] ), '$' . $d_global . ' is not set' );
	}
}
foreach ( array( 'wall_add_likes_comments', 'bc_extras_wall', 'bc_extras_photos', 'bc_extras_modules', 'bc_extras_is_module_active', 'bc_extras_wall_likes', 'bc_extras_wall_has_likes', 'bc_extras_wall_is_friend' ) as $d_function ) {
	d_assert( ! function_exists( $d_function ), "{$d_function}() is not declared" );
}
d_assert( ! shortcode_exists( 'bc_extras_slides' ), '[bc_extras_slides] is not registered' );
d_assert( ! shortcode_exists( 'buddy_extras_slides' ), 'nor [buddy_extras_slides]' );

// @phpstan-ignore if.alwaysFalse ($d_failures is filled by d_assert() through a global.)
if ( $d_failures ) {
	WP_CLI::error( sprintf( 'Old setups: %d passed, %d failed.', $d_passes, count( $d_failures ) ) );
}
WP_CLI::success( sprintf( 'Old setups: %d passed.', $d_passes ) );
