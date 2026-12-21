// Edit Activity (the module, 1.2.0) with a theme that does not integrate the
// plugin (OTHER_THEME, bp-legacy's templates): a member edits their own
// update and reply in place, by keyboard; the text keeps CJK and emoji, a
// newly mentioned member is notified, the post says "Edited"; photos are
// added and removed while editing (with the plugin that runs Photos); others see no Edit button, and the
// server refuses what the page wouldn't offer. The same with Buddy Classic
// is in the theme's suite (extras.spec.js).

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { postUpdate } from '../lib/data.js';
import { NO_PHOTOS, addPhotos, photoFile, photosOf, photosRun } from '../lib/photos.js';
import { activateTheme, restoreState } from '../lib/state.js';
import { isNouveau } from '../lib/pack.js';

const THEME = process.env.OTHER_THEME || 'twentytwentyfour';

let A;
let B;
const tag = uniq('ed');

test.beforeAll(() => {
	test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
	[A, B] = createMembers(2, 'e2eed');
	setExtrasModules({ edit_activity: true, edit_activity_access: 'author', edit_activity_updates: true, edit_activity_comments: true, edit_activity_timeout: 0, edit_activity_admins_unlimited: true });
	activateTheme(THEME);
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id, B && B.id]);
});

const permalink = (id) => php('return bp_activity_get_permalink( (int) $args );', id);
const stored = (id) => php('wp_cache_delete( (int) $args, "bp_activity" ); return stripslashes( ( new BP_Activity_Activity( (int) $args ) )->content );', id);
const addReply = (user, post, text) => php('return (int) bp_activity_new_comment( array( "activity_id" => (int) $args[1], "parent_id" => (int) $args[1], "content" => $args[2], "user_id" => (int) $args[0] ) );', [user, post, text]);

test('a member edits their update in place by keyboard; CJK, emoji and a new mention', { tag: '@phone' }, async ({ as }) => {
	const text = 'Before 漢字テスト 😀 ' + tag;
	const id = postUpdate(A.id, text);
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	const button = item.getByRole('button', { name: 'Edit', exact: true });
	await expect(button).toHaveAttribute('aria-expanded', 'false');

	await button.focus();
	await page.keyboard.press('Enter');
	const box = item.getByRole('textbox', { name: 'Edit your update' });
	await expect(box).toBeFocused();
	await expect(button).toHaveAttribute('aria-expanded', 'true');
	await expect(box).toHaveValue(text);
	await expect(item.locator('.activity-inner')).toBeHidden();

	const edited = 'After 漢字テスト 😀👍🏽 "quoted" & @' + B.login + ' ' + tag;
	await box.fill(edited);
	await item.getByRole('button', { name: 'Save' }).focus();
	await page.keyboard.press('Enter');

	await expect(item.locator('.activity-inner')).toContainText('After 漢字テスト 😀👍🏽 “quoted” &'); // wptexturize
	await expect(item.locator('.activity-inner a', { hasText: '@' + B.login })).toHaveAttribute('href', new RegExp('/members/' + B.login + '/'));
	await expect(item.locator('.buddy-extras-edited time')).toContainText(/^Edited /);
	await expect(item.getByRole('button', { name: 'Edit', exact: true })).toBeFocused();
	await expect(item.getByRole('button', { name: 'Edit', exact: true })).toHaveAttribute('aria-expanded', 'false');
	await expect(page.getByRole('status').filter({ hasText: 'Your changes were saved.' })).toHaveCount(1);
	expect(stored(id)).toContain('After 漢字テスト');
	expect(php('return (int) bp_activity_get_meta( (int) $args, "bc_extras_edited_by" );', id)).toBe(A.id);
	expect(php('return count( BP_Notifications_Notification::get( array( "user_id" => $args[0], "item_id" => $args[1], "component_action" => "new_at_mention" ) ) );', [B.id, id])).toBe(1);

	// After a reload the edit box has the text as written (the mention as @name).
	await page.reload();
	await item.getByRole('button', { name: 'Edit', exact: true }).click();
	await expect(item.getByRole('textbox', { name: 'Edit your update' })).toHaveValue(edited);

	// Escape cancels (after confirming the changes are dropped), the text is back.
	await item.getByRole('textbox', { name: 'Edit your update' }).fill('Thrown away');
	await page.keyboard.press('Escape');
	await expect(item.locator('form.buddy-extras-edit-form')).toHaveCount(0);
	await expect(item.locator('.activity-inner')).toContainText('After 漢字テスト');
	await expect(item.getByRole('button', { name: 'Edit', exact: true })).toBeFocused();
	expect(stored(id)).not.toContain('Thrown away');
});

test('a member edits their reply in place', { tag: '@phone' }, async ({ as }) => {
	const post = postUpdate(A.id, 'Post with a reply ' + tag);
	const reply = addReply(B.id, post, 'Reply before ' + tag);
	const page = await as(B);
	await page.goto(permalink(post));
	const item = page.locator('#acomment-' + reply);
	await expect(item).toBeVisible();
	// Only B's own reply has an Edit button for B.
	await expect(page.locator('#activity-' + post + ' > .activity-content .buddy-extras-edit-button')).toHaveCount(0);
	await item.getByRole('button', { name: 'Edit', exact: true }).click();
	const box = item.getByRole('textbox', { name: 'Edit your reply' });
	await expect(box).toHaveValue('Reply before ' + tag);
	await box.fill('Reply after ' + tag + ' 中文');
	await item.getByRole('button', { name: 'Save' }).click();
	await expect(item.locator(':scope > .acomment-content')).toContainText('Reply after ' + tag + ' 中文');
	await expect(item.locator(':scope > .acomment-content .buddy-extras-edited')).toBeVisible();
	await expect(item.locator('form')).toHaveCount(0);
	expect(stored(reply)).toContain('Reply after ' + tag + ' 中文');
});

test('photos are removed and added while editing', { tag: '@phone' }, async ({ as }) => {
	test.skip(!photosRun(), NO_PHOTOS);
	const id = postUpdate(A.id, 'Two photos ' + tag);
	addPhotos(id, A.id, 2, 'e2e-ed-' + tag);
	const before = photosOf(id);
	expect(before.length).toBe(2);
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	await expect(item.locator('.buddy-extras-photo-grid a[data-buddy-extras-photo]')).toHaveCount(2);
	await item.getByRole('button', { name: 'Edit', exact: true }).click();

	const form = item.locator('form.buddy-extras-edit-form');
	const existing = form.locator('.buddy-extras-uploader li.is-existing');
	await expect(existing).toHaveCount(2);
	// The form looks finished in both packs: the thumbnail fills its box
	// (bp-legacy's item-list padding does not reach it), the remove button is
	// the round one (not Nouveau's plain button) and, with Nouveau, the text
	// box uses the page's font, not the browser's monospace.
	const look = await form.evaluate((f) => {
		const item = f.querySelector('.buddy-extras-uploader li.is-existing');
		const remove = getComputedStyle(item.querySelector('.buddy-extras-uploader__remove'));
		return {
			padding: getComputedStyle(item).paddingTop,
			fill: item.querySelector('img').getBoundingClientRect().height === item.getBoundingClientRect().height,
			radius: remove.borderTopLeftRadius,
			width: remove.width,
			font: getComputedStyle(f.querySelector('textarea')).fontFamily,
		};
	});
	expect(look).toMatchObject({ padding: '0px', fill: true, radius: '50%', width: '24px' });
	if (isNouveau()) {
		expect(look.font).not.toMatch(/^monospace$/);
	}
	// Remove the first by keyboard.
	await existing.first().getByRole('button', { name: /^Remove / }).focus();
	await page.keyboard.press('Enter');
	await expect(existing).toHaveCount(1);
	await expect(form.locator('.buddy-extras-uploader :focus')).toHaveCount(1);
	// Add one.
	await form.locator('.buddy-extras-uploader input[type=file]').first().setInputFiles([photoFile('e2e-ed-new-' + tag + '.jpg')]);
	await expect(form.locator('.buddy-extras-uploader__item.is-done:not(.is-existing)')).toHaveCount(1);
	await form.getByRole('textbox', { name: 'Edit your update' }).fill('One old, one new ' + tag);
	await form.getByRole('button', { name: 'Save' }).click();

	await expect(item.locator('.activity-inner')).toContainText('One old, one new ' + tag);
	await expect(item.locator('.buddy-extras-photo-grid a[data-buddy-extras-photo]')).toHaveCount(2);
	const after = photosOf(id);
	expect(after[0]).toBe(before[1]);
	expect(after[1]).toBe('e2e-ed-new-' + tag + '.jpg');

	// The viewer opens the new photo.
	await item.locator('.buddy-extras-photo-grid a[data-buddy-extras-photo]').nth(1).click();
	await expect(page.getByRole('dialog')).toBeVisible();
	await page.keyboard.press('Escape');
});

test('others get no Edit button; the time limit and the server rules hold', { tag: '@slow' }, async ({ as }) => {
	const id = postUpdate(A.id, 'Only A edits this ' + tag);
	const pageB = await as(B);
	await pageB.goto(permalink(id));
	await expect(pageB.locator('#activity-' + id)).toBeVisible();
	await expect(pageB.locator('#activity-' + id + ' .buddy-extras-edit-button')).toHaveCount(0);

	// B forges a save of A's post with a valid nonce of their own.
	const forged = await pageB.evaluate(async (activityId) => {
		const body = new URLSearchParams({ action: 'buddy_extras_edit_activity_save', activity_id: String(activityId), nonce: window.BuddyExtrasEditActivity ? window.BuddyExtrasEditActivity.nonce : '', content: 'Forged' });
		const res = await fetch('/wp-admin/admin-ajax.php', { method: 'POST', body, credentials: 'same-origin' });
		return res.status;
	}, id);
	expect([403]).toContain(forged);
	expect(stored(id)).not.toContain('Forged');

	// A time limit of one minute: after two minutes the button is gone and the server says no.
	setExtrasModules({ edit_activity_timeout: 1 });
	try {
		php('global $wpdb; $wpdb->update( buddypress()->activity->table_name, array( "date_recorded" => gmdate( "Y-m-d H:i:s", time() - 120 ) ), array( "id" => (int) $args ) ); wp_cache_delete( (int) $args, "bp_activity" ); return true;', id);
		const pageA = await as(A);
		await pageA.goto(permalink(id));
		await expect(pageA.locator('#activity-' + id)).toBeVisible();
		await expect(pageA.locator('#activity-' + id + ' .buddy-extras-edit-button')).toHaveCount(0);
	} finally {
		setExtrasModules({ edit_activity_timeout: 0 });
	}
});
