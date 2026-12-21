// The notifications service (docs/foundation.md, "4. Notifications") in the
// browser, with a theme that does not integrate the plugin (OTHER_THEME,
// default twentytwentyfour) and whichever template pack the site uses.
//
// A test-only event, e2e_thing ("X did an e2e thing", grouped, about an
// activity, with an email), is registered by a must-use plugin this spec
// writes next to the test bridge and removes afterwards. Its email goes to
// a delivery class that only counts (option bx_e2e_notification_mails), so
// nothing is ever sent.
//
// - A notification sent to a member shows on their Notifications screen and
//   in the Toolbar (count and text) with its link; sent by a second member
//   it is grouped in the Toolbar ("B and A"); following the link marks it
//   read; deleting it removes it.
// - The event is listed on Settings > Email; saving "No" stops its email.
// The photo tag through the service is tested by the plugin that runs Photos.

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, createMembers, deleteUsers, php } from '../lib/wp.js';
import { postUpdate } from '../lib/data.js';
import { activateTheme, restoreState } from '../lib/state.js';

const THEME = process.env.OTHER_THEME || 'twentytwentyfour';
const MU_PLUGIN = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-notification-event.php');
const MAILS = 'bx_e2e_notification_mails';

const EVENT_PLUGIN = `<?php
/**
 * Test-only notification event of tests/e2e/specs/core-notifications.spec.js.
 * Written and removed by that spec; never shipped.
 */
defined( 'ABSPATH' ) || exit;

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'buddy_extras_register_notification' ) ) {
			return;
		}
		buddy_extras_register_notification(
			'e2e_thing',
			array(
				'label'        => static function () {
					return 'A member does an e2e thing';
				},
				'format'       => static function ( $n ) {
					return array(
						'text' => buddy_extras_notification_actors_text( $n['actors'], $n['total'] ) . ' did an e2e thing',
						'link' => function_exists( 'bp_activity_get_permalink' ) ? bp_activity_get_permalink( (int) $n['item_id'] ) : '',
					);
				},
				'group'        => true,
				'item_type'    => 'activity',
				'email'        => 'buddy-extras-e2e-thing',
				'email_schema' => static function () {
					return array(
						'post_title'   => '{{actor.name}} did an e2e thing',
						'post_content' => '{{actor.name}} did an e2e thing.',
						'post_excerpt' => '{{actor.name}} did an e2e thing.',
						'description'  => 'Buddy Extras end-to-end test email.',
					);
				},
			)
		);
	}
);

// The test email: counted, never sent. bp_send_email() fires bp_send_email
// with the type, then asks whether to use wp_mail(); pre_wp_mail stops it.
add_action(
	'bp_send_email',
	static function ( $email, $type ) {
		$GLOBALS['bx_e2e_counting_mail'] = 'buddy-extras-e2e-thing' === $type;
	},
	10,
	2
);
add_filter(
	'bp_email_use_wp_mail',
	static function ( $use ) {
		return ! empty( $GLOBALS['bx_e2e_counting_mail'] ) ? true : $use;
	}
);
add_filter(
	'pre_wp_mail',
	static function ( $short ) {
		if ( empty( $GLOBALS['bx_e2e_counting_mail'] ) ) {
			return $short;
		}
		$GLOBALS['bx_e2e_counting_mail'] = false;
		update_option( '${MAILS}', (int) get_option( '${MAILS}', 0 ) + 1 );
		return true;
	}
);
`;

let R; // Recipient.
let A; // Actors.
let B;
const posts = [];

test.beforeAll(() => {
	test.skip(!php('return wp_get_theme( $args )->exists();', THEME), THEME + ' is not installed');
	test.skip(!php('return bp_is_active( "notifications" ) && bp_is_active( "activity" ) && bp_is_active( "settings" );'), 'needs the Notifications, Activity and Settings components');
	fs.writeFileSync(MU_PLUGIN, EVENT_PLUGIN);
	[R, A, B] = createMembers(3, 'e2ent');
	activateTheme(THEME);
	php('delete_option( $args ); return true;', MAILS);
});

test.afterAll(() => {
	restoreState();
	php(
		`foreach ( $args[0] as $id ) { bp_activity_delete( array( 'id' => (int) $id ) ); }
		if ( function_exists( 'bp_get_email_post_type' ) ) {
			$term = get_term_by( 'slug', 'buddy-extras-e2e-thing', bp_get_email_tax_type() );
			if ( $term ) {
				foreach ( get_objects_in_term( $term->term_id, bp_get_email_tax_type() ) as $p ) { wp_delete_post( (int) $p, true ); }
				wp_delete_term( $term->term_id, bp_get_email_tax_type() );
			}
		}
		delete_option( $args[1] );
		return true;`,
		[posts, MAILS]
	);
	deleteUsers([R && R.id, A && A.id, B && B.id]);
	fs.rmSync(MU_PLUGIN, { force: true });
});

const name = (member) => 'E2E ' + member.login;

/** Sends the test event; returns whether it was delivered. */
const notify = (recipient, actor, item) =>
	php('return buddy_extras_notify( "e2e_thing", (int) $args[0], array( "actor_id" => (int) $args[1], "item_id" => (int) $args[2] ) );', [recipient.id, actor.id, item]);

/** The member's notifications of the test event, read and unread: [{ item, actor, unread }]. */
const rows = (member) =>
	php(
		`$found = BP_Notifications_Notification::get( array( 'user_id' => (int) $args, 'component_name' => 'buddy_extras', 'component_action' => 'e2e_thing', 'is_new' => 'both' ) );
		return array_map( function ( $n ) { return array( 'item' => (int) $n->item_id, 'actor' => (int) $n->secondary_item_id, 'unread' => (bool) $n->is_new ); }, $found );`,
		member.id
	);

const seedPost = (text) => {
	const id = postUpdate(R.id, text);
	posts.push(id);
	return { id, url: php('return bp_activity_get_permalink( (int) $args );', id) };
};

test('notifications: shown on the screen and in the Toolbar, grouped, read on the link, gone when deleted', async ({ as }) => {
	expect(php('return (bool) buddy_extras_get_notification_event( "e2e_thing" );')).toBe(true);
	const post = seedPost('Notified post');
	expect(notify(R, A, post.id)).toBe(true);

	const page = await as(R);
	await page.goto(R.url + '/notifications/');
	const link = page.locator('#buddypress, .buddypress-wrap').first().getByRole('link', { name: name(A) + ' did an e2e thing' });
	await expect(link).toBeVisible();
	await expect(link).toHaveAttribute('href', post.url);

	// The Toolbar: one entry, with its link.
	const bar = page.locator('#wp-admin-bar-bp-notifications');
	await expect(bar.locator('#ab-pending-notifications')).toHaveText('1');
	await expect(bar.locator('.ab-submenu a', { hasText: 'did an e2e thing' })).toHaveText(name(A) + ' did an e2e thing');
	await expect(bar.locator('.ab-submenu a', { hasText: 'did an e2e thing' })).toHaveAttribute('href', post.url);

	// A second member: still one Toolbar entry, "B and A", newest first.
	php(
		`global $wpdb; $wpdb->query( $wpdb->prepare( "UPDATE %i SET date_notified = %s WHERE user_id = %d AND component_action = 'e2e_thing'", buddypress()->notifications->table_name, gmdate( 'Y-m-d H:i:s', time() - 60 ), (int) $args ) );
		wp_cache_delete( (int) $args, 'bp_notifications_grouped_notifications' ); return true;`,
		R.id
	);
	expect(notify(R, B, post.id)).toBe(true);
	await page.reload();
	await expect(bar.locator('#ab-pending-notifications')).toHaveText('1');
	await expect(bar.locator('.ab-submenu a', { hasText: 'did an e2e thing' })).toHaveText(name(B) + ' and ' + name(A) + ' did an e2e thing');
	// The Notifications screen lists each one.
	const screen = page.locator('#buddypress, .buddypress-wrap').first();
	await expect(screen.getByRole('link', { name: name(B) + ' did an e2e thing' })).toBeVisible();
	await expect(screen.getByRole('link', { name: name(A) + ' did an e2e thing' })).toBeVisible();

	// Following the link marks both read (same post).
	await screen.getByRole('link', { name: name(A) + ' did an e2e thing' }).click();
	await expect(page).toHaveURL(new RegExp('/(p|activity)/' + post.id + '/?$'));
	expect(rows(R).map((r) => r.unread)).toEqual([false, false]);
	await page.goto(R.url + '/notifications/');
	await expect(page.locator('#wp-admin-bar-bp-notifications .ab-submenu a', { hasText: 'did an e2e thing' })).toHaveCount(0);

	// Deleted: gone from the Read list too.
	await page.goto(R.url + '/notifications/read/');
	await expect(page.getByRole('link', { name: name(A) + ' did an e2e thing' })).toBeVisible();
	php('return buddy_extras_notification_delete( "e2e_thing", array( "item_id" => (int) $args ) );', post.id);
	expect(rows(R)).toEqual([]);
	await page.reload();
	await expect(page.getByRole('link', { name: /did an e2e thing/ })).toHaveCount(0);
});

test('notifications: the event on Settings > Email; "No" stops its email', async ({ as }) => {
	const post = seedPost('Preference post');
	const page = await as(R);
	await page.goto(R.url + '/settings/notifications/');
	const table = page.locator('#buddy-extras-other-notification-settings');
	await expect(table).toBeVisible();
	await expect(table.locator('th.title')).toHaveText('Other notifications');
	const row = table.getByRole('row', { name: /A member does an e2e thing/ });
	await expect(row).toBeVisible();
	const yes = row.getByRole('radio', { name: 'Yes, send email' });
	const no = row.getByRole('radio', { name: 'No, do not send email' });
	await expect(yes).toBeChecked();

	// The email is sent while the preference is Yes.
	const mails = () => php('return (int) get_option( $args, 0 );', MAILS);
	const before = mails();
	expect(notify(R, A, post.id)).toBe(true);
	expect(mails()).toBe(before + 1);

	await no.check();
	await page.locator('#settings-form, form.standard-form').first().locator('input[type="submit"]').click();
	await expect(page.locator('#message, .bp-feedback').first()).toBeVisible();
	await expect(table.getByRole('row', { name: /A member does an e2e thing/ }).getByRole('radio', { name: 'No, do not send email' })).toBeChecked();
	expect(php('return get_user_meta( (int) $args, "buddy_extras_notify_e2e_thing_email", true );', R.id)).toBe('no');

	// Still on the web, no email.
	php('return buddy_extras_notification_delete( "e2e_thing", array( "user_id" => (int) $args ) );', R.id);
	expect(notify(R, B, post.id)).toBe(true);
	expect(mails()).toBe(before + 1);
	expect(rows(R).map((r) => r.actor)).toEqual([B.id]);
});
