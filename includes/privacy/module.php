<?php
/**
 * Block and Mute's registration in the module registry (roadmap PRV-03,
 * PRV-04; developer notes in docs/features/privacy.md).
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

communitykit_register_module(
	'privacy',
	array(
		'label'        => function () {
			return __( 'Block and Mute', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'Members can block other members (neither sees nor reaches the other any more) and mute them (their posts no longer show). Members review and undo both under their Settings.', 'communitykit-for-buddypress' );
		},
		'summary'      => function () {
			return __( 'Members block other members, or mute them so that their posts no longer show.', 'communitykit-for-buddypress' );
		},
		'group'        => 'safety',
		'group_order'  => 40,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements();
		},
		'settings'     => array(
			// Whether members are offered "Mute" (Block is always offered).
			'privacy_mute' => array(
				'default' => true,
				'since'   => '1.5.0',
			),
		),
		'tab'          => array(
			'id'     => 'privacy',
			'order'  => 60,
			'render' => 'communitykit_privacy_render_tab',
		),
		// The functions are loaded whenever BuddyPress is active (the settings
		// tab and the tests use them); the enforcement and the screens only
		// while the module is active. While it is off, the block and mute rows
		// are kept but the gates no longer read them.
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/privacy/privacy-functions.php';
			if ( $active ) {
				require_once COMMUNITYKIT_DIR . 'includes/privacy/privacy-enforce.php';
				require_once COMMUNITYKIT_DIR . 'includes/privacy/privacy-screens.php';
				communitykit_privacy_setup();
			}
			// Asks again on each read, so a switch made during the request
			// (the tests, a settings save) counts at once.
			add_filter( 'communitykit_visibility_member_relations', 'communitykit_privacy_relations_off', 1 );
		},
		'load_order'   => 50,
	)
);

/**
 * The Block and Mute tab of the settings page: whether Mute is offered.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function communitykit_privacy_render_tab( $module ) {
	$settings = communitykit_get_settings();
	$name     = COMMUNITYKIT_SETTINGS_OPTION . '[privacy_mute]';
	?>
	<div class="communitykit-admin-stack">
		<?php CommunityKit_Settings::render_module_status( $module ); ?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php settings_fields( CommunityKit_Settings::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( COMMUNITYKIT_SETTINGS_OPTION . '[_tab]' ); ?>" value="privacy" />
			<section class="communitykit-admin-card" id="communitykit-privacy-settings" aria-labelledby="communitykit-admin-privacy-title">
				<h2 id="communitykit-admin-privacy-title"><?php esc_html_e( 'Settings', 'communitykit-for-buddypress' ); ?></h2>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'Members block and mute others from a member\'s profile and the members directory, and review both under Settings on their profile.', 'communitykit-for-buddypress' ); ?></p>
				<div class="communitykit-admin-feature communitykit-admin-photos-field">
					<div>
						<h3 id="communitykit-privacy-mute-label"><?php esc_html_e( 'Offer Mute', 'communitykit-for-buddypress' ); ?></h3>
						<p class="communitykit-admin-muted" id="communitykit-privacy-mute-description"><?php esc_html_e( 'Members can mute others: their posts no longer show to the member who muted them, and they notice nothing. Mutes already made stay in force while this is off.', 'communitykit-for-buddypress' ); ?></p>
					</div>
					<label class="communitykit-admin-switch" for="communitykit-privacy-mute">
						<input type="checkbox" id="communitykit-privacy-mute" name="<?php echo esc_attr( $name ); ?>" value="1" aria-labelledby="communitykit-privacy-mute-label" aria-describedby="communitykit-privacy-mute-description" <?php checked( ! empty( $settings['privacy_mute'] ) ); ?> />
						<span class="communitykit-admin-switch-text communitykit-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'communitykit-for-buddypress' ); ?></span>
						<span class="communitykit-admin-switch-text communitykit-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'communitykit-for-buddypress' ); ?></span>
					</label>
				</div>
				<div class="communitykit-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'communitykit-for-buddypress' ); ?></h3>
					<ul class="communitykit-admin-facts">
						<li><?php esc_html_e( 'A block works both ways: neither member sees the other\'s posts, profile or name in lists, and neither can message, befriend, mention, tag or invite the other. Their friendship ends. Nobody is told.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'Site moderators cannot be blocked or muted, and always see everyone.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'Switching the module off keeps every block and mute; they apply again when it is switched back on.', 'communitykit-for-buddypress' ); ?></li>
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
