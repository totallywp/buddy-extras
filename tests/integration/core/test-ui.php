<?php
/**
 * Integration test of the interface layer (includes/core/ui/): registering
 * entry actions and composer tools, their order, `show`, inactive modules,
 * the markup per flavour (Legacy, Nouveau, the theme), the theme's own
 * buttons (theme_prints), the one-toolbar-per-form rule, and the moved
 * Edit button.
 *
 * Run through tests/integration/run.sh (wp eval-file). Builds activity
 * items in memory (no posts); restores the settings, the theme supports and
 * the registrations it changes.
 *
 * @package CommunityKit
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
 * Forces the layer's flavour for the next calls.
 *
 * @param string $flavour legacy, nouveau or theme.
 */
function tu_flavour( $flavour ) {
	remove_all_filters( 'communitykit_ui_flavour' );
	add_filter(
		'communitykit_ui_flavour',
		function () use ( $flavour ) {
			return $flavour;
		}
	);
}

$tu_settings    = get_option( 'communitykit_settings' );
$tu_admin       = (int) get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
)[0];
$tu_post        = (object) array(
	'id'            => 987654,
	'user_id'       => $tu_admin,
	// Every field a real activity has that the modules' buttons read.
	'component'     => 'activity',
	'item_id'       => 0,
	'hide_sitewide' => 0,
	'type'          => 'activity_update',
	'content'       => 'Hello',
	'date_recorded' => gmdate( 'Y-m-d H:i:s' ),
	'is_spam'       => 0,
);
$tu_reply       = clone $tu_post;
$tu_reply->id   = 987655;
$tu_reply->type = 'activity_comment';

try {
	wp_set_current_user( $tu_admin );

	// The moved buttons are registered, in the order the hooks had before.
	$tu_moved = communitykit_entry_actions( 'activity' );
	if ( communitykit_is_module_active( 'edit_activity' ) ) {
		t_assert( isset( $tu_moved['edit'] ), 'Edit is an entry action' );
		t_equals( 'both', $tu_moved['edit']['where'] ?? '', 'Edit: posts and replies' );
	}
	t_assert( ! has_action( 'bp_activity_entry_meta', 'communitykit_edit_activity_button' ), 'the old Edit hook is gone' );
	t_assert( ! has_action( 'wp_enqueue_scripts', 'communitykit_nouveau_edit_activity_assets' ), 'the Nouveau Edit assets hook is gone' );

	// Registration.
	t_equals( false, communitykit_register_entry_action( '', array() ), 'an empty id is refused' );
	t_assert(
		communitykit_register_entry_action(
			'tu-b',
			array(
				'label' => 'Bee',
				'order' => 50,
				'where' => 'both',
			)
		),
		'register tu-b'
	);
	t_assert(
		communitykit_register_entry_action(
			'tu-a',
			array(
				'label' => 'Ay',
				'order' => 40,
			)
		),
		'register tu-a'
	);
	t_assert(
		communitykit_register_entry_action(
			'tu-c',
			array(
				'label' => 'Sea',
				'order' => 50,
				'where' => 'comment',
			)
		),
		'register tu-c'
	);
	t_equals( 'activity', communitykit_register_entry_action( 'tu-x', array( 'where' => 'nowhere' ) ) ? communitykit_get_entry_action( 'tu-x' )['where'] : '', 'an unknown where falls back to activity' );
	communitykit_unregister_entry_action( 'tu-x' );
	t_equals( null, communitykit_get_entry_action( 'tu-x' ), 'unregister' );

	$tu_order = array_values( array_intersect( array_keys( communitykit_entry_actions( 'activity' ) ), array( 'tu-a', 'tu-b', 'tu-c' ) ) );
	t_equals( array( 'tu-a', 'tu-b' ), $tu_order, 'activity actions sorted by order; a comment-only action left out' );
	$tu_order = array_values( array_intersect( array_keys( communitykit_entry_actions( 'comment' ) ), array( 'tu-a', 'tu-b', 'tu-c' ) ) );
	t_equals( array( 'tu-b', 'tu-c' ), $tu_order, 'comment actions: same order, ties by registration' );

	// Markup per flavour.
	tu_flavour( 'legacy' );
	$tu_html = communitykit_ui_entry_actions_html( $tu_post, 'activity' );
	t_assert( false !== strpos( $tu_html, '<a href="#" class="button bp-secondary-action communitykit-action communitykit-action--tu-a" role="button" data-communitykit-action="tu-a" data-activity-id="987654"' ), 'legacy: a.button with the data attributes' );
	t_assert( strpos( $tu_html, 'tu-a' ) < strpos( $tu_html, 'tu-b' ), 'legacy: printed in order' );
	t_assert( false === strpos( $tu_html, 'generic-button' ), 'legacy: no Nouveau wrapper' );
	$tu_html = communitykit_ui_entry_actions_html( $tu_reply, 'comment' );
	t_assert( false !== strpos( $tu_html, 'class="bp-secondary-action communitykit-action communitykit-action--tu-c"' ), 'legacy reply: a link without .button' );
	t_assert( false === strpos( $tu_html, 'tu-a' ), 'legacy reply: no activity-only action' );

	tu_flavour( 'nouveau' );
	communitykit_register_entry_action(
		'tu-a',
		array(
			'label' => 'Ay',
			'order' => 40,
			'icon'  => 'star-filled',
		)
	);
	$tu_html = communitykit_ui_entry_actions_html( $tu_post, 'activity' );
	t_assert( false !== strpos( $tu_html, '<div class="generic-button"><a href="#" class="button bp-secondary-action bp-tooltip communitykit-action communitykit-action--tu-a"' ), 'nouveau: div.generic-button > a with bp-tooltip' );
	t_assert( false !== strpos( $tu_html, '<span class="dashicons dashicons-star-filled" aria-hidden="true"></span><span class="bp-screen-reader-text communitykit-action__label">Ay</span>' ), 'nouveau: icon and screen-reader text' );
	t_assert( false !== strpos( $tu_html, 'data-bp-tooltip="Ay"' ), 'nouveau: tooltip' );
	$tu_html = communitykit_ui_entry_actions_html( $tu_reply, 'comment' );
	t_assert( false !== strpos( $tu_html, '<div class="generic-button"><a href="#" class="bp-secondary-action communitykit-action communitykit-action--tu-b"' ), 'nouveau reply: a text link in div.generic-button, like Reply and Delete' );
	t_assert( false === strpos( $tu_html, 'bp-tooltip' ) && false === strpos( $tu_html, 'bp-screen-reader-text' ), 'nouveau reply: no tooltip, the text shown' );

	// Toggles: aria-pressed, the pressed label, the count.
	communitykit_register_entry_action(
		'tu-a',
		array(
			'label'         => 'Save',
			'label_pressed' => 'Saved',
			'order'         => 40,
			'pressed'       => '__return_true',
			'count'         => function () {
				return 3;
			},
		)
	);
	tu_flavour( 'legacy' );
	$tu_html = communitykit_ui_entry_actions_html( $tu_post, 'activity' );
	t_assert( false !== strpos( $tu_html, 'aria-pressed="true"' ) && false !== strpos( $tu_html, 'is-pressed' ), 'toggle: pressed state' );
	t_assert( false !== strpos( $tu_html, '>Saved</span> <span class="communitykit-action__count">3</span>' ), 'toggle: pressed label and count' );
	t_assert( false === strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), 'aria-pressed="false" data-communitykit-action="tu-b"' ), 'plain button: no aria-pressed' );

	// show.
	communitykit_register_entry_action(
		'tu-a',
		array(
			'label' => 'Ay',
			'order' => 40,
			'show'  => '__return_false',
		)
	);
	t_assert( false === strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), 'tu-a' ), 'show false hides it' );
	communitykit_register_entry_action(
		'tu-a',
		array(
			'label' => 'Ay',
			'order' => 40,
			'show'  => function ( $activity, $user_id ) use ( $tu_post, $tu_admin ) {
				return $activity === $tu_post && $user_id === $tu_admin;
			},
		)
	);
	t_assert( false !== strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), 'tu-a' ), 'show gets the activity and the viewer' );
	t_assert( false === strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity', 0 ), 'tu-b' ), 'logged out: actions without show are hidden' );

	// Inactive module.
	communitykit_register_entry_action(
		'tu-m',
		array(
			'label'  => 'Mod',
			'module' => 'tu-no-such-module',
		)
	);
	t_assert( false === strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), 'tu-m' ), 'an inactive module\'s action is not printed' );
	communitykit_unregister_entry_action( 'tu-m' );

	// Render callback: its markup, as is; '' prints nothing.
	communitykit_register_entry_action(
		'tu-r',
		array(
			'order'  => 60,
			'render' => function ( $activity, $where, $flavour ) {
				return '' === $flavour ? '' : '<button class="tu-r" data-where="' . $where . '-' . $flavour . '">R</button>';
			},
		)
	);
	t_assert( false !== strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), '<button class="tu-r" data-where="activity-legacy">R</button>' ), 'render callback prints its own markup' );

	// The theme's own buttons.
	communitykit_register_entry_action(
		'tu-t',
		array(
			'label'        => 'Themed',
			'theme_prints' => true,
		)
	);
	t_assert( false !== strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), 'tu-t' ), 'theme_prints: printed without the theme' );
	tu_flavour( 'theme' );
	t_assert( false === strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), 'tu-t' ), 'theme_prints: left to the theme' );
	t_assert( false !== strpos( communitykit_ui_entry_actions_html( $tu_post, 'activity' ), 'class="button bp-secondary-action communitykit-action communitykit-action--tu-a"' ), 'theme: other actions in Legacy markup' );
	remove_all_filters( 'communitykit_ui_flavour' );

	// The flavour follows the theme support.
	$tu_had_support = current_theme_supports( 'communitykit' );
	add_theme_support( 'communitykit' );
	t_equals( 'theme', communitykit_ui_flavour(), 'flavour: theme with theme support' );
	if ( ! $tu_had_support ) {
		remove_theme_support( 'communitykit' );
		t_equals( communitykit_is_nouveau() ? 'nouveau' : 'legacy', communitykit_ui_flavour(), 'flavour: the pack without it' );
	}

	foreach ( array( 'tu-a', 'tu-b', 'tu-c', 'tu-r', 'tu-t' ) as $tu_id ) {
		communitykit_unregister_entry_action( $tu_id );
	}

	// Composer tools: order, show, module, default markup.
	communitykit_register_composer_tool(
		'tu-late',
		array(
			'label' => 'Late',
			'order' => 90,
		)
	);
	communitykit_register_composer_tool(
		'tu-early',
		array(
			'label' => 'Early',
			'order' => 5,
			'icon'  => 'smiley',
		)
	);
	communitykit_register_composer_tool(
		'tu-hidden',
		array(
			'label' => 'Hidden',
			'show'  => '__return_false',
		)
	);
	communitykit_register_composer_tool(
		'tu-mod',
		array(
			'label'  => 'Mod',
			'module' => 'tu-no-such-module',
		)
	);
	$tu_html = communitykit_ui_composer_tools_html( 'post' );
	t_assert( false !== strpos( $tu_html, '<button type="button" class="communitykit-composer-tool communitykit-composer-tool--tu-early" data-communitykit-tool="tu-early" aria-expanded="false"><span class="dashicons dashicons-smiley" aria-hidden="true"></span><span class="communitykit-composer-tool__label bp-screen-reader-text">Early</span></button>' ), 'tool markup' );
	t_assert( strpos( $tu_html, 'tu-early' ) < strpos( $tu_html, 'tu-late' ), 'tools in order' );
	t_assert( false === strpos( $tu_html, 'tu-hidden' ) && false === strpos( $tu_html, 'tu-mod' ), 'show false and inactive modules leave tools out' );

	// One toolbar per form: the fallback stands down after the theme's
	// action only while the theme integrates the plugin.
	add_theme_support( 'communitykit' );
	ob_start();
	do_action( 'buddy_classic_activity_post_form_icons' );
	$tu_icons = (string) ob_get_clean();
	ob_start();
	communitykit_ui_print_fallback_toolbar();
	$tu_fallback = (string) ob_get_clean();
	t_assert( false !== strpos( $tu_icons, 'tu-early' ), 'theme: tools in the icon area' );
	t_equals( '', $tu_fallback, 'theme: no second toolbar in the same form' );
	ob_start();
	communitykit_ui_print_fallback_toolbar();
	$tu_fallback = (string) ob_get_clean();
	t_assert( 0 === strpos( $tu_fallback, "\t<div class=\"communitykit-photo-tools\">\n\t\t" ) && false !== strpos( $tu_fallback, 'tu-early' ), 'theme: a form without the icon action gets the fallback toolbar' );
	if ( ! $tu_had_support ) {
		remove_theme_support( 'communitykit' );
	}

	foreach ( array( 'tu-late', 'tu-early', 'tu-hidden', 'tu-mod' ) as $tu_id ) {
		communitykit_unregister_composer_tool( $tu_id );
	}
	t_assert( ! isset( communitykit_composer_tools()['tu-early'] ), 'tools unregistered' );

	// Assets.
	communitykit_ui_register_assets();
	t_assert( wp_script_is( 'communitykit_composer', 'registered' ) && wp_script_is( 'communitykit_entry_actions', 'registered' ) && wp_style_is( 'communitykit_ui', 'registered' ), 'assets registered' );
	communitykit_ui_enqueue_for( 'tu-handle' );
	t_equals( array( 'tu-handle' => 'script' ), array_intersect_key( communitykit_ui_extra_handles(), array( 'tu-handle' => 1 ) ), 'enqueue_for remembers the handle' );
} catch ( Throwable $e ) {
	t_assert( false, 'exception: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() );
}

update_option( 'communitykit_settings', $tu_settings );
wp_set_current_user( 0 );

// @phpstan-ignore if.alwaysFalse ($t_failures is filled by t_assert() through a global.)
if ( $t_failures ) {
	WP_CLI::error( sprintf( 'Interface layer tests: %d passed, %d failed.', $t_passes, count( $t_failures ) ) );
}
WP_CLI::success( sprintf( 'Interface layer tests: %d passed.', $t_passes ) );
