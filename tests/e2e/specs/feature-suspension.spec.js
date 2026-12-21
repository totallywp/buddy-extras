// What a suspended member can and cannot do in the browser
// (includes/core/safety/gate*.php, docs/foundation/safety.md "What a
// suspension stops"), with whatever theme and template pack the site uses.
//
// - Every screen a member visits: no control that takes part, the line in
//   the place of a form, the content still there. The same list of controls
//   finds plenty for a member who is not suspended, so it cannot pass empty.
// - Report, Block, Mute and the account settings are there and work.
// - A page opened before the suspension: its form, buttons and a REST
//   request are refused with the sentence, and nothing is written.
// - Phone width, right to left, and JavaScript off.

import { test, expect } from '../lib/fixtures.js';
import { cookiesFor, createMembers, deleteUsers, php, setExtrasModules, SITE_URL, uniq } from '../lib/wp.js';
import { createGroup } from '../lib/data.js';
import { restoreState } from '../lib/state.js';
import { proRuns } from '../lib/pro.js';
import { suspendMember } from '../lib/safety.js';

let S; // Suspended.
let F; // Free: the same things, not suspended.
let A; // Alice, who writes.
let T; // Friend of both.
let R; // Asked both to be friends.
let data;
let UNTIL;
let SENTENCE;
let DAY;

/** Everything that takes part, by what the packs, the theme, bbPress and this plugin print. */
const TAKES_PART = [
	'#whats-new-form', '#whats-new', '.ac-form', 'a.acomment-reply', 'a.fav', 'a.unfav', 'button.fav', 'button.unfav',
	'.buddy-extras-reactions__toggle', '.buddy-extras-reactions__main', '.buddy-extras-poll__input', '.buddy-extras-poll__vote',
	'.buddy-extras-action:not(.buddy-extras-action--report)', '.buddy-extras-edit-button', '.buddy-extras-tag-button', '.buddy-extras-album-button',
	'.buddy-extras-composer-tool', '.buddy-extras-uploader', '.buddy-extras-follow-button', '.friendship-button.not_friends', '.friendship-button.awaiting_response', 'a.add.friendship-button',
	'#post-mention', '#send-private-message', '.group-button.join-group', '.group-button.request-membership', '.group-button.accept-invite',
	'a.accept', 'a.reject', 'button.accept', 'button.reject', '#create-group-form', '#send-invite-form', '#request-membership-form', '#group-settings-form',
	'#profile-edit-form', '#avatar-upload-form', '.bp-uploader', '#drag-drop-area', '#send_message_form', '#bp-messages-send', '#send-reply', '#send_reply_button',
	'#commentform', '.comment-reply-link', 'form#new-post', '.bbp-topic-edit-link', '.bbp-reply-edit-link', '.bbp-reply-to-link', '.bbp-topic-reply-link', '.subscription-toggle', '.favorite-toggle',
].join(', ');
const NAMES = /^(add friend|follow( .*)?|public message|private message|compose|join group|request membership|create a group|accept( friendship)?|reject( friendship)?|reply|comment( \d+)?|favorite|mark as favorite|like|unlike|share|save|save post|pin.*|edit|edit topic|vote|change vote|close poll|post update|send reply|subscribe|unsubscribe)$/i;

const offers = (page) =>
	page.evaluate(
		([selector, names]) => {
			const re = new RegExp(names, 'i');
			const shown = (el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
			const found = new Set(Array.from(document.querySelectorAll(selector)).filter(shown));
			document.querySelectorAll('a, button, input[type="submit"], input[type="button"]').forEach((el) => {
				const name = (el.getAttribute('aria-label') || el.value || el.textContent || '').replace(/\s+/g, ' ').trim();
				// The tabs of a profile stay (Profile > Edit leads to the line).
				if (shown(el) && re.test(name) && !el.closest('#subnav, #wpadminbar')) {
					found.add(el);
				}
			});
			return Array.from(found, (el) => el.outerHTML.replace(/\s+/g, ' ').slice(0, 160));
		},
		[TAKES_PART, NAMES.source]
	);

const suspend = (id, until = UNTIL) =>
	expect(suspendMember(id, { message: 'Please stop.', until })).toBeGreaterThan(0);
const free = (id) => php('buddy_extras_lift_suspension( (int) $args, 0 ); return true;', id);
/** What a member has written, to compare before and after. */
const written = (id) =>
	php(
		`global $wpdb; $bp = buddypress(); $id = (int) $args;
		return array(
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', $bp->activity->table_name, $id ) ),
			count( array_filter( (array) bp_get_user_meta( $id, 'bp_favorite_activities', true ) ) ),
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE sender_id = %d', $bp->messages->table_name_messages, $id ) ),
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE initiator_user_id = %d', $bp->friends->table_name, $id ) ),
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND is_confirmed = 1', $bp->groups->table_name_members, $id ) ),
			(int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_author = %d', $wpdb->posts, $id ) ),
			(int) get_comments( array( 'user_id' => $id, 'count' => true, 'status' => 'any' ) ),
			bp_core_get_user_displayname( $id ),
		);`,
		id
	);

test.beforeAll(() => {
	test.skip(!php('return function_exists( "bp_is_active" ) && bp_is_active( "activity" ) && bp_is_active( "friends" ) && bp_is_active( "groups" ) && bp_is_active( "messages" );'), 'needs BuddyPress\'s components');
	[S, F, A, T, R] = createMembers(5, 'e2esusp');
	setExtrasModules({ moderation: true, warnings_enabled: true, suspensions_enabled: true, suspension_longest: 0, privacy: true, reactions: true, polls: true, sharing: true, bookmarks: true, pinned_posts: true, following: true, edit_activity: true, wall: true });
	const open = createGroup(A.id, uniq('so'));
	const ours = createGroup(A.id, uniq('sm'));
	const closed = createGroup(A.id, uniq('sc'));
	data = php(
		`list( $s, $f, $a, $t, $r, $ours, $closed, $tag ) = $args;
		$out = array();
		$out['post'] = (int) bp_activity_post_update( array( 'user_id' => $a, 'content' => 'A post of Alice ' . $tag ) );
		$out['reply'] = (int) bp_activity_new_comment( array( 'user_id' => $t, 'activity_id' => $out['post'], 'content' => 'A reply to read ' . $tag, 'skip_notification' => true ) );
		bp_activity_add_user_favorite( $out['post'], $t );
		$out['poll'] = (int) bp_activity_post_update( array( 'user_id' => $a, 'content' => 'A poll of Alice ' . $tag ) );
		// With Buddy Extras Pro a poll, without it a post like the other.
		if ( function_exists( 'buddy_extras_polls_save' ) ) buddy_extras_polls_save( $out['poll'], array( 'question' => '', 'options' => array( array( 'id' => 'aaaaaaaa', 'label' => 'The coast' ), array( 'id' => 'bbbbbbbb', 'label' => 'The lakes' ) ), 'multiple' => false, 'closes' => time() + 3 * DAY_IN_SECONDS, 'closed' => 0 ) );
		groups_edit_group_settings( $closed, 0, 'private' );
		$out['forum'] = function_exists( 'bbp_insert_forum' ) ? bbp_insert_forum( array( 'post_title' => 'Suspension forum ' . $tag, 'post_author' => 1 ) ) : 0;
		$topic = function ( $by ) use ( $out, $tag ) {
			$id = $out['forum'] ? bbp_insert_topic( array( 'post_parent' => $out['forum'], 'post_title' => 'Topic of ' . $by . ' ' . $tag, 'post_content' => 'Topic text', 'post_author' => $by ), array( 'forum_id' => $out['forum'] ) ) : 0;
			return $id ? array( 'id' => $id, 'url' => bbp_get_topic_permalink( $id ) ) : null;
		};
		$out['topic'] = $topic( $a );
		$out['forumUrl'] = $out['forum'] ? bbp_get_forum_permalink( $out['forum'] ) : '';
		$blog = wp_insert_post( array( 'post_title' => 'Suspension blog ' . $tag, 'post_content' => 'Words', 'post_status' => 'publish', 'post_author' => $a, 'comment_status' => 'open' ) );
		wp_insert_comment( array( 'comment_post_ID' => $blog, 'user_id' => $t, 'comment_author' => 'T', 'comment_content' => 'A comment to read', 'comment_approved' => 1 ) );
		$out['blog'] = array( 'id' => $blog, 'url' => get_permalink( $blog ) );
		foreach ( array( $s, $f ) as $m ) {
			friends_add_friend( $m, $t, true );
			friends_add_friend( $r, $m );
			groups_join_group( $ours, $m );
			groups_invite_user( array( 'user_id' => $m, 'group_id' => $closed, 'inviter_id' => $a, 'send_invite' => 1 ) );
			$out[ $m ] = array(
				'post' => (int) bp_activity_post_update( array( 'user_id' => $m, 'content' => 'An own post ' . $tag ) ),
				'topic' => $topic( $m ),
				'thread' => (int) messages_new_message( array( 'sender_id' => $a, 'recipients' => array( $m ), 'subject' => 'A letter', 'content' => 'Words to read' ) ),
			);
		}
		return $out;`,
		[S.id, F.id, A.id, T.id, R.id, ours.id, closed.id, uniq('x')]
	);
	Object.assign(data, { open, ours, closed });
	UNTIL = Math.floor(Date.now() / 1000) + 5 * 86400;
	suspend(S.id);
	[SENTENCE, DAY] = php('return array( buddy_extras_suspension_sentence( (int) $args[0] ), wp_date( "j F", (int) $args[1] ) );', [S.id, UNTIL]);
	// The site's own order: "24 December" or "December 24".
	if (/F j/.test(php('return get_option( "date_format" );'))) {
		DAY = DAY.split(' ').reverse().join(' ');
	}
	expect(SENTENCE).toMatch(/^Your account is suspended until .+\.$/);
});

test.afterAll(() => {
	restoreState();
	if (data) {
		php(
			`foreach ( $args['groups'] as $g ) { groups_delete_group( (int) $g ); }
			foreach ( $args['posts'] as $p ) { wp_delete_post( (int) $p, true ); }
			return true;`,
			{ groups: [data.open, data.ours, data.closed].map((g) => g.id), posts: [data.topic && data.topic.id, data[S.id].topic && data[S.id].topic.id, data[F.id].topic && data[F.id].topic.id, data.forum, data.blog.id].filter(Boolean) }
		);
	}
	deleteUsers([S, F, A, T, R].filter(Boolean).map((m) => m.id));
});

/** The screens of a member: address, what must be there to read, the line in the place of a form. */
const screens = (me) => [
	['the stream', '/activity/', null, 'post'],
	['a single post', '/activity/p/' + data.post + '/', 'A reply to read', null],
	['an own post', '/activity/p/' + data[me.id].post + '/', 'An own post', null],
	['a poll', '/activity/p/' + data.poll + '/', proRuns() ? 'The coast' : null, null],
	['the own profile', me.url + '/activity/', 'An own post', 'post'],
	['a member\'s profile', A.url + '/activity/', 'A post of Alice', null],
	['a friend\'s profile', T.url + '/', null, null],
	['friend requests', me.url + '/friends/requests/', R.login, null],
	['the members', '/members/', null, null],
	['the groups', '/groups/', null, null],
	['an open group', data.open.url, null, null],
	['an own group', data.ours.url, null, 'post'],
	['invitations', me.url + '/groups/invites/', 'E2E group', null],
	['the messages', me.url + '/messages/', null, null],
	['a conversation', me.url + '/messages/view/' + data[me.id].thread + '/', 'Words to read', 'account'],
	['writing a message', me.url + '/messages/compose/', null, 'account'],
	['profile edit', me.url + '/profile/edit/', null, 'profile'],
	['profile photo', me.url + '/profile/change-avatar/', null, 'profile'],
	['cover image', me.url + '/profile/change-cover-image/', null, 'profile'],
	['a blog post', data.blog.url, 'A comment to read', 'post'],
	...(data.forum ? [['a forum', data.forumUrl, null, null], ['a topic', data.topic.url, 'Topic text', null], ['an own topic', data[me.id].topic.url, 'Topic text', null]] : []),
];

test('no screen offers to take part; a line stands where a form was', async ({ as }) => {
	const lines = { post: `You can post again on ${DAY}.`, profile: `You can change your profile again on ${DAY}.`, account: SENTENCE };

	// The same screens for a member who is not suspended: nothing of this is
	// there, and the list of controls finds plenty, so it cannot pass empty.
	const other = await as(F);
	const postForm = {};
	let found = 0;
	for (const [name, url] of screens(F)) {
		await other.goto(url);
		await expect.soft(other.locator('.buddy-extras-suspended-line, #buddy_extras_suspended-css'), name).toHaveCount(0);
		postForm[name] = await other.locator('#whats-new-form').isVisible();
		found += (await offers(other)).length;
	}
	expect(found).toBeGreaterThan(40);

	const page = await as(S);
	for (const [name, url, text, line] of screens(S)) {
		await page.goto(url);
		if (text) {
			await expect.soft(page.getByText(text).filter({ visible: true }).first(), name).toBeVisible();
		}
		// With the Wall there is also a form on the profile of somebody else.
		const expected = line || (postForm[name] ? 'post' : null);
		await expect.soft(page.locator('.buddy-extras-suspended-line'), name).toHaveText(expected ? [lines[expected]] : []);
		expect.soft(await offers(page), name).toEqual([]);
	}

	// Creating a group: the directory has no button, the address leads away.
	await page.goto('/groups/create/');
	expect(await offers(page)).toEqual([]);

	// The poll (Buddy Extras Pro) looks like one, and does not ask for the vote.
	if (!proRuns()) {
		return;
	}
	await page.goto('/activity/p/' + data.poll + '/');
	const option = page.locator('.buddy-extras-poll__option').first();
	expect(await option.evaluate((el) => getComputedStyle(el).listStyleType)).toBe('none');
	await expect(page.locator('.buddy-extras-poll__meta').first()).toHaveText(/^Closes in \d+ days$/);
});

test('without an end date the lines say so', async ({ as }) => {
	free(S.id);
	suspend(S.id, 0);
	try {
		const page = await as(S);
		await page.goto('/activity/');
		await expect(page.locator('.buddy-extras-suspended-line')).toHaveText('You cannot post while your account is suspended.');
		await page.goto(S.url + '/profile/edit/');
		await expect(page.locator('.buddy-extras-suspended-line')).toHaveText('You cannot change your profile while your account is suspended.');
	} finally {
		free(S.id);
		suspend(S.id);
	}
});

test('reporting, muting and deleting still work @phone', async ({ as }) => {
	const page = await as(S);
	await page.goto('/activity/p/' + data.post + '/');
	// Reporting is in Buddy Extras Pro.
	if (proRuns()) {
		const report = page.locator(`#activity-${data.post} .buddy-extras-action--report`).first();
		await report.click();
		const dialog = page.getByRole('dialog');
		await dialog.getByRole('radio', { name: 'Spam' }).check();
		await dialog.getByRole('button', { name: 'Send report' }).click();
		await expect(dialog.getByRole('status')).toHaveText('Thanks for your report. The moderators will review it.');
		await dialog.getByRole('button', { name: 'Close' }).click();
	}

	await page.goto(A.url + '/');
	const mute = page.locator('[data-buddy-extras-privacy="mute"]').filter({ visible: true }).first();
	await expect(page.locator('[data-buddy-extras-privacy="block"], a[href*="buddy_extras_privacy=block"], a[href*="block"]').filter({ visible: true }).first()).toBeVisible();
	await mute.click();
	await expect.poll(() => php('return buddy_extras_member_relation_exists( (int) $args[0], (int) $args[1], "mute" );', [S.id, A.id])).toBe(true);
	php('buddy_extras_member_relation_remove( (int) $args[0], (int) $args[1], "mute" ); return true;', [S.id, A.id]);

	const own = php('wp_set_current_user( 0 ); return (int) bp_activity_add( array( "user_id" => (int) $args, "component" => "activity", "type" => "activity_update", "content" => "To delete" ) );', S.id);
	await page.goto('/activity/p/' + own + '/');
	await page.locator(`#activity-${own} a.delete-activity, #activity-${own} a.delete-activity-single`).first().click();
	await expect.poll(() => php('return ! ( new BP_Activity_Activity( (int) $args ) )->id;', own)).toBe(true);
});

test('the account settings work: a new password', async ({ as }) => {
	// A member of its own: a new password ends the other sessions of a member.
	const [member] = createMembers(1, 'e2esusppass');
	try {
		suspend(member.id);
		const page = await as(member);
		await page.goto(member.url + '/settings/');
		await page.locator('#pwd').fill(member.pass);
		const next = 'New-' + member.pass;
		const change = page.locator('.wp-generate-pw').filter({ visible: true });
		if (await change.count()) {
			await change.first().click();
		}
		await page.locator('#pass1').fill(next);
		const again = page.locator('#pass2');
		if (await again.isVisible()) {
			await again.fill(next);
		}
		await page.locator('#submit').click();
		await expect(page.getByText(/settings have been saved/i).first()).toBeVisible();
		expect(php('return wp_check_password( $args[1], get_userdata( (int) $args[0] )->user_pass, (int) $args[0] );', [member.id, next])).toBe(true);

		for (const screen of ['notifications', 'profile', 'data', 'delete-account', 'privacy']) {
			const response = await page.goto(member.url + '/settings/' + screen + '/');
			if (response.status() === 200 && page.url().includes('/settings/' + screen)) {
				await expect(page.locator('#buddypress form, #item-body form').filter({ visible: true }).first(), screen).toBeVisible();
			}
		}
	} finally {
		deleteUsers([member.id]);
	}
});

test('a page that was open before the suspension is refused with the sentence, and nothing is written', async ({ browser, as, guard }) => {
	const [member] = createMembers(1, 'e2esuspopen');
	try {
		const page = await as(member);
		const form = await as(member);
		await page.goto('/activity/');
		// From the directory: Nouveau shows no answer at all in a profile's header.
		await form.goto('/members/');
		await expect(page.locator('#whats-new')).toBeVisible();
		const friend = form.locator('#members-dir-list').getByText('Add Friend').first();
		await expect(friend).toBeVisible();
		const nonce = await page.evaluate(() => fetch('/wp-admin/admin-ajax.php?action=rest-nonce').then((r) => r.text()));
		const plain = await browser.newContext({ javaScriptEnabled: false, baseURL: SITE_URL });
		await plain.addCookies(cookiesFor(member.id));
		const noscript = await plain.newPage();
		await noscript.goto(data.forum ? data.topic.url : data.blog.url);

		suspend(member.id);
		const before = written(member.id);

		// The post form, over admin-ajax.
		await page.locator('#whats-new').click();
		await page.locator('#whats-new').pressSequentially('Too late');
		await page.locator('#aw-whats-new-submit').click();
		await expect(page.getByText(SENTENCE).first()).toBeVisible();

		// A button.
		await friend.click();
		await expect(form.getByText(SENTENCE).first()).toBeVisible();

		// REST, with a good nonce.
		const rest = await page.evaluate(
			([n]) => fetch('/wp-json/buddypress/v1/activity', { method: 'POST', headers: { 'X-WP-Nonce': n, 'Content-Type': 'application/json' }, body: JSON.stringify({ content: 'Too late', type: 'activity_update' }) }).then(async (r) => [r.status, await r.json()]),
			[nonce]
		);
		expect(rest[0]).toBe(403);
		expect(rest[1]).toMatchObject({ code: 'buddy_extras_suspended', message: SENTENCE });

		// A form without JavaScript, on a page without BuddyPress's notices.
		if (data.forum) {
			await noscript.locator('#bbp_reply_content').fill('Too late');
			await noscript.locator('#bbp_reply_submit').click();
			await expect(noscript.getByRole('alert').getByText(SENTENCE)).toBeVisible();
			expect(await offers(noscript)).toEqual([]);
		}
		await noscript.goto('/activity/');
		await expect(noscript.locator('.buddy-extras-suspended-line')).toHaveText(`You can post again on ${DAY}.`);
		await plain.close();

		expect(written(member.id)).toEqual(before);

		// Over: the next page has everything again.
		free(member.id);
		await page.goto('/activity/');
		await expect(page.locator('#whats-new')).toBeVisible();
		await expect(page.locator('.buddy-extras-suspended-line')).toHaveCount(0);
	} finally {
		deleteUsers([member.id]);
	}
	guard.allow(/403/);
});

test('phone width and right to left: nothing sticks out, no empty row of buttons @phone', async ({ as }) => {
	// Without Report nothing is left under somebody else's post.
	setExtrasModules({ moderation: false });
	try {
		const page = await as(S);
		const other = await as(F);
		const wider = (p) => p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
		const empty = () =>
			page.evaluate(() =>
				Array.from(document.querySelectorAll('.activity-meta'))
					.filter((el) => el.offsetHeight > 0 && !Array.from(el.querySelectorAll('a, button')).some((b) => b.offsetHeight > 0))
					.map((el) => el.outerHTML.slice(0, 300))
			);
		for (const url of ['/activity/', A.url + '/activity/']) {
			await Promise.all([page.goto(url), other.goto(url)]);
			// On a phone Nouveau's own header of a profile sticks out by 12 pixels for everybody.
			expect(await wider(page), url).toBeLessThanOrEqual(Math.max(0, await wider(other)));
			expect(await empty(), url).toEqual([]);
		}

		// The line keeps the page's distance from the edge of the screen.
		for (const url of [S.url + '/activity/', S.url + '/profile/edit/', data.ours.url, data.blog.url, '/activity/']) {
			await page.goto(url);
			const box = await page.locator('.buddy-extras-suspended-line').boundingBox();
			expect(box.x, url).toBeGreaterThanOrEqual(10);
		}
		await page.evaluate(() => {
			document.documentElement.dir = 'rtl';
			document.body.classList.add('rtl');
		});
		const line = await page.locator('.buddy-extras-suspended-line').evaluate((el) => {
			const range = document.createRange();
			range.selectNodeContents(el);
			const [text, box] = [range.getBoundingClientRect(), el.getBoundingClientRect()];
			return { start: Math.round(box.right - text.right), inside: text.left >= box.left && box.right <= document.documentElement.clientWidth + 1 };
		});
		expect(line).toEqual({ start: 0, inside: true });
		expect(await empty()).toEqual([]);
	} finally {
		setExtrasModules({ moderation: true });
	}
});
