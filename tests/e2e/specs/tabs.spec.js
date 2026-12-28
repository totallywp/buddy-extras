// Profile & Group Tabs (the module, 1.2.0) with a theme that does not
// integrate the plugin (OTHER_THEME, bp-legacy's templates): an admin moves
// tabs on Settings > CommunityKit > Profile & Group Tabs by keyboard
// (the up and down buttons) and by dragging, picks the tab a profile and a
// group open on, and saves; members then see the profile tabs, a sub-tab,
// the group tabs and the Toolbar's account menu in that order, and land on
// the chosen tabs. Reset brings back the order of the plugins.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules } from '../lib/wp.js';
import { createGroup } from '../lib/data.js';
import { activateTheme, restoreState } from '../lib/state.js';

const THEME = process.env.OTHER_THEME || 'twentytwentyfour';
const URL = '/wp-admin/options-general.php?page=communitykit&tab=tabs';

let A;
let B;
let group;

test.beforeAll(() => {
	test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
	test.skip(!php('return bp_is_active( "groups" ) && bp_is_active( "friends" );'), 'Groups or Friends is not active');
	[A, B] = createMembers(2, 'e2etb');
	setExtrasModules({ tabs: true });
	group = createGroup(A.id, 'e2etb');
	activateTheme(THEME);
	php('delete_option( "communitykit_tabs" ); return true;');
});

test.afterAll(() => {
	php('delete_option( "communitykit_tabs" ); return true;');
	if (group) {
		php('groups_delete_group( (int) $args ); return true;', group.id);
	}
	restoreState();
	deleteUsers([A && A.id, B && B.id]);
});

test.afterEach(() => {
	php('delete_option( "communitykit_tabs" ); return true;');
});

const saved = () => php('return get_option( "communitykit_tabs", array() );');
const keys = (list) => list.locator(':scope > li').evaluateAll((items) => items.map((li) => li.getAttribute('data-key')));
const ids = (locator) => locator.evaluateAll((items) => items.map((li) => li.id));

/**
 * Presses a list item's Move button (by keyboard) n times.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} label     Tab label.
 * @param {string} direction up or down.
 * @param {number} times     How often.
 */
async function move(page, label, direction, times) {
	const button = page.getByRole('button', { name: `Move ${label} ${direction}`, exact: true });
	await button.focus();
	for (let i = 0; i < times; i++) {
		await page.keyboard.press('Enter');
	}
	// The focus stays on the moved button; at the top (bottom) that button
	// is disabled, so it moves to the other one.
	if (await button.isDisabled()) {
		await expect(page.getByRole('button', { name: `Move ${label} ${direction === 'up' ? 'down' : 'up'}`, exact: true })).toBeFocused();
	} else {
		await expect(button).toBeFocused();
	}
}

test('reordering by keyboard, the default tabs and the Toolbar follow', { tag: '@phone' }, async ({ as }) => {
	const admin = await as(1);
	await admin.goto(URL);
	const profile = admin.locator('#communitykit-tabs-profile');
	await expect(profile).toBeVisible();
	const before = await keys(profile);
	expect(before.slice(0, 2)).toEqual(['activity', 'xprofile']);

	// Friends to the top.
	const steps = before.indexOf('friends');
	await move(admin, 'Friends', 'up', steps);
	await expect(admin.locator('#communitykit-tabs-live')).toContainText('Friends');
	await expect.poll(async () => (await keys(profile))[0]).toBe('friends');
	await expect(admin.getByRole('button', { name: 'Move Friends up', exact: true })).toBeDisabled();

	// A sub-tab: Requests before Friendships.
	const subs = admin.locator('details.communitykit-tabs-subs', { has: admin.locator('#communitykit-tabs-profile-friends') });
	await subs.locator('summary').click();
	await move(admin, 'Requests', 'up', 1);
	await expect.poll(() => keys(admin.locator('#communitykit-tabs-profile-friends'))).toEqual(['requests', 'my-friends']);

	// Groups: Members first.
	const groups = admin.locator('#communitykit-tabs-groups');
	await move(admin, 'Members', 'up', (await keys(groups)).indexOf('members'));
	await expect.poll(async () => (await keys(groups))[0]).toBe('members');

	await admin.locator('#communitykit-tabs-profile-default').selectOption('friends');
	await admin.locator('#communitykit-tabs-groups-default').selectOption('members');
	await admin.getByRole('button', { name: 'Save Changes' }).click();
	await expect(admin.locator('#setting-error-settings_updated, .notice-success, .updated').first()).toBeVisible();
	await expect.poll(async () => (await keys(admin.locator('#communitykit-tabs-profile')))[0]).toBe('friends');

	const option = saved();
	expect(option.profile.order[0]).toBe('friends');
	expect(option.profile.subnavs.friends.slice(0, 2)).toEqual(['requests', 'my-friends']);
	expect(option.profile.default).toBe('friends');
	expect(option.groups.order[0]).toBe('members');
	expect(option.groups.default).toBe('members');

	// A member's profile, seen by another member: Friends first, open.
	const page = await as(A);
	await page.goto(B.url + '/');
	const nav = page.locator('#object-nav li[id$="-personal-li"]');
	expect((await ids(nav))[0]).toBe('friends-personal-li');
	await expect(page.locator('#friends-personal-li').first()).toHaveClass(/current|selected/);
	await expect(page).toHaveURL(new RegExp(B.slug + '/?$'));

	// Own profile: the sub-tabs of Friends in the new order.
	await page.goto(A.url + '/friends/');
	expect((await ids(page.locator('#subnav li[id$="-personal-li"]'))).slice(0, 2)).toEqual(['requests-personal-li', 'friends-my-friends-personal-li']);

	// The group opens on Members, listed first.
	await page.goto(group.url);
	const groupNav = page.locator('#object-nav li[id$="-groups-li"]');
	expect((await ids(groupNav))[0]).toBe('members-groups-li');
	await expect(page.locator('#members-groups-li').first()).toHaveClass(/current|selected/);

	// The Toolbar's account menu, in wp-admin: Friends first.
	await page.goto('/wp-admin/profile.php');
	const bar = page.locator('#wp-admin-bar-my-account-buddypress > li');
	expect((await ids(bar))[0]).toBe('wp-admin-bar-my-account-friends');
});

test('the Toolbar switch says On or Off, as the other switches do', async ({ as }) => {
	const admin = await as(1);
	await admin.goto(URL);
	// Its hidden input (sent when the box is unticked) comes before the box.
	const toolbar = admin.locator('label.communitykit-admin-switch[for="communitykit-tabs-toolbar"]');
	const box = admin.locator('#communitykit-tabs-toolbar');
	await expect(box).toBeChecked();
	await expect(toolbar.locator('.communitykit-admin-switch-on')).toBeVisible();
	await expect(toolbar.locator('.communitykit-admin-switch-off')).toBeHidden();
	await box.uncheck();
	await expect(toolbar.locator('.communitykit-admin-switch-off')).toBeVisible();
	await expect(toolbar.locator('.communitykit-admin-switch-on')).toBeHidden();
});

test('reordering by dragging, and reset', async ({ as }) => {
	const admin = await as(1);
	// The mouse can only drag between rows that are on screen and not under
	// the sticky Save bar. With every feature module's tab the settings page
	// has three rows of tabs above the list, which pushed Messages under that
	// bar at 900 px: the drag then selected text and the test failed every
	// time. A taller window keeps both rows in view, whatever the tab count.
	await admin.setViewportSize({ width: 1440, height: 1600 });
	await admin.goto(URL);
	const profile = admin.locator('#communitykit-tabs-profile');
	const before = await keys(profile);
	expect(before.indexOf('messages')).toBeGreaterThan(0);

	// Drag Messages' handle above Activity's row.
	const handle = profile.locator(':scope > li[data-key="messages"] > .communitykit-tabs-row .communitykit-tabs-handle');
	const target = profile.locator(':scope > li[data-key="activity"] > .communitykit-tabs-row');
	await expect(handle).toBeInViewport({ ratio: 1 });
	await expect(target).toBeInViewport({ ratio: 1 });
	const from = await handle.boundingBox();
	const to = await target.boundingBox();
	await admin.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
	await admin.mouse.down();
	await admin.mouse.move(from.x + from.width / 2, from.y - 10, { steps: 5 });
	await admin.mouse.move(to.x + 20, to.y + 2, { steps: 15 });
	await admin.mouse.up();
	await expect.poll(async () => (await keys(profile))[0]).toBe('messages');

	await admin.getByRole('button', { name: 'Save Changes' }).click();
	await expect(admin.locator('#setting-error-settings_updated, .notice-success, .updated').first()).toBeVisible();
	expect(saved().profile.order[0]).toBe('messages');

	const page = await as(A);
	await page.goto(A.url + '/');
	expect((await ids(page.locator('#object-nav li[id$="-personal-li"]')))[0]).toBe('messages-personal-li');

	// Reset: the natural order again.
	await admin.goto(URL);
	await admin.locator('#communitykit-tabs-reset').click();
	await expect(admin.locator('#setting-error-settings_updated, .notice-success, .updated').first()).toBeVisible();
	await expect.poll(() => keys(admin.locator('#communitykit-tabs-profile'))).toEqual(before);
	await page.goto(A.url + '/');
	expect((await ids(page.locator('#object-nav li[id$="-personal-li"]')))[0]).toBe('activity-personal-li');
});
