// Installs and removes the test bridge (lib/bridge.php), which runs the
// php() snippets and the WP-CLI commands of lib/wp.js inside an HTTP request
// to the site instead of a WP-CLI start: about 0.05 s a call instead of 1 s
// on WordPress Studio.
//
// - installBridge() (global setup, first) removes a bridge that a killed run
//   left behind, makes a random token for this run, copies bridge.php into
//   the site's wp-content/mu-plugins/ with the token's SHA-256 and an
//   expiry written in, saves the token in a file outside the web root (the
//   system temp folder, readable by this user only) and passes it to the
//   workers in BC_E2E_BRIDGE. It then checks the bridge answers; if not
//   (another environment type, another mu-plugins folder), it removes it
//   again and the run uses WP-CLI, only slower.
// - removeBridge() (global teardown) removes the mu-plugin and the token.
//
// The file is the same in Buddy Classic and Buddy Extras; keep the
// two copies in step.

import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { SITE_URL, php } from './wp.js';

const here = path.dirname(fileURLToPath(import.meta.url));
const SOURCE = path.join(here, 'bridge.php');
// The repo is wp-content/themes/<theme> or wp-content/plugins/<plugin>.
const MU_DIR = path.resolve(here, '../../../../../mu-plugins');
const TARGET = path.join(MU_DIR, 'bc-e2e-bridge.php');
// Outside the web root; one per site.
const TOKEN_FILE = path.join(os.tmpdir(), 'bc-e2e-bridge-' + crypto.createHash('sha1').update(MU_DIR).digest('hex').slice(0, 12) + '.json');
// A bridge left behind stops answering after this long.
const LIFETIME = 12 * 3600;

/** Removes the bridge and its token file, if there. Returns whether there was one. */
export function removeBridge() {
	const there = fs.existsSync(TARGET);
	fs.rmSync(TARGET, { force: true });
	fs.rmSync(TOKEN_FILE, { force: true });
	delete process.env.BC_E2E_BRIDGE;
	return there;
}

/**
 * Installs the bridge for this run and checks it answers. Returns the time
 * of one call in ms, or 0 when the run uses WP-CLI.
 *
 * @returns {number}
 */
export function installBridge() {
	if (removeBridge()) {
		console.log('Removed the test bridge a stopped run left behind.');
	}
	if (process.env.E2E_BRIDGE === '0' || !fs.existsSync(path.join(MU_DIR, '..', 'plugins'))) {
		return 0;
	}
	const token = crypto.randomBytes(32).toString('hex');
	const hash = crypto.createHash('sha256').update(token).digest('hex');
	const expires = Math.floor(Date.now() / 1000) + LIFETIME;
	const code = fs.readFileSync(SOURCE, 'utf8')
		.replace(/^ \* Bridge token SHA-256: .*$/m, ' * Bridge token SHA-256: ' + hash)
		.replace(/^ \* Bridge expires: .*$/m, ' * Bridge expires: ' + expires);
	if (!code.includes(hash) || !code.includes(String(expires))) {
		throw new Error(SOURCE + ' has no place for the token');
	}
	fs.mkdirSync(MU_DIR, { recursive: true });
	fs.writeFileSync(TOKEN_FILE, JSON.stringify({ token, site: SITE_URL, file: TARGET }), { mode: 0o600 });
	fs.writeFileSync(TARGET, code);
	process.env.BC_E2E_BRIDGE = token;
	try {
		const start = Date.now();
		if (php('return 2 + 2;') !== 4) {
			throw new Error('wrong answer');
		}
		return Math.max(1, Date.now() - start);
	} catch (e) {
		removeBridge();
		console.log('The test bridge does not answer (' + e.message.split('\n')[0] + '); the run uses WP-CLI.');
		return 0;
	}
}
