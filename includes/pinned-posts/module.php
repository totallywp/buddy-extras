<?php
/**
 * Pinned Posts' registration in the module registry (roadmap ACT-07).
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
	'pinned_posts',
	array(
		'label'        => function () {
			return __( 'Pinned Posts', 'buddy-extras' );
		},
		'description'  => function () {
			return __( 'Moderators pin posts to the top of the site\'s activity stream, and members pin one of their own posts to the top of their profile.', 'buddy-extras' );
		},
		'group'        => 'stream',
		'group_order'  => 40,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.5.0',
		'requires'     => function () {
			return buddy_extras_module_bp_requirements( array( 'activity' ) );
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
			'render' => 'buddy_extras_pinned_posts_render_tab',
		),
		// The relation type and the cleanup (a post marked as spam loses its
		// pins) are loaded whenever BuddyPress is active, so the personal
		// data export names the pins and spam is unpinned while the module
		// is off too; the display and the buttons only while it is active.
		'load'         => function ( $active ) {
			require_once BUDDY_EXTRAS_DIR . 'includes/pinned-posts/pinned-posts-functions.php';
			buddy_extras_pinned_posts_register_type();
			if ( $active ) {
				buddy_extras_pinned_posts_setup();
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
function buddy_extras_pinned_posts_render_tab( $module ) {
	$settings = buddy_extras_get_settings();
	$name     = BUDDY_EXTRAS_SETTINGS_OPTION;

	$facts = array(
		__( 'Only public posts can be pinned: not replies, not spam, not posts in private or hidden groups.', 'buddy-extras' ),
		__( 'Site pins show at the top of All Members in the activity directory; the other tabs and filtered streams are left alone.', 'buddy-extras' ),
		__( 'A profile holds one pinned post: pinning another one replaces it.', 'buddy-extras' ),
	);
	?>
	<div class="buddy-extras-admin-stack">
		<?php Buddy_Extras_Settings::render_module_status( $module ); ?>
		<form class="buddy-extras-admin-main" action="options.php" method="post">
			<?php Buddy_Extras_Settings::settings_fields( 'pinned-posts' ); ?>
			<section class="buddy-extras-admin-card" id="buddy-extras-pinned-posts-settings" aria-labelledby="buddy-extras-admin-pinned-posts-title">
				<h2 id="buddy-extras-admin-pinned-posts-title"><?php esc_html_e( 'Settings', 'buddy-extras' ); ?></h2>
				<p class="buddy-extras-admin-muted"><?php esc_html_e( 'A pinned post stays at the top of the stream, with a Pinned label, until it is unpinned.', 'buddy-extras' ); ?></p>
				<?php Buddy_Extras_Settings::photos_switch( $settings, 'pinned_posts_site', __( 'Site activity', 'buddy-extras' ), __( 'Moderators can pin public posts to the top of the site-wide activity stream.', 'buddy-extras' ) ); ?>
				<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked">
					<div>
						<?php Buddy_Extras_Settings::photos_field_intro( 'pinned_posts_site_limit', __( 'Pinned posts on site activity', 'buddy-extras' ), __( 'From 1 to 5. Pinning one more post unpins the one pinned longest ago.', 'buddy-extras' ), '' ); ?>
					</div>
					<p class="buddy-extras-admin-control">
						<input type="number" class="small-text" id="buddy-extras-pinned-posts-site-limit" name="<?php echo esc_attr( $name . '[pinned_posts_site_limit]' ); ?>" value="<?php echo esc_attr( (string) (int) $settings['pinned_posts_site_limit'] ); ?>" min="1" max="5" step="1" aria-describedby="buddy-extras-pinned-posts-site-limit-description" />
					</p>
				</div>
				<?php
				Buddy_Extras_Settings::photos_switch( $settings, 'pinned_posts_profile', __( 'Profiles', 'buddy-extras' ), __( 'Members can pin one of their own posts to the top of their profile.', 'buddy-extras' ) );
				Buddy_Extras_Settings::facts( $facts );
				?>
			</section>
			<?php Buddy_Extras_Settings::savebar( __( 'Saves the Pinned Posts settings. The other pages keep their settings.', 'buddy-extras' ) ); ?>
		</form>
	</div>
	<?php
}
