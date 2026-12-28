<?php
/**
 * Pinned Posts' registration in the module registry (roadmap ACT-07).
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
	'pinned_posts',
	array(
		'label'        => function () {
			return __( 'Pinned Posts', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'Moderators pin posts to the top of the site\'s activity stream, and members pin one of their own posts to the top of their profile.', 'communitykit-for-buddypress' );
		},
		'group'        => 'stream',
		'group_order'  => 40,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'settings'     => array(
			// Moderators pin to the site-wide activity directory.
			'pinned_posts_site'       => array( 'default' => true ),
			// How many posts the site stream holds at once (1 to 5).
			'pinned_posts_site_limit' => array(
				'default'  => 1,
				'sanitize' => function ( $value, $default ) {
					$number = is_scalar( $value ) && is_numeric( $value ) ? (int) $value : 0;

					return $number >= 1 ? min( 5, $number ) : (int) $default;
				},
			),
			// Members pin one of their own posts to their profile.
			'pinned_posts_profile'    => array( 'default' => true ),
		),
		'tab'          => array(
			'id'     => 'pinned-posts',
			'order'  => 60,
			'render' => 'communitykit_pinned_posts_render_tab',
		),
		// The relation type and the cleanup (a post marked as spam loses its
		// pins) are loaded whenever BuddyPress is active, so the personal
		// data export names the pins and spam is unpinned while the module
		// is off too; the display and the buttons only while it is active.
		'load'         => function ( $active ) {
			require_once COMMUNITYKIT_DIR . 'includes/pinned-posts/pinned-posts-functions.php';
			communitykit_pinned_posts_register_type();
			if ( $active ) {
				communitykit_pinned_posts_setup();
			}
		},
		'load_order'   => 65,
	)
);

/**
 * The Pinned Posts tab of the settings page.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function communitykit_pinned_posts_render_tab( $module ) {
	$settings = communitykit_get_settings();
	$name     = COMMUNITYKIT_SETTINGS_OPTION;

	$facts = array(
		__( 'Only public posts can be pinned: not replies, not spam, not posts in private or hidden groups.', 'communitykit-for-buddypress' ),
		__( 'Site pins show at the top of All Members in the activity directory; the other tabs and filtered streams are left alone.', 'communitykit-for-buddypress' ),
		__( 'A profile holds one pinned post: pinning another one replaces it.', 'communitykit-for-buddypress' ),
	);
	?>
	<div class="communitykit-admin-stack">
		<?php CommunityKit_Settings::render_module_status( $module ); ?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php CommunityKit_Settings::settings_fields( 'pinned-posts' ); ?>
			<section class="communitykit-admin-card" id="communitykit-pinned-posts-settings" aria-labelledby="communitykit-admin-pinned-posts-title">
				<h2 id="communitykit-admin-pinned-posts-title"><?php esc_html_e( 'Settings', 'communitykit-for-buddypress' ); ?></h2>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'A pinned post stays at the top of the stream, with a Pinned label, until it is unpinned.', 'communitykit-for-buddypress' ); ?></p>
				<?php CommunityKit_Settings::photos_switch( $settings, 'pinned_posts_site', __( 'Site activity', 'communitykit-for-buddypress' ), __( 'Moderators can pin public posts to the top of the site-wide activity stream.', 'communitykit-for-buddypress' ) ); ?>
				<div class="communitykit-admin-feature communitykit-admin-photos-field is-stacked">
					<div>
						<?php CommunityKit_Settings::photos_field_intro( 'pinned_posts_site_limit', __( 'Pinned posts on site activity', 'communitykit-for-buddypress' ), __( 'From 1 to 5. Pinning one more post unpins the one pinned longest ago.', 'communitykit-for-buddypress' ), '' ); ?>
					</div>
					<p class="communitykit-admin-control">
						<input type="number" class="small-text" id="communitykit-pinned-posts-site-limit" name="<?php echo esc_attr( $name . '[pinned_posts_site_limit]' ); ?>" value="<?php echo esc_attr( (string) (int) $settings['pinned_posts_site_limit'] ); ?>" min="1" max="5" step="1" aria-describedby="communitykit-pinned-posts-site-limit-description" />
					</p>
				</div>
				<?php
				CommunityKit_Settings::photos_switch( $settings, 'pinned_posts_profile', __( 'Profiles', 'communitykit-for-buddypress' ), __( 'Members can pin one of their own posts to the top of their profile.', 'communitykit-for-buddypress' ) );
				CommunityKit_Settings::facts( $facts );
				?>
			</section>
			<?php CommunityKit_Settings::savebar( __( 'Saves the Pinned Posts settings. The other pages keep their settings.', 'communitykit-for-buddypress' ) ); ?>
		</form>
	</div>
	<?php
}
