// Saves and restores the site state the tests change: the active theme and
// plugins, the CommunityKit settings, the widgets (a theme switch
// moves them) and what Buddy Classic noted when it took Slides over. Global setup saves it once per run; global teardown and every
// spec that changes it restore it.
//
// The suite starts from the default module switches, whatever the site has
// on (AGENTS.md): after saving the owner's state, global setup switches every
// feature module (each registered module that is not built in) off. The state
// file keeps both: `options` is the run's starting state, which restoreState()
// puts back between specs, and `owner` is what the site had, which
// restoreOwnerState() puts back at the end (teardown, or the next run's setup
// after a killed run).

import fs from 'node:fs';
import path from 'node:path';
import { REPO_DIR, php } from './wp.js';
import { expectSite } from './site-watch.js';

export const STATE_FILE = path.join(REPO_DIR, 'test-results', 'e2e-state.json');

const OPTIONS = ['template', 'stylesheet', 'active_plugins', 'communitykit_settings', 'sidebars_widgets', 'theme_switched', 'buddy_classic_slides_owned', 'buddy_classic_db_version'];

/** Reads the state from the database. */
export function readState() {
	return php(
		`$o = array(); foreach ( $args as $k ) { $m = new stdClass(); $v = get_option( $k, $m ); $o[ $k ] = $v === $m ? null : $v; }
		return array( 'options' => $o, 'theme_mods' => get_option( 'theme_mods_' . get_option( 'stylesheet' ), null ) );`,
		OPTIONS
	);
}

/**
 * Saves the owner's state to STATE_FILE, then switches every feature module
 * off and records that as the run's starting state.
 *
 * @return {object} The run's starting state.
 */
export function saveState() {
	const owner = readState();
	fs.mkdirSync(path.dirname(STATE_FILE), { recursive: true });
	// Written first: a run killed between the two writes still restores the owner's switches.
	fs.writeFileSync(STATE_FILE, JSON.stringify({ ...owner, owner }, null, 1));
	const settings = php(
		`$s = get_option( 'communitykit_settings', array() ); $s = is_array( $s ) ? $s : array();
		foreach ( array_diff( array_keys( communitykit_registered_modules() ), communitykit_builtin_module_ids() ) as $id ) { $s[ $id ] = false; }
		update_option( 'communitykit_settings', $s );
		return $s;`
	);
	const state = { options: { ...owner.options, communitykit_settings: settings }, theme_mods: owner.theme_mods, owner };
	fs.writeFileSync(STATE_FILE, JSON.stringify(state, null, 1));
	return state;
}

/**
 * The feature modules switched on in a state's settings (for the log).
 *
 * @param {object} state A state from readState().
 * @return {string[]}
 */
export function featureModulesOn(state) {
	const settings = state?.options?.communitykit_settings || {};
	const ids = php('return array_values( array_diff( array_keys( communitykit_registered_modules() ), communitykit_builtin_module_ids() ) );');
	return ids.filter((id) => settings[id] && settings[id] !== '0');
}

/**
 * Restores the saved state. Themes and plugins are switched by option,
 * without running activation hooks (they ran when the state was first
 * reached).
 */
export function restoreState() {
	if (!fs.existsSync(STATE_FILE)) {
		return;
	}
	writeState(JSON.parse(fs.readFileSync(STATE_FILE, 'utf8')));
}

/**
 * Restores the state the site had before the run (the owner's module
 * switches included). A state file written before the owner's copy existed
 * holds only that state.
 */
export function restoreOwnerState() {
	if (!fs.existsSync(STATE_FILE)) {
		return;
	}
	const state = JSON.parse(fs.readFileSync(STATE_FILE, 'utf8'));
	writeState(state.owner || state);
}

/**
 * Writes a saved state to the database.
 *
 * @param {object} state A state from readState().
 */
function writeState(state) {
	php(
		`foreach ( $args['options'] as $k => $v ) { if ( null === $v ) { delete_option( $k ); } else { update_option( $k, $v ); } }
		$mods = 'theme_mods_' . $args['options']['stylesheet'];
		if ( null === $args['theme_mods'] ) { delete_option( $mods ); } else { update_option( $mods, $args['theme_mods'] ); }
		wp_cache_flush();
		return true;`,
		state
	);
	// The theme may have changed back: that is the run's own doing.
	expectSite();
}

/**
 * Activates a theme with WP-CLI (so its switch hooks run, as on the Themes
 * screen). Restore with restoreState().
 *
 * @param {string} slug Theme folder.
 */
export function activateTheme(slug) {
	php('switch_theme( $args ); return get_stylesheet();', slug);
	// A theme switch by the run itself, not by someone else.
	expectSite();
}
