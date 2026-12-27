// Reactions (includes/reactions/): the flows in the browser, with whatever
// is active (a default theme with Legacy or Nouveau, or Buddy Classic, which
// prints its own Like button). Bob likes Alice's post with one click, changes
// it to 😂 with the mouse and again with the keyboard; Carol reacts ❤️; Alice
// sees both in the summary and the list; Alice gets one grouped notification;
// Bob takes his reaction back with the Like button. Replies, phone width,
// entries that arrive later, and the module switched off.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, setOptions, uniq } from '../lib/wp.js';
import { postUpdate } from '../lib/data.js';
import { restoreState } from '../lib/state.js';
import { isNouveau } from '../lib/pack.js';

let A;
let B;
let C;
let post;
let withReply;
let reply;
const tag = uniq('rea');

test.describe.configure({ mode: 'serial' });

/** A member's reaction as the server has it ('' for none). */
const reactionOf = (user, id) => php('wp_cache_flush(); return communitykit_reactions_get( (int) $args[0], (int) $args[1] );', [user.id, id]);

/** The item in the page, in either pack. */
const entry = (page, id) => page.locator('#activity-' + id);

/** Opens a member's own profile stream (their Wall) and waits for an item. */
async function openItem(page, owner, id) {
	await page.goto(owner.url + '/');
	await expect(entry(page, id)).toBeVisible();
	await expect(entry(page, id).locator('.communitykit-reactions__toggle').first()).toBeVisible();
	return entry(page, id);
}

/** The Like/Favorite button of a post, in its "liked" or "not liked" state. */
const likeButton = (item, liked) => item.locator('.activity-meta').first().locator(liked ? 'a.unfav' : 'a.fav');

test.beforeAll(() => {
	[A, B, C] = createMembers(3, 'e2erea');
	setExtrasModules({ wall: true, reactions: true });
	setOptions({ communitykit_reactions_types: null });
	post = postUpdate(A.id, 'Reactions post ' + tag);
	withReply = postUpdate(A.id, 'Reactions post with a reply ' + tag);
	reply = php('return (int) bp_activity_new_comment( array( "activity_id" => (int) $args[0], "parent_id" => (int) $args[0], "content" => $args[1], "user_id" => (int) $args[2] ) );', [withReply, 'Reactions reply ' + tag, A.id]);
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id, B && B.id, C && C.id]);
});

test('one click likes; the picker changes it with the mouse and with the keyboard; a second member reacts; the summary, the list and one grouped notification', async ({ as }) => {
	const bob = await as(B);
	let item = await openItem(bob, A, post);

	// One click is one like, as before.
	await likeButton(item, false).click();
	await expect(likeButton(item, true)).toHaveCount(1);
	await expect.poll(() => reactionOf(B, post)).toBe('like');
	const box = item.locator('.communitykit-reactions[data-context="activity"]');
	await expect(box).toHaveAttribute('data-mine', 'like');

	// The mouse: the disclosure button, then 😂.
	const toggle = box.locator('.communitykit-reactions__toggle');
	await toggle.click();
	await expect(toggle).toHaveAttribute('aria-expanded', 'true');
	await box.getByRole('button', { name: 'Haha', exact: true }).click();
	await expect(box).toHaveAttribute('data-mine', 'haha');
	await expect(toggle).toHaveAttribute('aria-label', /Haha/);
	await expect(toggle).toHaveAttribute('aria-expanded', 'false');
	expect(reactionOf(B, post)).toBe('haha');

	// The keyboard only: to Wow (arrow keys from the current one), then back to Haha.
	await toggle.focus();
	await bob.keyboard.press('Enter');
	await expect(box.getByRole('button', { name: 'Haha', exact: true })).toBeFocused();
	await bob.keyboard.press('ArrowRight');
	await expect(box.getByRole('button', { name: 'Wow', exact: true })).toBeFocused();
	await bob.keyboard.press('Enter');
	await expect(box).toHaveAttribute('data-mine', 'wow');
	await expect(toggle).toBeFocused();
	await bob.keyboard.press('Space');
	await expect(box.getByRole('button', { name: 'Wow', exact: true })).toBeFocused();
	await bob.keyboard.press('Escape');
	await expect(toggle).toHaveAttribute('aria-expanded', 'false');
	await expect(toggle).toBeFocused();
	await bob.keyboard.press('Enter');
	await bob.keyboard.press('ArrowLeft');
	await bob.keyboard.press('Enter');
	await expect(box).toHaveAttribute('data-mine', 'haha');
	expect(reactionOf(B, post)).toBe('haha');

	// It stays after a reload, and the button is still BuddyPress's liked one.
	await bob.reload();
	item = await openItem(bob, A, post);
	await expect(item.locator('.communitykit-reactions[data-context="activity"]')).toHaveAttribute('data-mine', 'haha');
	await expect(likeButton(item, true)).toHaveCount(1);

	// Carol's first reaction is ❤️ straight from the picker.
	const carol = await as(C);
	const citem = await openItem(carol, A, post);
	const cbox = citem.locator('.communitykit-reactions[data-context="activity"]');
	await cbox.locator('.communitykit-reactions__toggle').click();
	await cbox.getByRole('button', { name: 'Love', exact: true }).click();
	await expect(cbox).toHaveAttribute('data-mine', 'love');
	await expect(likeButton(citem, true)).toHaveCount(1);
	await expect.poll(() => reactionOf(C, post)).toBe('love');
	expect(php('return (int) bp_activity_get_meta( (int) $args, "favorite_count" );', post)).toBe(2);

	// Alice: both emoji and "2"; the list names them per type.
	const alice = await as(A);
	const aitem = await openItem(alice, A, post);
	const summary = aitem.locator('.communitykit-reactions-summary--activity');
	await expect(summary).toBeVisible();
	await expect(summary.locator('.communitykit-reactions-summary__icons')).toContainText('😂');
	await expect(summary.locator('.communitykit-reactions-summary__icons')).toContainText('❤️');
	await expect(summary.locator('.communitykit-reactions-summary__text')).toHaveText('2');
	await expect(aitem.locator('.activity-like-count'), 'the Wall\'s line gives way').toHaveCount(0);
	await summary.getByRole('button').click();
	const dialog = alice.getByRole('dialog', { name: 'Who reacted' });
	await expect(dialog).toBeVisible();
	await expect(dialog.locator('.communitykit-reactions-dialog__member')).toHaveCount(2);
	await expect(dialog).toContainText('E2E ' + B.login);
	await expect(dialog).toContainText('E2E ' + C.login);
	await dialog.getByRole('button', { name: 'Haha 1' }).click();
	await expect(dialog.locator('.communitykit-reactions-dialog__member')).toHaveCount(1);
	await expect(dialog.locator('.communitykit-reactions-dialog__member')).toContainText('E2E ' + B.login);
	await alice.keyboard.press('Escape');
	await expect(dialog).toBeHidden();
	await expect(summary.getByRole('button')).toBeFocused();

	// One grouped notification for Alice.
	const texts = php('return array_values( array_map( function ( $n ) { return is_object( $n ) ? (string) $n->content : ( is_array( $n ) ? (string) ( $n["text"] ?? "" ) : (string) $n ); }, (array) bp_notifications_get_notifications_for_user( (int) $args, "object" ) ) );', A.id);
	const grouped = texts.filter((t) => /reacted to your post/.test(t));
	expect(grouped, 'one grouped notification').toHaveLength(1);
	expect(grouped[0]).toContain('E2E ' + B.login);
	expect(grouped[0]).toContain('E2E ' + C.login);

	// Bob takes his reaction back with the Like button (one click, as an unlike).
	await likeButton(item, true).click();
	await expect(likeButton(item, false)).toHaveCount(1);
	await expect(item.locator('.communitykit-reactions[data-context="activity"]')).toHaveAttribute('data-mine', '');
	await expect.poll(() => reactionOf(B, post)).toBe('');
	expect(php('return communitykit_reactions_in_sync( array( (int) $args[0], (int) $args[1] ) );', [B.id, C.id]), 'reactions, likes and favorites in sync').toBe(true);
	expect(php('return count( BP_Notifications_Notification::get( array( "user_id" => (int) $args[0], "component_action" => "reaction", "secondary_item_id" => (int) $args[1] ) ) );', [A.id, B.id]), 'Bob\'s notification is gone').toBe(0);
});

test('a reply: its own Like button and the picker; My Likes still lists posts only', async ({ as }) => {
	const bob = await as(B);
	await bob.goto(A.url + '/');
	const comment = bob.locator('#acomment-' + reply);
	await expect(comment).toBeVisible();
	const box = comment.locator('.communitykit-reactions--comment');
	const main = box.locator('.communitykit-reactions__main');
	await expect(main).toHaveAttribute('aria-pressed', 'false');
	await main.click();
	await expect(main).toHaveAttribute('aria-pressed', 'true');
	await expect.poll(() => reactionOf(B, reply)).toBe('like');

	await box.locator('.communitykit-reactions__toggle').click();
	await box.getByRole('button', { name: 'Wow', exact: true }).click();
	await expect(box).toHaveAttribute('data-mine', 'wow');
	await expect(main).toContainText('Wow');
	await expect(comment.locator('.communitykit-reactions-summary--comment')).toBeVisible();
	expect(php('wp_cache_flush(); return communitykit_content_relation_get( (int) $args[0], "activity_comment", (int) $args[1], "reaction" );', [B.id, reply])).toBe('wow');

	// My Likes: the reply is not listed as a post, and not counted.
	expect(php('return (int) bp_get_total_favorite_count_for_user( (int) $args );', B.id)).toBe(0);
	await bob.goto(B.url + '/activity/favorites/');
	await expect(bob.locator('li.activity-item#activity-' + reply)).toHaveCount(0);

	await bob.goto(A.url + '/');
	await bob.locator('#acomment-' + reply + ' .communitykit-reactions__main').click();
	await expect(bob.locator('#acomment-' + reply + ' .communitykit-reactions__main')).toHaveAttribute('aria-pressed', 'false');
	await expect.poll(() => reactionOf(B, reply)).toBe('');
});

test('a reply\'s Like looks like the reply\'s Delete link (size, colour, no underline)', async ({ as }) => {
	// It once was larger and underlined in Buddy Classic, and a bare link
	// between boxed buttons in Nouveau.
	const alice = await as(A);
	await alice.goto(A.url + '/');
	const comment = alice.locator('#acomment-' + reply);
	await expect(comment).toBeVisible();
	const main = comment.locator('.communitykit-reactions__main');
	const del = comment.locator('a.acomment-delete').first();
	await expect(main).toBeVisible();
	await expect(del).toBeVisible();
	const look = (el) => el.evaluate((e) => {
		const s = window.getComputedStyle(e);
		return [s.fontSize, s.color, s.textDecorationLine, s.borderTopWidth, s.backgroundColor];
	});
	expect(await look(main)).toEqual(await look(del));
	// Nouveau boxes them: the same box (it was 2px shorter, its text higher).
	if (isNouveau()) {
		const box = async (el) => el.evaluate((e) => {
			const r = e.getBoundingClientRect();
			const range = document.createRange();
			range.selectNodeContents(e);
			return { top: r.top, height: r.height, text: range.getBoundingClientRect().top };
		});
		const [m, d] = [await box(main), await box(del)];
		expect(Math.abs(m.height - d.height), 'height').toBeLessThanOrEqual(0.5);
		// A theme's line height moves them a little (1.44 px in Twenty Twenty-Five).
		expect(Math.abs(m.top - d.top), 'top').toBeLessThanOrEqual(1.5);
		expect(Math.abs(m.text - d.text), 'text').toBeLessThanOrEqual(1.5);
	}
});

test('phone width: the disclosure button opens the picker @phone', async ({ as }) => {
	// A tap on the phone project, a click at desktop width.
	const press = (locator) => (test.info().project.use.hasTouch ? locator.tap() : locator.click());
	const carol = await as(C);
	const item = await openItem(carol, A, withReply);
	const box = item.locator('.communitykit-reactions[data-context="activity"]');
	await press(box.locator('.communitykit-reactions__toggle'));
	const sad = box.getByRole('button', { name: 'Sad', exact: true });
	await expect(sad).toBeVisible();
	await expect(sad).toBeInViewport();
	await press(sad);
	await expect(box).toHaveAttribute('data-mine', 'sad');
	await expect.poll(() => reactionOf(C, withReply)).toBe('sad');
	await press(likeButton(item, true));
	await expect.poll(() => reactionOf(C, withReply)).toBe('');
});

test('entries that arrive later work: a new post without reload and "Load More"', async ({ as }) => {
	const own = createMembers(1, 'e2erea')[0];
	try {
		php('for ( $i = 0; $i < 22; $i++ ) { bp_activity_post_update( array( "user_id" => (int) $args[0], "content" => $args[1] . " " . $i ) ); } return true;', [own.id, 'Reactions filler ' + tag]);
		const page = await as(own);
		await page.goto(own.url + '/');
		await expect(page.locator('#activity-stream li.activity-item').first()).toBeVisible();

		// "Load More" brings entries whose controls work.
		const before = await page.locator('#activity-stream li.activity-item').count();
		await page.locator('li.load-more a').first().click();
		await expect.poll(() => page.locator('#activity-stream li.activity-item').count()).toBeGreaterThan(before);
		const last = page.locator('#activity-stream li.activity-item').last();
		const lastBox = last.locator('.communitykit-reactions[data-context="activity"]');
		await expect(lastBox.locator('.communitykit-reactions__toggle')).toBeVisible();
		await lastBox.locator('.communitykit-reactions__toggle').click();
		await lastBox.getByRole('button', { name: 'Wow', exact: true }).click();
		await expect(lastBox).toHaveAttribute('data-mine', 'wow');

		// A new post, without reload.
		// Nouveau loads the stream by AJAX after the page: a post sent before that
		// answer arrives is wiped when the stream is filled. Wait for the stream,
		// and for the form to open, before posting.
		await page.goto(own.url + '/');
		await expect(page.locator('#activity-stream li.activity-item').first()).toBeVisible();
		await page.locator('#whats-new').click();
		await expect(page.locator('#aw-whats-new-submit')).toBeVisible();
		await page.locator('#whats-new').fill('Reactions new post ' + tag);
		await expect(page.locator('#whats-new')).toHaveValue('Reactions new post ' + tag);
		await page.locator('#aw-whats-new-submit').click();
		const fresh = page.locator('#activity-stream li.activity-item', { hasText: 'Reactions new post ' + tag }).first();
		await expect(fresh).toBeVisible();
		const freshBox = fresh.locator('.communitykit-reactions[data-context="activity"]');
		await expect(freshBox.locator('.communitykit-reactions__toggle')).toBeVisible();
		await freshBox.locator('.communitykit-reactions__toggle').click();
		await freshBox.getByRole('button', { name: 'Love', exact: true }).click();
		await expect(freshBox).toHaveAttribute('data-mine', 'love');
	} finally {
		deleteUsers([own.id]);
	}
});

test('switched off: the entry\'s buttons are as without the module, and a reaction is a plain like', async ({ as }) => {
	/** The buttons of the entry, without nonces. */
	const buttons = async (page) => {
		const item = await (async () => {
			await page.goto(A.url + '/');
			await expect(entry(page, post)).toBeVisible();
			return entry(page, post);
		})();
		return (await item.locator('.activity-meta').first().innerHTML()).replace(/_wpnonce=[0-9a-f]+/g, '_wpnonce=x').replace(/\s+/g, ' ').trim();
	};

	setExtrasModules({ reactions: false });
	const bob = await as(B);
	const baseline = await buttons(bob);
	expect(baseline).not.toContain('communitykit-reactions');
	await expect(bob.locator('script[src*="reactions.js"], link[href*="reactions.css"]')).toHaveCount(0);

	// On: Bob reacts 😂.
	setExtrasModules({ reactions: true });
	php('return communitykit_reactions_react( (int) $args[0], (int) $args[1], "haha" );', [B.id, post]);
	const on = await buttons(bob);
	expect(on).toContain('communitykit-reactions');

	// Off again: the buttons are the baseline's but liked, and the Wall's line is back.
	setExtrasModules({ reactions: false });
	const off = await buttons(bob);
	expect(off).not.toContain('communitykit-reactions');
	await expect(likeButton(entry(bob, post), true)).toHaveCount(1);
	await expect(bob.locator('.communitykit-reactions-summary')).toHaveCount(0);
	// (Carol's ❤️ of the first test is a plain like now too.)
	await expect(entry(bob, post).locator('.activity-like-count').first()).toHaveText(/^You (and 1 other person )?like this\.$/);

	// Without the like, exactly the baseline.
	php('bp_activity_remove_user_favorite( (int) $args[1], (int) $args[0] ); return true;', [B.id, post]);
	expect(await buttons(bob)).toBe(baseline);
	expect(reactionOf(B, post), 'the reaction went with the favorite').toBe('');
	setExtrasModules({ reactions: true });
});

test('the settings tab: a type switched off, renamed and moved; the picker follows and old reactions still show', async ({ as }) => {
	const admin = php('return (int) get_user_by( "login", "admin" )->ID;');
	const url = php('return CommunityKit_Settings::url( "reactions" );');
	const own = postUpdate(A.id, 'Reactions settings post ' + tag);
	php('return communitykit_reactions_react( (int) $args[0], (int) $args[1], "angry" );', [C.id, own]);
	try {
		const page = await as(admin);
		await page.goto(url);
		await expect(page.getByLabel('Offer Like')).toBeDisabled();
		await expect(page.getByLabel('Offer Like')).toBeChecked();
		await page.getByLabel('Offer Angry').uncheck();
		await page.getByLabel('Label of Haha').fill('LOL');
		await page.getByLabel('Position of Sad').fill('1');
		await page.getByRole('button', { name: 'Save changes' }).click();
		await expect(page.getByText('Reaction types saved.')).toBeVisible();
		await expect(page.getByLabel('Offer Angry')).not.toBeChecked();
		expect(php('$t = get_option( "communitykit_reactions_types" ); return array( $t["order"][0], in_array( "angry", $t["enabled"], true ), $t["labels"]["haha"] );')).toEqual(['sad', false, 'LOL']);

		const bob = await as(B);
		const item = await openItem(bob, A, own);
		const box = item.locator('.communitykit-reactions[data-context="activity"]');
		await box.locator('.communitykit-reactions__toggle').click();
		const options = box.locator('.communitykit-reactions-picker__option');
		await expect(options).toHaveCount(5);
		await expect(options.first()).toHaveAttribute('aria-label', 'Sad');
		await expect(box.getByRole('button', { name: 'LOL', exact: true })).toBeVisible();
		await expect(box.getByRole('button', { name: 'Angry', exact: true })).toHaveCount(0);
		// Carol's 😡 from before still shows in the summary.
		await expect(item.locator('.communitykit-reactions-summary__icons')).toContainText('😡');
	} finally {
		setOptions({ communitykit_reactions_types: null });
	}
});
