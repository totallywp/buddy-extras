// The module registry (includes/core/modules/, docs/foundation/modules.md)
// seen from the settings page: a module that another plugin registers on
// buddy_extras_register_modules (here a test-only must-use plugin, written
// for the test and removed after it) shows on Features in the group "More"
// with its switch and its "Experimental" mark, is off by default, is switched
// on and off like the built-in modules, then has an entry in the menu after
// theirs and a page with its title and its own markup; once the plugin is
// gone, so are its row and its entry, and the built-in modules are as before.

import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../lib/fixtures.js';
import { REPO_DIR, cookiesFor, php } from '../lib/wp.js';
import { restoreState } from '../lib/state.js';

const URL = '/wp-admin/options-general.php?page=buddy-extras';
const MU_FILE = path.resolve(REPO_DIR, '../../mu-plugins/bx-e2e-core-modules.php');

// A module as another plugin would register it: experimental, one setting,
// its own page.
const MU_PLUGIN = `<?php
/**
 * Test-only module for tests/e2e/specs/core-modules.spec.js, which writes
 * and removes this file. Local sites only.
 */
defined( 'ABSPATH' ) || exit;
if ( 'local' !== wp_get_environment_type() ) {
	return;
}
add_action(
	'buddy_extras_register_modules',
	function () {
		buddy_extras_register_module(
			'e2e_lab',
			array(
				'label'        => function () { return 'E2E Lab'; },
				'description'  => function () { return 'A module that only the end-to-end tests register.'; },
				'experimental' => true,
				'settings'     => array( 'e2e_lab_greeting' => array( 'default' => 'Hello from the lab' ) ),
				'tab'          => array(
					'id'     => 'e2e-lab',
					'order'  => 60,
					'render' => function ( $module ) {
						echo '<div class="buddy-extras-admin-stack">';
						Buddy_Extras_Settings::render_module_status( $module );
						echo '<p id="e2e-lab-greeting">' . esc_html( (string) buddy_extras_get_setting( 'e2e_lab_greeting' ) ) . '</p>';
						echo '</div>';
					},
				),
			)
		);
	}
);
`;

const settings = () => php('return buddy_extras_get_settings();');

function removePlugin() {
	if (fs.existsSync(MU_FILE)) {
		fs.unlinkSync(MU_FILE);
	}
}

test.afterAll(() => {
	removePlugin();
	restoreState();
});

async function save(page, on) {
	await page.goto(URL);
	const row = page.locator('.buddy-extras-admin-feature', { has: page.locator('#buddy-extras-e2e_lab') });
	await page.locator('#buddy-extras-e2e_lab').setChecked(on);
	await expect(row.locator('.buddy-extras-admin-switch-text:visible')).toHaveText(on ? 'On' : 'Off');
	await page.locator('#submit').click();
	await expect(page.locator('#setting-error-settings_updated, .notice-success, .updated').first()).toBeVisible();
	await expect(page.locator('#buddy-extras-e2e_lab')).toBeChecked({ checked: on });
}

test('a module another plugin registers: its switch, "Experimental" mark and page, and gone with the plugin', async ({ context, page }) => {
	await context.addCookies(cookiesFor(1));
	const before = settings();
	const nav = page.getByRole('navigation', { name: 'Buddy Extras settings' });

	// What the plugin itself shows first: the built-in modules, then the
	// feature modules of includes/ (each with its row, maybe a page and an
	// "Experimental" mark), so the test holds as modules are added. Without
	// Buddy Extras Pro its modules stand in a card of their own, after them.
	await page.goto(URL);
	const baseRows = await page.locator('.buddy-extras-admin-feature:not([data-pro-module])').count();
	const baseExperimental = await page.locator('.buddy-extras-admin-experimental').count();
	const baseTabs = await nav.getByRole('link').allTextContents();
	expect(baseRows).toBeGreaterThanOrEqual(5);
	expect(baseTabs.map((t) => t.trim()).slice(-1)).toEqual(['Tools']);
	await expect(page.getByRole('heading', { name: 'More', exact: true })).toHaveCount(0);

	fs.writeFileSync(MU_FILE, MU_PLUGIN);

	try {
		// Features: its row after the plugin's modules, off, marked Experimental.
		await page.goto(URL);
		const rows = page.locator('.buddy-extras-admin-feature:not([data-pro-module])');
		await expect(rows).toHaveCount(baseRows + 1);
		const row = rows.nth(baseRows);
		await expect(row.locator('h4 label')).toHaveText('E2E Lab');
		await expect(row.locator('.buddy-extras-admin-experimental')).toHaveText('Experimental');
		// No "Free" or "Pro": it is neither.
		await expect(row.locator('.buddy-extras-admin-badge')).toHaveCount(1);
		await expect(page.locator('.buddy-extras-admin-experimental')).toHaveCount(baseExperimental + 1);
		await expect(row).toContainText('A module that only the end-to-end tests register.');
		await expect(page.locator('#buddy-extras-e2e_lab')).not.toBeChecked();
		await expect(page.getByRole('checkbox', { name: 'E2E Lab' })).toHaveAttribute('aria-describedby', 'buddy-extras-e2e_lab-description');
		expect(settings().e2e_lab).toBe(false);

		await expect(page.getByRole('region', { name: 'More', exact: true }).locator('.buddy-extras-admin-feature')).toHaveCount(1);
		// Off: no entry in the menu yet.
		await expect(nav.getByRole('link')).toHaveText(baseTabs);

		// Switched on through Features, without touching the others.
		await save(page, true);
		const on = settings();
		expect(on.e2e_lab).toBe(true);
		for (const key of Object.keys(before)) {
			expect(on[key], key).toEqual(before[key]);
		}
		expect(php('return buddy_extras_is_module_active( "e2e_lab" );')).toBe(true);

		// Its own page, after the plugin's modules, under "More".
		await expect(nav.getByRole('link')).toHaveText([...baseTabs.slice(0, -1), 'E2E Lab', ...baseTabs.slice(-1)]);
		await expect(nav.getByRole('list', { name: 'More', exact: true }).getByRole('link')).toHaveText(['E2E Lab']);
		await row.getByRole('link', { name: 'Settings: E2E Lab' }).click();
		await expect(page).toHaveURL(/tab=e2e-lab/);
		await expect(nav.getByRole('link', { name: 'E2E Lab', exact: true })).toHaveAttribute('aria-current', 'page');
		const status = page.locator('#buddy-extras-admin-e2e-lab-status');
		await expect(status.getByRole('heading', { level: 2 })).toContainText('E2E Lab');
		await expect(status.locator('.buddy-extras-admin-experimental')).toHaveText('Experimental');
		await expect(status.locator('.buddy-extras-admin-badge')).toHaveCount(1);
		await expect(nav.getByRole('link', { name: 'E2E Lab' }).locator('.buddy-extras-admin-badge')).toHaveCount(0);
		await expect(status).toContainText('A module that only the end-to-end tests register.');
		await expect(status.getByRole('link', { name: 'Switch off in Features' })).toHaveAttribute('href', /#buddy-extras-e2e_lab$/);
		await expect(page.locator('#e2e-lab-greeting')).toHaveText('Hello from the lab');

		await save(page, false);
		expect(settings().e2e_lab).toBe(false);
		expect(php('return buddy_extras_is_module_active( "e2e_lab" );')).toBe(false);
	} finally {
		removePlugin();
	}

	// Gone with the plugin: no row, no entry; its address shows Features.
	await page.goto(URL);
	await expect(page.locator('.buddy-extras-admin-feature:not([data-pro-module])')).toHaveCount(baseRows);
	await expect(page.locator('#buddy-extras-e2e_lab')).toHaveCount(0);
	await expect(page.locator('.buddy-extras-admin-experimental')).toHaveCount(baseExperimental);
	await expect(nav.getByRole('link')).toHaveText(baseTabs);
	await page.goto(URL + '&tab=e2e-lab');
	await expect(nav.getByRole('link', { name: 'Features', exact: true })).toHaveAttribute('aria-current', 'page');
	const after = settings();
	expect('e2e_lab' in after).toBe(false);
	expect(after).toEqual(before);
});
