// CommunityKit with a theme that does not integrate it (a default
// WordPress theme, OTHER_THEME, default twentytwentyfour): the plugin prints
// its own Wall form on a friend's profile.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { makeFriends } from '../lib/data.js';
import { NOT_BUDDY_CLASSIC } from '../lib/pack.js';
import { activateTheme, restoreState } from '../lib/state.js';

const THEME = process.env.OTHER_THEME || 'twentytwentyfour';

let A;
let B;
const tag = uniq('o');

test.beforeAll(() => {
	test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
	test.skip(THEME === 'buddy-classic', NOT_BUDDY_CLASSIC);
	[A, B] = createMembers(2, 'e2eo');
	makeFriends(A.id, B.id);
	setExtrasModules({ wall: true });
	activateTheme(THEME);
	expect(php('return array( get_stylesheet(), communitykit_theme_integration() );')).toEqual([THEME, false]);
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id, B && B.id]);
});

async function postUpdate(page, text) {
	const box = page.locator('#whats-new');
	await box.click();
	await box.fill(text);
	await page.locator('#aw-whats-new-submit').click();
	const item = page.locator('li.activity-item', { hasText: text }).first();
	await expect(item).toBeVisible();
	return parseInt((await item.getAttribute('id')).replace('activity-', ''), 10);
}

test('Wall form on a friend\'s profile, like and unlike', async ({ as }) => {
	const page = await as(A);
	await page.goto(B.url + '/');
	await expect(page.locator('body')).toHaveClass(/\bwall-active\b/);
	await expect(page.locator('#whats-new-form')).toHaveCount(1);
	const id = await postUpdate(page, 'Wall post ' + tag);
	expect(php('return bp_activity_get_meta( (int) $args, "communitykit_wall_action" );', id)).toMatch(/wrote on/);

	// B finds it on their own profile and likes it.
	const pageB = await as(B);
	await pageB.goto(B.url + '/');
	const item = pageB.locator('#activity-' + id);
	await expect(item).toBeVisible();
	await item.locator('a.fav').first().click();
	await expect(item.locator('a.unfav')).toHaveCount(1);
	expect(php('return (int) bp_activity_get_meta( (int) $args, "favorite_count" );', id)).toBe(1);
	await pageB.reload();
	// The post has no comments: the line still says who likes it.
	await expect(pageB.locator('#activity-' + id + ' .activity-like-count')).toHaveText('You like this.');
	await pageB.locator('#activity-' + id + ' a.unfav').first().click();
	await expect(pageB.locator('#activity-' + id + ' a.fav')).toHaveCount(1);
	expect(php('return (int) bp_activity_get_meta( (int) $args, "favorite_count" );', id)).toBe(0);

	// A visitor does not get the form.
	const stranger = await as(null);
	await stranger.goto(B.url + '/');
	await expect(stranger.locator('#whats-new-form')).toHaveCount(0);
});

test('an empty post is refused, with a message', async ({ as }) => {
	const page = await as(A);
	await page.goto('/activity/');
	await page.locator('#whats-new').click();
	await page.locator('#aw-whats-new-submit').click();
	await expect(page.locator('#whats-new-form .error, #whats-new-form #message')).toContainText(/content/i);
});
