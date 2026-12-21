<?php
/**
 * Reactions' registration in the module registry.
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

buddy_extras_register_module(
	'reactions',
	array(
		'label'        => function () {
			return __( 'Reactions', 'buddy-extras' );
		},
		'description'  => function () {
			return __( 'Members react to posts and replies with one of several emoji instead of only liking them, see who reacted, and are told when someone reacts to theirs. Every reaction is still a BuddyPress favorite, so switching this off leaves plain likes.', 'buddy-extras' );
		},
		'summary'      => function () {
			return __( 'Members react to posts and replies with one of several emoji instead of only liking them.', 'buddy-extras' );
		},
		'group'        => 'stream',
		'group_order'  => 50,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return buddy_extras_module_bp_requirements( array( 'activity' ) );
		},
		'tab'          => array(
			'id'     => 'reactions',
			'order'  => 60,
			'render' => 'buddy_extras_reactions_render_tab',
		),
		// The data layer loads whenever BuddyPress does: a favorite removed
		// while the module is off must still take its reaction with it, and
		// the export, the eraser and the notification cleanup need the types.
		'load'         => function ( $active ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/reactions/reactions-data.php';
			require_once BUDDY_EXTRAS_DIR . 'includes/reactions/reactions-notifications.php';
			if ( is_admin() ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/reactions/reactions-admin.php';
			}
			if ( $active ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/reactions/reactions-functions.php';
				buddy_extras_reactions_setup();
			}
		},
		'load_order'   => 35,
		'options'      => array( 'buddy_extras_reactions_types' ),
	)
);

/**
 * The Reactions tab of the settings page (the form lives in reactions-admin.php,
 * which loads only in wp-admin with BuddyPress).
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function buddy_extras_reactions_render_tab( $module ) {
	echo '<div class="buddy-extras-admin-stack">';
	Buddy_Extras_Settings::render_module_status( $module );
	if ( function_exists( 'buddy_extras_reactions_render_types_form' ) ) {
		buddy_extras_reactions_render_types_form();
	}
	echo '</div>';
}
