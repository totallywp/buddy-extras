// Mentions (includes/mentions/, docs/features/mentions.md) with the active
// theme and template pack: typing @ and the start of a name in the post
// form, a reply form and Edit Activity's edit box opens a list of members
// (a combobox and listbox, announced), with avatars and both names; the
// keyboard (or a tap) inserts the mention name; the posted mention is a link
// and the member is notified; a blocked member is never in the list; with
// the module off, the page is as before (no script, no combobox).

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { makeFriends, postUpdate } from '../lib/data.js';
import { restoreState } from '../lib/state.js';
import { openPostForm } from '../lib/pack.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

const ON = { mentions: true, mentions_pool: 'grouped', mentions_min_chars: 1, mentions_limit: 10, privacy: true, edit_activity: true, edit_activity_access: 'author', edit_activity_updates: true, edit_activity_comments: true, edit_activity_timeout: 0 };

let A; // Writes.
let M; // A's friend, to be mentioned.
let X; // Blocked by A; the same first name.
const tag = uniq('mn');
// A first name nobody else on the site has, with an accent to fold.
const first = 'Ålmq' + tag.slice(-4);
const typed = 'almq' + tag.slice(-4).slice(0, 1);

test.beforeAll(() => {
	[A, M, X] = createMembers(3, 'e2emen');
	const name = (user, display) => php('wp_update_user( array( "ID" => (int) $args[0], "display_name" => $args[1] ) ); if ( function_exists( "xprofile_set_field_data" ) ) { xprofile_set_field_data( 1, (int) $args[0], $args[1] ); } return true;', [user.id, display]);
	name(M, first + ' Mentioned');
	name(X, first + ' Blocked');
	makeFriends(A.id, M.id);
	setExtrasModules(ON);
	php('return communitykit_privacy_add( (int) $args[0], (int) $args[1], "block" );', [A.id, X.id]);
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id, M && M.id, X && X.id]);
});

const directory = () => php('return bp_get_activity_directory_permalink();');
const permalink = (id) => php('return bp_activity_get_permalink( (int) $args );', id);
const mentionsOf = (user) => php('return count( BP_Notifications_Notification::get( array( "user_id" => (int) $args, "component_name" => "activity", "component_action" => "new_at_mention" ) ) );', user);

/**
 * Types "@<typed>" into a field and checks the list: a combobox for a
 * listbox with M (avatar, display name, mention name) and not X, the first
 * option active, the count announced.
 */
async function openList(page, field) {
	await field.pressSequentially(' @' + typed, { delay: 40 });
	const list = page.getByRole('listbox', { name: 'Members to mention' });
	await expect(list).toBeVisible();
	await expect(field).toHaveAttribute('role', 'combobox');
	await expect(field).toHaveAttribute('aria-expanded', 'true');
	await expect(field).toHaveAttribute('aria-autocomplete', 'list');
	await expect(field).toHaveAttribute('aria-controls', 'communitykit-mentions-list');

	const option = list.getByRole('option', { name: new RegExp(first + ' Mentioned') });
	await expect(option).toBeVisible();
	await expect(option).toContainText('@' + M.slug);
	await expect(option.locator('img')).toHaveAttribute('src', /\S/);
	await expect(list.getByRole('group', { name: 'Friends' })).toContainText(first + ' Mentioned');
	await expect(list.getByText(first + ' Blocked')).toHaveCount(0);
	await expect(option).toHaveAttribute('aria-selected', 'true');
	await expect(field).toHaveAttribute('aria-activedescendant', await option.getAttribute('id'));
	await expect(page.getByRole('status').filter({ hasText: /1 member found/ })).toHaveCount(1);
	return { list, option };
}

test('the post form: the list by keyboard, the posted mention is a link and notifies', { tag: '@phone' }, async ({ as }) => {
	const before = mentionsOf(M.id);
	const page = await as(A);
	await page.goto(directory());
	await openPostForm(page);
	const field = page.locator('#whats-new');
	await field.click();
	await field.fill('Hello ' + tag);
	await field.press('End');

	const { list } = await openList(page, field);
	// Down wraps round the one option; Enter inserts, it does not post.
	await page.keyboard.press('ArrowDown');
	await page.keyboard.press('Enter');
	await expect(list).toBeHidden();
	await expect(field).toHaveAttribute('aria-expanded', 'false');
	await expect(field).toHaveValue('Hello ' + tag + ' @' + M.slug + ' ');
	await expect(field).toBeFocused();

	await page.locator('#aw-whats-new-submit').click();
	const entry = page.locator('#activity-stream li.activity-item', { hasText: tag }).first();
	await expect(entry.locator('.activity-inner a', { hasText: '@' + M.slug })).toHaveAttribute('href', new RegExp(M.slug));
	expect(mentionsOf(M.id)).toBe(before + 1);
});

test('a reply form: a tap inserts; Escape closes only the list', { tag: '@phone' }, async ({ as }) => {
	const id = postUpdate(M.id, 'Reply to me ' + tag);
	const page = await as(A);
	await page.goto(permalink(id));
	await page.locator('#acomment-comment-' + id).click();
	const form = page.locator('#ac-form-' + id);
	const field = form.locator('textarea');
	await expect(field).toBeVisible();
	await field.fill('Thanks');

	const { list, option } = await openList(page, field);
	await page.keyboard.press('Escape');
	await expect(list).toBeHidden();
	await expect(form).toBeVisible();
	await expect(field).toHaveValue('Thanks @' + typed);

	// The same term again (Backspace, the letter): the list is back, from the cache.
	await page.keyboard.press('Backspace');
	await field.pressSequentially(typed.slice(-1));
	await expect(list).toBeVisible();
	await option.click();
	await expect(field).toHaveValue(new RegExp('@' + M.slug + ' $'));
	await field.pressSequentially(tag);
	await form.locator('[name="ac_form_submit"]').click();
	await expect(page.locator('#activity-' + id + ' .activity-comments a', { hasText: '@' + M.slug })).toBeVisible();
});

test('the edit box: Enter inserts and keeps the box open; the saved post links the mention', { tag: '@phone' }, async ({ as }) => {
	const id = postUpdate(A.id, 'Edit me ' + tag);
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	await item.getByRole('button', { name: 'Edit', exact: true }).click();
	const form = item.locator('form.communitykit-edit-form');
	const box = form.locator('textarea');
	await expect(box).toBeFocused();
	await expect(box).toHaveValue('Edit me ' + tag);
	await box.evaluate((f) => f.setSelectionRange(f.value.length, f.value.length));

	await openList(page, box);
	await page.keyboard.press('Enter');
	await expect(box).toHaveValue('Edit me ' + tag + ' @' + M.slug + ' ');
	await expect(form).toBeVisible();
	// A second list, then Escape: the list closes, the box stays.
	await openList(page, box);
	await page.keyboard.press('Escape');
	await expect(form).toBeVisible();
	await box.fill('Edit me ' + tag + ' @' + M.slug);

	await form.getByRole('button', { name: 'Save' }).click();
	await expect(item.locator('.activity-inner a', { hasText: '@' + M.slug })).toBeVisible();
});

test('the endpoint refuses a forged request and logged-out visitors', async ({ as }) => {
	const page = await as(A);
	await page.goto(directory());
	const forged = await page.evaluate(async () => {
		const r = await fetch(window.communityKitMentions.ajaxUrl + '?action=communitykit_mentions&_wpnonce=nope&term=a', { credentials: 'same-origin' });
		return r.status;
	});
	expect(forged).toBe(403);
	const fine = await page.evaluate(async (term) => {
		const c = window.communityKitMentions;
		const r = await fetch(c.ajaxUrl + '?action=communitykit_mentions&_wpnonce=' + c.nonce + '&term=' + encodeURIComponent(term), { credentials: 'same-origin' });
		return r.json();
	}, typed);
	expect(fine.success).toBe(true);
	expect(fine.data.map((i) => i.mention)).toEqual([M.slug]);
	expect(Object.keys(fine.data[0]).sort()).toEqual(['avatar', 'group', 'mention', 'name']);
	// Without the cookies (a visitor): WordPress has no handler for it at all.
	const visitor = await page.evaluate(async (term) => {
		const c = window.communityKitMentions;
		const r = await fetch(c.ajaxUrl + '?action=communitykit_mentions&_wpnonce=' + c.nonce + '&term=' + encodeURIComponent(term), { credentials: 'omit' });
		return [r.status, await r.text()];
	}, typed);
	expect(visitor).toEqual([400, '0']);
});

test('module off: the page is as before', async ({ as }) => {
	setExtrasModules({ mentions: false });
	try {
		const page = await as(A);
		await page.goto(directory());
		await openPostForm(page);
		const field = page.locator('#whats-new');
		await expect(field).toBeVisible();
		await field.click();
		await field.pressSequentially('@' + typed);
		expect(await page.locator('script[src*="assets/js/mentions"]').count()).toBe(0);
		expect(await page.locator('link[href*="assets/css/mentions"]').count()).toBe(0);
		await expect(page.locator('#communitykit-mentions-list')).toHaveCount(0);
		expect(await field.getAttribute('role')).toBeNull();
	} finally {
		setExtrasModules({ mentions: true });
	}
});

// With the Rich Text Editor on: the member types in the editor's surface,
// Mentions read it through the text field (communityKit.composer.field()).
test.describe('with the Rich Text Editor on', () => {
	test.beforeAll(() => {
		test.skip(!proRuns(), NO_PRO);
		setExtrasModules({ rich_text: true, rich_text_posts: true, rich_text_comments: true, rich_text_edit: true });
	});
	test.afterAll(() => {
		setExtrasModules({ rich_text: false, mentions: true });
	});
	const surfaceOf = (page) => page.locator('#whats-new-form .communitykit-rt-surface');

	test('a reply form with the editor: Enter inserts the mention and does not send or fold the form', async ({ as }) => {
		const id = postUpdate(M.id, 'Rich reply to me ' + tag);
		const page = await as(A);
		await page.goto(permalink(id));
		await page.locator('#acomment-comment-' + id).click();
		const form = page.locator('#ac-form-' + id);
		const surface = form.locator('.communitykit-rt-surface');
		await expect(surface).toBeFocused();
		await page.keyboard.type('Thanks');

		const { list } = await openList(page, surface);
		await page.keyboard.press('Escape');
		await expect(list).toBeHidden();
		await expect(form).toBeVisible();
		await expect(surface).toBeFocused();
		await page.keyboard.press('Backspace');
		await surface.pressSequentially(typed.slice(-1));
		await expect(list).toBeVisible();
		await page.keyboard.press('Enter');
		await expect(list).toBeHidden();
		await expect(form).toBeVisible();
		await expect(form.locator('textarea')).toHaveValue(new RegExp('^Thanks @' + M.slug + '\\s?$'));
		await page.keyboard.type(tag);
		await form.locator('[name="ac_form_submit"]').click();
		await expect(page.locator('#activity-' + id + ' .activity-comments a', { hasText: '@' + M.slug })).toBeVisible();
	});

	test('the edit box with the editor: Enter inserts and keeps the box open; the saved post links the mention', async ({ as }) => {
		const id = postUpdate(A.id, 'Edit <em>rich</em> ' + tag);
		const page = await as(A);
		await page.goto(permalink(id));
		const item = page.locator('#activity-' + id);
		await item.getByRole('button', { name: 'Edit', exact: true }).click();
		const form = item.locator('form.communitykit-edit-form');
		const surface = form.locator('.communitykit-rt-surface');
		await expect(surface.locator('em')).toHaveText('rich');
		await surface.evaluate((el) => {
			el.focus();
			const sel = window.getSelection();
			sel.selectAllChildren(el);
			sel.collapseToEnd();
		});

		await openList(page, surface);
		await page.keyboard.press('Enter');
		await expect(form).toBeVisible();
		await expect(form.locator('textarea')).toHaveValue(new RegExp('^Edit <em>rich</em> ' + tag + ' @' + M.slug + '\\s?$'));
		await form.getByRole('button', { name: 'Save' }).click();
		await expect(item.locator('.activity-inner a', { hasText: '@' + M.slug })).toBeVisible();
		await expect(item.locator('.activity-inner em')).toHaveText('rich');
	});

	test('a mention chosen in a list item: Enter inserts without a new item; posted, it is a link', async ({ as }) => {
		const page = await as(A);
		await page.goto(directory());
		const surface = surfaceOf(page);
		await expect(surface).toBeVisible();
		await surface.click();
		await page.keyboard.type(tag);
		await page.keyboard.press('Enter');
		await page.keyboard.type('- Hi');
		await expect(surface.locator('ul > li')).toHaveCount(1);

		const { list } = await openList(page, surface);
		// The list opens under the caret, not under the whole box.
		const caretBottom = await surface.evaluate(() => {
			const r = window.getSelection().getRangeAt(0).getClientRects()[0];
			return r ? r.bottom : 0;
		});
		const listTop = (await list.boundingBox()).y;
		expect(Math.abs(listTop - caretBottom)).toBeLessThan(12);

		await page.keyboard.press('Enter');
		await expect(list).toBeHidden();
		await expect(surface).toHaveAttribute('aria-expanded', 'false');
		await expect(surface).toBeFocused();
		// Enter went to the list: still one item, the mention in it.
		await expect(surface.locator('ul > li')).toHaveCount(1);
		await expect(page.locator('#whats-new')).toHaveValue(new RegExp('<li>Hi @' + M.slug + '\\s?</li>'));
		await page.keyboard.type('!');
		await expect(page.locator('#whats-new')).toHaveValue(new RegExp('<li>Hi @' + M.slug + ' !</li>'));

		await page.locator('#aw-whats-new-submit').click();
		const entry = page.locator('#activity-stream li.activity-item', { hasText: tag }).first();
		await expect(entry.locator('.activity-inner li a', { hasText: '@' + M.slug })).toHaveAttribute('href', new RegExp(M.slug));
	});

	test('Escape closes only the list; the text keeps its formatting', async ({ as }) => {
		const page = await as(A);
		await page.goto(directory());
		const surface = surfaceOf(page);
		await surface.click();
		await page.keyboard.type('Esc ' + tag);
		const { list } = await openList(page, surface);
		await page.keyboard.press('Escape');
		await expect(list).toBeHidden();
		await expect(surface).toBeFocused();
		await expect(page.locator('#aw-whats-new-submit')).toBeEnabled();
		await expect(page.locator('#whats-new')).toHaveValue('Esc ' + tag + ' @' + typed);
	});

	// Our module off: BuddyPress's own At.js list stays on the hidden
	// textarea, which never gets the keys, so it does not open on the
	// surface (the fallback chosen, docs/features/mentions.md); a typed
	// @name still becomes a mention when BuddyPress saves the post.
	test('Mentions off: no list from BuddyPress on the surface; a typed @name is still linked', async ({ as }) => {
		setExtrasModules({ mentions: false });
		const page = await as(A);
		await page.goto(directory());
		const surface = surfaceOf(page);
		await surface.click();
		await page.keyboard.type('Typed ' + tag + ' @' + M.slug.slice(0, 3));
		await page.waitForTimeout(600);
		await expect(page.locator('.atwho-view:visible')).toHaveCount(0);
		await expect(page.locator('#communitykit-mentions-list')).toHaveCount(0);
		await page.keyboard.type(M.slug.slice(3) + ' ');
		await page.locator('#aw-whats-new-submit').click();
		const entry = page.locator('#activity-stream li.activity-item', { hasText: tag }).first();
		await expect(entry.locator('.activity-inner a', { hasText: '@' + M.slug })).toBeVisible();
	});
});
