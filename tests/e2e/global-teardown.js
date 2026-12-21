// Restores the state saved by global setup (theme, plugins, settings, the
// owner's module switches) and
// removes leftover test data, whatever happened in the run.

import fs from 'node:fs';
import { STATE_FILE, restoreOwnerState } from './lib/state.js';
import { sweepTestData } from './lib/data.js';
import { forgetSite, siteChanged } from './lib/site-watch.js';
import { removeBridge } from './lib/bridge.js';
import { clearTraces } from './lib/traces.js';

export default async function globalTeardown() {
	const changed = siteChanged();
	if (changed) {
		console.log('\n' + changed + '\n');
	}
	try {
		// The owner's state, their module switches included.
		restoreOwnerState();
		// Done: the next run's setup must not restore this state again.
		fs.rmSync(STATE_FILE, { force: true });
		forgetSite();
	} finally {
		try {
			const removed = sweepTestData();
			if (Object.values(removed).some(Boolean)) {
				console.log('Removed leftover test data: ' + JSON.stringify(removed));
			}
			// After the members are gone: what they left with others.
			clearTraces();
		} finally {
			// Last, whatever happened: the site keeps no bridge.
			removeBridge();
		}
	}
}
