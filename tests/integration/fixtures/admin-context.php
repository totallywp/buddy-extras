<?php
/**
 * For `wp --require=`, with `--context=admin`: loads wp-admin when a request
 * to wp-admin does, after `init`, whatever version of WP-CLI runs the test.
 *
 * WP-CLI 3 loads wp-admin at the end of `wp_loaded`. WP-CLI 2 loads it as the
 * very first thing on `init`, before any plugin is set up: bbPress, which
 * declares the functions of its admin menu on `init` 0, then stops the process
 * ('function "bbp_admin_separator" not found'). Here what WP-CLI 2 put on
 * `init` is moved to where WP-CLI 3 has it. With WP-CLI 3 there is nothing on
 * `init` to move, and this file does nothing.
 *
 * @package Buddy_Extras
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	exit( 1 );
}

WP_CLI::add_wp_hook(
	'plugins_loaded',
	function () {
		global $wp_filter;
		$on_init = isset( $wp_filter['init'] ) ? ( $wp_filter['init']->callbacks[ PHP_INT_MIN ] ?? array() ) : array();
		foreach ( $on_init as $callback ) {
			$load = $callback['function'];
			if ( ! $load instanceof Closure || ! ( new ReflectionFunction( $load ) )->getClosureThis() instanceof WP_CLI\Context\Admin ) {
				continue;
			}
			remove_action( 'init', $load, PHP_INT_MIN );

			// The plugins are set up for a logged-in administrator, as in wp-admin.
			$admins = get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'orderby' => 'ID',
					'fields'  => 'ID',
				)
			);
			wp_set_current_user( (int) $admins[0] );

			add_action(
				'wp_loaded',
				function () use ( $load ) {
					// WP-CLI 2 loads wp-admin inside a function, where WordPress's own
					// menu stays: the plugins' menus are there, their order is not made.
					add_filter( 'custom_menu_order', '__return_false', PHP_INT_MAX );
					foreach ( array( 'menu', 'submenu', 'compat', 'menu_order', 'default_menu_order' ) as $name ) {
						$GLOBALS[ $name ] = $GLOBALS[ $name ] ?? array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own.
					}
					$load();
				},
				PHP_INT_MAX
			);
		}
	},
	PHP_INT_MIN
);
