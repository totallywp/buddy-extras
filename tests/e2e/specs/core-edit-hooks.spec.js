// Edit Activity's hooks for what else a post holds, in the browser, with
// a theme that does not integrate the plugin (OTHER_THEME,
// default twentytwentyfour): another plugin's field in the edit form is
// sent and stored, makes Save wait with its own text, asks before its
// changes are dropped, keeps a post without text alive, and hears when the
// form opens, saves and closes.
//
// The plugin is tests/integration/fixtures/edit-field-plugin.php, loaded by
// a must-use plugin this spec writes and removes. The last test has the
// photos of the plugin that runs Photos in the form, and skips itself where
// none does.

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, createMembers, deleteUsers, php, setExtrasModules } from '../lib/wp.js';
import { postUpdate } from '../lib/data.js';
import { NO_PHOTOS, photoFile, photosRun } from '../lib/photos.js';
import { activateTheme, restoreState } from '../lib/state.js';

const THEME = process.env.OTHER_THEME || 'twentytwentyfour';
const MU_PLUGIN = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-edit-field.php');
const FIXTURE = path.join(REPO_DIR, 'tests/integration/fixtures/edit-field-plugin.php');
const EDIT = { edit_activity: true, edit_activity_access: 'author', edit_activity_updates: true, edit_activity_comments: true, edit_activity_timeout: 0 };

let A;

test.beforeAll(() => {
	test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
	[A] = createMembers(1, 'e2eeh');
	setExtrasModules(EDIT);
	activateTheme(THEME);
});

test.afterEach(() => {
	fs.rmSync(MU_PLUGIN, { force: true });
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id]);
});

const permalink = (id) => php('return bp_activity_get_permalink( (int) $args );', id);
const stored = (id) => php('wp_cache_delete( (int) $args, "bp_activity" ); return array( stripslashes( ( new BP_Activity_Activity( (int) $args ) )->content ), (string) bp_activity_get_meta( (int) $args, "bx_test_place" ) );', id);
const addPlugin = () => fs.writeFileSync(MU_PLUGIN, `<?php\n// Test only, written and removed by core-edit-hooks.spec.js.\nrequire '${FIXTURE}';\n`);

/** What the plugin heard from the form. */
const heard = (page) => page.evaluate(() => window.bxTestPlace.map((e) => e.name + (undefined === e.saved ? '' : ':' + e.saved) + (e.inPage ? '' : ' (gone)')));

test('edit form: another plugin adds a field, makes Save wait and keeps a post without text', { tag: '@phone' }, async ({ as }) => {
	addPlugin();
	const id = postUpdate(A.id, 'Edited with a place');
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	const edit = item.getByRole('button', { name: 'Edit', exact: true });
	await edit.click();
	const form = item.locator('form.buddy-extras-edit-form');
	const place = form.getByLabel('Place');
	const find = form.getByRole('button', { name: 'Find' });
	const message = form.locator('.buddy-extras-edit-form__message');
	await expect(form.getByRole('textbox', { name: 'Edit your update' })).toBeFocused();
	expect(await heard(page)).toEqual(['open']);

	// Busy: Save waits, with the plugin's text, and sends nothing.
	let sent = 0;
	page.on('request', (r) => {
		sent += (r.postData() || '').includes('buddy_extras_edit_activity_save') ? 1 : 0;
	});
	await find.click();
	await form.getByRole('textbox', { name: 'Edit your update' }).fill('');
	await form.getByRole('button', { name: 'Save' }).click();
	await expect(message).toHaveText('Please wait until the place is found.');
	expect(sent).toBe(0);

	// Ready: saved without text, because the post has a place.
	await find.click();
	await expect(place).toHaveValue('Oslo');
	await form.getByRole('button', { name: 'Save' }).click();
	await expect(form).toHaveCount(0);
	expect(sent).toBe(1);
	expect(stored(id)).toEqual(['', 'Oslo']);
	expect(await heard(page)).toEqual(['open', 'save', 'save', 'close:true']);

	// The post without text can be edited again; a refused value says why.
	await page.reload();
	await edit.click();
	await expect(place).toHaveValue('Oslo');
	await place.fill('nowhere');
	await form.getByRole('button', { name: 'Save' }).click();
	await expect(message).toHaveText('That is not a place.');
	await place.fill('');
	await form.getByRole('button', { name: 'Save' }).click();
	await expect(message).toHaveText('Write something or add a place.');
	expect(stored(id)).toEqual(['', 'Oslo']);
});

test('edit form: a field that changed asks before it is dropped', async ({ as }) => {
	addPlugin();
	const id = postUpdate(A.id, 'Cancelled place');
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	const asked = [];
	let answer = false;
	page.removeAllListeners('dialog');
	page.on('dialog', async (dialog) => {
		asked.push(dialog.message());
		await (answer ? dialog.accept() : dialog.dismiss());
	});

	// Nothing changed: closes without a question.
	const form = item.locator('form.buddy-extras-edit-form');
	await item.getByRole('button', { name: 'Edit', exact: true }).click();
	await expect(form).toBeVisible();
	await form.getByRole('button', { name: 'Cancel' }).click();
	await expect(form).toHaveCount(0);
	expect(asked).toEqual([]);

	await item.getByRole('button', { name: 'Edit', exact: true }).click();
	const find = form.getByRole('button', { name: 'Find' });
	await find.click();
	await find.click();
	await form.getByRole('button', { name: 'Cancel' }).click();
	expect(asked).toEqual(['Discard your changes?']);
	await expect(form).toBeVisible();
	answer = true;
	await form.getByRole('button', { name: 'Cancel' }).click();
	await expect(form).toHaveCount(0);
	expect(asked.length).toBe(2);
	expect(await heard(page)).toEqual(['open', 'close:false', 'open', 'close:false']);
	expect(stored(id)).toEqual(['Cancelled place', '']);
});

test('edit form: Save waits for a photo that is still uploading; Cancel deletes what was uploaded', async ({ as }) => {
	test.skip(!photosRun(), NO_PHOTOS);
	const id = postUpdate(A.id, 'Slow photo');
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	let release;
	const gate = new Promise((resolve) => {
		release = resolve;
	});
	let saves = 0;
	await page.route('**/admin-ajax.php', async (route) => {
		const data = (route.request().postDataBuffer() || Buffer.from('')).toString('latin1');
		saves += data.includes('buddy_extras_edit_activity_save') ? 1 : 0;
		if (data.includes('buddy_extras_photo_upload')) {
			await gate;
		}
		await route.continue();
	});
	await item.getByRole('button', { name: 'Edit', exact: true }).click();
	const form = item.locator('form.buddy-extras-edit-form');
	await form.locator('.buddy-extras-uploader input[type=file]').first().setInputFiles(photoFile('e2e-eh-slow.jpg'));
	await expect(form.locator('.buddy-extras-uploader__item.is-uploading')).toHaveCount(1);
	await form.getByRole('button', { name: 'Save' }).click();
	await expect(form.locator('.buddy-extras-edit-form__message')).toHaveText(/^Please wait until your .+ finished uploading\.$/);
	expect(saves).toBe(0);
	release();
	await expect(form.locator('.buddy-extras-uploader__item.is-done')).toHaveCount(1);
	const uploads = () => php('return count( get_posts( array( "post_type" => "attachment", "post_status" => "any", "author" => (int) $args, "numberposts" => -1, "fields" => "ids" ) ) );', A.id);
	expect(uploads()).toBe(1);

	page.removeAllListeners('dialog');
	const asked = [];
	page.on('dialog', async (dialog) => {
		asked.push(dialog.message());
		await dialog.accept();
	});
	await form.getByRole('button', { name: 'Cancel' }).click();
	await expect(form).toHaveCount(0);
	expect(asked).toEqual(['Discard your changes?']);
	await expect.poll(uploads).toBe(0);
});
