// End-to-end tests of Buddy Extras on its own: with a theme that does
// not integrate it (a default WordPress theme), with a BuddyBoss 3.x theme
// (the plugin must stand down), without BuddyPress, and its settings page.
// The Wall and the slideshow inside Buddy Classic are tested by the theme's
// suite (tests/e2e in the theme repo). See AGENTS.md ("Checks").
//
// The site is one shared WordPress install, so everything runs in one worker,
// one test at a time. PHP snippets and WP-CLI commands go through the test
// bridge that global setup installs (lib/bridge.js), not a WP-CLI start each.
//
// Projects:
//   desktop  the pages with another theme, every test (1440 px);
//   phone    the same specs, only the tests tagged @phone, whose behaviour
//            differs on a phone (the post form's tools, the menus, the
//            tabs) (390 px, touch);
//   site     the site-wide states, once, at desktop width: with a BuddyBoss
//            theme, without BuddyPress, without a plugin that runs Photos,
//            without a theme that has Slides.
// npm run test:quick runs desktop and site without the tests tagged @slow;
// npm run test:release runs everything.

import { defineConfig } from '@playwright/test';
import { SITE_URL } from './lib/wp.js';

const WIDTHS = (process.env.WIDTHS || 'desktop phone').split(/\s+/).filter(Boolean);
const SIZES = {
	desktop: { viewport: { width: 1440, height: 900 }, isMobile: false, hasTouch: false },
	phone: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
};

export default defineConfig({
	testDir: './specs',
	outputDir: '../../test-results/e2e',
	globalSetup: './global-setup.js',
	globalTeardown: './global-teardown.js',
	workers: 1,
	fullyParallel: false,
	retries: 0,
	// Stop after this many failures: a broken site (or one changed by
	// something else, see lib/site-watch.js) fails test after test on
	// timeouts. E2E_MAX_FAILURES=0 runs everything.
	maxFailures: process.env.E2E_MAX_FAILURES !== undefined ? Number(process.env.E2E_MAX_FAILURES) : 10,
	timeout: 120000,
	expect: { timeout: 15000 },
	reporter: [['list'], ['html', { open: 'never', outputFolder: '../../playwright-report' }]],
	use: {
		baseURL: SITE_URL,
		// bin/test-all.mjs: off at first (a third of the CPU time), on when a failure is run again.
		trace: process.env.E2E_TRACE || 'retain-on-failure',
		screenshot: 'only-on-failure',
		actionTimeout: 20000,
		navigationTimeout: 60000,
	},
	projects: [
		// Pages with another theme: everything at desktop width, @phone also on a phone.
		...WIDTHS.map((w) => ({ name: w, testMatch: /(other-theme|edit-activity|editing|tabs|core-[a-z0-9-]+|feature-[a-z0-9-]+)\.spec\.js$/, use: SIZES[w], ...(w === 'phone' ? { grep: /@phone|@layout/ } : {}) })),
		// Site-wide states, once.
		{ name: 'site', testMatch: /(buddyboss-theme|no-buddypress|settings|settings-badges|photos-gone|slides-gone)\.spec\.js$/, use: SIZES.desktop },
	],
});
