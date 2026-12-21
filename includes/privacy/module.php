<?php
/**
 * Block and Mute's registration in the module registry (roadmap PRV-03,
 * PRV-04; developer notes in docs/features/privacy.md).
 *
 * Loaded by the registry (includes/core/modules/registry.php) on its first
 * read, also from uninstall.php without the plugin: only callables here.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

buddy_extras_register_module(
	'privacy',
	array(
		'label'        => function () {
			return __( 'Block and Mute', 'buddy-extras' );
		},
		'description'  => function () {
			return __( 'Members can block other members (neither sees nor reaches the other any more) and mute them (their posts no longer show). Members review and undo both under their Settings.', 'buddy-extras' );
		},
		'summary'      => function () {
			return __( 'Members block other members, or mute them so that their posts no longer show.', 'buddy-extras' );
		},
		'group'        => 'safety',
		'group_order'  => 40,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return buddy_extras_module_bp_requirements();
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
			'render' => 'buddy_extras_privacy_render_tab',
		),
		// The functions are loaded whenever BuddyPress is active (the settings
		// tab and the tests use them); the enforcement and the screens only
		// while the module is active. While it is off, the block and mute rows
		// are kept but the gates no longer read them.
		'load'         => function ( $active ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/privacy/privacy-functions.php';
			if ( $active ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/privacy/privacy-enforce.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/privacy/privacy-screens.php';
				buddy_extras_privacy_setup();
			}
			// Asks again on each read, so a switch made during the request
			// (the tests, a settings save) counts at once.
			add_filter( 'buddy_extras_visibility_member_relations', 'buddy_extras_privacy_relations_off', 1 );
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
function buddy_extras_privacy_render_tab( $module ) {
	$settings = buddy_extras_get_settings();
	$name     = BUDDY_EXTRAS_SETTINGS_OPTION . '[privacy_mute]';
	?>
	<div class="buddy-extras-admin-stack">
		<?php Buddy_Extras_Settings::render_module_status( $module ); ?>
		<form class="buddy-extras-admin-main" action="options.php" method="post">
			<?php settings_fields( Buddy_Extras_Settings::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( BUDDY_EXTRAS_SETTINGS_OPTION . '[_tab]' ); ?>" value="privacy" />
			<section class="buddy-extras-admin-card" id="buddy-extras-privacy-settings" aria-labelledby="buddy-extras-admin-privacy-title">
				<h2 id="buddy-extras-admin-privacy-title"><?php esc_html_e( 'Settings', 'buddy-extras' ); ?></h2>
				<p class="buddy-extras-admin-muted"><?php esc_html_e( 'Members block and mute others from a member\'s profile and the members directory, and review both under Settings on their profile.', 'buddy-extras' ); ?></p>
				<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field">
					<div>
						<h3 id="buddy-extras-privacy-mute-label"><?php esc_html_e( 'Offer Mute', 'buddy-extras' ); ?></h3>
						<p class="buddy-extras-admin-muted" id="buddy-extras-privacy-mute-description"><?php esc_html_e( 'Members can mute others: their posts no longer show to the member who muted them, and they notice nothing. Mutes already made stay in force while this is off.', 'buddy-extras' ); ?></p>
					</div>
					<label class="buddy-extras-admin-switch" for="buddy-extras-privacy-mute">
						<input type="checkbox" id="buddy-extras-privacy-mute" name="<?php echo esc_attr( $name ); ?>" value="1" aria-labelledby="buddy-extras-privacy-mute-label" aria-describedby="buddy-extras-privacy-mute-description" <?php checked( ! empty( $settings['privacy_mute'] ) ); ?> />
						<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'buddy-extras' ); ?></span>
						<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'buddy-extras' ); ?></span>
					</label>
				</div>
				<div class="buddy-extras-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'buddy-extras' ); ?></h3>
					<ul class="buddy-extras-admin-facts">
						<li><?php esc_html_e( 'A block works both ways: neither member sees the other\'s posts, profile or name in lists, and neither can message, befriend, mention, tag or invite the other. Their friendship ends. Nobody is told.', 'buddy-extras' ); ?></li>
						<li><?php esc_html_e( 'Site moderators cannot be blocked or muted, and always see everyone.', 'buddy-extras' ); ?></li>
						<li><?php esc_html_e( 'Switching the module off keeps every block and mute; they apply again when it is switched back on.', 'buddy-extras' ); ?></li>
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
