<?php
/**
 * Post Audience's registration in the module registry
 * (docs/features/audience.md).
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
	'audience',
	array(
		'label'        => function () {
			return __( 'Post Audience', 'buddy-extras' );
		},
		'description'  => function () {
			return __( 'Members choose who can see each of their posts: everyone, logged-in members, their friends, the members of a group, or only themselves.', 'buddy-extras' );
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
			if ( $enabled || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'activity' ) || ! Buddy_Extras_Activity_Audience_Column::refresh_limited() ) {
				return '';
			}

			return __( 'This module is off, but members have limited some of their posts. Those posts are still shown only to the people they were meant for.', 'buddy-extras' );
		},
		'requires'     => function () {
			return buddy_extras_module_bp_requirements( array( 'activity' ) );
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
			'render' => 'buddy_extras_audience_render_tab',
		),
		// The checks run while the module is on, and after that for as long as
		// posts for less than everyone exist: switching it off takes away the
		// choice, never what members chose.
		'load'         => function ( $active ) {
			if ( ! bp_is_active( 'activity' ) ) {
				return;
			}
			if ( $active && '' === buddy_extras_activity_audience_state( 'column' ) ) {
				// Switched on while the migration ran without the activity table.
				Buddy_Extras_Activity_Audience_Column::install();
			}
			if ( buddy_extras_activity_audience_enforced() ) {
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-levels.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-change.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-save.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-enforce.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-copies.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-rest.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-photos.php';
				require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-form.php';
				buddy_extras_audience_setup();
				buddy_extras_audience_form_setup( (bool) $active );
				if ( $active ) {
					require_once BUDDY_EXTRAS_DIR . 'includes/audience/audience-edit.php';
					buddy_extras_audience_edit_setup();
				}
			}
		},
		'load_order'   => 60,
		'options'      => array( 'buddy_extras_audience' ),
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
function buddy_extras_audience_render_tab( $module ) {
	$settings = buddy_extras_get_settings();
	$column   = buddy_extras_activity_audience_state( 'column' );
	if ( 'ok' !== $column && function_exists( 'bp_is_active' ) && bp_is_active( 'activity' ) ) {
		Buddy_Extras_Activity_Audience_Column::install();
		$column = buddy_extras_activity_audience_state( 'column' );
	}
	$limited = Buddy_Extras_Activity_Audience_Column::refresh_limited();
	$choices = array(
		'public'   => __( 'Everyone', 'buddy-extras' ),
		'loggedin' => __( 'Logged-in members', 'buddy-extras' ),
		'friends'  => __( 'My friends', 'buddy-extras' ),
	);
	$facts   = array(
		__( 'Site administrators can see every post, to keep the community safe.', 'buddy-extras' ),
		__( 'Replies are seen by the same people as the post they belong to.', 'buddy-extras' ),
		__( 'Posts in private and hidden groups stay with the members of the group, so there is nothing to choose.', 'buddy-extras' ),
		__( 'If you switch this off, members can no longer choose, but posts they limited before stay limited.', 'buddy-extras' ),
		__( 'Emails that were already sent, and the address of an uploaded picture, cannot be taken back.', 'buddy-extras' ),
	);
	?>
	<div class="buddy-extras-admin-stack">
		<?php Buddy_Extras_Settings::render_module_status( $module ); ?>
		<?php if ( 'wrong' === $column || 'refused' === $column ) : ?>
			<div class="notice notice-error inline" id="buddy-extras-audience-problem"><p>
				<?php
				if ( 'wrong' === $column ) {
					esc_html_e( 'Post Audience cannot work on this site: another plugin has already added a column named "privacy" to the activity table, and it cannot hold the choices of this feature. Every post stays visible as before. Ask the developer of that plugin, or your host, for help.', 'buddy-extras' );
				} else {
					esc_html_e( 'Post Audience cannot work yet: the database did not allow a new column in the activity table. Every post stays visible as before. Ask your host to allow the database user to change tables (the ALTER right), then open this page again.', 'buddy-extras' );
				}
				?>
			</p></div>
		<?php elseif ( $limited && ! buddy_extras_is_module_active( $module ) ) : ?>
			<div class="notice notice-info inline" id="buddy-extras-audience-kept"><p><?php esc_html_e( 'This module is off, but members have limited some of their posts. Those posts are still shown only to the people they were meant for.', 'buddy-extras' ); ?></p></div>
		<?php endif; ?>
		<form class="buddy-extras-admin-main" action="options.php" method="post">
			<?php Buddy_Extras_Settings::settings_fields( 'audience' ); ?>
			<section class="buddy-extras-admin-card" id="buddy-extras-audience-settings" aria-labelledby="buddy-extras-admin-audience-title">
				<h2 id="buddy-extras-admin-audience-title"><?php esc_html_e( 'Who can see a post', 'buddy-extras' ); ?></h2>
				<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked">
					<div>
						<?php Buddy_Extras_Settings::photos_field_intro( 'audience_default', __( 'A new post starts with', 'buddy-extras' ), __( 'Members can choose something else for each post. In a group, "My friends" becomes the members of the group.', 'buddy-extras' ), '' ); ?>
					</div>
					<p class="buddy-extras-admin-control">
						<select id="buddy-extras-audience-default" name="<?php echo esc_attr( BUDDY_EXTRAS_SETTINGS_OPTION . '[audience_default]' ); ?>" aria-describedby="buddy-extras-audience-default-description">
							<?php foreach ( $choices as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['audience_default'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				</div>
				<?php Buddy_Extras_Settings::facts( $facts ); ?>
			</section>
			<?php Buddy_Extras_Settings::savebar( __( 'Saves the Post Audience settings. The other pages keep their settings.', 'buddy-extras' ) ); ?>
		</form>
	</div>
	<?php
}
