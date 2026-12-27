// Link Previews (docs/features/link-previews.md; roadmap CMP-06, CMP-07) in
// the browser, with whichever theme and template pack the site uses.
//
// A must-use plugin written by this spec answers every request for the test
// domain bx-e2e-links.test (the page and its picture) and its DNS, and gives
// a YouTube URL a stub player, so nothing leaves the machine.
//
// - Alice pastes a link: the card appears under the text field while she
//   writes; she posts; the card is in the stream and on the single post.
// - She removes the preview before posting another: no card.
// - While the site fetches the page, the box shows with a loading line; it
//   goes when there is no card, and never shows for a link that plays.
// - Under a posted card, "Remove preview" (only for the author) removes it
//   without a reload.
// - A YouTube URL still becomes a player, in a responsive box, with no card.
// - With the module off, nothing of it is on the pages.

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, PHOTO, createMembers, deleteUsers, php, uniq } from '../lib/wp.js';
import { streamItems, openPostForm } from '../lib/pack.js';
import { NO_PRO, proRuns } from '../lib/pro.js';

const MU_PLUGIN = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-link-previews.php');
const STUB = `<?php
// Written by tests/e2e/specs/feature-link-previews.spec.js; removed after its run.
add_filter( 'communitykit_link_previews_resolve', function ( $addresses, $host ) {
	return preg_match( '/(^|\\.)bx-e2e-links\\.test$/', $host ) ? array( '93.184.216.34' ) : $addresses;
}, 10, 2 );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( ! preg_match( '/(^|\\.)bx-e2e-links\\.test$/', $host ) ) {
		return $pre;
	}
	$ok = array( 'code' => 200, 'message' => 'OK' );
	if ( 'img.bx-e2e-links.test' === $host ) {
		return array( 'headers' => array( 'content-type' => 'image/jpeg' ), 'body' => file_get_contents( ${JSON.stringify(PHOTO)} ), 'response' => $ok, 'cookies' => array(), 'filename' => null );
	}
	$slug = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	if ( 0 === strpos( $slug, 'missing' ) ) {
		return array( 'headers' => array( 'content-type' => 'text/html; charset=utf-8' ), 'body' => '', 'response' => array( 'code' => 404, 'message' => 'Not Found' ), 'cookies' => array(), 'filename' => null );
	}
	$html = '<!doctype html><html><head><title>Fallback</title>'
		. '<meta property="og:title" content="E2E card ' . esc_attr( $slug ) . '">'
		. '<meta property="og:description" content="A page about ' . esc_attr( $slug ) . '.">'
		. '<meta property="og:site_name" content="E2E Links">'
		. '<meta property="og:image" content="https://img.bx-e2e-links.test/' . esc_attr( $slug ) . '.jpg">'
		. '</head><body>Hello</body></html>';
	return array( 'headers' => array( 'content-type' => 'text/html; charset=utf-8' ), 'body' => $html, 'response' => $ok, 'cookies' => array(), 'filename' => null );
}, 1, 3 );
add_filter( 'pre_oembed_result', function ( $result, $url ) {
	return false !== strpos( $url, 'youtube.com/watch?v=bxe2e' ) ? '<iframe title="E2E player" width="500" height="281" src="about:blank"></iframe>' : $result;
}, 10, 2 );
`;

let A; // Alice: posts.
let B; // Bob: another member.
let settings;
let pictures; // The copied pictures that were there before this spec.

const setSettings = (changes) =>
	php("$s = get_option( 'communitykit_settings', array() ); $s = is_array( $s ) ? $s : array(); update_option( 'communitykit_settings', array_merge( $s, $args ) ); return true;", changes);
const activityByText = (text) =>
	php(
		`global $wpdb; $t = buddypress()->activity->table_name;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE content LIKE %s ORDER BY id DESC LIMIT 1", '%' . $wpdb->esc_like( $args[0] ) . '%' ) );`,
		[text]
	);
// The pictures copied for cards, as file names.
const copied = () => php('return array_map( "basename", (array) glob( communitykit_link_previews_file_path( COMMUNITYKIT_LINK_PREVIEW_DIR ) . "/*.*" ) );');
const permalink = (id) => php('return bp_activity_get_permalink( (int) $args[0] );', [id]);
const preview = (id) => php('$p = bp_activity_get_meta( (int) $args[0], "communitykit_link_preview", true ); return $p ? $p : null;', [id]);
const directory = () => php('return bp_get_activity_directory_permalink();');

async function compose(page, text) {
	await page.goto(directory());
	await openPostForm(page);
	await page.locator('#whats-new').fill(text);
}

const draftBox = (page) => page.locator('.communitykit-link-preview-compose .communitykit-link-preview');
const loadingBox = (page) => page.locator('.communitykit-link-preview-compose .communitykit-link-preview.is-loading');

// Holds the answers to the compose-time request until release() is called.
async function holdPreviews(page) {
	const held = { count: 0, release: () => {} };
	const gate = new Promise((resolve) => {
		held.release = resolve;
	});
	await page.route('**/admin-ajax.php', async (route) => {
		if (!/action=communitykit_link_preview(&|$)/.test(route.request().postData() || '')) {
			return route.fallback();
		}
		held.count++;
		await gate;
		// The page may have dropped the request meanwhile.
		return route.continue().catch(() => {});
	});
	return held;
}

async function submit(page) {
	await page.locator('#aw-whats-new-submit').click();
}

test.beforeAll(() => {
	test.skip(!php('return function_exists( "bp_is_active" ) && bp_is_active( "activity" );'), 'needs BuddyPress with Activity');
	fs.writeFileSync(MU_PLUGIN, STUB);
	settings = php("return get_option( 'communitykit_settings', array() );");
	setSettings({ link_previews: true, link_previews_images: 'local', link_previews_deny: '' });
	test.skip(!php('return communitykit_is_module_active( "link_previews" );'), 'Link Previews cannot be switched on here');
	pictures = copied();
	[A, B] = createMembers(2, 'e2elp');
});

test.afterAll(() => {
	if (settings !== undefined) {
		php("update_option( 'communitykit_settings', $args ); return true;", settings);
	}
	if (A) {
		php(
			`global $wpdb; $t = buddypress()->activity->table_name;
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE user_id IN (%d, %d)", $args[0], $args[1] ) ) as $id ) { bp_activity_delete( array( 'id' => (int) $id ) ); }
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%buddy\\\\_extras\\\\_lp\\\\_%' OR option_name LIKE '\\\\_transient\\\\_timeout\\\\_%buddy\\\\_extras\\\\_lp\\\\_%'" );
			return true;`,
			[A.id, B ? B.id : 0]
		);
	}
	// A picture is copied when a card shows while writing, so one whose card
	// was removed, or whose post was never sent, has no post to go with.
	if (pictures) {
		php('foreach ( $args as $file ) { communitykit_link_previews_maybe_delete_file( COMMUNITYKIT_LINK_PREVIEW_DIR . "/" . $file ); } return true;', copied().filter((file) => !pictures.includes(file)));
	}
	deleteUsers([A && A.id, B && B.id]);
	fs.rmSync(MU_PLUGIN, { force: true });
});

test('link previews: the card shows while writing, in the stream and on the single post @phone', async ({ as }) => {
	const slug = uniq('card');
	const text = 'Have a look https://bx-e2e-links.test/' + slug;
	const page = await as(A);
	await compose(page, text);

	const draft = page.locator('.communitykit-link-preview-compose .communitykit-link-preview');
	await expect(draft).toBeVisible();
	await expect(draft.locator('.communitykit-link-preview__title')).toHaveText('E2E card ' + slug);
	await expect(draft.getByRole('button', { name: 'Remove preview' })).toBeVisible();

	await submit(page);
	const entry = streamItems(page).filter({ hasText: slug }).first();
	await expect(entry).toBeVisible();
	const card = entry.locator('.communitykit-link-preview');
	await expect(card).toBeVisible();
	// One link, to the page; a picture copied to this site, decorative.
	await expect(card.locator('a.communitykit-link-preview__link')).toHaveAttribute('href', 'https://bx-e2e-links.test/' + slug);
	await expect(card.locator('img')).toHaveAttribute('alt', '');
	await expect(card.locator('img')).toHaveAttribute('src', /\/uploads\/communitykit\/link-previews\//);
	await expect(page.locator('.communitykit-link-preview-compose .communitykit-link-preview')).toHaveCount(0);

	const id = activityByText(slug);
	expect(preview(id)).toMatchObject({ url: 'https://bx-e2e-links.test/' + slug, title: 'E2E card ' + slug });

	// The single post, as another member: the card, without "Remove preview".
	const bob = await as(B);
	await bob.goto(permalink(id));
	const single = bob.locator('.communitykit-link-preview');
	await expect(single).toBeVisible();
	await expect(single.locator('.communitykit-link-preview__site')).toHaveText('E2E Links');
	await expect(single.locator('.communitykit-link-preview__remove')).toHaveCount(0);
});

test('link previews: the box shows with a loading line until the card is there @phone', async ({ as }) => {
	const slug = uniq('wait');
	const page = await as(A);
	const held = await holdPreviews(page);
	await compose(page, 'Coming up https://bx-e2e-links.test/' + slug);

	const box = loadingBox(page);
	await expect(box).toBeVisible();
	await expect(box).toContainText('Loading the link preview…');
	await expect(box.locator('.communitykit-link-preview__site')).toHaveText('bx-e2e-links.test');
	await expect(box.locator('.communitykit-link-preview__spinner')).toBeVisible();
	await expect(box.locator('.communitykit-link-preview__image')).toBeVisible();
	await expect(page.locator('.communitykit-link-preview-compose')).toHaveAttribute('aria-live', 'polite');
	const before = await box.boundingBox();

	// More text after the same link: the same box, and no second fetch.
	await page.locator('#whats-new').fill('Coming up https://bx-e2e-links.test/' + slug + ' and more');
	await page.waitForTimeout(1000);
	await expect(box).toBeVisible();
	expect(held.count).toBe(1);

	held.release();
	await expect(box).toHaveCount(0);
	await expect(draftBox(page).locator('.communitykit-link-preview__title')).toHaveText('E2E card ' + slug);
	// The card takes the box's place: the form hardly moves.
	const after = await draftBox(page).boundingBox();
	expect(Math.abs(after.height - before.height)).toBeLessThan(30);

	// The same link with other text: the card stays, no loading again.
	await page.evaluate(() => {
		window.bxLoads = 0;
		new MutationObserver(() => {
			window.bxLoads += document.querySelectorAll('.communitykit-link-preview.is-loading').length;
		}).observe(document.querySelector('.communitykit-link-preview-compose'), { childList: true, subtree: true });
	});
	await page.locator('#whats-new').fill('Edited https://bx-e2e-links.test/' + slug);
	await page.waitForTimeout(1200);
	await expect(draftBox(page)).toBeVisible();
	expect(await page.evaluate(() => window.bxLoads)).toBe(0);

	// Another link: the box loads again, then its card.
	const other = uniq('other');
	await page.locator('#whats-new').fill('Now https://bx-e2e-links.test/' + other);
	await expect(draftBox(page).locator('.communitykit-link-preview__title')).toHaveText('E2E card ' + other);
	expect(await page.evaluate(() => window.bxLoads)).toBeGreaterThan(0);
});

test('link previews: the loading box goes when there is no card to show, and stays away for a link that plays', async ({ as }) => {
	const page = await as(A);
	let held = await holdPreviews(page);
	await compose(page, 'Nothing there https://bx-e2e-links.test/' + uniq('missing'));
	await expect(loadingBox(page)).toBeVisible();
	held.release();
	await expect(draftBox(page)).toHaveCount(0);
	await expect(page.locator('.communitykit-link-preview-compose')).toBeHidden();

	// An answer that is none (a server error page).
	await page.unroute('**/admin-ajax.php');
	await page.route('**/admin-ajax.php', async (route) => {
		if (!/action=communitykit_link_preview(&|$)/.test(route.request().postData() || '')) {
			return route.fallback();
		}
		await new Promise((resolve) => setTimeout(resolve, 800));
		return route.fulfill({ status: 200, contentType: 'text/html', body: 'Something went wrong' });
	});
	await page.locator('#whats-new').fill('Broken https://bx-e2e-links.test/' + uniq('broken'));
	await expect(loadingBox(page)).toBeVisible();
	await expect(draftBox(page)).toHaveCount(0);

	// A video becomes a player: asked, but no box meanwhile.
	await page.unroute('**/admin-ajax.php');
	held = await holdPreviews(page);
	await page.locator('#whats-new').fill('https://www.youtube.com/watch?v=bxe2e' + Date.now());
	await expect.poll(() => held.count).toBe(1);
	await expect(draftBox(page)).toHaveCount(0);
	held.release();
});

test('link previews: removed while it loads, the post has no card; another link after that gets its own', async ({ as }) => {
	const page = await as(A);
	const held = await holdPreviews(page);
	const slug = uniq('early');
	await compose(page, 'Not this https://bx-e2e-links.test/' + slug);
	await loadingBox(page).getByRole('button', { name: 'Remove preview' }).click();
	await expect(draftBox(page)).toHaveCount(0);
	await expect(page.locator('#whats-new')).toBeFocused();
	held.release();
	// More text: the removed link stays without a box or a card.
	await page.locator('#whats-new').fill('Not this one https://bx-e2e-links.test/' + slug);
	await page.waitForTimeout(1500);
	await expect(draftBox(page)).toHaveCount(0);
	await submit(page);
	await expect(streamItems(page).filter({ hasText: slug }).first()).toBeVisible();
	expect(preview(activityByText(slug))).toBeNull();

	// Removed for one link, then another link instead: that one keeps its card.
	const second = uniq('second');
	await openPostForm(page);
	await page.locator('#whats-new').fill('First https://bx-e2e-links.test/' + uniq('first'));
	await draftBox(page).getByRole('button', { name: 'Remove preview' }).click();
	await page.locator('#whats-new').fill('Second https://bx-e2e-links.test/' + second);
	await expect(draftBox(page).locator('.communitykit-link-preview__title')).toHaveText('E2E card ' + second);
	await submit(page);
	await expect(streamItems(page).filter({ hasText: second }).first().locator('.communitykit-link-preview')).toBeVisible();
	expect(preview(activityByText(second))).toMatchObject({ title: 'E2E card ' + second });
});

test('link previews: removed while writing, the post has no card; a second post gets its own', async ({ as }) => {
	const slug = uniq('gone');
	const page = await as(A);
	await compose(page, 'No card please https://bx-e2e-links.test/' + slug);
	const draft = page.locator('.communitykit-link-preview-compose .communitykit-link-preview');
	await expect(draft).toBeVisible();
	await draft.getByRole('button', { name: 'Remove preview' }).click();
	await expect(draft).toHaveCount(0);
	await expect(page.locator('#whats-new')).toBeFocused();

	await submit(page);
	const entry = streamItems(page).filter({ hasText: slug }).first();
	await expect(entry).toBeVisible();
	await expect(entry.locator('.communitykit-link-preview')).toHaveCount(0);
	expect(preview(activityByText(slug))).toBeNull();

	// The next post starts afresh.
	const next = uniq('next');
	await openPostForm(page);
	await page.locator('#whats-new').fill('And https://bx-e2e-links.test/' + next);
	await expect(page.locator('.communitykit-link-preview-compose .communitykit-link-preview')).toBeVisible();
	await submit(page);
	await expect(streamItems(page).filter({ hasText: next }).first().locator('.communitykit-link-preview')).toBeVisible();
});

test('link previews: the author removes a posted card without a reload', async ({ as }) => {
	const slug = uniq('later');
	const id = php(
		`$id = bp_activity_add( array( 'user_id' => (int) $args[0], 'component' => 'activity', 'type' => 'activity_update', 'content' => $args[1], 'action' => '' ) );
		communitykit_link_previews_attach( (int) $id, $args[1] );
		return (int) $id;`,
		[A.id, 'Later https://bx-e2e-links.test/' + slug]
	);
	expect(preview(id)).not.toBeNull();
	const page = await as(A);
	await page.goto(permalink(id));
	await page.evaluate(() => {
		window.bxNoReload = true;
	});
	const card = page.locator('.communitykit-link-preview');
	await expect(card).toBeVisible();
	await card.getByRole('button', { name: 'Remove preview' }).click();
	await expect(page.locator('.communitykit-link-preview')).toHaveCount(0);
	expect(await page.evaluate(() => window.bxNoReload)).toBe(true);
	expect(preview(id)).toBeNull();
	await page.reload();
	await expect(page.locator('.communitykit-link-preview')).toHaveCount(0);
});

test('link previews: a YouTube link is still a player, in a responsive box, without a card @phone', async ({ as }) => {
	const tag = uniq('yt');
	const page = await as(A);
	await compose(page, tag + '\nhttps://www.youtube.com/watch?v=bxe2e' + Date.now());
	await page.waitForTimeout(1200);
	await expect(page.locator('.communitykit-link-preview-compose .communitykit-link-preview')).toHaveCount(0);
	await submit(page);
	const entry = streamItems(page).filter({ hasText: tag }).first();
	await expect(entry).toBeVisible();
	const id = activityByText(tag);
	await page.goto(permalink(id));
	const box = page.locator('.communitykit-embed').first();
	await expect(box).toBeVisible();
	await expect(box.locator('iframe')).toHaveAttribute('loading', 'lazy');
	await expect(page.locator('.communitykit-link-preview')).toHaveCount(0);
	// The player fills the column at the provider's ratio, also on a phone.
	const size = await box.evaluate((el) => {
		const r = el.getBoundingClientRect();
		const f = el.querySelector('iframe').getBoundingClientRect();
		return { w: r.width, h: r.height, fw: f.width, fh: f.height, vw: document.documentElement.clientWidth };
	});
	expect(size.w).toBeLessThanOrEqual(size.vw);
	expect(Math.abs(size.h - (size.w * 281) / 500)).toBeLessThan(2);
	expect(Math.abs(size.fw - size.w)).toBeLessThan(2);
	expect(preview(id)).toBeNull();
});

test('link previews: with the module off, nothing of it is on the pages', async ({ as }) => {
	const slug = uniq('off');
	const id = php(
		`$id = bp_activity_add( array( 'user_id' => (int) $args[0], 'component' => 'activity', 'type' => 'activity_update', 'content' => $args[1], 'action' => '' ) );
		communitykit_link_previews_attach( (int) $id, $args[1] );
		return (int) $id;`,
		[A.id, 'Off https://bx-e2e-links.test/' + slug]
	);
	setSettings({ link_previews: false });
	try {
		const page = await as(A);
		await page.goto(permalink(id));
		await expect(page.locator('#activity-stream, .activity-list').first()).toBeVisible();
		await expect(page.locator('.communitykit-link-preview')).toHaveCount(0);
		expect(await page.locator('link[href*="link-previews.css"], script[src*="link-previews.js"]').count()).toBe(0);

		await page.goto(directory());
		await openPostForm(page);
		await page.locator('#whats-new').fill('Off again https://bx-e2e-links.test/' + uniq('off2'));
		await page.waitForTimeout(1200);
		await expect(page.locator('.communitykit-link-preview-compose')).toHaveCount(0);
		await expect(page.locator('[data-communitykit-tool="link-preview"]')).toHaveCount(0);
	} finally {
		setSettings({ link_previews: true });
	}
});

// With the Rich Text Editor on: a link made with Cmd/Ctrl+K has its
// address only in the href, not in the visible text. The draft card comes
// from the text field's links(), and the server finds the same address in
// the stored form on save (slashed there: href=\"…\").
test.describe('with the Rich Text Editor on', () => {
	const MOD = process.platform === 'darwin' ? 'Meta' : 'Control';
	test.beforeAll(() => {
		test.skip(!proRuns(), NO_PRO);
		setSettings({ rich_text: true, rich_text_posts: true });
	});
	test.afterAll(() => {
		setSettings({ rich_text: false });
	});

	test('link previews: a link made with Cmd/Ctrl+K gets its card while writing and in the stream', async ({ as }) => {
		const slug = uniq('rtcard');
		const page = await as(A);
		await page.goto(directory());
		const surface = page.locator('#whats-new-form .communitykit-rt-surface');
		await expect(surface).toBeVisible();
		await surface.click();
		await page.keyboard.type('Read ' + slug + ' this page');
		for (let i = 0; i < 'page'.length; i++) {
			await page.keyboard.press('Shift+ArrowLeft');
		}
		await page.keyboard.press(MOD + '+k');
		const address = page.locator('.communitykit-rt-strip').getByRole('textbox', { name: 'Link address' });
		await expect(address).toBeFocused();
		await address.fill('https://bx-e2e-links.test/' + slug);
		await page.keyboard.press('Enter');
		await expect(page.locator('#whats-new')).toHaveValue('Read ' + slug + ' this <a href="https://bx-e2e-links.test/' + slug + '">page</a>');

		const draft = page.locator('.communitykit-link-preview-compose .communitykit-link-preview');
		await expect(draft).toBeVisible();
		await expect(draft.locator('.communitykit-link-preview__title')).toHaveText('E2E card ' + slug);
		// The card is under the text, not between the hidden textarea and the surface.
		const below = await page.evaluate(() => {
			const s = document.querySelector('#whats-new-form .communitykit-rt-surface').getBoundingClientRect();
			const c = document.querySelector('.communitykit-link-preview-compose').getBoundingClientRect();
			return c.top >= s.bottom - 1;
		});
		expect(below).toBe(true);

		await submit(page);
		const entry = streamItems(page).filter({ hasText: slug }).first();
		await expect(entry.locator('.activity-inner a', { hasText: 'page' })).toHaveAttribute('href', 'https://bx-e2e-links.test/' + slug);
		await expect(entry.locator('.communitykit-link-preview a.communitykit-link-preview__link')).toHaveAttribute('href', 'https://bx-e2e-links.test/' + slug);
		expect(preview(activityByText(slug))).toMatchObject({ url: 'https://bx-e2e-links.test/' + slug, title: 'E2E card ' + slug });
	});

	test('link previews: a typed address still gets its card; Remove preview gives the focus back to the text', async ({ as }) => {
		const slug = uniq('rttyped');
		const page = await as(A);
		await page.goto(directory());
		const surface = page.locator('#whats-new-form .communitykit-rt-surface');
		await surface.click();
		await page.keyboard.type('Typed https://bx-e2e-links.test/' + slug + ' ');
		const draft = page.locator('.communitykit-link-preview-compose .communitykit-link-preview');
		await expect(draft.locator('.communitykit-link-preview__title')).toHaveText('E2E card ' + slug);
		await draft.getByRole('button', { name: 'Remove preview' }).click();
		await expect(draft).toHaveCount(0);
		await expect(surface).toBeFocused();
		await submit(page);
		await expect(streamItems(page).filter({ hasText: slug }).first()).toBeVisible();
		expect(preview(activityByText(slug))).toBeNull();
	});
});
