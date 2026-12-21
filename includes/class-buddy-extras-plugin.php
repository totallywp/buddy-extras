<?php
/**
 * Plugin bootstrap: loads the modules at the right moment.
 *
 * @package Buddy_Extras
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the settings, the migration and the modules.
 *
 * The plugin folder sorts before "buddypress", so this file runs before
 * BuddyPress is loaded. The Wall is a BuddyPress component and is created on
 * bp_include, once BuddyPress knows its active components.
 */
final class Buddy_Extras_Plugin {

	/**
	 * Hooks everything. Called once from the main plugin file.
	 */
	public static function init() {
		// The shared layers (docs/foundation.md), before everything that uses them.
		require_once BUDDY_EXTRAS_DIR . 'includes/core/load.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/class-buddy-extras-settings.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/class-buddy-extras-migration.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/class-buddy-extras-old-plugins.php';
		// Where the slideshow of older versions is now.
		require_once BUDDY_EXTRAS_DIR . 'includes/slides-moved.php';
		// What the modules load with or without BuddyPress (Polls, say); a
		// module registered later, on buddy_extras_register_modules, right
		// after that action.
		buddy_extras_modules_load_always();

		Buddy_Extras_Settings::register();
		Buddy_Extras_Migration::register();
		Buddy_Extras_Old_Plugins::register();

		// Who runs Photos is known once every plugin's file has loaded.
		if ( did_action( 'plugins_loaded' ) ) {
			// This plugin is being activated: that moment has passed.
			self::load_photo_safety();
		} else {
			add_action( 'plugins_loaded', array( __CLASS__, 'load_photo_safety' ), 1 );
		}

		add_action( 'bp_include', array( __CLASS__, 'load_buddypress_modules' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/class-buddy-extras-cli.php';
			WP_CLI::add_command( 'buddy-extras', 'Buddy_Extras_CLI' );
		}
	}

	/**
	 * Photos is the plugin Buddy Media since 2.0.0. While no plugin runs it,
	 * this loads what keeps the photos of the site private: without it
	 * WordPress itself would show them to anyone. And the notice that says
	 * what to install. With or without BuddyPress.
	 *
	 * @since 2.0.0
	 */
	public static function load_photo_safety() {
		buddy_extras_photos_ask_elsewhere();
		buddy_extras_photos_step_aside();

		if ( buddy_extras_photos_run_elsewhere() ) {
			return;
		}

		require_once BUDDY_EXTRAS_DIR . 'includes/photo-safety/photos-library.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/photo-safety/photos-library-admin.php';
		require_once BUDDY_EXTRAS_DIR . 'includes/photo-safety/photos-notice.php';
	}

	/**
	 * Loads the BuddyPress modules: each registered module's `load` callback,
	 * in load order (Profile & Group Tabs, Edit Activity, the Wall, then other
	 * modules), told whether the module is active. Before them what a post
	 * shows in the place of its photos while no plugin runs Photos, after them
	 * the Nouveau differences and the former names, which are loaded whether
	 * or not a module is on.
	 *
	 * Runs on bp_include, so only when BuddyPress is active.
	 *
	 * @since 1.5.0 Through the module registry.
	 */
	public static function load_buddypress_modules() {
		if ( ! buddy_extras_photos_run_elsewhere() && bp_is_active( 'activity' ) ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/photo-safety/photos-posts.php';
		}

		// How formatted posts look, and headers that fit a phone, whatever module is on.
		if ( ! buddy_extras_buddyboss_theme_active() ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/activity-content.php';
			require_once BUDDY_EXTRAS_DIR . 'includes/phone-header.php';
		}

		// Our BuddyPress templates, after the theme's (10, 12) so a theme can override them.
		bp_register_template_stack( 'Buddy_Extras_Plugin::template_dir', 13 );

		// Each module loads what it needs whether or not it is on (Profile &
		// Group Tabs and Edit Activity: their functions) and hooks the rest
		// only while it is active (includes/<module>/module.php).
		foreach ( buddy_extras_modules_in_load_order() as $id => $module ) {
			if ( null !== $module['load'] && is_callable( $module['load'] ) ) {
				call_user_func( $module['load'], buddy_extras_is_module_active( $id ) );
			}
		}

		// What BuddyPress's Nouveau template pack does differently.
		require_once BUDDY_EXTRAS_DIR . 'includes/nouveau.php';
	}

	/**
	 * Folder of the plugin's BuddyPress templates, for the template stack.
	 *
	 * @return string
	 */
	public static function template_dir() {
		return BUDDY_EXTRAS_DIR . 'templates';
	}

	/**
	 * Activation: copies settings and data from BuddyBoss 3.x and from Buddy
	 * Classic before the split.
	 */
	public static function activate() {
		Buddy_Extras_Migration::run_locked();
	}

	/**
	 * Deactivation: stops the daily cleanup of the moderation log (it is
	 * scheduled again when the plugin runs). Nothing of Photos: its cleanup
	 * and its addresses belong to the plugin that runs it.
	 */
	public static function deactivate() {
		// BUDDY_EXTRAS_LOG_CLEANUP_HOOK, which is not defined without BuddyPress.
		wp_clear_scheduled_hook( 'buddy_extras_log_cleanup' );
	}
}
