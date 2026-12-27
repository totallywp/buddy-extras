<?php
/**
 * Migration of the Wall data from BuddyBoss 3.x and from the Buddy Classic
 * theme before the split.
 *
 * BuddyBoss 3.x stored these under buddyboss_* keys; Buddy Classic 1.0.0
 * renamed them, and its theme copied them until the modules moved into this
 * plugin. Now this plugin copies the Wall's; the theme copies theme settings
 * and the slides, which are its own.
 *
 * Rules (the same as the theme's migration):
 * - Copy, never delete. Old keys stay, so switching back still works.
 * - Never overwrite a value that already exists under the new key.
 * - Idempotent: running it again only copies what is still missing.
 *
 * Photos, their tables and what is stored with them are left as they are: the
 * plugin that runs Photos copies them (MediaKit).
 *
 * Runs on plugin activation, after a theme switch, and, through a stored
 * version number, once after an update. `wp communitykit migrate
 * [--dry-run]` runs it by hand and reports.
 *
 * @package CommunityKit
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copies the Wall's settings and data into the plugin's keys.
 */
class CommunityKit_Migration {

	/**
	 * Version of the data layout. Raise it, and add the step, when a new
	 * release needs to copy more data.
	 */
	const DB_VERSION = 7;

	/**
	 * Option that stores the migrated data version (the done-flag).
	 */
	const VERSION_OPTION = 'communitykit_db_version';

	/**
	 * Option that stores the summary of the last run.
	 */
	const LOG_OPTION = 'communitykit_migration_log';

	/**
	 * Transient that keeps two requests from migrating at the same time.
	 */
	const LOCK = 'communitykit_migration_lock';

	/**
	 * Whether to only report what would change.
	 *
	 * @var bool
	 */
	protected $dry_run = false;

	/**
	 * Report rows: step, from, to, result, count.
	 *
	 * @var array<int, array<string, string|int>>
	 */
	protected $log = array();

	/**
	 * Members per pass of the likes backfill.
	 *
	 * @var int
	 */
	protected $likes_batch_size = CommunityKit_Likes_Backfill::BATCH;

	/**
	 * Passes of the likes backfill per run; 0 = until it is finished.
	 *
	 * @var int
	 */
	protected $likes_max_batches = 0;

	/**
	 * Whether the likes backfill starts again from the first member, also
	 * when it finished before (`wp communitykit migrate`).
	 *
	 * @var bool
	 */
	protected $likes_restart = false;

	/**
	 * Whether every step finished (the likes backfill may stop after its
	 * passes and go on in the next run).
	 *
	 * @var bool
	 */
	protected $complete = true;

	/**
	 * Hooks the automatic runs. Activation is hooked in the main plugin file.
	 */
	public static function register() {
		// A site switching from BuddyBoss 3.x with the plugin already active.
		add_action( 'after_switch_theme', array( __CLASS__, 'run_locked' ), 30 );
		add_action( 'init', array( __CLASS__, 'maybe_run' ), 20 );
	}

	/**
	 * Runs the migration if the stored data version is older than this code.
	 */
	public static function maybe_run() {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}

		self::run_locked();
	}

	/**
	 * Runs the migration unless another request is already running it, or a
	 * BuddyBoss 3.x or 4.x theme is still active.
	 */
	public static function run_locked() {
		// BuddyBoss 3.x still uses the old data: wait until the site has
		// switched to another theme.
		if ( communitykit_buddyboss_theme_active() ) {
			return;
		}

		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		// One pass of the likes backfill per request, so a big site never
		// times out; the next request goes on where this one stopped.
		$migration = new self();
		$migration->set_likes_batches( CommunityKit_Likes_Backfill::BATCH, 1 );
		$migration->run();

		// A database that refuses to create the tables is asked again when the
		// lock runs out, not on every request.
		if ( $migration->is_complete() || CommunityKit_Relations_Schema::tables_exist() ) {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Constructor.
	 *
	 * @param bool $dry_run Only report what would change.
	 */
	public function __construct( $dry_run = false ) {
		$this->dry_run = (bool) $dry_run;
	}

	/**
	 * Limits the likes backfill (see backfill_likes()).
	 *
	 * @param int  $batch_size  Members per pass (at least 1).
	 * @param int  $max_batches Passes per run; 0 = until it is finished.
	 * @param bool $restart     Start from the first member, also when it finished before.
	 */
	public function set_likes_batches( $batch_size, $max_batches = 0, $restart = false ) {
		$this->likes_batch_size  = max( 1, (int) $batch_size );
		$this->likes_max_batches = max( 0, (int) $max_batches );
		$this->likes_restart     = (bool) $restart;
	}

	/**
	 * Whether the last run() finished every step. When it did not (the
	 * likes backfill stopped after its passes, or the database did not
	 * create the relation tables), the data version is not raised, so the
	 * next run goes on.
	 *
	 * @return bool
	 */
	public function is_complete() {
		return $this->complete;
	}

	/**
	 * Runs every step.
	 *
	 * @return array<int, array<string, string|int>> Report rows.
	 */
	public function run() {
		$this->log      = array();
		$this->complete = true;

		$this->migrate_settings();
		$this->migrate_activity_meta();
		$this->install_relations_tables();
		$this->backfill_likes();
		$this->install_audience_column();

		if ( ! $this->dry_run ) {
			// Every step may be skipped, but the tables have to be there: the
			// data version says so to CommunityKit_Relations_Schema::ready().
			if ( ! CommunityKit_Relations_Schema::tables_exist() ) {
				$this->complete = false;
			}
			if ( $this->is_complete() ) {
				update_option( self::VERSION_OPTION, self::DB_VERSION );
			}
			update_option(
				self::LOG_OPTION,
				array(
					'time'       => time(),
					'db_version' => self::DB_VERSION,
					'changes'    => array_values( array_filter( $this->get_log(), array( $this, 'is_change' ) ) ),
				),
				false
			);
		}

		return $this->log;
	}

	/**
	 * Report rows from the last run().
	 *
	 * @return array<int, array<string, string|int>>
	 */
	public function get_log() {
		return $this->log;
	}

	/**
	 * Whether a report row describes a change (done, or would be done in a dry run).
	 *
	 * @param array<string, string|int> $row Report row.
	 * @return bool
	 */
	public function is_change( $row ) {
		return in_array( $row['result'], array( 'copied', 'would copy', 'created', 'would create', 'upgraded', 'would upgrade' ), true );
	}

	/**
	 * Whether a report row is worth showing although it is no change: items
	 * that were skipped, or a step that stopped and goes on in the next run.
	 *
	 * @param array<string, string|int> $row Report row.
	 * @return bool
	 */
	public function is_notice( $row ) {
		return 0 === strpos( (string) $row['result'], 'skipped (' ) || 0 === strpos( (string) $row['result'], 'paused' );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Key maps
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Where the switch of the Wall was stored, newest first: the first option
	 * that exists wins.
	 *
	 * @return array{on: string[], theme_options: string[], mod: string}
	 */
	public static function settings_sources() {
		return array(
			'on'            => array( 'buddy_classic_wall_on', 'buddyboss_wall_on' ),
			'theme_options' => array( 'buddy_classic_theme_options', 'buddyboss_theme_options' ),
			'mod'           => 'mod_wall',
		);
	}

	/**
	 * Activity meta keys, copied per activity. Earlier entries win.
	 *
	 * @return array<int, array{0: string, 1: string}> List of array( old key, new key ).
	 */
	public static function activity_meta_map() {
		return array(
			array( 'buddy_classic_wall_action', 'communitykit_wall_action' ),
			array( 'buddyboss_wall_action', 'communitykit_wall_action' ),
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Steps
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Creates the relation tables (data version 6), or adds what an older
	 * schema lacks; on every run: dbDelta drops nothing, and with nothing to
	 * change it changes nothing. They are
	 * network-wide (BuddyPress's prefix), so on a network the first site's
	 * run creates them and the others find them.
	 */
	protected function install_relations_tables() {
		$tables  = CommunityKit_Relations_Schema::member_table() . ', ' . CommunityKit_Relations_Schema::content_table();
		$existed = CommunityKit_Relations_Schema::tables_exist();
		$changes = CommunityKit_Relations_Schema::install( ! $this->dry_run );

		if ( empty( $changes ) ) {
			$this->add_log( 'relations', 'schema', $tables, 'exists' );
			return;
		}

		if ( $existed ) {
			$result = $this->dry_run ? 'would upgrade' : 'upgraded';
		} else {
			$result = $this->dry_run ? 'would create' : 'created';
		}
		$this->add_log( 'relations', 'schema', $tables, $result, count( $changes ) );
	}

	/**
	 * Adds the column with the audience of a post to BuddyPress's activity
	 * table (data version 7), or takes over one that is there; once per
	 * network, like the table. A database that refuses does not hold the
	 * version back: the settings tab of Post Audience says so and tries
	 * again. Without the activity table the module adds the column when it
	 * is switched on.
	 *
	 * @since 1.6.0
	 */
	protected function install_audience_column() {
		$to = CommunityKit_Activity_Audience_Column::table() . '.' . CommunityKit_Activity_Audience_Column::COLUMN;

		switch ( CommunityKit_Activity_Audience_Column::install( ! $this->dry_run ) ) {
			case 'exists':
				$this->add_log( 'audience', 'schema', $to, 'exists' );
				break;
			case 'added':
				$this->add_log( 'audience', 'schema', $to, $this->dry_run ? 'would create' : 'created', 1 );
				break;
			case 'changed':
				$this->add_log( 'audience', 'schema', $to, $this->dry_run ? 'would upgrade' : 'upgraded', 1 );
				break;
			case 'no-table':
				$this->add_log( 'audience', 'schema', $to, 'skipped (the activity component is off)', 0 );
				break;
			case 'wrong':
				$this->add_log( 'audience', 'schema', $to, 'skipped (another plugin\'s column can not hold the levels)', 0 );
				break;
			default:
				$this->add_log( 'audience', 'schema', $to, 'skipped (the database refused to add the column)', 0 );
		}
	}

	/**
	 * Copies BuddyPress favorites into like rows (CommunityKit_Likes_Backfill):
	 * once, in passes of 500 members (one per request in the automatic runs,
	 * which go on from where the last one stopped), and again from the first
	 * member with `wp communitykit migrate` (only what is missing is added).
	 * Until it is finished the data version is not raised. It needs
	 * BuddyPress's activity component (the items' types); without it the
	 * step is skipped and does not hold the version back:
	 * `wp communitykit migrate` copies the likes later.
	 */
	protected function backfill_likes() {
		$from = 'bp_favorite_activities';
		$to   = CommunityKit_Relations_Schema::content_table();

		if ( '' === communitykit_relations_activity_table() ) {
			$this->add_log( 'likes', $from, $to, 'skipped (the activity component is off)', 0 );
			return;
		}
		if ( ! $this->likes_restart && CommunityKit_Likes_Backfill::is_done() ) {
			$this->add_log( 'likes', $from, $to, 'exists', 0 );
			return;
		}
		if ( ! $this->dry_run && ! CommunityKit_Relations_Schema::tables_exist() ) {
			$this->add_log( 'likes', $from, $to, 'skipped (the tables could not be created)', 0 );
			$this->complete = false;
			return;
		}

		$result = CommunityKit_Likes_Backfill::run(
			array(
				'batch_size'  => $this->likes_batch_size,
				'max_batches' => $this->likes_max_batches,
				'restart'     => $this->likes_restart,
				'dry_run'     => $this->dry_run,
			)
		);

		if ( $result['copied'] > 0 ) {
			$this->add_log( 'likes', $from, $to, $this->dry_run ? 'would copy' : 'copied', $result['copied'] );
		}
		if ( $result['stale'] > 0 ) {
			$this->add_log( 'likes', $from, $to, 'skipped (the post or comment was deleted)', $result['stale'] );
		}
		if ( ! $result['complete'] ) {
			$this->add_log( 'likes', $from, $to, 'paused', $result['members'] );
			$this->complete = $this->dry_run ? $this->complete : false;
		} elseif ( 0 === $result['copied'] ) {
			$this->add_log( 'likes', $from, $to, 'exists', 0 );
		}
	}

	/**
	 * Builds the plugin settings from the theme's old switch of the Wall.
	 *
	 * Like the theme did, the Wall is on when its "_on" option is set or the
	 * theme options have its mod_ flag. Nothing is written when the plugin
	 * settings already exist (they were saved, or migrated before), or when no
	 * old switch exists (the defaults apply).
	 */
	protected function migrate_settings() {
		$target = COMMUNITYKIT_SETTINGS_OPTION;

		if ( null !== $this->get_existing_option( $target ) ) {
			$this->add_log( 'settings', 'module switches', $target, 'exists' );
			return;
		}

		$settings = communitykit_default_settings();
		$sources  = self::settings_sources();
		$from     = array();
		$on       = false;

		$option = $this->first_existing_option( $sources['on'] );
		if ( null !== $option ) {
			$on     = 1 === (int) $option[1];
			$from[] = $option[0];
		}

		$options = $this->first_existing_option( $sources['theme_options'] );
		if ( null !== $options && is_array( $options[1] ) && isset( $options[1][ $sources['mod'] ] ) ) {
			$on     = $on || (bool) $options[1][ $sources['mod'] ];
			$from[] = $options[0] . '[' . $sources['mod'] . ']';
		}

		$settings['wall'] = $on;

		if ( empty( $from ) ) {
			$this->add_log( 'settings', 'module switches', $target, 'missing' );
			return;
		}

		if ( ! $this->dry_run ) {
			add_option( $target, $settings );
		}
		$this->add_log( 'settings', implode( ', ', array_unique( $from ) ), $target, $this->dry_run ? 'would copy' : 'copied' );
	}

	/**
	 * Copies the Wall's activity meta to the new keys.
	 */
	protected function migrate_activity_meta() {
		global $wpdb;

		$table = $this->activity_meta_table();
		if ( '' === $table ) {
			$this->add_log( 'activity_meta', '*', '*', 'skipped (no BuddyPress activity table)' );
			return;
		}

		$copied_any = false;
		foreach ( self::activity_meta_map() as $keys ) {
			list( $old, $new ) = $keys;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration over all activities; no API copies meta in bulk.
			$count = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i o WHERE o.meta_key = %s AND NOT EXISTS ( SELECT 1 FROM %i n WHERE n.activity_id = o.activity_id AND n.meta_key = %s )',
					$table,
					$old,
					$table,
					$new
				)
			);

			if ( 0 === $count ) {
				$this->add_log( 'activity_meta', $old, $new, 'nothing to copy' );
				continue;
			}

			if ( ! $this->dry_run ) {
				$copied_any = true;

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk copy, see above; the cache is flushed below.
				$count = (int) $wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i ( activity_id, meta_key, meta_value ) SELECT o.activity_id, %s, o.meta_value FROM %i o WHERE o.meta_key = %s AND NOT EXISTS ( SELECT 1 FROM %i n WHERE n.activity_id = o.activity_id AND n.meta_key = %s )',
						$table,
						$new,
						$table,
						$old,
						$table,
						$new
					)
				);
			}
			$this->add_log( 'activity_meta', $old, $new, $this->dry_run ? 'would copy' : 'copied', $count );
		}

		if ( $copied_any ) {
			$this->flush_cache_group( 'activity_meta' );
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------------
	 */

	/**
	 * The first of the options that exists.
	 *
	 * @param string[] $names Option names, in order.
	 * @return array{0: string, 1: mixed}|null array( name, value ), or null if none exists.
	 */
	protected function first_existing_option( $names ) {
		foreach ( $names as $name ) {
			$value = $this->get_existing_option( $name );
			if ( null !== $value ) {
				return array( $name, $value );
			}
		}

		return null;
	}

	/**
	 * The BuddyPress activity meta table, or '' if it does not exist.
	 *
	 * @return string
	 */
	protected function activity_meta_table() {
		global $wpdb;

		$prefix = function_exists( 'bp_core_get_table_prefix' ) ? bp_core_get_table_prefix() : $wpdb->base_prefix;
		$table  = $prefix . 'bp_activity_meta';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks whether BuddyPress created its table.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		return $found === $table ? $table : '';
	}

	/**
	 * Returns an option's value, or null if the option does not exist.
	 *
	 * @param string $name Option name.
	 * @return mixed|null
	 */
	protected function get_existing_option( $name ) {
		$missing = new stdClass();
		$value   = get_option( $name, $missing );

		return $missing === $value ? null : $value;
	}

	/**
	 * Flushes one object cache group, or the whole cache if groups are not supported.
	 *
	 * @param string $group Cache group.
	 */
	protected function flush_cache_group( $group ) {
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( $group );
		} else {
			wp_cache_flush();
		}
	}

	/**
	 * Adds a report row.
	 *
	 * @param string $step   Step name.
	 * @param string $from   Source key.
	 * @param string $to     Target key.
	 * @param string $result What happened.
	 * @param int    $count  Number of items, where it applies.
	 */
	protected function add_log( $step, $from, $to, $result, $count = 1 ) {
		$this->log[] = array(
			'step'   => $step,
			'from'   => $from,
			'to'     => $to,
			'result' => $result,
			'count'  => (int) $count,
		);
	}
}
