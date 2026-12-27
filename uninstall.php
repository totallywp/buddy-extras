<?php
/**
 * Uninstall: removes nothing unless the site opted in.
 *
 * With "Delete these settings when the plugin is deleted" ticked on
 * Settings > CommunityKit, deleting the plugin removes its own options and
 * network options, the members' user meta of the plugin (communitykit_*: notification
 * preferences, the Activity Feed choice, Following's totals, a running
 * suspension, an unread warning, who was put on approval or trusted), the two
 * relation tables (follows, blocks,
 * bookmarks, reactions and the copy of the likes: rows that mean nothing
 * without the plugin), the two of the safety layer (the warnings and
 * suspensions, the moderation log), the tables the modules declare (their
 * `tables`) and what the modules of CommunityKit Pro stored, which does
 * nothing without this plugin (includes/pro-modules.php). Deleting Pro alone
 * has an uninstall of its own.
 * Activity posts (shares included, and those that wait for a moderator or
 * were not approved), their meta (polls, GIFs, link previews),
 * likes (BuddyPress favorites), uploaded photos and copied preview pictures
 * are never removed: they belong to the members, and the theme and BuddyPress still
 * show them. Nothing of Photos is removed: not its tables, not its options.
 * They belong to the plugin that runs Photos, MediaKit.
 *
 * @package CommunityKit
 * @since 1.0.0
 */

// Exit unless WordPress is uninstalling the plugin.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$communitykit_settings = get_option( 'communitykit_settings', array() );

if ( ! is_array( $communitykit_settings ) || empty( $communitykit_settings['delete_data'] ) ) {
	return;
}

// Every option the plugin writes, but those of Photos (see above):
// the core options and those of each module, from the module registry. The
// plugin is not loaded here, so its registry file is loaded directly (it
// registers the built-in modules from their folders).
require_once __DIR__ . '/includes/core/modules/registry.php';
// Defines a class only (the relation tables' names).
require_once __DIR__ . '/includes/core/relations/class-communitykit-relations-schema.php';
// The same for the warnings and suspensions and the log.
require_once __DIR__ . '/includes/core/safety/class-communitykit-safety-schema.php';
// What the modules of CommunityKit Pro stored: they were part of this plugin
// until 2.0.0, and Pro does nothing without this plugin.
require_once __DIR__ . '/includes/pro-modules.php';

$communitykit_options = communitykit_uninstall_options();

// Read before anything is deleted: a module's tables callable may read an option.
$communitykit_tables = communitykit_uninstall_tables();

foreach ( $communitykit_options as $communitykit_option ) {
	delete_option( $communitykit_option );
}

delete_transient( 'communitykit_migration_lock' );

// Deactivating stops the log's daily cleanup; a plugin that WordPress switched
// off by itself (its file was missing, an error) never ran that.
wp_clear_scheduled_hook( 'communitykit_log_cleanup' );

foreach ( communitykit_core_network_options() as $communitykit_option ) {
	delete_site_option( $communitykit_option );
}

// Post Audience keeps its state per network (docs/features/audience.md). Its
// column `privacy` in BuddyPress's activity table, with hide_sitewide = 1 on
// every limited post, stays on purpose: it says who may see a post, and the
// post stays. Without it nobody could ever tell that a post was "Only me".
// So does what waits for a moderator (`waiting`, with its activity meta
// communitykit_waiting, communitykit_refused): it was never approved.
delete_site_option( 'communitykit_audience' );

global $wpdb;

// Every member's communitykit_ user meta: the notification preferences
// (communitykit_notify_<event>_<channel>), Activity Feed's choice
// (communitykit_feed_autoload), Following's totals
// (communitykit_following_count, communitykit_followers_count), a running
// suspension (communitykit_suspended) and an unread warning
// (communitykit_warning_open). Every stored
// name the plugin adds starts with communitykit_; the communitykit_ meta of
// Photos and Edit Activity is post data and stays. The notifications
// themselves stay too: BuddyPress owns that table.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'communitykit_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One delete over every member; a cached copy is harmless once the plugin is gone.

// The tables. Members' likes stay in
// BuddyPress as favorites; communitykit_tables_in_sql() keeps only names
// holding communitykit_, so no other table can be listed here.
foreach ( $communitykit_tables as $communitykit_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $communitykit_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables, as the site asked.
}
