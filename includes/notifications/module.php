<?php
/**
 * Notification Preferences' registration in the module registry (roadmap
 * NTF-07, NTF-08; developer notes in docs/features/notifications.md).
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_module(
	'notifications',
	array(
		'label'        => function () {
			return __( 'Notification Preferences', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'Members choose, on one Notifications screen under their Settings, which notifications they get on this site and by email, and can pause them all. Repeated notifications of one kind are shown as one line ("A, B and 3 others").', 'communitykit-for-buddypress' );
		},
		'summary'      => function () {
			return __( 'Members choose which notifications they get on the site and by email, and can pause them all.', 'communitykit-for-buddypress' );
		},
		'group'        => 'members',
		'group_order'  => 40,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'notifications', 'settings' ) );
		},
		'settings'     => array(
			// The site's defaults and locks per event and channel, as JSON
			// (see communitykit_notification_prefs_policy()). '' = the events' own defaults.
			'notifications_policy' => array(
				'default'  => '',
				'sanitize' => 'communitykit_notification_prefs_sanitize_policy',
			),
		),
		'tab'          => array(
			'id'     => 'notifications',
			'order'  => 60,
			'render' => 'communitykit_notification_prefs_render_tab',
		),
		// The functions (preferences, personal data, the settings tab's
		// cleaner) are loaded whenever BuddyPress is active; the screen, the
		// vetoes, the pause and the grouping only while the module is active.
		// While it is off, the service still applies the members' stored
		// choices for the CommunityKit events (its own user meta).
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/notifications/notifications-functions.php';
			if ( $active ) {
				require_once COMMUNITYKIT_DIR . 'includes/notifications/notifications-screen.php';
				require_once COMMUNITYKIT_DIR . 'includes/notifications/notifications-grouping.php';
				communitykit_notification_prefs_setup();
			}
		},
		'load_order'   => 60,
		'exporters'    => array(
			'communitykit-notification-preferences' => array(
				'exporter_friendly_name' => 'CommunityKit Notification preferences',
				'callback'               => 'communitykit_notification_prefs_export',
			),
		),
		'erasers'      => array(
			'communitykit-notification-preferences' => array(
				'eraser_friendly_name' => 'CommunityKit Notification preferences',
				'callback'             => 'communitykit_notification_prefs_erase',
			),
		),
	)
);

/**
 * Cleans the site's defaults and locks from the settings tab.
 *
 * The form posts communitykit_settings[notifications_policy][<row>][shown|web|email|locked];
 * rows not on the form (an event of a module that is off) keep what was
 * stored. Stored as JSON: { "<row>": { "web": 0|1, "email": 0|1, "locked": 0|1 } }.
 *
 * @since 1.5.0
 *
 * @param mixed $value   Submitted value.
 * @param mixed $default Default ('').
 * @return string
 */
function communitykit_notification_prefs_sanitize_policy( $value, $default = '' ) {
	if ( is_string( $value ) ) {
		// A stored or copied value: keep what reads. Never read the settings
		// here: communitykit_get_settings() runs this cleaner on the stored
		// value, so reading them would recurse without end.
		$decoded = '' !== $value ? json_decode( $value, true ) : array();
		$value   = array();
		$current = array();
		foreach ( is_array( $decoded ) ? $decoded : array() as $row => $fields ) {
			if ( is_array( $fields ) ) {
				$value[ $row ] = array_merge( $fields, array( 'shown' => 1 ) );
			}
		}
	} elseif ( is_array( $value ) ) {
		// The form: rows not on it keep what is stored.
		$current = function_exists( 'communitykit_notification_prefs_policy' ) ? communitykit_notification_prefs_policy() : array();
	} else {
		return is_string( $default ) ? $default : '';
	}

	foreach ( $value as $row => $fields ) {
		$row = is_string( $row ) ? $row : '';
		if ( ! preg_match( '/^[a-z0-9_-]{1,60}$/', $row ) || ! is_array( $fields ) || empty( $fields['shown'] ) ) {
			continue;
		}

		$current[ $row ] = array(
			'web'    => empty( $fields['web'] ) ? 0 : 1,
			'email'  => empty( $fields['email'] ) ? 0 : 1,
			'locked' => empty( $fields['locked'] ) ? 0 : 1,
		);
	}

	ksort( $current );

	return array() === $current ? '' : (string) wp_json_encode( $current );
}

/**
 * The Notification Preferences tab of the settings page.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function communitykit_notification_prefs_render_tab( $module ) {
	echo '<div class="communitykit-admin-stack">';
	CommunityKit_Settings::render_module_status( $module );
	if ( function_exists( 'communitykit_notification_prefs_render_policy_form' ) ) {
		communitykit_notification_prefs_render_policy_form();
	}
	echo '</div>';
}
