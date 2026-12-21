// Post Audience in the post form and on posts (includes/audience/audience-form.php,
// docs/features/audience.md, "In the form" and "On a post"), with the site's
// theme and template pack (Buddy Classic, another theme with Legacy, Nouveau),
// at desktop and phone width (@phone).
//
// - Each choice posted through the form is found by the right people only,
//   with its words after the time; the list starts with the site's default
//   and returns to it after a post; a refused post keeps the choice.
// - "Post in": the choices follow the group, with the approved message; a
//   private group shows its sentence instead of the list.
// - The warning for a mentioned member who will not see the post.
// - The keyboard: the list, then its lines, then the button.
// - Photos only, a poll and a GIF keep the choice; the Wall of a friend has
//   no Only me; the Rich Text Editor off; without JavaScript (bp-legacy).

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, cookiesFor, createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { makeFriends } from '../lib/data.js';
import { NO_PHOTOS, photoFile, photosRun } from '../lib/photos.js';
import { restoreState } from '../lib/state.js';
import { isNouveau, streamItems } from '../lib/pack.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

const MU_PLUGIN = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-audience-form-gifs.php');
// A GIPHY that answers from the site (as feature-rich-text-layout.spec.js).
const STUB = `<?php
// Written by tests/e2e/specs/feature-audience-form.spec.js; removed after its run.
add_filter( 'buddy_extras_gifs_media_hosts', function ( $hosts ) {
	$hosts[] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return $hosts;
} );
add_filter( 'buddy_extras_gifs_media_schemes', function () {
	return array( 'https', 'http' );
} );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.giphy.com/' ) ) {
		return $pre;
	}
	$file = content_url( 'plugins/' . basename( BUDDY_EXTRAS_DIR ) . '/tests/e2e/fixtures/photo.jpg' );
	$gif  = function ( $id ) use ( $file ) {
		return array( 'id' => $id, 'title' => 'Cat ' . $id, 'url' => 'https://giphy.com/gifs/' . $id, 'rating' => 'g',
			'images' => array( 'fixed_width' => array( 'url' => $file . '?g=' . $id, 'width' => '200', 'height' => '150' ), 'fixed_width_still' => array( 'url' => $file . '?s=' . $id ), 'fixed_width_small' => array( 'url' => $file . '?p=' . $id ) ) );
	};
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$data = ( '/v1/gifs/search' === $path || '/v1/gifs/trending' === $path ) ? array( $gif( 'AF1' ), $gif( 'AF2' ) ) : $gif( basename( $path ) );
	return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => wp_json_encode( array( 'data' => $data ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
}, 1, 3 );
`;

const ON = {
	audience: true,
	audience_default: 'public',
	wall: true,
	privacy: false,
	rich_text: true,
	rich_text_posts: true,
	rich_text_tools_layout: true,
	polls: true,
	emoji: true,
	emoji_posts: true,
	gifs: true,
	gifs_api_key: 'E2eTestKey',
	gifs_rating: 'g',
	gifs_rate_limit: 1000,
};
const WORDS = { public: '', loggedin: 'Logged-in members', friends: 'My friends', onlyme: 'Only me', grouponly: 'Group members' };

let A; // The author.
let F; // A friend, in the private group.
let S; // A stranger, in the public group.
let T; // Another stranger with S's first name.
let open; // Public group.
let shut; // Private group.
const tag = uniq('audf');

const directory = () => php('return bp_get_activity_directory_permalink();');
const list = (page) => page.locator('#buddy-extras-audience');
const means = (page) => page.locator('#buddy-extras-audience-means');
const warning = (page) => page.locator('#buddy-extras-audience-warning');
const surface = (page) => page.locator('#whats-new-form .buddy-extras-rt-surface');
const toolbar = (page) => page.locator('#whats-new-form .buddy-extras-photo-tools, #whats-new-form > #whats-new-icons');
const stored = (text) => php('global $wpdb; return $wpdb->get_row( $wpdb->prepare( "SELECT id, privacy, component, item_id FROM " . buddypress()->activity->table_name . " WHERE user_id = %d AND content LIKE %s ORDER BY id DESC LIMIT 1", $args[0], "%" . $args[1] . "%" ), ARRAY_A );', [A.id, text]);
// Display names: the warnings call members by their first name.
const NAMES = ['Ann Author', 'Fay Field', 'Sam Stone', 'Sam Taylor'];
const values = (page) => list(page).locator('option').evaluateAll((os) => os.map((o) => o.value));

/** Opens the form and types; through the editor when it is on. */
async function write(page, text) {
	const rich = (await surface(page).count()) > 0;
	const field = rich ? surface(page) : page.locator('#whats-new');
	await expect(field).toBeVisible();
	await field.click();
	await expect(page.locator('#aw-whats-new-submit')).toBeVisible();
	if (text) {
		await page.keyboard.type(text);
	}
}

/**
 * The words stand in the line of the time: the same paragraph as the time's
 * link, inline, and on the time's last line box whenever that line has room
 * for them (they never break, so a long line may carry them to the next).
 */
async function expectOnTimeLine(entry, words, testInfo) {
	await expect(entry.locator('.buddy-extras-audience-mark')).toContainText(words);
	const where = await entry.evaluate((item) => {
		const mark = item.querySelector('.buddy-extras-audience-mark');
		const time = item.querySelector('.time-since');
		const link = time && (time.closest('a') || time);
		const rects = link.getClientRects();
		const last = rects[rects.length - 1];
		const box = mark.parentElement.getBoundingClientRect();
		const end = 'rtl' === getComputedStyle(mark).direction ? last.left - box.left : box.right - last.right;
		const words = mark.getBoundingClientRect().width;
		return {
			end: Math.round(end),
			words: Math.round(words),
			sameParent: link.parentElement === mark.parentElement,
			inline: getComputedStyle(mark).display.startsWith('inline'),
			// A wrapped piece loses its leading space: count room for one.
			room: end >= words + parseFloat(getComputedStyle(mark).fontSize) * 0.5,
			apart: Math.abs(Math.round(mark.getClientRects()[0].top) - Math.round(last.top)),
		};
	});
	expect(where.sameParent, 'in the paragraph of the time').toBe(true);
	expect(where.inline, 'inline').toBe(true);
	if (where.room) {
		expect(where.apart, 'on the line of the time, which has room for them').toBeLessThan(3);
	}
	return where;
}

/** Posts; returns the new entry. */
async function post(page, text) {
	await page.locator('#aw-whats-new-submit').click();
	const entry = streamItems(page).filter({ hasText: text }).first();
	await expect(entry).toBeVisible();
	return entry;
}

/** Chooses a group in "Post in" (Nouveau searches for it). */
async function postIn(page, group) {
	const select = page.locator('#whats-new-post-in');
	if (!isNouveau()) {
		await select.selectOption(group ? String(group.id) : '0');
		return;
	}
	const remove = page.locator('#whats-new-post-in-box-items .bp-remove-item');
	if (await remove.count()) {
		await remove.click();
	}
	if (!group) {
		await select.selectOption('profile');
		return;
	}
	if ('group' !== (await select.inputValue())) {
		await select.selectOption('group');
	}
	// One search: each key starts one, and answers that come back out of
	// order leave items behind whose click selects nothing. So the term is
	// filled in at once, one key up searches, and its answer is awaited.
	const term = group.name.slice(0, 14);
	const field = page.locator('#activity-autocomplete');
	await field.fill(term);
	const answer = page.waitForResponse((r) => {
		const body = r.request().postData() || '';
		return r.url().includes('admin-ajax.php') && body.includes('bp_nouveau_get_activity_objects') && new URLSearchParams(body).get('search') === term;
	});
	await field.press('End');
	await answer;
	await page.locator('#whats-new-post-in-box-items .bp-activity-object', { hasText: group.name }).click();
	// Chosen by its id.
	await expect(page.locator(`#whats-new-post-in-box-items .bp-activity-object.selected input[type=hidden][value="${group.id}"]`)).toHaveCount(1);
}

test.beforeAll(() => {
	fs.writeFileSync(MU_PLUGIN, STUB);
	setExtrasModules(ON);
	[A, F, S, T] = createMembers(4, 'e2eaudf');
	makeFriends(A.id, F.id);
	php(
		`foreach ( $args[0] as $i => $id ) {
			wp_update_user( array( 'ID' => (int) $id, 'display_name' => $args[1][ $i ] ) );
			xprofile_set_field_data( 1, (int) $id, $args[1][ $i ] );
		}
		return true;`,
		[[A.id, F.id, S.id, T.id], NAMES]
	);
	[open, shut] = php(
		`$out = array();
		foreach ( array( 'public', 'private' ) as $status ) {
			$name = ( 'public' === $status ? 'Open walkers ' : 'Closed readers ' ) . $args[1];
			$id   = groups_create_group( array( 'creator_id' => (int) $args[0], 'name' => $name, 'slug' => sanitize_title( $name ), 'status' => $status ) );
			groups_join_group( $id, (int) $args[ 'public' === $status ? 3 : 2 ] );
			$out[] = array( 'id' => $id, 'name' => $name );
		}
		return $out;`,
		[A.id, tag, F.id, S.id]
	);
});

test.afterAll(() => {
	fs.rmSync(MU_PLUGIN, { force: true });
	if (A) {
		php(
			`global $wpdb; $t = buddypress()->activity->table_name;
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id = %d", $args[0] ) ) as $id ) { bp_activity_delete( array( 'id' => (int) $id ) ); }
			foreach ( $args[1] as $g ) { groups_delete_group( (int) $g ); }
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%buddy\\\\_extras\\\\_gifs\\\\_%' OR option_name LIKE '\\\\_transient\\\\_timeout\\\\_%buddy\\\\_extras\\\\_gifs\\\\_%'" );
			return true;`,
			[A.id, [open && open.id, shut && shut.id].filter(Boolean)]
		);
	}
	restoreState();
	deleteUsers([A, F, S, T].filter(Boolean).map((u) => u.id));
});

test.beforeEach(() => {
	setExtrasModules(ON);
});

test('each choice is posted through the form and seen by the right people @phone', async ({ as }, testInfo) => {
	setExtrasModules({ audience_default: 'loggedin' });
	const run = tag + testInfo.project.name;
	const page = await as(A);
	await page.goto(directory());
	await write(page, '');
	await expect(list(page)).toHaveValue('loggedin');
	expect(await values(page)).toEqual(['public', 'loggedin', 'friends', 'onlyme']);
	await expect(means(page)).toHaveText('Only logged-in members can see this post.');

	// Refused (no text): the choice stays.
	await list(page).selectOption('onlyme');
	await page.locator('#aw-whats-new-submit').click();
	await expect(page.locator('#whats-new-form .error, #whats-new-form .bp-feedback.error, #message.error, div.error').first()).toBeVisible();
	await expect(list(page)).toHaveValue('onlyme');

	const lines = [];
	for (const level of ['public', 'loggedin', 'friends', 'onlyme']) {
		const text = `For ${level} ${run}`;
		await write(page, text);
		await list(page).selectOption(level);
		const entry = await post(page, text);
		// Its words at once, after the time.
		if (WORDS[level]) {
			lines.push(await expectOnTimeLine(entry, WORDS[level], testInfo));
		} else {
			await expect(entry.locator('.buddy-extras-audience-mark')).toHaveCount(0);
		}
		expect(stored(text).privacy).toBe(level);
		// The next post starts with the site's choice.
		await write(page, '');
		await expect(list(page)).toHaveValue('loggedin');
	}
	// On a wide screen at least one of those lines had room, so the words
	// were seen on the time's line (not only in its paragraph).
	if ('desktop' === testInfo.project.name) {
		expect(lines.some((w) => w.room), JSON.stringify(lines)).toBe(true);
	}

	for (const [who, user, sees] of [['a visitor', 0, ['public']], ['a stranger', S, ['public', 'loggedin']], ['a friend', F, ['public', 'loggedin', 'friends']]]) {
		const other = await as(user);
		await other.goto(directory());
		await expect(streamItems(other).filter({ hasText: `For public ${run}` })).toHaveCount(1);
		for (const level of ['loggedin', 'friends', 'onlyme']) {
			await expect(streamItems(other).filter({ hasText: `For ${level} ${run}` }), `${who}: ${level}`).toHaveCount(sees.includes(level) ? 1 : 0);
		}
		if (user === F) {
			await expect(streamItems(other).filter({ hasText: `For friends ${run}` }).locator('.buddy-extras-audience-mark')).toContainText('Friends');
		}
	}
});

test('"Post in": the choices follow the group, a private group has its sentence @phone', async ({ as }, testInfo) => {
	test.skip(!php('return bp_is_active( "groups" );'), 'groups are off');
	const run = tag + testInfo.project.name;
	const page = await as(A);
	await page.goto(directory());
	await write(page, '');
	await list(page).selectOption('onlyme');
	await expect(means(page)).toContainText('Only you can see this post. Site administrators can too, to keep the community safe.');

	await postIn(page, open);
	await expect(list(page)).toHaveValue('grouponly');
	expect(await values(page)).toEqual(['public', 'loggedin', 'grouponly']);
	await expect(means(page)).toHaveText(`“Only me” does not exist in ${open.name}. This post is now for Group members.`);

	await postIn(page, shut);
	await expect(page.locator('.buddy-extras-audience')).toBeHidden();
	await expect(means(page)).toHaveText(`${shut.name} is a private group: only its members can see this post.`);

	await postIn(page, null);
	await expect(page.locator('.buddy-extras-audience')).toBeVisible();
	await expect(list(page)).toHaveValue('friends');
	await expect(means(page)).toContainText('“Group members” does not exist in');

	// Posted in the private group: for its members, and it says so.
	await postIn(page, shut);
	const text = `In the closed group ${run}`;
	await write(page, text);
	await page.locator('#aw-whats-new-submit').click();
	await expect.poll(() => (stored(text) || {}).privacy).toBe('grouponly');
	expect(stored(text)).toMatchObject({ component: 'groups', item_id: String(shut.id) });
	// A private group's posts stay out of the site stream: on its own page.
	await page.goto(php('return bp_get_group_url( groups_get_group( (int) $args ) );', shut.id));
	await expectOnTimeLine(streamItems(page).filter({ hasText: text }).first(), 'Group members', testInfo);
});

// BuddyPress's own list of names (jquery.atwho.js) reads its query when an answer
// arrives, also when the cursor has left the name and there is none any more.
const ATWHO_LATE = /^JavaScript error: Cannot read properties of null \(reading 'text'\)$/;

test('a mentioned member who will not see the post is named @phone', async ({ as, guard }) => {
	guard.allow(ATWHO_LATE);
	const page = await as(A);
	await page.goto(directory());
	// By the first name, as BuddyPress greets.
	await write(page, `Bring the map @${S.login} and @${F.login}`);
	await list(page).selectOption('friends');
	await expect(warning(page)).toHaveText("Sam is not your friend, so Sam won't see this post or hear about it.");
	await list(page).selectOption('onlyme');
	await expect(warning(page)).toHaveText("Sam and Fay won't see this post or hear about it.");
	await list(page).selectOption('loggedin');
	await expect(warning(page)).toBeHidden();
});

test('two mentioned members with the same first name are called by their full names @phone', async ({ as, guard }) => {
	guard.allow(ATWHO_LATE);
	const page = await as(A);
	await page.goto(directory());
	await write(page, `Bring the map @${S.login} and @${T.login} and @${F.login}`);
	await list(page).selectOption('friends');
	await expect(warning(page)).toHaveText("Sam Stone and Sam Taylor are not your friends, so they won't see this post or hear about it.");
	await list(page).selectOption('onlyme');
	await expect(warning(page)).toHaveText("Sam Stone, Sam Taylor and Fay won't see this post or hear about it.");
});

test('the keyboard meets the list, then its lines, then the button', async ({ as }, testInfo) => {
	const run = tag + testInfo.project.name;
	const page = await as(A);
	await page.goto(directory());
	await write(page, `By keyboard ${run}`);
	await list(page).focus();
	// Type-ahead: the first letter of "Logged-in members".
	await page.keyboard.type(isNouveau() ? 'Seen by: L' : 'L');
	await expect(list(page)).toHaveValue('loggedin');
	// The lines stand between the list and the button in the page.
	expect(await page.evaluate(() => {
		const after = (a, b) => !!(a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING);
		const l = document.getElementById('buddy-extras-audience');
		const m = document.getElementById('buddy-extras-audience-means');
		const s = document.getElementById('aw-whats-new-submit');
		return after(l, m) && after(m, s);
	})).toBe(true);
	await page.keyboard.press('Tab');
	await expect(page.locator('#aw-whats-new-submit')).toBeFocused();
	await page.keyboard.press('Enter');
	await expect(streamItems(page).filter({ hasText: `By keyboard ${run}` }).locator('.buddy-extras-audience-mark')).toContainText('Logged-in members');
});

test('photos without text keep the choice', async ({ as }, testInfo) => {
	test.skip(!photosRun(), NO_PHOTOS);
	const page = await as(A);
	await page.goto(directory());
	await write(page, '');
	await list(page).selectOption('friends');
	await page.locator('#whats-new-form [data-buddy-extras-uploader] input[type=file]').first().setInputFiles(photoFile('e2e-audf.jpg'));
	await expect(page.locator('#whats-new-form .buddy-extras-uploader__item.is-done')).toHaveCount(1);
	const before = php('global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM " . buddypress()->activity->table_name . " WHERE user_id = %d", $args ) );', A.id);
	await page.locator('#aw-whats-new-submit').click();
	const photosOnly = () => php('global $wpdb; return $wpdb->get_row( $wpdb->prepare( "SELECT id, privacy FROM " . buddypress()->activity->table_name . " WHERE user_id = %d AND id > %d AND type = %s ORDER BY id DESC LIMIT 1", $args[0], $args[1], "activity_update" ), ARRAY_A );', [A.id, before]) || {};
	await expect.poll(() => photosOnly().privacy).toBe('friends');
	const photosId = photosOnly().id;

	// The line of a post with photos is built by Photos: the words follow its time too.
	await page.goto(directory());
	await expectOnTimeLine(page.locator(`#activity-${photosId}`), 'My friends', testInfo);
});

test('a poll and a GIF keep the choice', async ({ as }, testInfo) => {
	test.skip(!proRuns(), NO_PRO);
	const run = tag + testInfo.project.name;
	const page = await as(A);
	await page.goto(directory());

	// A poll.
	await write(page, `Poll ${run}`);
	await list(page).selectOption('onlyme');
	await toolbar(page).getByRole('button', { name: 'Add a poll' }).click();
	const pollForm = page.locator('#whats-new-form [data-buddy-extras-poll-form]');
	await pollForm.getByLabel('Option 1', { exact: true }).fill('Yes');
	await pollForm.getByLabel('Option 2', { exact: true }).fill('No');
	await post(page, `Poll ${run}`);
	expect(stored(`Poll ${run}`).privacy).toBe('onlyme');

	// A GIF.
	await write(page, `GIF ${run}`);
	await list(page).selectOption('loggedin');
	await toolbar(page).getByRole('button', { name: 'Add a GIF' }).click();
	await page.getByRole('region', { name: 'Choose a GIF' }).getByRole('button', { name: 'Cat AF2' }).click();
	await post(page, `GIF ${run}`);
	expect(stored(`GIF ${run}`).privacy).toBe('loggedin');
});

test('the Wall of a friend has no Only me @phone', async ({ as }, testInfo) => {
	const run = tag + testInfo.project.name;
	const page = await as(A);
	await page.goto(F.url + '/');
	await write(page, '');
	expect(await values(page)).toEqual(['public', 'loggedin', 'friends']);
	await write(page, `On the Wall ${run}`);
	await list(page).selectOption('friends');
	await page.locator('#aw-whats-new-submit').click();
	await expect.poll(() => (stored(`On the Wall ${run}`) || {}).privacy).toBe('friends');
	const id = Number(stored(`On the Wall ${run}`).id);
	expect(php('return (int) bp_activity_get_meta( (int) $args[0], "buddy_extras_audience_wall" );', [id])).toBe(F.id);
	// The Wall builds its own line ("… on Fay Field's Wall"): the words follow its time.
	await page.goto(F.url + '/');
	await expectOnTimeLine(page.locator(`#activity-${id}`), 'My friends', testInfo);
});

test('with the Rich Text Editor off', async ({ as }, testInfo) => {
	setExtrasModules({ rich_text: false });
	const run = tag + testInfo.project.name;
	const page = await as(A);
	await page.goto(directory());
	await expect(surface(page)).toHaveCount(0);
	await write(page, `Plain ${run}`);
	await list(page).selectOption('friends');
	await expect(means(page)).toHaveText('Only your friends can see this post. Site administrators can too.');
	const entry = await post(page, `Plain ${run}`);
	await expect(entry.locator('.buddy-extras-audience-mark')).toContainText('My friends');
});

test('without JavaScript the choice is posted (bp-legacy)', async ({ browser, guard }, testInfo) => {
	test.skip(isNouveau(), 'Nouveau has no post form without JavaScript');
	const run = tag + testInfo.project.name;
	const ctx = await browser.newContext({ javaScriptEnabled: false, viewport: testInfo.project.use.viewport });
	await guard.watch(ctx);
	// Without JavaScript the browser refuses the block theme's script modules.
	guard.allow(/script-modules\/.* csp$/);
	await ctx.addCookies(cookiesFor(A.id));
	const page = await ctx.newPage();
	await page.goto(directory());
	await page.locator('#whats-new').fill(`No script ${run}`);
	await list(page).selectOption('onlyme');
	await page.locator('#aw-whats-new-submit').click();
	await expect.poll(() => (stored(`No script ${run}`) || {}).privacy).toBe('onlyme');
	await ctx.close();
});
