<?php
/**
 * What this request has loaded of this plugin that is about photos, one name
 * per line: functions, classes and constants, hooks (with priority and number
 * of arguments), shortcodes, scripts and styles, image sizes, cron events and
 * rewrite rules.
 *
 * The lists beside this file hold every name that may be there: while no
 * plugin runs Photos (loaded-nobody.txt) and while another one does
 * (loaded-elsewhere.txt). test-photos-gone.php compares with them, in every
 * kind of request. A name that is new in them is either a rule that keeps
 * photos private, or a place where another feature works together with the
 * plugin that runs Photos; anything else belongs to that plugin. To make them
 * again, and read the difference:
 *
 *     BX_WRITE_LOADED=1 wp eval-file tests/integration/test-photos-gone.php
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * The lines.
 *
 * @return string[]
 */
function bx_loaded_lines() {
	global $wp_filter, $wp_rewrite, $shortcode_tags;
	$dir  = realpath( COMMUNITYKIT_DIR ) . '/';
	$ours = function ( $reflection ) use ( $dir ) {
		$file = (string) realpath( (string) $reflection->getFileName() );
		return 0 === strpos( $file, $dir ) && 0 !== strpos( $file, $dir . 'tests/' ) ? substr( $file, strlen( $dir ) ) : '';
	};

	$lines = array();
	foreach ( get_defined_functions()['user'] as $name ) {
		if ( $ours( new ReflectionFunction( $name ) ) ) {
			$lines[] = 'function ' . $name;
		}
	}
	foreach ( get_declared_classes() as $name ) {
		if ( $ours( new ReflectionClass( $name ) ) ) {
			$lines[] = 'class ' . $name;
		}
	}
	foreach ( get_defined_constants( true )['user'] as $name => $value ) {
		if ( preg_match( '/^(COMMUNITYKIT|MEDIAKIT_BP|BUDDY_CLASSIC|BUDDYBOSS)_/', $name ) ) {
			$lines[] = 'constant ' . $name . ( is_bool( $value ) ? ' ' . wp_json_encode( $value ) : '' );
		}
	}
	foreach ( array_keys( wp_get_registered_image_subsizes() ) as $name ) {
		if ( preg_match( '/^(buddy_classic|communitykit|mediakit_bp|buddyboss)/', $name ) ) {
			$lines[] = 'image size ' . $name;
		}
	}
	foreach ( _get_cron_array() as $events ) {
		foreach ( array_keys( $events ) as $name ) {
			if ( preg_match( '/^(communitykit|mediakit_bp)/', $name ) ) {
				$lines[] = 'cron ' . $name;
			}
		}
	}
	// Built anew, not stored.
	foreach ( $wp_rewrite->rewrite_rules() as $rule => $query ) {
		if ( false !== strpos( $query, 'communitykit' ) || false !== strpos( $query, 'mediakit_bp' ) ) {
			$lines[] = 'rewrite ' . $rule . ' ' . $query;
		}
	}
	foreach ( array( 'script' => wp_scripts(), 'style' => wp_styles() ) as $kind => $assets ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
		foreach ( $assets->registered as $handle => $asset ) {
			if ( is_string( $asset->src ) && false !== strpos( $asset->src, COMMUNITYKIT_URL ) ) {
				$lines[] = $kind . ' ' . $handle . ' ' . basename( $asset->src );
			}
			foreach ( preg_grep( '/^(communitykit|mediakit_bp)_photo/', $asset->deps ) as $needs ) {
				$lines[] = $kind . ' ' . $handle . ' needs ' . $needs;
			}
		}
	}

	$callbacks = array();
	foreach ( $shortcode_tags as $tag => $callback ) {
		$callbacks[] = array( 'shortcode ' . $tag, $callback );
	}
	$hooks = $wp_filter;
	ksort( $hooks );
	foreach ( $hooks as $tag => $hook ) {
		$priorities = $hook->callbacks;
		ksort( $priorities );
		foreach ( $priorities as $priority => $added ) {
			foreach ( $added as $callback ) {
				$callbacks[] = array( "hook {$tag} {$priority} {$callback['accepted_args']}", $callback['function'] );
			}
		}
	}
	foreach ( $callbacks as $item ) {
		list( $what, $callback ) = $item;
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback );
			}
			if ( is_array( $callback ) ) {
				$reflection = new ReflectionMethod( $callback[0], $callback[1] );
				$name       = ( is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0] ) . '::' . $callback[1];
			} else {
				$reflection = new ReflectionFunction( $callback );
				$name       = $callback instanceof Closure ? 'closure' : $callback;
			}
		} catch ( ReflectionException $e ) {
			continue;
		}
		$file = $ours( $reflection );
		if ( '' !== $file ) {
			$lines[] = $what . ' ' . $name . ( 'closure' === $name ? ' in ' . $file : '' );
		} elseif ( is_string( $name ) && preg_match( '/^buddy_(extras|classic)_/i', $name ) ) {
			$lines[] = $what . ' ' . $name;
		}
	}

	// The old constants of photos have a check of their own: a theme may define them too.
	$lines = array_unique( preg_grep( '/^constant (BUDDYBOSS|BUDDY_CLASSIC)_PICS_/', $lines, PREG_GREP_INVERT ) );
	$lines = preg_grep( '/photo|album|media|_pics?(_|\b)|pictures/i', $lines );
	sort( $lines );

	return $lines;
}
