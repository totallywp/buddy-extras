<?php
/**
 * Safety: the reasons a warning, a suspension and a report name. The notice a
 * suspended member reads says the reason in the site's own words, also while
 * Reporting and Moderation (a module of CommunityKit Pro), where the reasons
 * are written, is not there.
 *
 * @package CommunityKit
 * @since 3.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The default reasons, translated (key => label).
 *
 * @since 1.5.0
 *
 * @return array<string, string>
 */
function communitykit_moderation_default_reasons() {
	return array(
		'spam'           => __( 'Spam', 'communitykit-for-buddypress' ),
		'harassment'     => __( 'Harassment or bullying', 'communitykit-for-buddypress' ),
		'hate'           => __( 'Hate speech', 'communitykit-for-buddypress' ),
		'sexual'         => __( 'Nudity or sexual content', 'communitykit-for-buddypress' ),
		'violence'       => __( 'Violence or threats', 'communitykit-for-buddypress' ),
		'misinformation' => __( 'False information', 'communitykit-for-buddypress' ),
		'other'          => __( 'Something else', 'communitykit-for-buddypress' ),
	);
}

/**
 * The configured reasons (key => label). The setting holds lines `key` (a
 * default reason, shown translated) or `key|Label`; empty = the defaults.
 *
 * @since 1.5.0
 *
 * @param string|null $stored The setting's value; null reads it.
 * @return array<string, string>
 */
function communitykit_moderation_reasons( $stored = null ) {
	$stored   = null === $stored ? (string) communitykit_stored_setting( 'moderation_reasons' ) : (string) $stored;
	$defaults = communitykit_moderation_default_reasons();
	$reasons  = array();

	foreach ( preg_split( '/\R/', $stored ) as $line ) {
		$parts = explode( '|', $line, 2 );
		$key   = sanitize_key( $parts[0] );
		if ( '' === $key ) {
			continue;
		}
		$label = isset( $parts[1] ) ? trim( $parts[1] ) : ( $defaults[ $key ] ?? '' );
		if ( '' !== $label ) {
			$reasons[ $key ] = $label;
		}
	}

	$reasons = $reasons ? $reasons : $defaults;

	/**
	 * Filters the reasons a member picks from.
	 *
	 * @since 1.5.0
	 *
	 * @param array<string, string> $reasons Key => label.
	 */
	return (array) apply_filters( 'communitykit_moderation_reasons', $reasons );
}
