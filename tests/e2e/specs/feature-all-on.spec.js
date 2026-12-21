// Every module switched on at once, with whichever theme and template pack
// the site uses. The module sessions each tested their own module with the
// others mostly off; this spec checks that together they still load cleanly
// (the fixtures fail a test on a console error, a failed request or a new
// PHP notice): the activity page, a profile, a group, the member's Settings
// screens and every tab of Settings > Buddy Extras, desktop and phone; that
// the buttons under a post do not overlap; that a post can be made, answered
// and liked; that the post of a new member waits; and that a moderator can
// open every view of Moderation. The safety tools have switches of their own
// on their pages, which are on here too. Waiting, warning and Moderation are in
// Buddy Extras Pro: without it those parts are left out, and the rest is the
// same with the modules of this plugin alone.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, getOption, php, setExtrasModules, setOptions, uniq } from '../lib/wp.js';
import { createGroup, makeFriends, postUpdate } from '../lib/data.js';
import { restoreState } from '../lib/state.js';
import { openPostForm, streamItems } from '../lib/pack.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

let A; // Posts and looks around.
let B; // A's friend, whose post A sees.
let C; // New: what C posts waits for a moderator.
let group;
let post;
let waiting; // C's post.
let since; // Since when the site has rules for new members.
let pro; // Whether the modules of Buddy Extras Pro are on too.
let before; // Newest lines of the safety tables before this spec.
const tag = uniq('allon');

test.beforeAll(() => {
	test.skip(!php('return function_exists( "bp_is_active" ) && bp_is_active( "activity" );'), 'needs BuddyPress with Activity');
	pro = proRuns();
	const ids = php('return array_keys( buddy_extras_registered_modules() );');
	const on = Object.fromEntries(ids.map((id) => [id, true]));
	// The GIF Picker shows its tool only with a key; nothing here opens it.
	on.gifs_api_key = 'E2eTestKey';
	// The tools inside the safety modules.
	Object.assign(on, {
		warnings_enabled: true, suspensions_enabled: true,
		approval_enabled: true, approval_who: 'new', approval_replies: true, approval_hold_keywords: true, approval_notify: true,
		new_members_enabled: true, new_member_days: 7, new_member_no_links: true, new_member_no_photos: true, new_member_no_mentions: true, new_member_no_messages: true, new_member_no_groups: true, new_member_requests: 5,
		fast_posting_enabled: true,
	});
	since = getOption('buddy_extras_posting_rules_since');
	setExtrasModules(on);
	setOptions({ buddy_extras_posting_rules_since: Math.floor(Date.now() / 1000) - 400 * 86400 });
	[A, B, C] = createMembers(3, 'e2eall');
	before = php(
		`global $wpdb; if ( class_exists( 'Buddy_Extras_Reports' ) ) { Buddy_Extras_Reports::maybe_install(); } Buddy_Extras_Safety_Schema::maybe_install();
		foreach ( array( $args[0], $args[1] ) as $id ) { $wpdb->update( $wpdb->users, array( 'user_registered' => '2024-01-01 00:00:00' ), array( 'ID' => (int) $id ) ); clean_user_cache( (int) $id ); }
		return array( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Buddy_Extras_Safety_Schema::log_table() ) ), (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Buddy_Extras_Safety_Schema::actions_table() ) ) );`,
		[A.id, B.id]
	);
	makeFriends(A.id, B.id);
	group = createGroup(A.id, 'e2eall');
	post = postUpdate(B.id, 'Every module on ' + tag);
	if (!pro) {
		return;
	}
	waiting = php(
		`add_filter( 'buddy_extras_posting_rules_apply', '__return_true' ); wp_set_current_user( (int) $args[0] );
		return (int) bp_activity_post_update( array( 'user_id' => (int) $args[0], 'content' => $args[1] ) );`,
		[C.id, 'From somebody new ' + tag]
	);
	expect(
		php(
			`$r = array( buddy_extras_activity_is_waiting( (int) $args[3] ), buddy_extras_moderation_report( (int) $args[0], 'activity', (int) $args[2], 'spam', 'Please look' ), buddy_extras_warn_member( (int) $args[1], array( 'reason' => 'spam', 'message' => 'No adverts, please.', 'by' => 1 ) ) );
			return array_map( function ( $x ) { return is_wp_error( $x ) ? $x->get_error_message() : (bool) $x; }, $r );`,
			[A.id, C.id, post, waiting]
		)
	).toEqual([true, true, true]);
});

test.afterAll(() => {
	if (group) {
		php('groups_delete_group( (int) $args ); return true;', group.id);
	}
	if (A) {
		php(
			`foreach ( class_exists( 'Buddy_Extras_Reports' ) ? Buddy_Extras_Reports::query( array() ) : array() as $r ) {
				if ( in_array( (int) $r->reporter_id, $args, true ) ) {
					buddy_extras_notification_delete( 'moderation_report', array( 'item_id' => $r->id ) );
					Buddy_Extras_Reports::delete( array( 'ids' => array( $r->id ) ) );
				}
			}
			return true;`,
			[A.id, B.id, C.id]
		);
		php(
			`global $wpdb; $t = buddypress()->activity->table_name;
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id IN ( %d, %d, %d )", $args[0], $args[1], $args[2] ) ) as $id ) { bp_activity_delete( array( 'id' => (int) $id ) ); }
			return true;`,
			[A.id, B.id, C.id]
		);
	}
	deleteUsers([A && A.id, B && B.id, C && C.id]);
	if (before) {
		php(
			`global $wpdb;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', Buddy_Extras_Safety_Schema::log_table(), $args[0] ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', Buddy_Extras_Safety_Schema::actions_table(), $args[1] ) );
			return true;`,
			before
		);
		setOptions({ buddy_extras_posting_rules_since: since });
	}
	restoreState();
});

const directory = () => php('return bp_get_activity_directory_permalink();');

/**
 * The visible buttons and links under a post must not cover each other.
 */
async function expectNoOverlap(entry) {
	const boxes = await entry.locator('.activity-meta').first().evaluate((meta) =>
		Array.from(meta.querySelectorAll(':scope > *, :scope > .generic-button > a'))
			.filter((el) => el.offsetWidth > 0 && el.offsetHeight > 0 && !el.querySelector('.generic-button'))
			.map((el) => {
				const r = el.getBoundingClientRect();
				return { name: (el.textContent || el.getAttribute('aria-label') || el.className).trim().slice(0, 30), x: r.left, y: r.top, w: r.width, h: r.height };
			})
	);
	expect(boxes.length).toBeGreaterThan(0);
	const overlaps = [];
	for (let i = 0; i < boxes.length; i++) {
		for (let j = i + 1; j < boxes.length; j++) {
			const a = boxes[i];
			const b = boxes[j];
			const w = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
			const h = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
			// A pixel of border shared is not an overlap; a link inside its own wrapper is not either.
			if (w > 2 && h > 2 && !(a.x <= b.x && a.y <= b.y && a.x + a.w >= b.x + b.w && a.y + a.h >= b.y + b.h) && !(b.x <= a.x && b.y <= a.y && b.x + b.w >= a.x + a.w && b.y + b.h >= a.y + a.h)) {
				overlaps.push(a.name + ' / ' + b.name);
			}
		}
	}
	expect(overlaps, 'buttons under the post overlap').toEqual([]);
}

test('the activity page with every module on: buttons side by side, and a post', { tag: '@phone' }, async ({ as }) => {
	const page = await as(A);
	await page.goto(directory());
	const entry = page.locator('#activity-' + post);
	await expect(entry).toBeVisible();
	await expectNoOverlap(entry);
	// For a person to look at (test-results/, not compared).
	await entry.screenshot({ path: test.info().outputPath('entry.png') });

	// With the Rich Text Editor on, the member types into its surface (the
	// textarea is hidden and only holds what is sent).
	if (php('return buddy_extras_is_module_active( "rich_text" );')) {
		const editor = page.locator('#whats-new-form .buddy-extras-rt-surface');
		await expect(editor).toBeVisible();
		await editor.click();
		await page.keyboard.type('All on post ' + tag);
		await expect(page.locator('#whats-new')).toHaveValue('All on post ' + tag);
	} else {
		await openPostForm(page);
		await page.locator('#whats-new').fill('All on post ' + tag);
	}
	await page.locator('#whats-new-form').screenshot({ path: test.info().outputPath('post-form.png') });
	// The tools' icons are drawn with the icon font (Buddy Classic's phone
	// styles force a text font on every element, not on ::before).
	const fonts = await page.locator('#whats-new-form .buddy-extras-composer-tool .dashicons').evaluateAll((icons) => icons.map((i) => window.getComputedStyle(i, '::before').fontFamily));
	for (const font of fonts) {
		expect(font).toContain('dashicons');
	}
	await page.locator('#aw-whats-new-submit').click();
	const mine = streamItems(page).filter({ hasText: 'All on post ' + tag }).first();
	await expect(mine).toBeVisible();
	// The author's own post has the most buttons (Edit, Pin, Delete besides the others).
	await page.reload();
	await expect(mine).toBeVisible();
	await expectNoOverlap(mine);
	await mine.screenshot({ path: test.info().outputPath('own-entry.png') });
	expect(php('global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM " . buddypress()->activity->table_name . " WHERE user_id = %d AND content LIKE %s", $args[0], "%" . $wpdb->esc_like( $args[1] ) . "%" ) );', [A.id, 'All on post ' + tag])).toBe(1);
});

test('a profile, a group and the member\'s settings with every module on', { tag: '@phone' }, async ({ as }) => {
	const page = await as(A);
	// A friend's profile (Follow, Block, Mute, Report in its header), one's own, a group.
	for (const url of [B.url + '/', A.url + '/', group.url]) {
		const response = await page.goto(url);
		expect(response.status(), url).toBe(200);
		await expect(page.locator('body.buddypress'), url).toHaveCount(1);
	}
	for (const screen of ['settings/', 'settings/notifications/']) {
		const response = await page.goto(A.url + '/' + screen);
		expect(response.status(), screen).toBeLessThan(400);
	}
});

test('an ordinary member answers and likes a post; somebody new sees that theirs waits', { tag: '@phone' }, async ({ as }) => {
	const page = await as(A);
	await page.goto(B.url + '/');
	const entry = page.locator('#activity-' + post);
	await expect(entry).toBeVisible();
	await entry.locator('#acomment-comment-' + post).click();
	const form = page.locator('#ac-form-' + post);
	await form.locator(pro ? '.buddy-extras-rt-surface' : 'textarea').first().click();
	await page.keyboard.type('All on reply ' + tag);
	await form.locator('[name="ac_form_submit"]').click();
	await expect(page.locator('[id^="acomment-"]').filter({ hasText: 'All on reply ' + tag }).first()).toBeVisible();

	await entry.locator('.activity-meta').first().locator('a.fav').click();
	await expect(entry.locator('.activity-meta').first().locator('a.unfav')).toHaveCount(1);
	await expect.poll(() => php('wp_cache_flush(); return buddy_extras_reactions_get( (int) $args[0], (int) $args[1] );', [A.id, post])).toBe('like');
	if (!pro) {
		return; // Nothing waits without Posting Rules.
	}
	// What waits is not there for others.
	expect(await page.content()).not.toContain('From somebody new ' + tag);

	const fresh = await as(C);
	await fresh.goto(C.url + '/activity/just-me/');
	await expect(fresh.locator('#activity-' + waiting)).toContainText('Waiting for approval');
	await expect(fresh.locator('.buddy-extras-safety-notice').first()).toContainText('A moderator sent you a warning.');
});

test('a moderator opens every view of Moderation with every module on', { tag: '@phone' }, async ({ as }) => {
	test.skip(!pro, NO_PRO);
	const admin = await as(1);
	const base = '/wp-admin/options-general.php?page=buddy-extras-moderation';
	for (const [view, text] of [
		['', 'Every module on ' + tag],
		['&view=waiting', 'From somebody new ' + tag],
		['&view=members', 'E2E ' + C.login],
		['&view=members&member=' + C.id, 'No adverts, please.'],
		['&view=log', 'E2E ' + C.login],
	]) {
		const response = await admin.goto(base + view);
		expect(response.status(), view).toBe(200);
		await expect(admin.locator('#wpbody-content'), view || 'reports').toContainText(text);
	}
});

// In three parts, so that each stays well inside the time limit.
for (const part of [0, 1, 2]) {
	test(`every page of Settings > Buddy Extras with every module on, part ${part + 1} of 3`, async ({ as }) => {
		const admin = await as(1);
		await admin.goto('/wp-admin/options-general.php?page=buddy-extras');
		const tabs = await admin.locator('.buddy-extras-admin-nav a').evaluateAll((links) => links.map((a) => a.href));
		expect(tabs.length).toBeGreaterThan(pro ? 20 : 14);
		for (const href of tabs.filter((tab, i) => i % 3 === part)) {
			const response = await admin.goto(href);
			expect(response.status(), href).toBe(200);
			// The page's own content, not Features in its place: its entry is the current one.
			await expect(admin.locator('.buddy-extras-admin-nav a[aria-current]'), href).toHaveJSProperty('href', href);
			await expect(admin.locator('.buddy-extras-admin-content').getByRole('heading').first(), href).toBeVisible();
		}
	});
}
