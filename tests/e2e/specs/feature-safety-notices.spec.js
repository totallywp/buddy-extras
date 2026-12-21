// What a warned or suspended member is told, in the browser
// (includes/core/safety/tell*.php, docs/foundation/safety.md "What the
// member is told"), with whatever theme and template pack the site uses.
//
// - Warned: the notice on BuddyPress's pages, a blog post and a forum, until
//   "I understand", with and without JavaScript; the notification, its page.
// - Suspended: open on the first page, folded with "Details" from the second
//   on, no way to close it; its page; without an end date.
// - Both at once, two warnings, right to left, phone width.
//
// The words, the emails and who may answer are in
// tests/integration/core/test-safety-tell.php.

import { test, expect } from '../lib/fixtures.js';
import { cookiesFor, createMembers, deleteUsers, php, setExtrasModules, SITE_URL, uniq } from '../lib/wp.js';
import { restoreState } from '../lib/state.js';
import { proRuns } from '../lib/pro.js';
import { suspendMember, warnMember } from '../lib/safety.js';

let members = [];
let data;
const WARNED = 'A moderator sent you a warning.';
const GONE = 'The notice is gone. You can read the warning again under Notifications.';

const notice = (page, kind = 'warning') => page.locator(`.buddy-extras-safety-notice[data-kind="${kind}"]`);
const person = () => {
	const [m] = createMembers(1, 'e2etell');
	members.push(m);
	return m;
};
const warn = (m, message = 'One post about your shop is fine.', post = 0) =>
	warnMember(m.id, { message, object_type: post ? 'activity' : '', object_id: post });
const suspend = (m, until = Math.floor(Date.now() / 1000) + 5 * 86400) => {
	const id = suspendMember(m.id, { reason: 'harassment', message: 'Take a week off.', until });
	return [id, php('return buddy_extras_suspension_sentence( (int) $args );', m.id)];
};
const answered = (id) => php('return null !== Buddy_Extras_Member_Actions::get( (int) $args )->date_seen;', id);
const letter = (m, id) => `${m.url}/notifications/from-moderators/${id}/`;

test.beforeAll(() => {
	test.skip(!php('return function_exists( "bp_is_active" ) && bp_is_active( "activity" ) && bp_is_active( "notifications" );'), 'needs BuddyPress\'s components');
	setExtrasModules({ moderation: true, warnings_enabled: true, suspensions_enabled: true, suspension_longest: 0, moderation_contact_line: 'Questions? Write to mods@example.org.' });
	data = php(
		`$out = array();
		$out['blog'] = wp_insert_post( array( 'post_title' => 'Tell blog ' . $args, 'post_content' => 'Words', 'post_status' => 'publish', 'post_author' => 1 ) );
		$out['blogUrl'] = get_permalink( $out['blog'] );
		$out['forum'] = function_exists( 'bbp_insert_forum' ) ? bbp_insert_forum( array( 'post_title' => 'Tell forum ' . $args, 'post_author' => 1 ) ) : 0;
		$out['forumUrl'] = $out['forum'] ? bbp_get_forum_permalink( $out['forum'] ) : '';
		return $out;`,
		uniq('x')
	);
});

test.afterAll(() => {
	restoreState();
	if (data) {
		php('foreach ( array_filter( $args ) as $p ) { wp_delete_post( (int) $p, true ); } return true;', [data.blog, data.forum]);
	}
	deleteUsers(members.map((m) => m.id));
});

test('a warning stands on every page until "I understand" @phone', async ({ as }) => {
	const m = person();
	const post = php('return (int) bp_activity_post_update( array( "user_id" => (int) $args, "content" => "Huge sale on hiking boots" ) );', m.id);
	const id = warn(m, undefined, post);
	const page = await as(m);

	for (const url of ['/activity/', m.url + '/', data.blogUrl, data.forumUrl, '/'].filter(Boolean)) {
		await page.goto(url);
		await expect(notice(page), url).toHaveCount(1);
		await expect(notice(page), url).toBeVisible();
		await expect(notice(page)).toContainText(WARNED);
		// At the top: before the content, on the screen at once, nothing sticks out.
		const place = await notice(page).evaluate((el) => {
			const title = document.querySelector('main h1, #content h1, #page h1');
			const box = el.getBoundingClientRect();
			return {
				first: !title || Boolean(el.compareDocumentPosition(title) & Node.DOCUMENT_POSITION_FOLLOWING),
				onScreen: box.top >= 0 && box.top < window.innerHeight / 2,
				inside: box.left >= 0 && box.right <= document.documentElement.clientWidth,
				styled: getComputedStyle(el).backgroundColor !== 'rgba(0, 0, 0, 0)',
			};
		});
		expect(place, url).toEqual({ first: true, onScreen: true, inside: true, styled: true });
	}

	await page.goto(data.blogUrl);
	await expect(notice(page).getByText('Reason: Spam')).toBeVisible();
	await expect(notice(page).getByText('Questions? Write to')).toBeVisible();
	if (proRuns()) {
		await expect(notice(page).getByRole('link', { name: 'Huge sale on hiking boots' })).toHaveAttribute('href', new RegExp(`/${post}/`));
	} else {
		// What can be reported, and its text, is Buddy Extras Pro's.
		await expect(notice(page).getByText('About your post', { exact: true })).toBeVisible();
	}
	await expect(notice(page).locator('details')).toHaveCount(0);

	// With the keyboard, and the page stays.
	await page.evaluate(() => { window.stayed = true; });
	const button = notice(page).getByRole('button', { name: 'I understand' });
	await button.focus();
	await page.keyboard.press('Enter');
	await expect(notice(page)).toHaveCount(0);
	await expect(page.getByRole('status').filter({ hasText: GONE })).toBeFocused();
	expect(await page.evaluate(() => window.stayed)).toBe(true);
	expect(answered(id)).toBe(true);
	await page.reload();
	await expect(notice(page)).toHaveCount(0);
	await expect(page.locator('#buddy_extras_safety_notice-css')).toHaveCount(0);
});

test('without JavaScript "I understand" comes back to the same page', async ({ browser }) => {
	const m = person();
	const first = warn(m, 'The first.');
	const second = warn(m, 'The second.');
	// Reduced motion: a block theme fades between pages, and a click during the fade is lost.
	const context = await browser.newContext({ javaScriptEnabled: false, reducedMotion: 'reduce', baseURL: SITE_URL });
	await context.addCookies(cookiesFor(m.id));
	const page = await context.newPage();
	await page.goto(data.blogUrl);
	await expect(notice(page)).toContainText('The first.');
	await notice(page).getByRole('button', { name: 'I understand' }).click();
	expect(page.url()).toBe(data.blogUrl);
	await expect(notice(page)).toContainText('The second.');
	expect([answered(first), answered(second)]).toEqual([true, false]);
	await notice(page).getByRole('button', { name: 'I understand' }).click();
	await expect(page.locator('.buddy-extras-safety-notice')).toHaveCount(0);
	expect(answered(second)).toBe(true);
	await context.close();
});

test('two warnings come one at a time; an old page answers nothing by mistake', async ({ as, guard }) => {
	const m = person();
	warn(m, 'The first.');
	const second = warn(m, 'The second.');
	const [page, old] = [await as(m), await as(m)];
	await Promise.all([page.goto('/activity/'), old.goto('/activity/')]);
	await notice(page).getByRole('button', { name: 'I understand' }).click();
	await expect(notice(page)).toContainText('The second.');
	await expect(notice(page)).toBeFocused();

	// The other tab still shows the first: the second stays unanswered, and shows.
	await notice(old).getByRole('button', { name: 'I understand' }).click();
	await expect(notice(old)).toContainText('The second.');
	expect(answered(second)).toBe(false);

	// A button that is too old: the page comes back with a fresh one.
	await notice(page).locator('[name="_wpnonce"]').evaluate((el) => { el.value = 'old'; });
	await Promise.all([page.waitForEvent('load'), notice(page).getByRole('button', { name: 'I understand' }).click()]);
	await expect(notice(page)).toContainText('The second.');
	expect(answered(second)).toBe(false);
	await notice(page).getByRole('button', { name: 'I understand' }).click();
	await expect(notice(page)).toHaveCount(0);
	guard.allow(/403/);
});

test('the notification opens the page of the warning @phone', async ({ as }) => {
	const m = person();
	const id = warn(m);
	const page = await as(m);
	await page.goto(m.url + '/notifications/');
	const row = page.locator('table.notifications').getByRole('link', { name: 'A moderator sent you a warning: Spam' });
	await row.click();
	await expect(page).toHaveURL(new RegExp(`/notifications/from-moderators/${id}/`));
	const text = page.locator('.buddy-extras-safety-page');
	await expect(page.getByText('A moderator sent you a warning', { exact: true }).filter({ visible: true }).first()).toBeVisible();
	await expect(text.getByText(/^Sent on /)).toBeVisible();
	await expect(text.getByText('You can post as usual. Nobody else sees this warning.')).toBeVisible();
	await expect(text.getByRole('link', { name: 'Back to your notifications' })).toHaveCSS('text-decoration-line', 'underline');
	// Once, not also at the top.
	await expect(notice(page)).toHaveCount(0);
	expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(12);

	await text.getByRole('button', { name: 'I understand' }).click();
	await expect(text.getByText(/^You pressed “I understand” on /)).toBeVisible();
	await expect(text.getByRole('button')).toHaveCount(0);
	expect(answered(id)).toBe(true);
	await text.getByRole('link', { name: 'Back to your notifications' }).click();
	// Read by opening it.
	await expect(page.locator('table.notifications').getByRole('link', { name: /sent you a warning/ })).toHaveCount(0);

	// Nobody else can open it, and it stays when the notification is deleted.
	php('BP_Notifications_Notification::delete( array( "user_id" => (int) $args ) ); return true;', m.id);
	await page.goto(letter(m, id));
	await expect(text.getByText('Reason: Spam')).toBeVisible();
	const other = await as(person());
	await other.goto(letter(m, id));
	await expect(other.getByText('Reason: Spam')).toHaveCount(0);
});

test('a suspension is open once, then folded, and cannot be closed @phone', async ({ as }) => {
	const m = person();
	const [id, sentence] = suspend(m);
	const page = await as(m);
	await page.goto(data.blogUrl);
	const box = notice(page, 'suspension');
	await expect(box.getByText(sentence)).toBeVisible();
	await expect(box.getByText('“Take a week off.”')).toBeVisible();
	await expect(box.getByText(/^Until then you can read/)).toBeVisible();
	await expect(box.getByRole('button')).toHaveCount(0);

	for (const url of ['/activity/', data.blogUrl]) {
		await page.goto(url);
		await expect(box.getByText(sentence)).toBeVisible();
		await expect(box.getByText('“Take a week off.”')).toBeHidden();
	}
	await box.locator('summary').focus();
	await page.keyboard.press('Enter');
	await expect(box.getByText('“Take a week off.”')).toBeVisible();
	await box.getByText('Details').click();
	await expect(box.getByText('“Take a week off.”')).toBeHidden();

	await page.goto(letter(m, id));
	await expect(page.locator('.buddy-extras-safety-page').getByText('“Take a week off.”')).toBeVisible();
	await expect(box).toHaveCount(0);

	// A new one, without an end, is open again.
	const [, open] = suspend(m, 0);
	expect(open).toBe('Your account is suspended until a moderator lifts the suspension.');
	await page.goto('/activity/');
	await expect(box.getByText(open)).toBeVisible();
	await expect(box.getByText(/^While it lasts you can read/)).toBeVisible();

	// The address of the first leads to the one that runs.
	await page.goto(letter(m, id));
	await expect(page).not.toHaveURL(new RegExp(`/${id}/`));

	php('buddy_extras_lift_suspension( (int) $args, 0 ); return true;', m.id);
	await page.goto('/activity/');
	await expect(box).toHaveCount(0);
	await page.goto(m.url + '/notifications/');
	await expect(page.locator('table.notifications').getByRole('link', { name: 'Your suspension has ended. Welcome back.' })).toBeVisible();
});

test('both at once, right to left @phone', async ({ as }) => {
	const m = person();
	const id = warn(m);
	suspend(m);
	const page = await as(m);
	await page.goto('/activity/');
	await expect(page.locator('.buddy-extras-safety-notice')).toHaveCount(2);
	expect(await page.locator('.buddy-extras-safety-notice').evaluateAll((els) => els.map((el) => el.dataset.kind))).toEqual(['suspension', 'warning']);
	await page.evaluate(() => {
		document.documentElement.dir = 'rtl';
		document.body.classList.add('rtl');
	});
	const box = await notice(page).evaluate((el) => {
		const range = document.createRange();
		range.selectNodeContents(el.querySelector('strong'));
		const [text, area] = [range.getBoundingClientRect(), el.querySelector('.buddy-extras-safety-text').getBoundingClientRect()];
		return { start: Math.round(area.right - text.right) < 20, inside: text.left >= 0 && area.right <= document.documentElement.clientWidth };
	});
	expect(box).toEqual({ start: true, inside: true });

	// A suspended member can answer a warning.
	await notice(page).getByRole('button', { name: 'I understand' }).click();
	await expect(notice(page)).toHaveCount(0);
	await expect(notice(page, 'suspension')).toBeVisible();
	expect(answered(id)).toBe(true);
});
