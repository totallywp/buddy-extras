// The header of members and groups fits the screen (includes/phone-header.php):
// Nouveau's avatar is wider than a phone in a theme without box-sizing. Every
// module is off, so that nothing but the plugin itself answers for it.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, uniq } from '../lib/wp.js';
import { restoreState } from '../lib/state.js';
import { NOT_BUDDY_CLASSIC, themeIsBuddyClassic } from '../lib/pack.js';
import { createGroup } from '../lib/data.js';

let A;
let group;

test.beforeAll(() => {
	[A] = createMembers(1, 'e2ehead');
	group = createGroup(A.id, uniq('head'));
});

test.afterAll(() => {
	php('groups_delete_group( (int) $args ); return 1;', group.id);
	restoreState();
	deleteUsers([A && A.id]);
});

test('header: the pages of a member and a group are as wide as the screen @phone', async ({ as }) => {
	test.skip(themeIsBuddyClassic(), NOT_BUDDY_CLASSIC);
	const page = await as(null);
	for (const url of [A.url, group.url]) {
		await page.goto(url);
		const avatar = page.locator('#item-header-cover-image #item-header-avatar');
		await expect(avatar).toBeVisible();
		const size = await page.evaluate(() => ({ page: document.documentElement.scrollWidth, screen: document.documentElement.clientWidth }));
		expect(size.page, url).toBeLessThanOrEqual(size.screen);
		const box = await avatar.boundingBox();
		expect(box.x + box.width, 'the avatar on ' + url).toBeLessThanOrEqual(size.screen);
	}
});
