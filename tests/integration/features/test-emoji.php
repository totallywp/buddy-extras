<?php
/**
 * Integration test of the Emoji Picker module (includes/emoji/): its
 * registration (off by default, experimental, its settings and option),
 * emoji surviving a post, a reply, an edit and the "latest update" excerpt
 * on this site's database, the storage check (utf8mb4 or not, simulated
 * through WordPress's pre_get_col_charset and the module's own filter), the
 * settings tab's note, what the script is told, and module off = no tool.
 *
 * Run through tests/integration/run.sh (wp eval-file). Creates a member and
 * their posts and deletes them; restores the settings and the module's
 * option.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $t_failures, $t_passes;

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
 * Stored activity text, as a member reads it (entities decoded).
 *
 * @param int $id Activity id.
 * @return string
 */
function te_stored( $id ) {
	wp_cache_delete( $id, 'bp_activity' );
	$activity = new BP_Activity_Activity( $id );

	return html_entity_decode( stripslashes( (string) $activity->content ), ENT_QUOTES, 'UTF-8' );
}

$te_settings = get_option( 'bc_extras_settings' );
$te_storage  = get_option( 'buddy_extras_emoji_storage', null );
$te_user     = 0;

try {
	// Registration.
	$te_module = buddy_extras_get_module( 'emoji' );
	t_assert( is_array( $te_module ), 'the module is registered' );
	t_equals( false, $te_module['default'], 'off by default' );
	t_equals( true, $te_module['experimental'], 'marked experimental' );
	t_equals( array( 'buddy_extras_emoji_storage' ), $te_module['options'], 'declares its one option for uninstall' );
	t_assert( in_array( 'buddy_extras_emoji_storage', buddy_extras_uninstall_options(), true ), 'uninstall removes the option' );
	$te_defaults = buddy_extras_default_settings();
	t_equals( array( false, true, true, true ), array( $te_defaults['emoji'], $te_defaults['emoji_posts'], $te_defaults['emoji_comments'], $te_defaults['emoji_edit'] ), 'switch off; the three places on' );
	t_equals( 'emoji', buddy_extras_setting_owner( 'emoji_edit' )['module'], 'its settings belong to it' );

	// Module off (this request started with the site's settings): no tool.
	if ( empty( $te_settings['emoji'] ) ) {
		t_assert( ! isset( buddy_extras_composer_tools()['emoji'] ), 'module off: no composer tool' );
		t_assert( ! isset( buddy_extras_ui_extra_handles()['buddy_extras_emoji'] ), 'module off: the script is not queued for entry screens' );
	}

	// Storage check on this site's database.
	delete_option( 'buddy_extras_emoji_storage' );
	t_equals( true, buddy_extras_emoji_storage_ok(), 'this site keeps emoji' );
	$te_option = get_option( 'buddy_extras_emoji_storage' );
	t_assert( is_array( $te_option ) && true === $te_option['ok'] && (string) get_option( 'db_version' ) === $te_option['db_version'], 'the answer is kept with the database version' );

	// A MySQL table that is not utf8mb4 (WordPress's own filter).
	$te_charset = function () {
		return 'utf8';
	};
	add_filter( 'pre_get_col_charset', $te_charset );
	t_equals( true, buddy_extras_emoji_storage_ok(), 'the kept answer is used until the database version changes' );
	t_equals( false, buddy_extras_emoji_storage_ok( true ), 'a utf8 (3-byte) column cannot keep emoji' );
	t_equals( false, get_option( 'buddy_extras_emoji_storage' )['ok'], 'and that is kept' );
	remove_filter( 'pre_get_col_charset', $te_charset );
	$te_charset = function () {
		return 'latin1';
	};
	add_filter( 'pre_get_col_charset', $te_charset );
	t_equals( false, buddy_extras_emoji_storage_ok( true ), 'latin1 cannot either' );
	remove_filter( 'pre_get_col_charset', $te_charset );
	update_option(
		'buddy_extras_emoji_storage',
		array(
			'db_version' => 'older',
			'ok'         => false,
		)
	);
	t_equals( true, buddy_extras_emoji_storage_ok(), 'a new database version asks again' );

	// The module's filter, and the settings tab's note.
	add_filter( 'buddy_extras_emoji_storage_ok', '__return_false' );
	t_equals( false, buddy_extras_emoji_storage_ok(), 'the filter can say no' );
	ob_start();
	buddy_extras_emoji_render_tab( 'emoji' );
	$te_tab = (string) ob_get_clean();
	t_assert( false !== strpos( $te_tab, 'id="buddy-extras-emoji-storage-note"' ), 'the tab explains a database without utf8mb4' );
	remove_filter( 'buddy_extras_emoji_storage_ok', '__return_false' );
	ob_start();
	buddy_extras_emoji_render_tab( 'emoji' );
	$te_tab = (string) ob_get_clean();
	t_assert( false === strpos( $te_tab, 'buddy-extras-emoji-storage-note' ), 'no note on a utf8mb4 database' );
	foreach ( array( 'emoji_posts', 'emoji_comments', 'emoji_edit' ) as $te_key ) {
		t_assert( false !== strpos( $te_tab, 'name="bc_extras_settings[' . $te_key . ']"' ), 'the tab has the ' . $te_key . ' switch' );
	}
	t_assert( false !== strpos( $te_tab, 'name="bc_extras_settings[_tab]" value="emoji"' ), 'the tab saves only its own keys' );
	t_assert( false !== strpos( $te_tab, 'More than 600 common emoji' ) && false === strpos( $te_tab, 'About 600' ), 'the tab gives the number of emoji as "More than 600"' );
	$te_data = (string) file_get_contents( BUDDY_EXTRAS_DIR . 'assets/js/emoji-data.js' );
	t_assert( 1 === preg_match( '/(\d+) characters in 8 categories/', $te_data, $te_count ) && (int) $te_count[1] > 600, 'the picker has more than 600 emoji (' . ( $te_count[1] ?? '?' ) . ')' );

	// What the script is told.
	update_option(
		'bc_extras_settings',
		array_merge(
			(array) $te_settings,
			array(
				'emoji'          => true,
				'emoji_posts'    => true,
				'emoji_comments' => false,
				'emoji_edit'     => true,
				'edit_activity'  => false,
			)
		)
	);
	$te_data = buddy_extras_emoji_script_data();
	t_equals(
		array(
			'posts'    => true,
			'comments' => false,
			'edit'     => false,
		),
		$te_data['where'],
		'the places follow the settings; no edit box while Edit Activity is off'
	);
	t_assert( false !== strpos( $te_data['data'], 'assets/js/emoji-data.js' ), 'the data file is loaded on demand' );
	t_equals( 9, count( $te_data['categories'] ), 'recently used and eight categories are labelled' );
	update_option(
		'bc_extras_settings',
		array_merge(
			(array) $te_settings,
			array(
				'edit_activity' => true,
				'emoji_edit'    => true,
			)
		)
	);
	t_equals( buddy_extras_is_module_active( 'edit_activity' ), buddy_extras_emoji_edit_enabled(), 'the edit box follows Edit Activity' );

	// Emoji survive posting, replying, editing and the excerpt.
	$te_user = wp_insert_user(
		array(
			'user_login' => 'te_emoji_' . wp_rand( 1000, 9999 ),
			'user_pass'  => wp_generate_password(),
			'user_email' => 'te-emoji-' . wp_rand( 1000, 9999 ) . '@example.invalid',
		)
	);
	t_assert( is_int( $te_user ), 'member created' );
	// BuddyPress keeps the latest update of the member who is logged in.
	wp_set_current_user( $te_user );
	add_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
	$te_text                        = 'Hello 😀 👍🏽 ❤️ 漢字 العربية 🇳🇱 👨‍👩‍👧 end';
	$te_post                        = (int) bp_activity_post_update(
		array(
			'user_id' => $te_user,
			'content' => $te_text,
		)
	);
	t_assert( $te_post > 0, 'posted' );
	t_equals( $te_text, te_stored( $te_post ), 'a post keeps every emoji (skin tone, flag, family sequence) and CJK and Arabic' );
	$te_latest = bp_get_user_meta( $te_user, 'bp_latest_update', true );
	t_assert( is_array( $te_latest ) && false !== strpos( html_entity_decode( (string) $te_latest['content'], ENT_QUOTES, 'UTF-8' ), '😀 👍🏽 ❤️' ), 'the latest update excerpt keeps them' );

	$te_reply = (int) bp_activity_new_comment(
		array(
			'activity_id' => $te_post,
			'parent_id'   => $te_post,
			'content'     => 'Reply 🎉🙂',
			'user_id'     => $te_user,
		)
	);
	t_equals( 'Reply 🎉🙂', te_stored( $te_reply ), 'a reply keeps them' );

	if ( function_exists( 'buddy_extras_edit_activity_save' ) ) {
		update_option(
			'bc_extras_settings',
			array_merge(
				(array) $te_settings,
				array(
					'edit_activity'          => true,
					'edit_activity_access'   => 'author',
					'edit_activity_updates'  => true,
					'edit_activity_comments' => true,
					'edit_activity_timeout'  => 0,
				)
			)
		);
		$te_edit = buddy_extras_edit_activity_save( $te_post, $te_text . ' 🚀', null, array(), $te_user );
		t_assert( ! is_wp_error( $te_edit ), 'edited' );
		t_equals( $te_text . ' 🚀', te_stored( $te_post ), 'an edit keeps them' );
	}

	// As the stream shows it.
	if ( bp_has_activities(
		array(
			'include'     => $te_post,
			'show_hidden' => true,
		)
	) ) {
		bp_the_activity();
		$te_body = html_entity_decode( bp_get_activity_content_body(), ENT_QUOTES, 'UTF-8' );
		t_assert( false !== strpos( $te_body, '😀 👍🏽 ❤️ 漢字' ), 'the stream shows them' );
	} else {
		t_assert( false, 'the post is in the stream' );
	}
	$GLOBALS['activities_template'] = null;
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

wp_set_current_user( 0 );
remove_filter( 'bp_loggedin_user_id', 'get_current_user_id' );
if ( $te_user ) {
	bp_activity_delete( array( 'user_id' => $te_user ) );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $te_user );
}
remove_all_filters( 'buddy_extras_emoji_storage_ok' );
update_option( 'bc_extras_settings', $te_settings );
if ( null === $te_storage ) {
	delete_option( 'buddy_extras_emoji_storage' );
} else {
	update_option( 'buddy_extras_emoji_storage', $te_storage );
}

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Emoji Picker tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Emoji Picker tests: %d passed.', $t_passes ) );
