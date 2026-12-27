// Member Privacy (includes/member-privacy/, docs/features/member-privacy.md)
// in the browser: Settings > Privacy (choose, save, the notice, keyboard,
// phone width), then what a friend, a stranger and a visitor get: the closed
// profile, no buttons that would be refused, a message refused without losing
// its text, no place in the members list, no "last active". With the module
// off nothing of it is printed. Runs with the active theme and template pack
// (Legacy, Nouveau, Buddy Classic). Every way in that is no screen is in
// tests/integration/features/test-member-privacy.php.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, getOption, php, setOptions, uniq } from '../lib/wp.js';
import { makeFriends, postUpdate } from '../lib/data.js';
import { isNouveau, streamItems } from '../lib/pack.js';
import { restoreState } from '../lib/state.js';

let A; // alice: sets her privacy.
let B; // bob, her friend.
let C; // carol, a stranger.
let settings;
const tag = uniq('mpv');

const screen = (user) => user.url + '/settings/privacy/';
const field = (page, question) => page.locator('#communitykit-mp-' + question);
// The sentence, not the header: themes float all that is in the header, so
// the header itself has no height.
const closed = (page) => page.locator('.communitykit-closed-header .communitykit-closed-text');
const header = (page) => page.locator('#item-header-avatar img').first();
const addFriend = (page) => page.locator('#item-header .friendship-button.not_friends').first();
const directory = (user) => '/members/?members_search=' + user.login;
const inList = (page, user) => page.locator('#members-dir-list, #members-list').locator('a[href^="' + user.url + '"]');

/** Sets alice's answers, the rest open. */
const answers = (map) =>
	php('foreach ( communitykit_member_privacy_answers() as $q => $possible ) { communitykit_member_privacy_set( (int) $args[0], $q, $args[1][ $q ] ?? $possible[0] ); } return true;', [A.id, map]);

test.beforeAll(() => {
	settings = getOption('communitykit_settings');
	[A, B, C] = createMembers(3, 'e2empv');
	makeFriends(A.id, B.id);
	postUpdate(A.id, 'Alice says hello ' + tag);
	setOptions({ communitykit_settings: { ...settings, member_privacy: true } });
});

test.afterAll(() => {
	deleteUsers([A, B, C].filter(Boolean).map((u) => u.id));
	setOptions({ communitykit_settings: settings });
	restoreState();
});

test('the Privacy page: choose, save, the notice, and the answers are still there @phone', async ({ as }) => {
	answers({});
	const alice = await as(A);
	await alice.goto(screen(A));
	await expect(alice.locator('#buddypress').getByRole('heading', { name: 'Privacy', exact: true })).toBeVisible();
	await expect(field(alice, 'profile')).toHaveValue('all');
	await expect(field(alice, 'listed')).toBeChecked();

	// Labels and explanations belong to their fields.
	await expect(alice.getByLabel('Who can open my profile?')).toHaveAccessibleDescription(/Others see only your name and picture/);
	await expect(alice.getByLabel('Show when I was last active')).toHaveAccessibleDescription(/5 minutes ago/);

	await field(alice, 'profile').selectOption({ label: 'My friends' });
	await field(alice, 'requests').selectOption({ label: 'Friends of my friends' });
	await field(alice, 'messages').selectOption({ label: 'Nobody' });
	await alice.getByLabel('Show me in the members list and in search').uncheck();
	await alice.locator('#communitykit-mp-submit').click();
	await expect(alice.getByText('Your privacy settings have been saved.')).toBeVisible();
	await expect(field(alice, 'profile')).toHaveValue('friends');
	await expect(field(alice, 'requests')).toHaveValue('fof');
	await expect(field(alice, 'messages')).toHaveValue('nobody');
	await expect(field(alice, 'listed')).not.toBeChecked();
	await expect(field(alice, 'active')).toBeChecked();

	// Nothing is wider than the page, and the answers can be read in full.
	const wide = await alice.locator('#communitykit-member-privacy').evaluate((form) => {
		const right = document.documentElement.clientWidth;
		return [...form.querySelectorAll('*')].filter((e) => e.getBoundingClientRect().right > right + 1).length;
	});
	expect(wide).toBe(0);
	expect((await field(alice, 'requests').boundingBox()).width).toBeGreaterThan(140);
});

test('the Privacy page with the keyboard alone', async ({ as }) => {
	answers({});
	const alice = await as(A);
	await alice.goto(screen(A));
	await field(alice, 'profile').focus();
	await alice.keyboard.press('L'); // Types ahead to "Logged-in members".
	await alice.keyboard.press('Tab');
	await expect(field(alice, 'requests')).toBeFocused();
	await alice.keyboard.press('Tab');
	await alice.keyboard.press('Tab');
	await expect(field(alice, 'listed')).toBeFocused();
	await alice.keyboard.press('Tab');
	await alice.keyboard.press('Space');
	await alice.keyboard.press('Tab');
	await expect(alice.locator('#communitykit-mp-submit')).toBeFocused();
	await alice.keyboard.press('Enter');
	await expect(alice.getByText('Your privacy settings have been saved.')).toBeVisible();
	await expect(field(alice, 'profile')).toHaveValue('loggedin');
	await expect(field(alice, 'active')).not.toBeChecked();
});

test('only friends open the profile: the friend, the stranger who asks to be one, the visitor @phone', async ({ as, page }) => {
	answers({ profile: 'friends' });
	const bob = await as(B);
	await bob.goto(A.url + '/');
	await expect(closed(bob)).toHaveCount(0);
	await expect(streamItems(bob).filter({ hasText: tag }).first()).toBeVisible();

	const carol = await as(C);
	for (const tab of ['/', '/profile/', '/friends/']) {
		await carol.goto(A.url + tab);
		await expect(closed(carol)).toBeVisible();
		await expect(carol.getByText(/^Only .+'s friends can open this profile\.$/)).toBeVisible();
		await expect(carol.getByText('Alice says hello ' + tag)).toHaveCount(0);
		await expect(carol.locator('#item-nav, #object-nav, #whats-new-form, #send-private-message, #post-mention')).toHaveCount(0);
	}
	await expect(carol.locator('meta[name="robots"]').first()).toHaveAttribute('content', /noindex/);
	await addFriend(carol).click();
	await expect(carol.locator('#item-header .friendship-button.pending_friend, #item-header .friendship-button.pending').first()).toBeVisible();
	await expect.poll(() => php('return friends_check_friendship_status( (int) $args[0], (int) $args[1] );', [C.id, A.id])).toBe('pending');
	php('$id = friends_get_friendship_id( (int) $args[0], (int) $args[1] ); $f = new BP_Friends_Friendship( $id ); $f->delete(); return true;', [C.id, A.id]);

	await page.goto(A.url + '/');
	await expect(closed(page)).toBeVisible();
	await expect(page.locator('#item-header .generic-button')).toHaveCount(0);

	// Her posts are where they were.
	await carol.goto('/activity/');
	await expect(streamItems(carol).filter({ hasText: 'Alice says hello ' + tag }).first()).toBeVisible();

	answers({ profile: 'loggedin' });
	await carol.goto(A.url + '/');
	await expect(closed(carol)).toHaveCount(0);
	await page.goto(A.url + '/');
	await expect(page.getByText('Only logged-in members can open this profile.')).toBeVisible();
});

test('nobody asks and nobody writes: no buttons; a message to her is refused and its text kept', async ({ as }) => {
	answers({ requests: 'nobody', messages: 'nobody' });
	const carol = await as(C);
	await carol.goto(A.url + '/');
	await expect(header(carol)).toBeVisible();
	await expect(addFriend(carol)).toHaveCount(0);
	await expect(carol.locator('#send-private-message')).toHaveCount(0);

	// The address BuddyPress's button would have: the name is not filled in.
	await carol.goto(C.url + '/messages/compose/?r=' + A.login);
	await expect(carol.getByText(/does not take private messages from you/)).toBeVisible();
	await expect(carol).not.toHaveURL(/[?&]r=/);

	// Typed in by hand.
	await carol.goto(C.url + '/messages/compose/');
	const text = 'A long story ' + tag;
	if (isNouveau()) {
		await carol.locator('#send-to-input').fill('@' + A.login + ' ');
		await carol.locator('#subject').fill('Hello');
		const editor = carol.frameLocator('#message_content_ifr').locator('body');
		await editor.click();
		await editor.pressSequentially(text);
		await carol.locator('#bp-messages-send').click();
		await expect(carol.getByText(/Your message was not sent: .+ does not take private messages from you\./)).toBeVisible();
		await expect(editor).toContainText(text);
	} else {
		await carol.locator('#send-to-usernames').evaluate((e, name) => { e.className = name; }, A.login); // BuddyPress's script sends the names in its class.
		await carol.locator('#subject').fill('Hello');
		await carol.locator('#message_content').fill(text);
		await carol.locator('#send').click();
		await expect(carol.getByText(/Your message was not sent: .+ does not take private messages from you\./)).toBeVisible();
		await expect(carol.locator('#message_content')).toHaveValue(text);
	}
	await expect(carol.locator('#subject')).toHaveValue('Hello');
	expect(php('return (int) messages_get_unread_count( (int) $args );', A.id)).toBe(0);
});

test('not in the members list, and no last activity, except for her friend @phone', async ({ as, page }) => {
	answers({ listed: 'no', active: 'no' });
	const bob = await as(B);
	await bob.goto(directory(A));
	await expect(inList(bob, A).locator('visible=true').first()).toBeVisible();
	const row = bob.locator('#members-dir-list li, #members-list li').filter({ has: bob.locator('a[href^="' + A.url + '"]') }).first();
	await expect(row).not.toContainText(/active .*ago|seconds? ago|minutes? ago|recently active/i);
	await bob.goto(A.url + '/');
	await expect(header(bob)).toBeVisible();
	await expect(bob.locator('#item-header')).not.toContainText(/ago/);

	const carol = await as(C);
	for (const other of [carol, page]) {
		await other.goto(directory(A));
		await expect(other.getByText(/no members were found/i).first()).toBeVisible();
		await expect(inList(other, A)).toHaveCount(0);
	}
	// Her profile itself is open.
	await carol.goto(A.url + '/');
	await expect(closed(carol)).toHaveCount(0);
	await expect(streamItems(carol).filter({ hasText: tag }).first()).toBeVisible();
});

test('module off: no page, no stylesheet, everything open', async ({ as }) => {
	answers({ profile: 'friends', listed: 'no' });
	setOptions({ communitykit_settings: { ...settings, member_privacy: false } });
	const carol = await as(C);
	await carol.goto(A.url + '/');
	await expect(closed(carol)).toHaveCount(0);
	await expect(streamItems(carol).filter({ hasText: tag }).first()).toBeVisible();
	const alice = await as(A);
	await alice.goto(A.url + '/settings/');
	await expect(alice.locator('a[href$="/settings/privacy/"]')).toHaveCount(0);
	expect(await alice.content()).not.toContain('member-privacy');
	setOptions({ communitykit_settings: { ...settings, member_privacy: true } });
});
