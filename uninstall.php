<?php
/**
 * Uninstall: removes nothing unless the site opted in.
 *
 * With "Delete these settings when the plugin is deleted" ticked on
 * Settings > Buddy Extras, deleting the plugin removes its own options and
 * network options, the members' user meta of the plugin (buddy_extras_*: notification
 * preferences, the Activity Feed choice, Following's totals, a running
 * suspension, an unread warning, who was put on approval or trusted), the two
 * relation tables (follows, blocks,
 * bookmarks, reactions and the copy of the likes: rows that mean nothing
 * without the plugin), the two of the safety layer (the warnings and
 * suspensions, the moderation log), the tables the modules declare (their
 * `tables`) and what the modules of Buddy Extras Pro stored, which does
 * nothing without this plugin (includes/pro-modules.php). Deleting Pro alone
 * has an uninstall of its own.
 * Activity posts (shares included, and those that wait for a moderator or
 * were not approved), their meta (polls, GIFs, link previews),
 * likes (BuddyPress favorites), uploaded photos and copied preview pictures
 * are never removed: they belong to the members, and the theme and BuddyPress still
 * show them. Nothing of Photos is removed: not its tables, not its options,
 * and not the Photos settings, which stay in this plugin's settings option.
 * They belong to the plugin that runs Photos, Buddy Media, and to whoever
 * installs it later.
 * Nothing of Slides is removed either: not a slide, not the switch Slides had
 * here (stored with the settings) and not the records of which slides came
 * from BuddyBoss 3.x. They belong to the Buddy Classic theme, which reads them.
 *
 * @package Buddy_Extras
 * @since 1.0.0
 */

// Exit unless WordPress is uninstalling the plugin.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$buddy_extras_settings = get_option( 'bc_extras_settings', array() );

if ( ! is_array( $buddy_extras_settings ) || empty( $buddy_extras_settings['delete_data'] ) ) {
	return;
}

// Every option the plugin writes, but those of Photos and Slides (see above):
// the core options and those of each module, from the module registry. The
// plugin is not loaded here, so its registry file is loaded directly (it
// registers the built-in modules from their folders).
require_once __DIR__ . '/includes/core/modules/registry.php';
// Defines a class only (the relation tables' names).
require_once __DIR__ . '/includes/core/relations/class-buddy-extras-relations-schema.php';
// The same for the warnings and suspensions and the log.
require_once __DIR__ . '/includes/core/safety/class-buddy-extras-safety-schema.php';
// What the modules of Buddy Extras Pro stored: they were part of this plugin
// until 2.0.0, and Pro does nothing without this plugin.
require_once __DIR__ . '/includes/pro-modules.php';

$buddy_extras_options = buddy_extras_uninstall_options();

// Read before anything is deleted: a module's tables callable may read an option.
$buddy_extras_tables = buddy_extras_uninstall_tables();

foreach ( $buddy_extras_options as $buddy_extras_option ) {
	delete_option( $buddy_extras_option );
}

// Without the plugin's own settings, but with those of Photos and the switch
// of Slides exactly as they were stored: the plugin that runs Photos, and the
// theme that runs Slides, may not have copied them yet.
$buddy_extras_kept_settings = array_intersect_key(
	$buddy_extras_settings,
	array_flip( buddy_extras_kept_setting_keys() )
);
if ( $buddy_extras_kept_settings ) {
	add_option( 'bc_extras_settings', $buddy_extras_kept_settings );
}

delete_transient( 'bc_extras_migration_lock' );
delete_site_transient( 'buddy_extras_github_release' );

// Deactivating stops the log's daily cleanup; a plugin that WordPress switched
// off by itself (its file was missing, an error) never ran that.
wp_clear_scheduled_hook( 'buddy_extras_log_cleanup' );

foreach ( buddy_extras_core_network_options() as $buddy_extras_option ) {
	delete_site_option( $buddy_extras_option );
}

// Post Audience keeps its state per network (docs/features/audience.md). Its
// column `privacy` in BuddyPress's activity table, with hide_sitewide = 1 on
// every limited post, stays on purpose: it says who may see a post, and the
// post stays. Without it nobody could ever tell that a post was "Only me".
// So does what waits for a moderator (`waiting`, with its activity meta
// buddy_extras_waiting, buddy_extras_refused): it was never approved.
delete_site_option( 'buddy_extras_audience' );

global $wpdb;

// Every member's buddy_extras_ user meta: the notification preferences
// (buddy_extras_notify_<event>_<channel>), Activity Feed's choice
// (buddy_extras_feed_autoload), Following's totals
// (buddy_extras_following_count, buddy_extras_followers_count), a running
// suspension (buddy_extras_suspended) and an unread warning
// (buddy_extras_warning_open). Every stored
// name the plugin adds starts with buddy_extras_; the bc_extras_ meta of
// Photos and Edit Activity is post data and stays. The notifications
// themselves stay too: BuddyPress owns that table.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'buddy_extras_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One delete over every member; a cached copy is harmless once the plugin is gone.

// The tables. Members' likes stay in
// BuddyPress as favorites; buddy_extras_tables_in_sql() keeps only names
// holding buddy_extras_, so no other table can be listed here.
foreach ( $buddy_extras_tables as $buddy_extras_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $buddy_extras_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables, as the site asked.
}
