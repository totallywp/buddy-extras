// Activity Feed (docs/features/feed.md; roadmap ACT-02, ACT-03, ACT-04) in
// the browser, with whichever theme and template pack the site uses
// (classic: Buddy Classic + Legacy; legacy and nouveau: a default theme).
//
// - My Feed shows the posts of a friend, a followed member and the
//   member's group, not a stranger's own post.
// - Scrolling loads the next pages without a click, stops after the limit
//   (the button stays), the live region announces, and the button still
//   works from the keyboard. With the member's preference off, nothing
//   loads on its own.
// - A new post by another member raises the "new posts" bar without moving
//   the page; pressing it shows the post.
// - With the module off, nothing of it is on the activity page.
//
// Reader (R) is friends with Friend (F), follows Followed (W) and is in a
// group; Stranger (S) is none of these. F has 45 posts (three pages).

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php } from '../lib/wp.js';
import { makeFriends } from '../lib/data.js';
import { isNouveau } from '../lib/pack.js';
import { proRuns } from '../lib/pro.js';

let R;
let F;
let W;
let S;
let groupId;
let settings;
const posts = [];

const ITEMS = 'ul.activity-list > li.activity-item';
const LOAD_MORE = 'ul.activity-list > li.load-more';
const setSettings = (changes) =>
	php("$s = get_option( 'communitykit_settings', array() ); $s = is_array( $s ) ? $s : array(); update_option( 'communitykit_settings', array_merge( $s, $args ) ); return true;", changes);
const post = (user, text, minutesAgo = 0, group = 0) =>
	php(
		`$args_in = array( 'user_id' => (int) $args[0], 'content' => $args[1], 'type' => 'activity_update', 'component' => $args[3] ? 'groups' : 'activity', 'item_id' => (int) $args[3], 'recorded_time' => gmdate( 'Y-m-d H:i:s', time() - (int) $args[2] * 60 ), 'hide_sitewide' => false );
		$id = (int) bp_activity_add( $args_in );
		return $id;`,
		[user.id, text, minutesAgo, group]
	);

async function openFeed(page) {
	await page.goto('/activity/?communitykit_scope=feed');
	await expect(page.locator(ITEMS).first()).toBeVisible();
}

// Scrolls the stream to its end the way a member's finger would, whatever
// scrolls: at phone width Buddy Classic's mobile layout fixes html and body
// (overflow: hidden) and scrolls #inner-wrap instead, so window.scrollTo
// alone moves nothing there. scrollIntoView scrolls every scrolling
// ancestor of the list's last entry (the Load More entry), window included.
async function scrollToEnd(page) {
	await page.evaluate(() => {
		const list = document.querySelector('#buddypress ul.activity-list, ul.activity-list');
		const last = list && list.lastElementChild;
		if (last) {
			last.scrollIntoView({ block: 'end' });
		}
		window.scrollTo(0, document.documentElement.scrollHeight);
	});
}

test.beforeAll(() => {
	test.skip(!php('return function_exists( "bp_is_active" ) && bp_is_active( "activity" ) && bp_is_active( "friends" ) && bp_is_active( "groups" );'), 'needs BuddyPress with Activity, Friends and Groups');
	settings = php("return get_option( 'communitykit_settings', array() );");
	setSettings({ feed: true, feed_infinite: true, feed_autoload_limit: 3, feed_refresh: true, feed_title_count: true, feed_personal: true, feed_default_tab: false, feed_top: false, following: true });
	test.skip(!php('return communitykit_is_module_active( "feed" );'), 'Activity Feed cannot be switched on here');
	[R, F, W, S] = createMembers(4, 'e2efeed');
	// Oldest first: activity ids grow with time on a real site, and
	// bp-legacy's Load More asks for ids below the first one shown.
	for (let i = 44; i >= 0; i--) {
		posts.push(post(F, 'Feed friend post ' + (i + 1), 60 + i));
	}
	makeFriends(R.id, F.id);
	php('return communitykit_following_follow( (int) $args[0], (int) $args[1] );', [R.id, W.id]);
	groupId = php(
		`$id = groups_create_group( array( 'creator_id' => (int) $args[1], 'name' => 'E2E feed group', 'slug' => 'e2e-feed-' . $args[1], 'status' => 'public' ) );
		groups_join_group( $id, (int) $args[0] );
		return (int) $id;`,
		[R.id, S.id]
	);
	posts.push(post(W, 'Feed followed post'));
	posts.push(post(S, 'Feed group post by stranger', 0, groupId));
	posts.push(post(S, 'Feed stranger own post'));
});

test.afterAll(() => {
	if (settings !== undefined) {
		php("update_option( 'communitykit_settings', $args ); return true;", settings);
	}
	php('foreach ( $args as $id ) { bp_activity_delete( array( "id" => (int) $id ) ); } return true;', posts);
	if (groupId) {
		php('return groups_delete_group( (int) $args[0] );', [groupId]);
	}
	deleteUsers([R && R.id, F && F.id, W && W.id, S && S.id]);
});

test.beforeEach(() => {
	setSettings({ feed: true, feed_infinite: true, feed_autoload_limit: 3, feed_refresh: true, feed_personal: true, feed_top: false });
	php('delete_user_meta( (int) $args[0], "communitykit_feed_autoload" ); return true;', [R.id]);
});

test('feed: My Feed shows a friend\'s, a followed member\'s and the group\'s posts, not a stranger\'s', async ({ as }) => {
	const page = await as(R);
	await openFeed(page);
	const tab = isNouveau() ? page.locator('[data-bp-scope="communitykit_feed"]') : page.locator('#activity-communitykit_feed');
	await expect(tab).toHaveClass(/selected/);
	const stream = page.locator('ul.activity-list');
	await expect(stream).toContainText('Feed followed post');
	await expect(stream).toContainText('Feed group post by stranger');
	await expect(stream).toContainText('Feed friend post 1');
	await expect(stream).not.toContainText('Feed stranger own post');
});

test('feed: scrolling loads pages on its own, stops after the limit, announces, and the button works by keyboard @phone', async ({ as }) => {
	setSettings({ feed_autoload_limit: 1 });
	const page = await as(R);
	await openFeed(page);
	const first = await page.locator(ITEMS).count();
	expect(first).toBe(20);

	await scrollToEnd(page);
	await expect(page.locator(ITEMS)).toHaveCount(40, { timeout: 15000 });
	await expect(page.locator('.communitykit-feed-live')).toContainText(/20 more posts loaded|Press Load More/);

	// The limit: nothing more on its own; the button is there.
	await scrollToEnd(page);
	await page.waitForTimeout(2000);
	await expect(page.locator(ITEMS)).toHaveCount(40);
	const more = page.locator(LOAD_MORE).filter({ visible: true }).last().locator('a');
	await expect(more).toBeVisible();

	// The keyboard: focus and Enter.
	await more.focus();
	await page.keyboard.press('Enter');
	// The last page: the friend's oldest post arrives.
	await expect(page.locator('ul.activity-list')).toContainText('Feed friend post 45', { timeout: 15000 });
	expect(await page.locator(ITEMS).count()).toBeGreaterThan(40);
});

test('feed: with the member\'s preference off nothing loads on its own', async ({ as }) => {
	php('update_user_meta( (int) $args[0], "communitykit_feed_autoload", "no" ); return true;', [R.id]);
	const page = await as(R);
	await openFeed(page);
	await scrollToEnd(page);
	await page.waitForTimeout(2500);
	await expect(page.locator(ITEMS)).toHaveCount(20);
	await expect(page.locator(LOAD_MORE).filter({ visible: true })).toHaveCount(1);
});

test('feed: the preference is on Settings > Email and saves', async ({ as }) => {
	const page = await as(R);
	await page.goto(R.url + '/settings/notifications/');
	const no = page.locator('#communitykit-feed-autoload-no');
	await expect(no).toBeAttached();
	await no.check({ force: true });
	await page.locator('#submit').click();
	await expect(page.locator('#communitykit-feed-autoload-no')).toBeChecked();
	expect(php('return get_user_meta( (int) $args[0], "communitykit_feed_autoload", true );', [R.id])).toBe('no');
});

test('feed: a new post raises the "new posts" bar without moving the page; pressing it shows the post @phone', async ({ as }) => {
	const page = await as(R);
	await openFeed(page);
	await expect(page.locator('.communitykit-feed-bar-wrap')).toBeAttached();
	await page.evaluate(() => window.scrollTo(0, 900));
	await page.waitForTimeout(300);
	// Where the entry being read is on the screen (the browser may change
	// scrollY to keep it there when something is added above: that is fine).
	const reading = () =>
		page.evaluate(() => {
			const items = Array.from(document.querySelectorAll('ul.activity-list > li.activity-item'));
			const el = items.find((li) => li.getBoundingClientRect().top > 0);
			return el ? el.id + '@' + Math.round(el.getBoundingClientRect().top) : '';
		});
	const before = await reading();

	posts.push(post(F, 'Feed brand new post', 0));
	await page.evaluate(() => window.wp.heartbeat.connectNow());
	const bar = page.locator('button.communitykit-feed-bar');
	await expect(bar).toBeVisible({ timeout: 20000 });
	await expect(bar).toHaveText('1 new post');
	expect(await reading()).toBe(before);
	await expect(page.locator('.communitykit-feed-live')).toContainText('1 new post');

	await bar.click();
	await expect(page.locator(ITEMS).first()).toContainText('Feed brand new post');
	await expect(bar).toBeHidden();
});

test('feed: at the top of the stream the "new posts" bar does not cover the first post', async ({ as }) => {
	// In Buddy Classic it once sat over the first post's name and time.
	const page = await as(R);
	await openFeed(page);
	await expect(page.locator('.communitykit-feed-bar-wrap')).toBeAttached();
	await expect(page.locator(ITEMS).first()).toBeVisible();
	posts.push(post(F, 'Feed post at the top', 0));
	await page.evaluate(() => window.wp.heartbeat.connectNow());
	const bar = page.locator('button.communitykit-feed-bar');
	await expect(bar).toBeVisible({ timeout: 20000 });
	await expect
		.poll(async () => {
			const b = await bar.boundingBox();
			const first = await page.locator(ITEMS).first().locator('.activity-header, .activity-avatar').first().boundingBox();
			return Math.round(first.y - (b.y + b.height));
		})
		.toBeGreaterThanOrEqual(0);
	await bar.click();
	await expect(page.locator(ITEMS).first()).toContainText('Feed post at the top');
});

test('feed: the activity page opens on My Feed when the site chooses so, until the member picks another tab', async ({ as }) => {
	setSettings({ feed_default_tab: true });
	const page = await as(R);
	await page.goto('/activity/');
	const stream = page.locator('ul.activity-list');
	const tab = (scope) => (isNouveau() ? page.locator('[data-bp-scope="' + scope + '"]') : page.locator('#activity-' + scope));
	await expect(tab('communitykit_feed')).toHaveClass(/selected/);
	await expect(stream).toContainText('Feed followed post');
	await expect(stream).not.toContainText('Feed stranger own post');

	await tab('all').locator('a').click();
	await expect(stream).toContainText('Feed stranger own post');
	await page.reload();
	await expect(tab('all')).toHaveClass(/selected/);
	await expect(page.locator(ITEMS).first()).toBeVisible();
});

test('feed: the Top tab puts the most replied post first', async ({ as }) => {
	setSettings({ feed_top: true });
	const target = posts[15]; // "Feed friend post 30": old and on page 2 of My Feed.
	const reply = php('return (int) bp_activity_new_comment( array( "activity_id" => (int) $args[0], "content" => "A reply", "user_id" => (int) $args[1] ) );', [target, R.id]);
	try {
		const page = await as(R);
		await page.goto('/activity/?communitykit_scope=top');
		const tab = isNouveau() ? page.locator('[data-bp-scope="communitykit_feed_top"]') : page.locator('#activity-communitykit_feed_top');
		await expect(tab).toHaveClass(/selected/);
		await expect(page.locator(ITEMS).first()).toContainText('Feed friend post 30');
	} finally {
		php('bp_activity_delete( array( "id" => (int) $args[0] ) ); return true;', [reply]);
	}
});

test('feed: a member\'s profile stream loads more on its own too', async ({ as }) => {
	const page = await as(R);
	await page.goto(F.url + '/activity/');
	await expect(page.locator(ITEMS).first()).toBeVisible();
	await expect(page.locator(ITEMS)).toHaveCount(20);
	await scrollToEnd(page);
	await expect(page.locator(ITEMS)).toHaveCount(40, { timeout: 15000 });
});

test('feed: with the module off the activity page has none of it', async ({ as }) => {
	setSettings({ feed: false });
	const page = await as(R);
	await page.goto('/activity/');
	await expect(page.locator(ITEMS).first()).toBeVisible();
	await expect(page.locator('#activity-communitykit_feed, [data-bp-scope="communitykit_feed"]')).toHaveCount(0);
	await expect(page.locator('script[src*="assets/js/feed.js"]')).toHaveCount(0);
	await expect(page.locator('link[href*="assets/css/feed.css"]')).toHaveCount(0);
	await scrollToEnd(page);
	await page.waitForTimeout(1500);
	await expect(page.locator(ITEMS)).toHaveCount(20);
});

// The "new posts" bar where BuddyPress has no check of its own: profiles and
// the Wall's feeds (feed-refresh.php), and the right count in the module's
// and the hashtags' streams on the directory.

const bar = (page) => page.locator('button.communitykit-feed-bar');

// Opens a stream and waits until its posts and the bar's place are there.
async function openStream(page, url) {
	await page.goto(url);
	await expect(page.locator(ITEMS).first()).toBeVisible();
	await expect(page.locator('.communitykit-feed-bar-wrap')).toBeAttached();
}

// One whole Heartbeat round trip, asked from now on (the page's own may be
// under way, and it asked before the test's post); resolves with the answer
// once the page has handled it.
async function roundTrip(page) {
	return page.evaluate(
		() =>
			new Promise((resolve) => {
				const $ = window.jQuery;
				const again = window.setInterval(() => window.wp.heartbeat.connectNow(), 300);
				$(document).one('heartbeat-send', () => {
					window.clearInterval(again);
					$(document).one('heartbeat-tick', (event, data) => window.setTimeout(() => resolve(data), 200));
				});
				window.wp.heartbeat.connectNow();
			})
	);
}

// Asks Heartbeat directly, as a crafted request would: from any address.
async function ask(page, referer, asked) {
	return page.evaluate(
		async ([from, data, nouveau]) => {
			const body = new URLSearchParams({ action: 'heartbeat', _nonce: window.heartbeatSettings.nonce, screen_id: 'front', has_focus: 'true', interval: '15' });
			Object.entries(data).forEach(([k, v]) => body.append('data[communitykit_feed][' + k + ']', String(v)));
			// Each pack's own form (feed.js): Nouveau's fields, bp-legacy's cookies.
			body.append(nouveau ? 'data[bp_heartbeat][scope]' : 'data[bp_heartbeat]', nouveau ? 'all' : 'bp-activity-scope=');
			body.append('_wp_http_referer', from);
			const r = await fetch(window.heartbeatSettings.ajaxurl || '/wp-admin/admin-ajax.php', { method: 'POST', body, credentials: 'same-origin' });
			return r.json();
		},
		[referer, asked, isNouveau()]
	);
}

for (const wall of [false, true]) {
	test(`feed: ${wall ? 'a friend\'s Wall' : 'a member\'s profile'} announces their new post and shows it on top, once @phone`, async ({ as }) => {
		setSettings({ wall });
		const page = await as(R);
		await openStream(page, F.url + '/activity/');
		const shown = await page.locator(ITEMS).count();
		const text = 'Feed profile news ' + wall;
		posts.push(post(F, text), post(S, 'Feed stranger elsewhere ' + wall));
		await roundTrip(page);
		await expect(bar(page)).toHaveText('1 new post');
		await expect(page.locator('.communitykit-feed-live')).toContainText('1 new post');
		// Nothing newer since: the count stays.
		await roundTrip(page);
		await expect(bar(page)).toHaveText('1 new post');
		await bar(page).click();
		await expect(page.locator(ITEMS).first()).toContainText(text);
		await expect(page.locator(ITEMS)).toHaveCount(shown + 1);
		await expect(page.locator(ITEMS).filter({ hasText: text })).toHaveCount(1);
		await expect(bar(page)).toBeHidden();
		// Shown now: not announced again.
		await roundTrip(page);
		await expect(bar(page)).toBeHidden();
	});
}

test('feed: the News Feed announces friends\' and groups\' posts, not the member\'s own or a stranger\'s', async ({ as }) => {
	setSettings({ wall: true });
	const page = await as(R);
	await openStream(page, R.url + '/activity/news-feed/');
	posts.push(post(F, 'Feed news friend'), post(S, 'Feed news group', 0, groupId), post(S, 'Feed news stranger'), post(R, 'Feed news own'));
	await roundTrip(page);
	await expect(bar(page)).toHaveText('2 new posts');
	await bar(page).click();
	const stream = page.locator('ul.activity-list');
	await expect(stream).toContainText('Feed news friend');
	await expect(stream).toContainText('Feed news group');
	await expect(stream).not.toContainText('Feed news stranger');
	await expect(stream).not.toContainText('Feed news own');
});

test('feed: the profile\'s Friends and Groups tabs announce their own posts; Favorites has no bar', async ({ as }) => {
	setSettings({ wall: false });
	const page = await as(R);
	for (const [tab, user, group] of [['friends', F, 0], ['groups', S, groupId]]) {
		await openStream(page, R.url + '/activity/' + tab + '/');
		const text = 'Feed sub-tab ' + tab;
		posts.push(post(user, text, 0, group), post(S, 'Feed not in ' + tab));
		await roundTrip(page);
		await expect(bar(page)).toHaveText('1 new post');
		await bar(page).click();
		await expect(page.locator(ITEMS).first()).toContainText(text);
	}
	await page.goto(R.url + '/activity/favorites/');
	expect(await page.evaluate(() => window.communityKitFeed.refresh)).toBe(false);
	await expect(page.locator('.communitykit-feed-bar-wrap')).toHaveCount(0);
});

test('feed: a post written on the page does not hide one another member made just before it', async ({ as }) => {
	setSettings({ wall: true });
	posts.push(post(R, 'Feed own older', 30));
	const page = await as(R);
	await openStream(page, R.url + '/activity/');
	const mention = php(
		`return (int) bp_activity_add( array( 'user_id' => (int) $args[0], 'content' => 'Feed for you <a href="' . esc_url( bp_members_get_user_url( (int) $args[1] ) ) . '">@you</a>', 'type' => 'activity_update', 'component' => 'activity', 'recorded_time' => gmdate( 'Y-m-d H:i:s', time() ) ) );`,
		[F.id, R.id]
	);
	posts.push(mention);
	await page.waitForTimeout(1100);
	await page.locator('#whats-new').click();
	await page.locator('#whats-new').fill('Feed written here');
	await page.locator('#aw-whats-new-submit').click();
	await expect(page.locator(ITEMS).first()).toContainText('Feed written here');
	await roundTrip(page);
	await expect(bar(page)).toHaveText('1 new post');
	await bar(page).click();
	await expect(page.locator(ITEMS).filter({ hasText: 'Feed for you' })).toHaveCount(1);
	await expect(page.locator(ITEMS).filter({ hasText: 'Feed written here' })).toHaveCount(1);
});

test('feed: Heartbeat answers only what opening the page would show', async ({ as }) => {
	setSettings({ wall: true, privacy: true });
	const secret = php(
		`$id = groups_create_group( array( 'creator_id' => (int) $args[0], 'name' => 'E2E feed hidden', 'slug' => 'e2e-feed-hidden-' . $args[0], 'status' => 'hidden' ) );
		return (int) $id;`,
		[F.id]
	);
	try {
		const page = await as(R);
		await openStream(page, F.url + '/activity/');
		const since = Math.floor(Date.now() / 1000) - 5;
		const path = (user, sub = '') => new URL(user.url + '/activity/' + sub, page.url()).pathname;
		posts.push(
			post(F, 'Feed open to all'),
			php('return (int) bp_activity_add( array( "user_id" => (int) $args[0], "content" => "Feed hidden group post", "type" => "activity_update", "component" => "groups", "item_id" => (int) $args[1], "hide_sitewide" => true ) );', [F.id, secret])
		);
		const wall = { user: F.id, stream: 'just-me', since };
		const good = await ask(page, path(F), wall);
		expect(good.communitykit_feed.html).toContain('Feed open to all');
		expect(good.communitykit_feed.html).not.toContain('Feed hidden group post');
		// The page is not the one named, or none, or not theirs to open.
		expect((await ask(page, path(S), wall)).communitykit_feed).toBeUndefined();
		expect((await ask(page, '/', wall)).communitykit_feed).toBeUndefined();
		expect((await ask(page, path(F, 'news-feed/'), { ...wall, stream: 'news-feed' })).communitykit_feed).toBeUndefined();
		setSettings({ wall: false });
		expect((await ask(page, path(F), wall)).communitykit_feed.html).not.toContain('Feed hidden group post');
		// Blocked: their profile is closed to the reader, also here.
		php('return communitykit_member_relation_add( (int) $args[0], (int) $args[1], "block" );', [F.id, R.id]);
		expect((await ask(page, path(F), wall)).communitykit_feed).toBeUndefined();
	} finally {
		php('communitykit_member_relation_remove( (int) $args[0], (int) $args[1], "block" ); groups_delete_group( (int) $args[2] ); return true;', [F.id, R.id, secret]);
	}
});

test('feed: on the directory My Feed, and with CommunityKit Pro a hashtag\'s page, count their own posts, and Top has no bar', async ({ as }) => {
	setSettings({ feed_top: true, hashtags: true });
	const tag = 'feedtag' + R.id;
	const tagged = (text) => php('return (int) bp_activity_post_update( array( "user_id" => (int) $args[0], "content" => $args[1] ) );', [S.id, text]);
	posts.push(tagged('Feed first #' + tag));
	const page = await as(R);

	await openFeed(page);
	posts.push(post(F, 'Feed count friend'), post(S, 'Feed count stranger'));
	await roundTrip(page);
	await expect(bar(page)).toHaveText('1 new post');

	if (proRuns()) {
		await page.goto('/activity/hashtag/' + tag + '/');
		const tab = (scope) => (isNouveau() ? page.locator('[data-bp-scope="' + scope + '"]') : page.locator('#activity-' + scope));
		await tab('all').locator('a').click();
		await expect(page.locator(ITEMS)).toHaveCount(1);
		await page.reload();
		await expect(page.locator(ITEMS)).toHaveCount(1);
		posts.push(tagged('Feed second #' + tag), post(F, 'Feed without a tag'));
		await roundTrip(page);
		await expect(bar(page)).toHaveText('1 new post');
	}

	await page.goto('/activity/?communitykit_scope=top');
	await expect(page.locator(ITEMS).first()).toBeVisible();
	posts.push(post(F, 'Feed while on Top'));
	const answer = await roundTrip(page);
	expect(answer.bp_activity_newest_activities).toBeUndefined();
	await expect(bar(page)).toBeHidden();
});

test('feed: an old pinned post on top does not make the posts below it count as new', async ({ as }) => {
	setSettings({ wall: true, feed_default_tab: false, pinned_posts: true, pinned_posts_site: true, pinned_posts_profile: true });
	const old = posts[0]; // Friend's oldest post.
	php('communitykit_content_relation_set( (int) $args[0], "activity", (int) $args[1], "pin", "profile" ); communitykit_content_relation_set( 1, "activity", (int) $args[1], "pin", "site" ); return true;', [F.id, old]);
	try {
		const page = await as(R);
		for (const url of [F.url + '/activity/', '/activity/']) {
			await openStream(page, url);
			await expect(page.locator(ITEMS).first()).toHaveClass(/communitykit-pinned/);
			// "Newer" is told in whole seconds, as BuddyPress does: not in the
			// second of the post before it.
			await page.waitForTimeout(1100);
			posts.push(post(F, 'Feed newer than the pin ' + url.length));
			await roundTrip(page);
			await expect(bar(page)).toHaveText('1 new post');
		}
	} finally {
		php('communitykit_content_relation_remove( (int) $args[0], "activity", (int) $args[1], "pin", "profile" ); communitykit_content_relation_remove( 1, "activity", (int) $args[1], "pin", "site" ); return true;', [F.id, old]);
	}
});

test('feed: on a profile the bar stays in view while the member scrolls @phone', async ({ as, viewport }) => {
	// Its page wrapper (#inner-wrap) hides overflow, so nothing sticks there,
	// the directory's bar neither.
	test.skip(viewport.width > 720 && php('return get_template();') === 'buddy-classic', 'nothing sticks in Buddy Classic at desktop width');
	setSettings({ wall: true });
	const page = await as(R);
	await openStream(page, F.url + '/activity/');
	await page.locator(ITEMS).nth(8).evaluate((el) => el.scrollIntoView());
	posts.push(post(F, 'Feed while reading further down'));
	await roundTrip(page);
	await expect(bar(page)).toHaveText('1 new post');
	await expect(bar(page)).toBeInViewport({ ratio: 1 });
});

test('feed: pressing the bar further down takes the member up to the new post, on a profile and the directory @phone', async ({ as }) => {
	setSettings({ wall: true, feed_default_tab: false });
	const page = await as(R);
	for (const url of [F.url + '/activity/', '/activity/']) {
		await openStream(page, url);
		await page.locator(ITEMS).nth(8).evaluate((el) => el.scrollIntoView());
		posts.push(post(F, 'Feed to go up to ' + url.length));
		await roundTrip(page);
		await expect(bar(page)).toHaveText('1 new post');
		// Pressed with the keyboard: Playwright scrolls to what it clicks.
		await bar(page).evaluate((el) => el.focus({ preventScroll: true }));
		await page.keyboard.press('Enter');
		const first = page.locator(ITEMS).first();
		await expect(first).toContainText('Feed to go up to ' + url.length);
		await expect(first.locator('.activity-header')).toBeInViewport({ ratio: 1 });
		// And nothing over it: what is under the Toolbar is in the viewport too.
		await expect.poll(() => first.locator('.activity-header').evaluate((el) => {
			const box = el.getBoundingClientRect();
			return el.closest('li').contains(document.elementFromPoint(box.left + box.width / 2, box.top + 1));
		})).toBe(true);
	}
});

test('feed: a post for friends is in a friend\'s News Feed and on the Wall, never for a stranger, not even in the bar', async ({ as }) => {
	setSettings({ wall: true, audience: true });
	const stranger = await as(S);
	await openStream(stranger, F.url + '/activity/');
	const text = 'Feed for friends only';
	const id = post(F, text);
	posts.push(id);
	expect(php('return communitykit_change_activity_audience( (int) $args, "friends", array( "force" => true ) );', id)).toBe(true);
	// The new-posts bar of the stranger's page does not count it.
	await roundTrip(stranger);
	await expect(bar(stranger)).toBeHidden();
	await stranger.reload();
	await expect(stranger.locator(ITEMS).first()).toBeVisible();
	await expect(stranger.locator(ITEMS).filter({ hasText: text })).toHaveCount(0);
	// The Wall's page is full all the same (20 of the friend's posts).
	await expect(stranger.locator(ITEMS)).toHaveCount(20);

	const friend = await as(R);
	for (const url of [R.url + '/activity/news-feed/', F.url + '/activity/']) {
		await openStream(friend, url);
		await expect(friend.locator(ITEMS).filter({ hasText: text }), url).toHaveCount(1);
	}
	setSettings({ audience: false });
});
