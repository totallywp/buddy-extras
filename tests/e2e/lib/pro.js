// Buddy Extras Pro next to this plugin, for tests of what the two do together.
//
// No code of Pro is in this plugin (docs/pro.md), so a test that needs one of
// its modules asks the site first and skips itself, saying so, without Pro:
//
//   test.skip(!proRuns(), NO_PRO);
//
// What a Pro module does by itself is tested in Pro's own repository.

import { php } from './wp.js';

/** Why a test with a Pro module is skipped. */
export const NO_PRO = 'Buddy Extras Pro is not active on this site';

/** Whether the Pro modules are there (registered, not switched on). */
export const proRuns = () => php('return function_exists( "buddy_extras_pro_modules_missing" ) && ! buddy_extras_pro_modules_missing();');
