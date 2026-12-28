// The checks for what changed, and the checks before a release.
//
//   npm run test:changed   what changed since origin/main (committed, staged,
//                          unstaged and untracked files)
//   npm run test:patch     the same, compared with the last release tag: the
//                          check before a patch release
//   npm run test:full      everything: the check before a minor or major release
//
// A change inside one feature module runs that module's integration tests and
// browser specs, plus a short guard (BASE below) that the plugin still loads
// with every module on, with another theme and without BuddyPress. A change
// to anything other features build on (SHARED below), or to a path this file
// does not know, runs everything: when in doubt, everything.
//
// Everything is: composer test, composer test-http, the release build, the
// release tier of this suite, and the spec of the Buddy Classic theme that
// tests this plugin inside the theme (not the rest of the theme's suite: a
// plugin release changes nothing in the theme).
//
// Run nothing else on the site while this runs: one site, one test bridge.
// Usage: node tests/e2e/changed.mjs [--base <ref>|last-release] [--all] [--dry-run]
//        --files a,b with --dry-run shows what a change to those paths would run.

import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const THEME = path.resolve(ROOT, '../../themes/buddy-classic');
const arg = (name) => {
	const i = process.argv.indexOf(name);
	return i > 0 ? process.argv[i + 1] : '';
};
const BASE_REF = arg('--base') || 'origin/main';
const ALL = process.argv.includes('--all');
const DRY = process.argv.includes('--dry-run');

// The nine modules of CommunityKit Pro are in its own repository, with their
// tests (docs/pro.md).
//
// Feature modules that stand on their own. A key is the folder in includes/;
// by default its assets start with the key, its integration tests are
// tests/integration/features/test-<key>*.php and its specs are
// tests/e2e/specs/feature-<key>*.spec.js. Name what differs.
const FEATURES = {
	'activity-types': {},
	bookmarks: {},
	emoji: { specs: ['feature-emoji', 'feature-composer-escape'] },
	feed: {},
	following: {},
	'link-previews': {},
	mentions: { assets: ['mentions', 'suggestions'], specs: ['feature-mentions', 'feature-composer-escape'] },
	notifications: { specs: ['feature-notification-prefs'] },
	'pinned-posts': {},
	reactions: {},
	tabs: { assets: ['admin-tabs'], tests: ['test-settings-tabs'], specs: ['tabs'] },
	'edit-activity': { tests: ['test-edit-activity'], specs: ['edit-activity', 'editing'] },
};

// What other features build on or are checked against: a change here runs
// everything. So does any path that nothing in this file matches.
const SHARED = /^(communitykit-for-buddypress\.php|uninstall\.php|includes\/[^/]+\.php|includes\/(core|wall|audience|privacy|member-privacy|photo-safety)\/|templates\/|tests\/e2e\/(lib|fixtures)\/|tests\/e2e\/[^/]+\.js$|tests\/integration\/(run\.sh|fixtures\/|[^/]+\.php$)|tests\/integration\/core\/)/;

// Paths that ship nothing and test nothing.
const NOTHING = /^(docs\/|languages\/|bin\/|\.github\/workflows\/|[^/]+\.(md|txt|json|lock|neon|dist)$|\.[^/]+$|tests\/phpstan\/|tests\/e2e\/(snapshots\/|timings\.json$|changed\.mjs$))/;

// The release build and the HTTP tests have their own runners.
const BUILD = /^(\.github\/scripts\/|\.distignore$)/;
const HTTP = /^tests\/http\//;

// The guard that runs with every partial check.
const BASE = ['feature-all-on', 'other-theme', 'core-modules', 'no-buddypress'];

const git = (...a) => execFileSync('git', ['-C', ROOT, ...a], { encoding: 'utf8' }).split('\n').filter(Boolean);

function changedFiles() {
	if (arg('--files')) {
		return arg('--files').split(',');
	}
	let base = BASE_REF;
	if ('last-release' === BASE_REF) {
		base = git('describe', '--tags', '--abbrev=0', '--match', 'v*')[0];
	}
	console.log(`Compared with ${base}.`);
	return [...new Set([...git('diff', '--name-only', base), ...git('ls-files', '--others', '--exclude-standard')])];
}

const ls = (dir, re) => fs.readdirSync(path.join(ROOT, dir)).filter((f) => re.test(f));
const startsWith = (name, prefixes) => prefixes.some((p) => name === p || name.startsWith(p + '-') || name.startsWith(p + '.'));

const plan = { full: ALL, why: [], tests: new Set(), specs: new Set(), build: ALL, http: ALL, shipped: ALL };

function feature(id) {
	const f = FEATURES[id];
	const tests = f.tests || [`features/test-${id}`];
	const specs = f.specs || [`feature-${id}`];
	for (const t of tests) {
		const dir = t.includes('/') ? path.dirname(t) : '';
		const stem = path.basename(t);
		ls(path.join('tests/integration', dir), /^test-.*\.php$/)
			.filter((file) => startsWith(file.replace(/\.php$/, ''), [stem]))
			.forEach((file) => plan.tests.add((dir ? dir + '/' : '') + file.replace(/\.php$/, '')));
	}
	ls('tests/e2e/specs', /\.spec\.js$/)
		.filter((file) => startsWith(file.replace(/\.spec\.js$/, ''), specs))
		.forEach((file) => plan.specs.add(file));
}

function sort(file) {
	let m;
	if (BUILD.test(file)) {
		plan.build = true;
		return 'the release build';
	}
	if (HTTP.test(file)) {
		plan.http = true;
		return 'the HTTP tests';
	}
	if (NOTHING.test(file)) {
		return '';
	}
	if ((m = file.match(/^tests\/e2e\/specs\/(.+\.spec\.js)$/))) {
		if (fs.existsSync(path.join(ROOT, file))) {
			plan.specs.add(m[1]);
		}
		return 'that spec';
	}
	if ((m = file.match(/^tests\/integration\/(features\/test-[^/]+)\.php$/))) {
		if (fs.existsSync(path.join(ROOT, file))) {
			plan.tests.add(m[1]);
		}
		return 'that test';
	}
	if (SHARED.test(file)) {
		plan.full = true;
		plan.shipped = true;
		return 'EVERYTHING (shared code)';
	}
	if ((m = file.match(/^includes\/([^/]+)\//)) && FEATURES[m[1]]) {
		feature(m[1]);
		plan.shipped = true;
		return m[1];
	}
	if ((m = file.match(/^assets\/(?:css|js)\/([^/]+)\.(?:css|js)$/))) {
		const ids = Object.keys(FEATURES).filter((id) => startsWith(m[1], FEATURES[id].assets || [id]));
		if (ids.length) {
			ids.forEach(feature);
			plan.shipped = true;
			return ids.join(', ');
		}
	}
	plan.full = true;
	plan.shipped = true;
	return 'EVERYTHING (not in the table of tests/e2e/changed.mjs)';
}

if (!ALL) {
	let files;
	try {
		files = changedFiles();
	} catch (e) {
		console.log(`Cannot compare with ${BASE_REF}: running everything.`);
		plan.full = true;
		plan.shipped = true;
		files = [];
	}
	const by = {};
	for (const file of files) {
		const what = sort(file);
		if (what) {
			(by[what] = by[what] || []).push(file);
		}
	}
	for (const [what, list] of Object.entries(by)) {
		console.log(`  ${list.slice(0, 3).join(', ')}${list.length > 3 ? `, … (${list.length})` : ''} → ${what}`);
	}
	if (!files.length) {
		console.log('  Nothing changed.');
	}
}

// The steps, in the order they run.
const steps = [];
const STABLE = (fs.readFileSync(path.join(ROOT, 'readme.txt'), 'utf8').match(/^Stable tag:\s*(\S+)/m) || [])[1];
const BUILD_STEP = ['the release build', 'bash', ['-c', `.github/scripts/build.sh v && rm -rf build`]];
const pw = (specs) => ['npx', ['playwright', 'test', '-c', 'tests/e2e/playwright.config.js', ...specs.map((s) => `specs/${s}`)]];
if (plan.full) {
	steps.push(['composer test', 'composer', ['test']]);
	steps.push(['composer test-http', 'composer', ['test-http']]);
	steps.push(BUILD_STEP);
	steps.push(['the release tier', ...pw([])]);
	if (fs.existsSync(path.join(THEME, 'tests/e2e/specs/extras.spec.js'))) {
		steps.push(['the plugin inside Buddy Classic (the theme\'s extras spec)', ...pw(['extras.spec.js']), { E2E_TIER: 'release' }, THEME]);
	}
} else {
	if (plan.tests.size) {
		steps.push([`composer test, only: ${[...plan.tests].join(' ')}`, 'composer', ['test'], { ONLY: [...plan.tests].join(' ') }]);
	}
	if (plan.http || plan.shipped) {
		steps.push(['composer test-http', 'composer', ['test-http']]);
	}
	if (plan.build) {
		steps.push(BUILD_STEP);
	}
	if (plan.shipped) {
		BASE.forEach((s) => plan.specs.add(`${s}.spec.js`));
	}
	if (plan.specs.size) {
		steps.push([`${plan.specs.size} specs`, ...pw([...plan.specs].sort())]);
	}
}

if (!steps.length) {
	console.log('\nNothing to test: no shipped file and no test changed. composer ci is enough.');
	process.exit(0);
}
console.log(`\n${plan.full ? 'Everything' : 'A part'} will run:`);
steps.forEach(([label]) => console.log(`  - ${label}`));
if (DRY) {
	process.exit(0);
}

let ok = true;
const took = [];
for (const [label, cmd, args, env = {}, cwd = ROOT] of steps) {
	console.log(`\n$ ${cmd} ${args.join(' ')}${cwd === ROOT ? '' : `   (in ${path.basename(cwd)})`}`);
	const start = Date.now();
	const r = spawnSync(cmd, args, { cwd, stdio: 'inherit', env: { ...process.env, ...env } });
	took.push(`  ${r.status === 0 ? 'passed' : 'FAILED'}  ${String(Math.round((Date.now() - start) / 1000)).padStart(5)} s  ${label}`);
	ok = r.status === 0 && ok;
}
console.log(`\n${took.join('\n')}\n${ok ? 'All passed.' : 'Something FAILED.'}`);
process.exit(ok ? 0 : 1);
