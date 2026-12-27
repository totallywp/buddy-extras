<?php
/**
 * Member Privacy's registration in the module registry and its settings tab
 * (developer notes in docs/features/member-privacy.md).
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_module(
	'member_privacy',
	array(
		'label'              => function () {
			return __( 'Member Privacy', 'communitykit-for-buddypress' );
		},
		'description'        => function () {
			return __( 'Members decide who can open their profile, send them friend requests and private messages, whether they are in the members list, and whether others see when they were last active.', 'communitykit-for-buddypress' );
		},
		'summary'            => function () {
			return __( 'Members decide who can open their profile, write to them and find them in the members list.', 'communitykit-for-buddypress' );
		},
		'group'              => 'members',
		'group_order'        => 20,
		'edition'            => 'free',
		'default'            => false,
		'experimental'       => true,
		'since'              => '1.6.0',
		'requires'           => function () {
			$missing = communitykit_module_bp_requirements();
			// The page is one of BuddyPress's settings screens.
			if ( ! $missing && function_exists( 'bp_is_active' ) && ! bp_is_active( 'settings' ) ) {
				$missing[] = 'bp-settings';
			}

			return $missing;
		},
		'requirement_labels' => array(
			'bp-settings' => function () {
				return __( 'the Account Settings component of BuddyPress (Settings > BuddyPress > Components)', 'communitykit-for-buddypress' );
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
			'render' => 'communitykit_member_privacy_render_tab',
		),
		// The questions and the checks other code may ask are loaded whenever
		// BuddyPress is active (with the module off they answer "open"); what
		// hooks into BuddyPress only while the module is active.
		'load'               => function ( $active ) {
			$dir = COMMUNITYKIT_DIR . 'includes/member-privacy/';
			require_once $dir . 'member-privacy-functions.php';
			if ( $active ) {
				require_once $dir . 'member-privacy-lists.php';
				require_once $dir . 'member-privacy-profile.php';
				require_once $dir . 'member-privacy-contact.php';
				require_once $dir . 'member-privacy-screen.php';
				communitykit_member_privacy_lists_setup();
				communitykit_member_privacy_profile_setup();
				communitykit_member_privacy_contact_setup();
				communitykit_member_privacy_screen_setup();
			}
		},
		'exporters'          => array(
			'communitykit-member-privacy' => array(
				'exporter_friendly_name' => 'CommunityKit Privacy settings',
				'callback'               => 'communitykit_member_privacy_export',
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
function communitykit_member_privacy_render_tab( $module ) {
	$settings = communitykit_get_settings();
	$fields   = array(
		'profile'  => array( __( 'Members can choose who can open their profile', 'communitykit-for-buddypress' ), __( 'Everyone, logged-in members, or their friends. Others see only the name and the picture.', 'communitykit-for-buddypress' ) ),
		'requests' => array( __( 'Members can choose who can send them friend requests', 'communitykit-for-buddypress' ), __( 'All members, friends of their friends, or nobody. Needs the Friend Connections component of BuddyPress.', 'communitykit-for-buddypress' ) ),
		'messages' => array( __( 'Members can choose who can send them private messages', 'communitykit-for-buddypress' ), __( 'All members, their friends, or nobody. Needs the Private Messaging component of BuddyPress.', 'communitykit-for-buddypress' ) ),
		'listed'   => array( __( 'Members can choose whether they are in the members list', 'communitykit-for-buddypress' ), __( 'A member who is not in it is not found by search or suggested either, except by friends.', 'communitykit-for-buddypress' ) ),
		'active'   => array( __( 'Members can choose whether others see when they were last active', 'communitykit-for-buddypress' ), __( 'A member who hides it comes last in a list ordered by last activity, and is not in “Who\'s online”.', 'communitykit-for-buddypress' ) ),
	);
	?>
	<div class="communitykit-admin-stack">
		<?php CommunityKit_Settings::render_module_status( $module ); ?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php settings_fields( CommunityKit_Settings::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( COMMUNITYKIT_SETTINGS_OPTION . '[_tab]' ); ?>" value="member_privacy" />
			<section class="communitykit-admin-card" id="communitykit-member-privacy-settings" aria-labelledby="communitykit-admin-member-privacy-title">
				<h2 id="communitykit-admin-member-privacy-title"><?php esc_html_e( 'Settings', 'communitykit-for-buddypress' ); ?></h2>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'What members are asked on their own Settings > Privacy page. Until a member changes an answer, everything stays open, as without this module.', 'communitykit-for-buddypress' ); ?></p>
				<?php foreach ( $fields as $question => $text ) : ?>
					<?php $id = 'communitykit-member-privacy-' . $question; ?>
					<div class="communitykit-admin-feature communitykit-admin-photos-field">
						<div>
							<h3 id="<?php echo esc_attr( $id . '-label' ); ?>"><?php echo esc_html( $text[0] ); ?></h3>
							<p class="communitykit-admin-muted" id="<?php echo esc_attr( $id . '-description' ); ?>"><?php echo esc_html( $text[1] ); ?></p>
						</div>
						<label class="communitykit-admin-switch" for="<?php echo esc_attr( $id ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( COMMUNITYKIT_SETTINGS_OPTION . '[member_privacy_' . $question . ']' ); ?>" value="1" aria-labelledby="<?php echo esc_attr( $id . '-label' ); ?>" aria-describedby="<?php echo esc_attr( $id . '-description' ); ?>" <?php checked( ! empty( $settings[ 'member_privacy_' . $question ] ) ); ?> />
							<span class="communitykit-admin-switch-text communitykit-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'communitykit-for-buddypress' ); ?></span>
							<span class="communitykit-admin-switch-text communitykit-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'communitykit-for-buddypress' ); ?></span>
						</label>
					</div>
				<?php endforeach; ?>
				<div class="communitykit-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'communitykit-for-buddypress' ); ?></h3>
					<ul class="communitykit-admin-facts">
						<li><?php esc_html_e( 'Site administrators and moderators always see and reach every member.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'A question that is off is not asked, and answers given earlier no longer count until it is on again. The same goes for the whole module.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'None of this changes who sees a member\'s posts.', 'communitykit-for-buddypress' ); ?></li>
					</ul>
				</div>
			</section>
			<div class="communitykit-admin-savebar">
				<?php submit_button( __( 'Save changes', 'communitykit-for-buddypress' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
	</div>
	<?php
}
