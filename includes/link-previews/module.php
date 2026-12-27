<?php
/**
 * Link Previews' registration in the module registry
 * (docs/features/link-previews.md, roadmap CMP-06 and CMP-07).
 *
 * Loaded by the registry on its first read, also from uninstall.php without
 * the plugin: only callables here.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_module(
	'link_previews',
	array(
		'label'        => function () {
			return __( 'Link Previews', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'A preview card (title, description, picture) under posts that share a link, fetched safely by the site; videos from YouTube, Vimeo and other embed providers fit the screen.', 'communitykit-for-buddypress' );
		},
		'summary'      => function () {
			return __( 'A preview card with title, description and picture under posts that share a link.', 'communitykit-for-buddypress' );
		},
		'group'        => 'posting',
		'group_order'  => 50,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'settings'     => array(
			// local: copied into the uploads folder; remote: shown from the site; none.
			'link_previews_images'     => array(
				'default'  => 'local',
				'sanitize' => function ( $value, $default ) {
					$value = is_string( $value ) ? $value : '';
					return in_array( $value, array( 'local', 'remote', 'none' ), true ) ? $value : (string) $default;
				},
			),
			// Domains never fetched (one per line; subdomains included).
			'link_previews_deny'       => array(
				'default'  => '',
				'sanitize' => function ( $value ) {
					$lines = preg_split( '/[\s,]+/', is_string( $value ) ? strtolower( $value ) : '' );
					$hosts = array();
					foreach ( (array) $lines as $line ) {
						$line = preg_replace( '#^[a-z]+://#', '', trim( (string) $line ) );
						$line = trim( (string) preg_replace( '#[/:].*$#', '', (string) $line ), '.' );
						$line = preg_replace( '/^\*\./', '', $line );
						if ( '' !== $line && preg_match( '/^[a-z0-9.-]+$/', (string) $line ) ) {
							$hosts[] = $line;
						}
					}
					return implode( "\n", array_values( array_unique( $hosts ) ) );
				},
			),
			// Previews a member may ask for while writing, per 10 minutes.
			'link_previews_rate_limit' => array(
				'default'  => 30,
				'sanitize' => function ( $value, $default ) {
					return is_scalar( $value ) && is_numeric( $value ) ? max( 1, min( 1000, (int) $value ) ) : (int) $default;
				},
			),
		),
		'tab'          => array(
			'id'     => 'link-previews',
			'order'  => 60,
			'render' => 'communitykit_link_previews_render_tab',
		),
		// The data functions load whenever BuddyPress is active (a deleted
		// post's picture goes with it); the cards, the endpoints and the
		// embeds only while the module is on.
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-http.php';
			require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-parse.php';
			require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-functions.php';
			require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-settings.php';
			communitykit_link_previews_setup_always();
			if ( $active ) {
				require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-front.php';
				require_once COMMUNITYKIT_DIR . 'includes/link-previews/link-previews-embeds.php';
				communitykit_link_previews_setup();
				communitykit_link_previews_embeds_setup();
			}
		},
		'load_order'   => 70,
	)
);
