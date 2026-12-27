// Emoji Picker (includes/emoji/, docs/features/emoji.md) with the active
// theme and template pack: a member opens the picker in the post form with
// the mouse and with the keyboard only, searches, inserts an emoji in the
// middle of the text (the caret stays after it), posts, and the emoji is in
// the stream and in the database; the same in a reply form and in Edit
// Activity's edit box; recently used emoji come first next time; with the
// module off, or a database that cannot keep emoji, there is no button.

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { postUpdate } from '../lib/data.js';
import { photosRun } from '../lib/photos.js';
import { restoreState } from '../lib/state.js';
import { isNouveau, openPostForm } from '../lib/pack.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

const MU_PLUGIN = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-emoji-storage.php');
const ON = { emoji: true, emoji_posts: true, emoji_comments: true, emoji_edit: true, edit_activity: true, edit_activity_access: 'author', edit_activity_updates: true, edit_activity_comments: true, edit_activity_timeout: 0 };

let A; // Writes.
let B; // Wrote the post A replies to.
const tag = uniq('em');

test.beforeAll(() => {
	[A, B] = createMembers(2, 'e2eemo');
	setExtrasModules(ON);
});

test.afterAll(() => {
	if (fs.existsSync(MU_PLUGIN)) {
		fs.unlinkSync(MU_PLUGIN);
	}
	restoreState();
	php('delete_option( "communitykit_emoji_storage" ); return true;');
	deleteUsers([A && A.id, B && B.id]);
});

const directory = () => php('return bp_get_activity_directory_permalink();');
const permalink = (id) => php('return bp_activity_get_permalink( (int) $args );', id);
// BuddyPress saves emoji as HTML entities (wp_encode_emoji on bp_activity_content_before_save).
const stored = (id) => php('wp_cache_delete( (int) $args, "bp_activity" ); return html_entity_decode( stripslashes( ( new BP_Activity_Activity( (int) $args ) )->content ), ENT_QUOTES, "UTF-8" );', id);
const latestBy = (user) => php('global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . buddypress()->activity->table_name . " WHERE user_id = %d AND type = %s ORDER BY id DESC LIMIT 1", $args[0], $args[1] ) );', [user, 'activity_update']);

/** The caret of a text field: [start, end]. */
const caret = (field) => field.evaluate((f) => [f.selectionStart, f.selectionEnd]);

test('the post form: mouse, search, insert in the middle, post', { tag: '@phone' }, async ({ as }) => {
	const page = await as(A);
	await page.goto(directory());
	await openPostForm(page);
	const field = page.locator('#whats-new');
	const text = 'Hello world ' + tag;
	await field.fill(text);
	await field.evaluate((f) => f.setSelectionRange(6, 6));

	const tool = page.locator('#whats-new-form').getByRole('button', { name: 'Add an emoji' });
	await expect(tool).toHaveAttribute('aria-expanded', 'false');
	// The emoji load only when the picker first opens.
	expect(await page.evaluate(() => !!window.communityKitEmojiData)).toBe(false);
	await tool.click();
	const picker = page.getByRole('dialog', { name: 'Emoji' });
	await expect(picker).toBeVisible();
	await expect(tool).toHaveAttribute('aria-expanded', 'true');
	await expect(picker.getByRole('grid')).toBeVisible();
	await expect(picker.getByRole('searchbox', { name: 'Search emoji' })).toBeFocused();

	await picker.getByRole('searchbox', { name: 'Search emoji' }).fill('heart');
	await expect(picker.getByRole('grid', { name: 'Search results' })).toBeVisible();
	await picker.getByRole('button', { name: 'red heart', exact: true }).click();

	await expect(picker).toBeHidden();
	await expect(tool).toHaveAttribute('aria-expanded', 'false');
	await expect(field).toBeFocused();
	await expect(field).toHaveValue('Hello ❤️world ' + tag);
	expect(await caret(field)).toEqual([6 + '❤️'.length, 6 + '❤️'.length]);

	await page.locator('#aw-whats-new-submit').click();
	const entry = page.locator('#activity-stream li.activity-item', { hasText: tag }).first();
	await expect(entry.locator('.activity-inner')).toContainText('Hello ❤️world ' + tag);
	expect(stored(latestBy(A.id))).toBe('Hello ❤️world ' + tag);

	// The form is ready for the next post, and the tool still works.
	await openPostForm(page);
	await page.locator('#whats-new-form').getByRole('button', { name: 'Add an emoji' }).click();
	await expect(picker).toBeVisible();
	// Recently used comes first now.
	await expect(picker.getByRole('button', { name: 'Recently used' })).toHaveAttribute('aria-pressed', 'true');
	await expect(picker.getByRole('grid', { name: 'Recently used' }).getByRole('button', { name: 'red heart', exact: true })).toBeVisible();
	await page.keyboard.press('Escape');
	await expect(picker).toBeHidden();
});

test('the post form by keyboard only: arrows, Enter, Escape', { tag: '@phone' }, async ({ as }) => {
	const page = await as(A);
	await page.goto(directory());
	await openPostForm(page);
	const field = page.locator('#whats-new');
	await field.focus();
	await page.keyboard.type('AB');
	await page.keyboard.press('ArrowLeft');

	const tool = page.locator('#whats-new-form').getByRole('button', { name: 'Add an emoji' });
	await tool.focus();
	await page.keyboard.press('Enter');
	const picker = page.getByRole('dialog', { name: 'Emoji' });
	const search = picker.getByRole('searchbox', { name: 'Search emoji' });
	await expect(search).toBeFocused();
	await expect(picker.getByRole('button', { name: 'Smileys & emotion' })).toHaveAttribute('aria-pressed', 'true');

	// Down into the grid, right one: the second smiley.
	await page.keyboard.press('ArrowDown');
	const grid = picker.getByRole('grid', { name: 'Smileys & emotion' });
	await expect(grid.getByRole('button', { name: 'grinning face', exact: true })).toBeFocused();
	await page.keyboard.press('ArrowRight');
	await expect(grid.getByRole('button', { name: 'beaming face with smiling eyes' })).toBeFocused();
	await expect(grid.getByRole('button', { name: 'beaming face with smiling eyes' })).toHaveAttribute('tabindex', '0');
	await page.keyboard.press('ArrowDown');
	await page.keyboard.press('ArrowUp');
	await expect(grid.getByRole('button', { name: 'beaming face with smiling eyes' })).toBeFocused();
	await page.keyboard.press('Enter');

	await expect(picker).toBeHidden();
	await expect(field).toBeFocused();
	await expect(field).toHaveValue('A😁B');
	expect(await caret(field)).toEqual([1 + '😁'.length, 1 + '😁'.length]);
	await expect(page.getByRole('status').filter({ hasText: 'Inserted beaming face with smiling eyes.' })).toHaveCount(1);

	// Escape closes without inserting and gives the focus back.
	await tool.focus();
	await page.keyboard.press('Enter');
	await expect(search).toBeFocused();
	await page.keyboard.type('zzzzzz');
	await expect(picker.getByText('No emoji found.')).toBeVisible();
	await page.keyboard.press('Escape');
	await expect(picker).toBeHidden();
	await expect(field).toBeFocused();
	await expect(field).toHaveValue('A😁B');
});

test('typing a search before the emoji have arrived', async ({ as }) => {
	const page = await as(A);
	// A slow connection: the emoji data arrives two seconds late.
	await page.route(/assets\/js\/emoji-data\.js/, async (route) => {
		await new Promise((r) => setTimeout(r, 2000));
		await route.continue();
	});
	await page.goto(directory());
	await openPostForm(page);
	await page.locator('#whats-new').fill('Slow ');
	await page.locator('#whats-new-form').getByRole('button', { name: 'Add an emoji' }).click();
	const picker = page.getByRole('dialog', { name: 'Emoji' });
	await expect(picker.getByText('Loading emoji…')).toBeVisible();
	await expect(picker.getByRole('searchbox', { name: 'Search emoji' })).toBeFocused();
	await page.keyboard.type('pizza');
	await expect(picker.getByRole('grid', { name: 'Search results' }).getByRole('button', { name: 'pizza', exact: true })).toBeVisible();
	await picker.getByRole('button', { name: 'pizza', exact: true }).click();
	await expect(page.locator('#whats-new')).toHaveValue('Slow 🍕');
});

test('"sun" finds the sun; a short result list takes only its rows', async ({ as }) => {
	// The data once had no weather and no plants: "sun" found only 😎 🌄 🌅 🌇.
	const page = await as(A);
	await page.goto(directory());
	await openPostForm(page);
	await page.locator('#whats-new-form').getByRole('button', { name: 'Add an emoji' }).click();
	const picker = page.getByRole('dialog', { name: 'Emoji' });
	const search = picker.getByRole('searchbox', { name: 'Search emoji' });
	await expect(search).toBeFocused();
	const grid = picker.locator('.communitykit-emoji__grid');
	await expect(grid.locator('button').first()).toBeVisible();
	const full = (await grid.boundingBox()).height;
	await search.fill('sun');
	const results = picker.getByRole('grid', { name: 'Search results' });
	await expect(results.getByRole('button', { name: 'sun', exact: true })).toHaveAttribute('data-emoji', '☀️');
	await expect(results.getByRole('button', { name: 'sun with face', exact: true })).toBeVisible();
	for (const word of ['rain', 'snowflake', 'rainbow', 'mountain', 'footprints', 'tent']) {
		await search.fill(word);
		await expect(results.locator('button').first(), word).toBeVisible();
	}
	await search.fill('rainbow');
	await expect(results.locator('button')).toHaveCount(1);
	expect((await results.boundingBox()).height, 'one row of results is shorter than a category').toBeLessThan(full / 2);
	await search.fill('');
	await expect(grid.locator('button').first()).toBeVisible();
	expect(Math.round((await grid.boundingBox()).height)).toBe(Math.round(full));
});

test('a reply form gets the button; the emoji is in the reply', { tag: '@phone' }, async ({ as }) => {
	const id = postUpdate(B.id, 'Reply to me ' + tag);
	const page = await as(A);
	await page.goto(permalink(id));
	await page.locator('#acomment-comment-' + id).click();
	const form = page.locator('#ac-form-' + id);
	const field = form.locator('textarea');
	await expect(field).toBeVisible();
	await field.fill('Nice ' + tag);
	await field.evaluate((f) => f.setSelectionRange(4, 4));

	await form.getByRole('button', { name: 'Add an emoji' }).click();
	const picker = page.getByRole('dialog', { name: 'Emoji' });
	await picker.getByRole('searchbox', { name: 'Search emoji' }).fill('thumbs');
	await picker.getByRole('button', { name: 'thumbs up', exact: true }).click();
	await expect(field).toHaveValue('Nice👍 ' + tag);
	await expect(field).toBeFocused();

	await form.locator('[name="ac_form_submit"]').click();
	await expect(page.locator('#activity-' + id + ' .activity-comments')).toContainText('Nice👍 ' + tag);
	const reply = php('global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . buddypress()->activity->table_name . " WHERE item_id = %d AND type = %s ORDER BY id DESC LIMIT 1", $args, "activity_comment" ) );', id);
	expect(stored(reply)).toBe('Nice👍 ' + tag);
});

test('the edit box gets the button; the edited post keeps the emoji', { tag: '@phone' }, async ({ as }) => {
	const id = postUpdate(A.id, 'Edit me ' + tag);
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	await item.getByRole('button', { name: 'Edit', exact: true }).click();
	const form = item.locator('form.communitykit-edit-form');
	const box = form.getByRole('textbox', { name: 'Edit your update' });
	await expect(box).toBeFocused();
	await box.evaluate((f) => f.setSelectionRange(f.value.length, f.value.length));

	await form.getByRole('button', { name: 'Add an emoji' }).click();
	const picker = page.getByRole('dialog', { name: 'Emoji' });
	await picker.getByRole('searchbox', { name: 'Search emoji' }).fill('party popper');
	await picker.getByRole('button', { name: 'party popper', exact: true }).click();
	await expect(box).toHaveValue('Edit me ' + tag + '🎉');
	// Escape in the picker closed only the picker, not the edit box.
	await form.getByRole('button', { name: 'Add an emoji' }).click();
	await expect(picker).toBeVisible();
	await page.keyboard.press('Escape');
	await expect(picker).toBeHidden();
	await expect(form).toBeVisible();

	await form.getByRole('button', { name: 'Save' }).click();
	await expect(item.locator('.activity-inner')).toContainText('Edit me ' + tag + '🎉');
	expect(stored(id)).toBe('Edit me ' + tag + '🎉');
});

test('module off: no button, no script; a database without utf8mb4: no button and a note', async ({ as }) => {
	const id = postUpdate(B.id, 'Plain ' + tag);
	setExtrasModules({ emoji: false });
	try {
		const page = await as(A);
		await page.goto(directory());
		await openPostForm(page);
		await expect(page.locator('#whats-new')).toBeVisible();
		await expect(page.locator('[data-communitykit-tool="emoji"]')).toHaveCount(0);
		expect(await page.locator('script[src*="assets/js/emoji"]').count()).toBe(0);
		expect(await page.locator('link[href*="assets/css/emoji"]').count()).toBe(0);
		await page.goto(permalink(id));
		await page.locator('#acomment-comment-' + id).click();
		await expect(page.locator('#ac-form-' + id + ' textarea')).toBeVisible();
		await expect(page.locator('.communitykit-emoji-button')).toHaveCount(0);
	} finally {
		setExtrasModules({ emoji: true });
	}

	// The database cannot keep emoji (simulated through the module's filter).
	fs.mkdirSync(path.dirname(MU_PLUGIN), { recursive: true });
	fs.writeFileSync(MU_PLUGIN, "<?php\n// Test-only, written and removed by tests/e2e/specs/feature-emoji.spec.js.\nadd_filter( 'communitykit_emoji_storage_ok', '__return_false' );\n");
	try {
		const page = await as(A);
		await page.goto(directory());
		await openPostForm(page);
		await expect(page.locator('#whats-new')).toBeVisible();
		await expect(page.locator('[data-communitykit-tool="emoji"]')).toHaveCount(0);
		await page.goto(permalink(id));
		await page.locator('#acomment-comment-' + id).click();
		await expect(page.locator('#ac-form-' + id + ' textarea')).toBeVisible();
		await expect(page.locator('.communitykit-emoji-button')).toHaveCount(0);

		const admin = await as(1);
		await admin.goto('/wp-admin/options-general.php?page=communitykit&tab=emoji');
		await expect(admin.locator('#communitykit-emoji-storage-note')).toContainText('cannot store emoji');
	} finally {
		fs.unlinkSync(MU_PLUGIN);
	}
});

// The same picker with the Rich Text Editor on: the text is the editor's
// surface (the textarea is hidden and holds the stored form), and the
// picker goes through the text field (communityKit.composer.field()).
test.describe('with the Rich Text Editor on', () => {
	const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';
	test.beforeAll(() => {
		test.skip(!proRuns(), NO_PRO);
		setExtrasModules({ rich_text: true, rich_text_posts: true, rich_text_comments: true, rich_text_edit: true });
	});
	test.afterAll(() => {
		setExtrasModules({ rich_text: false });
	});

	const pick = async (page, form, search, name) => {
		await form.getByRole('button', { name: 'Add an emoji' }).click();
		const picker = page.getByRole('dialog', { name: 'Emoji' });
		await expect(picker).toBeVisible();
		await picker.getByRole('searchbox', { name: 'Search emoji' }).fill(search);
		await picker.getByRole('button', { name, exact: true }).click();
		await expect(picker).toBeHidden();
	};

	test('a reply form with the editor: the emoji lands at the caret, inside the bold text', async ({ as }) => {
		const id = postUpdate(B.id, 'Rich reply to me ' + tag);
		const page = await as(A);
		await page.goto(permalink(id));
		await page.locator('#acomment-comment-' + id).click();
		const form = page.locator('#ac-form-' + id);
		const surface = form.locator('.communitykit-rt-surface');
		await expect(surface).toBeFocused();
		await page.keyboard.type('Nice ' + tag + ' ');
		await page.keyboard.press(MOD + '+b');
		await page.keyboard.type('one');
		await page.keyboard.press('ArrowLeft');

		await pick(page, form, 'thumbs', 'thumbs up');
		await expect(surface).toBeFocused();
		await expect(form.locator('textarea')).toHaveValue('Nice ' + tag + ' <strong>on👍e</strong>');
		// The emoji button and the editor's "?" both stay in the form, the form open.
		await expect(form.getByRole('button', { name: 'Formatting help', exact: true })).toBeVisible();
		await page.keyboard.type('X');
		await expect(form.locator('textarea')).toHaveValue('Nice ' + tag + ' <strong>on👍Xe</strong>');

		await form.locator('[name="ac_form_submit"]').click();
		await expect(page.locator('#activity-' + id + ' .activity-comments strong')).toHaveText('on👍Xe');
		const reply = php('global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . buddypress()->activity->table_name . " WHERE item_id = %d AND type = %s ORDER BY id DESC LIMIT 1", $args, "activity_comment" ) );', id);
		expect(stored(reply)).toBe('Nice ' + tag + ' <strong>on👍Xe</strong>');
	});

	test('the edit box with the editor: the emoji goes into the formatted text; Escape in the picker keeps the box', async ({ as }) => {
		const id = postUpdate(A.id, 'Edit <strong>rich</strong> ' + tag);
		const page = await as(A);
		await page.goto(permalink(id));
		const item = page.locator('#activity-' + id);
		await item.getByRole('button', { name: 'Edit', exact: true }).click();
		const form = item.locator('form.communitykit-edit-form');
		const surface = form.locator('.communitykit-rt-surface');
		await expect(surface.locator('strong')).toHaveText('rich');
		// The caret inside the bold word, after "ri".
		await surface.evaluate((el) => {
			el.focus();
			const text = el.querySelector('strong').firstChild;
			const range = document.createRange();
			range.setStart(text, 2);
			range.collapse(true);
			const sel = window.getSelection();
			sel.removeAllRanges();
			sel.addRange(range);
		});

		await pick(page, form, 'party popper', 'party popper');
		await expect(surface).toBeFocused();
		await expect(form.locator('textarea')).toHaveValue('Edit <strong>ri🎉ch</strong> ' + tag);
		await form.getByRole('button', { name: 'Add an emoji' }).click();
		const picker = page.getByRole('dialog', { name: 'Emoji' });
		await expect(picker).toBeVisible();
		await page.keyboard.press('Escape');
		await expect(picker).toBeHidden();
		await expect(form).toBeVisible();

		await form.getByRole('button', { name: 'Save' }).click();
		await expect(item.locator('.activity-inner strong')).toHaveText('ri🎉ch');
		expect(stored(id)).toBe('Edit <strong>ri🎉ch</strong> ' + tag);
	});

	test('an emoji in the middle of bold text, at the caret; the caret stays after it', async ({ as }) => {
		const page = await as(A);
		await page.goto(directory());
		const surface = page.locator('#whats-new-form .communitykit-rt-surface');
		await expect(surface).toBeVisible();
		await surface.click();
		await page.keyboard.type('Rich ' + tag + ' ');
		await page.keyboard.press(MOD + '+b');
		await page.keyboard.type('bold');
		await page.keyboard.press('ArrowLeft');
		await page.keyboard.press('ArrowLeft');

		const tool = page.locator('#whats-new-form').getByRole('button', { name: 'Add an emoji' });
		await tool.click();
		const picker = page.getByRole('dialog', { name: 'Emoji' });
		await expect(picker).toBeVisible();
		await picker.getByRole('searchbox', { name: 'Search emoji' }).fill('heart');
		await picker.getByRole('button', { name: 'red heart', exact: true }).click();
		await expect(picker).toBeHidden();
		await expect(surface).toBeFocused();
		await expect(page.locator('#whats-new')).toHaveValue('Rich ' + tag + ' <strong>bo❤️ld</strong>');
		// The caret is right after the emoji, inside the bold text.
		await page.keyboard.type('X');
		await expect(page.locator('#whats-new')).toHaveValue('Rich ' + tag + ' <strong>bo❤️Xld</strong>');

		// Escape from a second picker puts the caret back where it was.
		await tool.click();
		await expect(picker).toBeVisible();
		await page.keyboard.press('Escape');
		await expect(picker).toBeHidden();
		await expect(surface).toBeFocused();
		await page.keyboard.type('Y');
		await expect(page.locator('#whats-new')).toHaveValue('Rich ' + tag + ' <strong>bo❤️XYld</strong>');

		await page.locator('#aw-whats-new-submit').click();
		const entry = page.locator('#activity-stream li.activity-item', { hasText: tag }).first();
		await expect(entry.locator('.activity-inner strong')).toHaveText('bo❤️XYld');
		expect(stored(latestBy(A.id))).toBe('Rich ' + tag + ' <strong>bo❤️XYld</strong>');
	});
});

test('the tools of the post form and the emoji button of reply and edit forms look like the pack\'s buttons beside them', { tag: '@phone' }, async ({ as }) => {
	// Buddy Classic styles the tools itself (its own suite has the pictures).
	const flavour = php('return communitykit_ui_flavour();');
	setExtrasModules({ ...ON, polls: true, gifs: true, gifs_api_key: 'E2eTestKey' });
	try {
		const look = (locator) => locator.evaluate((el) => {
			const c = getComputedStyle(el);
			return { border: c.borderTopWidth + ' ' + c.borderTopStyle + ' ' + c.borderTopColor, background: c.backgroundColor, color: c.color, textDecoration: c.textDecorationLine };
		});
		const page = await as(A);
		await page.goto(directory());
		await openPostForm(page);
		const form = page.locator('#whats-new-form');
		const tools = form.locator('#whats-new-pic, .communitykit-composer-tool');
		// Emoji, with CommunityKit Pro GIF and poll, and the photo button of the plugin that runs Photos.
		const photos = photosRun();
		const count = 1 + (proRuns() ? 2 : 0) + (photos ? 1 : 0);
		await expect(tools).toHaveCount(count);
		const tags = await tools.evaluateAll((els) => els.map((el) => el.tagName));
		expect(tags).toEqual(Array(count).fill('legacy' === flavour ? 'A' : 'BUTTON'));

		if ('legacy' === flavour) {
			const submit = form.locator('#aw-whats-new-submit');
			await page.mouse.move(0, 0);
			for (let i = 0; i < count; i++) {
				expect(await look(tools.nth(i)), 'tool ' + i + ' vs Post Update').toEqual(await look(submit));
			}
			// Enter and Space press a link as they press a button, and the page stays where it is.
			const emoji = form.getByRole('button', { name: 'Add an emoji' });
			for (const key of ['Enter', ' ']) {
				await emoji.focus();
				await page.keyboard.press(key);
				await expect(page.getByRole('dialog', { name: 'Emoji' })).toBeVisible();
				await page.keyboard.press('Escape');
				await expect(page.getByRole('dialog', { name: 'Emoji' })).toBeHidden();
				await expect(form.locator('#whats-new')).toBeFocused();
			}
			if (photos) {
				const chooser = page.waitForEvent('filechooser');
				await page.locator('#whats-new-pic').focus();
				await page.keyboard.press(' ');
				await chooser;
			}
			expect(new URL(page.url()).hash).toBe('');
		}

		// The reply form and the edit box.
		const post = postUpdate(A.id, 'Looks ' + tag);
		await page.goto(permalink(post));
		const item = page.locator('#activity-' + post);
		await item.locator('.acomment-reply').first().click();
		const reply = page.locator('#ac-form-' + post);
		const submit = reply.locator('[name="ac_form_submit"]');
		await expect(submit).toBeVisible();
		await item.locator('.communitykit-edit-button').first().click();
		const edit = item.locator('.communitykit-edit-form');
		await expect(edit).toBeVisible();
		for (const [where, box] of [['reply form', reply], ['edit box', edit]]) {
			const button = box.getByRole('button', { name: 'Add an emoji' });
			await expect(button).toBeVisible();
			expect(await button.evaluate((el) => el.tagName), where).toBe('legacy' === flavour ? 'A' : 'BUTTON');
			if ('legacy' === flavour) {
				await page.mouse.move(0, 0);
				expect(await look(button), where + ': emoji vs Post').toEqual(await look(submit));
				await button.focus();
				await page.keyboard.press(' ');
				await expect(page.getByRole('dialog', { name: 'Emoji' })).toBeVisible();
				await page.keyboard.press('Escape');
			}
		}
	} finally {
		restoreState();
		setExtrasModules(ON);
	}
});

test('with the Rich Text Editor\'s tidy tools layout the tools stay the buttons it styles', async ({ as }) => {
	test.skip(isNouveau(), 'Only bp-legacy\'s own place for the tools changed');
	test.skip(!proRuns(), NO_PRO);
	setExtrasModules({ ...ON, rich_text: true, rich_text_tools_layout: true });
	try {
		const page = await as(A);
		await page.goto(directory());
		const tags = await page.locator('#whats-new-form').locator('#whats-new-pic, .communitykit-composer-tool').evaluateAll((els) => els.map((el) => el.tagName));
		expect(tags).toEqual(Array(photosRun() ? 2 : 1).fill('BUTTON'));
	} finally {
		restoreState();
		setExtrasModules(ON);
	}
});
