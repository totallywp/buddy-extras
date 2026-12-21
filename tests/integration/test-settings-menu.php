<?php
/**
 * Integration test for the menu of Settings > Buddy Extras (1.6.0):
 *
 * - it lists exactly the modules whose switch is on and that have a page, in
 *   their groups and order; no empty group; a module without a group is
 *   under "More"; every built-in module has a group and a short sentence;
 * - the page shown for an address: the module's while it is on, Features
 *   while it is off and for an unknown address;
 * - every module's page saves its own settings and no one else's, and
 *   Features saves the switches only;
 * - the notice after a save of Features names what changed;
 * - the header's sentence, one current entry, and the mark of Tools.
 *
 * Run through tests/integration/run.sh (wp eval-file). Changes no stored
 * setting: what the page reads is filtered.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.NonceVerification -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

// wp eval-file runs this file inside a function: make the shared state real globals.
global $tsm_failures, $tsm_passes, $tsm_settings;

$tsm_failures = array();
$tsm_passes   = 0;

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  What is being checked.
 */
function tsm_equals( $expected, $actual, $message ) {
	global $tsm_failures, $tsm_passes;
	if ( $expected === $actual ) {
		++$tsm_passes;
		return;
	}
	$tsm_failures[] = $message;
	WP_CLI::warning( 'FAIL: ' . $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
}

/**
 * The settings with only these modules on.
 *
 * @param string[]             $on    Module ids.
 * @param array<string, mixed> $other Other settings.
 * @return array<string, mixed>
 */
function tsm_with( $on, $other = array() ) {
	$settings = buddy_extras_default_settings();
	foreach ( array_keys( buddy_extras_registered_modules() ) as $id ) {
		$settings[ $id ] = in_array( $id, $on, true );
	}
	return array_merge( $settings, $other );
}

/**
 * The settings page for an address.
 *
 * @param string|null $tab ?tab=.
 * @return string HTML.
 */
function tsm_page( $tab = null ) {
	unset( $_GET['tab'] );
	if ( null !== $tab ) {
		$_GET['tab'] = $tab;
	}
	ob_start();
	Buddy_Extras_Settings::render();
	unset( $_GET['tab'] );
	return (string) ob_get_clean();
}

/**
 * The marks after the names of the modules on Features.
 *
 * @param string $html The page.
 * @return array<string, string[]> Name, as it is in the HTML => texts of its marks.
 */
function tsm_marks( $html ) {
	preg_match_all( '#<h4><label[^>]*>(.*?)</label>(.*?)</h4>#s', $html, $rows, PREG_SET_ORDER );
	$marks = array();
	foreach ( $rows as $row ) {
		preg_match_all( '#<span[^>]*>(.*?)</span>#', $row[2], $texts );
		$marks[ $row[1] ] = $texts[1];
	}
	return $marks;
}

/**
 * The notice after a save of a form.
 *
 * @param array<string, mixed> $old   Settings before.
 * @param array<string, mixed> $value Settings after.
 * @param string               $tab   The form.
 * @return string Its text, '' without one.
 */
function tsm_notice( $old, $value, $tab = 'general' ) {
	$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Cleared as at the start of a request.
	$_POST                         = array(
		'option_page'                => Buddy_Extras_Settings::GROUP,
		BUDDY_EXTRAS_SETTINGS_OPTION => array( '_tab' => $tab ),
	);
	Buddy_Extras_Settings::features_saved( $old, $value );
	$_POST  = array();
	$errors = get_settings_errors();
	return $errors ? wp_strip_all_tags( $errors[0]['message'] ) : '';
}

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once BUDDY_EXTRAS_DIR . 'includes/class-buddy-extras-settings.php';

$tsm_filter = function () {
	global $tsm_settings;
	return $tsm_settings;
};
$tsm_user   = get_current_user_id();
add_filter( 'pre_option_' . BUDDY_EXTRAS_SETTINGS_OPTION, $tsm_filter );

try {
	$tsm_admins = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	wp_set_current_user( (int) $tsm_admins[0] );
	$tsm_all = array_keys( buddy_extras_registered_modules() );

	// Everything on: every module with a page, in the groups and order of the design.
	$tsm_settings = tsm_with( $tsm_all );
	// Those of Buddy Extras Pro, when it is active, are checked in its own test-pro.php.
	$tsm_pro  = array_column( buddy_extras_pro_module_texts(), 'label' );
	$tsm_menu = array_map(
		function ( $entries ) use ( $tsm_pro ) {
			return array_values( array_diff( $entries, $tsm_pro ) );
		},
		Buddy_Extras_Settings::menu()
	);
	tsm_equals(
		array(
			'posting' => array( 'Emoji Picker', 'Link Previews', 'Mentions', 'Post Audience', 'Edit Activity' ),
			'stream'  => array( 'Wall', 'Activity Feed', 'Pinned Posts', 'Reactions', 'Activity Announcements' ),
			'members' => array( 'Following', 'Member Privacy', 'Notification Preferences', 'Profile & Group Tabs' ),
			'safety'  => array( 'Block and Mute' ),
		),
		$tsm_menu,
		'everything on: the groups and their entries, without Bookmarks'
	);
	$tsm_rows = array();
	foreach ( buddy_extras_modules_by_group() as $tsm_group => $tsm_modules ) {
		$tsm_rows = array_merge( $tsm_rows, array_keys( $tsm_modules ) );
	}
	sort( $tsm_rows );
	$tsm_sorted = $tsm_all;
	sort( $tsm_sorted );
	tsm_equals( $tsm_sorted, $tsm_rows, 'Features has every module once' );

	// A few on: no empty group, and Following, which stands down for BuddyPress Followers, is in the menu.
	add_filter( 'buddy_extras_following_followers_plugin_active', '__return_true' );
	$tsm_settings = tsm_with( array( 'wall', 'edit_activity', 'bookmarks', 'following' ) );
	tsm_equals(
		array(
			'posting' => array( 'edit-activity' ),
			'stream'  => array( 'wall' ),
			'members' => array( 'following' ),
		),
		array_map( 'array_keys', Buddy_Extras_Settings::menu() ),
		'a few on: only those, no empty group; a module that misses something is there'
	);
	$tsm_html = tsm_page();
	tsm_equals( 0, substr_count( $tsm_html, 'id="buddy-extras-admin-menu-safety"' ), 'no label of an empty group' );
	tsm_equals( 1, substr_count( $tsm_html, 'aria-current="page"' ), 'one current entry' );
	tsm_equals( 0, substr_count( $tsm_html, 'aria-label="Settings: Bookmarks"' ), 'Bookmarks is on and has no link' );
	tsm_equals( 1, substr_count( $tsm_html, 'aria-label="Settings: Following"' ), 'Following has one' );
	remove_filter( 'buddy_extras_following_followers_plugin_active', '__return_true' );

	// The page of an address.
	foreach ( array(
		'wall'      => 'wall',
		'reactions' => 'general',
		'nonsense'  => 'general',
		'tools'     => 'tools',
		'updates'   => 'general',
	) as $tsm_tab => $tsm_shown ) {
		$_GET['tab'] = $tsm_tab;
		tsm_equals( $tsm_shown, Buddy_Extras_Settings::current_tab(), 'address ' . $tsm_tab );
	}
	unset( $_GET['tab'] );
	tsm_equals( 2, substr_count( tsm_page( 'reactions' ), 'Reactions is switched off. Switch it on to see its settings.' ), 'the address of a module that is off: above the cards and in its row' );
	tsm_equals( 0, substr_count( tsm_page( 'nonsense' ), 'is switched off.' ), 'an unknown address: not a word' );

	// A module of another plugin, without a group.
	buddy_extras_register_module(
		'tsm_other',
		array(
			'label'    => function () {
				return 'Other <b>plugin';
			},
			'settings' => array( 'tsm_other_number' => array( 'default' => 3 ) ),
			'tab'      => array(
				'id'     => 'tsm-other',
				'render' => function ( $module ) {
					Buddy_Extras_Settings::render_module_status( $module );
				},
			),
		)
	);
	$tsm_settings = tsm_with( array( 'tsm_other' ) );
	tsm_equals( array( 'more' => array( 'tsm-other' => 'Other <b>plugin' ) ), Buddy_Extras_Settings::menu(), 'a module without a group is under "More"' );
	$tsm_html = tsm_page( 'tsm-other' );
	tsm_equals( array( 1, 0 ), array( substr_count( $tsm_html, '>More</p>' ), substr_count( $tsm_html, '<b>plugin' ) ), 'its group is printed, its name escaped' );
	tsm_equals( array( 0, 0 ), array( substr_count( $tsm_html, 'buddy-extras-admin-badge-pro' ), substr_count( $tsm_html, 'buddy-extras-admin-badge-free' ) ), 'no "Free" or "Pro" after the name of another plugin\'s module' );
	preg_match_all( '/id="buddy-extras-admin-group-([a-z]+)"/', tsm_page(), $tsm_groups );
	tsm_equals( buddy_extras_module_group_ids(), $tsm_groups[1], 'Features: every group in its place, Site without a module too, More last' );

	// Every page says the same sentence, and saves its own settings only.
	$tsm_all[]    = 'tsm_other';
	$tsm_settings = tsm_with( $tsm_all );
	$tsm_owned    = array();

	// "Free" in its row and on its page; Pro's are checked in its own test-pro.php.
	$tsm_marks = tsm_marks( tsm_page() );
	tsm_equals( array(), $tsm_marks['Other &lt;b&gt;plugin'] ?? null, 'nor in its row on Features' );
	foreach ( buddy_extras_registered_modules() as $tsm_id => $tsm_module ) {
		if ( 'free' === $tsm_module['edition'] ) {
			$tsm_want = $tsm_module['experimental'] ? array( 'Free', 'Experimental' ) : array( 'Free' );
			tsm_equals( $tsm_want, $tsm_marks[ esc_html( buddy_extras_module_label( $tsm_id ) ) ] ?? null, $tsm_id . ': its marks on Features, in order' );
			if ( $tsm_module['tab'] ) {
				preg_match( '#<h2>(.*?)</h2>#s', tsm_page( $tsm_module['tab']['id'] ), $tsm_title );
				tsm_equals( buddy_extras_module_label( $tsm_id ) . ' ' . implode( ' ', $tsm_want ), html_entity_decode( trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $tsm_title[1] ?? '' ) ) ) ), $tsm_id . ': name and marks in the heading of its page' );
			}
		}
	}
	tsm_equals( 16, count( wp_list_filter( buddy_extras_registered_modules(), array( 'edition' => 'free' ) ) ), 'sixteen modules say "Free"' );

	foreach ( array_keys( Buddy_Extras_Settings::tabs() ) as $tsm_tab ) {
		tsm_equals( 1, substr_count( tsm_page( $tsm_tab ), 'What is on and has settings is in the menu.' ), $tsm_tab . ': the sentence under the title' );
		$tsm_keys  = Buddy_Extras_Settings::tab_keys( $tsm_tab );
		$tsm_owned = array_merge( $tsm_owned, $tsm_keys );
		$tsm_saved = Buddy_Extras_Settings::sanitize( array( '_tab' => $tsm_tab ) );
		$tsm_kept  = array_diff_key( $tsm_settings, array_flip( $tsm_keys ) );
		tsm_equals( $tsm_kept, array_intersect_key( array_replace( $tsm_kept, $tsm_saved ), $tsm_kept ), $tsm_tab . ': an empty form changes nothing of the others' );
	}
	tsm_equals( count( $tsm_owned ), count( array_unique( $tsm_owned ) ), 'no setting belongs to two pages' );
	tsm_equals( array(), array_values( array_diff( array_keys( buddy_extras_default_settings() ), $tsm_owned ) ), 'every setting belongs to a page' );

	// The notice.
	$tsm_none = tsm_with( array() );
	tsm_equals( 'Reactions is on. Open its settings.', tsm_notice( $tsm_none, tsm_with( array( 'reactions' ) ) ), 'notice: one on' );
	tsm_equals( 'Wall is on. Open its page.', tsm_notice( $tsm_none, tsm_with( array( 'wall' ) ) ), 'notice: one without settings' );
	tsm_equals( 'Bookmarks is on.', tsm_notice( $tsm_none, tsm_with( array( 'bookmarks' ) ) ), 'notice: one without a page' );
	tsm_equals( 'Reactions is off.', tsm_notice( tsm_with( array( 'reactions' ) ), $tsm_none ), 'notice: one off' );
	tsm_equals( 'Emoji Picker, Edit Activity, and Reactions are on. Open the settings of Emoji Picker, Edit Activity, and Reactions. Wall and Pinned Posts are off.', tsm_notice( tsm_with( array( 'wall', 'pinned_posts' ) ), tsm_with( array( 'edit_activity', 'reactions', 'emoji' ) ) ), 'notice: several, in the order of the page' );
	tsm_equals( '', tsm_notice( $tsm_none, array_merge( $tsm_none, array( 'delete_data' => true ) ) ), 'notice: none of its own when no switch changed' );
	tsm_equals( '', tsm_notice( $tsm_none, tsm_with( array( 'reactions' ) ), 'edit-activity' ), 'notice: not after another page\'s form' );
	tsm_equals( 'Other <b>plugin is on. Open its settings.', html_entity_decode( tsm_notice( $tsm_none, tsm_with( array( 'tsm_other' ) ) ) ), 'notice: a name is escaped' );

} catch ( Throwable $e ) {
	tsm_equals( '', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine(), 'no exception' );
}

remove_filter( 'pre_option_' . BUDDY_EXTRAS_SETTINGS_OPTION, $tsm_filter );
wp_set_current_user( $tsm_user );

// @phpstan-ignore if.alwaysFalse ($tsm_failures is filled by tsm_equals() through a global.)
if ( $tsm_failures ) {
	WP_CLI::error( sprintf( 'Settings menu tests: %d passed, %d failed.', $tsm_passes, count( $tsm_failures ) ) );
}
WP_CLI::success( sprintf( 'Settings menu tests: %d passed.', $tsm_passes ) );
