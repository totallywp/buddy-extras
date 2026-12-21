<?php
/**
 * Integration test for Buddy_Extras_Migration.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress (with the activity component) are active. It seeds
 * the database the way BuddyBoss 3.1.3 (and the Buddy Classic theme before
 * the split) would have left it, runs the migration, and checks the result,
 * idempotency, that values already set are never overwritten, that the slides
 * are left to the Buddy Classic theme (since 2.0.0), and that the
 * theme's migration and this one never undo each other. Everything it seeds
 * or changes is restored afterwards.
 *
 * Seeded value shapes follow wp-content/themes/buddyboss-3.1.3: the wall/pics
 * switches are '1' options plus mod_ flags in buddyboss_theme_options,
 * Wall/Photos data is activity meta, slides are buddyboss_slides posts with
 * _subtitle/_text/_url meta.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// While a plugin runs Photos, the settings of Photos are left to it.
$bxp_test = __FILE__;
require __DIR__ . '/without-photos.php';

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $t_backup, $t_created, $t_restored, $wpdb;

$t_failures = array();
$t_passes   = 0;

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
 * Reads one activity meta value bypassing the cache.
 *
 * @param int    $activity_id Activity id.
 * @param string $key         Meta key.
 * @return mixed
 */
function t_ameta( $activity_id, $key ) {
	wp_cache_delete( $activity_id, 'activity_meta' );
	return bp_activity_get_meta( $activity_id, $key );
}

/**
 * Counts activity meta rows for the test activities.
 *
 * @return int
 */
function t_meta_rows() {
	global $wpdb, $t_created;
	$table = bp_core_get_table_prefix() . 'bp_activity_meta';
	$ids   = implode( ',', array_map( 'intval', $t_created['activities'] ) );
	// phpcs:ignore WordPress.DB -- Test helper, ids are integers.
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE activity_id IN ( {$ids} )" );
}

if ( ! class_exists( 'Buddy_Extras_Migration' ) ) {
	WP_CLI::error( 'Buddy Extras must be active.' );
}
if ( ! function_exists( 'bp_activity_add' ) ) {
	WP_CLI::error( 'BuddyPress with the activity component must be active.' );
}

/*
 * ---------------------------------------------------------------------------
 * Back up every option the test touches, and restore it at the end (even on a
 * fatal error, through a shutdown function).
 * ---------------------------------------------------------------------------
 */
$touched = array(
	'buddyboss_wall_on',
	'buddyboss_pics_on',
	'buddyboss_theme_options',
	'buddy_classic_wall_on',
	'buddy_classic_pics_on',
	'buddy_classic_theme_options',
	'boss_links_color',
	'buddy_classic_links_color',
	BUDDY_EXTRAS_SETTINGS_OPTION,
	Buddy_Extras_Migration::VERSION_OPTION,
	Buddy_Extras_Migration::LOG_OPTION,
	// Of the slides: which were renamed, and that the theme runs them.
	'bc_extras_migrated_slide_ids',
	'buddy_classic_migrated_slide_ids',
);
if ( class_exists( 'Buddy_Classic_Migration' ) ) {
	$touched[] = Buddy_Classic_Migration::VERSION_OPTION;
	$touched[] = Buddy_Classic_Migration::LOG_OPTION;
	$touched[] = 'buddy_classic_slides_owned';
	$touched[] = 'theme_mods_' . get_option( 'stylesheet' );
}

$t_backup = array();
foreach ( $touched as $name ) {
	$t_backup[ $name ] = t_option( $name );
}

$t_created  = array(
	'activities' => array(),
	'posts'      => array(),
);
$t_restored = false;

/**
 * Restores the backed-up options and deletes everything the test created.
 */
function t_restore() {
	global $t_backup, $t_created, $t_restored;
	if ( $t_restored ) {
		return;
	}
	$t_restored = true;

	foreach ( $t_created['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}
	foreach ( $t_created['posts'] as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $t_backup as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	wp_cache_flush();
}
register_shutdown_function( 't_restore' );

/*
 * ---------------------------------------------------------------------------
 * Seed: the state BuddyBoss 3.1.3 leaves behind.
 * ---------------------------------------------------------------------------
 */
foreach ( $touched as $name ) {
	// The theme's settings and its note about the slides are only put back.
	if ( 0 !== strpos( $name, 'theme_mods_' ) && 'buddy_classic_slides_owned' !== $name ) {
		delete_option( $name );
	}
}
// Keep the done-flags current while seeding, so a concurrent web request does not migrate the seed data.
update_option( Buddy_Extras_Migration::VERSION_OPTION, Buddy_Extras_Migration::DB_VERSION );
if ( class_exists( 'Buddy_Classic_Migration' ) ) {
	update_option( Buddy_Classic_Migration::VERSION_OPTION, Buddy_Classic_Migration::DB_VERSION );
}

update_option( 'buddyboss_wall_on', '0' );
update_option( 'buddyboss_pics_on', '1' );
update_option(
	'buddyboss_theme_options',
	array(
		'mod_wall' => true,
		'mod_pics' => false,
	)
);
// A theme setting, which only the theme migrates.
update_option( 'boss_links_color', '#ff0000' );

// Activities with Wall/Photos meta.
$act = array();
foreach ( array( 'wall', 'pics', 'bboss', 'both', 'preset' ) as $name ) {
	$act[ $name ]              = bp_activity_add(
		array(
			'user_id'   => 1,
			'component' => 'activity',
			'type'      => 'activity_update',
			'action'    => 'migration test ' . $name,
			'content'   => 'migration test ' . $name,
		)
	);
	$t_created['activities'][] = $act[ $name ];
}
bp_activity_update_meta( $act['wall'], 'buddyboss_wall_action', '<a>A</a> wrote on <a>B\'s</a> Wall' );
bp_activity_update_meta( $act['pics'], 'buddyboss_pics_aid', 101 );
bp_activity_update_meta( $act['pics'], 'buddyboss_pics_action', '<a>A</a> posted a photo' );
bp_activity_update_meta( $act['bboss'], 'bboss_pics_aid', 202 );
bp_activity_update_meta( $act['bboss'], 'bboss_pics_action', 'old-style action' );
bp_activity_update_meta( $act['both'], 'buddyboss_pics_aid', 303 );
bp_activity_update_meta( $act['both'], 'bboss_pics_aid', 304 );
bp_activity_update_meta( $act['preset'], 'buddyboss_pics_aid', 405 );
bp_activity_update_meta( $act['preset'], 'buddy_classic_pics_aid', 499 );

// Slides (the old post type is not registered).
$slides = array();
foreach ( array( 'First slide', 'Second slide' ) as $slide_title ) {
	$slide_id = wp_insert_post(
		array(
			'post_type'   => 'buddyboss_slides',
			'post_status' => 'publish',
			'post_title'  => $slide_title,
		)
	);
	update_post_meta( $slide_id, '_subtitle', $slide_title . ' subtitle' );
	$slides[]             = $slide_id;
	$t_created['posts'][] = $slide_id;
}

// A slide the Buddy Classic theme renamed before the split (recorded under its option).
$theme_slide          = wp_insert_post(
	array(
		'post_type'   => 'buddy_classic_slides',
		'post_status' => 'publish',
		'post_title'  => 'Renamed by the theme',
	)
);
$t_created['posts'][] = $theme_slide;
update_option( 'buddy_classic_migrated_slide_ids', array( $theme_slide ), false );

// And one this plugin renamed until 1.6.0.
$plugin_slide         = wp_insert_post(
	array(
		'post_type'   => 'buddy_classic_slides',
		'post_status' => 'publish',
		'post_title'  => 'Renamed by the plugin',
	)
);
$t_created['posts'][] = $plugin_slide;
update_option( 'bc_extras_migrated_slide_ids', array( $plugin_slide ), false );

// A photo attachment with BuddyBoss image sizes in its metadata.
$attachment           = wp_insert_post(
	array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_title'     => 'migration test photo',
		'post_mime_type' => 'image/jpeg',
	)
);
$t_created['posts'][] = $attachment;
$tn                   = array(
	'file'      => 'photo-150x150.jpg',
	'width'     => 150,
	'height'    => 150,
	'mime-type' => 'image/jpeg',
);
update_post_meta( $attachment, '_wp_attached_file', '2014/02/photo.jpg' );
update_post_meta(
	$attachment,
	'_wp_attachment_metadata',
	array(
		'width'  => 1600,
		'height' => 1200,
		'file'   => '2014/02/photo.jpg',
		'sizes'  => array(
			'buddyboss_slides'   => $tn,
			'buddyboss_pic_tn'   => $tn,
			'buddyboss_pic_wide' => array_merge(
				$tn,
				array(
					'file'   => 'photo-750x563.jpg',
					'width'  => 750,
					'height' => 563,
				)
			),
		),
	)
);

wp_cache_flush();
$meta_rows_seeded = t_meta_rows();

try {
	/*
	 * -----------------------------------------------------------------------
	 * 1. Dry run changes nothing.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '1. Dry run' );
	// The site has not been migrated yet: the Photos slug is decided on the
	// run that first takes it to schema version 4 or later.
	update_option( Buddy_Extras_Migration::VERSION_OPTION, 0 );
	$dry  = new Buddy_Extras_Migration( true );
	$rows = $dry->run();
	t_assert( count( array_filter( $rows, array( $dry, 'is_change' ) ) ) > 0, 'dry run reports changes' );
	t_assert( ! in_array( 'copied', wp_list_pluck( $rows, 'result' ), true ), 'dry run reports nothing as copied' );
	t_equals( null, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'dry run: settings not created' );
	t_equals( null, t_option( Buddy_Extras_Migration::LOG_OPTION ), 'dry run: no migration log' );
	t_equals( 'buddyboss_slides', get_post_type( $slides[0] ), 'dry run: slide post type unchanged' );
	t_equals( $meta_rows_seeded, t_meta_rows(), 'dry run: no activity meta added' );

	$cli = WP_CLI::runcommand(
		'buddy-extras migrate --dry-run --format=json',
		array(
			'return'     => true,
			'parse'      => 'json',
			'launch'     => false,
			'exit_error' => false,
		)
	);
	t_assert( is_array( $cli ) && in_array( 'would copy', wp_list_pluck( $cli, 'result' ), true ), 'wp buddy-extras migrate --dry-run lists what would be copied' );
	t_equals( null, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'CLI dry run: settings not created' );

	/*
	 * The command without flags waits, as the automatic runs do, while a
	 * BuddyBoss 3.x or 4.x theme is active and while another request holds
	 * the lock.
	 */
	WP_CLI::log( '1b. The command waits for a BuddyBoss theme and the lock' );
	$t_fake_theme = trailingslashit( get_temp_dir() ) . 'bcx-fake-buddyboss-' . wp_generate_password( 6, false );
	wp_mkdir_p( $t_fake_theme . '/buddyboss-inc' );
	$t_fake_dir = function () use ( $t_fake_theme ) {
		return $t_fake_theme;
	};
	add_filter( 'template_directory', $t_fake_dir );
	$t_cli_options = array(
		'return'     => 'all',
		'launch'     => false,
		'exit_error' => false,
	);
	try {
		t_assert( buddy_extras_buddyboss_theme_active(), 'a BuddyBoss theme counts as active' );
		$cli = WP_CLI::runcommand( 'buddy-extras migrate', $t_cli_options );
		t_equals( 1, (int) $cli->return_code, 'with a BuddyBoss theme: the command fails' );
		t_assert( false !== strpos( (string) $cli->stderr, 'BuddyBoss 3.x or 4.x theme' ), 'with a BuddyBoss theme: the command says why' );
		t_equals( 'buddyboss_slides', get_post_type( $slides[0] ), 'with a BuddyBoss theme: slides keep their post type' );
		t_equals( null, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'with a BuddyBoss theme: settings not created' );
		t_equals( false, get_transient( Buddy_Extras_Migration::LOCK ), 'with a BuddyBoss theme: no lock left behind' );
		$cli = WP_CLI::runcommand( 'buddy-extras migrate --dry-run --format=json', $t_cli_options );
		t_equals( 0, (int) $cli->return_code, 'with a BuddyBoss theme: a dry run still reports' );
	} finally {
		remove_filter( 'template_directory', $t_fake_dir );
		rmdir( $t_fake_theme . '/buddyboss-inc' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes the empty test folder it made.
		rmdir( $t_fake_theme ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes the empty test folder it made.
	}

	set_transient( Buddy_Extras_Migration::LOCK, 1, MINUTE_IN_SECONDS );
	try {
		$cli = WP_CLI::runcommand( 'buddy-extras migrate', $t_cli_options );
		t_equals( 1, (int) $cli->return_code, 'while another request migrates: the command fails' );
		t_assert( false !== strpos( (string) $cli->stderr, 'running in another request' ), 'while another request migrates: the command says so' );
		t_equals( 'buddyboss_slides', get_post_type( $slides[0] ), 'while another request migrates: slides keep their post type' );
		t_equals( null, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'while another request migrates: settings not created' );
	} finally {
		delete_transient( Buddy_Extras_Migration::LOCK );
	}

	/*
	 * -----------------------------------------------------------------------
	 * 2. Real run.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '2. Migration' );
	( new Buddy_Extras_Migration() )->run();
	wp_cache_flush();

	// Settings: wall off by its switch but on by mod_wall (on, as the theme read
	// it); delete_data at its default.
	$t_builtin_settings = array(
		'wall'                           => true,
		'delete_data'                    => false,
		// 1.2.0: Edit Activity and Profile & Group Tabs, off.
		'edit_activity'                  => false,
		'edit_activity_access'           => 'author',
		'edit_activity_updates'          => true,
		'edit_activity_comments'         => true,
		'edit_activity_timeout'          => 0,
		'edit_activity_admins_unlimited' => true,
		'tabs'                           => false,
	);
	$t_stored_settings  = (array) t_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	t_equals(
		$t_builtin_settings,
		array_intersect_key( $t_stored_settings, $t_builtin_settings ),
		'settings built from the BuddyBoss 3.x switches'
	);
	t_equals(
		array(
			'photos'      => true,
			'photos_slug' => 'pictures',
		),
		buddy_extras_photos_stored_settings(),
		'for the plugin that runs Photos: its switch, and the address its tab had'
	);
	t_equals( array_keys( $t_builtin_settings ), array_slice( array_keys( $t_stored_settings ), 0, count( $t_builtin_settings ) ), 'the built-in modules\' settings first, in their order' );
	// Modules added after 1.4.0 (includes/*/module.php): their settings at their defaults.
	$t_later_settings = array_diff_key( $t_stored_settings, $t_builtin_settings, buddy_extras_photos_stored_settings() );
	t_equals( array_intersect_key( buddy_extras_default_settings(), $t_later_settings ), $t_later_settings, 'later modules\' settings at their defaults' );
	t_equals( '1', t_option( 'buddyboss_pics_on' ), 'old switch kept' );
	t_equals( null, t_option( 'buddy_classic_pics_on' ), 'no theme-era switch created' );
	t_equals( null, t_option( 'buddy_classic_links_color' ), 'theme settings are left to the theme' );
	t_equals( Buddy_Extras_Migration::DB_VERSION, (int) t_option( Buddy_Extras_Migration::VERSION_OPTION ), 'done-flag recorded' );
	$log = t_option( Buddy_Extras_Migration::LOG_OPTION );
	t_assert( is_array( $log ) && ! empty( $log['changes'] ), 'migration log stored' );

	// Activity meta.
	t_equals( '<a>A</a> wrote on <a>B\'s</a> Wall', t_ameta( $act['wall'], 'buddy_classic_wall_action' ), 'wall action copied' );
	t_equals( '', (string) t_ameta( $act['pics'], 'buddy_classic_pics_aid' ), 'photos are not copied: the plugin that runs Photos does that' );
	t_equals( array( '101', '202', '499' ), array( (string) t_ameta( $act['pics'], 'buddyboss_pics_aid' ), (string) t_ameta( $act['bboss'], 'bboss_pics_aid' ), (string) t_ameta( $act['preset'], 'buddy_classic_pics_aid' ) ), 'and their meta stays as it is' );
	$rows_after_first = t_meta_rows();
	t_equals( $meta_rows_seeded + 1, $rows_after_first, 'exactly one meta row added' );

	// Slides are the theme's: nothing of them changes, nor the records.
	t_equals( array( 'buddyboss_slides', 'buddyboss_slides' ), array_map( 'get_post_type', $slides ), 'slides keep their old post type: the theme renames them' );
	t_equals( 'First slide subtitle', get_post_meta( $slides[0], '_subtitle', true ), 'slide meta untouched' );
	t_equals( array( array( $plugin_slide ), array( $theme_slide ) ), array( t_option( 'bc_extras_migrated_slide_ids' ), t_option( 'buddy_classic_migrated_slide_ids' ) ), 'both records of renamed slides stay as they are' );

	// Image sizes of photos and slides.
	$meta = get_post_meta( $attachment, '_wp_attachment_metadata', true );
	t_equals( array( 'buddyboss_slides', 'buddyboss_pic_tn', 'buddyboss_pic_wide' ), array_keys( $meta['sizes'] ), 'the image sizes of photos and slides are left alone' );

	/*
	 * -----------------------------------------------------------------------
	 * 3. Second run is a no-op.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '3. Idempotency' );
	$again = new Buddy_Extras_Migration();
	$rows  = $again->run();
	wp_cache_flush();
	t_equals( array(), array_values( array_filter( $rows, array( $again, 'is_change' ) ) ), 'second run makes no changes' );
	t_equals( $rows_after_first, t_meta_rows(), 'no activity meta added by second run' );
	$steps = wp_list_pluck( wp_list_filter( $rows, array( 'step' => 'relations' ) ), 'result' );
	t_equals( array( 'exists' ), array_values( $steps ), 'second run: the relation tables exist (version 6)' );
	$steps = wp_list_pluck( wp_list_filter( $rows, array( 'step' => 'likes' ) ), 'result' );
	t_equals( array( 'exists' ), array_values( $steps ), 'second run: the likes were copied once (version 6)' );

	/*
	 * -----------------------------------------------------------------------
	 * 4. Values set in the plugin survive a re-run.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '4. No overwrite after user changes' );
	$saved = array(
		'wall'        => false,
		'photos'      => false,
		'slides'      => false,
		'delete_data' => true,
	);
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $saved );
	update_option( 'buddyboss_wall_on', '1' ); // Changed in BuddyBoss meanwhile.
	bp_activity_update_meta( $act['wall'], 'buddy_classic_wall_action', 'edited' );
	( new Buddy_Extras_Migration() )->run();
	wp_cache_flush();
	$after = t_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	t_equals( $saved, array_intersect_key( (array) $after, $saved ), 'saved settings kept' );
	t_equals( null, $after['photos_slug'] ?? null, 'a migrated site that uses the default slug is not given the Photos 1.0 slug by a later run' );
	t_equals( 'edited', t_ameta( $act['wall'], 'buddy_classic_wall_action' ), 'changed activity meta kept' );

	/*
	 * -----------------------------------------------------------------------
	 * 5. Switches stored by the theme before the split win over BuddyBoss 3.x.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '5. Theme-era switches' );
	delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	update_option( 'buddy_classic_wall_on', '0' );
	update_option( 'buddy_classic_pics_on', '0' );
	update_option( 'buddy_classic_theme_options', array() );
	( new Buddy_Extras_Migration() )->run();
	wp_cache_flush();
	$settings = t_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	t_equals( false, $settings['wall'] ?? null, 'theme-era wall switch wins over BuddyBoss 3.x' );
	t_equals( false, $settings['photos'] ?? null, 'theme-era photos switch wins over BuddyBoss 3.x' );

	delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	foreach ( array( 'buddyboss_wall_on', 'buddyboss_pics_on', 'buddyboss_theme_options', 'buddy_classic_wall_on', 'buddy_classic_pics_on', 'buddy_classic_theme_options' ) as $name ) {
		delete_option( $name );
	}
	// A first run again (the slug is only decided then).
	update_option( Buddy_Extras_Migration::VERSION_OPTION, 0 );
	( new Buddy_Extras_Migration() )->run();
	t_equals( array_merge( buddy_extras_default_settings(), array( 'photos_slug' => 'pictures' ) ), t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'only the Photos 1.0 slug written when no switch was found' );
	t_equals( buddy_extras_default_settings(), buddy_extras_get_settings(), 'then the defaults apply' );
	delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );

	/*
	 * -----------------------------------------------------------------------
	 * 6. Automatic run: only when the stored version is old.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '6. Version check' );
	update_option( 'buddyboss_pics_on', '1' );
	Buddy_Extras_Migration::maybe_run();
	t_equals( null, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'maybe_run() does nothing when the version is current' );
	update_option( Buddy_Extras_Migration::VERSION_OPTION, 0 );
	Buddy_Extras_Migration::maybe_run();
	t_equals( true, t_option( BUDDY_EXTRAS_SETTINGS_OPTION )['photos'] ?? null, 'maybe_run() migrates when the version is old' );
	t_equals( Buddy_Extras_Migration::DB_VERSION, (int) t_option( Buddy_Extras_Migration::VERSION_OPTION ), 'maybe_run() records the version' );

	// Version 6: a site on 1.4.0 (data version 5) gets the relation tables.
	t_equals( 7, Buddy_Extras_Migration::DB_VERSION, 'the data version is 7' );
	update_option( Buddy_Extras_Migration::VERSION_OPTION, 5 );
	Buddy_Extras_Migration::maybe_run();
	t_equals( 7, (int) t_option( Buddy_Extras_Migration::VERSION_OPTION ), 'from 1.4.0 (version 5): data version 7' );
	t_assert( Buddy_Extras_Relations_Schema::tables_exist(), 'from 1.4.0 (version 5): the relation tables exist' );
	t_assert( buddy_extras_relations_likes_in_sync(), 'from 1.4.0 (version 5): likes and favorites in sync' );

	/*
	 * -----------------------------------------------------------------------
	 * 7. The theme's migration and this one never undo each other.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '7. Theme and plugin migrations together' );
	if ( class_exists( 'Buddy_Classic_Migration' ) ) {
		$plugin_settings = t_option( BUDDY_EXTRAS_SETTINGS_OPTION );
		$plugin_meta     = t_meta_rows();
		( new Buddy_Classic_Migration() )->run();
		wp_cache_flush();
		t_equals( $plugin_settings, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'theme migration leaves the plugin settings alone' );
		t_equals( $plugin_meta, t_meta_rows(), 'theme migration adds no activity meta' );
		clean_post_cache( $slides[0] );
		if ( function_exists( 'buddy_classic_slides_owner' ) ) {
			t_equals( 'buddy_classic_slides', get_post_type( $slides[0] ), 'theme migration (1.4.0 or newer) takes the slides over' );
			t_assert( in_array( $slides[0], array_map( 'intval', (array) t_option( 'buddy_classic_migrated_slide_ids' ) ), true ), 'and records them' );
		} else {
			t_equals( 'buddyboss_slides', get_post_type( $slides[0] ), 'an older theme leaves the slides alone' );
		}
		t_equals( null, t_option( 'buddy_classic_pics_on' ), 'theme migration no longer copies the photos switch' );
		$links = t_option( 'buddy_classic_links_color' );
		t_equals( '#ff0000', $links, 'theme migration still copies theme settings' );
		( new Buddy_Extras_Migration() )->run();
		wp_cache_flush();
		t_equals( $links, t_option( 'buddy_classic_links_color' ), 'plugin migration leaves theme settings alone' );
		t_equals( $plugin_settings, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'running both again changes nothing' );
	} else {
		WP_CLI::log( '   (Buddy Classic is not active: skipped)' );
	}

	/*
	 * -----------------------------------------------------------------------
	 * 8. --revert-slides is the theme's command now.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '8. --revert-slides' );
	$types   = array_map( 'get_post_type', array_merge( $slides, array( $theme_slide, $plugin_slide ) ) );
	$records = array( t_option( 'bc_extras_migrated_slide_ids' ), t_option( 'buddy_classic_migrated_slide_ids' ) );
	$version = t_option( Buddy_Extras_Migration::LOG_OPTION );
	$cli     = WP_CLI::runcommand( 'buddy-extras migrate --revert-slides', $t_cli_options );
	t_equals( 0, (int) $cli->return_code, '--revert-slides does not fail' );
	t_assert( 1 === count( explode( "\n", trim( (string) $cli->stdout ) ) ) && false !== strpos( (string) $cli->stdout, 'wp buddy-classic migrate --revert-slides' ), '--revert-slides says in one line which command does it' );
	foreach ( array_merge( $slides, array( $theme_slide, $plugin_slide ) ) as $t_id ) {
		clean_post_cache( $t_id );
	}
	t_equals( $types, array_map( 'get_post_type', array_merge( $slides, array( $theme_slide, $plugin_slide ) ) ), '--revert-slides changes no slide' );
	t_equals( $records, array( t_option( 'bc_extras_migrated_slide_ids' ), t_option( 'buddy_classic_migrated_slide_ids' ) ), '--revert-slides keeps the records' );
	t_equals( $version, t_option( Buddy_Extras_Migration::LOG_OPTION ), '--revert-slides does not run the migration' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

/*
 * ---------------------------------------------------------------------------
 * Clean up and report.
 * ---------------------------------------------------------------------------
 */
t_restore();
foreach ( $t_created['posts'] as $t_post_id ) {
	t_assert( null === get_post( $t_post_id ), 'cleanup: post ' . $t_post_id . ' deleted' );
}
t_equals( $t_backup[ BUDDY_EXTRAS_SETTINGS_OPTION ], t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'cleanup: settings restored' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Migration tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Migration tests: %d passed.', $t_passes ) );
