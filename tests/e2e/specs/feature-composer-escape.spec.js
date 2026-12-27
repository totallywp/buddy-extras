// Escape in the post form's tools with Buddy Classic (Legacy pack only).
//
// Buddy Classic's js/buddypress.js folds the post form and disables Post
// Update on any Escape keydown that reaches the document, and again 33 ms
// after any Escape keyup that does. The tools that close on Escape (the
// Emoji Picker, the Mentions list, the GIF panel) keep that Escape their own
// (communityKit.composer.ownEscape() in assets/js/composer.js): after Escape
// closes the tool, the text typed is still there, the form stays open and
// Post Update posts without first clicking into the text field.

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { makeFriends } from '../lib/data.js';
import { activateTheme, restoreState } from '../lib/state.js';
import { isNouveau } from '../lib/pack.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

const MU_PLUGIN = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-composer-escape.php');
// GIPHY's trending answer, from the site itself (nothing leaves the machine).
const STUB = `<?php
// Written by tests/e2e/specs/feature-composer-escape.spec.js; removed after its run.
add_filter( 'communitykit_gifs_media_hosts', function ( $hosts ) {
	$hosts[] = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return $hosts;
} );
add_filter( 'communitykit_gifs_media_schemes', function () {
	return array( 'https', 'http' );
} );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.giphy.com/' ) ) {
		return $pre;
	}
	$file = content_url( 'plugins/' . basename( COMMUNITYKIT_DIR ) . '/tests/e2e/fixtures/photo.jpg' );
	$data = array();
	foreach ( array( 'E1', 'E2' ) as $id ) {
		$data[] = array(
			'id'     => $id,
			'title'  => 'Cat ' . $id,
			'url'    => 'https://giphy.com/gifs/' . $id,
			'rating' => 'g',
			'images' => array(
				'fixed_width'       => array( 'url' => $file . '?g=' . $id, 'width' => '200', 'height' => '150' ),
				'fixed_width_still' => array( 'url' => $file . '?s=' . $id ),
				'fixed_width_small' => array( 'url' => $file . '?p=' . $id ),
			),
		);
	}
	return array( 'headers' => array( 'content-type' => 'application/json' ), 'body' => wp_json_encode( array( 'data' => $data ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
}, 1, 3 );
`;

const ON = {
	emoji: true,
	emoji_posts: true,
	mentions: true,
	mentions_pool: 'grouped',
	mentions_min_chars: 1,
	gifs: true,
	gifs_api_key: 'E2eTestKey',
	gifs_rating: 'g',
	gifs_rate_limit: 1000,
};

let A; // Writes.
let M; // A's friend, to be mentioned.
let theme;
const tag = uniq('esc');
const first = 'Escq' + tag.slice(-4);

test.beforeAll(() => {
	test.skip(isNouveau(), 'Buddy Classic works with the Legacy pack only');
	test.skip(!php('return wp_get_theme( "buddy-classic" )->exists();'), 'Buddy Classic is not installed');
	fs.writeFileSync(MU_PLUGIN, STUB);
	[A, M] = createMembers(2, 'e2eesc');
	php('wp_update_user( array( "ID" => (int) $args[0], "display_name" => $args[1] ) ); if ( function_exists( "xprofile_set_field_data" ) ) { xprofile_set_field_data( 1, (int) $args[0], $args[1] ); } return true;', [M.id, first + ' Friend']);
	makeFriends(A.id, M.id);
	setExtrasModules(ON);
	theme = php('return get_stylesheet();');
	if ('buddy-classic' !== theme) {
		activateTheme('buddy-classic');
	}
});

test.afterAll(() => {
	fs.rmSync(MU_PLUGIN, { force: true });
	// The site caches GIPHY's answers: the stub's must not reach the GIF
	// Picker's own spec, which expects its own trending GIFs.
	php(
		`global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%buddy\\\\_extras\\\\_gifs\\\\_%' OR option_name LIKE '\\\\_transient\\\\_timeout\\\\_%buddy\\\\_extras\\\\_gifs\\\\_%'" );
		return true;`
	);
	if (theme && 'buddy-classic' !== theme) {
		activateTheme(theme);
	}
	restoreState();
	if (A) {
		php(
			`global $wpdb; $t = buddypress()->activity->table_name;
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id = %d", $args[0] ) ) as $id ) { bp_activity_delete( array( 'id' => (int) $id ) ); }
			return true;`,
			[A.id]
		);
	}
	deleteUsers([A && A.id, M && M.id]);
});

const directory = () => php('return bp_get_activity_directory_permalink();');

/**
 * Opens the activity page with some text typed in the post form.
 */
async function startPost(page, text) {
	await page.goto(directory());
	const field = page.locator('#whats-new');
	await field.click();
	await field.fill(text);
	return field;
}

/**
 * After the tool closed: the text is there, the form stays open (Buddy
 * Classic's fold runs 33 ms after the keyup, its animation after that), and
 * Post Update posts it without a click in the text field first.
 */
async function postsAfterEscape(page, field, text) {
	await page.waitForTimeout(400);
	await expect(field).toHaveValue(text);
	await expect(page.locator('#aw-whats-new-submit')).toBeEnabled();
	expect(await field.evaluate((f) => f.offsetHeight), 'the post form did not fold').toBeGreaterThan(30);
	await page.locator('#aw-whats-new-submit').click();
	await expect(page.locator('#activity-stream li.activity-item', { hasText: text.trim() }).first()).toBeVisible();
}

test('Escape closes the emoji picker, and the post form stays usable', async ({ as }) => {
	const page = await as(A);
	const text = 'Emoji then Escape ' + tag;
	const field = await startPost(page, text);
	await page.locator('#whats-new-form').getByRole('button', { name: 'Add an emoji' }).click();
	const picker = page.getByRole('dialog', { name: 'Emoji' });
	await expect(picker.getByRole('searchbox', { name: 'Search emoji' })).toBeFocused();
	await page.keyboard.press('Escape');
	await expect(picker).toBeHidden();
	await expect(field).toBeFocused();
	await postsAfterEscape(page, field, text);
});

test('Escape closes the mentions list, and the post form stays usable', async ({ as }) => {
	const page = await as(A);
	const text = 'Mention then Escape ' + tag;
	const field = await startPost(page, text);
	await field.press('End');
	await field.pressSequentially(' @' + first.toLowerCase().slice(0, 5), { delay: 40 });
	const list = page.getByRole('listbox', { name: 'Members to mention' });
	await expect(list).toBeVisible();
	const typed = await field.inputValue();
	await page.keyboard.press('Escape');
	await expect(list).toBeHidden();
	await expect(field).toBeFocused();
	await postsAfterEscape(page, field, typed);
});

test('Escape closes the GIF panel, and the post form stays usable', async ({ as }) => {
	test.skip(!proRuns(), NO_PRO);
	const page = await as(A);
	const text = 'GIF then Escape ' + tag;
	const field = await startPost(page, text);
	await page.locator('[data-communitykit-tool="gif"]').click();
	const panel = page.getByRole('region', { name: 'Choose a GIF' });
	await expect(panel.getByRole('button', { name: 'Cat E1' })).toBeVisible();
	await panel.getByRole('button', { name: 'Cat E1' }).focus();
	await page.keyboard.press('Escape');
	await expect(panel).toBeHidden();
	await postsAfterEscape(page, field, text);
});
