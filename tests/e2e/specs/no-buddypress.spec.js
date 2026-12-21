// Buddy Extras without BuddyPress: it does no harm. The pages of the site load,
// every module that needs BuddyPress stays off, the settings page says what
// they need, and every page of the settings still opens.

import { test, expect } from '../lib/fixtures.js';
import { cookiesFor, php, setExtrasModules, wp } from '../lib/wp.js';
import { restoreState } from '../lib/state.js';

test.beforeAll(() => {
	setExtrasModules({ wall: true });
	wp('plugin', 'deactivate', 'buddypress');
});

test.afterAll(() => {
	wp('plugin', 'activate', 'buddypress');
	// Activation would send the next admin page to BuddyPress's welcome screen.
	php('delete_transient( "_bp_activation_redirect" ); return true;');
	restoreState();
});

test('modules, front end and settings page', async ({ page, context }) => {
	expect(php('return array( function_exists( "buddypress" ), buddy_extras_is_module_active( "wall" ) );')).toEqual([false, false]);

	for (const url of ['/', '/?s=E2E', '/members/', '/activity/']) {
		const r = await page.goto(url);
		expect([200, 404], url).toContain(r.status());
	}

	await context.addCookies(cookiesFor(1));
	await page.goto('/wp-admin/options-general.php?page=buddy-extras');
	const rows = page.locator('.buddy-extras-admin-feature');
	await expect(rows.filter({ has: page.locator('#buddy-extras-wall') })).toContainText('Needs the BuddyPress plugin');
	await expect(page.locator('#buddy-extras-photos, #buddy-extras-slides'), 'Photos and Slides are no modules of this plugin').toHaveCount(0);
	await expect(rows.filter({ has: page.locator('#buddy-extras-edit_activity') })).toContainText('Needs the BuddyPress plugin');
	await expect(rows.filter({ has: page.locator('#buddy-extras-tabs') })).toContainText('Needs the BuddyPress plugin');
	// Every page opens without BuddyPress (and without PHP errors: the guard).
	// What is on is in the menu, whether it runs or not; the address of what is off opens Features.
	const on = php('$o = array( "general", "tools" ); foreach ( buddy_extras_registered_modules() as $id => $m ) { if ( $m["tab"] && buddy_extras_get_setting( $id ) ) { $o[] = $m["tab"]["id"]; } } return $o;');
	for (const tab of ['wall', 'tabs', 'edit-activity', 'tools']) {
		const r = await page.goto('/wp-admin/options-general.php?page=buddy-extras&tab=' + tab);
		expect(r.status(), tab).toBe(200);
		await expect(page.locator('#buddy-extras-tab-' + (on.includes(tab) ? tab : 'general'))).toHaveAttribute('aria-current', 'page');
	}
});
