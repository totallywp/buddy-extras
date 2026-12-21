// Slides, which are part of the Buddy Classic theme since 2.0.0:
//
// - with a theme that has them (the site's own, or skipped), the homepage shows
//   the site's slides while this plugin is active, and wp-admin says nothing;
// - with another theme, a page with the shortcode shows nothing in its
//   place, and the Dashboard, the Plugins screen and the settings page say where
//   the slides went, until the notice is dismissed.
//
// What PHP does is in tests/integration/test-slides-gone.php. SHOTS=<folder>
// saves the picture of the notice for the user guide.

import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { PHOTO, cookiesFor, php, uniq } from '../lib/wp.js';
import { createSlide, deletePosts, deleteSlide } from '../lib/data.js';
import { activateTheme, restoreState } from '../lib/state.js';

const THEME = process.env.OTHER_THEME || 'twentytwentyfour';
const DISMISSED = 'buddy_extras_slides_moved_dismissed';
const tag = uniq('sg');

let slide;
let shortcodes;
let dismissed; // What the administrator had chosen.

test.beforeAll(() => {
	slide = createSlide(tag, PHOTO);
	shortcodes = php(
		'$id = wp_insert_post( array( "post_type" => "page", "post_status" => "publish", "post_title" => "E2E slides " . $args, "post_content" => "Before.\\n\\n[buddy_extras_slides]\\n\\nAfter " . $args . "." ) ); return array( "id" => $id, "url" => wp_make_link_relative( get_permalink( $id ) ) );',
		tag
	);
	dismissed = php('$was = get_user_meta( 1, $args, true ); delete_user_meta( 1, $args ); return $was;', DISMISSED);
});

test.afterAll(() => {
	restoreState();
	if (slide) {
		deleteSlide(slide);
	}
	if (shortcodes) {
		deletePosts([shortcodes.id]);
	}
	php('if ( $args[1] ) { update_user_meta( 1, $args[0], $args[1] ); } else { delete_user_meta( 1, $args[0] ); } return true;', [DISMISSED, dismissed || '']);
});

const notice = (page) => page.locator('.buddy-extras-slides-moved');

test('a theme with Slides shows them on the homepage', async ({ page, context }) => {
	test.skip(!php('return function_exists( "buddy_classic_slides_owner" ) && buddy_classic_slides_enabled();'), 'the active theme has no slideshow, or it is off');
	expect(php('return buddy_classic_slides_owner();')).toBe('theme');

	await page.goto('/');
	const slider = page.locator('.slides-container #fwslider');
	await expect(slider).toBeVisible();
	const titles = php('return array_map( function ( $p ) { return html_entity_decode( get_the_title( $p ), ENT_QUOTES ); }, get_posts( array( "post_type" => "buddy_classic_slides", "numberposts" => 50 ) ) );');
	expect(titles).toContain('E2E slide ' + tag);
	for (const title of titles) {
		await expect(slider, title).toContainText(title);
	}
	await expect(page.locator('script[src*="/plugins/buddy-extras/"][src*="slide"], link[href*="/plugins/buddy-extras/"][href*="slide"]')).toHaveCount(0);

	await context.addCookies(cookiesFor(1));
	await page.goto('/wp-admin/');
	await expect(page.locator('#menu-posts-buddy_classic_slides')).toHaveCount(1);
	await expect(notice(page)).toHaveCount(0);
});

test('with another theme: empty shortcodes, and a notice until it is dismissed', async ({ page, context }) => {
	test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
	activateTheme(THEME);
	expect(php('return array( get_stylesheet(), post_type_exists( "buddy_classic_slides" ) );')).toEqual([THEME, false]);

	await page.goto(shortcodes.url);
	await expect(page.locator('body')).toContainText('After ' + tag);
	await expect(page.locator('body')).not.toContainText('_extras_slides');
	await expect(page.locator('#fwslider')).toHaveCount(0);

	await context.addCookies(cookiesFor(1));
	await page.goto('/wp-admin/edit.php');
	await expect(notice(page)).toHaveCount(0);
	for (const url of ['/wp-admin/index.php', '/wp-admin/options-general.php?page=buddy-extras', '/wp-admin/plugins.php']) {
		await page.goto(url);
		await expect(notice(page), url).toBeVisible();
		await expect(notice(page)).toContainText('Slides are no longer part of Buddy Extras. Your slides are kept. The Buddy Classic theme, version 1.4.0 or newer, shows them.');
	}
	if (process.env.SHOTS) {
		await notice(page).screenshot({ path: path.join(process.env.SHOTS, 'slides-notice.png') });
	}
	await page.goto('/wp-admin/options-general.php?page=buddy-extras');
	await expect(page.locator('#buddy-extras-slides-moved')).toContainText('The slideshow is now part of the Buddy Classic theme.');

	await notice(page).getByRole('link', { name: 'Dismiss this notice' }).click();
	await expect(page).toHaveURL(/page=buddy-extras/);
	await expect(notice(page)).toHaveCount(0);
	await page.goto('/wp-admin/index.php');
	await expect(notice(page)).toHaveCount(0);
	// The slides are where they were.
	expect(php('return get_post_status( (int) $args );', slide.id)).toBe('publish');
});
