// The photos of the plugin that runs Photos (Buddy Media since 2.0.0), for
// tests of what this plugin's features do together with them.
//
// No photo code is in this plugin, so a test with photos asks the site first
// and skips itself, saying so, where nobody runs Photos:
//
//   test.skip(!photosRun(), NO_PHOTOS);

import fs from 'node:fs';
import { PHOTO, php } from './wp.js';

/** Why a test with photos is skipped. */
export const NO_PHOTOS = 'no plugin runs Photos on this site: Buddy Media is not active';

/** Whether another plugin runs Photos on the site now. The site is asked, never a version. */
export const photosRun = () => php('return buddy_extras_photos_run_elsewhere() && function_exists( "buddy_media_add_photo" );');

/** The button of the uploader: "Add Photos", or "Add Media" where members can add videos or files too. */
export const PHOTO_BUTTON = /\bAdd (photos|media)\b/i;

/** The fixture photo under another name, for setInputFiles(). */
export const photoFile = (name) => ({ name, mimeType: 'image/jpeg', buffer: fs.readFileSync(PHOTO) });

/**
 * Puts photos with a post or reply that is there, as the plugin that runs
 * Photos stores them. The files belong to the member and go when the test
 * deletes that member.
 *
 * @param {number} activity Post or reply.
 * @param {number} user     Its author.
 * @param {number} count    How many.
 * @param {string} name     Start of the file names.
 * @returns {number[]} The attachments.
 */
export function addPhotos(activity, user, count = 1, name = 'e2e-photo') {
	return php(
		`require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		list( $activity, $user, $count, $name, $photo ) = $args;
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$tmp = wp_tempnam( 'e2e-photo.jpg' );
			copy( $photo, $tmp );
			$att = media_handle_sideload( array( 'name' => $name . '-' . $activity . '-' . $i . '.jpg', 'tmp_name' => $tmp ), 0, null, array( 'post_author' => $user ) );
			if ( is_wp_error( $att ) ) { throw new Exception( $att->get_error_message() ); }
			if ( ! buddy_media_add_photo( array( 'attachment_id' => $att, 'user_id' => $user, 'activity_id' => $activity, 'position' => $i ) ) ) { throw new Exception( 'The photo was not added.' ); }
			$ids[] = (int) $att;
		}
		return $ids;`,
		[activity, user, count, name, PHOTO]
	);
}

/** The file names of the photos a post holds, in their order. */
export const photosOf = (activity) => php(
	'global $wpdb; return array_map( function ( $id ) { return basename( (string) get_attached_file( (int) $id ) ); }, $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$wpdb->prefix}bc_extras_photos WHERE activity_id = %d ORDER BY position, id", $args ) ) );',
	activity
);
