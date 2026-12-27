// Post Audience (includes/audience/, docs/features/audience.md) on real pages.
// There is no selector yet: limited posts are made through PHP, and looked for
// as a visitor, a stranger, a friend and the author, in the directory, on the
// profile, on the post's own page, by its short link, in its embed, in the
// oEmbed answer and in the feeds. Then the choice sent along with each posting
// form, a reply by somebody who may not see the post, and the settings tab.
// Runs with the active theme and template pack (Legacy, Nouveau, Buddy Classic).

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, getOption, php, setOptions, uniq } from '../lib/wp.js';
import { makeFriends, postUpdate } from '../lib/data.js';
import { isNouveau, streamItems } from '../lib/pack.js';
import { restoreState } from '../lib/state.js';

let A; // The author.
let F; // Their friend.
let S; // A stranger.
let settings;
const tag = uniq('aud');
const LEVELS = ['public', 'loggedin', 'friends', 'onlyme'];
const posts = {};

const text = (level) => `For ${level} ${tag}`;
const row = (id) => php('global $wpdb; return $wpdb->get_row( $wpdb->prepare( "SELECT privacy, hide_sitewide FROM {$wpdb->base_prefix}bp_activity WHERE id = %d", (int) $args ), ARRAY_A );', id);
const newest = (user) => php('global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM {$wpdb->base_prefix}bp_activity WHERE user_id = %d AND type = %s", (int) $args, "activity_update" ) );', user);

/** Who sees which posts. */
const viewers = () => [
	['a visitor', 0, ['public']],
	['a stranger', S, ['public', 'loggedin']],
	['a friend', F, ['public', 'loggedin', 'friends']],
	['the author', A, LEVELS],
];

test.beforeAll(() => {
	settings = getOption('communitykit_settings');
	setOptions({ communitykit_settings: { ...settings, audience: true, audience_default: 'public' } });
	[A, F, S] = createMembers(3, 'e2eaud');
	makeFriends(A.id, F.id);
	for (const level of LEVELS) {
		posts[level] = postUpdate(A.id, text(level));
		if (level !== 'public') {
			expect(php('return communitykit_change_activity_audience( (int) $args[0], $args[1], array( "force" => true ) );', [posts[level], level])).toBe(true);
		}
	}
});

test.afterAll(() => {
	deleteUsers([A, F, S].filter(Boolean).map((u) => u.id));
	setOptions({ communitykit_settings: settings });
	restoreState();
});

test('the directory and the profile show each visitor the posts meant for them', async ({ as }) => {
	for (const [who, user, sees] of viewers()) {
		const page = await as(user);
		for (const url of ['/activity/', A.url + '/activity/']) {
			await page.goto(url);
			await expect(streamItems(page).filter({ hasText: text('public') }).first(), `${who} on ${url}`).toBeVisible();
			for (const level of LEVELS) {
				await expect(streamItems(page).filter({ hasText: text(level) }), `${who} on ${url}: ${level}`).toHaveCount(sees.includes(level) ? 1 : 0);
			}
			// Nowhere else on the page either (latest update, widgets, headers).
			const html = await page.content();
			for (const level of LEVELS.filter((l) => !sees.includes(l))) {
				expect(html.includes(text(level)), `${who} on ${url}: ${level} anywhere`).toBe(false);
			}
		}
	}
});

// One test per viewer: together they are too many pages for one.
for (const index of [0, 1, 2, 3]) {
	test(`its own page, the short link, the embed, oEmbed and the feeds, as ${['a visitor', 'a stranger', 'a friend', 'the author'][index]}`, async ({ as }) => {
		const [who, user, sees] = viewers()[index];
		const page = await as(user);
		for (const level of LEVELS) {
			const own = `${A.url}/activity/${posts[level]}/`;
			const may = sees.includes(level);
			// In the browser: Nouveau loads the post after the page.
			for (const url of [own, `/activity/p/${posts[level]}/`]) {
				await page.goto(url);
				if (may) {
					await expect(page.getByText(text(level)).first(), `${who}, ${level}, ${url}`).toBeVisible();
				} else {
					await page.waitForLoadState('networkidle');
					expect((await page.content()).includes(text(level)), `${who}, ${level}, ${url}`).toBe(false);
				}
			}
			// BuddyPress's embeds: the address in its oEmbed answer. WordPress's
			// own form of it (…/embed/) is "not found" for every activity.
			const embed = await (await page.request.get(own + '?embed=true')).text();
			expect(embed.includes(text(level)), `${who}, ${level}, embed`).toBe(may);
			expect((await (await page.request.get(own + 'embed/')).text()).includes(text(level)) && !may, `${who}, ${level}, /embed/`).toBe(false);
			const oembed = await page.request.get('/wp-json/oembed/1.0/embed/activity?url=' + encodeURIComponent(own));
			// BuddyPress answers for the member of the cookie here, also without a REST nonce.
			expect(oembed.status(), `${who}, ${level}, oEmbed`).toBe(may ? 200 : 404);
		}
		for (const url of ['/activity/feed/', A.url + '/activity/feed/']) {
			const body = await (await page.request.get(url)).text();
			expect(body, `${who}, ${url}`).toContain('<rss');
			for (const level of LEVELS) {
				expect(body.includes(text(level)), `${who}, ${level}, ${url}`).toBe(sees.includes(level));
			}
		}
	});
}

test('where a link to a closed post leads', async ({ as }) => {
	// A visitor with a link to a limited post can log in and read it.
	const visitor = await as(0);
	await visitor.goto(`/activity/p/${posts.friends}/`);
	await expect(visitor).toHaveURL(/wp-login\.php|login/);
	// A member who may not see it is told so, and lands somewhere.
	const stranger = await as(S);
	await stranger.goto(`/activity/p/${posts.friends}/`);
	await expect(stranger.locator('body')).not.toContainText(text('friends'));
});

test('every posting form keeps the choice sent with it', async ({ as }) => {
	const page = await as(A);
	await page.goto('/activity/');
	const nonce = isNouveau()
		? await page.evaluate(() => window.BP_Nouveau.activity.params.post_nonce)
		: await page.locator('#_wpnonce_post_update').inputValue();

	// The post button (AJAX).
	const ajax = await page.request.post('/wp-admin/admin-ajax.php', {
		form: {
			action: 'post_update',
			_wpnonce_post_update: nonce,
			content: `By the button ${tag}`,
			object: isNouveau() ? 'user' : '',
			communitykit_audience: 'friends',
		},
	});
	expect(await ajax.text()).toContain(`By the button ${tag}`);
	expect(row(newest(A.id))).toMatchObject({ privacy: 'friends', hide_sitewide: '1' });

	// The form without JavaScript.
	await page.request.post('/activity/post/', {
		form: {
			_wpnonce_post_update: nonce,
			'whats-new': `Without JavaScript ${tag}`,
			'whats-new-post-in': '0',
			'aw-whats-new-submit': 'Post Update',
			communitykit_audience: 'onlyme',
		},
	});
	const plain = newest(A.id);
	expect(php('return ( new BP_Activity_Activity( (int) $args ) )->content;', plain)).toContain(`Without JavaScript ${tag}`);
	expect(row(plain)).toMatchObject({ privacy: 'onlyme', hide_sitewide: '1' });

	const stranger = await as(S);
	await stranger.goto('/activity/');
	await expect(streamItems(stranger).filter({ hasText: text('public') }).first()).toBeVisible();
	await expect(stranger.getByText(`By the button ${tag}`)).toHaveCount(0);
	await expect(stranger.getByText(`Without JavaScript ${tag}`)).toHaveCount(0);
});

test('nobody replies to a post they may not see', async ({ as }) => {
	for (const [user, level, works] of [[S, 'friends', false], [F, 'friends', true], [F, 'onlyme', false]]) {
		const page = await as(user);
		await page.goto('/activity/');
		await expect(streamItems(page).filter({ hasText: text('public') }).first()).toBeVisible();
		const nonce = await page.locator('[name^="_wpnonce_new_activity_comment"]').first().inputValue();
		await page.request.post('/wp-admin/admin-ajax.php', {
			form: {
				action: 'new_activity_comment',
				_wpnonce_new_activity_comment: nonce,
				comment_id: String(posts[level]),
				form_id: String(posts[level]),
				content: `Reply ${level} ${user.login}`,
			},
		});
		const made = php('global $wpdb; return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->base_prefix}bp_activity WHERE user_id = %d AND item_id = %d AND type = %s", (int) $args[0], (int) $args[1], "activity_comment" ) );', [user.id, posts[level]]);
		expect(made, `${level}, works: ${works}`).toBe(works ? 1 : 0);
	}
});

test('the settings tab; off with limited posts they stay closed', async ({ as }) => {
	const admin = await as(1);
	await admin.goto('/wp-admin/options-general.php?page=communitykit&tab=audience');
	const choice = admin.locator('#communitykit-audience-default');
	await expect(choice).toBeVisible();
	await expect(choice.locator('option')).toHaveCount(3);

	setOptions({ communitykit_settings: { ...settings, audience: false } });
	try {
		const visitor = await as(0);
		await visitor.goto('/activity/');
		await expect(streamItems(visitor).filter({ hasText: text('public') }).first()).toBeVisible();
		for (const level of ['loggedin', 'friends', 'onlyme']) {
			await expect(visitor.getByText(text(level))).toHaveCount(0);
		}
		const own = await visitor.request.get(`${A.url}/activity/${posts.friends}/`);
		expect((await own.text()).includes(text('friends'))).toBe(false);
	} finally {
		setOptions({ communitykit_settings: { ...settings, audience: true, audience_default: 'public' } });
	}
});
