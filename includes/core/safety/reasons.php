<?php
/**
 * Safety: the reasons a warning, a suspension and a report name. The notice a
 * suspended member reads says the reason in the site's own words, also while
 * Reporting and Moderation (a module of Buddy Extras Pro), where the reasons
 * are written, is not there.
 *
 * @package Buddy_Extras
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
function buddy_extras_moderation_default_reasons() {
	return array(
		'spam'           => __( 'Spam', 'buddy-extras' ),
		'harassment'     => __( 'Harassment or bullying', 'buddy-extras' ),
		'hate'           => __( 'Hate speech', 'buddy-extras' ),
		'sexual'         => __( 'Nudity or sexual content', 'buddy-extras' ),
		'violence'       => __( 'Violence or threats', 'buddy-extras' ),
		'misinformation' => __( 'False information', 'buddy-extras' ),
		'other'          => __( 'Something else', 'buddy-extras' ),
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
function buddy_extras_moderation_reasons( $stored = null ) {
	$stored   = null === $stored ? (string) buddy_extras_stored_setting( 'moderation_reasons' ) : (string) $stored;
	$defaults = buddy_extras_moderation_default_reasons();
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
	return (array) apply_filters( 'buddy_extras_moderation_reasons', $reasons );
}
