// Bookmarks (includes/bookmarks/): a member saves a post from the stream,
// finds it under Activity > Saved on their own profile, and unsaves it there;
// the author sees no trace; the plain link works without JavaScript; with the
// module off nothing is printed. Runs with whichever template pack and theme
// the site uses (legacy, nouveau, Buddy Classic).

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { makeFriends, postUpdate } from '../lib/data.js';
import { restoreState } from '../lib/state.js';

let A;
let B;
let post;
const tag = uniq('bm');

/** Whether the member saved the post (asked over the bridge). */
const saved = (user, id) => php(
	'wp_cache_flush(); return null !== buddy_extras_content_relation_get( (int) $args[0], "activity", (int) $args[1], "bookmark" );',
	[user, id]
);

const saveButton = (page, id) => page.locator('#activity-' + id + ' [data-buddy-extras-action="bookmark"]');

test.beforeAll(() => {
	[A, B] = createMembers(2, 'e2ebm');
	setExtrasModules({ bookmarks: true });
	post = postUpdate(A.id, 'Bookmarks post ' + tag);
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id, B && B.id]);
});

test('a member saves a post from the stream, finds it under Saved and unsaves it there; the author sees nothing', { tag: '@phone' }, async ({ as }) => {
	const page = await as(B);
	await page.goto('/activity/');
	const button = saveButton(page, post);
	await expect(button).toHaveCount(1);
	await expect(button).toHaveAttribute('aria-pressed', 'false');
	await expect(button).toHaveAttribute('data-label', 'Save');

	await button.click();
	await expect(button).toHaveAttribute('aria-pressed', 'true');
	await expect.poll(() => saved(B.id, post), 'the bookmark is stored').toBe(true);

	// The Saved tab of their own profile.
	await page.goto(B.url + '/activity/');
	const tab = page.locator('a[href$="/activity/saved/"]').first();
	await expect(tab).toHaveCount(1);
	await page.goto(B.url + '/activity/saved/');
	const item = page.locator('#activity-' + post);
	await expect(item).toBeVisible();
	await expect(item).toContainText('Bookmarks post ' + tag);
	await expect(saveButton(page, post)).toHaveAttribute('aria-pressed', 'true');

	// Unsave from the list (by keyboard).
	await saveButton(page, post).focus();
	await page.keyboard.press('Enter');
	await expect(saveButton(page, post)).toHaveAttribute('aria-pressed', 'false');
	await expect.poll(() => saved(B.id, post), 'the bookmark is gone').toBe(false);
	await page.reload();
	await expect(page.locator('#activity-' + post)).toHaveCount(0);
	await expect(page.getByText('You have not saved any posts yet.')).toBeVisible();

	// Saved again, for the author's view below.
	await page.goto('/activity/');
	await saveButton(page, post).click();
	await expect.poll(() => saved(B.id, post)).toBe(true);

	// The author: no pressed state, no count, no Saved tab on someone else's profile.
	const author = await as(A);
	await author.goto('/activity/');
	await expect(saveButton(author, post)).toHaveAttribute('aria-pressed', 'false');
	await expect(author.locator('#activity-' + post)).not.toContainText('Saved');
	await author.goto(B.url + '/activity/');
	await expect(author.locator('a[href$="/activity/saved/"]')).toHaveCount(0);
	await author.goto(B.url + '/activity/saved/');
	await expect(author.locator('#activity-' + post)).toHaveCount(0);
	await author.goto(A.url + '/activity/saved/');
	await expect(author.locator('#activity-' + post)).toHaveCount(0);
});

test('the Save link works without JavaScript and refuses a forged link', { tag: '@slow' }, async ({ as }) => {
	php('buddy_extras_content_relation_remove( (int) $args[0], "activity", (int) $args[1], "bookmark" ); return true;', [B.id, post]);
	const page = await as(B);
	await page.goto('/activity/');
	const href = await saveButton(page, post).getAttribute('href');
	expect(href).toContain('_wpnonce=');
	await page.goto(href);
	await expect.poll(() => saved(B.id, post)).toBe(true);
	expect(new URL(page.url()).searchParams.get('buddy_extras_bookmark'), 'redirected back').toBeNull();

	const forged = href.replace(/_wpnonce=[^&]+/, '_wpnonce=forged').replace('buddy_extras_save=1', 'buddy_extras_save=0');
	const response = await page.goto(forged);
	expect(response.status()).toBe(403);
	expect(saved(B.id, post), 'still saved after the forged link').toBe(true);
});

test('module off: no Save button and no Saved tab', async ({ as }) => {
	setExtrasModules({ bookmarks: false });
	try {
		const page = await as(B);
		await page.goto('/activity/');
		await expect(page.locator('#activity-' + post)).toBeVisible();
		await expect(page.locator('[data-buddy-extras-action="bookmark"]')).toHaveCount(0);
		await page.goto(B.url + '/activity/');
		await expect(page.locator('a[href$="/activity/saved/"]')).toHaveCount(0);
		const html = await page.content();
		expect(html, 'no Bookmarks script or style').not.toMatch(/bookmarks\.(js|css)/);
	} finally {
		setExtrasModules({ bookmarks: true });
	}
});

test('a post for friends: a friend saves it and keeps it while it is closed, a stranger has no Save button', async ({ as }) => {
	setExtrasModules({ bookmarks: true, audience: true });
	const [F] = createMembers(1, 'e2ebmf');
	makeFriends(A.id, F.id);
	const text = 'Bookmarks for friends ' + tag;
	const limited = postUpdate(A.id, text);
	const level = (value) => expect(php('return buddy_extras_change_activity_audience( (int) $args[0], $args[1], array( "force" => true ) );', [limited, value])).toBe(true);
	level('friends');
	try {
		const stranger = await as(B);
		await stranger.goto('/activity/');
		await expect(stranger.locator('ul.activity-list > li').first()).toBeVisible();
		await expect(stranger.locator('#activity-' + limited)).toHaveCount(0);

		const friend = await as(F);
		await friend.goto(A.url + '/activity/');
		await saveButton(friend, limited).click();
		await expect.poll(() => saved(F.id, limited)).toBe(true);
		await friend.goto(F.url + '/activity/saved/');
		await expect(friend.locator('#activity-' + limited)).toContainText(text);

		// Closed: not in the list, but kept; open again: back.
		level('onlyme');
		await friend.reload();
		await expect(friend.getByText('You have not saved any posts yet.')).toBeVisible();
		expect(saved(F.id, limited)).toBe(true);
		level('friends');
		await friend.reload();
		await expect(friend.locator('#activity-' + limited)).toContainText(text);
	} finally {
		deleteUsers([F.id]);
	}
});
