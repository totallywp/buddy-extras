// Activity Announcements (includes/activity-types/): the administrator
// switches off "became friends" on the settings tab; two members become
// friends and no entry appears; an older friendship entry is hidden (not
// deleted) and the "Show:" filter loses Friendships; switched on again, the
// old entry is back and a new friendship shows. Protected types cannot be
// switched off. With the module off nothing changes. Runs with whichever
// template pack and theme the site uses.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, getOption, php, setExtrasModules } from '../lib/wp.js';
import { restoreState } from '../lib/state.js';

const URL = '/wp-admin/options-general.php?page=buddy-extras&tab=activity-types';
const ADMIN = 1;
let A;
let B;
let C;
let D;
let before;
let saved;

const befriend = (a, b) => php('friends_add_friend( (int) $args[0], (int) $args[1], true ); return true;', [a.id, b.id]);
const friendshipEntries = (user) => php(
	'global $wpdb; return array_map( "intval", $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE type = %s AND ( user_id = %d OR secondary_item_id = %d OR item_id = %d )", buddypress()->activity->table_name, "friendship_created", (int) $args, (int) $args, (int) $args ) ) );',
	user.id
);
const row = (page, type) => page.locator('tr[data-type="' + type + '"] input[type="checkbox"]');

test.beforeAll(() => {
	[A, B, C, D] = createMembers(4, 'e2eatype');
	saved = getOption('buddy_extras_activity_types_off');
	php('delete_option( "buddy_extras_activity_types_off" ); return true;');
	setExtrasModules({ activity_types: true });
	// A friendship recorded before anything is switched off.
	befriend(A, D);
	before = friendshipEntries(A);
});

test.afterAll(() => {
	php('if ( null === $args ) { delete_option( "buddy_extras_activity_types_off" ); } else { update_option( "buddy_extras_activity_types_off", $args ); } return true;', saved);
	restoreState();
	deleteUsers([A && A.id, B && B.id, C && C.id, D && D.id]);
});

test('switching off "became friends": a new friendship is not announced, older ones hide; on again, they show', { tag: '@phone' }, async ({ as }) => {
	expect(before.length).toBeGreaterThan(0);
	const admin = await as(ADMIN);
	await admin.goto(URL);
	await expect(row(admin, 'activity_update')).toBeDisabled();
	await expect(row(admin, 'activity_update')).toBeChecked();
	await expect(admin.locator('tr[data-type="activity_update"]')).toContainText('Always published');
	await expect(row(admin, 'friendship_created')).toBeChecked();
	await row(admin, 'friendship_created').uncheck();
	// BuddyPress also registers the older friendship_accepted; the "Show:"
	// option covers both, so both go off for "became friends".
	if (await row(admin, 'friendship_accepted').count()) {
		await row(admin, 'friendship_accepted').uncheck();
	}
	await admin.locator('.buddy-extras-activity-types-admin [type="submit"]').click();
	await expect(admin.locator('.notice-success')).toContainText('Activity announcements saved.');
	await expect(row(admin, 'friendship_created')).not.toBeChecked();
	expect(php('return buddy_extras_activity_types_off();')).toContain('friendship_created');

	befriend(A, B);
	expect(friendshipEntries(B)).toEqual([]);

	const page = await as(A);
	await page.goto(A.url + '/activity/');
	await expect(page.locator('#buddypress')).toHaveCount(1);
	for (const id of before) {
		await expect(page.locator('#activity-' + id)).toHaveCount(0);
	}
	await page.goto('/activity/');
	await expect(page.locator('#activity-stream li.friendship_created')).toHaveCount(0);
	const filter = page.locator('#activity-filter-by');
	await expect(filter.locator('option[value="friendship_accepted,friendship_created"], option[value="friendship_created"]')).toHaveCount(0);
	// Kept, not deleted.
	expect(friendshipEntries(A)).toEqual(before);

	await admin.goto(URL);
	await row(admin, 'friendship_created').check();
	if (await row(admin, 'friendship_accepted').count()) {
		await row(admin, 'friendship_accepted').check();
	}
	await admin.locator('.buddy-extras-activity-types-admin [type="submit"]').click();
	await expect(row(admin, 'friendship_created')).toBeChecked();

	befriend(A, C);
	const made = friendshipEntries(C);
	expect(made.length).toBeGreaterThan(0);
	await page.goto(A.url + '/activity/');
	await expect(page.locator('#activity-' + made[0])).toHaveCount(1);
	await expect(page.locator('#activity-' + before[0])).toHaveCount(1);
});

test('a crafted request cannot switch a protected type off', async ({ as }) => {
	const admin = await as(ADMIN);
	await admin.goto(URL);
	// Add a checkbox for activity_update the form never offers, unticked: a
	// missing type means "off", so post the form without it and with an
	// extra unknown value.
	await admin.evaluate(() => {
		const form = document.querySelector('.buddy-extras-activity-types-admin');
		const extra = document.createElement('input');
		extra.type = 'hidden';
		extra.name = 'buddy_extras_activity_types[]';
		extra.value = 'not_a_type';
		form.appendChild(extra);
	});
	await admin.locator('.buddy-extras-activity-types-admin [type="submit"]').click();
	await expect(admin.locator('.notice-success')).toHaveCount(1);
	const off = php('return array( buddy_extras_activity_types_off(), get_option( "buddy_extras_activity_types_off" ) );');
	expect(off[0]).not.toContain('activity_update');
	expect(off[1]).not.toContain('activity_update');
	expect(off[1]).not.toContain('activity_comment');
	// An update still posts.
	const id = php('return bp_activity_post_update( array( "user_id" => (int) $args, "content" => "Still here" ) );', A.id);
	expect(id).toBeGreaterThan(0);
});

test('module off: a switched-off type is recorded and shown as before', async ({ as }) => {
	php('update_option( "buddy_extras_activity_types_off", array( "friendship_created" ) ); return true;');
	setExtrasModules({ activity_types: false });
	befriend(B, C);
	const made = friendshipEntries(B);
	expect(made.length).toBeGreaterThan(0);
	const page = await as(B);
	await page.goto(B.url + '/activity/');
	await expect(page.locator('#activity-' + made[0])).toHaveCount(1);
	// Its page opens Features while it is off; on again, the choice is still there.
	const admin = await as(ADMIN);
	await admin.goto(URL);
	await expect(admin.locator('.buddy-extras-activity-types')).toHaveCount(0);
	await expect(admin.locator('.buddy-extras-admin-feature.is-asked #buddy-extras-activity_types')).not.toBeChecked();
	setExtrasModules({ activity_types: true });
	await admin.goto(URL);
	await expect(admin.locator('.buddy-extras-activity-types')).toHaveCount(1);
	expect(php('return get_option( "buddy_extras_activity_types_off" );')).toEqual(['friendship_created']);
});
