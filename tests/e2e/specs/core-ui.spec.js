// The interface layer (includes/core/ui/, docs/foundation/ui.md) in the
// browser, with the template pack the site uses and a theme that does not
// integrate the plugin (OTHER_THEME), plus Buddy Classic's icon area when the
// pack is Legacy:
//
// - a test-only entry action (fixtures/core-ui-items.php, copied into
//   mu-plugins for the run) under posts and replies: aria-pressed, the
//   pressed label, stored on the server; on entries added by "Load More"
//   and on a post just made;
// - a test-only composer tool: in the toolbar each time the form opens,
//   its onSubmit field reaches the server, onPosted and onReset fire, also
//   for a second post;
// - the Edit button, moved onto the layer, still works end to end.
//
// With a plugin that runs Photos, the test's tool is also checked against its
// "Add Photos", which shares the toolbar. The rest of that button, Album and
// Tag friends are tested there.

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { makeFriends, postUpdate } from '../lib/data.js';
import { photosRun } from '../lib/photos.js';
import { activateTheme, restoreState } from '../lib/state.js';
import { isNouveau, NOT_BUDDY_CLASSIC, openPostForm, themeIsBuddyClassic } from '../lib/pack.js';

const THEME = process.env.OTHER_THEME || 'twentytwentyfour';
const here = path.dirname(fileURLToPath(import.meta.url));
const MU = path.resolve(REPO_DIR, '../../mu-plugins');
const MU_PHP = path.join(MU, 'bc-e2e-core-ui.php');
const MU_JS = path.join(MU, 'bc-e2e-core-ui.js');

let A;
let B;
let C;
const tag = uniq('ui');

function removeFixture() {
	fs.rmSync(MU_PHP, { force: true });
	fs.rmSync(MU_JS, { force: true });
	php('delete_option( "bc_e2e_core_ui" ); return true;');
}

test.beforeAll(() => {
	test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
	[A, B, C] = createMembers(3, 'e2eui');
	makeFriends(A.id, B.id);
	setExtrasModules({ edit_activity: true, edit_activity_access: 'author', edit_activity_updates: true, edit_activity_comments: true, edit_activity_timeout: 0 });
	fs.mkdirSync(MU, { recursive: true });
	fs.copyFileSync(path.join(here, '../fixtures/core-ui-items.php'), MU_PHP);
	fs.copyFileSync(path.join(here, '../fixtures/core-ui-items.js'), MU_JS);
	// Switches the fixture on for an hour (a killed run's copy goes inert).
	php('update_option( "bc_e2e_core_ui", time() + HOUR_IN_SECONDS, false ); return true;');
	activateTheme(THEME);
});

test.afterAll(() => {
	removeFixture();
	restoreState();
	deleteUsers([A && A.id, B && B.id, C && C.id]);
});

const reply = (user, parent, text) => php('return (int) bp_activity_new_comment( array( "activity_id" => $args[1], "parent_id" => $args[1], "content" => $args[2], "user_id" => $args[0] ) );', [user, parent, text]);
const saved = (user) => php('return bc_e2e_core_ui_saved( (int) $args );', user);
const field = (id) => php('return bp_activity_get_meta( (int) $args, "bc_e2e_core_ui" );', id);
const log = (page) => page.evaluate(() => window.bcE2ECoreUi);
// Nouveau prints a reply's buttons in a div.activity-meta too, inside the
// post's entry: the context tells the post's button from its replies'.
const toggleIn = (scope, context = 'activity') => scope.locator('[data-communitykit-action="e2e-toggle"][data-communitykit-context="' + context + '"]');


/** Posts an update through the page's form; returns the new entry's id. */
async function postThroughForm(page, text) {
	await openPostForm(page);
	await page.locator('#whats-new').fill(text);
	await page.locator('#aw-whats-new-submit').click();
	const item = page.locator('#activity-stream li.activity-item', { hasText: text }).first();
	await expect(item).toBeVisible();
	return parseInt((await item.getAttribute('id')).replace('activity-', ''), 10);
}

/** Clicks the test toggle and waits for the server to store it. */
async function clickToggle(page, button) {
	const stored = page.waitForResponse((r) => r.url().includes('admin-ajax.php') && r.request().postData()?.includes('bc_e2e_core_ui_toggle'));
	await button.click();
	await stored;
	// Nouveau's bp-tooltip repeats the label in a ::after while the button
	// is hovered or focused (as on its own Favorite button): leave it.
	await page.mouse.move(0, 0);
	await button.evaluate((b) => b.blur());
}

test('a registered entry action is printed on posts and replies, after the moved buttons, and toggles with aria-pressed', { tag: '@phone' }, async ({ as }) => {
	const post = postUpdate(A.id, 'Toggle post ' + tag);
	const answer = reply(A.id, post, 'Toggle reply ' + tag);
	const page = await as(A);
	await page.goto(A.url + '/');

	const entry = page.locator('#activity-' + post);
	const button = toggleIn(entry);
	await expect(button).toHaveCount(1);
	await expect(button).toHaveAttribute('aria-pressed', 'false');
	await expect(button).toHaveAccessibleName('E2E Save');
	await expect(button).toHaveAttribute('role', 'button');
	if (isNouveau()) {
		// Nouveau's buttons: div.generic-button > a, the icon, the text for screen readers.
		await expect(entry.locator('.activity-meta div.generic-button > a[data-communitykit-action="e2e-toggle"].bp-tooltip .dashicons-star-empty')).toHaveCount(1);
		await expect(button.locator('.bp-screen-reader-text')).toHaveText('E2E Save');
	} else {
		await expect(button).toHaveClass(/\bbutton\b/);
	}
	// After Edit (order 10): the layer sorts by order.
	const after = await entry.locator('.activity-meta').first().evaluate((meta) => {
		const edit = meta.querySelector('.communitykit-edit-button');
		const toggle = meta.querySelector('[data-communitykit-action="e2e-toggle"]');
		return !!edit && !!(edit.compareDocumentPosition(toggle) & Node.DOCUMENT_POSITION_FOLLOWING);
	});
	expect(after, 'the toggle comes after Edit').toBe(true);

	await clickToggle(page, button);
	await expect(button).toHaveAttribute('aria-pressed', 'true');
	await expect(button).toHaveAccessibleName('E2E Saved');
	await expect.poll(() => saved(A.id)).toEqual([post]);

	// The reply's button: a text link in the reply's options.
	const replyButton = toggleIn(page.locator('#acomment-' + answer), 'comment');
	await expect(replyButton).toHaveCount(1);
	await expect(replyButton).toHaveAttribute('data-communitykit-context', 'comment');
	if (isNouveau()) {
		// Like Nouveau's own Reply and Delete: a text link in div.generic-button.
		await expect(page.locator('#acomment-' + answer + ' div.generic-button > a[data-communitykit-action="e2e-toggle"]')).toHaveText('E2E Save');
	}
	await clickToggle(page, replyButton);
	await expect(replyButton).toHaveAttribute('aria-pressed', 'true');
	expect((await log(page)).clicks).toEqual([post + ':activity:true', answer + ':comment:true']);

	// Stored: pressed after a reload; pressing again releases it.
	await page.reload();
	await expect(toggleIn(page.locator('#activity-' + post))).toHaveAttribute('aria-pressed', 'true');
	await expect(toggleIn(page.locator('#acomment-' + answer), 'comment')).toHaveAttribute('aria-pressed', 'true');
	await clickToggle(page, toggleIn(page.locator('#activity-' + post)));
	await expect(toggleIn(page.locator('#activity-' + post))).toHaveAttribute('aria-pressed', 'false');
	await expect.poll(() => saved(A.id)).toEqual([answer]);

	// Others' posts get it too (show allows members); visitors do not.
	const guest = await as(null);
	await guest.goto(A.url + '/');
	await expect(guest.locator('#activity-' + post)).toBeVisible();
	await expect(guest.locator('#activity-stream [data-communitykit-action="e2e-toggle"]')).toHaveCount(0);
});

test('the entry action works on entries added by "Load More" and on a post just made', async ({ as }) => {
	// More posts than a page holds (20): the oldest comes with "Load More".
	const ids = php('$ids = array(); for ( $i = 0; $i < 22; $i++ ) { $ids[] = (int) bp_activity_post_update( array( "user_id" => $args[0], "content" => "Load more " . $i . " " . $args[1] ) ); } return $ids;', [C.id, tag]);
	const oldest = ids[0];
	const page = await as(C);
	await page.goto(C.url + '/');
	await expect(page.locator('#activity-' + ids[21])).toBeVisible();
	await expect(page.locator('#activity-' + oldest)).toHaveCount(0);
	await page.locator('#activity-stream li.load-more a').click();
	const late = page.locator('#activity-' + oldest);
	await expect(late).toBeVisible();
	await clickToggle(page, toggleIn(late));
	await expect(toggleIn(late)).toHaveAttribute('aria-pressed', 'true');

	const fresh = await postThroughForm(page, 'Fresh post ' + tag);
	const freshButton = toggleIn(page.locator('#activity-' + fresh));
	await expect(freshButton).toHaveAttribute('aria-pressed', 'false');
	await clickToggle(page, freshButton);
	await expect(freshButton).toHaveAttribute('aria-pressed', 'true');
	await expect.poll(() => saved(C.id)).toEqual([oldest, fresh]);
});

test('a registered composer tool is in the toolbar each time the form opens; its field reaches the server; onPosted and onReset fire', { tag: '@phone' }, async ({ as }) => {
	test.skip(themeIsBuddyClassic(), NOT_BUDDY_CLASSIC);
	const page = await as(A);
	await page.goto(A.url + '/');
	await openPostForm(page);
	const toolbar = page.locator('#whats-new-form .communitykit-photo-tools');
	const tool = toolbar.locator('[data-communitykit-tool="e2e-tool"]');
	await expect(tool).toBeVisible();
	await expect(tool).toHaveAccessibleName('E2E Tool');
	await expect(toolbar).toHaveCount(1);
	// After the photo uploader (order 10), in the same toolbar, where a plugin runs Photos.
	expect(await toolbar.evaluate((bar, photos) => {
		const pic = bar.querySelector('#whats-new-pic');
		const t = bar.querySelector('[data-communitykit-tool="e2e-tool"]');
		return photos ? !!pic && !!(pic.compareDocumentPosition(t) & Node.DOCUMENT_POSITION_FOLLOWING) : !pic;
	}, photosRun()), 'the tool comes after Add Photos').toBe(true);
	// On a phone the toolbar wraps: the tool stays inside the screen.
	const box = await tool.boundingBox();
	expect(box.x + box.width).toBeLessThanOrEqual(page.viewportSize().width);
	await expect.poll(async () => (await log(page)).openWithTool).toBe(1);

	const first = await postThroughForm(page, 'Composer one ' + tag);
	await expect.poll(async () => (await log(page)).posted).toBe(1);
	let events = await log(page);
	expect(events.submit).toBe(1);
	expect(events.reset).toBe(1);
	expect(events.postedState, 'state kept from onSubmit to onPosted').toEqual([1]);
	expect(field(first), 'the field reached the server').toBe('value-1');

	// The form again (Nouveau builds it anew): the tool is back and opens again.
	await openPostForm(page);
	await expect(page.locator('#whats-new-form [data-communitykit-tool="e2e-tool"]')).toBeVisible();
	await expect.poll(async () => (await log(page)).openWithTool).toBe(2);
	const second = await postThroughForm(page, 'Composer two ' + tag);
	await expect.poll(async () => (await log(page)).posted).toBe(2);
	events = await log(page);
	expect(events.submit).toBe(2);
	expect(events.reset).toBe(2);
	expect(events.postedState).toEqual([1, 2]);
	expect(field(second)).toBe('value-2');
	expect(field(first), 'the first post kept its own value').toBe('value-1');
});

test('the Edit button, moved onto the layer, still opens and closes the form', { tag: '@phone' }, async ({ as }) => {
	const post = postUpdate(A.id, 'Moved buttons ' + tag);
	const page = await as(A);
	await page.goto(A.url + '/');
	const entry = page.locator('#activity-' + post);

	// Edit opens the form in place; Cancel closes it.
	await entry.locator('.activity-meta').first().locator('.communitykit-edit-button').click();
	const form = entry.locator('.communitykit-edit-form');
	await expect(form).toBeVisible();
	await expect(form.locator('textarea')).toHaveValue('Moved buttons ' + tag);
	await form.locator('.communitykit-edit-form__cancel').click();
	await expect(form).toHaveCount(0);
});

test('Buddy Classic: the tools are in the theme\'s icon area, one toolbar per form, and the entry action is printed', async ({ as }) => {
	test.skip(isNouveau(), 'Buddy Classic works with the Legacy pack only');
	test.skip(!php('return wp_get_theme( "buddy-classic" )->exists();'), 'Buddy Classic is not installed');
	activateTheme('buddy-classic');
	try {
		expect(php('return communitykit_theme_integration();')).toBe(true);
		const post = postUpdate(A.id, 'Classic post ' + tag);
		const page = await as(A);
		await page.goto(A.url + '/');
		const icons = page.locator('#whats-new-form #whats-new-icons');
		const pic = photosRun() ? 1 : 0;
		await expect(icons.locator('#whats-new-pic')).toHaveCount(pic);
		await expect(icons.locator('[data-communitykit-tool="e2e-tool"]')).toHaveCount(1);
		await expect(page.locator('#whats-new-form .communitykit-photo-tools'), 'no second toolbar').toHaveCount(0);
		await expect(page.locator('#whats-new-pic')).toHaveCount(pic);
		await expect(toggleIn(page.locator('#activity-' + post))).toHaveCount(1);

		await page.locator('#whats-new').click();
		await page.locator('#whats-new').fill('Classic composer ' + tag);
		await page.locator('#aw-whats-new-submit').click();
		const item = page.locator('#activity-stream li.activity-item', { hasText: 'Classic composer ' + tag }).first();
		await expect(item).toBeVisible();
		const id = parseInt((await item.getAttribute('id')).replace('activity-', ''), 10);
		await expect.poll(async () => (await log(page)).posted).toBe(1);
		expect(field(id)).toBe('value-1');
	} finally {
		activateTheme(THEME);
	}
});
