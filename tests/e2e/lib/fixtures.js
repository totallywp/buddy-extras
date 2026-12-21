// The test fixture for every end-to-end spec (copied from the Buddy Classic
// theme's tests/e2e/lib, without its style handling; keep the two in step).
//
// - Watches every browser context a test uses and fails the test on:
//     * an uncaught JavaScript error or a console error,
//     * a failed request, or an HTTP error for a local asset (CSS, JS,
//       images, fonts), or a 5xx for any local request,
//     * a new PHP Fatal/Parse/Warning/Notice/Deprecated line in debug.log,
//     * a PHP error printed in a page.
//   A test can allow a known message with `guard.allow(/regex/)`.
// - Stops the run early when the site changes under it (lib/site-watch.js):
//   after a failed test it checks the active theme and template pack, and
//   once they changed, every following test fails at once.
// - Answers Gravatar requests locally, so tests don't depend on it.
// - `as(user)` opens a page logged in as a member (its own context, watched
//   too).

import { test as base, expect } from '@playwright/test';
import fs from 'node:fs';
import { DEBUG_LOG, SITE_URL, cookiesFor } from './wp.js';
import { checkSite, siteChanged } from './site-watch.js';

const ASSET = /\.(css|js|mjs|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|eot|otf)(\?|$)/i;
const PHP_LINE = /PHP (Fatal|Parse|Warning|Notice|Deprecated|Recoverable)/;
// PHP's HTML error: the message, then the file and line in <b> tags. The
// file is kept, so a test can allow a known message by the file it comes from.
const PHP_IN_PAGE = /<b>(Fatal error|Warning|Notice|Deprecated|Parse error)<\/b>:[^<]*(?:<b>[^<]*<\/b>[^<]*){0,2}/;
const SITE_HOST = new URL(SITE_URL).host;
// 1x1 transparent GIF.
const GIF = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64');

const logSize = () => (fs.existsSync(DEBUG_LOG) ? fs.statSync(DEBUG_LOG).size : 0);
const logSince = (from) => {
	const size = logSize();
	if (size <= from) {
		return [];
	}
	const fd = fs.openSync(DEBUG_LOG, 'r');
	const buf = Buffer.alloc(size - from);
	fs.readSync(fd, buf, 0, buf.length, from);
	fs.closeSync(fd);
	return buf.toString('utf8').split('\n').filter((l) => PHP_LINE.test(l));
};

class Guard {
	constructor() {
		this.errors = [];
		this.allowed = [];
		this.logFrom = logSize();
		this.watched = new Set();
	}

	allow(re) {
		this.allowed.push(re);
	}

	push(msg) {
		this.errors.push(msg);
	}

	async watch(context) {
		if (this.watched.has(context)) {
			return;
		}
		this.watched.add(context);
		await context.route(/^https?:\/\/([a-z0-9-]+\.)*gravatar\.com\//, (r) => r.fulfill({ status: 200, contentType: 'image/gif', body: GIF }));
		context.on('weberror', (e) => this.push('JavaScript error: ' + e.error().message));
		context.on('console', (m) => {
			// HTTP errors are judged by the response handler below, which knows the URL.
			if (m.type() === 'error' && !/^Failed to load resource/.test(m.text())) {
				this.push('console error: ' + m.text() + ' (' + (m.location().url || '') + ')');
			}
		});
		context.on('requestfailed', (r) => {
			const failure = (r.failure() || {}).errorText || '';
			// Aborted by navigation, or a download the page started and left.
			if (/ERR_ABORTED|NS_BINDING_ABORTED|cancelled/i.test(failure)) {
				return;
			}
			if (new URL(r.url()).host === SITE_HOST) {
				this.push(`request failed: ${r.method()} ${r.url()} ${failure}`);
			}
		});
		context.on('response', async (r) => {
			const url = r.url();
			if (new URL(url).host !== SITE_HOST) {
				return;
			}
			const status = r.status();
			if (status >= 500 || (status >= 400 && ASSET.test(new URL(url).pathname))) {
				this.push(`HTTP ${status} for ${r.request().method()} ${url}`);
			}
			const type = r.headers()['content-type'] || '';
			if (status < 300 && /text\/html/.test(type) && r.request().resourceType() === 'document') {
				const body = await r.text().catch(() => '');
				const m = body.match(PHP_IN_PAGE);
				if (m) {
					this.push(`PHP error in ${url}: ${m[0].replace(/<\/?b>/g, '').replace(/\s+/g, ' ').trim()}`);
				}
			}
		});
	}

	problems() {
		const all = [...this.errors, ...logSince(this.logFrom).map((l) => 'debug.log: ' + l.replace(/^\[[^\]]*\] /, '').slice(0, 400))];
		return all.filter((e) => !this.allowed.some((re) => re.test(e)));
	}

	/** Forgets what happened so far (after a step that is expected to be noisy). */
	reset() {
		this.errors = [];
		this.logFrom = logSize();
	}
}

/**
 * A page that is ready when goto() and reload() return, as a person waits
 * for it. Nouveau fetches its lists (activity, members, groups) after the
 * page: a post made before the activity list is in is replaced by that list
 * and offered as "Load Newest (1)", and a button pressed in between is lost.
 */
function patient(page) {
	for (const name of ['goto', 'reload']) {
		const original = page[name].bind(page);
		page[name] = async (...args) => {
			const response = await original(...args);
			await page.locator('#bp-ajax-loader:visible').waitFor({ state: 'detached', timeout: 20000 }).catch(() => {});
			return response;
		};
	}
	return page;
}

export const test = base.extend({
	// Fails at once when an earlier test found the site changed under the
	// run, and checks the site after a failed test (see lib/site-watch.js).
	siteWatch: [
		async ({}, use, testInfo) => {
			const changed = siteChanged();
			if (changed) {
				throw new Error(changed);
			}
			await use();
			if (testInfo.status !== testInfo.expectedStatus && testInfo.status !== 'skipped') {
				const message = checkSite();
				if (message) {
					throw new Error(message);
				}
			}
		},
		{ auto: true },
	],

	guard: [
		async ({ context }, use, testInfo) => {
			const guard = new Guard();
			await guard.watch(context);
			await use(guard);
			const problems = guard.problems();
			if (problems.length) {
				await testInfo.attach('problems', { body: problems.join('\n'), contentType: 'text/plain' });
			}
			expect(problems, 'JavaScript, network or PHP errors during the test').toEqual([]);
		},
		{ auto: true },
	],

	// Confirmation dialogs (delete, leave group) are accepted.
	page: async ({ page }, use) => {
		page.on('dialog', (d) => d.accept());
		await use(patient(page));
	},

	// Opens a page logged in as a user, in its own (watched) context.
	as: async ({ browser, guard }, use, testInfo) => {
		const contexts = [];
		await use(async (user) => {
			const project = testInfo.project.use;
			const ctx = await browser.newContext({ viewport: project.viewport, isMobile: project.isMobile, hasTouch: project.hasTouch, baseURL: SITE_URL });
			contexts.push(ctx);
			await guard.watch(ctx);
			if (user) {
				await ctx.addCookies(cookiesFor(typeof user === 'object' ? user.id : user));
			}
			const page = patient(await ctx.newPage());
			page.on('dialog', (d) => d.accept());
			return page;
		});
		for (const ctx of contexts) {
			await ctx.close();
		}
	},
});

export { expect };

