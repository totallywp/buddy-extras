<?php
/**
 * Member Privacy's registration in the module registry and its settings tab
 * (developer notes in docs/features/member-privacy.md).
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package Buddy_Extras
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

buddy_extras_register_module(
	'member_privacy',
	array(
		'label'              => function () {
			return __( 'Member Privacy', 'buddy-extras' );
		},
		'description'        => function () {
			return __( 'Members decide who can open their profile, send them friend requests and private messages, whether they are in the members list, and whether others see when they were last active.', 'buddy-extras' );
		},
		'summary'            => function () {
			return __( 'Members decide who can open their profile, write to them and find them in the members list.', 'buddy-extras' );
		},
		'group'              => 'members',
		'group_order'        => 20,
		'edition'            => 'free',
		'default'            => false,
		'experimental'       => true,
		'since'              => '1.6.0',
		'requires'           => function () {
			$missing = buddy_extras_module_bp_requirements();
			// The page is one of BuddyPress's settings screens.
			if ( ! $missing && function_exists( 'bp_is_active' ) && ! bp_is_active( 'settings' ) ) {
				$missing[] = 'bp-settings';
			}

			return $missing;
		},
		'requirement_labels' => array(
			'bp-settings' => function () {
				return __( 'the Account Settings component of BuddyPress (Settings > BuddyPress > Components)', 'buddy-extras' );
			},
		),
		// One per question: whether members are asked it (and held to it).
		'settings'           => array(
			'member_privacy_profile'  => array( 'default' => true ),
			'member_privacy_requests' => array( 'default' => true ),
			'member_privacy_messages' => array( 'default' => true ),
			'member_privacy_listed'   => array( 'default' => true ),
			'member_privacy_active'   => array( 'default' => true ),
		),
		'tab'                => array(
			'id'     => 'member_privacy',
			'order'  => 60,
			'render' => 'buddy_extras_member_privacy_render_tab',
		),
		// The questions and the checks other code may ask are loaded whenever
		// BuddyPress is active (with the module off they answer "open"); what
		// hooks into BuddyPress only while the module is active.
		'load'               => function ( $active ) {
			$dir = BUDDY_EXTRAS_DIR . 'includes/member-privacy/';
			require_once $dir . 'member-privacy-functions.php';
			if ( $active ) {
				require_once $dir . 'member-privacy-lists.php';
				require_once $dir . 'member-privacy-profile.php';
				require_once $dir . 'member-privacy-contact.php';
				require_once $dir . 'member-privacy-screen.php';
				buddy_extras_member_privacy_lists_setup();
				buddy_extras_member_privacy_profile_setup();
				buddy_extras_member_privacy_contact_setup();
				buddy_extras_member_privacy_screen_setup();
			}
		},
		'exporters'          => array(
			'buddy-extras-member-privacy' => array(
				'exporter_friendly_name' => 'Buddy Extras Privacy settings',
				'callback'               => 'buddy_extras_member_privacy_export',
			),
		),
	)
);

/**
 * Prints the Member Privacy settings tab: one switch per question.
 *
 * @since 1.6.0
 *
 * @param string $module Module id.
 */
function buddy_extras_member_privacy_render_tab( $module ) {
	$settings = buddy_extras_get_settings();
	$fields   = array(
		'profile'  => array( __( 'Members can choose who can open their profile', 'buddy-extras' ), __( 'Everyone, logged-in members, or their friends. Others see only the name and the picture.', 'buddy-extras' ) ),
		'requests' => array( __( 'Members can choose who can send them friend requests', 'buddy-extras' ), __( 'All members, friends of their friends, or nobody. Needs the Friend Connections component of BuddyPress.', 'buddy-extras' ) ),
		'messages' => array( __( 'Members can choose who can send them private messages', 'buddy-extras' ), __( 'All members, their friends, or nobody. Needs the Private Messaging component of BuddyPress.', 'buddy-extras' ) ),
		'listed'   => array( __( 'Members can choose whether they are in the members list', 'buddy-extras' ), __( 'A member who is not in it is not found by search or suggested either, except by friends.', 'buddy-extras' ) ),
		'active'   => array( __( 'Members can choose whether others see when they were last active', 'buddy-extras' ), __( 'A member who hides it comes last in a list ordered by last activity, and is not in “Who\'s online”.', 'buddy-extras' ) ),
	);
	?>
	<div class="buddy-extras-admin-stack">
		<?php Buddy_Extras_Settings::render_module_status( $module ); ?>
		<form class="buddy-extras-admin-main" action="options.php" method="post">
			<?php settings_fields( Buddy_Extras_Settings::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( BUDDY_EXTRAS_SETTINGS_OPTION . '[_tab]' ); ?>" value="member_privacy" />
			<section class="buddy-extras-admin-card" id="buddy-extras-member-privacy-settings" aria-labelledby="buddy-extras-admin-member-privacy-title">
				<h2 id="buddy-extras-admin-member-privacy-title"><?php esc_html_e( 'Settings', 'buddy-extras' ); ?></h2>
				<p class="buddy-extras-admin-muted"><?php esc_html_e( 'What members are asked on their own Settings > Privacy page. Until a member changes an answer, everything stays open, as without this module.', 'buddy-extras' ); ?></p>
				<?php foreach ( $fields as $question => $text ) : ?>
					<?php $id = 'buddy-extras-member-privacy-' . $question; ?>
					<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field">
						<div>
							<h3 id="<?php echo esc_attr( $id . '-label' ); ?>"><?php echo esc_html( $text[0] ); ?></h3>
							<p class="buddy-extras-admin-muted" id="<?php echo esc_attr( $id . '-description' ); ?>"><?php echo esc_html( $text[1] ); ?></p>
						</div>
						<label class="buddy-extras-admin-switch" for="<?php echo esc_attr( $id ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( BUDDY_EXTRAS_SETTINGS_OPTION . '[member_privacy_' . $question . ']' ); ?>" value="1" aria-labelledby="<?php echo esc_attr( $id . '-label' ); ?>" aria-describedby="<?php echo esc_attr( $id . '-description' ); ?>" <?php checked( ! empty( $settings[ 'member_privacy_' . $question ] ) ); ?> />
							<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'buddy-extras' ); ?></span>
							<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'buddy-extras' ); ?></span>
						</label>
					</div>
				<?php endforeach; ?>
				<div class="buddy-extras-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'buddy-extras' ); ?></h3>
					<ul class="buddy-extras-admin-facts">
						<li><?php esc_html_e( 'Site administrators and moderators always see and reach every member.', 'buddy-extras' ); ?></li>
						<li><?php esc_html_e( 'A question that is off is not asked, and answers given earlier no longer count until it is on again. The same goes for the whole module.', 'buddy-extras' ); ?></li>
						<li><?php esc_html_e( 'None of this changes who sees a member\'s posts.', 'buddy-extras' ); ?></li>
					</ul>
				</div>
			</section>
			<div class="buddy-extras-admin-savebar">
				<?php submit_button( __( 'Save changes', 'buddy-extras' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
	</div>
	<?php
}
