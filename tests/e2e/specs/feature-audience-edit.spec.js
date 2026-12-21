// Changing who can see a post afterwards (includes/audience/audience-edit.php,
// assets/js/audience-edit.js, docs/features/audience.md, "Changing it
// afterwards"), with the site's theme and template pack, at desktop and
// phone width (@phone).
//
// - In Edit Activity's form: the list before Save, by keyboard; a smaller
//   choice says who replied and will no longer see the post, the
//   administrators' line only once changed, the mention warning follows the
//   text; Save stores both and the words after the time follow without a
//   reload; Cancel drops both.
// - Bigger after a reply: not available, with the reason; a reply arriving
//   between opening and saving: refused, the text not saved, the old
//   choice selected again.
// - A private group shows its sentence; the Rich Text Editor on; a post
//   with photos (of the plugin that runs Photos) and one with a poll keep them.
// - Without Edit Activity, or after its time limit: "Change who can see
//   this" under the post, by keyboard, focus to the list and back.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { makeFriends } from '../lib/data.js';
import { NO_PHOTOS, addPhotos, photosOf, photosRun } from '../lib/photos.js';
import { restoreState } from '../lib/state.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

const ON = {
	audience: true,
	audience_default: 'public',
	privacy: false,
	rich_text: false,
	polls: true,
	edit_activity: true,
	edit_activity_access: 'author',
	edit_activity_updates: true,
	edit_activity_comments: true,
	edit_activity_timeout: 0,
	edit_activity_admins_unlimited: true,
};

let A; // The author.
let F; // A friend, who replies.
let S; // A stranger.
let shut; // A private group of A.
const tag = uniq('aude');

const permalink = (id) => php('return bp_activity_get_permalink( (int) $args );', id);
const level = (id) => php('return buddy_extras_get_activity_audience( (int) $args );', id);
const stored = (id) => php('wp_cache_delete( (int) $args, "bp_activity" ); return wp_strip_all_tags( stripslashes( ( new BP_Activity_Activity( (int) $args ) )->content ) );', id);
const mentions = (user, id) => php('return count( BP_Notifications_Notification::get( array( "user_id" => $args[0], "item_id" => $args[1], "component_action" => "new_at_mention" ) ) );', [user, id]);

/** A post of A, with an audience or a poll; returns its id. */
function seed(text, audience = 'public', { group = 0, poll = null } = {}) {
	return php(
		`list( $user, $text, $level, $group, $poll ) = $args;
		$id = $group ? groups_post_update( array( 'user_id' => $user, 'group_id' => $group, 'content' => $text ) ) : bp_activity_post_update( array( 'user_id' => $user, 'content' => $text ) );
		if ( $poll ) { buddy_extras_polls_save( (int) $id, buddy_extras_polls_build( $poll ) ); }
		if ( 'public' !== $level ) { buddy_extras_change_activity_audience( (int) $id, $level, array( 'force' => true ) ); }
		return (int) $id;`,
		[A.id, text, audience, group, poll]
	);
}

const reply = (post, user, text = 'A reply') => php('return (int) bp_activity_new_comment( array( "activity_id" => (int) $args[0], "parent_id" => (int) $args[0], "user_id" => (int) $args[1], "content" => $args[2] ) );', [post, user, text]);

/** Opens the edit form of a post; returns its parts. */
async function openEdit(page, id) {
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	await item.locator('.buddy-extras-edit-button').first().click();
	const form = item.locator('form.buddy-extras-edit-form');
	await expect(form).toBeVisible();
	return { item, form, select: form.locator('select[name="buddy_extras_audience"]'), means: form.locator('[id$="-means"]'), warning: form.locator('[id$="-warning"]'), refused: form.locator('[id$="-refused"]'), save: form.locator('.buddy-extras-edit-form__save'), message: form.locator('.buddy-extras-edit-form__message') };
}

test.beforeAll(() => {
	setExtrasModules(ON);
	[A, F, S] = createMembers(3, 'e2eaude');
	makeFriends(A.id, F.id);
	php(
		`foreach ( $args[0] as $i => $id ) {
			wp_update_user( array( 'ID' => (int) $id, 'display_name' => $args[1][ $i ] ) );
			xprofile_set_field_data( 1, (int) $id, $args[1][ $i ] );
		}
		return true;`,
		[[A.id, F.id, S.id], ['Ann Author', 'Fay Field', 'Sam Stone']]
	);
	shut = php('$name = "Closed readers " . $args[1]; return (int) groups_create_group( array( "creator_id" => (int) $args[0], "name" => $name, "slug" => sanitize_title( $name ), "status" => "private" ) );', [A.id, tag]);
});

test.afterAll(() => {
	if (A) {
		// No limited post may stay behind: it turns the checks on for the whole site.
		php(
			`global $wpdb; $t = buddypress()->activity->table_name;
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id IN ( %d, %d, %d )", $args[0], $args[1], $args[2] ) ) as $id ) { bp_activity_delete( array( 'id' => (int) $id ) ); }
			if ( $args[3] ) { groups_delete_group( (int) $args[3] ); }
			return true;`,
			[A.id, F.id, S.id, shut || 0]
		);
	}
	restoreState();
	deleteUsers([A, F, S].filter(Boolean).map((u) => u.id));
});

test.beforeEach(() => {
	setExtrasModules(ON);
});

test('smaller in the edit form: its lines, the mention warning, saved with the text @phone', async ({ as }) => {
	const id = seed('A walk along the river ' + tag);
	reply(id, F.id, 'Lovely.');
	const page = await as(A);
	const { item, form, select, means, warning, refused, save } = await openEdit(page, id);

	// In keyboard order: after the text, before Save.
	expect(await form.evaluate((f) => {
		const all = Array.from(f.querySelectorAll('textarea, select, input[type="submit"], button[type="submit"]'));
		return all.map((el) => el.tagName.toLowerCase());
	})).toEqual(['textarea', 'select', expect.stringMatching(/input|button/)]);
	await expect(select).toHaveValue('public');
	await expect(select.locator('option:disabled')).toHaveCount(0);
	// Nothing changed yet: no line (the words after the time say it).
	await expect(means).toBeHidden();
	await expect(refused).toBeHidden();

	await select.focus();
	await select.selectOption('friends');
	await expect(means).toHaveText('Only your friends can see this post. Site administrators can too.');
	await select.selectOption('onlyme');
	await expect(means).toHaveText('Only you can see this post. Site administrators can too, to keep the community safe. Fay replied and will no longer see this post.');
	// Said to screen readers.
	await expect(page.locator('#a11y-speak-polite')).toContainText('Fay replied and will no longer see this post.');

	// The warning follows the text.
	await form.locator('textarea').fill('A walk along the river with @' + S.login + ' ' + tag);
	await expect(warning).toHaveText("Sam won't see this post or hear about it.");
	await select.selectOption('friends');
	await expect(warning).toHaveText("Sam is not your friend, so Sam won't see this post or hear about it.");

	await save.focus();
	await page.keyboard.press('Enter');
	await expect(form).toHaveCount(0);
	// The words after the time, without a reload.
	await expect(item.locator('.activity-header .buddy-extras-audience-mark')).toContainText('My friends');
	await expect(item.locator('.activity-inner')).toContainText('with @' + S.login);
	expect(level(id)).toBe('friends');
	// Smaller was in force before the text: the stranger heard nothing.
	expect(mentions(S.id, id)).toBe(0);
});

test('bigger after a reply is not available, with the reason; a reply arriving meanwhile refuses the save', async ({ as }) => {
	const id = seed('Two pictures ' + tag, 'friends');
	reply(id, F.id, 'Best weekend.');
	const page = await as(A);
	let edit = await openEdit(page, id);
	await expect(edit.select.locator('option:disabled')).toHaveText(['Everyone', 'Logged-in members'].map((w) => new RegExp(w)));
	await expect(edit.refused).toHaveText('You can’t choose Everyone or Logged-in members: Fay replied when only your friends could see this.');

	const late = seed('New signs are up ' + tag, 'friends');
	edit = await openEdit(page, late);
	await expect(edit.select.locator('option:disabled')).toHaveCount(0);
	await edit.select.selectOption('public');
	await edit.form.locator('textarea').fill('New signs are up along the path ' + tag);
	reply(late, F.id, 'Great!');
	await edit.save.click();
	await expect(edit.message).toHaveText('Fay replied when only your friends could see this.');
	// The list as it is now: the old choice, Everyone no longer available.
	await expect(edit.form.locator('select[name="buddy_extras_audience"]')).toHaveValue('friends');
	await expect(edit.form.locator('select[name="buddy_extras_audience"] option[value="public"]')).toBeDisabled();
	expect(stored(late)).toBe('New signs are up ' + tag);
	expect(level(late)).toBe('friends');
});

test('Cancel drops text and choice; a private group shows its sentence', async ({ as }) => {
	const id = seed('Book the cabin ' + tag, 'friends');
	const page = await as(A);
	const { item, form, select } = await openEdit(page, id);
	await select.selectOption('onlyme');
	await form.locator('textarea').fill('Thrown away ' + tag);
	// The fixtures accept "Discard your changes?".
	await form.locator('.buddy-extras-edit-form__cancel').click();
	await expect(form).toHaveCount(0);
	await expect(item.locator('.activity-header .buddy-extras-audience-mark')).toContainText('My friends');
	expect(level(id)).toBe('friends');
	expect(stored(id)).toBe('Book the cabin ' + tag);

	const club = seed('Chapter nine ' + tag, 'grouponly', { group: shut });
	const edit = await openEdit(page, club);
	await expect(edit.select).toHaveCount(0);
	await expect(edit.form.locator('.buddy-extras-audience-edit')).toHaveText(/is a private group: only its members can see this post\./);
});

test('with the Rich Text Editor: a post with photos keeps them @phone', async ({ as }) => {
	test.skip(!photosRun(), NO_PHOTOS);
	test.skip(!proRuns(), NO_PRO);
	setExtrasModules({ rich_text: true, rich_text_edit: true });
	const id = seed('Lake pictures ' + tag);
	addPhotos(id, A.id, 2, 'e2e-aude');
	const page = await as(A);
	const { item, form, select, warning, save } = await openEdit(page, id);
	await expect(form.locator('.buddy-extras-rt-surface')).toBeVisible();
	await select.selectOption('onlyme');
	await form.locator('.buddy-extras-rt-surface').click();
	await page.keyboard.press('End');
	await page.keyboard.type(' @' + S.login + ' ');
	await expect(warning).toHaveText("Sam won't see this post or hear about it.");
	await save.click();
	await expect(form).toHaveCount(0);
	await expect(item.locator('.activity-header .buddy-extras-audience-mark')).toContainText('Only me');
	await expect(item.locator('img[src*="e2e-aude-"]')).toHaveCount(2);
	expect(level(id)).toBe('onlyme');
	expect(photosOf(id)).toHaveLength(2);
});

test('with the Rich Text Editor: a post with a poll keeps it @phone', async ({ as }) => {
	test.skip(!proRuns(), NO_PRO);
	setExtrasModules({ rich_text: true, rich_text_edit: true });
	const page = await as(A);
	const poll = seed('Where next ' + tag, 'friends', { poll: { options: ['Lakes', 'Hills'] } });
	const edit = await openEdit(page, poll);
	await edit.select.selectOption('public');
	await edit.save.click();
	await expect(edit.form).toHaveCount(0);
	await expect(page.locator('#activity-' + poll + ' .activity-header .buddy-extras-audience-mark')).toHaveCount(0);
	expect(level(poll)).toBe('public');
	expect(php('return (bool) bp_activity_get_meta( (int) $args, BUDDY_EXTRAS_POLL_META );', poll)).toBe(true);
});

test('without Edit Activity: "Change who can see this" under the post, by keyboard @phone', async ({ as }) => {
	setExtrasModules({ edit_activity: false });
	const id = seed('Note to self ' + tag, 'friends');
	reply(id, F.id, 'Count me in.');
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	const action = item.getByRole('button', { name: 'Change who can see this' });
	await expect(action).toHaveCount(1);
	await action.focus();
	await page.keyboard.press('Enter');
	const form = item.locator('form.buddy-extras-audience-change');
	const select = form.locator('select');
	await expect(select).toBeFocused();
	await expect(action).toHaveAttribute('aria-expanded', 'true');
	await expect(select.locator('option:disabled')).toHaveCount(2);
	await expect(form.locator('[id$="-refused"]')).toHaveText('You can’t choose Everyone or Logged-in members: Fay replied when only your friends could see this.');
	await select.selectOption('onlyme');
	await expect(form.locator('[id$="-means"]')).toContainText('Fay replied and will no longer see this post.');
	await form.locator('.buddy-extras-audience-change__save').focus();
	await page.keyboard.press('Enter');
	await expect(form).toHaveCount(0);
	await expect(action).toBeFocused();
	await expect(item.locator('.activity-header .buddy-extras-audience-mark')).toContainText('Only me');
	expect(level(id)).toBe('onlyme');

	// Escape closes it, nothing changed.
	await page.keyboard.press('Enter');
	await expect(item.locator('form.buddy-extras-audience-change select')).toBeFocused();
	await page.keyboard.press('Escape');
	await expect(item.locator('form.buddy-extras-audience-change')).toHaveCount(0);
	await expect(action).toBeFocused();

	// A refusal keeps the old choice.
	const late = seed('Housewarming ' + tag, 'friends');
	await page.goto(permalink(late));
	const lateItem = page.locator('#activity-' + late);
	await lateItem.getByRole('button', { name: 'Change who can see this' }).click();
	const lateForm = lateItem.locator('form.buddy-extras-audience-change');
	await lateForm.locator('select').selectOption('public');
	reply(late, F.id, 'Coming!');
	await lateForm.locator('.buddy-extras-audience-change__save').click();
	await expect(lateForm.locator('.buddy-extras-audience-change__message')).toHaveText('Fay replied when only your friends could see this.');
	await expect(lateForm.locator('select')).toHaveValue('friends');
	expect(level(late)).toBe('friends');

	// Others never get it.
	const other = await as(F);
	await other.goto(permalink(late));
	await expect(other.locator('#activity-' + late).getByRole('button', { name: 'Change who can see this' })).toHaveCount(0);
});

test('after Edit Activity\'s time limit the action is there instead of Edit', async ({ as }) => {
	setExtrasModules({ edit_activity_timeout: 1 });
	const id = seed('An old post ' + tag, 'loggedin');
	php('global $wpdb; $wpdb->update( buddypress()->activity->table_name, array( "date_recorded" => gmdate( "Y-m-d H:i:s", time() - HOUR_IN_SECONDS ) ), array( "id" => (int) $args ) ); wp_cache_delete( (int) $args, "bp_activity" ); return true;', id);
	const page = await as(A);
	await page.goto(permalink(id));
	const item = page.locator('#activity-' + id);
	await expect(item.locator('.buddy-extras-edit-button')).toHaveCount(0);
	await item.getByRole('button', { name: 'Change who can see this' }).click();
	const form = item.locator('form.buddy-extras-audience-change');
	await form.locator('select').selectOption('friends');
	await form.locator('.buddy-extras-audience-change__save').click();
	await expect(item.locator('.activity-header .buddy-extras-audience-mark')).toContainText('My friends');
	expect(level(id)).toBe('friends');

	// With Edit Activity available again the list is in its form only.
	setExtrasModules({ edit_activity_timeout: 0 });
	await page.reload();
	await expect(item.getByRole('button', { name: 'Change who can see this' })).toHaveCount(0);
	await expect(item.locator('.buddy-extras-edit-button')).toHaveCount(1);
});

test('on a phone the list stays inside its column; Buddy Classic and narrow columns put the words in it', async ({ as }) => {
	const flavour = php('return buddy_extras_ui_flavour();');
	const id = seed('A narrow column ' + tag, 'friends');
	const page = await as(A);
	const directory = php('return bp_get_activity_directory_permalink();');

	/** The list's edges against the post's column; the selected option's words. */
	const measure = (item) => item.evaluate((el) => {
		const select = el.querySelector('select[name="buddy_extras_audience"]');
		const column = (el.querySelector('.activity-content') || el).getBoundingClientRect();
		const box = select.getBoundingClientRect();
		return { inside: box.left >= column.left - 0.5 && box.right <= column.right + 0.5, words: select.options[select.selectedIndex].text, edges: [box.left, box.right, column.left, column.right] };
	});

	for (const kind of ['edit', 'action']) {
		setExtrasModules({ edit_activity: 'edit' === kind });
		for (const width of [320, 390]) {
			await page.setViewportSize({ width, height: 800 });
			for (const where of [permalink(id), directory]) {
				await page.goto(where);
				const item = page.locator('#activity-' + id);
				await item.locator('edit' === kind ? '.buddy-extras-edit-button' : '[data-buddy-extras-action="audience"]').first().click();
				const select = item.locator('select[name="buddy_extras_audience"]');
				await expect(select).toBeVisible();
				const got = await measure(item);
				expect(got.inside, `${kind} at ${width}px on ${where}: ${JSON.stringify(got.edges)}`).toBe(true);
				if ('theme' === flavour) {
					// As the post form on a phone, and as the approved design.
					expect(got.words).toMatch(/^Seen by: /);
					await expect(item.locator('.buddy-extras-audience label')).toHaveClass(/bp-screen-reader-text/);
				}
			}
		}
	}
});
