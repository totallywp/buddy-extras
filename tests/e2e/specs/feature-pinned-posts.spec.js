// Pinned Posts (includes/pinned-posts/): the administrator pins a post to the
// site stream and every member sees it first with the "Pinned" label, on
// reload and after Load More (once), then unpins it; a member pins one of
// their posts to their profile and replaces it with another; a member who
// may not pin gets no button; with the module off nothing is printed. Runs
// with whichever template pack and theme the site uses.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { postUpdate } from '../lib/data.js';
import { streamItems } from '../lib/pack.js';
import { restoreState } from '../lib/state.js';

let A;
let B;
let toPin;
let later;
let own1;
let own2;
const tag = uniq('pin');
const ADMIN = 1;

const button = (page, id, place) => page.locator('#activity-' + id + ' [data-buddy-extras-action="pin-' + place + '"]');
const sitePins = () => php('wp_cache_flush(); return buddy_extras_pinned_posts_site_ids();');

test.beforeAll(() => {
	[A, B] = createMembers(2, 'e2epin');
	setExtrasModules({ pinned_posts: true, pinned_posts_site: true, pinned_posts_profile: true, pinned_posts_site_limit: 1 });
	// Clear pins left by anything else, so the limit of 1 is ours.
	php('foreach ( buddy_extras_pinned_posts_site_ids() as $id ) { buddy_extras_pinned_posts_set( 1, $id, "site", false ); } return true;');
	toPin = postUpdate(A.id, 'Pin me ' + tag);
	own1 = postUpdate(A.id, 'My first pin ' + tag);
	own2 = postUpdate(A.id, 'My second pin ' + tag);
	// Enough newer posts for a second page (20 per page).
	php('for ( $i = 0; $i < 22; $i++ ) { bp_activity_post_update( array( "user_id" => (int) $args[0], "content" => "Pin filler " . $i . " " . $args[1] ) ); } return true;', [B.id, tag]);
	later = postUpdate(B.id, 'Newest post ' + tag);
});

test.afterAll(() => {
	php('foreach ( buddy_extras_pinned_posts_site_ids() as $id ) { buddy_extras_pinned_posts_set( 1, $id, "site", false ); } return true;');
	restoreState();
	deleteUsers([A && A.id, B && B.id]);
});

test('the administrator pins a post to the site stream; members see it first, once, with the label; then it is unpinned', { tag: '@phone' }, async ({ as }) => {
	const admin = await as(ADMIN);
	await admin.goto('/activity/');
	await expect(streamItems(admin).first()).toHaveAttribute('id', 'activity-' + later);
	await expect(button(admin, toPin, 'site')).toHaveCount(0); // Not on page 1 yet: 25 newer posts.
	// The post is on a later page: pin it through its permalink page's button.
	await admin.goto(php('return bp_activity_get_permalink( (int) $args );', toPin));
	const pin = button(admin, toPin, 'site');
	await expect(pin).toHaveCount(1);
	await expect(pin).toHaveAttribute('aria-pressed', 'false');
	await pin.click();
	await expect(pin).toHaveAttribute('aria-pressed', 'true');
	await expect.poll(sitePins).toEqual([toPin]);

	const member = await as(B);
	await member.goto('/activity/');
	const first = streamItems(member).first();
	await expect(first).toHaveAttribute('id', 'activity-' + toPin);
	await expect(first.locator('.buddy-extras-pinned-label')).toHaveText('Pinned');
	await expect(member.locator('#activity-' + toPin)).toHaveCount(1);
	await expect(button(member, toPin, 'site')).toHaveCount(0);

	await member.reload();
	await expect(streamItems(member).first()).toHaveAttribute('id', 'activity-' + toPin);

	// Load More: the next page does not bring it again.
	const count = await streamItems(member).count();
	await member.locator('li.load-more a').first().click();
	await expect.poll(() => streamItems(member).count()).toBeGreaterThan(count);
	await expect(member.locator('#activity-' + toPin)).toHaveCount(1);
	await expect(member.locator('.buddy-extras-pinned-label')).toHaveCount(1);

	// Unpin from the stream.
	await admin.goto('/activity/');
	await expect(streamItems(admin).first()).toHaveAttribute('id', 'activity-' + toPin);
	await button(admin, toPin, 'site').click();
	await expect(button(admin, toPin, 'site')).toHaveAttribute('aria-pressed', 'false');
	await expect.poll(sitePins).toEqual([]);
	await member.goto('/activity/');
	await expect(streamItems(member).first()).toHaveAttribute('id', 'activity-' + later);
	await expect(member.locator('.buddy-extras-pinned-label')).toHaveCount(0);
});

test('a member pins one of their posts to their profile and replaces it with another', { tag: '@phone' }, async ({ as }) => {
	const page = await as(A);
	await page.goto(A.url + '/activity/');
	await expect(button(page, own1, 'profile')).toHaveAttribute('data-label', 'Pin');
	await button(page, own1, 'profile').click();
	await expect(button(page, own1, 'profile')).toHaveAttribute('aria-pressed', 'true');
	await page.reload();
	const first = streamItems(page).first();
	await expect(first).toHaveAttribute('id', 'activity-' + own1);
	await expect(first.locator('.buddy-extras-pinned-label')).toHaveText('Pinned to profile');
	await expect(page.locator('#activity-' + own1)).toHaveCount(1);

	await button(page, own2, 'profile').click();
	await expect(button(page, own2, 'profile')).toHaveAttribute('aria-pressed', 'true');
	await page.reload();
	await expect(streamItems(page).first()).toHaveAttribute('id', 'activity-' + own2);
	await expect(page.locator('#activity-' + own1 + ' .buddy-extras-pinned-label')).toHaveCount(0);
	await expect(page.locator('.buddy-extras-pinned-label')).toHaveCount(1);

	// Another member sees it first too, without any button.
	const other = await as(B);
	await other.goto(A.url + '/activity/');
	await expect(streamItems(other).first()).toHaveAttribute('id', 'activity-' + own2);
	await expect(other.locator('[data-buddy-extras-action^="pin-"]')).toHaveCount(0);
	// The site stream does not show a profile pin on top.
	await other.goto('/activity/');
	await expect(streamItems(other).first()).not.toHaveAttribute('id', 'activity-' + own2);
});

test('a member who may not pin gets no button; module off leaves the stream as it was', async ({ as }) => {
	const page = await as(B);
	await page.goto('/activity/');
	await expect(page.locator('[data-buddy-extras-action="pin-site"]')).toHaveCount(0);
	await expect(button(page, later, 'profile')).toHaveCount(1); // Their own post.

	php('buddy_extras_pinned_posts_set( (int) $args[0], (int) $args[1], "site", true ); return true;', [ADMIN, toPin]);
	setExtrasModules({ pinned_posts: false });
	try {
		await page.goto('/activity/');
		await expect(streamItems(page).first()).toHaveAttribute('id', 'activity-' + later);
		await expect(page.locator('.buddy-extras-pinned-label')).toHaveCount(0);
		await expect(page.locator('[data-buddy-extras-action^="pin-"]')).toHaveCount(0);
		expect(await page.content(), 'no Pinned Posts script or style').not.toMatch(/pinned-posts\.(js|css)/);
	} finally {
		setExtrasModules({ pinned_posts: true });
		php('buddy_extras_pinned_posts_set( (int) $args[0], (int) $args[1], "site", false ); return true;', [ADMIN, toPin]);
	}
});
