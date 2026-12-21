<?php
/**
 * Prints what is on the site, to see what a test leaves behind: run it before
 * and after a test and compare the two with diff (AGENTS.md). For instance:
 * `wp eval-file tests/integration/site-state.php > before.txt`.
 *
 * One line per fact, sorted: the rows of every table, every option with a
 * checksum of its value, scheduled events, posts per type and status, terms
 * per taxonomy, the keys of user meta and post meta, and the files in the
 * uploads folder. It only reads. Values are never printed, and the checksums
 * are keyed with the site's own salt, so that a short value cannot be guessed
 * from one.
 *
 * It does not see a row of a table (other than an option) whose content was
 * changed, nor a row that was replaced by another.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Looks at the tables themselves.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

global $wpdb;

/**
 * Whether an option changes by itself, without a test.
 *
 * @param string $name Option.
 * @return bool
 */
function bx_state_ignored_option( $name ) {
	// Caches with an end: WordPress fills and empties them at any request.
	if ( preg_match( '/^_(site_)?transient_/', $name ) ) {
		return true;
	}

	return in_array(
		$name,
		array(
			// The times in it move at every run of an event; the events are listed by hook below.
			'cron',
		),
		true
	);
}

$lines = array();

// Options. The ones left out are not counted as rows either.
$ignored = 0;
foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i', $wpdb->options ) ) as $row ) {
	if ( bx_state_ignored_option( $row->option_name ) ) {
		++$ignored;
		continue;
	}
	$lines[] = 'option ' . $row->option_name . ' ' . substr( hash_hmac( 'sha256', (string) $row->option_value, wp_salt() ), 0, 16 );
}

// A login of somebody adds or removes this one.
$sessions = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s', $wpdb->usermeta, 'session_tokens' ) );

foreach ( $wpdb->get_col( 'SHOW TABLES' ) as $table ) {
	$rows = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	if ( $wpdb->options === $table ) {
		$rows -= $ignored;
	} elseif ( $wpdb->usermeta === $table ) {
		$rows -= $sessions;
	}
	$lines[] = 'table ' . $table . ' ' . $rows;
}

$events = array();
foreach ( (array) _get_cron_array() as $hooks ) {
	foreach ( (array) $hooks as $hook => $entries ) {
		$events[ $hook ] = ( $events[ $hook ] ?? 0 ) + count( (array) $entries );
	}
}
foreach ( $events as $hook => $number ) {
	$lines[] = 'event ' . $hook . ' ' . $number;
}

foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT post_type, post_status, COUNT(*) AS number FROM %i GROUP BY post_type, post_status', $wpdb->posts ) ) as $row ) {
	$lines[] = 'posts ' . $row->post_type . ' ' . $row->post_status . ' ' . $row->number;
}
foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT taxonomy, COUNT(*) AS number FROM %i GROUP BY taxonomy', $wpdb->term_taxonomy ) ) as $row ) {
	$lines[] = 'terms ' . $row->taxonomy . ' ' . $row->number;
}
foreach ( array(
	'usermeta' => $wpdb->usermeta,
	'postmeta' => $wpdb->postmeta,
) as $kind => $table ) {
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT meta_key AS name, COUNT(*) AS number FROM %i GROUP BY meta_key', $table ) ) as $row ) {
		if ( 'session_tokens' !== $row->name ) {
			$lines[] = $kind . ' ' . $row->name . ' ' . $row->number;
		}
	}
}

// Files: per month folder, and per folder of two levels for the others.
$uploads = wp_upload_dir( null, false )['basedir'];
$folders = array();
if ( is_dir( $uploads ) ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $uploads, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		$parts              = explode( '/', ltrim( substr( dirname( $file->getPathname() ), strlen( $uploads ) ), '/' ) );
		$folder             = '/' . implode( '/', array_slice( $parts, 0, 2 ) );
		$folders[ $folder ] = ( $folders[ $folder ] ?? 0 ) + 1;
	}
}
foreach ( $folders as $folder => $number ) {
	$lines[] = 'files ' . $folder . ' ' . $number;
}

sort( $lines, SORT_STRING );
echo implode( "\n", $lines ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text for diff.
