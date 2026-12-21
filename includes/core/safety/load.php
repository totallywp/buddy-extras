<?php
/**
 * Shared layer "safety": see docs/foundation/safety.md, "Warnings,
 * suspensions and the log".
 *
 * What the safety tools stand on, loaded whenever BuddyPress is active, also
 * with every module off and without Buddy Extras Pro: a suspension that runs
 * keeps running when Reporting and Moderation is switched off or not there,
 * what waits for approval stays closed, and personal data must work then too.
 * Warning and suspending members, reports, and making posts wait or
 * refusing them are Pro's; approving what waits is here, so that it can be
 * published without Pro too.
 *
 * | File | What |
 * | --- | --- |
 * | class-buddy-extras-safety-schema.php | The two tables |
 * | class-buddy-extras-member-actions.php | Rows of warnings and suspensions |
 * | class-buddy-extras-moderation-log.php | Lines of the moderation log |
 * | reasons.php | The site's reasons for a report, a warning or a suspension |
 * | members.php | Who may act on whom, names and dates |
 * | suspensions.php | Is this member suspended; lift, end |
 * | warnings.php | The open warning, "I understand" |
 * | notice.php | What the member reads about a warning or a suspension |
 * | log.php | Write to the log, read it, export it, clean it |
 * | personal-data.php | Export, erasure, deleted accounts |
 * | gate.php | Refuses a suspended member's requests |
 * | gate-writes.php | The second line: refuses in the write functions |
 * | gate-ui.php | Leaves out the buttons and forms that would be refused |
 * | tell.php | The notifications and emails to the member |
 * | tell-notice.php | The notice at the top of every page, "I understand" |
 * | tell-page.php | The page of one warning or suspension |
 * | user-screen.php | "Lift the suspension" in wp-admin > Users |
 * | waiting.php | What waits for a moderator goes on waiting, and takes no replies or likes |
 * | waiting-front.php | Its mark, its lines and the buttons that are left |
 * | waiting-publish.php | Approving what waits, and "Publish all" on Tools |
 *
 * The state of now is in user meta (`buddy_extras_suspended`,
 * `buddy_extras_warning_open`), which WordPress has already loaded for the
 * member who is logged in; the tables are the record. What the member is told
 * (the tell files) hooks the actions, as other code can.
 *
 * buddy_extras_member_can_use() (features per role) is in
 * includes/functions.php, next to buddy_extras_is_module_active().
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the layer, before the modules (bp_include, 10) that use it.
 *
 * @since 1.7.0
 * @access private
 */
function buddy_extras_safety_load() {
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/class-buddy-extras-safety-schema.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/class-buddy-extras-member-actions.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/class-buddy-extras-moderation-log.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/reasons.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/members.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/suspensions.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/warnings.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/notice.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/log.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/personal-data.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/gate.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/gate-writes.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/gate-ui.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/tell.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/tell-notice.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/tell-page.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/waiting.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/waiting-front.php';
	require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/waiting-publish.php';
	if ( is_admin() ) {
		require_once BUDDY_EXTRAS_DIR . 'includes/core/safety/user-screen.php';
	}
}
add_action( 'bp_include', 'buddy_extras_safety_load', 5 );
