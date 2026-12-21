<?php
/**
 * WP-CLI commands for Buddy Extras.
 *
 * @package Buddy_Extras
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Buddy Extras.
 */
class Buddy_Extras_CLI {

	/**
	 * Copies the Wall's settings and data from BuddyBoss 3.x and from the
	 * Buddy Classic theme before the split.
	 *
	 * Builds the plugin settings from the old module switches and copies the
	 * Wall's activity meta to its current name. Old values are never deleted
	 * and values already set are never overwritten. Safe to run more than
	 * once. Runs automatically when the plugin is activated, after a theme
	 * switch and after an update; this command copies everything at once. Like the automatic
	 * runs, it does not run while a BuddyBoss 3.x or 4.x theme is active (that
	 * theme still uses the old data) or while another request is migrating.
	 *
	 * Photos are copied by the plugin Buddy Media: wp buddy-media migrate.
	 * Slides are the Buddy Classic theme's: wp buddy-classic migrate.
	 *
	 * With --edit-activity or --reorder-tabs it copies the settings of the
	 * BuddyPress Edit Activity or BuddyPress Reorder Tabs plugin into Edit
	 * Activity or Profile & Group Tabs (the same copy as the buttons on the
	 * settings page). The copy replaces those settings, so running it again
	 * gives the same result; the old plugin's settings are not changed.
	 *
	 * Without those options it also copies BuddyPress favorites (likes)
	 * into the plugin's relations table, from the first member, adding only
	 * the likes still missing there (the automatic runs copy them once).
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Report what would be migrated without changing anything.
	 *
	 * [--media]
	 * : Does nothing any more. BuddyBoss Media's data is copied by Buddy Media.
	 *
	 * [--edit-activity]
	 * : Copy BuddyPress Edit Activity's settings (b_e_a_plugin_options).
	 *
	 * [--reorder-tabs]
	 * : Copy BuddyPress Reorder Tabs' settings (b_r_t_plugin_options).
	 *
	 * [--switch-on]
	 * : With --edit-activity or --reorder-tabs: also switch the module on
	 * (it still stays off while the old plugin is active).
	 *
	 * [--verbose]
	 * : List every report row.
	 *
	 * [--revert-slides]
	 * : Does nothing any more. Use wp buddy-classic migrate --revert-slides, a
	 * command of the Buddy Classic theme.
	 *
	 * [--all]
	 * : Also list keys that were missing or already set. Skipped items are
	 * always listed.
	 *
	 * [--batch-size=<number>]
	 * : Members the likes copy reads per pass.
	 * ---
	 * default: 500
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # See what would be copied.
	 *     $ wp buddy-extras migrate --dry-run
	 *
	 *     # Run the migration.
	 *     $ wp buddy-extras migrate
	 *
	 *     # Copy the settings of BuddyPress Edit Activity and BuddyPress
	 *     # Reorder Tabs, and switch both modules on.
	 *     $ wp buddy-extras migrate --edit-activity --reorder-tabs --switch-on
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Associative arguments.
	 */
	public function migrate( $args, $assoc_args ) {
		$dry_run  = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$verbose  = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'verbose', false );
		$show_all = $verbose || (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false );
		$format   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$media    = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'media', false );
		$revert   = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'revert-slides', false );
		$batch    = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'batch-size', Buddy_Extras_Likes_Backfill::BATCH );

		if ( $media ) {
			WP_CLI::log( 'Nothing was copied: photos are copied by the plugin Buddy Media now, with wp buddy-media migrate.' );
			return;
		}

		if ( $revert ) {
			WP_CLI::log( 'Nothing was changed: use wp buddy-classic migrate --revert-slides, the slides are part of the Buddy Classic theme now.' );
			return;
		}

		$old_plugins = array_values(
			array_filter(
				array( 'edit-activity', 'reorder-tabs' ),
				function ( $plugin ) use ( $assoc_args ) {
					return (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, $plugin, false );
				}
			)
		);
		if ( $old_plugins ) {
			$this->copy_old_plugins( $old_plugins, $dry_run, (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'switch-on', false ), $format );
			return;
		}

		$migration = new Buddy_Extras_Migration( $dry_run );
		$migration->set_likes_batches( $batch, 0, true );
		$rows = $this->run_migration( $migration, $dry_run );

		$changes = array_values( array_filter( $rows, array( $migration, 'is_change' ) ) );
		$shown   = $show_all ? $rows : array_values(
			array_filter(
				$rows,
				function ( $row ) use ( $migration ) {
					return $migration->is_change( $row ) || $migration->is_notice( $row );
				}
			)
		);

		if ( ! empty( $shown ) ) {
			\WP_CLI\Utils\format_items( $format, $shown, array( 'step', 'from', 'to', 'result', 'count' ) );
		}

		if ( 'table' !== $format ) {
			return;
		}

		$items = array_sum( wp_list_pluck( $changes, 'count' ) );
		if ( $dry_run ) {
			WP_CLI::success( sprintf( 'Dry run: %d change(s) would be made (%d item(s)). Nothing was changed.', count( $changes ), $items ) );
		} elseif ( empty( $changes ) ) {
			WP_CLI::success( 'Nothing to migrate.' );
		} else {
			WP_CLI::success( sprintf( 'Migrated: %d change(s) (%d item(s)).', count( $changes ), $items ) );
		}
	}

	/**
	 * Runs the migration as the automatic runs do (see
	 * Buddy_Extras_Migration::run_locked()): not while a BuddyBoss 3.x or 4.x
	 * theme is active, and holding the lock. A dry run only warns.
	 *
	 * @param Buddy_Extras_Migration $migration The migration.
	 * @param bool                   $dry_run   Only report.
	 * @return array<int, array<string, string|int>> Report rows.
	 */
	private function run_migration( $migration, $dry_run ) {
		$theme = buddy_extras_buddyboss_theme_active();

		if ( $dry_run ) {
			if ( $theme ) {
				WP_CLI::warning( sprintf( 'The active theme, %s, is a BuddyBoss 3.x or 4.x theme: the migration would not run until the site switches to another theme.', wp_get_theme()->get( 'Name' ) ) );
			}
			return $migration->run();
		}

		if ( $theme ) {
			WP_CLI::error( sprintf( 'Nothing was migrated: the active theme, %s, is a BuddyBoss 3.x or 4.x theme, which still uses the old data. Switch to another theme first; the migration then runs by itself.', wp_get_theme()->get( 'Name' ) ) );
		}

		if ( get_transient( Buddy_Extras_Migration::LOCK ) ) {
			WP_CLI::error( 'Nothing was migrated: the migration is running in another request. Try again in a few minutes.' );
		}

		set_transient( Buddy_Extras_Migration::LOCK, 1, 5 * MINUTE_IN_SECONDS );
		try {
			$rows = $migration->run();
		} finally {
			delete_transient( Buddy_Extras_Migration::LOCK );
		}

		return $rows;
	}

	/**
	 * Copies the settings of the old BuddyBoss plugins (see migrate()).
	 *
	 * @param string[] $plugins   edit-activity and/or reorder-tabs.
	 * @param bool     $dry_run   Only report.
	 * @param bool     $switch_on Also switch the modules on.
	 * @param string   $format    Output format.
	 */
	private function copy_old_plugins( $plugins, $dry_run, $switch_on, $format ) {
		$rows = array();
		$info = Buddy_Extras_Old_Plugins::plugins();

		foreach ( $plugins as $plugin ) {
			$rows = array_merge( $rows, Buddy_Extras_Old_Plugins::copy( $plugin, $dry_run ) );

			if ( $switch_on ) {
				$module   = $info[ $plugin ]['module'];
				$settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() );
				$settings = is_array( $settings ) ? $settings : array();
				$was      = ! empty( $settings[ $module ] );
				if ( ! $dry_run && ! $was ) {
					$settings[ $module ] = true;
					update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $settings );
				}
				$rows[] = array(
					'step'   => 'switch_on',
					'from'   => '',
					'to'     => BUDDY_EXTRAS_SETTINGS_OPTION . '[' . $module . ']',
					'result' => $was ? 'exists' : ( $dry_run ? 'would switch on' : 'switched on' ),
					'count'  => $was ? 0 : 1,
				);
			}
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'step', 'from', 'to', 'result', 'count' ) );

		if ( 'table' !== $format ) {
			return;
		}

		WP_CLI::success( $dry_run ? 'Dry run: nothing was changed.' : 'Copied.' );
		foreach ( $plugins as $plugin ) {
			if ( ! $dry_run && Buddy_Extras_Old_Plugins::is_active( $plugin ) ) {
				WP_CLI::warning( sprintf( '%1$s is still active, so %2$s stays off. Deactivate it now: wp plugin deactivate %3$s', $info[ $plugin ]['name'], buddy_extras_modules()[ $info[ $plugin ]['module'] ], 'edit-activity' === $plugin ? 'buddypress-edit-activity' : 'bp-reorder-tabs' ) );
			}
		}
	}
}
