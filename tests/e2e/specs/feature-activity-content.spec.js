// Formatted posts and replies (assets/css/activity-content.css): lists,
// quotes, code and struck text look as written, for a member and a visitor, in
// the stream and on the post's own page, whether or not CommunityKit Pro, whose
// editor makes them, is there; the style is loaded once, and only on pages with
// activity. Pages with Pro's editor on are looked at as well where it is active.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { restoreState } from '../lib/state.js';
import { proRuns } from '../lib/pro.js';

const tag = uniq('fmt');
const TEXT = `Formatted ${tag}\n<ul><li>one</li><li>two</li></ul>\n<ol><li>first</li><li>second</li></ol>\n<blockquote>quoted</blockquote>\n<strong>bold</strong> <em>slanted</em> <code>code()</code> <s>struck</s> <a href="https://example.com/">link</a>`;

let A;
let post;
let reply;

test.beforeAll(() => {
	[A] = createMembers(1, 'e2efmt');
	// What the editor stores for a member, through BuddyPress's own filters.
	[post, reply] = php(
		`wp_set_current_user( (int) $args[0] );
		$post = bp_activity_post_update( array( 'user_id' => (int) $args[0], 'content' => $args[1] ) );
		return array( $post, bp_activity_new_comment( array( 'user_id' => (int) $args[0], 'activity_id' => $post, 'content' => $args[1] ) ) );`,
		[A.id, TEXT]
	);
	expect(php('return array_map( function ( $id ) { return substr_count( ( new BP_Activity_Activity( $id ) )->content, "<li>" ); }, $args );', [post, reply])).toEqual([4, 4]);
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id]);
});

/** How the formatting in an entry's or a reply's text looks. */
const look = (text) =>
	text.evaluate((root) => {
		const get = (selector) => getComputedStyle(root.querySelector(selector));
		const list = (name) => {
			const li = get(name + ' li');
			return { marker: get(name).listStyleType, item: li.display, itemMarker: li.listStyleType, room: parseFloat(get(name).paddingInlineStart) > 15, border: parseFloat(li.borderTopWidth) + parseFloat(li.borderBottomWidth), padding: li.paddingTop, before: getComputedStyle(root.querySelector(name + ' li'), '::before').content };
		};
		const height = root.querySelector('ul').getBoundingClientRect().height / parseFloat(getComputedStyle(root.querySelector('ul li')).lineHeight || 20);
		return {
			ul: list('ul'),
			ol: list('ol'),
			tight: height < 3,
			quote: [get('blockquote').borderInlineStartWidth, get('blockquote').borderInlineStartStyle],
			// Buddy Classic sets one font for everything on a phone.
			code: get('code').fontFamily.includes('monospace') || (document.body.classList.contains('wp-theme-buddy-classic') && innerWidth < 720),
			struck: get('s').textDecorationLine,
			// Bolder than the text around it, which is light in some themes.
			bold: Number(get('strong').fontWeight) > Number(getComputedStyle(root).fontWeight),
			slanted: get('em').fontStyle,
		};
	});

const WANT = {
	ul: { marker: 'disc', item: 'list-item', itemMarker: 'disc', room: true, border: 0, padding: '0px', before: 'none' },
	ol: { marker: 'decimal', item: 'list-item', itemMarker: 'decimal', room: true, border: 0, padding: '0px', before: 'none' },
	tight: true,
	quote: ['3px', 'solid'],
	code: true,
	struck: 'line-through',
	bold: true,
	slanted: 'italic',
};

const style = (page) => page.locator('link[href*="activity-content.css"]');

/** The post and the reply in the stream and on the post's page. */
async function check(page) {
	for (const url of [php('return bp_get_activity_directory_permalink();'), php('return bp_activity_get_permalink( (int) $args );', post)]) {
		await page.goto(url);
		const entry = page.locator('#activity-' + post);
		await expect(entry).toBeVisible();
		await expect(style(page)).toHaveCount(1);
		expect(await look(entry.locator('.activity-inner').first()), 'post on ' + url).toEqual(WANT);
		expect(await look(page.locator('#acomment-' + reply + ' .acomment-content').first()), 'reply on ' + url).toEqual(WANT);
	}
}

test('formatted: a post and a reply look as written, for a member and a visitor @phone', async ({ as }) => {
	// Every module off, those of Pro too.
	await check(await as(A));
	await check(await as(null));
});

test('formatted: with the editor of Pro on, the same look and the style once', async ({ as }) => {
	test.skip(!proRuns(), 'CommunityKit Pro is not active on this site');
	setExtrasModules({ rich_text: true });
	try {
		const page = await as(A);
		await check(page);
		await expect(page.locator('link[href*="rich-text.css"]')).toHaveCount(1);
		await check(await as(null));
	} finally {
		setExtrasModules({ rich_text: false });
	}
});

test('formatted: the style stays away from pages without activity', async ({ as }) => {
	const page = await as(A);
	for (const url of [...php('return array( home_url( "/" ), bp_get_members_directory_permalink(), bp_get_groups_directory_url() );'), A.url + '/profile/', A.url + '/settings/']) {
		await page.goto(url);
		await expect(style(page), url).toHaveCount(0);
	}
});

test('formatted: a list of another plugin inside a post keeps its own look', async ({ as }) => {
	// As MediaKit prints a post's files: lists with classes, styled as
	// "#buddypress li.its-class".
	const page = await as(A);
	await page.goto(php('return bp_get_activity_directory_permalink();'));
	const text = page.locator('#activity-' + post + ' .activity-inner').first();
	await expect(text).toBeVisible();
	await page.addStyleTag({ content: '#buddypress ul.e2e-files { padding: 4px 10px; list-style: none; } #buddypress li.e2e-file { display: grid; }' });
	const got = await text.evaluate((root) => {
		root.insertAdjacentHTML('beforeend', '<div><ul class="e2e-files"><li class="e2e-file">a file</li></ul></div>');
		const list = getComputedStyle(root.querySelector('.e2e-files'));
		const row = getComputedStyle(root.querySelector('.e2e-file'));
		return { marker: list.listStyleType, start: list.paddingInlineStart, row: row.display };
	});
	expect(got).toEqual({ marker: 'none', start: '10px', row: 'grid' });
});
