<?php
/**
 * Relations: the member and content relation tables.
 *
 * Created and upgraded with dbDelta by CommunityKit_Migration (data version
 * 6). dbDelta only adds tables, columns and indexes; nothing here drops one.
 *
 * Prefix: BuddyPress's (bp_core_get_table_prefix(), the network's base
 * prefix on multisite), not the current site's. Members, activity items and
 * their comments are network-wide in BuddyPress, so relations between them
 * are too: one table for the network, like bp_activity. Deleting a site
 * therefore never touches them (WordPress drops only the site's own tables).
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table names, the dbDelta schema and the cheap "tables exist" check.
 *
 * @since 1.5.0
 */
final class CommunityKit_Relations_Schema {

	/**
	 * The CommunityKit_Migration::DB_VERSION that first created the tables.
	 */
	const SINCE_DB_VERSION = 6;

	/**
	 * Network option (an ordinary option on a single site) holding the
	 * schema version of the tables, written once they were created. It is
	 * network-wide because the tables are.
	 */
	const SCHEMA_OPTION = 'communitykit_relations_schema';

	/**
	 * Schema version of the tables (raise it with a change to sql()).
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * The prefix of the tables: BuddyPress's, the network's base prefix.
	 *
	 * @return string
	 */
	public static function prefix() {
		global $wpdb;

		if ( function_exists( 'bp_core_get_table_prefix' ) ) {
			return (string) bp_core_get_table_prefix();
		}

		return $wpdb->base_prefix;
	}

	/**
	 * A table name with the prefix.
	 *
	 * @since 3.0.0
	 *
	 * @param string $name Name without it.
	 * @return string
	 */
	public static function prefixed( $name ) {
		return self::prefix() . $name;
	}

	/**
	 * The member relations table.
	 *
	 * @return string
	 */
	public static function member_table() {
		return self::prefix() . 'communitykit_member_relations';
	}

	/**
	 * The content relations table.
	 *
	 * @return string
	 */
	public static function content_table() {
		return self::prefix() . 'communitykit_content_relations';
	}

	/**
	 * CREATE TABLE statements in dbDelta's format (two spaces after PRIMARY
	 * KEY, one column or key per line, no backticks).
	 *
	 * Member relations, the queries and their key:
	 * - unique (user_id, target_id, type): one row per pair and type; also
	 *   "does X follow Y" and "which of this page of members does X follow"
	 *   (user_id = X AND target_id IN (...)).
	 * - user_type_date: whom X follows, newest first, and their count.
	 * - target_type_date: who follows X, newest first, and their count.
	 *
	 * Content relations:
	 * - unique (user_id, object_type, object_id, type, value): a multi-valued
	 *   type (several reactions per member and object) has one row per value;
	 *   for a single-valued type the API keeps one row per member and object
	 *   (CommunityKit_Relations::content_set()). Also "did I react" for a
	 *   page of objects (user_id = me AND object_type AND object_id IN (...)),
	 *   and every row of a member (cleanup, personal data).
	 * - object_type_value: counts per object and value, the members who
	 *   reacted to an object, and the cleanup of deleted objects.
	 * - user_type_date: a member's bookmarks (or likes) newest first.
	 * - type_date: most-reacted objects in a time window (Trending).
	 *
	 * varchar(20) for types (as the contract says), varchar(64) for values:
	 * the unique key stays under 767 bytes in utf8mb4 (8 + 80 + 8 + 80 + 256).
	 * Dates are GMT.
	 *
	 * @return string[]
	 */
	public static function sql() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$member          = self::member_table();
		$content         = self::content_table();

		return array(
			"CREATE TABLE {$member} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
target_id bigint(20) unsigned NOT NULL DEFAULT 0,
type varchar(20) NOT NULL DEFAULT '',
date_recorded datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
PRIMARY KEY  (id),
UNIQUE KEY user_target_type (user_id,target_id,type),
KEY user_type_date (user_id,type,date_recorded),
KEY target_type_date (target_id,type,date_recorded)
) {$charset_collate};",
			"CREATE TABLE {$content} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
object_type varchar(20) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
type varchar(20) NOT NULL DEFAULT '',
value varchar(64) NOT NULL DEFAULT '',
date_recorded datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
PRIMARY KEY  (id),
UNIQUE KEY user_object_value (user_id,object_type,object_id,type,value),
KEY object_type_value (object_type,object_id,type,value),
KEY user_type_date (user_id,type,date_recorded),
KEY type_date (type,date_recorded)
) {$charset_collate};",
		);
	}

	/**
	 * Creates the tables, or adds what an older schema lacks, and records
	 * the schema version. Safe to run repeatedly.
	 *
	 * @param bool $execute False to only report what would change.
	 * @return string[] dbDelta's list of changes (empty when nothing changed).
	 */
	public static function install( $execute = true ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$changes = array_values( dbDelta( self::sql(), (bool) $execute ) );

		if ( $execute && self::tables_exist() ) {
			update_site_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
		}

		return $changes;
	}

	/**
	 * Whether both tables exist (asks the database: for the migration and
	 * the tests; the API uses ready()).
	 *
	 * @return bool
	 */
	public static function tables_exist() {
		global $wpdb;

		foreach ( array( self::member_table(), self::content_table() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks whether the table was created.
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the tables were created (the check on every request, so it
	 * never asks the database for the tables): this site's data version is
	 * 6 or newer (an autoloaded option), or, while the migration has not
	 * finished on this site, the network option the install wrote. Both are
	 * only written once the tables exist.
	 *
	 * @return bool
	 */
	public static function ready() {
		if ( (int) get_option( 'communitykit_db_version', 0 ) >= self::SINCE_DB_VERSION ) {
			return true;
		}

		return (int) get_site_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION;
	}
}
