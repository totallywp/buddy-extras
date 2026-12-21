<?php
/**
 * Notification Preferences: the member's Settings > Notifications screen
 * (a plain form, saved on bp_actions with a nonce, then redirected back),
 * and the link to it on BuddyPress's Settings > Email screen. Loaded only
 * while the module is active.
 *
 * Settings > Email: while the module is on, the service's per-event email
 * table there is replaced by a line that links here, so a member sets both
 * channels, sees the locks and the pause in one place (one stored value,
 * one place to change it). BuddyPress's own email settings stay there.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screen's slug under Settings (BuddyPress's Settings > Email already
 * has the slug "notifications").
 */
const BUDDY_EXTRAS_NOTIFICATION_PREFS_SLUG = 'notification-preferences';

/**
 * Hooks the screen.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_screen_setup() {
	add_action( 'bp_setup_nav', 'buddy_extras_notification_prefs_setup_nav', 100 );
	add_action( 'bp_actions', 'buddy_extras_notification_prefs_handle_save', 5 );
	add_action( 'wp_enqueue_scripts', 'buddy_extras_notification_prefs_assets', 20 );

	// The service's email table on Settings > Email gives way to a link.
	remove_action( 'bp_setup_nav', 'buddy_extras_notification_settings_hook', 1 );
	add_action( 'bp_setup_nav', 'buddy_extras_notification_prefs_email_hook', 1 );
}

/**
 * Address of a member's Notifications screen.
 *
 * @since 1.5.0
 *
 * @param int $user_id Member (default the logged-in one).
 * @return string
 */
function buddy_extras_notification_prefs_url( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : (int) bp_loggedin_user_id();

	return bp_members_get_user_url( $user_id, bp_members_get_path_chunks( array( bp_get_settings_slug(), BUDDY_EXTRAS_NOTIFICATION_PREFS_SLUG ) ) );
}

/**
 * Adds "Notifications" to the member's Settings, after Email.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_setup_nav() {
	if ( ! bp_is_active( 'settings' ) || ! buddy_extras_notifications_available() ) {
		return;
	}

	$parent_slug = bp_get_settings_slug();
	bp_core_new_subnav_item(
		array(
			'name'            => __( 'Notifications', 'buddy-extras' ),
			'slug'            => BUDDY_EXTRAS_NOTIFICATION_PREFS_SLUG,
			'parent_url'      => bp_displayed_user_id() ? bp_displayed_user_url( bp_members_get_path_chunks( array( $parent_slug ) ) ) : '',
			'parent_slug'     => $parent_slug,
			'screen_function' => 'buddy_extras_notification_prefs_screen',
			'position'        => 21,
			'user_has_access' => bp_core_can_edit_settings(),
		),
		'members'
	);
}

/**
 * Whether the current page is a member's Notifications screen.
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_notification_prefs_is_screen() {
	return function_exists( 'bp_is_settings_component' ) && bp_is_settings_component() && bp_is_current_action( BUDDY_EXTRAS_NOTIFICATION_PREFS_SLUG );
}

/**
 * The screen.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_screen() {
	add_action( 'bp_template_content', 'buddy_extras_notification_prefs_screen_content' );
	bp_core_load_template( array( 'members/single/plugins' ) );
}

/**
 * The stylesheet, on the screen only.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_assets() {
	if ( buddy_extras_notification_prefs_is_screen() ) {
		wp_enqueue_style( 'buddy-extras-notifications', BUDDY_EXTRAS_URL . 'assets/css/notifications.css', array(), BUDDY_EXTRAS_VERSION );
	}
}

/**
 * Saves the screen's form (works without JavaScript): every row shown is
 * stored as ticked or not, locked rows are left alone, then back to the
 * screen with BuddyPress's notice.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_handle_save() {
	if ( ! buddy_extras_notification_prefs_is_screen() || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || ! isset( $_POST['buddy_extras_np_save'] ) ) {
		return;
	}

	check_admin_referer( 'buddy_extras_notification_prefs' );

	$user_id = (int) bp_displayed_user_id();
	if ( ! $user_id || ! bp_core_can_edit_settings() ) {
		return;
	}

	$posted = isset( $_POST['buddy_extras_np'] ) && is_array( $_POST['buddy_extras_np'] ) ? map_deep( wp_unslash( $_POST['buddy_extras_np'] ), 'sanitize_key' ) : array();

	foreach ( buddy_extras_notification_prefs_rows( $user_id ) as $group ) {
		foreach ( $group['rows'] as $row => $info ) {
			if ( buddy_extras_notification_prefs_row_policy( $row )['locked'] ) {
				continue;
			}

			$fields = isset( $posted[ $row ] ) && is_array( $posted[ $row ] ) ? $posted[ $row ] : array();
			buddy_extras_notification_prefs_set_choice( $user_id, $row, 'web', ! empty( $fields['web'] ) );
			if ( $info['email'] ) {
				buddy_extras_notification_prefs_set_choice( $user_id, $row, 'email', ! empty( $fields['email'] ) );
			}
		}
	}

	$pause = isset( $_POST['buddy_extras_np_pause'] ) && is_array( $_POST['buddy_extras_np_pause'] ) ? map_deep( wp_unslash( $_POST['buddy_extras_np_pause'] ), 'sanitize_key' ) : array();
	foreach ( buddy_extras_notification_channels() as $channel ) {
		buddy_extras_notification_prefs_set_paused( $user_id, $channel, ! empty( $pause[ $channel ] ) );
	}

	/**
	 * Fires after a member saved their notification preferences.
	 *
	 * @since 1.5.0
	 *
	 * @param int $user_id Member.
	 */
	do_action( 'buddy_extras_notification_prefs_saved', $user_id );

	bp_core_add_message( __( 'Your notification settings have been saved.', 'buddy-extras' ) );
	bp_core_redirect( buddy_extras_notification_prefs_url( $user_id ) );
}

/**
 * Prints the screen: the pause, then a table per module with a row per
 * event and a column per channel (stacked on a phone).
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_screen_content() {
	$user_id = (int) bp_displayed_user_id();
	$groups  = buddy_extras_notification_prefs_rows( $user_id );
	$paused  = array(
		'web'   => buddy_extras_notification_prefs_paused( $user_id, 'web' ),
		'email' => buddy_extras_notification_prefs_paused( $user_id, 'email' ),
	);
	?>
	<h2 class="screen-heading bp-screen-reader-text"><?php esc_html_e( 'Notifications', 'buddy-extras' ); ?></h2>
	<form class="standard-form buddy-extras-np" method="post" action="<?php echo esc_url( buddy_extras_notification_prefs_url( $user_id ) ); ?>">
		<p class="bp-feedback info buddy-extras-np-intro"><?php esc_html_e( 'Choose what you are told about on this site (the notifications in the menu) and by email.', 'buddy-extras' ); ?></p>

		<fieldset class="buddy-extras-np-pause">
			<legend><?php esc_html_e( 'Pause all notifications from this site', 'buddy-extras' ); ?></legend>
			<label for="buddy-extras-np-pause-web">
				<input type="checkbox" id="buddy-extras-np-pause-web" name="buddy_extras_np_pause[web]" value="1" <?php checked( $paused['web'] ); ?> />
				<?php esc_html_e( 'Pause notifications on this site', 'buddy-extras' ); ?>
			</label>
			<label for="buddy-extras-np-pause-email">
				<input type="checkbox" id="buddy-extras-np-pause-email" name="buddy_extras_np_pause[email]" value="1" <?php checked( $paused['email'] ); ?> />
				<?php esc_html_e( 'Pause notification emails', 'buddy-extras' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'While paused you get nothing on that channel, whatever is ticked below. Emails about your account (such as a password reset) still come.', 'buddy-extras' ); ?></p>
		</fieldset>

		<?php foreach ( $groups as $group_id => $group ) : ?>
			<?php $has_email = in_array( true, wp_list_pluck( $group['rows'], 'email' ), true ); ?>
			<table class="notification-settings buddy-extras-np-table" id="<?php echo esc_attr( 'buddy-extras-np-' . str_replace( '_', '-', $group_id ) ); ?>">
				<thead>
					<tr>
						<th class="title" scope="col"><?php echo esc_html( $group['title'] ); ?></th>
						<th class="buddy-extras-np-channel" scope="col"><?php esc_html_e( 'On this site', 'buddy-extras' ); ?></th>
						<th class="buddy-extras-np-channel" scope="col"><?php echo $has_email ? esc_html__( 'Email', 'buddy-extras' ) : '<span class="bp-screen-reader-text">' . esc_html__( 'Email', 'buddy-extras' ) . '</span>'; ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $group['rows'] as $row => $info ) : ?>
						<?php
						$policy  = buddy_extras_notification_prefs_row_policy( $row );
						$locked  = $policy['locked'];
						$base_id = 'buddy-extras-np-' . str_replace( '_', '-', $row );
						?>
						<tr id="<?php echo esc_attr( $base_id ); ?>" class="<?php echo esc_attr( $locked ? 'buddy-extras-np-row is-locked' : 'buddy-extras-np-row' ); ?>" data-row="<?php echo esc_attr( $row ); ?>">
							<th scope="row" class="buddy-extras-np-label">
								<span id="<?php echo esc_attr( $base_id . '-label' ); ?>"><?php echo esc_html( $info['label'] ); ?></span>
								<?php if ( $locked ) : ?>
									<span class="buddy-extras-np-locked-note" id="<?php echo esc_attr( $base_id . '-locked' ); ?>"><?php esc_html_e( 'Set by the site: you cannot change this one.', 'buddy-extras' ); ?></span>
								<?php endif; ?>
							</th>
							<?php foreach ( array( 'web', 'email' ) as $channel ) : ?>
								<td class="buddy-extras-np-channel">
									<?php if ( 'web' === $channel || $info['email'] ) : ?>
										<?php $input_id = $base_id . '-' . $channel; ?>
										<label for="<?php echo esc_attr( $input_id ); ?>">
											<input type="checkbox" id="<?php echo esc_attr( $input_id ); ?>" name="<?php echo esc_attr( 'buddy_extras_np[' . $row . '][' . $channel . ']' ); ?>" value="1" aria-describedby="<?php echo esc_attr( $base_id . '-label' . ( $locked ? ' ' . $base_id . '-locked' : '' ) ); ?>" <?php checked( buddy_extras_notification_prefs_wanted( $user_id, $row, $channel ) ); ?> <?php disabled( $locked ); ?> />
											<span class="buddy-extras-np-channel-name"><?php echo 'web' === $channel ? esc_html__( 'On this site', 'buddy-extras' ) : esc_html__( 'Email', 'buddy-extras' ); ?></span>
										</label>
									<?php else : ?>
										<span class="buddy-extras-np-none" aria-hidden="true">&ndash;</span>
										<span class="bp-screen-reader-text"><?php echo 'buddypress' === $group_id ? esc_html__( 'Email: set on the Email screen', 'buddy-extras' ) : esc_html__( 'No email', 'buddy-extras' ); ?></span>
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>

		<?php if ( isset( $groups['buddypress'] ) ) : ?>
			<p class="buddy-extras-np-email-note">
				<?php
				printf(
					/* translators: %s: link to BuddyPress's Settings > Email screen. */
					esc_html__( 'Emails about the Community notifications are set on the %s screen.', 'buddy-extras' ),
					'<a href="' . esc_url( bp_members_get_user_url( $user_id, bp_members_get_path_chunks( array( bp_get_settings_slug(), 'notifications' ) ) ) ) . '">' . esc_html__( 'Email', 'buddy-extras' ) . '</a>'
				);
				?>
			</p>
		<?php endif; ?>

		<?php wp_nonce_field( 'buddy_extras_notification_prefs' ); ?>
		<div class="submit">
			<input type="submit" name="buddy_extras_np_save" id="buddy-extras-np-submit" class="auto" value="<?php esc_attr_e( 'Save Changes', 'buddy-extras' ); ?>" />
		</div>
	</form>
	<?php
}

/**
 * Hooks the link on Settings > Email when an active event has an email
 * (the same condition as the service's table it replaces).
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_email_hook() {
	if ( buddy_extras_notifications_available() && array() !== buddy_extras_notification_email_events() ) {
		add_action( 'bp_notification_settings', 'buddy_extras_notification_prefs_email_link', 20 );
	}
}

/**
 * The line on Settings > Email that points to the Notifications screen.
 *
 * @since 1.5.0
 */
function buddy_extras_notification_prefs_email_link() {
	$user_id = (int) bp_displayed_user_id();
	?>
	<p class="buddy-extras-np-email-link" id="buddy-extras-np-email-link">
		<?php
		printf(
			/* translators: %s: link to the Notifications screen. */
			esc_html__( 'More notification emails are set on %s, next to the notifications you get on this site.', 'buddy-extras' ),
			'<a href="' . esc_url( buddy_extras_notification_prefs_url( $user_id ) ) . '">' . esc_html__( 'Settings > Notifications', 'buddy-extras' ) . '</a>'
		);
		?>
	</p>
	<?php
}
