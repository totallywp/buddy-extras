// CommunityKit while a BuddyBoss 3.x or 4.x theme is active (a site
// that installs the plugin before switching themes). BuddyBoss 3.x has its
// own Wall, Photos and Slides, with the same function names; 4.x still has
// the Slides (its Wall and Photos are separate plugins there): the plugin
// must stand down, so the site loads, and its settings page says why.
//
// The old themes are not clean on current PHP, WordPress and BuddyPress, so
// the test first loads the pages with the plugin deactivated and records what
// the theme alone reports; with the plugin active, anything more (a fatal
// "Cannot redeclare", a PHP or JavaScript error from the plugin) fails it.

import { test, expect } from '../lib/fixtures.js';
import { cookiesFor, createMembers, deleteUsers, php, wp } from '../lib/wp.js';
import { activateTheme, restoreState } from '../lib/state.js';

const THEMES = ['buddyboss-4.3.4', 'buddyboss-3.1.3', 'buddyboss-3.0.6'];

let M;

test.beforeAll(() => {
	[M] = createMembers(1, 'e2eb');
});

test.afterAll(() => {
	restoreState();
	deleteUsers([M && M.id]);
});

const escape = (t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

// Loads the front end as a visitor, a member and the administrator, and
// wp-admin as the administrator; checks every page answers 200. The three
// only read the site, so they load their pages at the same time, each in
// its own (watched) context.
async function visit(browser, guard) {
	await Promise.all(
		['visitor', 'member', 'admin'].map(async (who) => {
			const context = await browser.newContext({ baseURL: test.info().project.use.baseURL, viewport: test.info().project.use.viewport });
			await guard.watch(context);
			if (who !== 'visitor') {
				await context.addCookies(cookiesFor(who === 'admin' ? 1 : M.id));
			}
			const page = await context.newPage();
			const urls = ['/', '/activity/', '/members/', M.url + '/'];
			if (who === 'admin') {
				urls.push('/wp-admin/', '/wp-admin/plugins.php', '/wp-admin/themes.php');
			}
			for (const url of urls) {
				const res = await page.goto(url);
				expect(res.status(), `${who} ${url}`).toBe(200);
			}
			await context.close();
		})
	);
}

for (const theme of THEMES) {
	// Two theme switches, about 30 s each: release tier only (@slow).
	test(`${theme}: the site loads and the plugin stands down`, { tag: '@slow' }, async ({ page, context, guard, browser }) => {
		test.skip(!php('return wp_get_theme( $args )->exists();', theme), theme + ' is not installed');

		// PHP warnings and notices from the old theme's own files, on any
		// page (the visits below don't reach every page the test opens, such
		// as the settings page). Never a fatal error: "Cannot redeclare" from
		// a clash with this plugin names the theme's file too.
		guard.allow(new RegExp('^(?!.*Fatal).*/themes/' + escape(theme) + '/'));

		// WordPress saves theme mods for the theme on activation: remove them afterwards if they were not there.
		const hadMods = php('return false !== get_option( "theme_mods_" . $args );', theme);

		try {
			activateTheme(theme);

			// What the old theme reports on its own.
			wp('plugin', 'deactivate', 'communitykit-for-buddypress');
			await visit(browser, guard);
			const baseline = guard.problems();
			guard.reset();
			for (const p of baseline) {
				guard.allow(new RegExp('^' + escape(p) + '$'));
			}
			wp('plugin', 'activate', 'communitykit-for-buddypress');

			const env = php('return array( "theme" => get_template(), "standing_down" => communitykit_buddyboss_theme_active(), "wall" => communitykit_is_module_active( "wall" ) );');
			expect(env).toEqual({ theme, standing_down: true, wall: false });
			await visit(browser, guard);

			// The settings page says why the features are off.
			await context.addCookies(cookiesFor(1));
			await page.goto('/wp-admin/options-general.php?page=communitykit');
			await expect(page.locator('.wrap h1')).toHaveText('CommunityKit');
			await expect(page.locator('.communitykit-admin-feature').first()).toContainText('a theme other than BuddyBoss 3.x or 4.x');
		} finally {
			wp('plugin', 'activate', 'communitykit-for-buddypress');
			restoreState();
			if (!hadMods) {
				php('delete_option( "theme_mods_" . $args ); return true;', theme);
			}
		}
	});
}
