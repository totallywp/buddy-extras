<?php
/**
 * Activity Feed: what is needed with the module on or off and with or
 * without BuddyPress: the settings tab, the member's preference and its
 * personal data exporter and eraser.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * User meta of a member's "Load more posts as I scroll" preference: 'yes'
 * or 'no'; no row means yes. A new stored name.
 *
 * @since 1.5.0
 */
const COMMUNITYKIT_FEED_AUTOLOAD_META = 'communitykit_feed_autoload';

/**
 * Whether more posts load on their own for a member as they scroll: the
 * site's setting and the member's preference (on unless they said no).
 * Logged-out visitors get the site's setting.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member (0: logged out).
 * @return bool
 */
function communitykit_feed_autoload_enabled( $user_id ) {
	if ( ! communitykit_get_setting( 'feed_infinite' ) ) {
		return false;
	}

	$user_id = (int) $user_id;
	$enabled = ! $user_id || 'no' !== get_user_meta( $user_id, COMMUNITYKIT_FEED_AUTOLOAD_META, true );

	/**
	 * Filters whether the activity stream loads more posts on its own for
	 * a member.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $enabled Whether it does.
	 * @param int  $user_id Member.
	 */
	return (bool) apply_filters( 'communitykit_feed_autoload_enabled', $enabled, $user_id );
}

/**
 * Personal data exporter: the member's feed preference, when they set one.
 *
 * @since 1.5.0
 *
 * @param string $email_address Member's email.
 * @param int    $page          Page (one is enough).
 * @return array
 */
function communitykit_feed_export_personal_data( $email_address, $page = 1 ) {
	unset( $page );
	$user = get_user_by( 'email', $email_address );
	$data = array();

	if ( $user ) {
		$value = get_user_meta( $user->ID, COMMUNITYKIT_FEED_AUTOLOAD_META, true );
		if ( '' !== $value ) {
			$data[] = array(
				'group_id'    => 'communitykit-feed',
				'group_label' => __( 'Activity feed preferences', 'communitykit-for-buddypress' ),
				'item_id'     => 'communitykit-feed-' . $user->ID,
				'data'        => array(
					array(
						'name'  => __( 'Load more posts as I scroll', 'communitykit-for-buddypress' ),
						'value' => 'no' === $value ? __( 'No', 'communitykit-for-buddypress' ) : __( 'Yes', 'communitykit-for-buddypress' ),
					),
				),
			);
		}
	}

	return array(
		'data' => $data,
		'done' => true,
	);
}

/**
 * Personal data eraser: removes the member's feed preference.
 *
 * @since 1.5.0
 *
 * @param string $email_address Member's email.
 * @param int    $page          Page (one is enough).
 * @return array
 */
function communitykit_feed_erase_personal_data( $email_address, $page = 1 ) {
	unset( $page );
	$user    = get_user_by( 'email', $email_address );
	$removed = $user && '' !== get_user_meta( $user->ID, COMMUNITYKIT_FEED_AUTOLOAD_META, true ) && delete_user_meta( $user->ID, COMMUNITYKIT_FEED_AUTOLOAD_META );

	return array(
		'items_removed'  => (bool) $removed,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

/**
 * The Activity Feed tab of the settings page.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function communitykit_feed_render_settings_tab( $module = 'feed' ) {
	$settings = communitykit_get_settings();
	$option   = COMMUNITYKIT_SETTINGS_OPTION;
	$switches = array(
		'feed_infinite'    => array(
			__( 'Load more posts as members scroll', 'communitykit-for-buddypress' ),
			__( 'When the "Load More" button at the end of an activity stream comes into view, it is pressed for the member. Members can switch this off for themselves under Settings > Email. The button stays for keyboard users.', 'communitykit-for-buddypress' ),
		),
		'feed_refresh'     => array(
			__( '"New posts" bar', 'communitykit-for-buddypress' ),
			__( 'When BuddyPress finds new posts while a member reads the stream, a bar at the top of the stream says how many; pressing it shows them. At the very top of the stream the posts move down to make room for it; further down it sits over the stream and nothing moves.', 'communitykit-for-buddypress' ),
		),
		'feed_title_count' => array(
			__( 'Count in the browser tab', 'communitykit-for-buddypress' ),
			__( 'While the page is in a background tab, its title starts with the number of new posts, for example "(3) Activity".', 'communitykit-for-buddypress' ),
		),
		'feed_personal'    => array(
			__( 'My Feed tab', 'communitykit-for-buddypress' ),
			__( 'A My Feed tab on the activity page with the posts of the member\'s friends, their groups, the members they follow (with Following on), their own posts and the posts that mention them.', 'communitykit-for-buddypress' ),
		),
		'feed_default_tab' => array(
			__( 'Open the activity page on My Feed', 'communitykit-for-buddypress' ),
			__( 'Logged-in members see My Feed first instead of All Members, until they pick another tab.', 'communitykit-for-buddypress' ),
		),
		'feed_top'         => array(
			__( 'Top posts tab', 'communitykit-for-buddypress' ),
			__( 'A Top tab next to My Feed with the same posts from the last seven days, the most commented and liked first, newer posts counting more.', 'communitykit-for-buddypress' ),
		),
	);
	$limit    = isset( $settings['feed_autoload_limit'] ) ? (int) $settings['feed_autoload_limit'] : 3;
	?>
	<div class="communitykit-admin-stack">
		<?php CommunityKit_Settings::render_module_status( $module ); ?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php
			settings_fields( CommunityKit_Settings::GROUP );
			printf( '<input type="hidden" name="%s" value="feed" />', esc_attr( $option . '[' . CommunityKit_Settings::TAB_FIELD . ']' ) );
			?>
			<section class="communitykit-admin-card" id="communitykit-feed-settings" aria-labelledby="communitykit-admin-feed-title">
				<h2 id="communitykit-admin-feed-title"><?php esc_html_e( 'Settings', 'communitykit-for-buddypress' ); ?></h2>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'Each part can be switched off on its own. They work in every activity stream: the activity page, profiles, groups and the Wall.', 'communitykit-for-buddypress' ); ?></p>
				<?php foreach ( $switches as $key => $texts ) : ?>
					<?php $field_id = 'communitykit-' . str_replace( '_', '-', $key ); ?>
					<div class="communitykit-admin-feature communitykit-admin-photos-field">
						<div>
							<h3 class="communitykit-admin-feature-title"><label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $texts[0] ); ?></label></h3>
							<p class="communitykit-admin-muted" id="<?php echo esc_attr( $field_id . '-description' ); ?>"><?php echo esc_html( $texts[1] ); ?></p>
						</div>
						<label class="communitykit-admin-switch" for="<?php echo esc_attr( $field_id ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $option . '[' . $key . ']' ); ?>" value="1" aria-describedby="<?php echo esc_attr( $field_id . '-description' ); ?>" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
							<span class="communitykit-admin-switch-text communitykit-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'communitykit-for-buddypress' ); ?></span>
							<span class="communitykit-admin-switch-text communitykit-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'communitykit-for-buddypress' ); ?></span>
						</label>
					</div>
					<?php if ( 'feed_infinite' === $key ) : ?>
						<div class="communitykit-admin-feature communitykit-admin-photos-field">
							<div>
								<h3 class="communitykit-admin-feature-title"><label for="communitykit-feed-autoload-limit"><?php esc_html_e( 'Automatic loads before waiting for a click', 'communitykit-for-buddypress' ); ?></label></h3>
								<p class="communitykit-admin-muted" id="communitykit-feed-autoload-limit-description"><?php esc_html_e( 'After this many pages loaded on their own (1 to 20), the stream waits for the member to press "Load More", so the end of the page stays reachable.', 'communitykit-for-buddypress' ); ?></p>
							</div>
							<input type="number" class="small-text" min="1" max="20" step="1" id="communitykit-feed-autoload-limit" name="<?php echo esc_attr( $option . '[feed_autoload_limit]' ); ?>" value="<?php echo esc_attr( (string) $limit ); ?>" aria-describedby="communitykit-feed-autoload-limit-description" />
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
				<div class="communitykit-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'communitykit-for-buddypress' ); ?></h3>
					<ul class="communitykit-admin-facts">
						<li><?php esc_html_e( 'My Feed never shows posts a member could not see otherwise: posts of private and hidden groups only come from groups they belong to, and members they blocked or muted are left out.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'The Wall\'s News Feed stays as it is; My Feed is the activity page\'s tab and also works without the Wall.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'BuddyPress looks for new posts on the activity page and in groups; the "new posts" bar shows there.', 'communitykit-for-buddypress' ); ?></li>
					</ul>
				</div>
			</section>
			<div class="communitykit-admin-savebar">
				<?php submit_button( __( 'Save changes', 'communitykit-for-buddypress' ), 'primary', 'submit', false ); ?>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'Saves the Activity Feed settings. The other pages keep their settings.', 'communitykit-for-buddypress' ); ?></p>
			</div>
		</form>
	</div>
	<?php
}
