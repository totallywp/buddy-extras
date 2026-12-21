<?php
/**
 * Bookmarks' registration in the module registry (roadmap ACT-08).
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
	'bookmarks',
	array(
		'label'        => function () {
			return __( 'Bookmarks', 'buddy-extras' );
		},
		'description'  => function () {
			return __( 'Members save posts to read later, on a private Saved tab of their own profile. Nobody else sees what a member saved.', 'buddy-extras' );
		},
		'summary'      => function () {
			return __( 'Members save posts to read later, on a private Saved tab of their own profile.', 'buddy-extras' );
		},
		'group'        => 'stream',
		'group_order'  => 70,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return buddy_extras_module_bp_requirements( array( 'activity' ) );
		},
		// The relation type is registered whenever BuddyPress is active, so
		// the personal data export names the bookmarks while the module is
		// off too (their rows stay: members' data); the hooks only while it
		// is active.
		'load'         => function ( $active ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/bookmarks/bookmarks-functions.php';
			buddy_extras_bookmarks_register_type();
			if ( $active ) {
				buddy_extras_bookmarks_setup();
			}
		},
		'load_order'   => 60,
	)
);
