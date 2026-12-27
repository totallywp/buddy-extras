<?php
/**
 * Member Privacy: the member's Settings > Privacy screen, a plain form saved
 * on bp_actions with a nonce. Loaded only while the module is active.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The screen's slug under Settings.
 */
const COMMUNITYKIT_MEMBER_PRIVACY_SLUG = 'privacy';

/**
 * Hooks the screen.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_screen_setup() {
	add_action( 'bp_setup_nav', 'communitykit_member_privacy_setup_nav', 100 );
	add_filter( 'bp_settings_admin_nav', 'communitykit_member_privacy_admin_nav', 20 );
	add_action( 'bp_actions', 'communitykit_member_privacy_handle_save', 5 );
	add_action( 'wp_enqueue_scripts', 'communitykit_member_privacy_screen_assets', 20 );
}

/**
 * The questions members are asked now, with the answers they can give: an
 * answer that needs friends is not offered without the Friends component.
 *
 * @since 1.6.0
 *
 * @param int $member_id Member.
 * @return array<string, array<string, mixed>> As communitykit_member_privacy_questions(), with `answer`.
 */
function communitykit_member_privacy_asked( $member_id ) {
	$asked = array();
	foreach ( communitykit_member_privacy_questions() as $question => $text ) {
		if ( ! communitykit_member_privacy_asks( $question ) ) {
			continue;
		}
		$text['answer'] = communitykit_member_privacy_stored( $member_id, $question );
		if ( isset( $text['options']['friends'] ) && ! bp_is_active( 'friends' ) ) {
			unset( $text['options']['friends'] );
			if ( 'friends' === $text['answer'] ) {
				// What the answer comes down to for now.
				if ( isset( $text['options']['nobody'] ) ) {
					$text['answer'] = 'nobody';
				} else {
					$text['options']['friends'] = __( 'Only me', 'communitykit-for-buddypress' );
				}
			}
		}
		$asked[ $question ] = $text;
	}

	return $asked;
}

/**
 * Address of a member's Privacy screen.
 *
 * @since 1.6.0
 *
 * @param int $member_id Member (default the logged-in one).
 * @return string
 */
function communitykit_member_privacy_url( $member_id = 0 ) {
	return bp_members_get_user_url(
		$member_id ? (int) $member_id : (int) bp_loggedin_user_id(),
		bp_members_get_path_chunks( array( bp_get_settings_slug(), COMMUNITYKIT_MEMBER_PRIVACY_SLUG ) )
	);
}

/**
 * Adds Privacy to the member's Settings, between Profile Visibility (30) and
 * Blocked members (60).
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_setup_nav() {
	if ( ! bp_is_active( 'settings' ) || ! communitykit_member_privacy_asked( (int) bp_displayed_user_id() ) ) {
		return;
	}

	$parent_slug = bp_get_settings_slug();
	bp_core_new_subnav_item(
		array(
			'name'            => __( 'Privacy', 'communitykit-for-buddypress' ),
			'slug'            => COMMUNITYKIT_MEMBER_PRIVACY_SLUG,
			'parent_url'      => bp_displayed_user_id() ? bp_displayed_user_url( bp_members_get_path_chunks( array( $parent_slug ) ) ) : '',
			'parent_slug'     => $parent_slug,
			'screen_function' => 'communitykit_member_privacy_screen',
			'position'        => 40,
			'user_has_access' => bp_core_can_edit_settings(),
		),
		'members'
	);
}

/**
 * Adds Privacy to Settings in the admin bar, after Profile Visibility.
 *
 * @since 1.6.0
 *
 * @param array<int, array<string, mixed>> $items Items.
 * @return array<int, array<string, mixed>>
 */
function communitykit_member_privacy_admin_nav( $items ) {
	if ( ! $items || ! communitykit_member_privacy_asked( (int) bp_loggedin_user_id() ) ) {
		return $items;
	}

	$parent = 'my-account-' . buddypress()->settings->id;
	$at     = count( $items );
	foreach ( array_values( $items ) as $index => $item ) {
		if ( isset( $item['id'] ) && $parent . '-delete-account' === $item['id'] ) {
			$at = $index;
		}
		if ( isset( $item['id'] ) && $parent . '-profile' === $item['id'] ) {
			$at = $index + 1;
			break;
		}
	}
	array_splice(
		$items,
		$at,
		0,
		array(
			array(
				'parent'   => $parent,
				'id'       => $parent . '-privacy',
				'title'    => __( 'Privacy', 'communitykit-for-buddypress' ),
				'href'     => communitykit_member_privacy_url(),
				'position' => 40,
			),
		)
	);

	return $items;
}

/**
 * Whether the current page is a member's Privacy screen.
 *
 * @since 1.6.0
 *
 * @return bool
 */
function communitykit_member_privacy_is_screen() {
	return function_exists( 'bp_is_settings_component' ) && bp_is_settings_component() && bp_is_current_action( COMMUNITYKIT_MEMBER_PRIVACY_SLUG );
}

/**
 * The screen.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_screen() {
	add_action( 'bp_template_content', 'communitykit_member_privacy_screen_content' );
	bp_core_load_template( array( 'members/single/plugins' ) );
}

/**
 * The stylesheet, on the screen only.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_screen_assets() {
	if ( communitykit_member_privacy_is_screen() ) {
		communitykit_member_privacy_style();
	}
}

/**
 * Saves the form. Only what the page asks is read; anything else that is
 * posted changes nothing.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_handle_save() {
	if ( ! communitykit_member_privacy_is_screen() || ! bp_is_post_request() || ! isset( $_POST['communitykit_member_privacy_save'] ) ) {
		return;
	}

	check_admin_referer( 'communitykit_member_privacy' );

	$member_id = (int) bp_displayed_user_id();
	if ( ! $member_id || ! bp_core_can_edit_settings() ) {
		return;
	}

	$posted = isset( $_POST['communitykit_member_privacy'] ) && is_array( $_POST['communitykit_member_privacy'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['communitykit_member_privacy'] ) ) : array();
	foreach ( communitykit_member_privacy_asked( $member_id ) as $question => $text ) {
		if ( ! isset( $text['options'] ) ) {
			communitykit_member_privacy_set( $member_id, $question, empty( $posted[ $question ] ) ? 'no' : 'yes' );
		} elseif ( isset( $posted[ $question ], $text['options'][ $posted[ $question ] ] ) && $posted[ $question ] !== $text['answer'] ) {
			// An answer left as it was stays as stored, also when it names
			// friends while the Friends component is off.
			communitykit_member_privacy_set( $member_id, $question, $posted[ $question ] );
		}
	}

	/**
	 * Fires after a member's privacy settings were saved.
	 *
	 * @since 1.6.0
	 *
	 * @param int $member_id Member.
	 */
	do_action( 'communitykit_member_privacy_saved', $member_id );

	bp_core_add_message( __( 'Your privacy settings have been saved.', 'communitykit-for-buddypress' ) );
	bp_core_redirect( communitykit_member_privacy_url( $member_id ) );
}

/**
 * Prints the screen.
 *
 * @since 1.6.0
 */
function communitykit_member_privacy_screen_content() {
	$member_id = (int) bp_displayed_user_id();
	$asked     = communitykit_member_privacy_asked( $member_id );
	$tables    = array(
		array( __( 'Profile and contact', 'communitykit-for-buddypress' ), __( 'Who', 'communitykit-for-buddypress' ), array_intersect_key( $asked, array_flip( array( 'profile', 'requests', 'messages' ) ) ) ),
		array( __( 'What others can find', 'communitykit-for-buddypress' ), __( 'Show', 'communitykit-for-buddypress' ), array_intersect_key( $asked, array_flip( array( 'listed', 'active' ) ) ) ),
	);
	?>
	<h2 class="screen-heading communitykit-mp-heading"><?php esc_html_e( 'Privacy', 'communitykit-for-buddypress' ); ?></h2>
	<form class="standard-form communitykit-mp" id="communitykit-member-privacy" method="post" action="<?php echo esc_url( communitykit_member_privacy_url( $member_id ) ); ?>">
		<p class="bp-feedback info communitykit-mp-intro"><?php esc_html_e( 'Site administrators always see your profile and your posts, and your name and picture stay with everything you write.', 'communitykit-for-buddypress' ); ?></p>

		<?php foreach ( $tables as $table ) : ?>
			<?php
			if ( ! $table[2] ) {
				continue;
			}
			?>
			<table class="notification-settings communitykit-mp-table">
				<thead>
					<tr>
						<th class="title" scope="col"><?php echo esc_html( $table[0] ); ?></th>
						<th class="communitykit-mp-answer" scope="col"><?php echo esc_html( $table[1] ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $table[2] as $question => $text ) : ?>
						<?php
						$id   = 'communitykit-mp-' . $question;
						$name = 'communitykit_member_privacy[' . $question . ']';
						?>
						<tr class="<?php echo isset( $text['options'] ) ? 'communitykit-mp-list' : 'communitykit-mp-check'; ?>">
							<th scope="row" class="communitykit-mp-question">
								<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $text['label'] ); ?></label>
								<span class="communitykit-mp-explain" id="<?php echo esc_attr( $id . '-explain' ); ?>"><?php echo esc_html( $text['explain'] ); ?></span>
							</th>
							<td class="communitykit-mp-answer">
								<?php if ( isset( $text['options'] ) ) : ?>
									<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" aria-describedby="<?php echo esc_attr( $id . '-explain' ); ?>">
										<?php foreach ( $text['options'] as $value => $label ) : ?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $text['answer'], $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php else : ?>
									<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="yes" aria-describedby="<?php echo esc_attr( $id . '-explain' ); ?>" <?php checked( 'yes', $text['answer'] ); ?> />
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>

		<?php wp_nonce_field( 'communitykit_member_privacy' ); ?>
		<div class="submit">
			<input type="submit" name="communitykit_member_privacy_save" id="communitykit-mp-submit" class="auto" value="<?php esc_attr_e( 'Save Changes', 'communitykit-for-buddypress' ); ?>" />
		</div>
	</form>
	<?php
}
