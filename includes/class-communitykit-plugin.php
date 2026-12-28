<?php
/**
 * Plugin bootstrap: loads the modules at the right moment.
 *
 * @package CommunityKit
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the settings, the migration and the modules.
 *
 * WordPress loads plugins in the order of their folders, so "buddypress" comes
 * first, but nothing here counts on it: BuddyPress starts on plugins_loaded
 * either way. The Wall is a BuddyPress component and is created on bp_include,
 * once BuddyPress knows its active components.
 */
final class CommunityKit_Plugin {

	/**
	 * Hooks everything. Called once from the main plugin file.
	 */
	public static function init() {
		// The shared layers (docs/foundation.md), before everything that uses them.
		require_once COMMUNITYKIT_DIR . 'includes/core/load.php';
		require_once COMMUNITYKIT_DIR . 'includes/class-communitykit-settings.php';
		require_once COMMUNITYKIT_DIR . 'includes/class-communitykit-migration.php';
		require_once COMMUNITYKIT_DIR . 'includes/class-communitykit-old-plugins.php';
		// What the modules load with or without BuddyPress (Polls, say); a
		// module registered later, on communitykit_register_modules, right
		// after that action.
		communitykit_modules_load_always();

		CommunityKit_Settings::register();
		CommunityKit_Migration::register();
		CommunityKit_Old_Plugins::register();

		// Who runs Photos is known once every plugin's file has loaded.
		if ( did_action( 'plugins_loaded' ) ) {
			// This plugin is being activated: that moment has passed.
			self::load_photo_safety();
		} else {
			add_action( 'plugins_loaded', array( __CLASS__, 'load_photo_safety' ), 1 );
		}

		add_action( 'bp_include', array( __CLASS__, 'load_buddypress_modules' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once COMMUNITYKIT_DIR . 'includes/class-communitykit-cli.php';
			WP_CLI::add_command( 'communitykit', 'CommunityKit_CLI' );
		}
	}

	/**
	 * Photos is the plugin MediaKit since 2.0.0. While no plugin runs it,
	 * this loads what keeps the photos of the site private: without it
	 * WordPress itself would show them to anyone. And the notice that says
	 * what to install. With or without BuddyPress.
	 *
	 * @since 2.0.0
	 */
	public static function load_photo_safety() {
		communitykit_photos_ask_elsewhere();

		if ( communitykit_photos_run_elsewhere() ) {
			return;
		}

		require_once COMMUNITYKIT_DIR . 'includes/photo-safety/photos-library.php';
		require_once COMMUNITYKIT_DIR . 'includes/photo-safety/photos-library-admin.php';
		require_once COMMUNITYKIT_DIR . 'includes/photo-safety/photos-notice.php';
	}

	/**
	 * Loads the BuddyPress modules: each registered module's `load` callback,
	 * in load order (Profile & Group Tabs, Edit Activity, the Wall, then other
	 * modules), told whether the module is active. Before them what a post
	 * shows in the place of its photos while no plugin runs Photos, after them
	 * the Nouveau differences, which are loaded whether or not a module is on.
	 *
	 * Runs on bp_include, so only when BuddyPress is active.
	 *
	 * @since 1.5.0 Through the module registry.
	 */
	public static function load_buddypress_modules() {
		if ( ! communitykit_photos_run_elsewhere() && bp_is_active( 'activity' ) ) {
			require_once COMMUNITYKIT_DIR . 'includes/photo-safety/photos-posts.php';
		}

		// How formatted posts look, and headers that fit a phone, whatever module is on.
		if ( ! communitykit_buddyboss_theme_active() ) {
			require_once COMMUNITYKIT_DIR . 'includes/activity-content.php';
			require_once COMMUNITYKIT_DIR . 'includes/phone-header.php';
		}

		// Our BuddyPress templates, after the theme's (10, 12) so a theme can override them.
		bp_register_template_stack( 'CommunityKit_Plugin::template_dir', 13 );

		// Each module loads what it needs whether or not it is on (Profile &
		// Group Tabs and Edit Activity: their functions) and hooks the rest
		// only while it is active (includes/<module>/module.php).
		foreach ( communitykit_modules_in_load_order() as $id => $module ) {
			if ( null !== $module['load'] && is_callable( $module['load'] ) ) {
				call_user_func( $module['load'], communitykit_is_module_active( $id ) );
			}
		}

		// What BuddyPress's Nouveau template pack does differently.
		require_once COMMUNITYKIT_DIR . 'includes/nouveau.php';
	}

	/**
	 * Folder of the plugin's BuddyPress templates, for the template stack.
	 *
	 * @return string
	 */
	public static function template_dir() {
		return COMMUNITYKIT_DIR . 'templates';
	}

	/**
	 * Activation: copies settings and data from BuddyBoss 3.x and from Buddy
	 * Classic before the split.
	 */
	public static function activate() {
		CommunityKit_Migration::run_locked();
	}

	/**
	 * Deactivation: stops the daily cleanup of the moderation log (it is
	 * scheduled again when the plugin runs). Nothing of Photos: its cleanup
	 * and its addresses belong to the plugin that runs it.
	 */
	public static function deactivate() {
		// COMMUNITYKIT_LOG_CLEANUP_HOOK, which is not defined without BuddyPress.
		wp_clear_scheduled_hook( 'communitykit_log_cleanup' );
	}
}
