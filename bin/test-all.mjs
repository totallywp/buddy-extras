#!/usr/bin/env node
// bin/test-all.mjs     Every test, in every supported setup, side by side.
//
// The browser tests share one WordPress site, so a site runs them one at a
// time; the release tier in three setups after each other took an hour and a
// half. This makes a throw-away copy of the site for every part of the suite
// and runs the parts at the same time (npm run test:all).
//
//   - The site this checkout is in (three folders up) is only read: it is
//     copied (clones on APFS: no time, no space), and the copies are deleted.
//     What runs is the working tree as it is at the start.
//   - Each copy gets an address of its own on localhost and PHP's built-in
//     server. It needs a site on SQLite (WordPress Studio's, wp-content/db.php).
//   - What does not depend on the theme or the template pack (the settings
//     page, the site-wide states) runs in one setup.
//   - The specs are divided by their time in the last run
//     (tests/e2e/timings.json; --save-timings writes it), longest first.
//   - A failed browser test is run again alone when everything else is done.
//     It is still listed, as "passed alone" or as FAILED.
//   - Integration and HTTP tests run beside them, in copies of their own.
//   - At most 4 browser copies: each is a browser, a test runner and a PHP
//     server, and more of them overloaded an 8-core Mac.
//   - One run at a time on this computer, from any checkout: a second run
//     waits for the first (the lock is $TMPDIR/buddy-extras-test-all.lock).
//
// Options:
//   --setups=classic,legacy,nouveau   classic: Buddy Classic + Legacy;
//                                     legacy, nouveau: OTHER_THEME + that pack
//   --tier=release|quick              quick leaves out the tests tagged @slow
//   --only=e2e,integration,http       parts to run
//   --specs=tabs,feature-feed         only these spec files
//   --copies=N                        browser copies in all (default and most: 4)
//   --save-timings                    keep the new times for the next division
//   --keep                            keep the copies, for debugging
//   --out=<folder>                    logs, and the screenshots of failed tests
//                                     in <job>.failed (default: test-results/all)
// Environment: PHP (a PHP binary), WP_PHAR (WP-CLI), THEME (default: the
// site's own when it is not Buddy Classic, else ipsum or twentytwentyfour).

import { execFileSync, spawn } from 'node:child_process';
import fs from 'node:fs';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const REPO = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const SITE = path.resolve(REPO, '../../..');
const PLUGIN = path.relative(SITE, REPO);
const started = Date.now();

const opt = { setups: 'classic,legacy,nouveau', tier: 'release', only: 'e2e,integration,http', specs: '', copies: '', out: path.join(REPO, 'test-results', 'all') };
for (const arg of process.argv.slice(2)) {
	const m = /^--([a-z-]+)(?:=(.*))?$/.exec(arg);
	if (!m) {
		console.error('Unknown argument: ' + arg);
		process.exit(2);
	}
	if (!['setups', 'tier', 'only', 'specs', 'copies', 'save-timings', 'keep', 'out'].includes(m[1])) {
		console.error('Unknown option: ' + arg + '. The options are listed at the top of bin/test-all.mjs.');
		process.exit(2);
	}
	opt[m[1]] = m[2] === undefined ? true : m[2];
}
const list = (s) => String(s).split(',').map((x) => x.trim()).filter(Boolean);
const setups = list(opt.setups);
const parts = list(opt.only);

/** The PHP binary: PHP, the newest 8.3 of WordPress Studio, or PATH's. */
function findPhp() {
	if (process.env.PHP) {
		return process.env.PHP;
	}
	const dir = path.join(os.homedir(), '.studio', 'php-bin');
	const found = fs.existsSync(dir) ? fs.readdirSync(dir).filter((d) => /^8\.3\./.test(d)).sort() : [];
	return found.length ? path.join(dir, found.pop(), 'php') : 'php';
}

const PHP = findPhp();
const PHP_INI = path.join(path.dirname(PHP), 'php.ini');
const PHP_ARGS = fs.existsSync(PHP_INI) ? ['-c', PHP_INI] : [];
const WP_PHAR = process.env.WP_PHAR || execFileSync('which', ['wp'], { encoding: 'utf8' }).trim();

if (!fs.existsSync(path.join(SITE, 'wp-content', 'db.php'))) {
	console.error('The site at ' + SITE + ' does not run on SQLite: its database cannot be copied with its files.');
	process.exit(2);
}

// One run at a time: a run started meanwhile, from any checkout, waits.
const LOCK = path.join(os.tmpdir(), 'buddy-extras-test-all.lock');
let locked = false;
function holder() {
	try {
		const held = JSON.parse(fs.readFileSync(LOCK, 'utf8'));
		process.kill(held.pid, 0);
		return held;
	} catch (e) {
		// No lock, an unreadable one, or its run is gone.
		return e.code === 'EPERM' ? { pid: '?' } : null;
	}
}
for (let told = false; !locked; ) {
	try {
		fs.writeFileSync(LOCK, JSON.stringify({ pid: process.pid, repo: REPO, since: new Date().toISOString() }), { flag: 'wx' });
		locked = true;
	} catch (e) {
		if (e.code !== 'EEXIST') {
			throw e;
		}
		const held = holder();
		if (!held) {
			fs.rmSync(LOCK, { force: true });
			continue;
		}
		if (!told) {
			console.log(`Another test-all is running (process ${held.pid}, ${held.repo || 'unknown checkout'}, since ${held.since || '?'}). Waiting for it to finish...`);
			told = true;
		}
		await new Promise((resolve) => setTimeout(resolve, 10000));
	}
}
process.on('exit', () => {
	if (locked) {
		fs.rmSync(LOCK, { force: true });
	}
});

// Spotlight leaves a folder with this name alone.
const ROOT = fs.mkdtempSync(path.join(os.tmpdir(), 'buddy-extras-tests-')) + '/copies.noindex';
fs.mkdirSync(ROOT);
const OUT = path.resolve(opt.out);
fs.rmSync(OUT, { recursive: true, force: true });
fs.mkdirSync(OUT, { recursive: true });

const children = new Set();
let cleaned = false;
function cleanUp() {
	if (cleaned) {
		return;
	}
	cleaned = true;
	for (const child of children) {
		try {
			process.kill(-child.pid, 'SIGTERM');
		} catch (e) {
			// Already gone.
		}
	}
	if (opt.keep) {
		console.log('Copies kept in ' + ROOT + ' (their servers are stopped).');
	} else {
		fs.rmSync(path.dirname(ROOT), { recursive: true, force: true, maxRetries: 5, retryDelay: 300 });
	}
}
for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
	process.on(signal, () => {
		cleanUp();
		process.exit(130);
	});
}

/** A child process in a group of its own, its output in a file. */
function start(cmd, args, { log, env, cwd }) {
	const fd = fs.openSync(log, 'a');
	const child = spawn(cmd, args, { cwd, env: { ...process.env, ...env }, stdio: ['ignore', fd, fd], detached: true });
	fs.closeSync(fd);
	children.add(child);
	child.done = new Promise((resolve) => {
		child.on('error', () => resolve(127));
		child.on('exit', (code) => {
			children.delete(child);
			resolve(code === null ? 1 : code);
		});
	});
	return child;
}

const freePort = () => new Promise((resolve, reject) => {
	const server = net.createServer();
	server.on('error', reject);
	server.listen(0, 'localhost', () => {
		const { port } = server.address();
		server.close(() => resolve(port));
	});
});

/** Makes a copy of the site in one setup, with its server running. */
async function makeCopy(name, setup) {
	const dir = path.join(ROOT, name);
	const log = path.join(OUT, name + '.setup.log');
	const copy = process.platform === 'darwin' ? ['-c', '-R'] : ['-a', '--reflink=auto'];
	if (await start('cp', [...copy, SITE, dir], { log }).done) {
		throw new Error('The site could not be copied, see ' + log);
	}
	const plugin = path.join(dir, PLUGIN);
	for (const old of ['test-results', 'playwright-report']) {
		fs.rmSync(path.join(plugin, old), { recursive: true, force: true });
	}
	fs.rmSync(path.join(dir, 'wp-content', 'debug.log'), { force: true });

	const port = await freePort();
	const url = 'http://localhost:' + port;
	const config = path.join(dir, 'wp-config.php');
	fs.writeFileSync(config, fs.readFileSync(config, 'utf8').replace(/<\?php/, `<?php\ndefine( 'WP_HOME', '${url}' );\ndefine( 'WP_SITEURL', '${url}' );`));
	// Loads Studio's own parts by an absolute path, for Studio's server only.
	fs.rmSync(path.join(dir, 'wp-content', 'mu-plugins', '99-studio-loader.php'), { force: true });

	const quote = (s) => "'" + s.replace(/'/g, "'\\''") + "'";
	const wp = path.join(dir, 'wp-copy');
	const ini = [...PHP_ARGS, '-d', 'sendmail_path=/usr/bin/true', '-d', 'memory_limit=512M'];
	fs.writeFileSync(wp, `#!/bin/sh\nexec ${[PHP, ...ini, '-d', 'display_errors=stderr', WP_PHAR, '--path=' + dir].map(quote).join(' ')} "$@"\n`, { mode: 0o755 });
	const router = path.join(dir, 'router-copy.php');
	fs.writeFileSync(router, `<?php
$path = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$file = __DIR__ . $path;
if ( false === strpos( $path, '..' ) && is_dir( $file ) && is_file( rtrim( $file, '/' ) . '/index.php' ) && '/' !== $path ) {
	if ( '/' !== substr( $path, -1 ) ) {
		header( 'Location: ' . $path . '/', true, 301 );
		return true;
	}
	$file = rtrim( $file, '/' ) . '/index.php';
	$path = rtrim( $path, '/' ) . '/index.php';
}
if ( false === strpos( $path, '..' ) && is_file( $file ) ) {
	if ( '.php' !== substr( $file, -4 ) ) {
		return false;
	}
	$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $path;
	$_SERVER['SCRIPT_FILENAME'] = $file;
	chdir( dirname( $file ) );
	require $file;
	return true;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';
chdir( __DIR__ );
require __DIR__ . '/index.php';
return true;
`);
	const env = { SITE_URL: url, WP_CLI_BIN: wp };
	const wpRun = (...args) => execFileSync(wp, args, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 64 * 1024 * 1024 });

	// Stored address, theme and template pack.
	const theme = setup === 'classic' ? 'buddy-classic' : (process.env.THEME || ['ipsum', 'twentytwentyfour'].find((t) => fs.existsSync(path.join(dir, 'wp-content', 'themes', t))));
	const steps = path.join(dir, 'setup-copy.sh');
	fs.writeFileSync(steps, `set -e
old=$(${quote(PHP)} -r '$d = new PDO( "sqlite:" . $argv[1] ); echo $d->query( "SELECT option_value FROM wp_options WHERE option_name = \\"home\\"" )->fetchColumn();' ${quote(path.join(dir, 'wp-content/database/.ht.sqlite'))})
[ -n "$old" ] && ${quote(wp)} search-replace "$old" ${quote(url)} --all-tables --skip-columns=guid --quiet
${quote(wp)} option update home ${quote(url)} --quiet || true
${quote(wp)} option update siteurl ${quote(url)} --quiet || true
${quote(wp)} theme activate ${theme} --quiet
${quote(wp)} option update _bp_theme_package_id ${setup === 'nouveau' ? 'nouveau' : 'legacy'} --quiet
${quote(wp)} rewrite flush --quiet
`);
	if (await start('sh', [steps], { log }).done) {
		throw new Error('The copy could not be set up, see ' + log);
	}
	// More than one process: WordPress asks its own site too (cron, previews).
	// The JIT takes a third off a page: the SQLite layer parses SQL in PHP.
	start(PHP, [...ini, '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=64M', '-S', 'localhost:' + port, '-t', dir, router], { log: path.join(OUT, name + '.server.log'), cwd: dir, env: { PHP_CLI_SERVER_WORKERS: '4' } });
	for (let i = 0; ; i++) {
		try {
			const response = await fetch(url + '/');
			if (response.ok) {
				break;
			}
		} catch (e) {
			// Not up yet.
		}
		if (i > 60) {
			throw new Error('The copy does not answer at ' + url + ', see ' + log);
		}
		await new Promise((r) => setTimeout(r, 500));
	}
	return { name, setup, dir, plugin, url, env, wpRun };
}

const PLAYWRIGHT = ['node_modules/@playwright/test/cli.js', 'test', '-c', 'tests/e2e/playwright.config.js'];

/** Runs spec files (or file:line) in a copy; returns its tests. */
async function browser(copy, specs, name, extra = [], more = {}) {
	const json = path.join(OUT, name + '.json');
	const args = [...PLAYWRIGHT, ...specs.map((s) => 'specs/' + s), '--reporter=list,json', ...(opt.tier === 'quick' ? ['--grep-invert', '@slow', '--project=desktop', '--project=site'] : []), ...extra];
	const code = await start(process.execPath, args, { log: path.join(OUT, name + '.log'), cwd: copy.plugin, env: { ...copy.env, ...more, PLAYWRIGHT_JSON_OUTPUT_NAME: json } }).done;
	const tests = [];
	const walk = (suite, file) => {
		for (const spec of suite.specs || []) {
			for (const test of spec.tests) {
				const result = test.results[test.results.length - 1] || {};
				tests.push({ file: path.basename(spec.file || file), line: spec.line, title: spec.title, project: test.projectName, status: test.status === 'skipped' ? 'skipped' : (test.status === 'expected' ? 'passed' : (result.status ? 'failed' : 'not run')), ms: result.duration || 0, error: ((result.error && result.error.message) || '').replace(/\x1b\[[0-9;]*m/g, '').split('\n').slice(0, 6).join('\n') });
			}
		}
		(suite.suites || []).forEach((s) => walk(s, suite.file || file));
	};
	let data = null;
	try {
		data = JSON.parse(fs.readFileSync(json, 'utf8'));
		data.suites.forEach((s) => walk(s, s.file));
	} catch (e) {
		// Reported below.
	}
	if (!data || (code && !tests.some((t) => t.status === 'failed'))) {
		tests.push({ file: name, title: 'the run itself (see ' + name + '.log)', project: '', status: 'failed', ms: 0, error: 'Playwright stopped with ' + code });
	}
	// What the page showed when a test failed: the copy is deleted at the end.
	const shown = path.join(copy.plugin, 'test-results', 'e2e');
	if (tests.some((t) => t.status === 'failed') && fs.existsSync(shown)) {
		fs.cpSync(shown, path.join(OUT, name + '.failed'), { recursive: true });
	}
	return tests;
}

const TIMINGS = path.join(REPO, 'tests', 'e2e', 'timings.json');
const timings = fs.existsSync(TIMINGS) ? JSON.parse(fs.readFileSync(TIMINGS, 'utf8')) : {};

const weight = (s) => timings[s] || 4 * (fs.readFileSync(path.join(REPO, 'tests/e2e/specs', s), 'utf8').match(/^\s*test\(/gm) || ['']).length;

/** Divides the spec files over n groups: the longest first, each to the shortest group. */
function divide(specs, n) {
	const groups = Array.from({ length: Math.min(n, specs.length) }, () => ({ specs: [], time: 0 }));
	for (const spec of [...specs].sort((a, b) => weight(b) - weight(a))) {
		const group = groups.reduce((a, b) => (b.time < a.time ? b : a));
		group.specs.push(spec);
		group.time += weight(spec);
	}
	return groups;
}

const minutes = (ms) => (ms / 60000).toFixed(1) + ' min';

async function main() {
	const wanted = list(opt.specs);
	const specs = fs.readdirSync(path.join(REPO, 'tests/e2e/specs')).filter((f) => f.endsWith('.spec.js') && (!wanted.length || wanted.some((w) => f.startsWith(w))));
	const others = ['integration', 'http'].filter((p) => parts.includes(p) && !wanted.length);
	const MAX_COPIES = 4;
	if (Number(opt.copies) > MAX_COPIES) {
		console.log(`--copies=${opt.copies}: at most ${MAX_COPIES} browser copies run at once; using ${MAX_COPIES}.`);
	}
	const total = Math.max(setups.length, Math.min(MAX_COPIES, Number(opt.copies) || MAX_COPIES));
	const jobs = [];
	if (parts.includes('e2e')) {
		// The specs of the project "site" (playwright.config.js) once.
		const once = /^(buddyboss-theme|no-buddypress|settings|photos-gone)\.spec\.js$/;
		const share = setups.map((setup) => {
			const own = specs.filter((s) => !once.test(s) || setup === (setups.includes('legacy') ? 'legacy' : setups[0]));
			return { setup, specs: own, time: own.reduce((sum, s) => sum + weight(s), 0), copies: 1 };
		}).filter((s) => s.specs.length);
		for (let i = share.length; i < total; i++) {
			share.reduce((a, b) => (b.time / b.copies > a.time / a.copies ? b : a)).copies++;
		}
		for (const { setup, specs: own, copies } of share) {
			divide(own, copies).forEach((group, i) => jobs.push({ name: setup + '-' + (i + 1), setup, specs: group.specs }));
		}
	}
	others.forEach((part) => jobs.push({ name: part, setup: 'legacy', part }));
	console.log(`${jobs.length} copies of ${SITE}: ${setups.join(', ')} (${opt.tier} tier)${others.length ? ', ' + others.join(', ') : ''}. Logs: ${OUT}`);

	const results = [];
	const work = jobs.map(async (job) => {
		const copy = await makeCopy(job.name, job.setup);
		job.copy = copy;
		const begin = Date.now();
		if (job.part) {
			const script = job.part === 'integration' ? 'tests/integration/run.sh' : 'tests/http/run.sh';
			job.code = await start('sh', [script], { log: path.join(OUT, job.name + '.log'), cwd: copy.plugin, env: copy.env }).done;
			console.log(`  ${job.name}: ${job.code ? 'FAILED' : 'passed'} (${minutes(Date.now() - begin)})`);
			return;
		}
		job.tests = await browser(copy, job.specs, job.name, [], { E2E_TRACE: 'off' });
		const bad = job.tests.filter((t) => t.status === 'failed').length;
		console.log(`  ${job.name}: ${job.tests.filter((t) => t.status === 'passed').length} passed${bad ? `, ${bad} to run again alone` : ''} (${minutes(Date.now() - begin)})`);
	});
	const settled = await Promise.allSettled(work);
	settled.forEach((s, i) => {
		if (s.status === 'rejected') {
			jobs[i].broken = s.reason.message;
		}
	});

	// Failures again, alone: a real one fails again, a wait that was too short for a busy machine does not.
	for (const job of jobs) {
		for (const test of (job.tests || []).filter((t) => t.status === 'failed' && t.line)) {
			const again = await browser(job.copy, [test.file + ':' + test.line], job.name + '.again-' + test.file.replace('.spec.js', '') + '-' + test.line + '-' + test.project, ['--project=' + test.project]);
			test.alone = again.length > 0 && again.every((t) => t.status === 'passed');
		}
	}

	let failed = false;
	console.log('\nSetup       Passed  Failed  Passed only alone  Skipped  Not run');
	for (const setup of parts.includes('e2e') ? setups : []) {
		const tests = jobs.filter((j) => j.setup === setup && j.tests).flatMap((j) => j.tests);
		const count = (f) => String(tests.filter(f).length);
		const bad = tests.filter((t) => (t.status === 'failed' && !t.alone) || t.status === 'not run');
		failed = failed || bad.length > 0;
		console.log(`${setup.padEnd(12)}${count((t) => t.status === 'passed').padEnd(8)}${count((t) => t.status === 'failed' && !t.alone).padEnd(8)}${count((t) => t.alone).padEnd(19)}${count((t) => t.status === 'skipped').padEnd(9)}${count((t) => t.status === 'not run')}`);
		for (const t of tests.filter((x) => x.status === 'failed')) {
			results.push(`${t.alone ? 'passed alone' : 'FAILED'}  ${setup} [${t.project}] ${t.file}:${t.line || ''} ${t.title}\n    ${t.error.replace(/\n/g, '\n    ')}`);
		}
	}
	for (const job of jobs) {
		if (job.broken) {
			failed = true;
			results.push(`FAILED  ${job.name}: ${job.broken}`);
		} else if (job.part && job.code) {
			failed = true;
			const tail = fs.readFileSync(path.join(OUT, job.name + '.log'), 'utf8').split('\n').filter((l) => /FAIL|Fatal|Error/i.test(l)).slice(0, 10).join('\n    ');
			results.push(`FAILED  ${job.name} (see ${job.name}.log)\n    ${tail}`);
		}
		const debug = job.copy && path.join(job.copy.dir, 'wp-content', 'debug.log');
		if (debug && fs.existsSync(debug) && fs.statSync(debug).size) {
			fs.copyFileSync(debug, path.join(OUT, job.name + '.debug.log'));
			results.push(`note  ${job.name}: PHP wrote ${fs.statSync(debug).size} bytes to debug.log (${job.name}.debug.log)`);
		}
		// Traces and pictures of failures.
		const traces = job.copy && path.join(job.copy.plugin, 'test-results', 'e2e');
		if (traces && (job.tests || []).some((t) => t.status === 'failed') && fs.existsSync(traces)) {
			fs.cpSync(traces, path.join(OUT, job.name + '.traces'), { recursive: true });
		}
	}
	console.log(results.length ? '\n' + results.join('\n') : '');

	if (opt['save-timings']) {
		// The average of the setups a spec ran in.
		const sums = {};
		for (const job of jobs.filter((j) => j.tests)) {
			const ran = (spec) => jobs.filter((j) => j.specs && j.specs.includes(spec)).length;
			job.tests.forEach((t) => {
				sums[t.file] = (sums[t.file] || 0) + t.ms / 1000 / (ran(t.file) || 1);
			});
		}
		fs.writeFileSync(TIMINGS, JSON.stringify(Object.fromEntries(Object.keys(sums).sort().map((k) => [k, Math.round(sums[k])])), null, '\t') + '\n');
	}
	console.log(`${failed ? 'FAILED' : 'PASS'} in ${minutes(Date.now() - started)}`);
	return failed ? 1 : 0;
}

main().then((code) => {
	cleanUp();
	process.exit(code);
}, (e) => {
	console.error(e);
	cleanUp();
	process.exit(1);
});
