// Following (docs/features/following.md; roadmap FOL-01, FOL-02, FOL-03,
// FOL-06, NTF-04, ACT-05) in the browser, with whichever theme and template
// pack the site uses (classic: Buddy Classic + Legacy; legacy and nouveau:
// a default theme), as different members.
//
// - Bob follows Alice from her profile without a reload: the button and both
//   counts change; Alice gets the notification and finds Bob under
//   Followers (which marks it read).
// - Bob sees Alice's new post under the activity directory's Following tab,
//   also after a reload (the packs remember the tab), and not Carol's; with
//   the Wall on, in his News Feed too.
// - Follow and unfollow from the members directory.
// - The tabs and their lists at phone width.
// - "Lists only for their member" hides the lists from others.
// - Without JavaScript the button is a link that follows and comes back.
// - With the module off, nothing of it is on the pages.
//
// Follow emails are switched off for the members here (the integration test
// covers the email), so nothing is sent.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, cookiesFor, SITE_URL } from '../lib/wp.js';
import { createGroup, makeFriends, postUpdate } from '../lib/data.js';
import { isNouveau, streamItems } from '../lib/pack.js';
import { proRuns } from '../lib/pro.js';

let A; // Alice: followed.
let B; // Bob: follows.
let C; // Carol: not followed.
let settings;
const posts = [];

const name = (member) => 'E2E ' + member.login;
const follows = (follower, followed) => php('return communitykit_following_is_following( (int) $args[0], (int) $args[1] );', [follower.id, followed.id]);
const follow = (follower, followed) => php('return communitykit_following_follow( (int) $args[0], (int) $args[1] );', [follower.id, followed.id]);
const unfollowAll = () =>
	php(
		`foreach ( $args as $a ) { foreach ( $args as $b ) { if ( $a !== $b ) { communitykit_member_relation_remove( (int) $a, (int) $b, 'follow' ); } } }
		return true;`,
		[A.id, B.id, C.id]
	);
const setSettings = (changes) =>
	php("$s = get_option( 'communitykit_settings', array() ); $s = is_array( $s ) ? $s : array(); update_option( 'communitykit_settings', array_merge( $s, $args ) ); return true;", changes);
const button = (page, member) => page.locator('a.communitykit-follow-button[data-communitykit-follow="' + member.id + '"]');

test.beforeAll(() => {
	test.skip(!php('return function_exists( "bp_is_active" ) && bp_is_active( "activity" );'), 'needs BuddyPress with Activity');
	settings = php("return get_option( 'communitykit_settings', array() );");
	setSettings({ following: true, following_private_lists: false, following_news_feed: true });
	test.skip(!php('return communitykit_is_module_active( "following" );'), 'Following cannot be switched on here');
	[A, B, C] = createMembers(3, 'e2efol');
	php(
		`foreach ( $args as $id ) { communitykit_notification_set_enabled( 'follow', (int) $id, 'email', false ); }
		return true;`,
		[A.id, B.id, C.id]
	);
});

test.afterAll(() => {
	if (settings !== undefined) {
		php("update_option( 'communitykit_settings', $args ); return true;", settings);
	}
	php('foreach ( $args as $id ) { bp_activity_delete( array( "id" => (int) $id ) ); } return true;', posts);
	deleteUsers([A && A.id, B && B.id, C && C.id]);
});

test.beforeEach(() => {
	unfollowAll();
	setSettings({ following: true, following_private_lists: false });
});

test('following: Bob follows Alice from her profile without a reload; counts; her notification and Followers tab @phone', async ({ as }) => {
	const page = await as(B);
	await page.goto(A.url + '/');
	await page.evaluate(() => {
		window.bxNoReload = true;
	});

	const btn = button(page, A);
	await expect(btn).toHaveText('Follow');
	await expect(btn).toHaveAttribute('aria-pressed', 'false');
	const counts = page.locator('[data-communitykit-counts="' + A.id + '"]');
	await expect(counts.locator('.communitykit-followers-count')).toHaveText('0 followers');

	await btn.click();
	await expect(btn).toHaveAttribute('aria-pressed', 'true');
	// Hovered after the click: "Unfollow"; away from it: "Following".
	await expect(btn).toHaveText('Unfollow');
	await page.mouse.move(0, 0);
	await btn.evaluate((el) => el.blur());
	await expect(btn).toHaveText('Following');
	await expect(counts.locator('.communitykit-followers-count')).toHaveText('1 follower');
	await expect(counts.locator('.communitykit-following-count')).toHaveText('0 following');
	expect(await page.evaluate(() => window.bxNoReload)).toBe(true);
	expect(follows(B, A)).toBe(true);

	// By keyboard: focus says "Unfollow", Enter unfollows, and back.
	await btn.focus();
	await expect(btn).toHaveText('Unfollow');
	await page.keyboard.press('Enter');
	await expect(btn).toHaveAttribute('aria-pressed', 'false');
	await expect(counts.locator('.communitykit-followers-count')).toHaveText('0 followers');
	await expect(btn).not.toHaveAttribute('aria-busy', 'true');
	await page.keyboard.press('Enter');
	await expect(btn).toHaveAttribute('aria-pressed', 'true');
	await expect(counts.locator('.communitykit-followers-count')).toHaveText('1 follower');
	await expect(btn).not.toHaveAttribute('aria-busy', 'true');
	expect(follows(B, A)).toBe(true);

	// Bob's own profile counts him as following one.
	await page.goto(B.url + '/');
	await expect(page.locator('[data-communitykit-counts="' + B.id + '"] .communitykit-following-count')).toHaveText('1 following');

	// Alice: the notification, linking to her Followers tab, where Bob is.
	const alice = await as(A);
	await alice.goto(A.url + '/notifications/');
	const link = alice.locator('#buddypress, .buddypress-wrap').first().getByRole('link', { name: name(B) + ' started following you' });
	await expect(link).toBeVisible();
	await link.click();
	await expect(alice).toHaveURL(new RegExp('/followers/?$'));
	await expect(alice.locator('.communitykit-following-list').locator('a:visible', { hasText: name(B) }).first()).toBeVisible();
	expect(php("return count( BP_Notifications_Notification::get( array( 'user_id' => (int) $args, 'component_name' => 'communitykit', 'component_action' => 'follow', 'is_new' => 1 ) ) );", A.id)).toBe(0);
});

test('following: the activity directory\'s Following tab shows followed members\' posts, also after a reload', async ({ as }) => {
	follow(B, A);
	const mine = 'Followed post ' + Date.now();
	const other = 'Not followed post ' + Date.now();
	posts.push(postUpdate(A.id, mine));
	posts.push(postUpdate(C.id, other));

	const page = await as(B);
	await page.goto('/' + php('return bp_get_activity_root_slug();') + '/');
	const tab = page.locator('#activity-following');
	await expect(tab).toBeVisible();
	if (!isNouveau()) {
		// Right after My Friends, when Bob has that tab.
		const friends = page.locator('#activity-friends');
		if (await friends.count()) {
			await expect(page.locator('#activity-friends + li')).toHaveId('activity-following');
		}
	}
	await tab.locator('a').click();
	await expect(streamItems(page).filter({ hasText: mine })).toHaveCount(1);
	await expect(streamItems(page).filter({ hasText: other })).toHaveCount(0);
	await expect(tab).toHaveClass(/selected/);

	await page.reload();
	await expect(page.locator('#activity-following')).toHaveClass(/selected/);
	await expect(streamItems(page).filter({ hasText: mine })).toHaveCount(1);
	await expect(streamItems(page).filter({ hasText: other })).toHaveCount(0);

	// Back to All Members (so the remembered tab does not stay).
	await page.locator('#activity-all a').click();
	await expect(streamItems(page).filter({ hasText: other })).toHaveCount(1);

	// The member's own Following sub-tab.
	await page.goto(B.url + '/' + php('return bp_get_activity_slug();') + '/following/');
	await expect(streamItems(page).filter({ hasText: mine })).toHaveCount(1);
	await expect(streamItems(page).filter({ hasText: other })).toHaveCount(0);

	// The Wall's News Feed, with the Wall on.
	const wallWasOn = php('return communitykit_is_module_active( "wall" );');
	setSettings({ wall: true });
	if (php('return communitykit_is_module_active( "wall" );')) {
		await page.goto(B.url + '/' + php('return bp_get_activity_slug();') + '/news-feed/');
		await expect(streamItems(page).filter({ hasText: mine })).toHaveCount(1);
		await expect(streamItems(page).filter({ hasText: other })).toHaveCount(0);
	}
	setSettings({ wall: wallWasOn });
});

test('following: follow and unfollow from the members directory', async ({ as }) => {
	const page = await as(C);
	await page.goto('/' + php('return bp_get_members_root_slug();') + '/?members_search=' + encodeURIComponent(A.login));
	const btn = button(page, A);
	await expect(btn).toBeVisible();
	await btn.click();
	await expect(btn).toHaveAttribute('aria-pressed', 'true');
	await expect.poll(() => follows(C, A)).toBe(true);
	// A press while the first is being saved is ignored (a double click).
	await expect(btn).not.toHaveAttribute('aria-busy', 'true');
	await btn.click();
	await expect(btn).toHaveAttribute('aria-pressed', 'false');
	await expect.poll(() => follows(C, A)).toBe(false);
	// Friendship buttons stay where they were: ours comes after theirs.
	const friendship = page.locator('#members-list > li').filter({ has: btn }).locator('.friendship-button');
	if (await friendship.count()) {
		const order = await page.locator('#members-list > li').filter({ has: btn }).evaluate((li) => {
			const all = Array.from(li.querySelectorAll('.friendship-button, .communitykit-follow-button'));
			// The friendship wrapper and its link both carry the class: one entry each.
			return all.map((el) => (el.classList.contains('communitykit-follow-button') ? 'follow' : 'friend')).filter((kind, i, list) => i === 0 || kind !== list[i - 1]);
		});
		expect(order).toEqual(['friend', 'follow']);
	}
});

test('following: the Following and Followers tabs list the members, with counts @phone', async ({ as }) => {
	follow(B, A);
	follow(C, A);
	follow(A, C);
	const page = await as(B);
	await page.goto(A.url + '/followers/');
	const list = page.locator('#communitykit-followers-list');
	await expect(list.locator('a:visible', { hasText: name(B) }).first()).toBeVisible();
	await expect(list.locator('a:visible', { hasText: name(C) }).first()).toBeVisible();
	// Bob's own entry has no button; Carol's has one.
	await expect(button(page, C)).toBeVisible();
	await expect(button(page, B)).toHaveCount(0);
	await expect(page.locator('#communitykit-followers-personal-li .count, #communitykit-followers-personal-li [class*="count"]').first()).toHaveText('2');

	await page.goto(A.url + '/following/');
	await expect(page.locator('#communitykit-following-list').locator('a:visible', { hasText: name(C) }).first()).toBeVisible();
	await expect(page.locator('#communitykit-following-list a', { hasText: name(B) })).toHaveCount(0);

	// A visitor sees the lists too, without buttons.
	const visitor = await as(null);
	await visitor.goto(A.url + '/followers/');
	await expect(visitor.locator('#communitykit-followers-list').locator('a:visible', { hasText: name(B) }).first()).toBeVisible();
	await expect(visitor.locator('a.communitykit-follow-button')).toHaveCount(0);
});

test('following: "Lists only for their member" hides the lists from others', async ({ as }) => {
	follow(B, A);
	setSettings({ following_private_lists: true });
	const page = await as(B);
	const response = await page.goto(A.url + '/followers/');
	expect(response.status()).toBe(404);
	await page.goto(A.url + '/');
	await expect(page.locator('#communitykit-followers-personal-li')).toHaveCount(0);
	await expect(page.locator('.communitykit-following-counts')).toHaveCount(0);
	// The button stays: following is still possible.
	await expect(button(page, A)).toBeVisible();

	const alice = await as(A);
	await alice.goto(A.url + '/followers/');
	await expect(alice.locator('#communitykit-followers-list').locator('a:visible', { hasText: name(B) }).first()).toBeVisible();
});

test('following: without JavaScript the button follows and comes back', async ({ browser, guard }) => {
	const ctx = await browser.newContext({ javaScriptEnabled: false, baseURL: SITE_URL });
	await guard.watch(ctx);
	// Without JavaScript the browser refuses the block theme's script modules.
	guard.allow(/script-modules\/.* csp$/);
	await ctx.addCookies(cookiesFor(B.id));
	const page = await ctx.newPage();
	await page.goto(A.url + '/');
	await button(page, A).click();
	await expect(page).toHaveURL(new RegExp('^' + A.url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '/?$'));
	await expect(page.locator('#message, .bp-feedback').first()).toContainText('You are now following');
	expect(follows(B, A)).toBe(true);
	await expect(button(page, A)).toHaveAttribute('aria-pressed', 'true');
	await ctx.close();
});

test('following: with the module off, the pages are as before', async ({ as }) => {
	follow(B, A);
	setSettings({ following: false });
	const page = await as(B);
	await page.goto(A.url + '/');
	await expect(page.locator('a.communitykit-follow-button')).toHaveCount(0);
	await expect(page.locator('.communitykit-following-counts')).toHaveCount(0);
	await expect(page.locator('#communitykit-followers-personal-li, #communitykit-following-personal-li')).toHaveCount(0);
	await expect(page.locator('script[src*="following.js"], link[href*="following.css"]')).toHaveCount(0);
	const response = await page.goto(A.url + '/followers/');
	expect(response.status()).toBe(404);
	await page.goto('/' + php('return bp_get_activity_root_slug();') + '/');
	await expect(page.locator('#activity-following')).toHaveCount(0);
});

/**
 * Checks the member buttons of a page: on each profile header and list item
 * every kind of button at most once (Nouveau printed them twice, through its
 * button list and the action hook after it), no id twice on the page, and
 * every button inside its item's box and not covered (Buddy Classic gave
 * list items a fixed height with overflow: auto, which hid Mute and Block).
 * Returns the number of buttons checked per box.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} boxes Selector of the header or list items.
 */
async function checkMemberButtons(page, boxes) {
	// Buddy Classic keeps a hidden copy of some boxes (its phone header).
	await expect(page.locator(boxes).filter({ visible: true }).first()).toBeVisible();
	return page.evaluate(async (selector) => {
		const kinds = {
			follow: 'a.communitykit-follow-button',
			block: 'a.communitykit-privacy-block',
			mute: 'a.communitykit-privacy-mute',
			report: 'a.communitykit-report-button',
			friendship: 'a.friendship-button, .friendship-button > a, button.friendship-button, .friendship-button > button',
		};
		const problems = [];
		const ids = {};
		// The plugin's ids (BuddyPress's mention script and Buddy Classic's
		// group members list repeat ids of their own).
		document.querySelectorAll('[id^="communitykit-"]').forEach((el) => {
			ids[el.id] = (ids[el.id] || 0) + 1;
		});
		Object.keys(ids)
			.filter((id) => ids[id] > 1)
			.forEach((id) => problems.push('id #' + id + ' ' + ids[id] + ' times'));
		const counts = [];
		for (const box of document.querySelectorAll(selector)) {
			if (!box.getClientRects().length || getComputedStyle(box).visibility === 'hidden') {
				continue;
			}
			let n = 0;
			for (const [kind, sel] of Object.entries(kinds)) {
				const found = Array.from(new Set(box.querySelectorAll(sel)));
				if (found.length > 1) {
					problems.push(kind + ' ' + found.length + ' times in ' + selector);
				}
				for (const el of found) {
					n++;
					// Scroll the window only: scrollIntoView() would also scroll
					// the box that clips the button and so hide the problem.
					window.scrollTo(0, window.scrollY + el.getBoundingClientRect().top - window.innerHeight / 2);
					await new Promise((r) => requestAnimationFrame(r));
					const b = el.getBoundingClientRect();
					if (b.width < 1 || b.height < 1) {
						problems.push(kind + ' has no size');
						continue;
					}
					// Inside the item and inside every box between them that clips.
					for (let p = el.parentElement; p; p = p.parentElement) {
						const clips = getComputedStyle(p).overflowY !== 'visible' || getComputedStyle(p).overflowX !== 'visible';
						if (p === box || clips) {
							const r = p.getBoundingClientRect();
							if (b.left < r.left - 1 || b.right > r.right + 1 || b.top < r.top - 1 || b.bottom > r.bottom + 1) {
								problems.push(kind + ' outside ' + (p === box ? 'its box' : p.tagName + '.' + p.className) + ': ' + JSON.stringify([b.top, b.bottom, r.top, r.bottom]));
							}
						}
						if (p === box) {
							break;
						}
					}
					const hit = document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2);
					if (!hit || !(el === hit || el.contains(hit) || hit.contains(el))) {
						problems.push(kind + ' covered by ' + (hit ? hit.tagName + '.' + hit.className : 'nothing'));
					}
				}
			}
			counts.push(n);
		}
		return { problems, counts };
	}, boxes);
}

test('following: with Block, Mute and Reporting on, each button is printed once and fits its header or list item', async ({ as }) => {
	follow(B, C);
	follow(C, A);
	makeFriends(A.id, B.id);
	const was = php("return get_option( 'communitykit_settings', array() );");
	setSettings({ privacy: true, privacy_mute: true, moderation: true });
	const groupsOn = php('return bp_is_active( "groups" );');
	const group = groupsOn ? createGroup(A.id, 'fol' + Date.now()) : null;
	if (group) {
		php('groups_join_group( (int) $args[0], (int) $args[1] ); groups_join_group( (int) $args[0], (int) $args[2] ); return true;', [group.id, B.id, C.id]);
	}
	try {
		const page = await as(B);
		const items = '#members-list > li, #member-list > li, #members-group-list > ul > li';
		const pages = [
			[A.url + '/', '#item-header-content', 1],
			['/' + php('return bp_get_members_root_slug();') + '/?members_search=e2efol', items, 2],
			[A.url + '/followers/', items, 1],
			[B.url + '/' + php('return bp_get_friends_slug();') + '/', items, 1],
		];
		if (group) {
			pages.push([group.url + 'members/', items, 1]);
			// In a group's header only Reporting has a button (CommunityKit Pro).
			pages.push([group.url, '#item-header-content', proRuns() ? 1 : 0]);
		}
		for (const [url, boxes, least] of pages) {
			await page.goto(url);
			const { problems, counts } = await checkMemberButtons(page, boxes);
			expect(problems, url).toEqual([]);
			// Something was checked: at least one box with buttons.
			expect(Math.max(0, ...counts), url).toBeGreaterThanOrEqual(least);
		}
		// The profile header has every kind once: the Nouveau bug doubled them.
		await page.goto(A.url + '/');
		for (const sel of ['a.communitykit-follow-button', 'a.communitykit-privacy-block', 'a.communitykit-privacy-mute', ...(proRuns() ? ['a.communitykit-report-button'] : [])]) {
			await expect(page.locator(sel), sel).toHaveCount(1);
		}
	} finally {
		if (group) {
			php('return groups_delete_group( (int) $args );', group.id);
		}
		php('return friends_remove_friend( (int) $args[0], (int) $args[1] );', [A.id, B.id]);
		php("update_option( 'communitykit_settings', $args ); return true;", was);
	}
});

test('following: the profile header\'s counts stay on one line beside a full row of buttons', async ({ as }) => {
	makeFriends(A.id, B.id);
	const was = php("return get_option( 'communitykit_settings', array() );");
	setSettings({ privacy: true, privacy_mute: true, moderation: true });
	posts.push(postUpdate(A.id, 'A latest update that is long enough to need a few lines in a narrow column ' + Date.now()));
	try {
		const page = await as(B);
		await page.goto(A.url + '/');
		const counts = page.locator('[data-communitykit-counts="' + A.id + '"]');
		await expect(counts).toBeVisible();
		// Buddy Classic squeezed them beside its floated buttons: "0 followers · 0" over "following".
		const tops = await counts.locator('a').evaluateAll((links) => links.map((a) => [a.getClientRects().length, Math.round(a.getBoundingClientRect().top)]));
		expect(tops.map((t) => t[0])).toEqual([1, 1]);
		expect(tops[0][1]).toBe(tops[1][1]);
	} finally {
		php('return friends_remove_friend( (int) $args[0], (int) $args[1] );', [A.id, B.id]);
		php("update_option( 'communitykit_settings', $args ); return true;", was);
	}
});

test('following: four buttons in a members list item sit in two rows of two and keep the item low', async ({ as }) => {
	test.skip(isNouveau(), 'Legacy and Buddy Classic: Nouveau has its own row of buttons (checked in feature-privacy.spec.js)');
	makeFriends(A.id, B.id);
	const was = php("return get_option( 'communitykit_settings', array() );");
	setSettings({ privacy: true, privacy_mute: true });
	try {
		const page = await as(B);
		await page.setViewportSize({ width: 1280, height: 900 });
		await page.goto('/' + php('return bp_get_members_root_slug();') + '/?members_search=e2efol');
		const item = page.locator('#members-list > li').filter({ has: page.locator('a.communitykit-follow-button[data-communitykit-follow="' + A.id + '"]') });
		await expect(item).toHaveCount(1);
		const buttons = item.locator('.action > *');
		await expect(buttons).toHaveCount(4);
		const boxes = await buttons.evaluateAll((els) => els.map((el) => el.getBoundingClientRect()).map((b) => ({ top: Math.round(b.top), left: Math.round(b.left), right: Math.round(b.right), height: Math.round(b.height) })));
		// Two rows of two: friendship and Follow, then Mute and Block.
		expect(boxes[0].top).toBe(boxes[1].top);
		expect(boxes[2].top).toBe(boxes[3].top);
		expect(boxes[2].top).toBeGreaterThan(boxes[0].top);
		// Right-aligned, the columns lined up, the gaps even.
		expect(Math.abs(boxes[1].right - boxes[3].right)).toBeLessThanOrEqual(1);
		expect(Math.abs(boxes[0].left - boxes[2].left)).toBeLessThanOrEqual(1);
		expect(Math.abs(boxes[1].left - boxes[0].right - (boxes[2].top - boxes[0].top - boxes[0].height))).toBeLessThanOrEqual(2);
		// About the avatar's height (a column of four made it about 200 px).
		const height = await item.evaluate((li) => li.getBoundingClientRect().height);
		expect(height).toBeLessThanOrEqual(130);
	} finally {
		php('return friends_remove_friend( (int) $args[0], (int) $args[1] );', [A.id, B.id]);
		php("update_option( 'communitykit_settings', $args ); return true;", was);
	}
});
