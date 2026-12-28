<?php
/**
 * For `wp --require=`: lets WordPress load other-plugin.php as an active
 * plugin of this one process, before or after CommunityKit
 * (BX_PHOTOS_ELSEWHERE_ORDER), with every module of CommunityKit on, and as
 * an AJAX request with BX_PHOTOS_ELSEWHERE_AJAX. Nothing is stored or
 * installed.
 *
 * @package CommunityKit
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/admin-context.php';

WP_CLI::add_wp_hook(
	'option_active_plugins',
	function ( $plugins ) {
		$order  = getenv( 'BX_PHOTOS_ELSEWHERE_ORDER' );
		$plugin = basename( dirname( __DIR__, 4 ) ) . '/tests/integration/fixtures/photos-elsewhere/other-plugin.php';
		if ( ! is_array( $plugins ) || ! in_array( $order, array( 'before', 'after' ), true ) ) {
			return $plugins;
		}

		$plugins = array_diff( $plugins, array( $plugin ) );

		return 'before' === $order ? array_merge( array( $plugin ), $plugins ) : array_merge( $plugins, array( $plugin ) );
	}
);

WP_CLI::add_wp_hook(
	'option_communitykit_settings',
	function ( $settings ) {
		foreach ( glob( dirname( __DIR__, 4 ) . '/includes/*/module.php' ) as $file ) {
			$settings[ str_replace( '-', '_', basename( dirname( $file ) ) ) ] = true;
		}

		return $settings;
	}
);

if ( getenv( 'BX_PHOTOS_ELSEWHERE_AJAX' ) ) {
	define( 'DOING_AJAX', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, which makes this an AJAX request.
}
