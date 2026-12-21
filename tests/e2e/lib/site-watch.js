// Stops a run early when the site changes under it.
//
// The tests share one WordPress install with whatever else runs on this
// computer. When another process (a second test run, another session's
// worker, someone on the Themes screen) switches the active theme or the
// BuddyPress template pack in the middle of a run, every later test fails on
// a 15 s timeout, and a release run takes half an hour to say nothing useful.
//
// - Global setup records the expected state with expectSite(). Helpers that
//   change it on purpose (activateTheme(), restoreState()) record it again.
// - After a failed test, checkSite() compares the site with that record. If
//   they differ, it writes a marker file and the failed test says what
//   changed.
// - While the marker exists, every following test fails at once with the
//   same message, so the run reaches maxFailures within seconds instead of
//   timing out page by page.
//
// The file is the same in Buddy Classic and Buddy Extras; keep the
// two copies in step.

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { php } from './wp.js';

const here = path.dirname(fileURLToPath(import.meta.url));
const DIR = path.resolve(here, '../../..', 'test-results');
const EXPECTED_FILE = path.join(DIR, 'e2e-site.json');
const CHANGED_FILE = path.join(DIR, 'e2e-site-changed.txt');

const LABELS = { template: 'active theme', stylesheet: 'active child theme', pack: 'BuddyPress template pack' };

/** The parts of the site no test may find changed by someone else. */
function readSite() {
	return php(
		`return array(
			'template' => get_template(),
			'stylesheet' => get_stylesheet(),
			'pack' => function_exists( 'bp_get_theme_package_id' ) ? bp_get_theme_package_id() : '',
		);`
	);
}

/**
 * Records the current site as the expected state and clears an earlier
 * "site changed" marker. Call it after the run itself changes the theme or
 * the template pack.
 */
export function expectSite() {
	fs.mkdirSync(DIR, { recursive: true });
	fs.writeFileSync(EXPECTED_FILE, JSON.stringify(readSite()));
	fs.rmSync(CHANGED_FILE, { force: true });
}

/** Forgets the expected state (global teardown). */
export function forgetSite() {
	fs.rmSync(EXPECTED_FILE, { force: true });
	fs.rmSync(CHANGED_FILE, { force: true });
}

/**
 * Compares the site with the expected state. When they differ, writes the
 * marker and returns the message; otherwise returns ''.
 *
 * @returns {string}
 */
export function checkSite() {
	if (!fs.existsSync(EXPECTED_FILE)) {
		return '';
	}
	const expected = JSON.parse(fs.readFileSync(EXPECTED_FILE, 'utf8'));
	let now;
	try {
		now = readSite();
	} catch (e) {
		return '';
	}
	const diffs = Object.keys(LABELS)
		.filter((k) => expected[k] !== now[k])
		.map((k) => `the ${LABELS[k]} is ${now[k] || '(none)'}, not ${expected[k] || '(none)'}`);
	if (!diffs.length) {
		return '';
	}
	const message =
		'The site changed during the run: ' + diffs.join('; ') + '. ' +
		'Something outside this run (another test run, another session, the Themes screen) changed it. ' +
		'The remaining tests are stopped; run again once nothing else uses the site.';
	fs.writeFileSync(CHANGED_FILE, message);
	return message;
}

/**
 * The message of an earlier checkSite() that found the site changed, or ''.
 *
 * @returns {string}
 */
export function siteChanged() {
	return fs.existsSync(CHANGED_FILE) ? fs.readFileSync(CHANGED_FILE, 'utf8') : '';
}
