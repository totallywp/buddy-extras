<?php
/**
 * Integration test for the module registry (includes/core/modules/,
 * docs/foundation/modules.md):
 *
 * - the five built-in modules give exactly the results of 1.4.0: the module
 *   list, the default settings (keys in order), the sanitised values, the
 *   requirements, the settings tabs and their keys, the load order and the
 *   uninstall list;
 * - a module registered by "another plugin" joins all of them: the list, the
 *   defaults (after the 1.4.0 keys, which keep their order), sanitising its
 *   settings, its requirements and their labels, its tab (in its order) and
 *   the keys its tab saves, the uninstall list; it is off by default, also
 *   when it asks to be on, and an experimental one too;
 * - unknown ids, bad and double registrations, unregistering.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress are active. The settings option is restored and the
 * test modules are unregistered at the end (also after a fatal error).
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $tm_backup, $tm_restored, $tm_wrong;

$t_failures  = array();
$t_passes    = 0;
$tm_restored = false;
$tm_wrong    = array();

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
 * Removes the test modules and puts the settings back.
 */
function tm_restore() {
	global $tm_backup, $tm_restored;
	if ( $tm_restored ) {
		return;
	}
	$tm_restored = true;
	foreach ( array( 'bx_test_bookmarks', 'bx_test_lab', 'bx_test_eager' ) as $id ) {
		buddy_extras_unregister_module( $id );
	}
	if ( null === $tm_backup ) {
		delete_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	} else {
		update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tm_backup );
	}
	wp_cache_flush();
}

/**
 * Runs a registration and returns its result with the _doing_it_wrong()
 * messages it caused (they are collected, not printed to debug.log).
 *
 * @param callable $register Registration.
 * @return array{0: mixed, 1: string[]}
 */
function tm_catch( $register ) {
	global $tm_wrong;
	$tm_wrong = array();
	$result   = call_user_func( $register );
	return array( $result, $tm_wrong );
}

if ( ! function_exists( 'buddy_extras_register_module' ) || ! class_exists( 'Buddy_Extras_Settings' ) || ! function_exists( 'bp_is_active' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress.' );
}

add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
add_action(
	'doing_it_wrong_run',
	function ( $function_name, $message ) {
		global $tm_wrong;
		if ( 'buddy_extras_register_module' === $function_name ) {
			$tm_wrong[] = $message;
		}
	},
	10,
	2
);

// The registry is tested against the five built-in modules of 1.4.0: the
// plugin's feature modules (includes/<module>/module.php, not built-in) are
// set aside for this run, so a new module does not change what is checked
// here (each module has its own tests). Unregistering is in-process only.
foreach ( buddy_extras_registered_modules() as $tm_id => $tm_module ) {
	if ( empty( $tm_module['builtin'] ) ) {
		buddy_extras_unregister_module( $tm_id );
	}
}

$tm_backup = t_option( BUDDY_EXTRAS_SETTINGS_OPTION );
register_shutdown_function( 'tm_restore' );

// The 1.4.0 results, as they were hard-coded before the registry.
$tm_defaults_140 = array(
	'wall'                           => false,
	'delete_data'                    => false,
	'edit_activity'                  => false,
	'edit_activity_access'           => 'author',
	'edit_activity_updates'          => true,
	'edit_activity_comments'         => true,
	'edit_activity_timeout'          => 0,
	'edit_activity_admins_unlimited' => true,
	'tabs'                           => false,
);
$tm_uninstall_140 = array(
	'bc_extras_settings',
	'bc_extras_db_version',
	'bc_extras_migration_log',
	'bc_extras_tabs',
	'bc_extras_tabs_seen',
	'bc_extras_old_plugins_copied',
	'buddy_extras_last_release',
);
$tm_tabs_140      = array(
	'general'       => 'Features',
	'wall'          => 'Wall',
	'tabs'          => 'Profile & Group Tabs',
	'edit-activity' => 'Edit Activity',
	'tools'         => 'Tools',
);
$tm_edit_keys     = array( 'edit_activity_access', 'edit_activity_updates', 'edit_activity_comments', 'edit_activity_timeout', 'edit_activity_admins_unlimited' );

try {
	/*
	 * The built-in modules: the results of 1.4.0.
	 */
	t_equals( 1, did_action( 'buddy_extras_register_modules' ), 'built-in: buddy_extras_register_modules fired once' );

	// The plugin's feature modules (1.5.0 on, each in its own
	// includes/<module>/module.php) are set aside: this test pins the results
	// of 1.4.0 and registers a module of its own. The process ends with the
	// test, so they need not come back; each feature has its own test.
	foreach ( array_diff( array_keys( buddy_extras_registered_modules() ), buddy_extras_builtin_module_ids() ) as $tm_feature ) {
		t_equals( true, buddy_extras_unregister_module( $tm_feature ), 'a feature module can be set aside: ' . $tm_feature );
	}
	t_equals( array( 'wall', 'edit_activity', 'tabs' ), array_keys( buddy_extras_registered_modules() ), 'built-in: registered in the order of 1.4.0' );
	t_equals(
		array(
			'wall'          => 'Wall',
			'edit_activity' => 'Edit Activity',
			'tabs'          => 'Profile & Group Tabs',
		),
		buddy_extras_modules(),
		'built-in: buddy_extras_modules()'
	);
	t_equals( $tm_defaults_140, buddy_extras_default_settings(), 'built-in: the default settings, keys in order' );
	t_equals( array( 'admin', 'author' ), array( buddy_extras_sanitize_setting( 'edit_activity_access', 'admin' ), buddy_extras_sanitize_setting( 'edit_activity_access', 'everyone' ) ), 'built-in: edit_activity_access' );
	t_equals( array( 0, 525600, 30 ), array( buddy_extras_sanitize_setting( 'edit_activity_timeout', '-5' ), buddy_extras_sanitize_setting( 'edit_activity_timeout', '9999999' ), buddy_extras_sanitize_setting( 'edit_activity_timeout', '30' ) ), 'built-in: edit_activity_timeout' );
	t_equals( array( false, true, true ), array( buddy_extras_sanitize_setting( 'wall', '0' ), buddy_extras_sanitize_setting( 'edit_activity_updates', 'yes' ), buddy_extras_sanitize_setting( 'not_a_setting', '1' ) ), 'built-in: switches and unknown keys become booleans' );
	t_equals( $tm_tabs_140, Buddy_Extras_Settings::tabs(), 'built-in: the settings pages, in order' );
	t_equals( array( '', 'wall', 'tabs', 'edit_activity', '' ), array_map( array( 'Buddy_Extras_Settings', 'tab_module' ), array_keys( $tm_tabs_140 ) ), 'built-in: the module of each tab' );
	t_equals( array( 'wall', 'edit_activity', 'tabs', 'delete_data' ), Buddy_Extras_Settings::tab_keys( 'general' ), 'built-in: General saves the switches and delete_data' );
	t_equals( $tm_edit_keys, Buddy_Extras_Settings::tab_keys( 'edit-activity' ), 'built-in: Edit Activity saves the edit_activity_ settings' );
	foreach ( array( 'wall', 'tabs', 'tools', 'updates', 'nope' ) as $tm_tab ) { // 'updates': the address of the page there was until 3.0.0.
		t_equals( array(), Buddy_Extras_Settings::tab_keys( $tm_tab ), 'built-in: ' . $tm_tab . ' saves no bc_extras_settings key' );
	}
	t_equals( array( 'tabs', 'edit_activity', 'wall' ), array_keys( buddy_extras_modules_in_load_order() ), 'built-in: load order (as in 1.4.0)' );
	// The Pro modules' are on it with and without Pro (uninstall.php).
	$tm_list = array_values( array_diff( buddy_extras_uninstall_options(), ...array_column( buddy_extras_pro_modules(), 'options' ) ) );
	sort( $tm_list );
	$tm_expected = $tm_uninstall_140;
	sort( $tm_expected );
	t_equals( $tm_expected, $tm_list, 'built-in: the uninstall list of 1.4.0, without the options of photos and slides' );
	t_equals( array(), array_values( preg_grep( '/photo|media|slide/', $tm_list ) ), 'built-in: nothing of photos or slides is on the uninstall list' );
	foreach ( buddy_extras_registered_modules() as $tm_id => $tm_module ) {
		t_equals( false, $tm_module['experimental'], 'built-in: ' . $tm_id . ' is not experimental' );
	}

	// Requirements, through the filters the modules read (Media and the old plugins).
	add_filter( 'buddy_extras_edit_activity_plugin_active', '__return_true' );
	add_filter( 'buddy_extras_reorder_tabs_plugin_active', '__return_true' );
	add_filter( 'buddy_extras_template_pack_supported', '__return_false' );
	t_equals( array( 'legacy', 'buddypress-edit-activity' ), buddy_extras_module_missing_requirements( 'edit_activity' ), 'requirements: Edit Activity with another pack and the old plugin' );
	t_equals( array( 'bp-reorder-tabs' ), buddy_extras_module_missing_requirements( 'tabs' ), 'requirements: Profile & Group Tabs ignores the pack, not the old plugin' );
	$tm_wall = array( 'legacy' );
	if ( ! bp_is_active( 'friends' ) ) {
		$tm_wall[] = 'friends';
	}
	t_equals( $tm_wall, buddy_extras_module_missing_requirements( 'wall' ), 'requirements: the Wall with another pack' );
	t_equals( false, buddy_extras_is_module_active( 'edit_activity' ), 'requirements: a module that misses something is not active' );
	remove_filter( 'buddy_extras_edit_activity_plugin_active', '__return_true' );
	remove_filter( 'buddy_extras_reorder_tabs_plugin_active', '__return_true' );
	remove_filter( 'buddy_extras_template_pack_supported', '__return_false' );
	t_equals( array(), buddy_extras_module_missing_requirements( 'tabs' ), 'requirements: Profile & Group Tabs again' );
	t_assert( in_array( 'bx_no_such_component', buddy_extras_module_bp_requirements( array( 'bx_no_such_component' ), false ), true ), 'requirements: the helper names a component that is not active' );

	/*
	 * Unknown ids.
	 */
	t_equals( null, buddy_extras_get_module( 'bx_test_nope' ), 'unknown: no registration' );
	t_equals( null, buddy_extras_get_module( 42 ), 'unknown: a non-string id' );
	t_equals( array(), buddy_extras_module_missing_requirements( 'bx_test_nope' ), 'unknown: misses nothing' );
	t_equals( false, buddy_extras_is_module_enabled( 'bx_test_nope' ), 'unknown: not enabled' );
	t_equals( false, buddy_extras_is_module_active( 'bx_test_nope' ), 'unknown: not active' );
	t_equals( '', buddy_extras_module_label( 'bx_test_nope' ), 'unknown: no label' );
	t_equals( '', Buddy_Extras_Settings::tab_module( 'bx-test-nope' ), 'unknown: no tab' );

	/*
	 * Bad and double registrations.
	 */
	list( $tm_result, $tm_messages ) = tm_catch(
		function () {
			return buddy_extras_register_module( 'wall', array() );
		}
	);
	t_equals( false, $tm_result, 'double: a built-in id is refused' );
	t_equals( 1, count( $tm_messages ), 'double: and reported to developers' );
	foreach ( array( 'Bad-Id', '1st', '', 'delete_data', 'edit_activity_access', 'photos', 'photos_slug' ) as $tm_bad ) {
		list( $tm_result, $tm_messages ) = tm_catch(
			function () use ( $tm_bad ) {
				return buddy_extras_register_module( $tm_bad, array() );
			}
		);
		t_equals( false, $tm_result, 'bad: the id "' . $tm_bad . '" is refused' );
		t_equals( 1, count( $tm_messages ), 'bad: the id "' . $tm_bad . '" is reported' );
	}
	list( $tm_result ) = tm_catch(
		function () {
			return buddy_extras_register_module( 'bx_test_eager', array( 'settings' => array( 'edit_activity_access' => array( 'default' => 'admin' ) ) ) );
		}
	);
	t_equals( false, $tm_result, 'bad: a setting key of another module is refused' );
	list( $tm_result ) = tm_catch(
		function () {
			return buddy_extras_register_module( 'bx_test_eager', array( 'settings' => array( 'photos_layout' => array( 'default' => 'grid' ) ) ) );
		}
	);
	t_equals( false, $tm_result, 'bad: a setting key Photos had is refused' );
	list( $tm_result ) = tm_catch(
		function () {
			return buddy_extras_register_module(
				'bx_test_eager',
				array(
					'tab' => array(
						'id'     => 'wall',
						'render' => '__return_null',
					),
				)
			);
		}
	);
	t_equals( false, $tm_result, 'bad: a tab id in use is refused' );
	list( $tm_result ) = tm_catch(
		function () {
			return buddy_extras_register_module( 'bx_test_eager', array( 'label' => 42 ) );
		}
	);
	t_equals( false, $tm_result, 'bad: a label that is not callable is refused' );
	t_equals( null, buddy_extras_get_module( 'bx_test_eager' ), 'bad: nothing was registered' );
	t_equals( $tm_defaults_140, buddy_extras_default_settings(), 'bad: the defaults did not change' );
	t_equals( false, buddy_extras_unregister_module( 'wall' ), 'built-in modules cannot be unregistered' );

	/*
	 * A module from "another plugin".
	 */
	list( $tm_result, $tm_messages ) = tm_catch(
		function () {
			return buddy_extras_register_module(
				'bx_test_bookmarks',
				array(
					'label'              => function () {
						return 'Test Bookmarks';
					},
					'description'        => function () {
						return 'Members keep posts to read later.';
					},
					// Asks to be on: refused, new modules are off.
					'default'            => true,
					'since'              => '1.6.0',
					'requires'           => function () {
						return array( 'bx_test_thing' );
					},
					'requirement_labels' => array(
						'bx_test_thing' => function () {
							return 'the test thing';
						},
					),
					'settings'           => array(
						'bx_test_bookmarks_limit' => array(
							'default'  => 25,
							'sanitize' => function ( $value, $default ) {
								$number = is_numeric( $value ) ? (int) $value : 0;
								return $number > 0 ? min( 100, $number ) : $default;
							},
						),
						'bx_test_bookmarks_label' => array( 'default' => 'Saved' ),
						'bx_test_bookmarks_count' => array( 'default' => 3 ),
						'bx_test_bookmarks_share' => array( 'default' => true ),
					),
					'tab'                => array(
						'id'     => 'bx-test-bookmarks',
						'render' => function ( $module ) {
							echo 'rendered ' . esc_html( $module );
						},
						'order'  => 45,
					),
					'options'            => array( 'buddy_extras_test_bookmarks_index' ),
				)
			);
		}
	);
	t_equals( true, $tm_result, 'other plugin: registered' );
	t_equals( 1, count( $tm_messages ), 'other plugin: asking to be on is reported' );
	t_equals( false, buddy_extras_get_module( 'bx_test_bookmarks' )['default'], 'other plugin: off by default all the same' );
	t_equals( 'Test Bookmarks', buddy_extras_modules()['bx_test_bookmarks'] ?? null, 'other plugin: in buddy_extras_modules()' );
	t_equals( array( 'wall', 'edit_activity', 'tabs', 'bx_test_bookmarks' ), array_keys( buddy_extras_modules() ), 'other plugin: after the built-ins' );
	t_equals(
		array_merge(
			$tm_defaults_140,
			array(
				'bx_test_bookmarks'       => false,
				'bx_test_bookmarks_limit' => 25,
				'bx_test_bookmarks_label' => 'Saved',
				'bx_test_bookmarks_count' => 3,
				'bx_test_bookmarks_share' => true,
			)
		),
		buddy_extras_default_settings(),
		'other plugin: its switch and settings follow the 1.4.0 keys, which keep their order'
	);
	t_equals( array( 100, 25, 7 ), array( buddy_extras_sanitize_setting( 'bx_test_bookmarks_limit', '500' ), buddy_extras_sanitize_setting( 'bx_test_bookmarks_limit', 'x' ), buddy_extras_sanitize_setting( 'bx_test_bookmarks_limit', '7' ) ), 'other plugin: its sanitize callback cleans its setting' );
	t_equals( 'Read later', buddy_extras_sanitize_setting( 'bx_test_bookmarks_label', ' Read <b>later</b> ' ), 'other plugin: a text setting without a callback is cleaned as text' );
	t_equals( array( 4, 3 ), array( buddy_extras_sanitize_setting( 'bx_test_bookmarks_count', '4' ), buddy_extras_sanitize_setting( 'bx_test_bookmarks_count', 'x' ) ), 'other plugin: a number setting without a callback' );
	t_equals( array( 'bx_test_thing' ), buddy_extras_module_missing_requirements( 'bx_test_bookmarks' ), 'other plugin: its requirements' );
	t_equals( 'the test thing', Buddy_Extras_Settings::requirement_label( 'bx_test_thing' ), 'other plugin: its requirement label' );
	t_equals( false, buddy_extras_is_module_enabled( 'bx_test_bookmarks' ), 'other plugin: not enabled' );
	t_equals( array( 'general', 'wall', 'tabs', 'bx-test-bookmarks', 'edit-activity', 'tools' ), array_keys( Buddy_Extras_Settings::tabs() ), 'other plugin: its tab, at its order' );
	t_equals( 'Test Bookmarks', Buddy_Extras_Settings::tabs()['bx-test-bookmarks'], 'other plugin: the tab is named after the module' );
	t_equals( 'bx_test_bookmarks', Buddy_Extras_Settings::tab_module( 'bx-test-bookmarks' ), 'other plugin: the tab\'s module' );
	t_equals( array( 'bx_test_bookmarks_limit', 'bx_test_bookmarks_label', 'bx_test_bookmarks_count', 'bx_test_bookmarks_share' ), Buddy_Extras_Settings::tab_keys( 'bx-test-bookmarks' ), 'other plugin: its tab saves its settings' );
	t_equals( array( 'wall', 'edit_activity', 'tabs', 'bx_test_bookmarks', 'delete_data' ), Buddy_Extras_Settings::tab_keys( 'general' ), 'other plugin: General saves its switch' );
	t_assert( in_array( 'buddy_extras_test_bookmarks_index', buddy_extras_uninstall_options(), true ), 'other plugin: its option is on the uninstall list' );
	t_equals( 'bx_test_bookmarks', array_keys( buddy_extras_modules_in_load_order() )[3], 'other plugin: loads after the built-ins' );

	// Switching it on through General keeps every other setting.
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tm_defaults_140 );
	$tm_clean = Buddy_Extras_Settings::sanitize(
		array(
			'_tab'              => 'general',
			'wall'              => '1',
			'bx_test_bookmarks' => '1',
		)
	);
	t_equals( true, $tm_clean['bx_test_bookmarks'], 'saving General: its switch is on' );
	t_equals( 25, $tm_clean['bx_test_bookmarks_limit'], 'saving General: its settings keep their values' );
	t_equals( 'author', $tm_clean['edit_activity_access'], 'saving General: Edit Activity keeps its settings' );
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $tm_clean );
	t_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	t_equals( true, buddy_extras_is_module_enabled( 'bx_test_bookmarks' ), 'switched on: enabled' );
	t_equals( false, buddy_extras_is_module_active( 'bx_test_bookmarks' ), 'switched on: not active while it misses something' );
	$tm_clean = Buddy_Extras_Settings::sanitize(
		array(
			'_tab'                    => 'bx-test-bookmarks',
			'bx_test_bookmarks_limit' => '40',
			'edit_activity_access'    => 'admin',
		)
	);
	t_equals( 40, $tm_clean['bx_test_bookmarks_limit'], 'saving its tab: its setting changes' );
	t_equals( false, $tm_clean['bx_test_bookmarks_share'], 'saving its tab: its unticked switch is off' );
	t_equals( 'author', $tm_clean['edit_activity_access'], 'saving its tab: another tab\'s setting does not change' );
	t_equals( true, $tm_clean['bx_test_bookmarks'], 'saving its tab: its module switch does not change' );

	// Its tab renders through its callback.
	ob_start();
	call_user_func( buddy_extras_get_module( 'bx_test_bookmarks' )['tab']['render'], 'bx_test_bookmarks' );
	t_equals( 'rendered bx_test_bookmarks', ob_get_clean(), 'other plugin: its tab renders' );

	/*
	 * An experimental module, and one that registers before the action's
	 * order would say: both off, both after the built-ins.
	 */
	t_equals(
		true,
		buddy_extras_register_module(
			'bx_test_lab',
			array(
				'label'        => function () {
					return 'Test Lab';
				},
				'experimental' => true,
			)
		),
		'experimental: registered'
	);
	t_equals( true, buddy_extras_get_module( 'bx_test_lab' )['experimental'], 'experimental: marked' );
	t_equals( false, buddy_extras_default_settings()['bx_test_lab'], 'experimental: off by default' );
	t_equals( 'bx_test_lab', array_key_last( buddy_extras_default_settings() ), 'experimental: a module without a version goes last' );
	t_equals( array(), buddy_extras_module_missing_requirements( 'bx_test_lab' ), 'experimental: without requires it misses nothing' );
	t_assert( ! in_array( 'bx_test_lab', array_map( array( 'Buddy_Extras_Settings', 'tab_module' ), array_keys( Buddy_Extras_Settings::tabs() ) ), true ), 'experimental: no tab of its own' );
	list( $tm_result, $tm_messages ) = tm_catch(
		function () {
			return buddy_extras_register_module( 'bx_test_lab', array() );
		}
	);
	t_equals( false, $tm_result, 'double: a second registration is refused' );
	t_equals( 1, count( $tm_messages ), 'double: and reported' );
	t_equals( 'Test Lab', buddy_extras_module_label( 'bx_test_lab' ), 'double: the first registration stays' );

	/*
	 * Unregistering: everything is as in 1.4.0 again.
	 */
	t_equals( true, buddy_extras_unregister_module( 'bx_test_bookmarks' ), 'unregister: bookmarks' );
	t_equals( true, buddy_extras_unregister_module( 'bx_test_lab' ), 'unregister: lab' );
	t_equals( false, buddy_extras_unregister_module( 'bx_test_lab' ), 'unregister: only once' );
	t_equals( $tm_defaults_140, buddy_extras_default_settings(), 'unregister: the defaults of 1.4.0' );
	t_equals( $tm_tabs_140, Buddy_Extras_Settings::tabs(), 'unregister: the pages without it' );
	t_equals( false, buddy_extras_is_module_enabled( 'bx_test_bookmarks' ), 'unregister: a stored switch no longer counts' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

tm_restore();
t_equals( $tm_backup, t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'cleanup: the settings are back' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Module registry tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Module registry tests: %d passed.', $t_passes ) );
