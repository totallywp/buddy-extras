// Edit Activity's buttons take the template pack's look: with a theme that does not integrate the plugin (OTHER_THEME), the Edit
// button under a post looks like its neighbour Favorite (bp-legacy: the
// pack's bordered button; Nouveau: an icon, a pencil, named "Edit"), under a
// reply like the reply's Delete, and the edit form's Save and Cancel like
// the reply form's Post and Cancel. The links still work as buttons (Space,
// aria-expanded), Save still saves, also with the Rich Text Editor on. With Buddy Classic the markup stays the `<button>`s the
// theme styles (its look is checked in the theme's own suite).
//
// Where another plugin runs Photos, its button (PHOTO_BUTTON) stands in the edit form
// too, and the room around the form is checked with it. What Edit Activity
// does is tested in editing.spec.js.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { createGroup, postUpdate } from '../lib/data.js';
import { PHOTO_BUTTON, photosRun } from '../lib/photos.js';
import { activateTheme, restoreState } from '../lib/state.js';
import { isNouveau } from '../lib/pack.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

test.describe('Edit Activity\'s buttons', () => {
	// A default theme without a BuddyPress companion stylesheet (BuddyPress
	// restyles the packs for Twenty Twenty-Four: words instead of Nouveau's
	// icons, its own reply-form buttons), so the packs' own look is compared.
	const THEME = process.env.LOOK_THEME || 'twentytwentyfive';
	const MODULES = { edit_activity: true, edit_activity_access: 'author', edit_activity_updates: true, edit_activity_comments: true, edit_activity_timeout: 0, rich_text: false };

	let M;
	const tag = uniq('eab');

	test.beforeAll(() => {
		test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
		[M] = createMembers(1, 'e2eeab');
		setExtrasModules(MODULES);
		activateTheme(THEME);
	});

	test.afterAll(() => {
		restoreState();
		deleteUsers([M && M.id]);
	});

	const permalink = (id) => php('return bp_activity_get_permalink( (int) $args );', id);
	const stored = (id) => php('wp_cache_delete( (int) $args, "bp_activity" ); return ( new BP_Activity_Activity( (int) $args ) )->content;', id);
	const replyTo = (post, text) => php('return (int) bp_activity_new_comment( array( "activity_id" => $args[0], "parent_id" => $args[0], "content" => $args[1], "user_id" => $args[2] ) );', [post, text, M.id]);

	/** A post by A with a reply by A; returns [post, reply]. */
	function seed(text) {
		const post = postUpdate(M.id, text + ' ' + tag);
		return [post, replyTo(post, 'Reply to ' + text + ' ' + tag)];
	}

	/** What makes a button look like it does: the computed style that matters, and its height. */
	function look(locator) {
		return locator.evaluate((el) => {
			const c = getComputedStyle(el);
			return {
				border: c.borderTopWidth + ' ' + c.borderTopStyle + ' ' + c.borderTopColor,
				background: c.backgroundColor,
				color: c.color,
				fontSize: c.fontSize,
				fontFamily: c.fontFamily,
				textDecoration: c.textDecorationLine,
				height: el.getBoundingClientRect().height,
			};
		});
	}

	/** The look without the height, and the height apart (equal within 1 px). */
	async function expectSameLook(mine, theirs, what, ignore = []) {
		// The pointer rests where it last clicked: not on one of the two (hover looks).
		await mine.page().mouse.move(0, 0);
		const a = await look(mine);
		const b = await look(theirs);
		if (!ignore.includes('height')) {
			expect(Math.abs(a.height - b.height), what + ': height ' + a.height + ' vs ' + b.height).toBeLessThanOrEqual(1);
		}
		for (const key of ['height', ...ignore]) {
			delete a[key];
			delete b[key];
		}
		expect(a, what).toEqual(b);
	}

	test('the Edit button looks like its neighbours, under a post and under a reply, and presses with Space', { tag: '@phone' }, async ({ as }) => {
		const [post, reply] = seed('Neighbours');
		const page = await as(M);
		await page.goto(permalink(post));
		const meta = page.locator('#activity-' + post + ' .activity-meta').first();
		const edit = meta.locator('.buddy-extras-edit-button');
		const favorite = meta.locator('.fav, .unfav').first();
		await expect(edit).toHaveCount(1);
		await expect(edit).toHaveAccessibleName('Edit');
		await expect(edit).toHaveAttribute('role', 'button');
		await expect(edit).toHaveAttribute('aria-expanded', 'false');
		await expectSameLook(edit, favorite, 'Edit vs Favorite');

		if (isNouveau()) {
			// An icon like Nouveau's own, a pencil (dashicons-edit), the word only for screen readers and as the tooltip.
			await expect(meta.locator('div.generic-button > a.buddy-extras-edit-button.bp-tooltip')).toHaveCount(1);
			await expect(edit).toHaveAttribute('data-bp-tooltip', 'Edit');
			const icon = await edit.evaluate((el) => { const b = getComputedStyle(el, '::before'); return { content: b.content, font: b.fontFamily }; });
			const favIcon = await favorite.evaluate((el) => getComputedStyle(el, '::before').fontFamily);
			expect([...icon.content].map((c) => c.codePointAt(0).toString(16)), 'the pencil, dashicons-edit').toEqual(['22', 'f464', '22']);
			expect(icon.font).toBe(favIcon);
			// The word is only for screen readers (the pack's clipped 1 px text).
			expect((await edit.locator('.bp-screen-reader-text').boundingBox()).width, 'no visible word').toBeLessThanOrEqual(1);
		} else {
			await expect(edit).toHaveClass(/\bbutton\b/);
			await expect(edit).toHaveText('Edit');
		}

		// Under a reply: like the reply's Delete (a text link in both packs, bordered in Nouveau).
		const options = page.locator('#acomment-' + reply);
		const replyEdit = options.locator('.buddy-extras-edit-button').first();
		await expect(replyEdit).toHaveText('Edit');
		await expect(replyEdit).toHaveAccessibleName('Edit');
		await expectSameLook(replyEdit, options.locator('.acomment-delete').first(), 'reply Edit vs reply Delete');

		// Still a button by keyboard: Space opens the form, Escape closes it and focus returns.
		await edit.focus();
		await page.keyboard.press(' ');
		const form = page.locator('#activity-' + post + ' .buddy-extras-edit-form');
		await expect(form).toBeVisible();
		await expect(edit).toHaveAttribute('aria-expanded', 'true');
		await page.keyboard.press('Escape');
		await expect(form).toHaveCount(0);
		await expect(edit).toBeFocused();
		await expect(edit).toHaveAttribute('aria-expanded', 'false');
	});

	test('the edit form\'s Save and Cancel look like the reply form\'s Post and Cancel; Save saves', { tag: '@phone' }, async ({ as }) => {
		const [post, reply] = seed('Form buttons');
		const page = await as(M);
		await page.goto(permalink(post));
		const item = page.locator('#activity-' + post);

		// The pack's reply form, opened as a member opens it.
		await item.locator('.activity-meta .acomment-reply').first().click();
		const replyForm = page.locator('#ac-form-' + post);
		await expect(replyForm).toBeVisible();
		const postButton = replyForm.locator('input[name="ac_form_submit"]');
		const replyCancel = replyForm.locator('.ac-reply-cancel');
		const size = ['height', 'fontSize'];

		for (const [what, editButton] of [['post', item.locator('.activity-meta .buddy-extras-edit-button').first()], ['reply', page.locator('#acomment-' + reply + ' .buddy-extras-edit-button').first()]]) {
			await editButton.click();
			const form = page.locator('.buddy-extras-edit-form');
			await expect(form).toBeVisible();
			await expect(form).toHaveClass(isNouveau() ? /buddy-extras-edit-form--nouveau/ : /buddy-extras-edit-form--legacy/);
			await expect(form.getByRole('button', { name: 'Save' })).toBeVisible();
			await expectSameLook(form.locator('.buddy-extras-edit-form__save'), postButton, what + ': Save vs Post', what === 'reply' && isNouveau() ? size : []);
			// Not the colour: bp-legacy greys all the text of its reply form
			// (div.ac-reply-content), and a link there inherits it with some
			// themes; the edit form keeps the theme's colours, no fixed grey.
			await expectSameLook(form.locator('.buddy-extras-edit-form__cancel'), replyCancel, what + ': Cancel vs Cancel', isNouveau() ? (what === 'reply' ? size : []) : ['color', 'border', ...size]);
			// The size is that of what stands beside it: Cancel as Save, and
			// in a reply with Nouveau all of them as the reply's own text.
			expect((await look(form.locator('.buddy-extras-edit-form__cancel'))).fontSize, what + ': Cancel as large as Save').toBe((await look(form.locator('.buddy-extras-edit-form__save'))).fontSize);
			await expect(form.getByRole('button', { name: PHOTO_BUTTON })).toHaveCount(photosRun() ? 1 : 0);
			await form.getByRole('button', { name: 'Cancel' }).click();
			await expect(form).toHaveCount(0);
		}

		// Save (an input in both packs) still sends the form.
		await item.locator('.activity-meta .buddy-extras-edit-button').first().click();
		const form = item.locator('.buddy-extras-edit-form');
		await form.locator('textarea').fill('Saved with the pack button ' + tag);
		await form.getByRole('button', { name: 'Save' }).click();
		await expect(form).toHaveCount(0);
		await expect(item.locator('.activity-inner')).toContainText('Saved with the pack button ' + tag);
		expect(stored(post)).toContain('Saved with the pack button ' + tag);
	});

	/**
	 * The edit form of a reply and of a post stands where the text was, with
	 * room at the end, padding in its text field and air between its buttons:
	 * Save and Cancel, and its button above them where a plugin runs Photos.
	 */
	async function expectRoom(page, item, text, openForm, where) {
		const before = await text.evaluate((el) => ({ left: el.getBoundingClientRect().left, font: getComputedStyle(el).fontFamily }));
		await openForm();
		const form = item.locator('.buddy-extras-edit-form').first();
		await expect(form).toBeVisible();
		const photos = form.locator('.buddy-extras-uploader__button');
		await expect(photos).toHaveCount(photosRun() ? 1 : 0);
		const now = await form.evaluate((el) => {
			const field = el.querySelector('.buddy-extras-edit-form__text');
			const rect = (node) => node.getBoundingClientRect();
			const style = getComputedStyle(field);
			const button = el.querySelector('.buddy-extras-uploader__button');
			const add = button && rect(button);
			const save = rect(el.querySelector('.buddy-extras-edit-form__save'));
			const cancel = rect(el.querySelector('.buddy-extras-edit-form__cancel'));
			return {
				left: rect(field).left,
				lefts: [...(add ? [add.left] : []), save.left].map((x) => Math.round(Math.abs(x - rect(field).left))),
				end: rect(el.parentElement).right - rect(field).right,
				padding: Math.min(parseFloat(style.paddingLeft), parseFloat(style.paddingTop)),
				font: style.fontFamily,
				gaps: add ? [add.top - rect(field).bottom, save.top - add.bottom] : [save.top - rect(field).bottom],
				apart: Math.max(cancel.left - save.right, cancel.top - save.bottom),
			};
		});
		expect(Math.abs(now.left - before.left), where + ': starts where the text started').toBeLessThanOrEqual(16);
		for (const off of now.lefts) {
			expect(off, where + ': the buttons line up with the field').toBeLessThanOrEqual(2);
		}
		expect(now.end, where + ': room at the end').toBeGreaterThanOrEqual(0);
		expect(now.padding, where + ': padding in the field').toBeGreaterThanOrEqual(4);
		expect(now.font, where + ': the font of the text').toBe(before.font);
		for (const gap of now.gaps) {
			expect(gap, where + ': air between field and buttons').toBeGreaterThanOrEqual(4);
		}
		expect(now.apart, where + ': Save and Cancel apart').toBeGreaterThanOrEqual(4);
		await form.getByRole('button', { name: 'Cancel' }).click();
		await expect(form).toHaveCount(0);
	}

	async function expectRoomInBoth(page, post, reply) {
		const item = page.locator('#activity-' + post);
		const comment = page.locator('#acomment-' + reply);
		await expectRoom(page, comment, comment.locator('.acomment-content').first(), () => comment.locator('.buddy-extras-edit-button').first().click(), 'reply');
		await expectRoom(page, item, item.locator('.activity-inner').first(), () => item.locator('.activity-meta .buddy-extras-edit-button').first().click(), 'post');
	}

	test('the edit form of a post and of a reply has room around and inside it', { tag: '@phone' }, async ({ as }) => {
		const [post, reply] = seed('Room');
		const page = await as(M);
		await page.goto(permalink(post));
		await expectRoomInBoth(page, post, reply);
	});

	test('with the Rich Text Editor on the buttons work the same', { tag: '@slow' }, async ({ as }) => {
		test.skip(!proRuns(), NO_PRO);
		setExtrasModules({ ...MODULES, rich_text: true });
		try {
			const [post] = seed('Rich text');
			const page = await as(M);
			await page.goto(permalink(post));
			const item = page.locator('#activity-' + post);
			await item.locator('.activity-meta .buddy-extras-edit-button').first().click();
			const form = item.locator('.buddy-extras-edit-form');
			await expect(form.getByRole('button', { name: 'Save' })).toBeVisible();
			await form.getByRole('button', { name: 'Save' }).click();
			await expect(form).toHaveCount(0);
			await expect(item.locator('.activity-inner')).toContainText('Rich text ' + tag);
			// (The focus does go back to Edit here, the editor on or off. In
			// Nouveau the saved entry comes back from admin-ajax, where
			// bp_nouveau_wrapper() has no current component and prints the
			// actions' class as "-meta" instead of "activity-meta", so the
			// locator above would find the reply's Edit, not the post's.)
		} finally {
			setExtrasModules(MODULES);
		}
	});

	test('a saved entry comes back with the classes it had: on the directory, a profile and in a group', async ({ as }) => {
		const group = createGroup(M.id, 'e2eeab');
		try {
			const [post] = seed('Same classes');
			const inGroup = php('return (int) groups_post_update( array( "user_id" => $args[0], "group_id" => $args[1], "content" => $args[2] ) );', [M.id, group.id, 'Same classes in a group ' + tag]);
			const page = await as(M);
			for (const [where, url, id] of [
				['directory', php('return bp_get_activity_directory_permalink();'), post],
				['directory with a group post', php('return bp_get_activity_directory_permalink();'), inGroup],
				['profile', M.url + '/activity/', post],
				['group', group.url, inGroup],
			]) {
				await page.goto(url);
				const item = page.locator('#activity-' + id);
				await expect(item).toBeVisible();
				// The box around the post's actions, and the entry itself.
				const classes = () => item.evaluate((el) => {
					const button = el.querySelector('.activity-content .buddy-extras-edit-button, .buddy-extras-edit-button');
					const box = button.closest('.action, .activity-meta');
					return { entry: el.className.trim().split(/\s+/).sort(), actions: box.className.trim().split(/\s+/).sort() };
				});
				const before = await classes();
				expect(before.actions, where + ': the actions box as the page prints it').toContain('activity-meta');
				await item.locator('.activity-meta .buddy-extras-edit-button').first().click();
				const form = item.locator('.buddy-extras-edit-form');
				await form.locator('textarea').first().fill('Saved on the ' + where + ' ' + tag);
				await form.getByRole('button', { name: 'Save' }).click();
				await expect(form).toHaveCount(0);
				await expect(item.locator('.activity-inner').first()).toContainText('Saved on the ' + where + ' ' + tag);
				expect(await classes(), where + ': the same after a save').toEqual(before);
			}
		} finally {
			php('groups_delete_group( (int) $args ); return true;', group.id);
		}
	});

	test('Buddy Classic keeps the buttons it styles itself', { tag: '@phone' }, async ({ as }) => {
		test.skip(isNouveau(), 'Buddy Classic runs on bp-legacy only');
		test.skip(!php('return wp_get_theme( "buddy-classic" )->exists();'), 'Buddy Classic is not installed');
		activateTheme('buddy-classic');
		try {
			const [post, reply] = seed('Classic');
			const page = await as(M);
			await page.goto(permalink(post));
			const item = page.locator('#activity-' + post);
			const edit = item.locator('.buddy-extras-edit-button').first();
			expect(await edit.evaluate((el) => el.tagName)).toBe('BUTTON');
			expect(await page.locator('#acomment-' + reply + ' .buddy-extras-edit-button').first().evaluate((el) => el.tagName + ' ' + el.className)).toBe('A bp-secondary-action buddy-extras-edit-button buddy-extras-edit-button--link');
			await expectSameLook(page.locator('#acomment-' + reply + ' .buddy-extras-edit-button').first(), page.locator('#acomment-' + reply + ' .acomment-delete').first(), 'Buddy Classic: a reply\'s Edit vs Delete');
			await expectRoomInBoth(page, post, reply);
			// On a profile the theme lays the form out in its own way.
			await page.goto(M.url + '/');
			await expectRoomInBoth(page, post, reply);
			await page.goto(permalink(post));
			await edit.click();
			const form = item.locator('.buddy-extras-edit-form');
			await expect(form).toBeVisible();
			await expect(form).not.toHaveClass(/buddy-extras-edit-form--(legacy|nouveau)/);
			expect(await form.locator('.buddy-extras-edit-form__save, .buddy-extras-edit-form__cancel').evaluateAll((els) => els.map((el) => el.tagName + ' ' + el.className))).toEqual(['BUTTON button buddy-extras-edit-form__save', 'BUTTON button buddy-extras-edit-form__cancel']);
			await form.getByRole('button', { name: 'Cancel' }).click();
			await expect(form).toHaveCount(0);
		} finally {
			activateTheme(THEME);
		}
	});
});
