// The interface layer's before/after snapshots (ui-snapshot.spec.js): not
// part of the suite. The reference files live in SNAP_DIR/before.

import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';
import { SITE_URL } from '../lib/wp.js';

const ROOT = process.env.SNAP_DIR || path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../test-results/ui-snapshots');

export default defineConfig({
	testDir: '.',
	testMatch: /ui-snapshot\.spec\.js$/,
	outputDir: '../../../test-results/ui-snapshots',
	snapshotPathTemplate: path.join(ROOT, 'before-compare') + '/{arg}{ext}',
	globalSetup: '../global-setup.js',
	globalTeardown: '../global-teardown.js',
	workers: 1,
	fullyParallel: false,
	retries: 0,
	timeout: 120000,
	reporter: [['list']],
	use: { baseURL: SITE_URL, actionTimeout: 20000, navigationTimeout: 60000 },
	projects: [
		{ name: 'desktop', use: { viewport: { width: 1440, height: 900 }, isMobile: false, hasTouch: false } },
		{ name: 'phone', use: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
	],
});
