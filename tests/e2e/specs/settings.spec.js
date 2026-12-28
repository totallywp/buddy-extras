// The settings page (Settings > CommunityKit), a menu beside a page: the menu
// holds what is switched on and has a page, as links with aria-current; each
// page has its own form, and saving one keeps the settings of the others;
// each module is switched off and on again through Features, and the front
// end follows; the address of a module that is off opens Features at its
// row; what became of Photos is said there, and settings that
// nobody here registered stay as they are. Only administrators may open it.

import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, cookiesFor, createMembers, deleteUsers, getOption, php, setExtrasModules, setOptions, wp } from '../lib/wp.js';
import { makeFriends, postUpdate } from '../lib/data.js';
import { restoreState } from '../lib/state.js';
import { photosRun } from '../lib/photos.js';
import { proRuns } from '../lib/pro.js';

const URL = '/wp-admin/options-general.php?page=communitykit';
const TOOLS_URL = URL + '&tab=tools';

let A;
let B;

test.beforeAll(() => {
	[A, B] = createMembers(2, 'e2es');
	makeFriends(A.id, B.id);
	setExtrasModules({ wall: true });
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id, B && B.id]);
});

const settings = () => php('return communitykit_get_settings();');

// What each module shows on the front end, seen by A.
const SHOWS = {
	wall: { url: () => B.url + '/', check: (page) => page.locator('body.wall-active') },
};

async function save(page, module, on) {
	await page.goto(URL);
	const row = page.locator('.communitykit-admin-feature', { has: page.locator('#communitykit-' + module) });
	await page.locator('#communitykit-' + module).setChecked(on);
	// The switch shows its state as text, not only as a colour.
	await expect(row.locator('.communitykit-admin-switch-text:visible')).toHaveText(on ? 'On' : 'Off');
	await page.locator('#submit').click();
	await expect(page.locator('#setting-error-settings_updated, .notice-success, .updated').first()).toBeVisible();
	await expect(page.locator('#communitykit-' + module)).toBeChecked({ checked: on });
}

for (const module of ['wall']) {
	test(`switch ${module} off and on`, async ({ context, page, as }) => {
		await context.addCookies(cookiesFor(1));
		const front = SHOWS[module].admin ? page : await as(A);

		await save(page, module, false);
		expect(settings()[module]).toBe(false);
		await front.goto(SHOWS[module].url());
		await expect(SHOWS[module].check(front)).toHaveCount(0);

		await save(page, module, true);
		expect(settings()[module]).toBe(true);
		await front.goto(SHOWS[module].url());
		await expect(SHOWS[module].check(front)).toHaveCount(1);
	});
}

test('the page layout: header, cards, labelled switches', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	await page.goto(URL);
	await expect(page.locator('.wrap h1')).toHaveText('CommunityKit');
	await expect(page.locator('.communitykit-admin-heading .communitykit-admin-badge')).toContainText(php('return COMMUNITYKIT_VERSION;'));
	await expect(page.locator('.wp-header-end')).toHaveCount(1);
	await expect(page.getByRole('checkbox', { name: 'Wall' })).toBeChecked();
	// "Features" is there for screen readers only; the groups start the page.
	await expect(page.getByRole('heading', { level: 2 })).toHaveText(['Features']);
	await expect(page.getByRole('heading', { level: 2 })).toHaveClass('screen-reader-text');
	await expect(page.getByRole('heading', { level: 3 })).toHaveText(['Posting', 'Activity stream', 'Members', 'Safety', 'Site', ...(proRuns() ? [] : ['In CommunityKit Pro']), 'Uninstall']);
	// Clicking the switch's own text toggles it too (it is a label).
	await page.locator('label.communitykit-admin-switch[for="communitykit-wall"]').click();
	await expect(page.locator('#communitykit-wall')).not.toBeChecked();
	// Documentation opens the user guide on totallywp.com; problems go to GitHub. No releases link: WordPress.org updates the plugin.
	const docs = page.getByRole('link', { name: /^Documentation/ });
	await expect(docs).toHaveAttribute('href', 'https://totallywp.com/docs/product/communitykit/');
	await expect(page.getByRole('link', { name: /^Report a problem/ })).toHaveAttribute('href', 'https://wordpress.org/support/plugin/communitykit-for-buddypress/');
	await expect(page.getByRole('link', { name: /^Releases/ })).toHaveCount(0);
});

test('only administrators can open the settings page', async ({ as }) => {
	const page = await as(A);
	const res = await page.goto(URL);
	expect(res.status()).toBe(403);
	await expect(page.locator('body')).toContainText('Sorry, you are not allowed');
});

// Photos is the plugin MediaKit. What is stored and no module here
// registered (CommunityKit Pro while it is off, say) stays as it is.
const OTHER_KEYS = 'return array_diff_key( (array) get_option( "communitykit_settings", array() ), communitykit_default_settings() );';

test('Photos: a sentence in place of a switch, no page, and saving keeps what nobody here registered', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	const stored = php(OTHER_KEYS);
	await page.goto(URL);
	const row = page.locator('#communitykit-photos-elsewhere');
	await expect(row).toContainText('Photos is now a plugin of its own, MediaKit');
	await expect(row.getByRole('link', { name: 'MediaKit' })).toHaveCount(photosRun() ? 1 : 0);
	await expect(page.locator('#communitykit-photos, [name^="communitykit_settings[photos"]')).toHaveCount(0);
	await page.locator('#submit').click();
	await expect(page.locator('#setting-error-settings_updated')).toBeVisible();
	expect(php(OTHER_KEYS)).toEqual(stored);

	// The address of its old settings page opens Features.
	const res = await page.goto(URL + '&tab=photos');
	expect(res.status()).toBe(200);
	await expect(menuOf(page).getByRole('link', { name: 'Features', exact: true })).toHaveAttribute('aria-current', 'page');
	await expect(menuOf(page).getByRole('link', { name: 'Photos', exact: true })).toHaveCount(0);
});

// The menu: one link per page, the current one marked for screen readers,
// each page with its heading. A module that is off has no entry; its address
// opens Features at its switch.
const PAGES = {
	general: 'Features',
	'edit-activity': 'Edit Activity',
	wall: 'Wall',
	tabs: 'Profile & Group Tabs',
	tools: 'Tools',
};
const menuOf = (page) => page.getByRole('navigation', { name: 'CommunityKit settings' });
/** Hidden behind the button on a narrow screen, or not. */
const entries = (page) => menuOf(page).locator('a > span:first-child').allTextContents();

test('the menu has links to what is on, marks the current one, and the address of a module that is off opens Features', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	setExtrasModules({ wall: true, tabs: true, edit_activity: true });
	await page.goto(URL);
	const nav = menuOf(page);
	expect(await entries(page)).toEqual(Object.values(PAGES));
	for (const [tab, label] of Object.entries(PAGES)) {
		await page.goto('general' === tab ? URL : URL + '&tab=' + tab);
		await expect(nav.getByRole('link', { name: label, exact: true })).toHaveAttribute('aria-current', 'page');
		await expect(nav.locator('[aria-current]')).toHaveCount(1);
		await expect(page.locator('.wrap h1')).toHaveText('CommunityKit');
		// The page of a module says after its name where the module is (settings-badges.spec.js).
		await expect(page.getByRole('heading', { level: 2 }).first()).toHaveText(label + (['edit-activity', 'wall', 'tabs'].includes(tab) ? ' Free' : ''));
	}

	// Keyboard: the entries are reached with Tab and followed with Enter.
	await page.goto(URL);
	await nav.getByRole('link', { name: 'Edit Activity', exact: true }).focus();
	await page.keyboard.press('Enter');
	await expect(page).toHaveURL(/tab=edit-activity/);
	// Its page links to its switch.
	await page.getByRole('link', { name: 'Switch off in Features' }).click();
	await expect(page).toHaveURL(/#communitykit-edit_activity$/);
	await expect(page.locator('#communitykit-edit_activity')).toBeChecked();
	await expect(page.locator('#communitykit-edit_activity')).toBeInViewport();

	// A module that is off: no entry, and its address says so at its row. The
	// Wall has no settings: its line does not speak of any.
	setExtrasModules({ wall: false, tabs: false, edit_activity: false });
	for (const [tab, module, what] of [['tabs', 'tabs', 'settings'], ['edit-activity', 'edit_activity', 'settings'], ['wall', 'wall', 'page']]) {
		const response = await page.goto(URL + '&tab=' + tab);
		expect(response.status(), tab).toBe(200);
		expect(await entries(page)).toEqual(['Features', 'Tools']);
		await expect(nav.getByRole('link', { name: 'Features', exact: true })).toHaveAttribute('aria-current', 'page');
		const line = `${PAGES[tab]} is switched off. Switch it on to see its ${what}.`;
		await expect(page.locator('.communitykit-admin-content > .communitykit-admin-note')).toHaveText(line);
		const row = page.locator('.communitykit-admin-feature.is-asked');
		await expect(row).toHaveCount(1);
		await expect(row).toContainText(line);
		await expect(row.locator('#communitykit-' + module)).not.toBeChecked();
		await expect(row.locator('#communitykit-' + module)).toBeInViewport();
		await expect(row.locator('#communitykit-' + module)).toBeFocused();
	}

	// An unknown address: Features, without a word.
	await page.goto(URL + '&tab=nothing-here');
	await expect(nav.getByRole('link', { name: 'Features', exact: true })).toHaveAttribute('aria-current', 'page');
	await expect(page.locator('.communitykit-admin-feature.is-asked, .communitykit-admin-note.is-info')).toHaveCount(0);
	setExtrasModules({ wall: true, tabs: false, edit_activity: false });
});

test('switching a module on from its address: the notice links to its page, which is in the menu; off again keeps its settings', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	setExtrasModules({ mentions: false, pinned_posts: false, bookmarks: false, mentions_limit: 6 });
	const notice = page.locator('#setting-error-settings_updated');
	const unsaved = page.locator('.communitykit-admin-unsaved');

	await page.goto(URL + '&tab=mentions');
	await expect(unsaved).toHaveText('');
	await page.locator('#communitykit-mentions').check();
	await expect(unsaved).toHaveText('1 switch not saved yet.');
	await page.locator('#communitykit-pinned_posts').check();
	await expect(unsaved).toHaveText('2 switches not saved yet.');
	await page.locator('#communitykit-pinned_posts').uncheck();
	await expect(unsaved).toHaveText('1 switch not saved yet.');
	await page.locator('#submit').click();
	await expect(notice).toContainText('Mentions is on. Open its settings.');
	await expect(notice).not.toContainText('Settings saved.');
	await expect(page).not.toHaveURL(/tab=mentions/);
	await expect(page.getByRole('link', { name: 'Settings: Mentions', exact: true })).toBeVisible();
	expect(await entries(page)).toContain('Mentions');
	await notice.getByRole('link', { name: 'Open its settings' }).click();
	await expect(page).toHaveURL(/tab=mentions$/);
	await expect(menuOf(page).getByRole('link', { name: 'Mentions', exact: true })).toHaveAttribute('aria-current', 'page');

	// Its page right after switching on saves its own settings, no one else's.
	const before = settings();
	await page.locator('[name="communitykit_settings[mentions_limit]"]').fill('8');
	await page.locator('#submit').click();
	await expect(page).toHaveURL(/tab=mentions/);
	await expect(notice).toContainText('Settings saved.');
	expect(settings()).toEqual({ ...before, mentions_limit: 8 });

	// Several at once, one of them without a page.
	await page.goto(URL);
	await page.locator('#communitykit-mentions').uncheck();
	await page.locator('#communitykit-pinned_posts').check();
	await page.locator('#communitykit-bookmarks').check();
	await page.locator('#submit').click();
	await expect(notice).toContainText('Pinned Posts and Bookmarks are on. Open the settings of Pinned Posts. Mentions is off.');
	await expect(notice.getByRole('link', { name: 'Pinned Posts' })).toHaveAttribute('href', /tab=pinned-posts$/);
	const shown = await entries(page);
	expect(shown).toContain('Pinned Posts');
	expect(shown).not.toContain('Bookmarks');
	expect(shown).not.toContain('Mentions');
	await expect(page.getByRole('link', { name: 'Settings: Bookmarks' })).toHaveCount(0);
	expect(settings()).toMatchObject({ mentions: false, mentions_limit: 8 });

	// Nothing switched: WordPress's own words.
	await page.locator('#submit').click();
	await expect(notice).toContainText('Settings saved.');
	setExtrasModules({ mentions: false, pinned_posts: false, bookmarks: false, mentions_limit: 10 });
});

const switchAllOn = () => php(`$s = communitykit_get_settings(); $o = array(); foreach ( communitykit_registered_modules() as $id => $m ) { $s[ $id ] = true; if ( $m['tab'] ) { $o[] = $m['tab']['id']; } } update_option( 'communitykit_settings', $s ); return $o;`);

// In three parts, so that each stays well inside the time limit.
for (const part of [0, 1, 2]) {
	test(`every page: its entry is current, the sentence under the title, no heading level skipped, part ${part + 1} of 3`, async ({ context, page }) => {
		await context.addCookies(cookiesFor(1));
		const before = settings();
		const pages = ['general', ...switchAllOn(), 'tools'];
		const sentence = 'Switch on what you want. What is on and has settings is in the menu. Switching something off keeps its settings.';
		try {
			for (const tab of pages.filter((id, i) => i % 3 === part)) {
				await page.goto('general' === tab ? URL : URL + '&tab=' + tab);
				await expect(page.locator('#communitykit-tab-' + tab), tab).toHaveAttribute('aria-current', 'page');
				await expect(page.locator('.communitykit-admin-description'), tab).toHaveText(sentence);
				const levels = await page.locator('.wrap').locator('h1, h2, h3, h4, h5, h6').evaluateAll((all) => all.map((h) => Number(h.tagName[1])));
				expect(levels[0], tab).toBe(1);
				levels.forEach((level, i) => expect(i ? level - levels[i - 1] : 0, `${tab}: ${levels}`).toBeLessThanOrEqual(1));
			}
		} finally {
			setExtrasModules(before);
		}
	});
}

test('the menu with every module on has the groups', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	const before = settings();
	switchAllOn();
	try {
		await page.goto(URL);
		const nav = menuOf(page);
		await expect(nav.locator('.communitykit-admin-menu-group')).toHaveText(['Posting', 'Activity stream', 'Members', 'Safety']);
		await expect(nav.getByRole('list', { name: 'Safety' }).getByRole('link')).toHaveText([...(proRuns() ? [/Reporting and Moderation/, /Posting Rules/, /Who Can Use What/] : []), /Block and Mute/]);
	} finally {
		setExtrasModules(before);
	}
});

test('a narrow screen: one button opens the menu, also with the keyboard, and nothing scrolls sideways', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	const before = settings();
	switchAllOn();
	const sideways = () => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
	try {
		await page.setViewportSize({ width: 360, height: 780 });
		const button = menuOf(page).getByRole('button');
		const list = page.locator('#communitykit-admin-menu');
		for (const [tab, label] of [['general', 'Features'], ['audience', 'Post Audience'], ['tabs', 'Profile & Group Tabs'], ['edit-activity', 'Edit Activity'], ['activity-types', 'Activity Announcements'], ['reactions', 'Reactions'], ['tools', 'Tools']]) {
			await page.goto(URL + '&tab=' + tab);
			await expect(button, tab).toHaveText(new RegExp('Menu:\\s+' + label));
			await expect(list, tab).toBeHidden();
			expect(await sideways(), tab).toBeLessThanOrEqual(0);
		}

		await page.goto(URL + '&tab=audience');
		await button.focus();
		await page.keyboard.press('Enter');
		await expect(button).toHaveAttribute('aria-expanded', 'true');
		await expect(list).toBeVisible();
		expect(await sideways()).toBeLessThanOrEqual(0);
		await page.keyboard.press('Tab');
		await expect(list.getByRole('link', { name: 'Features', exact: true })).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(list).toBeHidden();
		await expect(button).toBeFocused();
		await expect(button).toHaveAttribute('aria-expanded', 'false');

		await button.click();
		await list.getByRole('link', { name: 'Mentions', exact: true }).click();
		await expect(page).toHaveURL(/tab=mentions/);
		await expect(list).toBeHidden();

		// Right to left: the bar of the current entry is on the other side.
		await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
		await button.click();
		expect(await sideways()).toBeLessThanOrEqual(0);

		// A wide screen: no button, the list is open and beside the page.
		await page.setViewportSize({ width: 1280, height: 1200 });
		await expect(menuOf(page).locator('button')).toBeHidden();
		await expect(list).toBeVisible();
		const box = await list.boundingBox();
		const content = await page.locator('.communitykit-admin-content').boundingBox();
		expect(box.x).toBeGreaterThan(content.x + content.width);
	} finally {
		setExtrasModules(before);
	}

	// Without JavaScript the list is open and there is no button.
	const plain = await page.context().browser().newContext({ javaScriptEnabled: false, viewport: { width: 360, height: 780 }, baseURL: new globalThis.URL(page.url()).origin });
	try {
		await plain.addCookies(cookiesFor(1));
		const still = await plain.newPage();
		await still.goto(URL);
		await expect(still.locator('#communitykit-admin-menu')).toBeVisible();
		await expect(still.locator('.communitykit-admin-menu-button')).toBeHidden();
	} finally {
		await plain.close();
	}
});

test('saving one page keeps the settings of the other pages', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	setExtrasModules({ wall: true, tabs: true, edit_activity: true, delete_data: false, edit_activity_timeout: 30, edit_activity_comments: false });

	const stored = php(OTHER_KEYS);

	// Features: switch the Wall off.
	await page.goto(URL);
	await page.locator('#communitykit-wall').setChecked(false);
	await page.locator('#submit').click();
	await expect(page.locator('#setting-error-settings_updated')).toBeVisible();
	expect(settings()).toMatchObject({ wall: false, tabs: true, edit_activity: true, edit_activity_timeout: 30, edit_activity_comments: false });

	// Edit Activity: change its settings; the modules stay, and so does what nobody here registered.
	await page.goto(URL + '&tab=edit-activity');
	const form = page.locator('#communitykit-edit-activity-settings');
	await form.getByRole('radio', { name: 'Only admins' }).check();
	await form.getByRole('checkbox', { name: 'Replies', exact: true }).check();
	await form.getByRole('spinbutton', { name: 'Time limit', exact: true }).fill('45');
	await form.getByRole('checkbox', { name: 'No time limit for admins', exact: true }).uncheck();
	await page.locator('#submit').click();
	await expect(page).toHaveURL(/tab=edit-activity/);
	await expect(page.locator('#setting-error-settings_updated')).toBeVisible();
	expect(settings()).toMatchObject({ edit_activity_access: 'admin', edit_activity_comments: true, edit_activity_timeout: 45, edit_activity_admins_unlimited: false, wall: false, tabs: true, edit_activity: true });
	expect(php(OTHER_KEYS)).toEqual(stored);
	await expect(form.getByRole('spinbutton', { name: 'Time limit', exact: true })).toHaveValue('45');
	await expect(form.getByRole('spinbutton', { name: 'Time limit', exact: true })).toHaveAccessibleDescription(/0: no limit/);

	// Features: saving it keeps Edit Activity's.
	await page.goto(URL);
	await page.locator('#communitykit-wall').setChecked(true);
	await page.locator('#submit').click();
	await expect(page.locator('#setting-error-settings_updated')).toBeVisible();
	expect(settings()).toMatchObject({ wall: true, edit_activity_access: 'admin', edit_activity_timeout: 45, tabs: true });

	// The server refuses a time limit it can't take and keeps the old one.
	await page.goto(URL + '&tab=edit-activity');
	await form.getByRole('spinbutton', { name: 'Time limit', exact: true }).evaluate((el) => {
		el.removeAttribute('max');
		el.value = '600000';
	});
	await page.locator('#submit').click();
	await expect(page.locator('.notice-error, .error').filter({ hasText: 'The time limit must be a whole number of minutes' })).toBeVisible();
	expect(settings().edit_activity_timeout).toBe(45);
	setExtrasModules({ wall: true, tabs: false, edit_activity: false, edit_activity_access: 'author', edit_activity_timeout: 0, edit_activity_admins_unlimited: true });
});

// The old BuddyBoss plugins while they are active: their module stands
// down, the module's page and Features say what to do, and the copy button
// copies their settings.
test('while BuddyPress Edit Activity is active, Edit Activity stands down and its settings can be copied', { tag: '@slow' }, async ({ context, page, as, guard }) => {
	test.skip(!php('return file_exists( WP_PLUGIN_DIR . "/buddypress-edit-activity/buddypress-edit-activity.php" );'), 'buddypress-edit-activity is not installed');
	// The old plugin's own PHP 8.2 deprecation, in wp-admin.
	guard.allow(/Creation of dynamic property BuddyBoss_Edit_Activity::\$admin is deprecated/);
	await context.addCookies(cookiesFor(1));
	const saved = getOption('b_e_a_plugin_options');
	setExtrasModules({ edit_activity: true, edit_activity_timeout: 5, edit_activity_access: 'author' });
	setOptions({ b_e_a_plugin_options: { user_access: 'admin', editable_types: ['activity_update'], editable_timeout: '20', exclude_admins: 'no' }, communitykit_old_plugins_copied: null });
	try {
		wp('plugin', 'activate', 'buddypress-edit-activity');
		expect(php('return array( communitykit_edit_activity_plugin_active(), communitykit_is_module_active( "edit_activity" ) );')).toEqual([true, false]);

		await page.goto(URL);
		const row = page.locator('.communitykit-admin-feature', { has: page.locator('#communitykit-edit_activity') });
		await expect(row.locator('.communitykit-admin-note')).toContainText('Needs the BuddyPress Edit Activity plugin to be deactivated');
		await expect(page.locator('#communitykit-edit_activity')).toBeChecked();

		await page.goto(URL + '&tab=edit-activity');
		const card = page.getByRole('region', { name: 'BuddyPress Edit Activity is active' });
		await expect(card).toBeVisible();
		await expect(card.getByRole('listitem')).toHaveCount(3);
		await expect(page.locator('.communitykit-admin-stack > .communitykit-admin-note')).toContainText('Edit Activity is switched on, but not running yet: it needs the BuddyPress Edit Activity plugin to be deactivated');
		await card.getByRole('button', { name: 'Copy the settings of BuddyPress Edit Activity' }).click();
		await expect(page).toHaveURL(/tab=edit-activity.*#communitykit-copy-edit-activity$/);
		await expect(page.locator('.notice-success')).toContainText('The settings of BuddyPress Edit Activity are copied into Edit Activity');
		await expect(page.getByRole('region', { name: 'BuddyPress Edit Activity is active' })).toContainText('Copied on');
		expect(settings()).toMatchObject({ edit_activity_access: 'admin', edit_activity_updates: true, edit_activity_comments: false, edit_activity_timeout: 20, edit_activity_admins_unlimited: false });

		// The front end has the plugin's edit links, not the module's buttons.
		const id = postUpdate(A.id, 'Stand-down post ' + Date.now());
		const front = await as(A);
		await front.goto(php('return bp_activity_get_permalink( (int) $args );', id));
		await expect(front.locator('#activity-' + id)).toBeVisible();
		await expect(front.locator('.communitykit-edit-button')).toHaveCount(0);
	} finally {
		wp('plugin', 'deactivate', 'buddypress-edit-activity');
		setOptions({ b_e_a_plugin_options: saved, communitykit_old_plugins_copied: null });
		setExtrasModules({ edit_activity: false, edit_activity_access: 'author', edit_activity_updates: true, edit_activity_comments: true, edit_activity_timeout: 0, edit_activity_admins_unlimited: true });
	}
	await page.goto(URL + '&tab=edit-activity');
	await expect(page.getByRole('region', { name: 'BuddyPress Edit Activity is active' })).toHaveCount(0);
});

test('while BuddyPress Reorder Tabs is active, Profile & Group Tabs stands down and CPC\'s order can be copied', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	const saved = php('$o = array(); foreach ( $args as $k ) { $o[ $k ] = get_option( $k, null ); } return $o;', ['b_r_t_plugin_options', 'communitykit_tabs', 'communitykit_old_plugins_copied', 'active_plugins']);
	const fixture = REPO_DIR + '/tests/integration/fixtures/reorder-tabs-cpc.json';
	setExtrasModules({ tabs: true });
	// The plugin counts as active by its entry in active_plugins (its file
	// isn't needed); its option is CPC's, as the plugin stored it (objects).
	php('update_option( "b_r_t_plugin_options", json_decode( file_get_contents( $args ) ) ); $p = (array) get_option( "active_plugins" ); $p[] = "bp-reorder-tabs/bp-reorder-tabs.php"; update_option( "active_plugins", $p ); delete_option( "communitykit_tabs" ); delete_option( "communitykit_old_plugins_copied" ); return true;', fixture);
	try {
		expect(php('return array( communitykit_reorder_tabs_plugin_active(), communitykit_is_module_active( "tabs" ) );')).toEqual([true, false]);
		await page.goto(URL + '&tab=tabs');
		const card = page.getByRole('region', { name: 'BuddyPress Reorder Tabs is active' });
		await expect(card).toBeVisible();
		await expect(card).toContainText('Profile & Group Tabs stays off while BuddyPress Reorder Tabs is active');
		await card.getByRole('button', { name: 'Copy the settings of BuddyPress Reorder Tabs' }).click();
		await expect(page.locator('.notice-success')).toContainText('The settings of BuddyPress Reorder Tabs are copied into Profile & Group Tabs');
		const config = php('return communitykit_tabs_get_config();');
		// CPC's Photos tab is "collection": it maps to `photos` when that is
		// a Photos slug of this site (BuddyBoss Media's slug, copied or not).
		const photos = php('return in_array( "collection", CommunityKit_Old_Plugins::photos_slugs(), true ) ? "photos" : "collection";');
		expect(config.profile.order).toEqual(['activity', 'xprofile', photos, 'adverts', 'messages', 'notifications', 'friends', 'forums', 'settings']);
		expect(config.toolbar).toBe(true);
		// The list on the page follows the copied order: Activity, then Profile.
		const keys = await page.locator('#communitykit-tabs-profile > li').evaluateAll((items) => items.map((li) => li.dataset.key));
		expect(keys.indexOf('activity')).toBeLessThan(keys.indexOf('xprofile'));
		expect(keys.indexOf('xprofile')).toBeLessThan(keys.indexOf('messages'));

		// Tools lists the copy too, and WP-CLI runs it.
		await page.goto(TOOLS_URL);
		await expect(page.getByRole('region', { name: 'BuddyPress Reorder Tabs is active' })).toContainText('Copied on');
		const rows = JSON.parse(wp('communitykit', 'migrate', '--reorder-tabs', '--dry-run', '--format=json'));
		expect(rows[0]).toMatchObject({ step: 'reorder_tabs_settings', result: 'would copy' });
	} finally {
		php('foreach ( $args as $k => $v ) { if ( null === $v ) { delete_option( $k ); } else { update_option( $k, $v ); } } return true;', saved);
		setExtrasModules({ tabs: false });
	}
});

// Every feature module's page looks like the others, once it is switched on: its form is cards (no
// WordPress form table on the grey page), every field fits its card at
// desktop and narrow widths, the headings of a card line up, and the button
// says "Save changes". Saving a tab without touching it stores what was
// there. The saved GIPHY key is never printed in the page.
test('module pages: cards, fields inside them, aligned headings, Save changes, saving keeps the values', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	// Not Paid Groups: its page is an overview without settings.
	const tabs = php('$t = array(); foreach ( communitykit_modules_with_tabs() as $id => $m ) { if ( "paid_groups" !== $id && ! in_array( $id, communitykit_builtin_module_ids(), true ) ) { $t[] = $m["tab"]["id"]; } } return $t;');
	expect(tabs).toEqual(expect.arrayContaining(['link-previews', 'pinned-posts', 'reactions', 'activity-types', 'mentions', ...(proRuns() ? ['moderation', 'gifs', 'trending'] : [])]));
	const before = settings();
	const allOn = Object.fromEntries(php('return array_keys( communitykit_registered_modules() );').map((id) => [id, true]));
	// Fields that show only while a switch is on: suspensions in Reporting and Moderation, all three sections of Posting Rules.
	setOptions({ communitykit_settings: { ...before, ...allOn, suspensions_enabled: true, approval_enabled: true, new_members_enabled: true, fast_posting_enabled: true, gifs_api_key: 'E2eSecretKey9' } });
	const stored = () => php('return array( get_option( "communitykit_settings" ), function_exists( "communitykit_reactions_types" ) ? communitykit_reactions_types() : null, function_exists( "communitykit_activity_types_off" ) ? communitykit_activity_types_off() : null );');
	// Each tab is opened once: checked at 1280 px, then at 782 px in the same
	// page (the admin's narrow layout is CSS, so a resize gives what a load at
	// that width gives), then saved as it is at 1280 px. Opening every tab
	// once per width and once more to save made this test run close to its
	// time limit on a busy machine.
	const layoutProblems = (form) =>
		form.evaluate((el) => {
			const out = [];
			el.querySelectorAll('.communitykit-admin-card').forEach((card) => {
				const c = card.getBoundingClientRect();
				card.querySelectorAll('input:not([type="hidden"]), select, textarea, table').forEach((field) => {
					const f = field.getBoundingClientRect();
					if (f.width && (f.left < c.left - 0.5 || f.right > c.right + 0.5)) {
						out.push(`${field.id || field.name || field.tagName} sticks out of its card (${Math.round(f.left)}-${Math.round(f.right)} in ${Math.round(c.left)}-${Math.round(c.right)})`);
					}
				});
				const lefts = [...card.querySelectorAll('.communitykit-admin-feature h3, .communitykit-admin-section > h3')].map((h) => [h.textContent.trim(), Math.round(h.getBoundingClientRect().left)]);
				lefts.filter((l) => l[1] !== lefts[0][1]).forEach((l) => out.push(`"${l[0]}" starts at ${l[1]}, not ${lefts[0][1]} like "${lefts[0][0]}"`));
			});
			return out;
		});
	try {
		for (const tab of tabs) {
			await page.setViewportSize({ width: 1280, height: 900 });
			const response = await page.goto(URL + '&tab=' + tab);
			await expect(page.locator('#communitykit-tab-' + tab), tab).toHaveAttribute('aria-current', 'page');
			const form = page.locator('form.communitykit-admin-main');
			for (const width of [1280, 782]) {
				const where = `${tab} at ${width} px`;
				if (1280 !== width) {
					await page.setViewportSize({ width, height: 900 });
					// The narrow admin layout is in place (its menu is folded away).
					await expect(page.locator('#adminmenuwrap'), where).toBeHidden();
				}
				await expect(form, where).toHaveCount(1);
				await expect(form.locator('.form-table'), where + ': no form table').toHaveCount(0);
				await expect(form.locator('.communitykit-admin-card').first(), where + ': a card').toBeVisible();
				await expect(form.locator('[type="submit"]'), where).toHaveValue('Save changes');
				if ('gifs' === tab && 1280 === width) {
					expect(await response.text(), 'the saved key is not in the page').not.toContain('E2eSecretKey9');
					await expect(form.locator('.communitykit-gifs-privacy a[href^="https://support.giphy.com/"]')).toHaveCount(1);
				}
				expect(await layoutProblems(form), where).toEqual([]);
			}

			// Saving the tab as it is keeps every value. Notification
			// Preferences stores its defaults spelled out the first time it is
			// saved ('' becomes the same choices as JSON).
			await page.setViewportSize({ width: 1280, height: 900 });
			const was = stored();
			if ('notifications' === tab) {
				delete was[0].notifications_policy;
			}
			await Promise.all([page.waitForNavigation(), form.locator('[type="submit"]').click()]);
			const now = stored();
			if ('notifications' === tab) {
				delete now[0].notifications_policy;
			}
			expect(now, tab + ': saving unchanged keeps the values').toEqual(was);
		}
	} finally {
		setOptions({ communitykit_settings: before });
	}
});

test('every page draws one rule above "Good to know" and its other sections, not two', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	await page.setViewportSize({ width: 1280, height: 900 });
	const before = settings();
	setExtrasModules(Object.fromEntries(php('return array_keys( communitykit_registered_modules() );').map((id) => [id, true])));
	await page.goto(URL);
	const tabs = await menuOf(page).getByRole('link').evaluateAll((links) => links.map((a) => a.getAttribute('href')));
	expect(tabs.length).toBeGreaterThan(proRuns() ? 20 : 15);
	for (const href of tabs) {
		await page.goto(href);
		// A settings row's bottom line and the section's top line, a few pixels apart.
		const doubles = await page.locator('#wpbody-content').evaluate((root) =>
			[...root.querySelectorAll('.communitykit-admin-section')]
				.filter((section) => {
					const before = section.previousElementSibling;
					return before && 'TABLE' !== before.tagName && parseFloat(getComputedStyle(before).borderBottomWidth) > 0 && parseFloat(getComputedStyle(section).borderTopWidth) > 0;
				})
				.map((section) => (section.querySelector('h2, h3') || section).textContent.trim())
		);
		expect(doubles, href).toEqual([]);
	}
	setExtrasModules(before);
});
