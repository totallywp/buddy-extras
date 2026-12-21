<?php
/**
 * The plugin's former name: Buddy Classic Extras (folder buddy-classic-extras).
 *
 * Buddy Extras was called Buddy Classic Extras until 1.2.x, with the code
 * prefix bc_extras_. Its stored names (options, meta keys, tables, the
 * notification component, the cron hook, the query arguments of its links)
 * kept their values, so a site that switches from the old copy to this one
 * keeps its settings and content. This file makes sure that deleting the old
 * copy through the Plugins screen while this plugin is active never runs the
 * old copy's "delete the slides and settings" uninstall: the settings are
 * this plugin's now, and the slides are the Buddy Classic theme's.
 *
 * Since 4.0.0 the plugin no longer declares the former bc_extras_ function
 * names.
 *
 * The old theme support flag is read in buddy_extras_theme_integration().
 * The slideshow's old names are the theme's (includes/slides-moved.php).
 *
 * @package Buddy_Extras
 * @since 1.3.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'pre_uninstall_plugin', 'buddy_extras_keep_data_from_former_uninstall' );

/**
 * Before WordPress deletes the old copy (Buddy Classic Extras), makes its
 * uninstall.php see "delete data" switched off, so it leaves the shared
 * slides and settings alone.
 *
 * @since 1.3.0
 *
 * @param string $plugin Plugin file being uninstalled.
 */
function buddy_extras_keep_data_from_former_uninstall( $plugin ) {
	if ( BUDDY_EXTRAS_FORMER_PLUGIN === $plugin ) {
		add_filter( 'option_' . BUDDY_EXTRAS_SETTINGS_OPTION, 'buddy_extras_settings_without_delete_data' );
	}
}

/**
 * The settings with "delete data" off (for the old copy's uninstall only).
 *
 * @since 1.3.0
 *
 * @param mixed $settings The stored settings.
 * @return mixed
 */
function buddy_extras_settings_without_delete_data( $settings ) {
	if ( is_array( $settings ) ) {
		$settings['delete_data'] = false;
	}
	return $settings;
}
