// Block and Mute (includes/privacy/, docs/features/privacy.md) in the browser,
// as different members: alice blocks bob from his profile, after which neither
// finds the other (profile "not found", directory, stream); alice unblocks him
// under Settings > Blocked members and everything is back; alice mutes carol
// and stops seeing her posts while carol notices nothing; a moderator offers no
// Block button; the buttons and the settings screen at phone width; and with
// the module off nothing of it is printed or loaded. Runs with the active theme
// and template pack (Legacy, Nouveau, Buddy Classic).

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, getOption, php, setOptions, uniq } from '../lib/wp.js';
import { deleteForum, makeFriends, postUpdate } from '../lib/data.js';
import { isNouveau, streamItems } from '../lib/pack.js';
import { restoreState } from '../lib/state.js';

let A; // alice: blocks bob, mutes carol.
let B; // bob.
let C; // carol.
let M; // a moderator (bp_moderate).
let settings;
const tag = uniq('prv');

const blockButton = (page) => page.locator('a.communitykit-privacy-block');
const muteButton = (page) => page.locator('a.communitykit-privacy-mute');
const blockedScreen = (user) => user.url + '/settings/blocked-members/';

/**
 * Searches the members directory for a login and waits until the list (or
 * its "no members" notice) is there: Nouveau loads it after the page.
 * BuddyPress's own parameter only: `s` would be WordPress's search instead.
 */
async function findMember(page, login) {
	await page.goto('/members/?members_search=' + encodeURIComponent(login));
	await expect(page.locator('body')).toHaveClass(/directory/);
	await expect(page.locator('#members-dir-list').locator('#members-list, .bp-feedback, #message').first()).toBeVisible();
}

/** Waits for the activity stream (Nouveau loads it after the page). */
async function stream(page) {
	await page.goto('/activity/');
	await expect(streamItems(page).first()).toBeVisible();
}

test.beforeAll(() => {
	settings = getOption('communitykit_settings');
	[A, B, C, M] = createMembers(4, 'e2eprv');
	php('( new WP_User( (int) $args ) )->add_cap( "bp_moderate" ); return true;', M.id);
	makeFriends(A.id, B.id);
	postUpdate(A.id, 'Alice says hello ' + tag);
	postUpdate(B.id, 'Bob says hello ' + tag);
	postUpdate(C.id, 'Carol says hello ' + tag);
	setOptions({ communitykit_settings: { ...settings, privacy: true, privacy_mute: true } });
});

test.afterAll(() => {
	deleteUsers([A, B, C, M].filter(Boolean).map((u) => u.id));
	setOptions({ communitykit_settings: settings });
	restoreState();
});

test('alice blocks bob from his profile; neither finds the other; she unblocks him under Settings', async ({ as }) => {
	const alice = await as(A);
	await alice.goto(B.url + '/');
	await expect(blockButton(alice)).toBeVisible();
	await blockButton(alice).click(); // The confirmation is accepted by the fixture.
	await expect(alice).toHaveURL(/settings\/blocked-members/);
	await expect(alice.locator('.communitykit-privacy-list')).toContainText('E2E ' + B.login);

	// The friendship ended.
	expect(php('return (bool) BP_Friends_Friendship::get_friendship_id( (int) $args[0], (int) $args[1] );', [A.id, B.id])).toBe(false);

	// Alice no longer reaches bob.
	await alice.goto(B.url + '/');
	await expect(alice.locator('body')).toHaveClass(/error404/);

	// Bob: alice's profile is "not found", exactly as a member who does not exist.
	const bob = await as(B);
	await bob.goto(A.url + '/');
	await expect(bob.locator('body')).toHaveClass(/error404/);
	await expect(bob.locator('body')).not.toHaveClass(/bp-user/);
	await expect(bob.getByText(/blocked/i)).toHaveCount(0);

	// Not in the directory, not in the stream.
	await findMember(bob, A.login);
	await expect(bob.locator('#members-dir-list a[href^="' + A.url + '"]')).toHaveCount(0);
	await stream(bob);
	await expect(bob.getByText('Alice says hello ' + tag)).toHaveCount(0);
	await expect(bob.getByText('Bob says hello ' + tag).first()).toBeVisible();

	// Alice does not see bob either.
	await stream(alice);
	await expect(alice.getByText('Bob says hello ' + tag)).toHaveCount(0);

	// Unblock on the Settings screen: the row goes, and bob is back.
	await alice.goto(blockedScreen(A));
	const undo = alice.locator('.communitykit-privacy-undo-button').first();
	await undo.focus();
	await alice.keyboard.press('Enter');
	await expect(alice.locator('.communitykit-privacy-item')).toHaveCount(0);
	await bob.goto(A.url + '/');
	await expect(bob.locator('body')).not.toHaveClass(/error404/);
	// The same search finds her again: so it did look for her above.
	await findMember(bob, A.login);
	await expect(bob.locator('#members-dir-list').getByRole('link', { name: 'E2E ' + A.login, exact: true }).first()).toBeVisible();
	await stream(bob);
	await expect(bob.getByText('Alice says hello ' + tag).first()).toBeVisible();
});

test('in the forums neither finds the other\'s topic, reply or forum profile at its address', { tag: '@slow' }, async ({ as }) => {
	test.skip(!php('return function_exists( "bbp_insert_topic" );'), 'bbPress is not active');
	const [forum, topic, theirs, reply, forumProfile] = php(
		`list( $a, $b, $tag ) = $args;
		$forum  = bbp_insert_forum( array( 'post_title' => 'Forum ' . $tag ) );
		$topic  = bbp_insert_topic( array( 'post_parent' => $forum, 'post_author' => $a, 'post_title' => 'Topic of alice ' . $tag, 'post_content' => 'Text of alice' ), array( 'forum_id' => $forum ) );
		$theirs = bbp_insert_topic( array( 'post_parent' => $forum, 'post_author' => $b, 'post_title' => 'Topic of bob ' . $tag, 'post_content' => 'Text of bob' ), array( 'forum_id' => $forum ) );
		$reply  = bbp_insert_reply( array( 'post_parent' => $theirs, 'post_author' => $a, 'post_content' => 'Reply of alice ' . $tag ), array( 'forum_id' => $forum, 'topic_id' => $theirs ) );
		communitykit_member_relation_add( $a, $b, 'block' );
		return array( $forum, get_permalink( $topic ), get_permalink( $theirs ), get_permalink( $reply ), home_url( user_trailingslashit( bbp_get_user_slug() . '/' . get_userdata( $a )->user_nicename ) ) );`,
		[A.id, B.id, tag]
	);
	try {
		const bob = await as(B);
		for (const url of [topic, reply, forumProfile]) {
			expect((await bob.goto(url)).status(), url).toBe(404);
			await expect(bob.locator('body')).not.toContainText('of alice ' + tag);
		}
		// His own topic opens, without her reply.
		expect((await bob.goto(theirs)).status()).toBe(200);
		await expect(bob.locator('body')).toContainText('Text of bob');
		await expect(bob.locator('body')).not.toContainText('Reply of alice ' + tag);

		// Carol and the moderator see everything.
		for (const user of [C, M]) {
			const page = await as(user);
			expect((await page.goto(topic)).status()).toBe(200);
			await expect(page.locator('body')).toContainText('Text of alice');
		}
	} finally {
		php('communitykit_member_relation_remove( (int) $args[0], (int) $args[1], "block" ); return true;', [A.id, B.id]);
		deleteForum(forum);
	}
});

test('alice mutes carol: carol\'s posts are gone for alice, carol notices nothing', async ({ as }) => {
	const alice = await as(A);
	await alice.goto(C.url + '/');
	const mute = muteButton(alice);
	await expect(mute).toHaveAttribute('aria-pressed', 'false');
	await mute.click();
	await expect(mute).toHaveAttribute('aria-pressed', 'true');
	await expect(mute).toHaveText('Unmute');

	await stream(alice);
	await expect(alice.getByText('Carol says hello ' + tag)).toHaveCount(0);

	// Carol still sees alice's profile and posts, and no trace of the mute.
	const carol = await as(C);
	await carol.goto(A.url + '/');
	await expect(carol.locator('body')).not.toHaveClass(/error404/);
	await expect(carol.getByText(/muted/i)).toHaveCount(0);
	await stream(carol);
	await expect(carol.getByText('Alice says hello ' + tag).first()).toBeVisible();

	// Unmute from the profile, without a reload.
	await alice.goto(C.url + '/');
	await muteButton(alice).click();
	await expect(muteButton(alice)).toHaveAttribute('aria-pressed', 'false');
});

test('Nouveau: in the members directory the friendship, Follow, Mute and Block buttons are one size and as wide as their labels', async ({ as }) => {
	test.skip(!isNouveau(), 'Nouveau\'s boxed buttons');
	const was = getOption('communitykit_settings');
	setOptions({ communitykit_settings: { ...was, following: true } });
	try {
		const carol = await as(C);
		await carol.setViewportSize({ width: 1280, height: 900 });
		await carol.goto('/members/?members_search=' + A.login);
		const item = carol.locator('#members-list > li').filter({ has: carol.locator('a[href^="' + A.url + '"]') }).first();
		const buttons = item.locator('.friendship-button > a, .friendship-button > button, a.communitykit-follow-button, a.communitykit-privacy-mute, a.communitykit-privacy-block');
		await expect(buttons).toHaveCount(4);
		const boxes = await buttons.evaluateAll((els) =>
			els.map((e) => {
				const s = getComputedStyle(e);
				const range = document.createRange();
				range.selectNodeContents(e);
				const label = range.getBoundingClientRect().width;
				const r = e.getBoundingClientRect();
				return { text: e.textContent.trim(), top: r.top, height: r.height, width: r.width, needs: label + parseFloat(s.paddingLeft) + parseFloat(s.paddingRight) + parseFloat(s.borderLeftWidth) + parseFloat(s.borderRightWidth) };
			})
		);
		for (const b of boxes) {
			expect(Math.abs(b.height - boxes[0].height), b.text + ': height').toBeLessThanOrEqual(0.5);
			expect(b.width - b.needs, b.text + ': as wide as its label').toBeLessThanOrEqual(2);
			// On a row with others, their tops line up.
			boxes.filter((o) => Math.abs(o.top - b.top) < b.height / 2).forEach((o) => expect(Math.abs(o.top - b.top), b.text + ' / ' + o.text).toBeLessThanOrEqual(0.5));
		}
	} finally {
		setOptions({ communitykit_settings: was });
	}
});

test('a moderator offers no Block or Mute button, and no button on one\'s own profile', async ({ as }) => {
	const alice = await as(A);
	await alice.goto(M.url + '/');
	await expect(alice.locator('.communitykit-privacy-button')).toHaveCount(0);
	await alice.goto(A.url + '/');
	await expect(alice.locator('.communitykit-privacy-button')).toHaveCount(0);
	const moderator = await as(M);
	await moderator.goto(B.url + '/');
	await expect(moderator.locator('.communitykit-privacy-button')).toHaveCount(0);
});

test('the buttons and the Blocked members screen at phone width @phone', async ({ as }) => {
	const alice = await as(A);
	await alice.goto(C.url + '/');
	await blockButton(alice).scrollIntoViewIfNeeded();
	await expect(blockButton(alice)).toBeInViewport();
	await expect(muteButton(alice)).toBeVisible();
	php('communitykit_privacy_add( (int) $args[0], (int) $args[1], "block" ); return true;', [A.id, C.id]);
	await alice.goto(blockedScreen(A));
	const row = alice.locator('.communitykit-privacy-item').first();
	await expect(row).toBeVisible();
	const box = await row.boundingBox();
	const width = alice.viewportSize().width;
	expect(box.x + box.width).toBeLessThanOrEqual(width + 1);
	// By keyboard: at phone width a theme may float a button over the corner.
	await alice.locator('.communitykit-privacy-undo-button').first().focus();
	await alice.keyboard.press('Enter');
	await expect(alice.locator('.communitykit-privacy-item')).toHaveCount(0);
});

test('with the module off nothing is printed or loaded, and blocks are kept but not enforced', async ({ as }) => {
	php('communitykit_member_relation_add( (int) $args[0], (int) $args[1], "block" ); return true;', [A.id, B.id]);
	setOptions({ communitykit_settings: { ...settings, privacy: false } });
	try {
		const alice = await as(A);
		await alice.goto(C.url + '/');
		await expect(alice.locator('.communitykit-privacy-button')).toHaveCount(0);
		await expect(alice.locator('script[src*="privacy.js"], link[href*="privacy.css"]')).toHaveCount(0);
		const bob = await as(B);
		await bob.goto(A.url + '/');
		await expect(bob.locator('body')).not.toHaveClass(/error404/);
		expect(php('return communitykit_member_relation_exists( (int) $args[0], (int) $args[1], "block" );', [A.id, B.id])).toBe(true);
	} finally {
		php('communitykit_member_relation_remove( (int) $args[0], (int) $args[1], "block" ); return true;', [A.id, B.id]);
		setOptions({ communitykit_settings: { ...settings, privacy: true, privacy_mute: true } });
	}
});
