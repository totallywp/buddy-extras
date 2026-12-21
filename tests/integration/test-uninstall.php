<?php
/**
 * Integration test for uninstall.php: without "Delete these settings when the
 * plugin is deleted" it removes nothing; with it, it removes every
 * option and network option of the plugin's own, the members' notification
 * preferences, the two relation tables and the tables modules declare, and
 * keeps every slide (published, drafts and those in the Trash), the switch
 * Slides had and the records of renamed slides (they are the Buddy Classic
 * theme's), activity posts, likes (BuddyPress favorites), photos, Photos' tables,
 * options and stored settings (whether or not a plugin runs Photos now),
 * any table a module declares without buddy_extras_ in its name, and the map
 * of copied BuddyBoss Media albums.
 *
 * Runs uninstall.php in this process (the plugin stays installed). The
 * site's own slides are set aside first (their post type is changed for the
 * run), so that a mistake in uninstall.php could never reach them; every option, network option and notification preference, and the
 * relation tables with their rows, are put back at the end, also after a
 * fatal error. A test module declares two tables, which the test creates
 * and removes.
 * Run through tests/integration/run.sh (wp eval-file).
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $tn_backup, $tn_aside, $tn_created, $tn_restored, $tn_module_tables, $wpdb;

$t_failures  = array();
$t_passes    = 0;
$tn_backup   = array();
$tn_aside    = array();
$tn_created  = array(
	'posts'      => array(),
	'activities' => array(),
	'users'      => array(),
);
$tn_restored = false;
// The test module's tables: one the uninstall drops, one it must keep (no
// buddy_extras_ in its name).
$tn_module_tables = array(
	'drop' => $wpdb->prefix . 'buddy_extras_uninstall_test',
	'keep' => $wpdb->prefix . 'bcx_uninstall_keep',
);

/**
 * The post type of the slides, a stored name.
 */
const TN_SLIDES = 'buddy_classic_slides';

/**
 * Records an assertion.
 *
 * @param bool   $condition Assertion.
 * @param string $message   What is being checked.
 */
function t_assert( $condition, $message ) {
	global $t_failures, $t_passes;
	if ( $condition ) {
		++$t_passes;
	} else {
		$t_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
}

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  What is being checked.
 */
function t_equals( $expected, $actual, $message ) {
	t_assert( $expected === $actual, $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * Reads an option bypassing the cache.
 *
 * @param string $name Option name.
 * @return mixed|null Null if the option does not exist.
 */
function t_option( $name ) {
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	$missing = new stdClass();
	$value   = get_option( $name, $missing );
	return $value === $missing ? null : $value;
}

/**
 * Every option the plugin writes, then those of photos and slides, which it
 * never deletes.
 *
 * @return string[]
 */
function tn_options() {
	$core = array(
		'bc_extras_settings',
		'bc_extras_db_version',
		'bc_extras_migration_log',
		'bc_extras_tabs',
		'bc_extras_tabs_seen',
		'bc_extras_old_plugins_copied',
		'buddy_extras_last_release',
	);
	// And every option a module declares (its registration's `options`).
	return array_merge( array_values( array_unique( array_merge( $core, buddy_extras_uninstall_options() ) ) ), tn_photo_options(), tn_slides_options() );
}

/**
 * The options of photos, of this plugin until 1.6.0 and of the plugin that
 * runs Photos.
 *
 * @return string[]
 */
function tn_photo_options() {
	return array( 'bc_extras_photos_1_cursor', 'bc_extras_media_copy_state', 'bc_extras_media_copied', 'bc_extras_media_settings_copied', 'bc_extras_media_album_map', 'buddy_extras_photos_library', 'buddy_extras_photos_library_step', 'buddy_extras_photos_elsewhere', 'buddy_extras_photos_settings_return' );
}

/**
 * The records of the slides that came from BuddyBoss 3.x, written by this
 * plugin until 1.6.0 and by the theme, which reads both.
 *
 * @return string[]
 */
function tn_slides_options() {
	return array( 'bc_extras_migrated_slide_ids', 'buddy_classic_migrated_slide_ids' );
}

/**
 * The options the feature modules declare (Reporting and Moderation,
 * Hashtags, Emoji Picker, Reactions, Activity Announcements, Who Can Use
 * What, Posting Rules, Trending Posts).
 *
 * @return string[]
 */
function tn_feature_options() {
	return array(
		'buddy_extras_moderation_schema',
		'buddy_extras_hashtags_schema',
		'buddy_extras_emoji_storage',
		'buddy_extras_reactions_types',
		'buddy_extras_activity_types_off',
		'buddy_extras_audience',
		'buddy_extras_feature_roles',
		'buddy_extras_posting_rules_since',
		'buddy_extras_waiting_told',
		'_transient_buddy_extras_trending',
		'_transient_timeout_buddy_extras_trending',
	);
}

/**
 * The user meta keys the feature modules add, besides the notification
 * preferences (Member Privacy keeps one key per answer).
 *
 * @return string[]
 */
function tn_feature_user_meta() {
	return array( 'buddy_extras_feed_autoload', 'buddy_extras_following_count', 'buddy_extras_followers_count', 'buddy_extras_member_privacy_profile', 'buddy_extras_member_privacy_listed', 'buddy_extras_suspended', 'buddy_extras_warning_open', 'buddy_extras_needs_approval', 'buddy_extras_trusted', 'buddy_extras_request_times' );
}

/**
 * The tables the feature modules declare: Reporting and Moderation (with the
 * safety layer's two) and Hashtags, with BuddyPress's prefix.
 *
 * @return string[]
 */
function tn_feature_tables() {
	return array( bp_core_get_table_prefix() . 'buddy_extras_reports', bp_core_get_table_prefix() . 'buddy_extras_member_actions', bp_core_get_table_prefix() . 'buddy_extras_moderation_log', bp_core_get_table_prefix() . 'buddy_extras_hashtags' );
}

/**
 * The network options of the relations and safety layers.
 *
 * @return string[]
 */
function tn_network_options() {
	return array( 'buddy_extras_relations_schema', 'buddy_extras_likes_backfill_cursor', 'buddy_extras_likes_backfill_done', 'buddy_extras_safety_schema' );
}

/**
 * Reads a network option bypassing the cache.
 *
 * @param string $name Option name.
 * @return mixed|null Null if the option does not exist.
 */
function tn_site_option( $name ) {
	wp_cache_flush();
	$missing = new stdClass();
	$value   = get_site_option( $name, $missing );
	return $value === $missing ? null : $value;
}

/**
 * Whether a table exists.
 *
 * @param string $table Table name.
 * @return bool
 */
function tn_table_exists( $table ) {
	global $wpdb;
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Every notification preference stored, as rows.
 *
 * @return array<int, array<string, string>>
 */
function tn_notify_meta() {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s ORDER BY umeta_id", $wpdb->esc_like( 'buddy_extras_notify_' ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Every buddy_extras_ user meta stored (preferences, the feed choice,
 * Following's totals), as rows.
 *
 * @return array<int, array<string, string>>
 */
function tn_member_meta() {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s ORDER BY umeta_id", $wpdb->esc_like( 'buddy_extras_' ) . '%' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * The test module's dbDelta SQL.
 *
 * @return string[]
 */
function tn_module_sql() {
	global $wpdb, $tn_module_tables;
	$charset = $wpdb->get_charset_collate();
	return array(
		"CREATE TABLE {$tn_module_tables['drop']} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
note varchar(20) NOT NULL DEFAULT '',
PRIMARY KEY  (id)
) {$charset};",
		"CREATE TABLE {$tn_module_tables['keep']} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
PRIMARY KEY  (id)
) {$charset};",
	);
}

/**
 * The dbDelta SQL of every table but the relations': the safety layer's, the
 * modules', and those of the Pro modules, which are not registered without
 * Buddy Extras Pro: a site that had them has their tables all the same (one
 * column is enough here).
 *
 * @return array<int, string|string[]>
 */
function tn_declared_sql() {
	global $wpdb;
	$sql = array( Buddy_Extras_Safety_Schema::sql() );
	foreach ( buddy_extras_registered_modules() as $module ) {
		if ( ! empty( $module['tables'] ) && is_callable( $module['tables'] ) && 'tn_module_sql' !== $module['tables'] ) {
			$sql[] = call_user_func( $module['tables'] );
		}
	}
	$declared = array_merge( buddy_extras_tables_in_sql( $sql[0] ), buddy_extras_module_tables() );
	foreach ( array_diff( tn_feature_tables(), $declared ) as $table ) {
		if ( tn_table_exists( $table ) ) {
			$sql[] = (string) $wpdb->get_var( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ), 1 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			continue;
		}
		$sql[] = "CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
PRIMARY KEY  (id)
) {$wpdb->get_charset_collate()};";
	}
	return $sql;
}

/**
 * Runs uninstall.php as WordPress does.
 */
function tn_uninstall() {
	if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		define( 'WP_UNINSTALL_PLUGIN', 'buddy-extras/buddy-extras.php' );
	}
	include BUDDY_EXTRAS_DIR . 'uninstall.php';
	wp_cache_flush();
}

/**
 * The slides there are now, of every status.
 *
 * @return int[]
 */
function tn_slides() {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID", TN_SLIDES ) ) );
}

/**
 * Puts the options, the site's slides and the transients back, and removes
 * what the test created.
 */
function tn_restore() {
	global $tn_backup, $tn_aside, $tn_created, $tn_restored, $wpdb;
	if ( $tn_restored ) {
		return;
	}
	$tn_restored = true;

	foreach ( tn_slides() as $slide_id ) {
		if ( in_array( $slide_id, $tn_created['posts'], true ) ) {
			wp_delete_post( $slide_id, true );
		}
	}
	foreach ( $tn_created['posts'] as $post_id ) {
		if ( get_post( $post_id ) ) {
			wp_delete_post( $post_id, true );
		}
	}
	if ( $tn_aside ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_type = %s WHERE ID IN (" . implode( ',', array_fill( 0, count( $tn_aside ), '%d' ) ) . ')', array_merge( array( TN_SLIDES ), $tn_aside ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built from the list's length.
		foreach ( $tn_aside as $slide_id ) {
			clean_post_cache( $slide_id );
		}
	}
	// The relation tables and their rows, as they were.
	Buddy_Extras_Relations_Schema::install();
	foreach ( array( 'member', 'content' ) as $kind ) {
		$table = 'member' === $kind ? Buddy_Extras_Relations_Schema::member_table() : Buddy_Extras_Relations_Schema::content_table();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $tn_backup['relations'][ $kind ] ?? array() as $row ) {
			$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	foreach ( $tn_backup['network'] ?? array() as $name => $value ) {
		if ( null === $value ) {
			delete_site_option( $name );
		} else {
			update_site_option( $name, $value );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	foreach ( $tn_backup['module_tables'] ?? array() as $table => $saved ) {
		if ( ! tn_table_exists( $table ) ) {
			dbDelta( $saved['sql'] );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $saved['rows'] as $row ) {
			$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	buddy_extras_unregister_module( 'uninstall_test' );
	foreach ( $GLOBALS['tn_module_tables'] as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	foreach ( $tn_created['activities'] as $activity_id ) {
		bp_activity_delete( array( 'id' => $activity_id ) );
	}
	if ( $tn_created['users'] ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $tn_created['users'] as $user_id ) {
			wp_delete_user( $user_id );
		}
	}
	// After the test's member is gone: it followed user 1, and deleting it
	// clears that user's stored totals.
	if ( isset( $tn_backup['member_meta'] ) ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'buddy_extras_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $tn_backup['member_meta'] as $row ) {
			$wpdb->insert( $wpdb->usermeta, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	foreach ( $tn_backup['options'] ?? array() as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			delete_option( $name );
			add_option( $name, $value );
			// The stored autoload value as it was (yes, no, on, off or auto).
			$wpdb->update( $wpdb->options, array( 'autoload' => $tn_backup['autoload'][ $name ] ), array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	if ( ! empty( $tn_backup['cleanup'] ) && ! wp_next_scheduled( 'buddy_extras_log_cleanup' ) ) {
		wp_schedule_event( $tn_backup['cleanup'], 'daily', 'buddy_extras_log_cleanup' );
	} elseif ( isset( $tn_backup['cleanup'] ) && ! $tn_backup['cleanup'] ) {
		wp_clear_scheduled_hook( 'buddy_extras_log_cleanup' );
	}
	if ( isset( $tn_backup['github'] ) && false !== $tn_backup['github'] ) {
		set_site_transient( 'buddy_extras_github_release', $tn_backup['github'], HOUR_IN_SECONDS );
	}
	wp_cache_flush();
}

if ( ! defined( 'BUDDY_EXTRAS_DIR' ) || ! function_exists( 'bp_activity_add' ) ) {
	WP_CLI::error( 'Buddy Extras and BuddyPress with the activity component must be active.' );
}

register_shutdown_function( 'tn_restore' );

foreach ( tn_options() as $tn_name ) {
	$tn_backup['options'][ $tn_name ]  = t_option( $tn_name );
	$tn_backup['autoload'][ $tn_name ] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $tn_name ) );
}
$tn_backup['github'] = get_site_transient( 'buddy_extras_github_release' );
foreach ( tn_network_options() as $tn_name ) {
	$tn_backup['network'][ $tn_name ] = tn_site_option( $tn_name );
}
$tn_backup['notify']      = tn_notify_meta();
$tn_backup['member_meta'] = tn_member_meta();
if ( ! Buddy_Extras_Relations_Schema::tables_exist() ) {
	WP_CLI::error( 'The relation tables do not exist: run wp buddy-extras migrate first.' );
}
// The tables other modules declare (feature modules): their SQL and rows, so
// the restore can create and fill them again.
$tn_backup['module_tables'] = array();
foreach ( tn_declared_sql() as $tn_sql ) {
	foreach ( buddy_extras_tables_in_sql( $tn_sql ) as $tn_table ) {
		if ( tn_table_exists( $tn_table ) ) {
			$tn_backup['module_tables'][ $tn_table ] = array(
				'sql'  => $tn_sql,
				'rows' => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $tn_table ), ARRAY_A ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			);
		}
	}
}
$tn_backup['relations'] = array(
	'member'  => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Buddy_Extras_Relations_Schema::member_table() ), ARRAY_A ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	'content' => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Buddy_Extras_Relations_Schema::content_table() ), ARRAY_A ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
);

// The site's own slides: set aside for the run.
$tn_aside = tn_slides();
if ( $tn_aside ) {
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_type = 'bcx_uninstall_aside' WHERE ID IN (" . implode( ',', array_fill( 0, count( $tn_aside ), '%d' ) ) . ')', $tn_aside ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The placeholders are built from the list's length.
	foreach ( $tn_aside as $tn_slide ) {
		clean_post_cache( $tn_slide );
	}
}

try {
	// Slides of every status, among them one in the Trash.
	foreach ( array( 'publish', 'draft', 'private', 'trash' ) as $tn_status ) {
		$tn_slide              = wp_insert_post(
			array(
				'post_type'   => TN_SLIDES,
				'post_status' => 'trash' === $tn_status ? 'publish' : $tn_status,
				'post_title'  => 'Uninstall test slide (' . $tn_status . ')',
			)
		);
		$tn_created['posts'][] = $tn_slide;
		update_post_meta( $tn_slide, '_subtitle', 'Uninstall test subtitle' );
		if ( 'trash' === $tn_status ) {
			wp_trash_post( $tn_slide );
		}
	}
	t_equals( 'trash', get_post_status( end( $tn_created['posts'] ) ), 'seed: one slide is in the Trash' );

	// A member's post, liked, which must stay.
	$tn_user                    = wp_insert_user(
		array(
			'user_login' => 'bcx.uninstall.' . wp_generate_password( 4, false, false ),
			'user_pass'  => wp_generate_password(),
			'user_email' => 'bcx-uninstall-' . wp_generate_password( 4, false, false ) . '@example.test',
		)
	);
	$tn_created['users'][]      = $tn_user;
	$tn_activity                = bp_activity_add(
		array(
			'user_id'   => $tn_user,
			'component' => 'activity',
			'type'      => 'activity_update',
			'content'   => 'Uninstall test post',
		)
	);
	$tn_created['activities'][] = $tn_activity;
	bp_activity_update_meta( $tn_activity, 'favorite_count', 1 );
	bp_update_user_meta( $tn_user, 'bp_favorite_activities', array( $tn_activity ) );

	// A post for friends only, as Post Audience stores it: the column
	// `privacy` of the activity table, hidden from streams, and its meta.
	$tn_audience_table          = Buddy_Extras_Activity_Audience_Column::table();
	$tn_limited                 = bp_activity_add(
		array(
			'user_id'   => $tn_user,
			'component' => 'activity',
			'type'      => 'activity_update',
			'content'   => 'Uninstall test post for friends',
		)
	);
	$tn_created['activities'][] = $tn_limited;
	t_assert( (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $tn_audience_table, 'privacy' ) ), 'seed: the activity table has the column privacy' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$tn_audience_table,
		array(
			'privacy'       => 'friends',
			'hide_sitewide' => 1,
		),
		array( 'id' => $tn_limited )
	);
	bp_activity_update_meta( $tn_limited, BUDDY_EXTRAS_AUDIENCE_HIDDEN_META, '1' );
	bp_activity_update_meta( $tn_limited, 'buddy_extras_audience_written', 'friends' );

	// A post that waits for a moderator, and one that was not approved, as
	// Posting Rules stores them.
	$tn_held = array();
	foreach ( array( 'buddy_extras_waiting', 'buddy_extras_refused' ) as $tn_key ) {
		$tn_held[ $tn_key ]         = bp_activity_add(
			array(
				'user_id'   => $tn_user,
				'component' => 'activity',
				'type'      => 'activity_update',
				'content'   => 'Uninstall test post ' . $tn_key,
			)
		);
		$tn_created['activities'][] = $tn_held[ $tn_key ];
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$tn_audience_table,
			array(
				'privacy'       => 'waiting',
				'hide_sitewide' => 1,
			),
			array( 'id' => $tn_held[ $tn_key ] )
		);
		bp_activity_update_meta( $tn_held[ $tn_key ], $tn_key, array( 'reason' => 'spam' ) );
	}

	// A notification preference, a member relation and a like's copy.
	update_user_meta( $tn_user, 'buddy_extras_notify_uninstall_test_email', 'no' );
	// The modules' own user meta, and another plugin's key that stays.
	foreach ( tn_feature_user_meta() as $tn_key ) {
		update_user_meta( $tn_user, $tn_key, 'buddy_extras_feed_autoload' === $tn_key ? 'no' : 3 );
	}
	update_user_meta( $tn_user, 'bcx_uninstall_other_plugin', 'kept' );
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Buddy_Extras_Relations_Schema::member_table(),
		array(
			'user_id'       => $tn_user,
			'target_id'     => 1,
			'type'          => 'follow',
			'date_recorded' => current_time( 'mysql', true ),
		)
	);
	foreach ( tn_network_options() as $tn_name ) {
		if ( null === tn_site_option( $tn_name ) ) {
			update_site_option( $tn_name, 1 );
		}
	}

	// A module (from another plugin, say) declaring two tables.
	t_equals(
		true,
		buddy_extras_register_module(
			'uninstall_test',
			array(
				'tables' => 'tn_module_sql',
			)
		),
		'seed: the test module registers'
	);
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( tn_module_sql() );
	t_assert( tn_table_exists( $tn_module_tables['drop'] ) && tn_table_exists( $tn_module_tables['keep'] ), 'seed: the test module\'s tables exist' );
	t_assert( in_array( $tn_module_tables['drop'], buddy_extras_module_tables(), true ) && ! in_array( $tn_module_tables['keep'], buddy_extras_module_tables(), true ), 'the registry lists the module\'s buddy_extras_ table only' );
	t_equals(
		array( 'wp_buddy_extras_a', 'wp_buddy_extras_b' ),
		buddy_extras_tables_in_sql( "CREATE TABLE IF NOT EXISTS `wp_buddy_extras_a` (id int);\ncreate table wp_buddy_extras_b (id int); CREATE TABLE wp_bc_extras_photos (id int); CREATE TABLE wp_users (id int)" ),
		'table names: several in one string, backticks, IF NOT EXISTS, lowercase; never bc_extras_photos or a WordPress table'
	);
	t_equals( array(), buddy_extras_tables_in_sql( array( 42, null, 'SELECT 1' ) ), 'table names: nothing from what is not CREATE TABLE' );

	$tn_tables = $wpdb->prefix . 'bc_extras_photos' === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'bc_extras_photos' ) ) );
	$tn_photos = $tn_tables ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bc_extras_photos" ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$tn_albums = $tn_tables ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bc_extras_albums" ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// The feature modules' tables exist (created from their own
	// registration when a module was never switched on here) and are
	// declared; so are the modules' options.
	$tn_declared = buddy_extras_uninstall_tables();
	foreach ( tn_feature_tables() as $tn_table ) {
		t_assert( in_array( $tn_table, $tn_declared, true ), 'declared: ' . $tn_table );
	}
	foreach ( tn_declared_sql() as $tn_sql ) {
		dbDelta( $tn_sql );
	}
	foreach ( tn_feature_tables() as $tn_table ) {
		t_assert( tn_table_exists( $tn_table ), 'seed: ' . $tn_table . ' exists' );
	}
	foreach ( tn_feature_options() as $tn_name ) {
		t_assert( in_array( $tn_name, buddy_extras_uninstall_options(), true ), 'declared: option ' . $tn_name );
	}

	// Every option has a value.
	foreach ( tn_options() as $tn_name ) {
		if ( null === t_option( $tn_name ) ) {
			update_option( $tn_name, array( 'uninstall-test' => 1 ), false );
		}
	}
	$tn_records = array();
	foreach ( tn_slides_options() as $tn_name ) {
		$tn_records[ $tn_name ] = t_option( $tn_name );
	}
	set_transient( 'bc_extras_migration_lock', 1, MINUTE_IN_SECONDS );
	set_transient( 'bc_extras_media_copy_lock', 1, MINUTE_IN_SECONDS );

	// The daily cleanup, as on a site whose plugin was never deactivated.
	$tn_backup['cleanup'] = wp_next_scheduled( 'buddy_extras_log_cleanup' );
	if ( ! $tn_backup['cleanup'] ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'buddy_extras_log_cleanup' );
	}

	WP_CLI::log( '1. Not ticked: nothing goes' );
	update_option( 'bc_extras_settings', array_merge( (array) $tn_backup['options']['bc_extras_settings'], array( 'delete_data' => false ) ) );
	tn_uninstall();
	t_equals( count( $tn_created['posts'] ), count( tn_slides() ), 'not ticked: every slide stays' );
	foreach ( tn_options() as $tn_name ) {
		t_assert( null !== t_option( $tn_name ), 'not ticked: ' . $tn_name . ' stays' );
	}
	foreach ( tn_network_options() as $tn_name ) {
		t_assert( null !== tn_site_option( $tn_name ), 'not ticked: network option ' . $tn_name . ' stays' );
	}
	t_assert( Buddy_Extras_Relations_Schema::tables_exist(), 'not ticked: the relation tables stay' );
	t_assert( tn_table_exists( $tn_module_tables['drop'] ), 'not ticked: the module\'s table stays' );
	t_equals( 'no', get_user_meta( $tn_user, 'buddy_extras_notify_uninstall_test_email', true ), 'not ticked: notification preferences stay' );
	foreach ( tn_feature_user_meta() as $tn_key ) {
		t_assert( '' !== get_user_meta( $tn_user, $tn_key, true ), 'not ticked: user meta ' . $tn_key . ' stays' );
	}
	foreach ( tn_feature_tables() as $tn_table ) {
		t_assert( tn_table_exists( $tn_table ), 'not ticked: ' . $tn_table . ' stays' );
	}

	WP_CLI::log( '2. Ticked: options go, slides and members\' data stay' );
	// Not what this plugin would have stored: kept to the letter.
	$tn_odd    = array_fill_keys( buddy_extras_kept_setting_keys(), 'uninstall-test' );
	$tn_before = tn_slides();
	update_option( 'bc_extras_settings', array_merge( (array) $tn_backup['options']['bc_extras_settings'], $tn_odd, array( 'delete_data' => true ) ) );
	tn_uninstall();
	t_equals( count( $tn_created['posts'] ), count( $tn_before ), 'seed: the slides of the test are all there' );
	t_equals( $tn_before, tn_slides(), 'ticked: every slide stays, also the draft and the one in the Trash' );
	t_equals( array( 'publish', 'draft', 'private', 'trash' ), array_map( 'get_post_status', $tn_created['posts'] ), 'ticked: with their status' );
	t_equals( 'Uninstall test subtitle', get_post_meta( $tn_created['posts'][0], '_subtitle', true ), 'ticked: and what was entered with them' );
	foreach ( tn_options() as $tn_name ) {
		if ( in_array( $tn_name, tn_photo_options(), true ) ) {
			t_assert( null !== t_option( $tn_name ), 'ticked: ' . $tn_name . ' stays with the photos' );
		} elseif ( in_array( $tn_name, tn_slides_options(), true ) ) {
			t_equals( $tn_records[ $tn_name ], t_option( $tn_name ), 'ticked: ' . $tn_name . ' stays with the slides' );
		} elseif ( 'bc_extras_settings' === $tn_name ) {
			$tn_left = (array) t_option( $tn_name );
			ksort( $tn_odd );
			ksort( $tn_left );
			t_equals( $tn_odd, $tn_left, 'ticked: of the settings only those of Photos and the switch of Slides stay, as they were stored' );
		} else {
			t_equals( null, t_option( $tn_name ), 'ticked: ' . $tn_name . ' goes' );
		}
	}
	t_equals( false, wp_next_scheduled( 'buddy_extras_log_cleanup' ), 'ticked: the daily cleanup is no longer scheduled' );
	t_equals( false, get_transient( 'bc_extras_migration_lock' ), 'ticked: the migration lock goes' );
	t_equals( false, get_site_transient( 'buddy_extras_github_release' ), 'ticked: the cached release goes' );
	foreach ( tn_network_options() as $tn_name ) {
		t_equals( null, tn_site_option( $tn_name ), 'ticked: network option ' . $tn_name . ' goes' );
	}
	t_equals( array(), tn_notify_meta(), 'ticked: every notification preference goes' );
	t_assert( ! tn_table_exists( Buddy_Extras_Relations_Schema::member_table() ), 'ticked: the member relations table goes' );
	t_assert( ! tn_table_exists( Buddy_Extras_Relations_Schema::content_table() ), 'ticked: the content relations table goes' );
	t_assert( ! tn_table_exists( $tn_module_tables['drop'] ), 'ticked: the module\'s buddy_extras_ table goes' );
	foreach ( tn_feature_tables() as $tn_table ) {
		t_assert( ! tn_table_exists( $tn_table ), 'ticked: ' . $tn_table . ' goes' );
	}
	foreach ( tn_feature_user_meta() as $tn_key ) {
		t_equals( '', get_user_meta( $tn_user, $tn_key, true ), 'ticked: user meta ' . $tn_key . ' goes' );
	}
	t_equals( array(), tn_member_meta(), 'ticked: no buddy_extras_ user meta is left' );
	t_equals( 'kept', get_user_meta( $tn_user, 'bcx_uninstall_other_plugin', true ), 'ticked: another plugin\'s user meta stays' );
	t_assert( tn_table_exists( $tn_module_tables['keep'] ), 'ticked: a declared table without buddy_extras_ in its name stays' );
	t_assert( tn_table_exists( $wpdb->usermeta ) && tn_table_exists( $wpdb->posts ), 'ticked: WordPress\'s tables stay' );
	$tn_still = bp_activity_get_specific( array( 'activity_ids' => array( $tn_activity ) ) );
	t_equals( 1, count( $tn_still['activities'] ?? array() ), 'ticked: the member\'s post stays' );
	t_equals( '1', (string) bp_activity_get_meta( $tn_activity, 'favorite_count' ), 'ticked: its like stays' );
	t_equals( array( $tn_activity ), array_map( 'intval', (array) bp_get_user_meta( $tn_user, 'bp_favorite_activities', true ) ), 'ticked: the member\'s likes stay' );
	// Post Audience: the column stays, and so does who may see the post.
	t_assert( (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $tn_audience_table, 'privacy' ) ), 'ticked: the column privacy of the activity table stays' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	t_equals( array( 'friends', '1' ), array_values( (array) $wpdb->get_row( $wpdb->prepare( 'SELECT privacy, hide_sitewide FROM %i WHERE id = %d', $tn_audience_table, $tn_limited ), ARRAY_A ) ), 'ticked: a post for friends stays for friends, out of the streams' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	t_equals( array( '1', 'friends' ), array( (string) bp_activity_get_meta( $tn_limited, BUDDY_EXTRAS_AUDIENCE_HIDDEN_META ), (string) bp_activity_get_meta( $tn_limited, 'buddy_extras_audience_written' ) ), 'ticked: its audience meta stays' );
	// What was never approved does not appear because the plugin went.
	foreach ( $tn_held as $tn_key => $tn_id ) {
		t_equals( array( 'waiting', '1' ), array_values( (array) $wpdb->get_row( $wpdb->prepare( 'SELECT privacy, hide_sitewide FROM %i WHERE id = %d', $tn_audience_table, $tn_id ), ARRAY_A ) ), 'ticked: a post with ' . $tn_key . ' goes on waiting, out of the streams' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		t_equals( array( 'reason' => 'spam' ), bp_activity_get_meta( $tn_id, $tn_key ), 'ticked: its meta ' . $tn_key . ' stays' );
	}
	if ( null !== $tn_photos ) {
		t_equals( $tn_photos, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bc_extras_photos" ), 'ticked: the photos stay' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		t_equals( $tn_albums, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}bc_extras_albums" ), 'ticked: the albums stay' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	WP_CLI::log( '3. Ticked, on a site that never had Photos or Slides' );
	update_option( 'bc_extras_settings', array( 'delete_data' => true ) );
	tn_uninstall();
	t_equals( null, t_option( 'bc_extras_settings' ), 'nothing of Photos or Slides in it: the option goes' );

	WP_CLI::log( '4. Ticked, with Slides switched off' );
	update_option(
		'bc_extras_settings',
		array(
			'slides'      => false,
			'wall'        => true,
			'delete_data' => true,
		)
	);
	tn_uninstall();
	t_equals( array( 'slides' => false ), t_option( 'bc_extras_settings' ), 'the theme can still read that the slideshow was off' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

tn_restore();
foreach ( tn_options() as $tn_name ) {
	t_equals( $tn_backup['options'][ $tn_name ], t_option( $tn_name ), 'cleanup: ' . $tn_name . ' restored' );
}
t_equals( $tn_aside, tn_slides(), 'cleanup: the site\'s slides are back' );
foreach ( tn_network_options() as $tn_name ) {
	t_equals( $tn_backup['network'][ $tn_name ], tn_site_option( $tn_name ), 'cleanup: network option ' . $tn_name . ' restored' );
}
t_equals( $tn_backup['notify'], tn_notify_meta(), 'cleanup: notification preferences restored' );
t_equals( count( $tn_backup['member_meta'] ), count( tn_member_meta() ), 'cleanup: the members\' buddy_extras_ user meta is back' );
t_equals( (int) count( $tn_backup['relations']['member'] ), (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Buddy_Extras_Relations_Schema::member_table() ) ), 'cleanup: the member relations are back' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
t_equals( (int) count( $tn_backup['relations']['content'] ), (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Buddy_Extras_Relations_Schema::content_table() ) ), 'cleanup: the content relations are back' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
t_assert( ! tn_table_exists( $tn_module_tables['drop'] ) && ! tn_table_exists( $tn_module_tables['keep'] ), 'cleanup: the test module\'s tables are gone' );
foreach ( $tn_backup['module_tables'] as $tn_table => $tn_saved ) {
	t_equals( count( $tn_saved['rows'] ), (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $tn_table ) ), 'cleanup: ' . $tn_table . ' and its rows are back' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Uninstall tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Uninstall tests: %d passed.', $t_passes ) );
