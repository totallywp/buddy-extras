// "Free" and "Pro" on Settings > CommunityKit (docs/pro.md): after the name of
// every module on Features and in the heading of its page, before
// "Experimental"; in the menu only "Pro", smaller, at the end of the line.
// With CommunityKit Pro its modules stand in their groups, without it in the
// card; they say "Pro" either way. Readable colours in every admin colour
// scheme, nothing cut off on a phone, or right to left, and
// nothing of it on the front end. A module of another plugin gets neither:
// core-modules.spec.js.

import { test, expect } from '../lib/fixtures.js';
import { cookiesFor, php, setExtrasModules } from '../lib/wp.js';
import { restoreState } from '../lib/state.js';
import { proRuns } from '../lib/pro.js';

const URL = '/wp-admin/options-general.php?page=communitykit';
const PRO = { color: 'rgb(255, 255, 255)', background: 'rgb(56, 88, 233)', border: 'rgb(56, 88, 233)' };
const FREE = { color: 'rgb(0, 92, 18)', background: 'rgb(237, 250, 239)', border: 'rgb(184, 230, 191)' };

let modules; // Registered: id => { label, edition, experimental, tab }.
let ofPro; // Labels of Pro's, whether it is there or not.
let pro;

test.beforeAll(() => {
	pro = proRuns();
	modules = php('return array_map( function ( $m ) { return array( "label" => communitykit_module_label( $m["id"] ), "edition" => $m["edition"], "experimental" => $m["experimental"], "tab" => $m["tab"] ? $m["tab"]["id"] : "" ); }, communitykit_registered_modules() );');
	ofPro = php('return array_values( wp_list_pluck( communitykit_pro_module_texts(), "label" ) );');
	setExtrasModules(Object.fromEntries(Object.keys(modules).map((id) => [id, true])));
});

test.afterAll(() => restoreState());

const look = (badge) =>
	badge.evaluate((el) => {
		const s = getComputedStyle(el);
		return { color: s.color, background: s.backgroundColor, border: s.borderTopColor };
	});
const words = async (locator) => (await locator.innerText()).replace(/\s+/g, ' ').trim();

test('Features: every module says Free or Pro after its name, then Experimental', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	await page.goto(URL);
	expect(Object.values(modules).filter((m) => 'free' === m.edition)).toHaveLength(16);
	expect(ofPro).toHaveLength(11);
	for (const [id, m] of Object.entries(modules)) {
		const heading = page.locator('.communitykit-admin-feature h4', { has: page.locator(`label[for="communitykit-${id}"]`) });
		const mark = 'pro' === m.edition ? 'Pro' : 'Free';
		// As a screen reader reads the heading: name, mark, mark.
		await expect(heading, id).toHaveText(`${m.label} ${mark}${m.experimental ? ' Experimental' : ''}`);
		expect(await look(heading.locator('.communitykit-admin-badge').first()), id).toEqual('pro' === m.edition ? PRO : FREE);
		// The switch is still called by the module's name alone.
		await expect(page.getByRole('checkbox', { name: m.label, exact: true }), id).toHaveCount(1);
	}
	const card = page.locator('.communitykit-admin-feature[data-pro-module] h4');
	await expect(card).toHaveText(pro ? [] : ofPro.map((label) => label + ' Pro'));
	await expect(page.locator('.communitykit-admin-feature .communitykit-admin-badge-pro')).toHaveCount(11);
	expect(await look(page.locator('.communitykit-admin-feature .communitykit-admin-badge-pro').first())).toEqual(PRO);
});

test('the page of a module says it in its heading; the menu marks only what is in Pro', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	const nav = page.getByRole('navigation', { name: 'CommunityKit settings' });
	for (const m of Object.values(modules).filter((one) => one.tab)) {
		await page.goto(URL + '&tab=' + m.tab);
		const mark = 'pro' === m.edition ? 'Pro' : 'Free';
		await expect(page.getByRole('heading', { level: 2 }).first(), m.label).toHaveText(`${m.label} ${mark}${m.experimental ? ' Experimental' : ''}`);
		const entry = nav.locator('a[aria-current="page"]');
		expect(await words(entry), m.label).toBe('pro' === m.edition ? m.label + ' Pro' : m.label);
	}
	const badges = nav.locator('.communitykit-admin-badge');
	await expect(badges).toHaveCount(Object.values(modules).filter((m) => m.tab && 'pro' === m.edition).length);
	if (pro) {
		const badge = badges.first();
		expect(await look(badge)).toEqual(PRO);
		expect(await badge.evaluate((el) => [getComputedStyle(el).fontSize, getComputedStyle(el).paddingLeft, getComputedStyle(el).paddingTop])).toEqual(['10px', '6px', '0px']);
		// At the end of the line, whatever the length of the name.
		const ends = await badges.evaluateAll((all) => all.map((el) => Math.round(el.closest('a').getBoundingClientRect().right - el.getBoundingClientRect().right)));
		expect(new Set(ends).size, JSON.stringify(ends)).toBe(1);
	}
	for (const tab of ['tools']) {
		await page.goto(URL + '&tab=' + tab);
		await expect(page.locator('.communitykit-admin-content .communitykit-admin-badge-free, .communitykit-admin-content .communitykit-admin-badge-pro')).toHaveCount(0);
	}
});

test('a phone, right to left and the other colour schemes: whole, inside the page, the same colours', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	const scheme = php('return get_user_meta( 1, "admin_color", true );');
	const inside = () =>
		page.evaluate(() => {
			const width = document.documentElement.clientWidth;
			const wrong = [...document.querySelectorAll('.wrap .communitykit-admin-badge')].filter((el) => {
				const box = el.getBoundingClientRect();
				return box.width && (box.left < 0 || box.right > width || el.scrollWidth > el.clientWidth + 1 || box.height > 30);
			});
			return [document.documentElement.scrollWidth - width, wrong.map((el) => el.parentElement.textContent)];
		});
	const longest = Object.values(modules).find((m) => m.tab === (pro ? 'moderation' : 'activity-types'));
	try {
		for (const color of ['modern', 'light', 'midnight', 'sunrise']) {
			php('update_user_meta( 1, "admin_color", $args ); return true;', color);
			await page.goto(URL);
			expect(await look(page.locator('.communitykit-admin-badge-free').first()), color).toEqual(FREE);
			expect(await look(page.locator('.communitykit-admin-badge-pro').last()), color).toEqual(PRO);
		}
		for (const width of [1280, 360]) {
			await page.setViewportSize({ width, height: 900 });
			for (const dir of ['ltr', 'rtl']) {
				for (const address of [URL, URL + '&tab=' + longest.tab]) {
					await page.goto(address);
					await page.evaluate((d) => { document.documentElement.dir = d; document.body.classList.toggle('rtl', 'rtl' === d); }, dir);
					if (360 === width) {
						await page.getByRole('navigation', { name: 'CommunityKit settings' }).getByRole('button').click();
					}
					expect(await inside(), `${width} ${dir} ${address}`).toEqual([0, []]);
					// After the name in reading direction.
					const order = await page.locator('h2:visible .communitykit-admin-badge, h4 .communitykit-admin-badge').first().evaluate((el) => {
						const range = document.createRange();
						range.setStartBefore(el.parentElement.firstChild);
						range.setEndBefore(el);
						const name = range.getClientRects();
						const first = [...name].find((r) => r.width > 5);
						return el.getBoundingClientRect().left > first.left ? 'ltr' : 'rtl';
					});
					expect(order, `${width} ${address}`).toBe(dir);
				}
			}
		}
	} finally {
		php('$args ? update_user_meta( 1, "admin_color", $args ) : delete_user_meta( 1, "admin_color" ); return true;', scheme);
	}
});

test('never on the front end', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	for (const url of ['/', php('return bp_get_activity_directory_permalink();'), php('return bp_members_get_user_url( 1 );')]) {
		await page.goto(url);
		await expect(page.locator('.communitykit-admin-badge, [class*="communitykit-admin-badge"]')).toHaveCount(0);
	}
});
