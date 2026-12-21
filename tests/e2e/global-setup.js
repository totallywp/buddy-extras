// Checks the site is in its normal state (Buddy Extras and BuddyPress
// active, with the Legacy or the Nouveau template pack: the run tests the
// pack the site uses) and saves the state the tests change, so global
// teardown can restore it.

import { php } from './lib/wp.js';
import fs from 'node:fs';
import { STATE_FILE, featureModulesOn, restoreOwnerState, saveState } from './lib/state.js';
import { sweepTestData } from './lib/data.js';
import { expectSite } from './lib/site-watch.js';
import { installBridge, removeBridge } from './lib/bridge.js';
import { clearTraces, noteTraces } from './lib/traces.js';

export default async function globalSetup() {
	// First: everything below already goes through the bridge. It also
	// removes a bridge that a killed run left in mu-plugins.
	const ms = installBridge();
	console.log(ms ? `Test bridge installed (a call took ${ms} ms).` : 'Test bridge not used: WP-CLI for every call.');
	try {
		// A state file left behind means the previous run was killed before its
		// teardown: put the site back first, so its leftovers are not saved as
		// the normal state.
		if (fs.existsSync(STATE_FILE)) {
			console.log('The previous run did not finish; restoring the state it saved.');
			restoreOwnerState();
		}
		const removed = sweepTestData();
		if (Object.values(removed).some(Boolean)) {
			console.log('Removed leftover test data: ' + JSON.stringify(removed));
		}
		const env = php(
			`return array(
				'bp' => function_exists( 'buddypress' ),
				'pack' => function_exists( 'bp_get_theme_package_id' ) ? bp_get_theme_package_id() : '',
				'extras' => defined( 'BUDDY_EXTRAS_VERSION' ),
				'friends' => function_exists( 'bp_is_active' ) && bp_is_active( 'friends' ),
			);`
		);
		const problems = [];
		if (!env.extras) {
			problems.push('Buddy Extras must be active');
		}
		if (!env.bp || !['legacy', 'nouveau'].includes(env.pack)) {
			problems.push('BuddyPress with the Legacy or the Nouveau template pack must be active');
		}
		if (!env.friends) {
			problems.push('the BuddyPress Friend Connections component must be active');
		}
		if (problems.length) {
			throw new Error('The site is not in its normal state (a previous run may have stopped half-way): ' + problems.join('; '));
		}
		console.log(`BuddyPress template pack: ${env.pack}.`);
		// What a killed run left goes first, or it would count as the site's.
		clearTraces();
		noteTraces();
		// Saves the owner's state and starts from the default switches:
		// every feature module off, each spec switches on what it needs.
		const state = saveState();
		const on = featureModulesOn(state.owner);
		if (on.length) {
			console.log(`Feature modules switched off for the run (put back afterwards): ${on.join(', ')}.`);
		}
		// Tests compare against this after a failure (lib/site-watch.js).
		expectSite();
	} catch (e) {
		// Teardown does not run after a failed setup.
		removeBridge();
		throw e;
	}
}
