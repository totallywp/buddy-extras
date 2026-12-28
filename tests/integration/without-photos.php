<?php
/**
 * For tests of what this plugin does while no plugin runs Photos
 * (includes/photo-safety/), and of photos in the database without any code
 * that makes them.
 *
 * A test sets $bxp_test to its own __FILE__ first (WP-CLI evaluates the script,
 * so nothing here could find out). Requiring this file runs the test again in a process without MediaKit,
 * when that runs on the site, and ends the first one with its result. Nothing
 * is stored for it, so a visitor who opens the site meanwhile finds it as it
 * was.
 *
 * The photos and albums are rows put straight into the tables, which MediaKit
 * (or CommunityKit until 1.6.0) made. Nothing cleans them up by itself:
 * bxp_clean() deletes exactly the rows the test added.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Helpers of test scripts run by wp eval-file, not plugin code.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Rows of the test, in tables no code of this plugin writes.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

if ( empty( $bxp_test ) ) {
	WP_CLI::error( 'Set $bxp_test to __FILE__ first.' );
}

if ( communitykit_photos_run_elsewhere() ) {
	if ( getenv( 'BX_WITHOUT_PHOTOS' ) ) {
		WP_CLI::error( 'Another plugin than MediaKit runs Photos on this site: switch it off for this test.' );
	}
	putenv( 'BX_WITHOUT_PHOTOS=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- For the process started here.
	$bxp_child = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( $bxp_test ) . ' --skip-plugins=mediakit-for-buddypress',
		array(
			'launch'     => true,
			'exit_error' => false,
			'return'     => 'all',
		)
	);
	putenv( 'BX_WITHOUT_PHOTOS' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- As above.
	wp_cache_flush();
	echo $bxp_child->stdout; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	if ( $bxp_child->stderr ) {
		fwrite( STDERR, $bxp_child->stderr ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	}
	exit( (int) $bxp_child->return_code );
}

if ( ! communitykit_photos_library_has_table() ) {
	WP_CLI::error( 'This site has no photos table. Activate MediaKit once: it makes it.' );
}

$GLOBALS['bxp_rows'] = array(
	'mediakit_bp_photos' => array(),
	'mediakit_bp_albums' => array(),
);

/**
 * Adds a photo row.
 *
 * @param array<string, int|null> $row Columns: attachment_id, user_id, activity_id, album_id, group_id, post_id.
 * @return int Row id.
 */
function bxp_add_photo( $row ) {
	global $wpdb;
	$wpdb->insert( $wpdb->prefix . 'mediakit_bp_photos', $row + array( 'date_created' => current_time( 'mysql', true ) ) );
	$id = (int) $wpdb->insert_id;
	if ( $id <= 0 ) {
		WP_CLI::error( 'The photo row was not added: ' . $wpdb->last_error );
	}
	$GLOBALS['bxp_rows']['mediakit_bp_photos'][] = $id;

	return $id;
}

/**
 * Adds an album row.
 *
 * @param array<string, int|string|null> $row Columns: user_id, title, privacy, group_id.
 * @return int Row id.
 */
function bxp_add_album( $row ) {
	global $wpdb;
	$now = current_time( 'mysql', true );
	$wpdb->insert(
		$wpdb->prefix . 'mediakit_bp_albums',
		$row + array(
			'description'  => '',
			'date_created' => $now,
			'date_updated' => $now,
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( $id <= 0 ) {
		WP_CLI::error( 'The album row was not added: ' . $wpdb->last_error );
	}
	$GLOBALS['bxp_rows']['mediakit_bp_albums'][] = $id;

	return $id;
}

/**
 * Deletes rows the test added: one photo row, or all of them.
 *
 * @param int $photo_id Photo row; 0 for every photo and album row.
 */
function bxp_clean( $photo_id = 0 ) {
	global $wpdb;
	foreach ( $GLOBALS['bxp_rows'] as $table => $ids ) {
		foreach ( $ids as $key => $id ) {
			if ( $id > 0 && ( 0 === $photo_id || ( 'mediakit_bp_photos' === $table && $id === $photo_id ) ) ) {
				$wpdb->delete( $wpdb->prefix . $table, array( 'id' => $id ) );
				unset( $GLOBALS['bxp_rows'][ $table ][ $key ] );
			}
		}
	}
}
