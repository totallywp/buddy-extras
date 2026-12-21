<?php
/**
 * Integration test for the tabbed settings page (1.2.0), Profile & Group
 * Tabs and the copies from the old BuddyBoss plugins:
 *
 * - saving one tab's form changes only that tab's settings (an unticked
 *   switch of that tab is off, every other setting keeps its value), the
 *   whole set without a tab still works as before, and the Edit Activity
 *   values are checked (time limit, who may edit);
 * - the Profile & Group Tabs form (cleaning, "Reset to BuddyPress's order");
 * - the tab order: tabs the stored order doesn't know keep their natural
 *   place, tabs that went away are skipped, slugs of the old plugin map to
 *   their tab, a changed Photos slug keeps its place;
 * - the copies of BuddyPress Edit Activity's settings (its defaults, its
 *   options, as objects) and of BuddyPress Reorder Tabs' settings (the CPC
 *   fixture tests/integration/fixtures/reorder-tabs-cpc.json, the Toolbar
 *   switch, group tabs, BuddyBoss Media's Photos slug), dry runs and running
 *   a copy again.
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress are active. The options it touches are restored at
 * the end (also after a fatal error).
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $t_failures, $t_passes, $t_backup, $t_restored;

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
 * Sets or deletes an option (null deletes).
 *
 * @param string $name  Option name.
 * @param mixed  $value Value.
 */
function t_set_option( $name, $value ) {
	if ( null === $value ) {
		delete_option( $name );
	} else {
		update_option( $name, $value );
	}
	t_option( $name );
}

if ( ! class_exists( 'Buddy_Extras_Settings' ) || ! function_exists( 'buddy_extras_tabs_merge_order' ) || ! class_exists( 'Buddy_Extras_Old_Plugins' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress.' );
}

/*
 * ---------------------------------------------------------------------------
 * Back up the options the test touches; restore them at the end, even after
 * a fatal error.
 * ---------------------------------------------------------------------------
 */
$t_options  = array(
	BUDDY_EXTRAS_SETTINGS_OPTION,
	BUDDY_EXTRAS_TABS_OPTION,
	Buddy_Extras_Old_Plugins::EDIT_ACTIVITY_OPTION,
	Buddy_Extras_Old_Plugins::REORDER_TABS_OPTION,
	Buddy_Extras_Old_Plugins::COPIED_OPTION,
	'buddyboss_media_plugin_options',
);
$t_backup   = array();
$t_restored = false;
foreach ( $t_options as $t_name ) {
	$t_backup[ $t_name ] = t_option( $t_name );
}

/**
 * Restores the options.
 */
function t_restore() {
	global $t_backup, $t_restored;
	if ( $t_restored ) {
		return;
	}
	$t_restored = true;
	foreach ( $t_backup as $name => $value ) {
		t_set_option( $name, $value );
	}
	wp_cache_flush();
}
register_shutdown_function( 't_restore' );

/**
 * Stores settings as they are (the sanitiser runs only on the settings page).
 *
 * @param array $values Settings to change.
 */
function ts_settings( $values ) {
	t_set_option( BUDDY_EXTRAS_SETTINGS_OPTION, array_merge( buddy_extras_default_settings(), $values ) );
}

try {
	/*
	 * -----------------------------------------------------------------------
	 * 1. Saving one tab keeps the others.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '1. Saving one tab' );
	$start = array(
		'wall'                           => true,
		'photos'                         => true,
		'slides'                         => false,
		'edit_activity'                  => true,
		'tabs'                           => true,
		'delete_data'                    => true,
		'photos_albums'                  => false,
		'photos_max_files'               => 7,
		'photos_slug'                    => 'snaps',
		'edit_activity_access'           => 'admin',
		'edit_activity_comments'         => false,
		'edit_activity_timeout'          => 30,
		'edit_activity_admins_unlimited' => false,
	);
	ts_settings( $start );
	// The settings of Photos and the switch of Slides are stored only
	// (test-photos-gone.php and test-slides-gone.php have them all).
	$before = buddy_extras_get_settings() + array_intersect_key( $start, array_flip( buddy_extras_kept_setting_keys() ) );

	// General: only the switches of the modules and the uninstall choice.
	$clean = Buddy_Extras_Settings::sanitize(
		array(
			'_tab'                  => 'general',
			'wall'                  => '1',
			// No settings of this plugin any more, and settings of other tabs, sent
			// anyway (a forged form): ignored.
			'slides'                => '1',
			'photos_slug'           => 'other',
			'edit_activity_timeout' => '5',
		)
	);
	t_equals( true, $clean['wall'], 'general: a ticked switch is on' );
	t_equals( false, $clean['slides'], 'general: the stored switch of Slides keeps its value' );
	t_equals( false, $clean['edit_activity'], 'general: an unticked Edit Activity switch is off' );
	t_equals( false, $clean['tabs'], 'general: an unticked Profile & Group Tabs switch is off' );
	t_equals( false, $clean['delete_data'], 'general: an unticked uninstall choice is off' );
	foreach ( array( 'photos_albums', 'photos_max_files', 'photos_slug', 'edit_activity_access', 'edit_activity_comments', 'edit_activity_timeout', 'edit_activity_admins_unlimited', 'photos' ) as $key ) {
		t_equals( $before[ $key ], $clean[ $key ], 'general: ' . $key . ' keeps its value' );
	}
	t_assert( ! array_key_exists( '_tab', $clean ), 'general: _tab is not stored' );

	// Edit Activity: only edit_activity_*.
	$clean = Buddy_Extras_Settings::sanitize(
		array(
			'_tab'                  => 'edit-activity',
			'edit_activity_access'  => 'author',
			'edit_activity_updates' => '1',
			'edit_activity_timeout' => '90',
			'photos_max_files'      => '3',
			'tabs'                  => '',
		)
	);
	t_equals( 'author', $clean['edit_activity_access'], 'edit activity: access saved' );
	t_equals( true, $clean['edit_activity_updates'], 'edit activity: ticked switch on' );
	t_equals( false, $clean['edit_activity_comments'], 'edit activity: unticked switch off' );
	t_equals( false, $clean['edit_activity_admins_unlimited'], 'edit activity: unticked admins switch off' );
	t_equals( 90, $clean['edit_activity_timeout'], 'edit activity: time limit saved' );
	foreach ( array( 'wall', 'photos', 'edit_activity', 'tabs', 'delete_data', 'photos_max_files', 'photos_slug', 'photos_albums' ) as $key ) {
		t_equals( $before[ $key ], $clean[ $key ], 'edit activity: ' . $key . ' keeps its value' );
	}

	// A tab without settings of this option (Wall, a made-up one) changes nothing.
	foreach ( array( 'wall', 'tools', 'nope' ) as $t_tab ) {
		t_equals(
			$before,
			Buddy_Extras_Settings::sanitize(
				array(
					'_tab'             => $t_tab,
					'wall'             => '',
					'photos_max_files' => '2',
				)
			),
			'tab ' . $t_tab . ': nothing changes'
		);
	}

	// Without a tab: the whole set, as before 1.2.0 (a missing switch is off).
	$clean = Buddy_Extras_Settings::sanitize( array( 'edit_activity' => '1' ) );
	t_equals( true, $clean['edit_activity'], 'no tab: sent switch on' );
	t_equals( false, $clean['wall'], 'no tab: missing switch off' );
	t_equals( 7, $clean['photos_max_files'], 'no tab: missing value kept' );
	t_equals( 'admin', $clean['edit_activity_access'], 'no tab: missing access kept' );

	// Values the page refuses keep the current one.
	foreach ( array( '-1', '1.5', 'ten', '525601' ) as $bad ) {
		$clean = Buddy_Extras_Settings::sanitize(
			array(
				'_tab'                  => 'edit-activity',
				'edit_activity_timeout' => $bad,
			)
		);
		t_equals( 30, $clean['edit_activity_timeout'], 'time limit "' . $bad . '" refused' );
	}
	t_equals(
		0,
		Buddy_Extras_Settings::sanitize(
			array(
				'_tab'                  => 'edit-activity',
				'edit_activity_timeout' => '0',
			)
		)['edit_activity_timeout'],
		'time limit 0 (none) saved'
	);
	t_equals(
		525600,
		Buddy_Extras_Settings::sanitize(
			array(
				'_tab'                  => 'edit-activity',
				'edit_activity_timeout' => '525600',
			)
		)['edit_activity_timeout'],
		'time limit of a year saved'
	);
	t_equals(
		'author',
		Buddy_Extras_Settings::sanitize(
			array(
				'_tab'                 => 'edit-activity',
				'edit_activity_access' => 'everyone',
			)
		)['edit_activity_access'],
		'unknown access falls back to the default'
	);
	t_equals( 0, buddy_extras_sanitize_setting( 'edit_activity_timeout', -5 ), 'sanitize_setting: negative time limit is 0' );
	t_equals( 525600, buddy_extras_sanitize_setting( 'edit_activity_timeout', 9999999 ), 'sanitize_setting: time limit capped at a year' );

	// Through the Settings API (options.php runs the same filter).
	Buddy_Extras_Settings::register_setting();
	update_option(
		BUDDY_EXTRAS_SETTINGS_OPTION,
		array(
			'_tab'                  => 'edit-activity',
			'edit_activity_timeout' => '15',
		)
	);
	$saved = t_option( BUDDY_EXTRAS_SETTINGS_OPTION );
	t_equals( 15, $saved['edit_activity_timeout'], 'settings API: time limit saved' );
	t_equals( 'snaps', $saved['photos_slug'], 'settings API: Photos slug kept' );
	t_equals( true, $saved['wall'], 'settings API: Wall kept' );
	t_equals( true, $saved['tabs'], 'settings API: Profile & Group Tabs kept' );
	// The rest of the test stores settings as they are.
	unregister_setting( Buddy_Extras_Settings::GROUP, BUDDY_EXTRAS_SETTINGS_OPTION );
	unregister_setting( Buddy_Extras_Settings::TABS_GROUP, BUDDY_EXTRAS_TABS_OPTION );

	/*
	 * -----------------------------------------------------------------------
	 * 2. The Profile & Group Tabs form.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '2. Profile & Group Tabs form' );
	$form   = array(
		'profile' => array(
			'order'   => array( 'activity', 'Photos', 'xprofile', 'activity', '', '<b>bad</b>' ),
			'subnavs' => array(
				'xprofile' => array( 'edit', 'public' ),
				''         => array( 'x' ),
				'friends'  => array(),
			),
			'default' => 'photos',
		),
		'groups'  => array(
			'order'   => array( 'members', 'home' ),
			'default' => 'members',
		),
		'toolbar' => '',
	);
	$config = Buddy_Extras_Settings::sanitize_tabs( $form );
	t_equals( array( 'activity', 'photos', 'xprofile', 'bbadb' ), $config['profile']['order'], 'tabs form: keys cleaned, no repeats or blanks' );
	t_equals( array( 'xprofile' => array( 'edit', 'public' ) ), $config['profile']['subnavs'], 'tabs form: empty sub-tab lists dropped' );
	t_equals( 'photos', $config['profile']['default'], 'tabs form: default profile tab' );
	t_equals( array( 'members', 'home' ), $config['groups']['order'], 'tabs form: group order' );
	t_equals( 'members', $config['groups']['default'], 'tabs form: default group tab' );
	t_equals( false, $config['toolbar'], 'tabs form: Toolbar off' );
	t_equals( true, Buddy_Extras_Settings::sanitize_tabs( array() )['toolbar'], 'tabs form: Toolbar on by default' );

	$reset = Buddy_Extras_Settings::sanitize_tabs( array_merge( $form, array( 'reset' => '1' ) ) );
	t_equals( array(), $reset['profile']['order'], 'reset: profile order forgotten' );
	t_equals( array(), $reset['profile']['subnavs'], 'reset: sub-tab order forgotten' );
	t_equals( array(), $reset['groups']['order'], 'reset: group order forgotten' );
	t_equals( 'photos', $reset['profile']['default'], 'reset: default profile tab kept' );
	t_equals( 'members', $reset['groups']['default'], 'reset: default group tab kept' );
	t_equals( false, $reset['toolbar'], 'reset: Toolbar choice kept' );
	t_equals( buddy_extras_tabs_default_config(), buddy_extras_tabs_sanitize_config( 'garbage' ), 'tabs: garbage gives the defaults' );

	/*
	 * -----------------------------------------------------------------------
	 * 3. The tab order with tabs appearing and going away.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '3. Tab order' );
	$natural = array( 'activity', 'xprofile', 'notifications', 'messages', 'friends', 'groups', 'photos', 'settings' );
	$saved   = array( 'photos', 'xprofile', 'activity', 'friends', 'messages', 'notifications', 'groups', 'settings' );
	t_equals( $saved, buddy_extras_tabs_merge_order( $natural, $saved ), 'order: every tab known' );
	t_equals( $natural, buddy_extras_tabs_merge_order( $natural, array() ), 'order: nothing stored keeps the natural order' );

	// A plugin adds Forums (after Groups) and Docs (first): they keep their place.
	$with_new = array( 'docs', 'activity', 'xprofile', 'notifications', 'messages', 'friends', 'groups', 'forums', 'photos', 'settings' );
	t_equals( array( 'docs', 'photos', 'xprofile', 'activity', 'friends', 'messages', 'notifications', 'groups', 'forums', 'settings' ), buddy_extras_tabs_merge_order( $with_new, $saved ), 'order: new tabs follow the tab before them' );

	// Messages and Photos go away (component off, module off): skipped, the rest keeps its order.
	$without = array( 'activity', 'xprofile', 'notifications', 'friends', 'groups', 'settings' );
	t_equals( array( 'xprofile', 'activity', 'friends', 'notifications', 'groups', 'settings' ), buddy_extras_tabs_merge_order( $without, $saved ), 'order: tabs that went away are skipped' );

	// Both at once, and a stored order with only some tabs.
	t_equals( array( 'groups', 'forums', 'settings', 'docs', 'activity', 'xprofile' ), buddy_extras_tabs_merge_order( array( 'docs', 'activity', 'xprofile', 'groups', 'forums', 'settings' ), array( 'groups', 'docs', 'activity', 'gone' ) ), 'order: partial stored order' );
	t_equals( array( 'c', 'Y', 'a', 'b', 'X' ), buddy_extras_tabs_merge_order( array( 'a', 'b', 'X', 'c', 'Y' ), array( 'c', 'a', 'b' ) ), 'order: the documented example' );

	// The tabs seen on the site grow without reordering what is known.
	t_equals( array( 'a', 'new', 'b', 'c' ), buddy_extras_tabs_union_order( array( 'a', 'b', 'c' ), array( 'a', 'new', 'c' ) ), 'union: new key after the key before it' );
	t_equals( array( 'first', 'a', 'b' ), buddy_extras_tabs_union_order( array( 'a', 'b' ), array( 'first', 'b' ) ), 'union: new first key first' );

	// Slugs of the old plugin map to keys; a changed Photos slug keeps its place.
	t_equals(
		array( 'xprofile', 'photos', 'activity' ),
		buddy_extras_tabs_normalize_saved(
			array( 'profile', 'snaps', 'activity', 'xprofile' ),
			array(
				'profile'  => 'xprofile',
				'snaps'    => 'photos',
				'activity' => 'activity',
			)
		),
		'normalize: slugs become keys, repeats dropped'
	);
	$item = (object) array(
		'slug'         => 'profile',
		'component_id' => 'xprofile',
	);
	t_equals( 'xprofile', buddy_extras_tabs_profile_key( $item ), 'key: profile tab by component id' );
	$item = (object) array(
		'slug'         => 'my-docs',
		'component_id' => 'members',
	);
	t_equals( 'my-docs', buddy_extras_tabs_profile_key( $item ), 'key: a tab of the members component by slug' );
	if ( buddy_extras_is_module_active( 'photos' ) ) {
		$item = (object) array(
			'slug'         => buddy_extras_photos_tab_slug(),
			'component_id' => buddy_extras_photos_tab_slug(),
		);
		t_equals( 'photos', buddy_extras_tabs_profile_key( $item ), 'key: the Photos tab is photos whatever its slug' );
		t_equals( 'photos', buddy_extras_tabs_group_key( (object) array( 'slug' => buddy_extras_photos_tab_slug() ) ), 'key: the group Photos tab is photos' );
	}
	t_equals( 'Photos', buddy_extras_tabs_label( 'Photos <span class="count">12</span>' ), 'label: count left out' );
	t_equals( '写真 & more', buddy_extras_tabs_label( '写真 &amp; more' ), 'label: entities decoded, UTF-8 kept' );

	/*
	 * -----------------------------------------------------------------------
	 * 4. Copying BuddyPress Edit Activity's settings.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '4. Copy: BuddyPress Edit Activity' );
	ts_settings(
		array(
			'edit_activity_access'           => 'admin',
			'edit_activity_updates'          => false,
			'edit_activity_comments'         => false,
			'edit_activity_timeout'          => 99,
			'edit_activity_admins_unlimited' => false,
			'photos_max_files'               => 4,
		)
	);
	t_set_option( Buddy_Extras_Old_Plugins::EDIT_ACTIVITY_OPTION, null );
	t_set_option( Buddy_Extras_Old_Plugins::COPIED_OPTION, null );

	// Nothing saved: the plugin's defaults.
	$rows = Buddy_Extras_Old_Plugins::copy( 'edit-activity', true );
	t_equals( 'would copy', $rows[0]['result'], 'edit activity dry run: reported' );
	t_equals( 'admin', buddy_extras_get_setting( 'edit_activity_access' ), 'edit activity dry run: nothing changed' );
	t_equals( 0, Buddy_Extras_Old_Plugins::copied_time( 'edit-activity' ), 'edit activity dry run: not recorded' );

	$rows     = Buddy_Extras_Old_Plugins::copy( 'edit-activity' );
	$settings = buddy_extras_get_settings();
	t_equals( 'copied', $rows[0]['result'], 'edit activity defaults: copied' );
	t_equals( 'author', $settings['edit_activity_access'], 'edit activity defaults: authors edit' );
	t_equals( true, $settings['edit_activity_updates'], 'edit activity defaults: updates' );
	t_equals( true, $settings['edit_activity_comments'], 'edit activity defaults: replies' );
	t_equals( 0, $settings['edit_activity_timeout'], 'edit activity defaults: no time limit' );
	t_equals( true, $settings['edit_activity_admins_unlimited'], 'edit activity defaults: admins without limit' );
	t_equals( 4, buddy_extras_photos_stored_settings()['photos_max_files'] ?? null, 'edit activity copy: other settings kept' );
	t_assert( Buddy_Extras_Old_Plugins::copied_time( 'edit-activity' ) > 0, 'edit activity copy: recorded' );
	foreach ( array( 'edit_activity_access', 'edit_activity_updates', 'edit_activity_comments', 'edit_activity_timeout', 'edit_activity_admins_unlimited' ) as $key ) {
		t_equals( buddy_extras_default_settings()[ $key ], $settings[ $key ], 'Extras default ' . $key . ' matches the plugin\'s default' );
	}

	// Its options, stored as the plugin did.
	t_set_option(
		Buddy_Extras_Old_Plugins::EDIT_ACTIVITY_OPTION,
		array(
			'user_access'      => 'admin',
			'editable_types'   => array( 'activity_comment' ),
			'editable_timeout' => '45',
			'exclude_admins'   => 'no',
		)
	);
	Buddy_Extras_Old_Plugins::copy( 'edit-activity' );
	$settings = buddy_extras_get_settings();
	t_equals( 'admin', $settings['edit_activity_access'], 'edit activity options: admins only' );
	t_equals( false, $settings['edit_activity_updates'], 'edit activity options: updates off' );
	t_equals( true, $settings['edit_activity_comments'], 'edit activity options: replies on' );
	t_equals( 45, $settings['edit_activity_timeout'], 'edit activity options: time limit' );
	t_equals( false, $settings['edit_activity_admins_unlimited'], 'edit activity options: admins limited' );
	Buddy_Extras_Old_Plugins::copy( 'edit-activity' );
	t_equals( $settings, buddy_extras_get_settings(), 'edit activity: copying again gives the same settings' );

	$mapped = Buddy_Extras_Old_Plugins::edit_activity_settings(
		(object) array(
			'user_access'      => 'nonsense',
			'editable_types'   => 'activity_update',
			'editable_timeout' => '99999999',
		)
	);
	t_equals( 'author', $mapped['edit_activity_access'], 'edit activity: an unknown access is authors' );
	t_equals( false, $mapped['edit_activity_updates'], 'edit activity: types that are not a list edit nothing' );
	t_equals( 525600, $mapped['edit_activity_timeout'], 'edit activity: time limit capped' );
	t_equals( true, $mapped['edit_activity_admins_unlimited'], 'edit activity: admins unlimited unless the plugin said no' );

	/*
	 * -----------------------------------------------------------------------
	 * 5. Copying BuddyPress Reorder Tabs' settings (CPC's).
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '5. Copy: BuddyPress Reorder Tabs (CPC fixture)' );
	t_set_option( BUDDY_EXTRAS_TABS_OPTION, null );
	t_set_option( Buddy_Extras_Old_Plugins::REORDER_TABS_OPTION, null );
	t_equals( 'nothing to copy', Buddy_Extras_Old_Plugins::copy( 'reorder-tabs' )[0]['result'], 'reorder tabs: nothing saved, nothing copied' );
	t_equals( null, t_option( BUDDY_EXTRAS_TABS_OPTION ), 'reorder tabs: nothing saved, nothing written' );

	// CPC's option is the plugin's JSON decoded into objects; its Photos tab
	// is BuddyBoss Media's, with the slug "collection".
	$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/reorder-tabs-cpc.json' ) );
	t_assert( is_object( $fixture ), 'fixture: read' );
	t_set_option( Buddy_Extras_Old_Plugins::REORDER_TABS_OPTION, $fixture );
	t_set_option( 'buddyboss_media_plugin_options', array( 'component-slug' => 'collection' ) );

	$rows = Buddy_Extras_Old_Plugins::copy( 'reorder-tabs', true );
	t_equals( 'would copy', $rows[0]['result'], 'reorder tabs dry run: reported' );
	t_equals( null, t_option( BUDDY_EXTRAS_TABS_OPTION ), 'reorder tabs dry run: nothing written' );

	$rows   = Buddy_Extras_Old_Plugins::copy( 'reorder-tabs' );
	$config = buddy_extras_tabs_get_config();
	t_equals( 'copied', $rows[0]['result'], 'reorder tabs: copied' );
	t_equals( array( 'activity', 'xprofile', 'photos', 'adverts', 'messages', 'notifications', 'friends', 'forums', 'settings' ), $config['profile']['order'], 'CPC: profile order, profile as xprofile and collection as photos' );
	t_equals( array( 'just-me', 'mentions', 'favorites', 'friends' ), $config['profile']['subnavs']['activity'], 'CPC: activity sub-tabs' );
	t_equals( array( 'public', 'edit', 'change-avatar', 'change-cover-image' ), $config['profile']['subnavs']['xprofile'], 'CPC: profile sub-tabs under xprofile' );
	t_equals( array( 'my-gallery', 'albums' ), $config['profile']['subnavs']['photos'], 'CPC: photo sub-tabs under photos' );
	t_equals( array( 'general', 'notifications', 'profile', 'capabilities', 'delete-account', 'data' ), $config['profile']['subnavs']['settings'], 'CPC: settings sub-tabs' );
	t_equals( array( 'manage' ), $config['profile']['subnavs']['adverts'], 'CPC: a plugin\'s tab kept by its slug' );
	t_equals( '', $config['profile']['default'], 'CPC: no default profile tab' );
	t_equals( array(), $config['groups']['order'], 'CPC: no group order' );
	t_equals( '', $config['groups']['default'], 'CPC: no default group tab' );
	t_equals( true, $config['toolbar'], 'CPC: Toolbar follows (rd_adminbar_nav yes)' );
	Buddy_Extras_Old_Plugins::copy( 'reorder-tabs' );
	t_equals( $config, buddy_extras_tabs_get_config(), 'reorder tabs: copying again gives the same order' );

	// The copied order on a site whose Photos slug is "collection" and one
	// with a new slug: the photos tab keeps its place.
	$natural = array( 'activity', 'xprofile', 'notifications', 'messages', 'friends', 'groups', 'forums', 'photos', 'settings' );
	t_equals( array( 'activity', 'xprofile', 'photos', 'messages', 'notifications', 'friends', 'groups', 'forums', 'settings' ), buddy_extras_tabs_merge_order( $natural, $config['profile']['order'] ), 'CPC order on the site: Groups (not in the old order) follows Friends, Adverts is skipped' );

	// Stored as arrays, with positions out of order, the Toolbar off, group
	// tabs and default tabs.
	t_set_option( 'buddyboss_media_plugin_options', null );
	t_set_option(
		Buddy_Extras_Old_Plugins::REORDER_TABS_OPTION,
		array(
			'profile' => array(
				'default'         => 'profile',
				'rd_adminbar_nav' => 'no',
				'config_data'     => array(
					'friends'  => array( 'position' => 3 ),
					'activity' => array( 'position' => 2 ),
					'pictures' => array( 'position' => 1 ),
					'docs'     => array(),
				),
			),
			'groups'  => array(
				'default'     => 'pictures',
				'config_data' => array(
					'members' => array( 'position' => 2 ),
					'home'    => array( 'position' => 1 ),
					'forum'   => array( 'position' => 3 ),
				),
			),
		)
	);
	Buddy_Extras_Old_Plugins::copy( 'reorder-tabs' );
	$config = buddy_extras_tabs_get_config();
	t_equals( array( 'photos', 'activity', 'friends', 'docs' ), $config['profile']['order'], 'arrays: sorted by position, pictures as photos, no position last' );
	t_equals( 'xprofile', $config['profile']['default'], 'arrays: default profile tab profile as xprofile' );
	t_equals( array( 'home', 'members', 'forum' ), $config['groups']['order'], 'arrays: group order' );
	t_equals( 'photos', $config['groups']['default'], 'arrays: default group tab pictures as photos' );
	t_equals( false, $config['toolbar'], 'arrays: Toolbar off (rd_adminbar_nav no)' );

	// A broken option copies nothing.
	t_set_option( Buddy_Extras_Old_Plugins::REORDER_TABS_OPTION, 'broken' );
	t_equals( 'nothing to copy', Buddy_Extras_Old_Plugins::copy( 'reorder-tabs' )[0]['result'], 'broken option: nothing copied' );
	t_equals( $config, buddy_extras_tabs_get_config(), 'broken option: order kept' );

	/*
	 * -----------------------------------------------------------------------
	 * 6. Stand-down while the old plugins are active.
	 * -----------------------------------------------------------------------
	 */
	WP_CLI::log( '6. Stand-down' );
	add_filter( 'buddy_extras_reorder_tabs_plugin_active', '__return_true' );
	add_filter( 'buddy_extras_edit_activity_plugin_active', '__return_true' );
	t_assert( in_array( 'bp-reorder-tabs', buddy_extras_module_missing_requirements( 'tabs' ), true ), 'stand-down: Profile & Group Tabs waits for Reorder Tabs to go' );
	t_assert( in_array( 'buddypress-edit-activity', buddy_extras_module_missing_requirements( 'edit_activity' ), true ), 'stand-down: Edit Activity waits for the plugin to go' );
	ts_settings(
		array(
			'tabs'          => true,
			'edit_activity' => true,
		)
	);
	t_equals( false, buddy_extras_is_module_active( 'tabs' ), 'stand-down: Profile & Group Tabs off' );
	t_equals( false, buddy_extras_is_module_active( 'edit_activity' ), 'stand-down: Edit Activity off' );
	remove_filter( 'buddy_extras_reorder_tabs_plugin_active', '__return_true' );
	remove_filter( 'buddy_extras_edit_activity_plugin_active', '__return_true' );
	if ( ! buddy_extras_reorder_tabs_plugin_active() ) {
		t_equals( true, buddy_extras_is_module_active( 'tabs' ), 'without the plugin: Profile & Group Tabs on' );
	}
	t_assert( false === strpos( Buddy_Extras_Settings::requirement_label( 'bp-reorder-tabs' ), 'bp-reorder-tabs' ), 'stand-down: the requirement is explained' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

/*
 * ---------------------------------------------------------------------------
 * Template packs (1.4.0): Legacy and Nouveau with any theme; with Buddy
 * Classic, whose templates are bp-legacy's, only Legacy.
 * ---------------------------------------------------------------------------
 */
WP_CLI::log( 'Template packs' );
$t_pack   = 'legacy';
$t_theme  = 'twentytwentyfour';
$t_packer = static function () use ( &$t_pack ) {
	return $t_pack;
};
$t_themer = static function () use ( &$t_theme ) {
	return $t_theme;
};
add_filter( 'bp_get_theme_package_id', $t_packer, 99 );
add_filter( 'template', $t_themer, 99 );
try {
	foreach ( array(
		array( 'legacy', 'twentytwentyfour', true ),
		array( 'nouveau', 'twentytwentyfour', true ),
		array( 'other-pack', 'twentytwentyfour', false ),
		array( 'legacy', 'buddy-classic', true ),
		array( 'nouveau', 'buddy-classic', false ),
	) as $t_case ) {
		list( $t_pack, $t_theme, $t_expected ) = $t_case;
		t_equals( $t_expected, buddy_extras_template_pack_supported(), "template pack {$t_pack} with {$t_theme}" );
		t_equals( ! $t_expected, in_array( 'legacy', buddy_extras_module_missing_requirements( 'edit_activity' ), true ), "Edit Activity's requirement with {$t_pack} and {$t_theme}" );
	}
	$t_theme = 'buddy-classic';
	t_assert( false === strpos( Buddy_Extras_Settings::requirement_label( 'legacy' ), 'Nouveau' ), 'with Buddy Classic the page asks for Legacy only' );
	$t_theme = 'twentytwentyfour';
	t_assert( false !== strpos( Buddy_Extras_Settings::requirement_label( 'legacy' ), 'Nouveau' ), 'with another theme the page names both packs' );

} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}
remove_filter( 'bp_get_theme_package_id', $t_packer, 99 );
remove_filter( 'template', $t_themer, 99 );

/*
 * ---------------------------------------------------------------------------
 * Clean up and report.
 * ---------------------------------------------------------------------------
 */
t_restore();
t_equals( $t_backup[ BUDDY_EXTRAS_SETTINGS_OPTION ], t_option( BUDDY_EXTRAS_SETTINGS_OPTION ), 'cleanup: settings restored' );
t_equals( $t_backup[ BUDDY_EXTRAS_TABS_OPTION ], t_option( BUDDY_EXTRAS_TABS_OPTION ), 'cleanup: tab order restored' );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Settings and tabs tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Settings and tabs tests: %d passed.', $t_passes ) );
