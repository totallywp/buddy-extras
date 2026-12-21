<?php
/**
 * Safety: the tables of the warnings and suspensions, and of the log.
 *
 * Both have BuddyPress's prefix, like the reports and the relations: members
 * are network-wide on multisite. They are created when the first row is
 * written, so a site that never uses the safety tools never gets them.
 * uninstall.php drops them with the relation tables.
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table names, SQL and the "tables exist" check.
 *
 * @since 1.7.0
 */
final class Buddy_Extras_Safety_Schema {

	/**
	 * Network option holding the schema number (network-wide because the
	 * tables are; buddy_extras_core_network_options() lists it for uninstall).
	 */
	const SCHEMA_OPTION = 'buddy_extras_safety_schema';

	/**
	 * Schema number of the SQL below.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * The warnings and suspensions.
	 *
	 * @return string
	 */
	public static function actions_table() {
		return self::prefix() . 'buddy_extras_member_actions';
	}

	/**
	 * The moderation log.
	 *
	 * @return string
	 */
	public static function log_table() {
		return self::prefix() . 'buddy_extras_moderation_log';
	}

	/**
	 * BuddyPress's prefix.
	 *
	 * @return string
	 */
	private static function prefix() {
		global $wpdb;

		return function_exists( 'bp_core_get_table_prefix' ) ? (string) bp_core_get_table_prefix() : $wpdb->base_prefix;
	}

	/**
	 * The dbDelta() SQL. Dates are UTC; a date that has not come is NULL.
	 *
	 * @return string[]
	 */
	public static function sql() {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$actions = self::actions_table();
		$log     = self::log_table();

		return array(
			"CREATE TABLE {$actions} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
kind varchar(20) NOT NULL DEFAULT '',
reason varchar(40) NOT NULL DEFAULT '',
message text NOT NULL,
note text NOT NULL,
object_type varchar(20) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
date_created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
date_end datetime DEFAULT NULL,
date_lifted datetime DEFAULT NULL,
lifted_by bigint(20) unsigned NOT NULL DEFAULT 0,
date_seen datetime DEFAULT NULL,
PRIMARY KEY  (id),
KEY user_kind (user_id,kind,date_created),
KEY kind_end (kind,date_end)
) {$charset};",
			"CREATE TABLE {$log} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
event varchar(40) NOT NULL DEFAULT '',
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
object_type varchar(20) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
related_id bigint(20) unsigned NOT NULL DEFAULT 0,
note text NOT NULL,
date_recorded datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
PRIMARY KEY  (id),
KEY date_recorded (date_recorded),
KEY user_date (user_id,date_recorded),
KEY actor_date (actor_id,date_recorded),
KEY event_date (event,date_recorded)
) {$charset};",
		);
	}

	/**
	 * Creates or updates the tables when their schema number is behind.
	 *
	 * @param bool $force Run dbDelta() whatever the stored number says.
	 * @return bool Whether both tables exist afterwards.
	 */
	public static function maybe_install( $force = false ) {
		if ( ! $force && (int) get_site_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION ) {
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::sql() );

		if ( ! self::exist() ) {
			return false;
		}
		update_site_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );

		return true;
	}

	/**
	 * Whether both tables exist (asks the database).
	 *
	 * @return bool
	 */
	public static function exist() {
		global $wpdb;

		foreach ( array( self::actions_table(), self::log_table() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks whether the table was created.
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the tables may be read (they were created once).
	 *
	 * @return bool
	 */
	public static function ready() {
		return (int) get_site_option( self::SCHEMA_OPTION, 0 ) >= 1;
	}
}
