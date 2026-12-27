// Notification Preferences (docs/features/notifications.md; roadmap NTF-07,
// NTF-08) in the browser, with whichever theme and template pack the site
// uses (classic: Buddy Classic + Legacy; legacy and nouveau: a default
// theme), as different members. Uses the Following module's `follow` event,
// the one merged event with an email.
//
// - Alice opens Settings > Notifications, sees the events of the active
//   modules and BuddyPress's own, switches "A member starts following you"
//   off on this site and keeps its email, saves; Bob follows her: no
//   notification is stored, one email is sent. On a phone the table stacks
//   (no sideways scrolling).
// - Pausing both channels stops the notification and the email.
// - A locked event's switches are disabled, with the explanation.
// - Three members follow Erin: one line in the Toolbar and on the
//   Notifications screen, naming all three.
// - With the module off, Settings has no Notifications screen and Settings
//   > Email shows the service's own table again.
//
// Emails are counted by a must-use plugin this spec writes and removes
// (bp_send_email gives the type, pre_wp_mail stops the sending), so nothing
// is ever sent.

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, createMembers, deleteUsers, php } from '../lib/wp.js';

const MU_PLUGIN = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-notification-prefs-mail.php');
const MAILS = 'bx_e2e_np_mails';

const MAIL_PLUGIN = `<?php
/**
 * Counts the follow emails of tests/e2e/specs/feature-notification-prefs.spec.js
 * (never sends them). Written and removed by that spec; never shipped.
 */
defined( 'ABSPATH' ) || exit;

add_action(
	'bp_send_email',
	static function ( $email, $type ) {
		$GLOBALS['bx_e2e_np_counting'] = 'communitykit-follow' === $type;
	},
	10,
	2
);
add_filter(
	'bp_email_use_wp_mail',
	static function ( $use ) {
		return ! empty( $GLOBALS['bx_e2e_np_counting'] ) ? true : $use;
	}
);
add_filter(
	'pre_wp_mail',
	static function ( $short ) {
		if ( empty( $GLOBALS['bx_e2e_np_counting'] ) ) {
			return $short;
		}
		$GLOBALS['bx_e2e_np_counting'] = false;
		update_option( '${MAILS}', (int) get_option( '${MAILS}', 0 ) + 1 );
		return true;
	}
);
`;

let A; // Alice: sets her preferences.
let B; // Bob: follows her.
let C;
let D;
let E; // Erin: followed by three.
let settings;

const name = (member) => 'E2E ' + member.login;
const setSettings = (changes) =>
	php("$s = get_option( 'communitykit_settings', array() ); $s = is_array( $s ) ? $s : array(); update_option( 'communitykit_settings', array_merge( $s, $args ) ); return true;", changes);
const follow = (follower, followed) => php('return communitykit_following_follow( (int) $args[0], (int) $args[1] );', [follower.id, followed.id]);
const followRows = (member) =>
	php(
		"return count( BP_Notifications_Notification::get( array( 'user_id' => (int) $args, 'component_name' => 'communitykit', 'component_action' => 'follow', 'is_new' => 'both' ) ) );",
		member.id
	);
const mails = () => php('return (int) get_option( $args, 0 );', MAILS);
const screenUrl = (member) => member.url + '/settings/notification-preferences/';
const reset = () =>
	php(
		`foreach ( $args as $a ) {
			foreach ( $args as $b ) { if ( $a !== $b ) { communitykit_member_relation_remove( (int) $a, (int) $b, 'follow' ); } }
			BP_Notifications_Notification::delete( array( 'user_id' => (int) $a ) );
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s", (int) $a, 'buddy\\\\_extras\\\\_notify\\\\_%' ) );
			wp_cache_delete( (int) $a, 'user_meta' );
			wp_cache_delete( (int) $a, 'bp_notifications_grouped_notifications' );
		}
		return true;`,
		[A.id, B.id, C.id, D.id, E.id]
	);

test.beforeAll(() => {
	test.skip(!php('return function_exists( "bp_is_active" ) && bp_is_active( "notifications" ) && bp_is_active( "settings" ) && bp_is_active( "activity" );'), 'needs BuddyPress with Notifications, Settings and Activity');
	settings = php("return get_option( 'communitykit_settings', array() );");
	fs.writeFileSync(MU_PLUGIN, MAIL_PLUGIN);
	setSettings({ notifications: true, notifications_policy: '', following: true });
	test.skip(!php('return communitykit_is_module_active( "notifications" ) && communitykit_is_module_active( "following" );'), 'Notification Preferences and Following cannot be switched on here');
	[A, B, C, D, E] = createMembers(5, 'e2enp');
	php('delete_option( $args ); return true;', MAILS);
});

test.afterAll(() => {
	if (settings !== undefined) {
		php("update_option( 'communitykit_settings', $args ); return true;", settings);
	}
	if (A) {
		reset();
	}
	php('delete_option( $args ); return true;', MAILS);
	deleteUsers([A && A.id, B && B.id, C && C.id, D && D.id, E && E.id]);
	fs.rmSync(MU_PLUGIN, { force: true });
});

test.beforeEach(() => {
	setSettings({ notifications: true, notifications_policy: '', following: true });
	reset();
});

test('notification preferences: Alice switches follows off on the site, keeps the email; Bob\'s follow stores nothing and emails @phone', async ({ as }) => {
	const page = await as(A);
	await page.goto(A.url + '/settings/');
	const navLink = page.locator('a[href$="/settings/notification-preferences/"]').first();
	await expect(navLink).toHaveText(/Notifications/);
	await page.goto(screenUrl(A));

	// The events of the active modules, grouped, and BuddyPress's own.
	await expect(page.locator('#communitykit-np-following th.title')).toHaveText('Following');
	const row = page.locator('#communitykit-np-follow');
	await expect(row).toContainText('A member starts following you');
	await expect(page.locator('#communitykit-np-buddypress')).toContainText('A member mentions you');
	await expect(page.locator('#communitykit-np-moderation-report')).toHaveCount(0); // Moderators only.
	await expect(page.locator('body')).not.toContainText(/push/i);

	const web = row.getByRole('checkbox', { name: 'On this site' });
	const email = row.getByRole('checkbox', { name: 'Email' });
	await expect(web).toBeChecked();
	await expect(email).toBeChecked();

	// No sideways scrolling (phone: the channels stack).
	expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1)).toBe(true);

	await web.uncheck();
	await page.locator('#communitykit-np-submit').click();
	await expect(page).toHaveURL(/\/settings\/notification-preferences\/?$/);
	await expect(page.locator('#communitykit-np-follow').getByRole('checkbox', { name: 'On this site' })).not.toBeChecked();
	await expect(page.locator('#communitykit-np-follow').getByRole('checkbox', { name: 'Email' })).toBeChecked();
	expect(php('return get_user_meta( (int) $args, "communitykit_notify_follow_web", true );', A.id)).toBe('no');

	const before = mails();
	expect(follow(B, A)).toBe(true);
	expect(followRows(A)).toBe(0);
	expect(mails()).toBe(before + 1);
});

test('notification preferences: pausing both channels stops the notification and the email', async ({ as }) => {
	const page = await as(A);
	await page.goto(screenUrl(A));
	await page.getByRole('checkbox', { name: 'Pause notifications on this site' }).check();
	await page.getByRole('checkbox', { name: 'Pause notification emails' }).check();
	await page.locator('#communitykit-np-submit').click();
	await expect(page.getByRole('checkbox', { name: 'Pause notifications on this site' })).toBeChecked();
	await expect(page.getByRole('checkbox', { name: 'Pause notification emails' })).toBeChecked();

	const before = mails();
	follow(B, A);
	expect(followRows(A)).toBe(0);
	expect(mails()).toBe(before);

	// Resumed: both again.
	await page.getByRole('checkbox', { name: 'Pause notifications on this site' }).uncheck();
	await page.getByRole('checkbox', { name: 'Pause notification emails' }).uncheck();
	await page.locator('#communitykit-np-submit').click();
	await expect(page.getByRole('checkbox', { name: 'Pause notification emails' })).not.toBeChecked();
	follow(C, A);
	expect(followRows(A)).toBe(1);
	expect(mails()).toBe(before + 1);
});

test('notification preferences: a locked event cannot be changed, and says why @phone', async ({ as }) => {
	setSettings({ notifications_policy: JSON.stringify({ follow: { web: 1, email: 0, locked: 1 } }) });
	const page = await as(A);
	await page.goto(screenUrl(A));
	const row = page.locator('#communitykit-np-follow');
	await expect(row.getByRole('checkbox', { name: 'On this site' })).toBeDisabled();
	await expect(row.getByRole('checkbox', { name: 'On this site' })).toBeChecked();
	await expect(row.getByRole('checkbox', { name: 'Email' })).toBeDisabled();
	await expect(row.getByRole('checkbox', { name: 'Email' })).not.toBeChecked();
	await expect(row).toContainText('Set by the site: you cannot change this one.');

	// Saving the form leaves it as the site set it.
	await page.locator('#communitykit-np-submit').click();
	await expect(page.locator('#communitykit-np-follow').getByRole('checkbox', { name: 'On this site' })).toBeChecked();
	const before = mails();
	follow(B, A);
	expect(followRows(A)).toBe(1);
	expect(mails()).toBe(before);
});

test('notification preferences: three follows are one line in the Toolbar and on the Notifications screen', async ({ as }) => {
	follow(B, E);
	follow(C, E);
	follow(D, E);
	expect(followRows(E)).toBe(3);

	const grouped = new RegExp('^E2E e2enp[^,]*, E2E e2enp[^,]* and E2E e2enp[^,]* started following you$');
	const page = await as(E);
	await page.goto(E.url + '/notifications/');

	const screen = page.locator('#buddypress, .buddypress-wrap').first();
	const lines = screen.getByText(/started following you/);
	await expect(lines).toHaveCount(1);
	const text = ((await lines.first().textContent()) || '').trim();
	expect(text).toMatch(grouped);
	for (const member of [B, C, D]) {
		expect(text).toContain(name(member));
	}

	const bar = page.locator('#wp-admin-bar-bp-notifications');
	if ((await bar.count()) > 0) {
		await expect(bar.locator('.ab-submenu a', { hasText: 'started following you' })).toHaveCount(1);
		const barText = ((await bar.locator('.ab-submenu a', { hasText: 'started following you' }).textContent()) || '').trim();
		expect(barText).toMatch(grouped);
		// BuddyPress's badge counts the Toolbar's entries: one.
		await expect(bar.locator('#ab-pending-notifications')).toHaveText('1');
	}
});

test('notification preferences: with the module off, no screen and Settings > Email as before', async ({ as }) => {
	setSettings({ notifications: false });
	const page = await as(A);
	await page.goto(A.url + '/settings/');
	await expect(page.locator('a[href*="notification-preferences"]')).toHaveCount(0);
	await page.goto(A.url + '/settings/notifications/');
	await expect(page.locator('#communitykit-np-email-link')).toHaveCount(0);
	await expect(page.locator('#communitykit-following-notification-settings')).toBeVisible();
	await expect(page.locator('link[href*="assets/css/notifications.css"]')).toHaveCount(0);

	// On: the email table there gives way to a link to the new screen.
	setSettings({ notifications: true });
	await page.reload();
	await expect(page.locator('#communitykit-following-notification-settings')).toHaveCount(0);
	await expect(page.locator('#communitykit-np-email-link a')).toHaveAttribute('href', /\/settings\/notification-preferences\/$/);
});

test('notification preferences: the site owner sets a default and a lock on the settings tab', async ({ as }) => {
	const admin = await as(1);
	await admin.goto('/wp-admin/options-general.php?page=communitykit&tab=notifications');
	const web = admin.getByRole('checkbox', { name: 'On this site: A member starts following you' });
	const locked = admin.getByRole('checkbox', { name: 'Members may not change: A member starts following you' });
	await expect(web).toBeChecked();
	await expect(locked).not.toBeChecked();
	await web.uncheck();
	await locked.check();
	await admin.locator('#submit').click();
	await expect(admin.getByRole('checkbox', { name: 'On this site: A member starts following you' })).not.toBeChecked();
	await expect(admin.getByRole('checkbox', { name: 'Members may not change: A member starts following you' })).toBeChecked();
	expect(php('return communitykit_notification_prefs_row_policy( "follow" );')).toEqual({ web: false, email: true, locked: true });

	// Alice sees it unticked and locked; a follow stores nothing.
	const page = await as(A);
	await page.goto(screenUrl(A));
	const row = page.locator('#communitykit-np-follow');
	await expect(row.getByRole('checkbox', { name: 'On this site' })).not.toBeChecked();
	await expect(row.getByRole('checkbox', { name: 'On this site' })).toBeDisabled();
	follow(B, A);
	expect(followRows(A)).toBe(0);
});

test('notification preferences: the screen\'s lines, header bands and intro are drawn whole @phone', async ({ as }) => {
	const page = await as(A);
	await page.goto(screenUrl(A));
	await expect(page.locator('table.communitykit-np-table').first()).toBeVisible();
	const problems = await page.evaluate(() => {
		const out = [];
		const classic = /buddy-classic-style-/.test(document.body.className);
		const phone = window.innerWidth <= 600;
		// The intro's text does not touch its box's edge (Nouveau: flush left).
		const intro = document.querySelector('.communitykit-np-intro');
		const range = document.createRange();
		range.selectNodeContents(intro);
		const look = getComputedStyle(intro);
		const boxed = look.backgroundColor !== 'rgba(0, 0, 0, 0)' || parseFloat(look.borderLeftWidth) > 0 || look.boxShadow !== 'none';
		if (boxed && range.getBoundingClientRect().left - intro.getBoundingClientRect().left < 4) {
			out.push('intro text flush left');
		}
		for (const table of document.querySelectorAll('table.communitykit-np-table')) {
			// The header band runs the table's width (Buddy Classic on a phone: 80%).
			const title = table.querySelector('thead th.title');
			if (phone && Math.abs(title.getBoundingClientRect().width - table.getBoundingClientRect().width) > 1) {
				out.push(table.id + ': header band ' + Math.round(title.getBoundingClientRect().width) + ' of ' + Math.round(table.getBoundingClientRect().width));
			}
			for (const row of table.querySelectorAll('tbody tr')) {
				const cells = Array.from(row.children);
				const lines = cells.map((cell) => getComputedStyle(cell).borderBottomWidth + ' ' + getComputedStyle(cell).borderBottomStyle);
				// A row's line runs under every cell (Buddy Classic: under the label only).
				if (!phone && new Set(lines).size > 1) {
					out.push(row.id + ': lines ' + lines.join(' / '));
				}
				// On a phone the row's own top line is the only one (Buddy Classic doubled it).
				if (phone && classic && cells.some((cell) => parseFloat(getComputedStyle(cell).borderBottomWidth) || parseFloat(getComputedStyle(cell).borderTopWidth))) {
					out.push(row.id + ': cell lines on a phone');
				}
			}
		}
		return out;
	});
	expect(problems).toEqual([]);
});

test('notification preferences: the site owner\'s tables line their columns up', async ({ as }) => {
	setSettings({ moderation: true });
	try {
		const admin = await as(1);
		await admin.goto('/wp-admin/options-general.php?page=communitykit&tab=notifications');
		const lefts = await admin.locator('table.communitykit-notifications-policy').evaluateAll((tables) =>
			tables.map((table) => Array.from(table.querySelectorAll('thead th')).map((th) => Math.round(th.getBoundingClientRect().left)))
		);
		expect(lefts.length).toBeGreaterThan(1);
		for (const columns of lefts) {
			expect(columns).toEqual(lefts[0]);
		}
		// Every column header on one line, also in an 850 px window ("Members
		// may not change this" wrapped there; the header is "Locked" now).
		await admin.setViewportSize({ width: 850, height: 900 });
		const lines = await admin.locator('table.communitykit-notifications-policy').first().evaluate((table) =>
			Array.from(table.querySelectorAll('thead th')).map((th) => {
				const tops = new Set();
				// What shows: not the screen-reader text.
				th.childNodes.forEach((node) => {
					if (node.nodeType === 1 && node.classList.contains('screen-reader-text')) {
						return;
					}
					const range = document.createRange();
					range.selectNodeContents(node);
					Array.from(range.getClientRects()).filter((r) => r.width > 1).forEach((r) => tops.add(Math.round(r.top)));
				});
				return [th.textContent.trim(), tops.size];
			})
		);
		for (const [text, count] of lines) {
			expect(count, text).toBeLessThanOrEqual(1);
		}
		await expect(admin.locator('table.communitykit-notifications-policy thead th').last()).toHaveAttribute('title', 'Members may not change this');
	} finally {
		setSettings({ moderation: settings.moderation || false });
	}
});
