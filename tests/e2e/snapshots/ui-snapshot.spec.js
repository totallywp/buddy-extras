// Before/after proof for the interface layer (docs/foundation/ui.md): saves,
// for the template pack and theme the site uses, the markup of every entry's
// and reply's buttons, of the reply forms and of the opened post form's
// toolbar on four pages, plus a screenshot of each page, as a member with
// posts, replies, a group and a friend.
//
// Not part of the suite (own config, see playwright.config.js here):
//
//   SNAP_PHASE=before SNAP_MODE=legacy npx playwright test -c tests/e2e/snapshots --update-snapshots=all
//   SNAP_PHASE=after  SNAP_MODE=legacy npx playwright test -c tests/e2e/snapshots
//
// "before" writes the reference files; "after" writes its own copies and
// compares markup (exact, after normalising nonces, upload ids and times)
// and screenshots (pixels, maxDiffPixelRatio 0.001) against "before". The
// seeded members (uisnapa, uisnapb) are kept between the two runs so ids
// match; SNAP_CLEANUP=1 removes them.

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect } from '../lib/fixtures.js';
import { php, setOptions, getOption } from '../lib/wp.js';

const PHASE = process.env.SNAP_PHASE || 'before';
const MODE = process.env.SNAP_MODE || 'unknown';
const ROOT = process.env.SNAP_DIR || path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../test-results/ui-snapshots');

let seed;
let settingsBackup;

test.beforeAll(() => {
	settingsBackup = getOption('communitykit_settings');
	const s = Object.assign({}, settingsBackup || {}, { edit_activity: true, edit_activity_timeout: 0 });
	setOptions({ communitykit_settings: s });
	seed = php(
		`$ids = array();
		foreach ( array( 'uisnapa' => 'Snap Alpha', 'uisnapb' => 'Snap Bravo' ) as $login => $name ) {
			$u = get_user_by( 'login', $login );
			$ids[ $login ] = $u ? (int) $u->ID : (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'password', 'user_email' => $login . '@example.invalid', 'display_name' => $name, 'role' => 'subscriber' ) );
			xprofile_set_field_data( 1, $ids[ $login ], $name );
		}
		list( $a, $b ) = array_values( $ids );
		if ( ! friends_check_friendship( $a, $b ) ) { friends_add_friend( $a, $b, true ); }
		$gid = groups_get_id( 'uisnap-group' );
		if ( ! $gid ) {
			$gid = groups_create_group( array( 'creator_id' => $a, 'name' => 'Snap Group', 'slug' => 'uisnap-group', 'status' => 'public', 'enable_forum' => 0 ) );
			groups_join_group( $gid, $b );
		}
		$stored = get_option( 'uisnap_seed' );
		if ( ! $stored || ! bp_activity_get_specific( array( 'activity_ids' => $stored['posts'] ) )['activities'] ) {
			$when = '2026-12-12 12:00:00';
			$p1 = bp_activity_post_update( array( 'user_id' => $a, 'content' => 'Snapshot text post' ) );
			$p2 = bp_activity_post_update( array( 'user_id' => $a, 'content' => 'Snapshot second post' ) );
			$p3 = bp_activity_post_update( array( 'user_id' => $b, 'content' => 'Snapshot friend post' ) );
			$p4 = groups_post_update( array( 'user_id' => $a, 'group_id' => $gid, 'content' => 'Snapshot group post' ) );
			$c1 = bp_activity_new_comment( array( 'activity_id' => $p1, 'parent_id' => $p1, 'content' => 'Snapshot own reply', 'user_id' => $a ) );
			$c2 = bp_activity_new_comment( array( 'activity_id' => $p3, 'parent_id' => $p3, 'content' => 'Snapshot reply to a friend', 'user_id' => $a ) );
			$c3 = bp_activity_new_comment( array( 'activity_id' => $p2, 'parent_id' => $p2, 'content' => 'Snapshot friend reply', 'user_id' => $b ) );
			$all = array( $p1, $p2, $p3, $p4, $c1, $c2, $c3 );
			foreach ( $all as $i => $id ) {
				$act = new BP_Activity_Activity( $id );
				$act->date_recorded = gmdate( 'Y-m-d H:i:s', strtotime( $when . ' UTC' ) + $i * 60 );
				$act->save();
			}
			$stored = array( 'posts' => array( $p1, $p2, $p3, $p4 ), 'replies' => array( $c1, $c2, $c3 ) );
			update_option( 'uisnap_seed', $stored, false );
		}
		// Dates shown without a mask (a member's or the group's "active …",
		// the group-join entry): far enough back to read the same all day.
		global $wpdb;
		$old = '2025-06-01 12:00:00';
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . buddypress()->activity->table_name . " SET date_recorded = %s WHERE user_id IN ( %d, %d ) AND type NOT IN ( 'activity_update', 'activity_comment' )", $old, $a, $b ) );
		bp_update_user_last_activity( $a, $old );
		bp_update_user_last_activity( $b, $old );
		groups_update_groupmeta( $gid, 'last_activity', $old );
		wp_cache_flush();
		return array(
			'a' => $a, 'b' => $b, 'posts' => $stored['posts'], 'replies' => $stored['replies'],
			'pages' => array(
				'activity' => bp_get_activity_directory_permalink(),
				'profile' => bp_members_get_user_url( $a ),
				'friend' => bp_members_get_user_url( $b ),
				'group' => bp_get_group_url( groups_get_group( $gid ) ),
			),
		);`
	);
});

test.afterAll(() => {
	setOptions({ communitykit_settings: settingsBackup });
	if (process.env.SNAP_CLEANUP) {
		php(
			`require_once ABSPATH . 'wp-admin/includes/user.php';
			$gid = groups_get_id( 'uisnap-group' ); if ( $gid ) { groups_delete_group( $gid ); }
			foreach ( array( 'uisnapa', 'uisnapb' ) as $l ) { $u = get_user_by( 'login', $l ); if ( $u ) {
				foreach ( get_posts( array( 'author' => $u->ID, 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $p ) { wp_delete_attachment( $p, true ); }
				wp_delete_user( $u->ID ); } }
			delete_option( 'uisnap_seed' ); return true;`
		);
	}
});

/** Markup without what changes between two loads. */
function normalise(html) {
	return html
		.replace(/(_wpnonce[\w-]*=|nonce[\w-]*=")[0-9a-f]{10}/gi, '$1NONCE')
		.replace(/value="[0-9a-f]{10}"/g, 'value="NONCE"')
		.replace(/\b(html5_|o_|mOxie_|moxie_|uid_|p)[0-9a-z]{16,}/g, '$1UID')
		.replace(/\d+ (?:years?|months?|weeks?|days?|hours?|minutes?|seconds?)(?:, \d+ (?:years?|months?|weeks?|days?|hours?|minutes?|seconds?))? ago/g, 'TIME ago')
		.replace(/(data-livestamp|datetime|title)="[^"]*\d{4}[^"]*"/g, '$1="DATE"')
		.replace(/\s+/g, ' ')
		.replace(/> </g, '>\n<');
}

for (const name of ['activity', 'profile', 'friend', 'group']) {
	test(`${name} page`, async ({ as }, testInfo) => {
		const width = testInfo.project.name;
		const page = await as(seed.a);
		await page.goto(seed.pages[name]);
		await page.waitForLoadState('networkidle');
		// Nouveau loads the stream after the page.
		await page.locator('#activity-stream li.activity-item, #activity-stream .bp-feedback').first().waitFor({ timeout: 15000 }).catch(() => {});
		const field = page.locator('#whats-new');
		if (await field.count()) {
			await field.first().click();
			await page.locator('#whats-new-options').first().waitFor({ state: 'attached', timeout: 10000 }).catch(() => {});
		}
		await page.waitForTimeout(800);
		await page.mouse.move(0, 0);

		const parts = await page.evaluate(({ posts, replies }) => {
			const out = [];
			const html = (label, el) => out.push('=== ' + label + '\n' + (el ? el.outerHTML : '(none)'));
			for (const sel of ['#whats-new-icons', '#whats-new-options', '.communitykit-photo-tools', '.communitykit-composer']) {
				document.querySelectorAll(sel).forEach((el, i) => html('form ' + sel + ' ' + i, el));
			}
			document.querySelectorAll('input[name="mediakit_bp_album_id"]').forEach((el) => html('album field', el));
			for (const id of posts) {
				const li = document.getElementById('activity-' + id);
				if (!li) {
					continue;
				}
				html('entry ' + id + ' meta', li.querySelector('.activity-meta'));
				html('entry ' + id + ' reply form', li.querySelector('.ac-form'));
			}
			for (const id of replies) {
				const li = document.getElementById('acomment-' + id);
				if (!li) {
					continue;
				}
				// bp-legacy: div.acomment-options; Nouveau: a div.activity-meta of the reply's own.
				html('reply ' + id + ' options', li.querySelector('.acomment-options') || li.querySelector('.activity-meta'));
			}
			return out;
		}, { posts: seed.posts, replies: seed.replies });

		const markup = normalise(parts.join('\n\n')) + '\n';
		const dir = path.join(ROOT, PHASE, MODE, width);
		fs.mkdirSync(dir, { recursive: true });
		fs.writeFileSync(path.join(dir, name + '.html'), markup);
		const mask = [page.locator('.time-since, .activity-time-since, .activity-header a time, .acomment-meta a, .acomment-meta time, .activity-header .time-since, .communitykit-edited')];
		const png = await page.screenshot({ fullPage: true, mask, animations: 'disabled', caret: 'hide' });
		fs.writeFileSync(path.join(dir, name + '.png'), png);

		expect.soft(markup).toMatchSnapshot([MODE, width, name + '.html']);
		expect.soft(png).toMatchSnapshot([MODE, width, name + '.png'], { maxDiffPixelRatio: 0.001 });
	});
}
