<?php
/**
 * Following: what is needed with or without BuddyPress (loaded while the
 * plugin loads): the BuddyPress Followers check, which the module's
 * requirements ask before BuddyPress loads its components, and the
 * module's settings tab.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the BuddyPress Followers plugin (r-a-y/buddypress-followers, folder
 * `buddypress-followers`, main file `loader.php`) is active. Its functions
 * only exist once it has loaded, which is after this plugin (folder order),
 * so its entry in the active plugins counts too.
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_following_followers_plugin_active() {
	$active = function_exists( 'bp_follow_start_following' ) || class_exists( 'BP_Follow_Component', false ) || defined( 'BP_FOLLOW_DIR' );

	if ( ! $active ) {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $plugins as $plugin ) {
			if ( is_string( $plugin ) && 0 === strpos( $plugin, 'buddypress-followers/' ) ) {
				$active = true;
				break;
			}
		}
	}

	/**
	 * Filters whether the BuddyPress Followers plugin counts as active
	 * (Following then stays off).
	 *
	 * @since 1.5.0
	 *
	 * @param bool $active Whether it is active.
	 */
	return (bool) apply_filters( 'buddy_extras_following_followers_plugin_active', $active );
}

/**
 * The Following tab of the settings page.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function buddy_extras_following_render_settings_tab( $module = 'following' ) {
	$settings = buddy_extras_get_settings();
	$option   = BUDDY_EXTRAS_SETTINGS_OPTION;
	$switches = array(
		'following_private_lists' => array(
			__( 'Lists only for their member', 'buddy-extras' ),
			__( 'Only the member themselves (and the site\'s moderators) see their Following and Followers tabs and the counts in their profile header. Off: everyone who can see the profile sees them, without the members they may not see.', 'buddy-extras' ),
		),
		'following_news_feed'     => array(
			__( 'Followed members in the News Feed', 'buddy-extras' ),
			__( 'On by default. While the Wall is on, a member\'s News Feed also shows the posts of the members they follow, next to their friends\' and groups\'. The Following tab of the activity page shows them either way.', 'buddy-extras' ),
		),
	);
	?>
	<div class="buddy-extras-admin-stack">
		<?php Buddy_Extras_Settings::render_module_status( $module ); ?>
		<form class="buddy-extras-admin-main" action="options.php" method="post">
			<?php
			settings_fields( Buddy_Extras_Settings::GROUP );
			printf( '<input type="hidden" name="%s" value="following" />', esc_attr( $option . '[' . Buddy_Extras_Settings::TAB_FIELD . ']' ) );
			?>
			<section class="buddy-extras-admin-card" id="buddy-extras-following-settings" aria-labelledby="buddy-extras-admin-following-title">
				<h2 id="buddy-extras-admin-following-title"><?php esc_html_e( 'Settings', 'buddy-extras' ); ?></h2>
				<p class="buddy-extras-admin-muted"><?php esc_html_e( 'Members follow other members with a Follow button on profiles and in member lists. Following needs no approval and does not make them friends.', 'buddy-extras' ); ?></p>
				<?php foreach ( $switches as $key => $texts ) : ?>
					<?php $field_id = 'buddy-extras-' . str_replace( '_', '-', $key ); ?>
					<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field">
						<div>
							<h3 class="buddy-extras-admin-feature-title"><label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $texts[0] ); ?></label></h3>
							<p class="buddy-extras-admin-muted" id="<?php echo esc_attr( $field_id . '-description' ); ?>"><?php echo esc_html( $texts[1] ); ?></p>
						</div>
						<label class="buddy-extras-admin-switch" for="<?php echo esc_attr( $field_id ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $option . '[' . $key . ']' ); ?>" value="1" aria-describedby="<?php echo esc_attr( $field_id . '-description' ); ?>" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
							<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'buddy-extras' ); ?></span>
							<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'buddy-extras' ); ?></span>
						</label>
					</div>
				<?php endforeach; ?>
				<div class="buddy-extras-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'buddy-extras' ); ?></h3>
					<ul class="buddy-extras-admin-facts">
						<li><?php esc_html_e( 'Visitors who are not logged in see the tabs and counts but no Follow buttons, as with friendship buttons.', 'buddy-extras' ); ?></li>
						<li><?php esc_html_e( 'A member who blocks another stops following them and is no longer followed by them.', 'buddy-extras' ); ?></li>
						<li><?php esc_html_e( 'Members are told when someone follows them; they choose whether to get an email under Settings > Email.', 'buddy-extras' ); ?></li>
						<li><?php esc_html_e( 'The Following and Followers tabs can be moved under Profile & Group Tabs.', 'buddy-extras' ); ?></li>
					</ul>
				</div>
			</section>
			<div class="buddy-extras-admin-savebar">
				<?php submit_button( __( 'Save changes', 'buddy-extras' ), 'primary', 'submit', false ); ?>
				<p class="buddy-extras-admin-muted"><?php esc_html_e( 'Saves the Following settings. The other pages keep their settings.', 'buddy-extras' ); ?></p>
			</div>
		</form>
	</div>
	<?php
}
