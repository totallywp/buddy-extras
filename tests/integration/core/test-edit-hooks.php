<?php
/**
 * Integration test of Edit Activity's hooks for what else a post holds
 * (includes/edit-activity/edit-activity.php, "What else a post holds"):
 * another plugin (fixtures/edit-field-plugin.php) adds a field to the edit
 * form, refuses a wrong value, keeps a post without text alive and stores
 * its value; the order of the steps of a save; and what a member who may not
 * edit reaches (nothing).
 *
 * Run through tests/integration/run.sh (wp eval-file) on a site where the
 * plugin and BuddyPress (activity) are active. Creates its own members
 * and posts and removes them at the end (also after
 * a fatal error); the settings are restored.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $t_failures, $t_passes, $teh_settings, $teh_made, $teh_steps;

$t_failures = array();
$t_passes   = 0;

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  What is being checked.
 */
function t_equals( $expected, $actual, $message ) {
	global $t_failures, $t_passes;
	if ( $expected === $actual ) {
		++$t_passes;
	} else {
		$t_failures[] = $message;
		WP_CLI::warning( 'FAIL: ' . $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
	}
}

if ( ! function_exists( 'buddy_extras_edit_activity_save' ) || ! bp_is_active( 'activity' ) ) {
	WP_CLI::error( 'Buddy Extras must be active, with BuddyPress and its activity component.' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once dirname( __DIR__ ) . '/fixtures/edit-field-plugin.php';

$teh_settings = get_option( BUDDY_EXTRAS_SETTINGS_OPTION );
$teh_made     = array(
	'users'      => array(),
	'activities' => array(),
);
$teh_steps    = array();

/**
 * Deletes what the test created and restores the settings (once).
 */
function teh_restore() {
	global $teh_settings, $teh_made;
	if ( null === $teh_made ) {
		return;
	}
	foreach ( $teh_made['activities'] as $id ) {
		bp_activity_delete( array( 'id' => $id ) );
	}

	foreach ( $teh_made['users'] as $id ) {
		wp_delete_user( $id );
	}
	update_option( BUDDY_EXTRAS_SETTINGS_OPTION, $teh_settings );
	$teh_made = null;
}
register_shutdown_function( 'teh_restore' );

/**
 * Switches Edit Activity on.
 */
function teh_settings() {
	update_option(
		BUDDY_EXTRAS_SETTINGS_OPTION,
		array_merge(
			buddy_extras_default_settings(),
			array(
				'edit_activity' => true,
			)
		)
	);
}

/**
 * Creates a member.
 *
 * @param string $login Login.
 * @return int
 */
function teh_user( $login ) {
	global $teh_made;
	$old = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '@example.invalid',
		)
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id->get_error_message() );
	}
	$teh_made['users'][] = $id;

	return $id;
}

/**
 * A post, read fresh.
 *
 * @param int $id Activity id.
 * @return BP_Activity_Activity
 */
function teh_activity( $id ) {
	wp_cache_delete( $id, 'bp_activity' );

	return new BP_Activity_Activity( $id );
}

/**
 * Saves an edit as the AJAX handler does, with the form's fields.
 *
 * @param int                  $id     Activity id.
 * @param string               $text   Text.
 * @param array<string, mixed> $fields The form's other fields.
 * @param int                  $user   Editor.
 * @return array|WP_Error
 */
function teh_save( $id, $text, $fields, $user ) {
	return buddy_extras_edit_activity_save_edit(
		$id,
		array(
			'text'    => $text,
			'fields'  => $fields,
			'user_id' => $user,
		)
	);
}

/**
 * The error code of a result, or 'ok'.
 *
 * @param mixed $result Result.
 * @return string
 */
function teh_code( $result ) {
	return is_wp_error( $result ) ? (string) $result->get_error_code() : 'ok';
}

try {
	teh_settings();
	$teh_ann = teh_user( 'bcx-eh-ann' );
	$teh_ben = teh_user( 'bcx-eh-ben' );
	wp_set_current_user( $teh_ann );
	$teh_post                 = (int) bp_activity_post_update(
		array(
			'user_id' => $teh_ann,
			'content' => 'With a place',
		)
	);
	$teh_made['activities'][] = $teh_post;

	// What ran, in order, with the text stored at that moment.
	foreach ( array( 'prepare', 'holds_content', 'store', 'stored' ) as $teh_step ) {
		add_filter(
			'buddy_extras_edit_activity_' . $teh_step,
			function ( $value ) use ( $teh_step, $teh_post ) {
				global $wpdb, $teh_steps;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test reads the row as it is.
				$teh_steps[] = array( $teh_step, (string) $wpdb->get_var( $wpdb->prepare( 'SELECT content FROM %i WHERE id = %d', buddypress()->activity->table_name, $teh_post ) ), (string) bp_activity_get_meta( $teh_post, 'bx_test_place' ) );
				return $value;
			},
			99
		);
	}

	WP_CLI::log( '1. The form' );
	$teh_form = buddy_extras_edit_activity_form( teh_activity( $teh_post ) );
	t_equals( true, false !== strpos( $teh_form, 'name="bx_test_place"' ), 'the field is in the form' );
	t_equals( true, strpos( $teh_form, '</textarea>' ) < strpos( $teh_form, 'bx-test-place' ) && strpos( $teh_form, 'bx-test-place' ) < strpos( $teh_form, 'buddy-extras-edit-form__message' ), 'between the text and the message line' );
	add_filter( 'buddy_extras_edit_activity_html', 'strrev' );
	t_equals( strrev( 'With a place' ), buddy_extras_edit_activity_html( (object) array( 'id' => $teh_post, 'content' => 'With a place' ) ), 'the text can be filtered before editing' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One line.
	remove_filter( 'buddy_extras_edit_activity_html', 'strrev' );

	WP_CLI::log( '2. Saving' );
	$teh_result = teh_save( $teh_post, 'New text', array( 'bx_test_place' => 'Oslo <b>x</b>' ), $teh_ann );
	t_equals( 'ok', teh_code( $teh_result ), 'saved' );
	t_equals( array( 'activity', 'added', 'removed' ), array_keys( (array) $teh_result ), 'the result keeps its shape' );
	t_equals( 'Oslo x', (string) bp_activity_get_meta( $teh_post, 'bx_test_place' ), 'the value is stored' );
	t_equals(
		array(
			array( 'prepare', 'With a place', '' ),
			array( 'store', 'New text', 'Oslo x' ),
			array( 'stored', 'New text', 'Oslo x' ),
		),
		$teh_steps,
		'prepare before anything is saved, store after the text, then stored'
	);

	$teh_steps  = array();
	$teh_result = teh_save( $teh_post, 'Not this', array( 'bx_test_place' => 'nowhere' ), $teh_ann );
	t_equals( 'bx_test_nowhere', teh_code( $teh_result ), 'a wrong value refuses the edit' );
	t_equals( array( 'New text', 'Oslo x' ), array( teh_activity( $teh_post )->content, (string) bp_activity_get_meta( $teh_post, 'bx_test_place' ) ), 'and nothing is saved' );

	$teh_steps = array();
	t_equals( 'buddy_extras_edit_forbidden', teh_code( teh_save( $teh_post, 'x', array( 'bx_test_place' => 'Rome' ), $teh_ben ) ), 'a member who may not edit it: refused' );
	t_equals( array(), $teh_steps, 'and no hook saw what they sent' );

	WP_CLI::log( '3. A post without text' );
	t_equals( 'ok', teh_code( teh_save( $teh_post, '', array( 'bx_test_place' => 'Oslo' ), $teh_ann ) ), 'a post may lose its text while it has a place' );
	t_equals( '', (string) teh_activity( $teh_post )->content, 'stored without text' );
	t_equals( true, buddy_extras_edit_activity_user_can( teh_activity( $teh_post ), $teh_ann ), 'and can still be edited' );
	$teh_result = teh_save( $teh_post, '', array( 'bx_test_place' => '' ), $teh_ann );
	t_equals( 'buddy_extras_edit_empty', teh_code( $teh_result ), 'not without its place as well' );
	t_equals( 'Write something or add a place.', is_wp_error( $teh_result ) ? $teh_result->get_error_message() : '', 'the message is the plugin\'s' );
	t_equals( 'Oslo', (string) bp_activity_get_meta( $teh_post, 'bx_test_place' ), 'the place is still there' );
	t_equals( 'ok', teh_code( buddy_extras_edit_activity_save( $teh_post, 'From PHP', null, array(), $teh_ann ) ), 'a save from PHP, without fields' );
	t_equals( 'Oslo', (string) bp_activity_get_meta( $teh_post, 'bx_test_place' ), 'leaves the place alone' );

	// Without any plugin the message speaks of text only.
	$teh_hooks = $GLOBALS['wp_filter']['buddy_extras_edit_activity_empty_message'];
	unset( $GLOBALS['wp_filter']['buddy_extras_edit_activity_empty_message'] );
	$teh_result = teh_save( $teh_post, '', array( 'bx_test_place' => '' ), $teh_ann );
	t_equals( 'Write something.', is_wp_error( $teh_result ) ? $teh_result->get_error_message() : '', 'no plugin: the message speaks of text only' );
	$GLOBALS['wp_filter']['buddy_extras_edit_activity_empty_message'] = $teh_hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back as it was.

} catch ( Throwable $e ) {
	$t_failures[] = 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine();
	WP_CLI::warning( end( $t_failures ) );
}

teh_restore();

if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Edit Activity hooks: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Edit Activity hooks: %d passed.', $t_passes ) );
