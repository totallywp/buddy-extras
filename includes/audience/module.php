<?php
/**
 * Post Audience's registration in the module registry
 * (docs/features/audience.md).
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
	'audience',
	array(
		'label'        => function () {
			return __( 'Post Audience', 'communitykit-for-buddypress' );
		},
		'description'  => function () {
			return __( 'Members choose who can see each of their posts: everyone, logged-in members, their friends, the members of a group, or only themselves.', 'communitykit-for-buddypress' );
		},
		'group'        => 'posting',
		'group_order'  => 80,
		'edition'      => 'free',
		'default'      => false,
		'experimental' => true,
		'since'        => '1.6.0',
		// Switched off, its page is gone: what still holds is said on its row.
		// It asks the database again, as the page does.
		'note'         => function ( $enabled ) {
			if ( $enabled || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! CommunityKit_Activity_Audience_Column::refresh_limited() ) {
				return '';
			}

			return __( 'This module is off, but members have limited some of their posts. Those posts are still shown only to the people they were meant for.', 'communitykit-for-buddypress' );
		},
		'requires'     => function () {
			return communitykit_module_bp_requirements( array( 'activity' ) );
		},
		'settings'     => array(
			// What a new post starts with; never onlyme.
			'audience_default' => array(
				'default'  => 'public',
				'sanitize' => function ( $value, $default ) {
					return in_array( $value, array( 'public', 'loggedin', 'friends' ), true ) ? $value : (string) $default;
				},
			),
		),
		'tab'          => array(
			'id'     => 'audience',
			'order'  => 60,
			'render' => 'communitykit_audience_render_tab',
		),
		// The checks run while the module is on, and after that for as long as
		// posts for less than everyone exist: switching it off takes away the
		// choice, never what members chose.
		'load'         => function ( $active ) {
			if ( ! bp_is_active( 'activity' ) ) {
				return;
			}
			if ( $active && '' === communitykit_activity_audience_state( 'column' ) ) {
				// Switched on while the migration ran without the activity table.
				CommunityKit_Activity_Audience_Column::install();
			}
			if ( communitykit_activity_audience_enforced() ) {
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-levels.php';
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-change.php';
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-save.php';
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-enforce.php';
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-copies.php';
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-rest.php';
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-photos.php';
				require_once COMMUNITYKIT_DIR . 'includes/audience/audience-form.php';
				communitykit_audience_setup();
				communitykit_audience_form_setup( (bool) $active );
				if ( $active ) {
					require_once COMMUNITYKIT_DIR . 'includes/audience/audience-edit.php';
					communitykit_audience_edit_setup();
				}
			}
		},
		'load_order'   => 60,
		'options'      => array( 'communitykit_audience' ),
	)
);

/**
 * The Post Audience tab of the settings page. It asks the database again
 * whether limited posts exist, and tries once more to add the column when
 * that failed before.
 *
 * @since 1.6.0
 *
 * @param string $module Module id.
 */
function communitykit_audience_render_tab( $module ) {
	$settings = communitykit_get_settings();
	$column   = communitykit_activity_audience_state( 'column' );
	if ( 'ok' !== $column && function_exists( 'bp_is_active' ) && bp_is_active( 'activity' ) ) {
		CommunityKit_Activity_Audience_Column::install();
		$column = communitykit_activity_audience_state( 'column' );
	}
	$limited = CommunityKit_Activity_Audience_Column::refresh_limited();
	$choices = array(
		'public'   => __( 'Everyone', 'communitykit-for-buddypress' ),
		'loggedin' => __( 'Logged-in members', 'communitykit-for-buddypress' ),
		'friends'  => __( 'My friends', 'communitykit-for-buddypress' ),
	);
	$facts   = array(
		__( 'Site administrators can see every post, to keep the community safe.', 'communitykit-for-buddypress' ),
		__( 'Replies are seen by the same people as the post they belong to.', 'communitykit-for-buddypress' ),
		__( 'Posts in private and hidden groups stay with the members of the group, so there is nothing to choose.', 'communitykit-for-buddypress' ),
		__( 'If you switch this off, members can no longer choose, but posts they limited before stay limited.', 'communitykit-for-buddypress' ),
		__( 'Emails that were already sent, and the address of an uploaded picture, cannot be taken back.', 'communitykit-for-buddypress' ),
	);
	?>
	<div class="communitykit-admin-stack">
		<?php CommunityKit_Settings::render_module_status( $module ); ?>
		<?php if ( 'wrong' === $column || 'refused' === $column ) : ?>
			<div class="notice notice-error inline" id="communitykit-audience-problem"><p>
				<?php
				if ( 'wrong' === $column ) {
					esc_html_e( 'Post Audience cannot work on this site: another plugin has already added a column named "privacy" to the activity table, and it cannot hold the choices of this feature. Every post stays visible as before. Ask the developer of that plugin, or your host, for help.', 'communitykit-for-buddypress' );
				} else {
					esc_html_e( 'Post Audience cannot work yet: the database did not allow a new column in the activity table. Every post stays visible as before. Ask your host to allow the database user to change tables (the ALTER right), then open this page again.', 'communitykit-for-buddypress' );
				}
				?>
			</p></div>
		<?php elseif ( $limited && ! communitykit_is_module_active( $module ) ) : ?>
			<div class="notice notice-info inline" id="communitykit-audience-kept"><p><?php esc_html_e( 'This module is off, but members have limited some of their posts. Those posts are still shown only to the people they were meant for.', 'communitykit-for-buddypress' ); ?></p></div>
		<?php endif; ?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php CommunityKit_Settings::settings_fields( 'audience' ); ?>
			<section class="communitykit-admin-card" id="communitykit-audience-settings" aria-labelledby="communitykit-admin-audience-title">
				<h2 id="communitykit-admin-audience-title"><?php esc_html_e( 'Who can see a post', 'communitykit-for-buddypress' ); ?></h2>
				<div class="communitykit-admin-feature communitykit-admin-photos-field is-stacked">
					<div>
						<?php CommunityKit_Settings::photos_field_intro( 'audience_default', __( 'A new post starts with', 'communitykit-for-buddypress' ), __( 'Members can choose something else for each post. In a group, "My friends" becomes the members of the group.', 'communitykit-for-buddypress' ), '' ); ?>
					</div>
					<p class="communitykit-admin-control">
						<select id="communitykit-audience-default" name="<?php echo esc_attr( COMMUNITYKIT_SETTINGS_OPTION . '[audience_default]' ); ?>" aria-describedby="communitykit-audience-default-description">
							<?php foreach ( $choices as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['audience_default'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				</div>
				<?php CommunityKit_Settings::facts( $facts ); ?>
			</section>
			<?php CommunityKit_Settings::savebar( __( 'Saves the Post Audience settings. The other pages keep their settings.', 'communitykit-for-buddypress' ) ); ?>
		</form>
	</div>
	<?php
}
