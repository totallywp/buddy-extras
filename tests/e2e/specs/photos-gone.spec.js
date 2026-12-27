// A site of 2.0.0 whose photos no plugin shows: MediaKit, which has Photos
// since then, is deactivated for this spec and activated again after it (or
// was never there). The photos stay in the database and the media library:
//
// - the Dashboard and the Plugins screen say so, with a button that activates
//   MediaKit when it is installed; Features says where Photos went;
// - a post with photos shows one line, and no page a picture or its address:
//   not to a visitor, another member or the author;
// - the profile has no Photos tab, and the old address of it is no PHP error;
// - a private photo's attachment page and REST entry are refused to a visitor.
//
// What PHP does is in tests/integration/test-photos-gone.php and
// test-photos-library*.php. SHOTS=<folder> saves the picture of the notice for
// the user guide.

import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { PHOTO, SITE_URL, cookiesFor, createMembers, deleteUsers, php, uniq, wp } from '../lib/wp.js';
import { photosRun } from '../lib/photos.js';
import { restoreState } from '../lib/state.js';

const PLUGIN = 'mediakit-for-buddypress';
const LINE = 'Photos in this post are not shown at the moment.';
const tag = uniq('pg');

let A; // Posts the photos.
let B; // Another member.
let running = false; // Whether MediaKit ran Photos when the spec started.
let installed = false;
let slug; // The Photos tab's, as it was.
let seeded;

test.beforeAll(() => {
	running = photosRun();
	installed = php('return file_exists( WP_PLUGIN_DIR . "/" . $args . "/" . $args . ".php" );', PLUGIN);
	test.skip(!running && php('return communitykit_photos_run_elsewhere();'), 'another plugin than MediaKit runs Photos here');
	test.skip(!php('global $wpdb; return (bool) $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->prefix . "mediakit_bp_photos" ) );'), 'this site never had photos: there is no table for them');
	slug = php('return communitykit_photos_tab_slug();');
	[A, B] = createMembers(2, 'e2epg');

	// Rows as the plugin that runs Photos stores them: a post with two
	// photos, and one photo in an album nobody else may see.
	seeded = php(
		`global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		list( $user, $tag, $photo ) = $args;
		$now  = current_time( 'mysql', true );
		$post = (int) bp_activity_post_update( array( 'user_id' => $user, 'content' => 'Two photos ' . $tag ) );
		$wpdb->insert( $wpdb->prefix . 'mediakit_bp_albums', array( 'user_id' => $user, 'title' => 'Private ' . $tag, 'description' => '', 'privacy' => 'onlyme', 'date_created' => $now, 'date_updated' => $now ) );
		$album = (int) $wpdb->insert_id;
		$out   = array( 'post' => $post, 'album' => $album, 'rows' => array(), 'files' => array() );
		foreach ( array( $post, $post, 0 ) as $i => $activity ) {
			$tmp = wp_tempnam( 'e2e-gone.jpg' );
			copy( $photo, $tmp );
			$file = media_handle_sideload( array( 'name' => 'e2e-gone-' . $tag . '-' . $i . '.jpg', 'tmp_name' => $tmp ), 0, null, array( 'post_author' => $user ) );
			if ( is_wp_error( $file ) ) { throw new Exception( $file->get_error_message() ); }
			$out['files'][] = (int) $file;
			$wpdb->insert( $wpdb->prefix . 'mediakit_bp_photos', array( 'attachment_id' => $file, 'user_id' => $user, 'activity_id' => $activity, 'album_id' => $activity ? 0 : $album, 'position' => $i, 'date_created' => $now ) );
			if ( ! $wpdb->insert_id ) { throw new Exception( $wpdb->last_error ); }
			$out['rows'][] = (int) $wpdb->insert_id;
		}
		return $out;`,
		[A.id, tag, PHOTO]
	);

	if (running) {
		wp('plugin', 'deactivate', PLUGIN);
	}
	expect(php('return communitykit_photos_run_elsewhere();'), 'nobody runs Photos now').toBe(false);
});

// Runs whether the tests passed or not. (A run that is killed: the next run's
// setup, or the teardown, puts the active plugins back, and MediaKit takes
// Photos up again at the first visit to wp-admin.)
test.afterAll(async () => {
	if (running) {
		wp('plugin', 'activate', PLUGIN);
	}
	restoreState();
	if (running) {
		// MediaKit finishes taking over in wp-admin or cron.
		await fetch(SITE_URL + '/wp-cron.php');
		expect(php('return mediakit_bp_runs_photos();'), 'MediaKit runs Photos again').toBe(true);
	}
	if (seeded) {
		php(
			`global $wpdb;
			bp_activity_delete( array( 'id' => $args['post'] ) );
			foreach ( $args['files'] as $file ) { wp_delete_attachment( $file, true ); }
			foreach ( $args['rows'] as $row ) { $wpdb->delete( $wpdb->prefix . 'mediakit_bp_photos', array( 'id' => $row ) ); }
			$wpdb->delete( $wpdb->prefix . 'mediakit_bp_albums', array( 'id' => $args['album'] ) );
			return true;`,
			seeded
		);
	}
	deleteUsers([A && A.id, B && B.id]);
});

/** Fails when a page holds the address of one of the photos, in any size. */
async function expectNoPhoto(page, where) {
	expect(await page.content(), where + ': no address of a photo').not.toContain('e2e-gone-' + tag);
}

test('the Dashboard and the Plugins screen say the photos are safe but not shown, with a button', async ({ context, page, as }) => {
	await context.addCookies(cookiesFor(1));
	const notice = page.locator('.communitykit-photos-moved');
	for (const screen of ['index.php', 'plugins.php']) {
		await page.goto('/wp-admin/' + screen);
		await expect(notice, screen).toHaveCount(1);
		await expect(notice, screen).toContainText('Your photos are safe, but not shown. Install MediaKit to show them.');
		const button = notice.getByRole('link', { name: 'Activate MediaKit' });
		await expect(button, screen).toHaveCount(installed ? 1 : 0);
		if (installed) {
			await expect(button, screen).toHaveAttribute('href', /plugins\.php\?action=activate&plugin=mediakit-for-buddypress%2Fmediakit-for-buddypress\.php&_wpnonce=/);
		}
	}
	if (process.env.SHOTS) {
		await page.setViewportSize({ width: 1280, height: 800 });
		await page.screenshot({ path: path.join(process.env.SHOTS, 'photos-not-shown-notice.png'), clip: { x: 0, y: 0, width: 1280, height: 420 } });
	}

	// It goes from these screens for who dismisses it, and stays on the settings page.
	await notice.getByRole('link', { name: 'Dismiss this notice' }).click();
	await expect(page).toHaveURL(/\/plugins\.php/);
	await expect(notice).toHaveCount(0);
	await page.goto('/wp-admin/options-general.php?page=communitykit');
	await expect(notice).toHaveCount(1);
	await expect(notice.getByRole('link', { name: 'Dismiss this notice' })).toHaveCount(0);
	php('return delete_user_meta( 1, "communitykit_photos_moved_dismissed" );');

	// Only for who can do something about it.
	const other = await as(B);
	await other.goto('/wp-admin/profile.php');
	await expect(other.locator('.communitykit-photos-moved')).toHaveCount(0);
});

test('Features says that Photos is the plugin MediaKit now', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	await page.goto('/wp-admin/options-general.php?page=communitykit');
	const row = page.locator('#communitykit-photos-elsewhere');
	await expect(row).toContainText('Photos is now a plugin of its own, MediaKit.');
	await expect(row.locator('a, input')).toHaveCount(0);
});

for (const who of ['a visitor', 'another member', 'the author']) {
	test(`a post with photos shows one line and no picture: ${who}`, async ({ as }) => {
		const page = await as({ 'a visitor': null, 'another member': B, 'the author': A }[who]);
		const item = page.locator('#activity-' + seeded.post);
		for (const url of [php('return wp_make_link_relative( bp_activity_get_permalink( (int) $args ) );', seeded.post), '/activity/', A.url + '/activity/']) {
			await page.goto(url);
			await expect(item, url).toContainText('Two photos ' + tag);
			await expect(item.locator('.communitykit-photos-not-shown'), url).toHaveText(LINE);
			await expect(item.locator('.activity-content img, .activity-content a[href*="/uploads/"]'), url).toHaveCount(0);
			await expectNoPhoto(page, url);
		}
		const feed = await page.request.get('/activity/feed/');
		expect(await feed.text(), 'the feed').not.toContain('e2e-gone-' + tag);
	});
}

test('no Photos tab on the profile, and its old address is a 404', async ({ as }) => {
	for (const user of [null, A]) {
		const page = await as(user);
		await page.goto(A.url + '/');
		await expect(page.locator(`#item-nav a[href$="/${slug}/"], #object-nav a[href$="/${slug}/"]`)).toHaveCount(0);
		// The fixtures fail the test on a PHP error, in the page or the log.
		const res = await page.goto(`${A.url}/${slug}/`);
		expect(res.status(), 'the old address').toBe(404);
		await expectNoPhoto(page, 'the old address');
	}
});

test('a private photo: its page and its REST entry are refused', async ({ as }) => {
	const photo = seeded.files[2];
	for (const user of [null, B]) {
		const page = await as(user);
		// Not followed: a redirect to the file would give its address away.
		const own = await page.request.get('/?attachment_id=' + photo, { maxRedirects: 0 });
		expect(own.headers().location || '', 'no redirect to the file').not.toContain('e2e-gone-');
		expect(await own.text()).not.toContain('e2e-gone-' + tag);
		expect(own.status()).toBe(404);

		const rest = await page.request.get('/?rest_route=/wp/v2/media/' + photo);
		expect([401, 403, 404]).toContain(rest.status());
		expect(await rest.text()).not.toContain('e2e-gone-' + tag);
		const list = await page.request.get('/?rest_route=/wp/v2/media&per_page=100');
		expect(await list.text()).not.toContain('e2e-gone-' + tag);
	}
});
