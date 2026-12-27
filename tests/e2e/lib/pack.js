// What differs between BuddyPress's two template packs, for the tests: the
// suite runs with the pack the site uses (global setup says which).
//
// - Legacy prints the activity stream and the whole post form with the page.
// - Nouveau (BuddyPress's default) loads the stream in an AJAX request after
//   the page, inside ul.activity-list, and builds the post form in the
//   browser: its options, the tools among them, are only there once
//   the form has been opened.
//
// Not part of the theme's tests/e2e/lib (the theme always uses Legacy).

import { php } from './wp.js';

let pack = '';

/** The template pack in use: 'legacy' or 'nouveau'. */
export function templatePack() {
	if (!pack) {
		pack = String(php('return function_exists( "bp_get_theme_package_id" ) ? bp_get_theme_package_id() : "";'));
	}
	return pack;
}

/** Whether the site uses the Nouveau template pack. */
export const isNouveau = () => templatePack() === 'nouveau';

/**
 * Whether the suite runs with Buddy Classic as its theme (OTHER_THEME): it
 * places the tools and shapes the phone pages itself, so a test of what the
 * plugin does for other themes leaves itself out.
 */
export const themeIsBuddyClassic = () => 'buddy-classic' === php('return get_template();');
export const NOT_BUDDY_CLASSIC = 'Buddy Classic does this itself';

/**
 * The entries of the activity stream, in either pack.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} [within] Selector of an element around the stream.
 */
export const streamItems = (page, within = '') => page.locator((within ? within + ' ' : '') + '#activity-stream li.activity-item');

/**
 * Opens the post form, so that its options (the tools) are on
 * the page in Nouveau too. Does nothing on a page without the form.
 *
 * @param {import('@playwright/test').Page} page
 */
export async function openPostForm(page) {
	const field = page.locator('#whats-new');
	if (await field.count()) {
		await field.first().click();
	}
}
