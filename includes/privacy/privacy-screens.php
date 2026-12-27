<?php
/**
 * Block and Mute: what members see and use. The Block and Mute buttons in
 * the profile header and the members directory (Legacy, Nouveau, Buddy
 * Classic), the confirmation, the "Blocked members" and "Muted members"
 * screens under Settings, and the handlers (a plain form or link that works
 * without JavaScript, and the same through AJAX). Loaded only while the
 * module is active.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the module (enforcement and screens).
 *
 * @since 1.5.0
 */
function communitykit_privacy_setup() {
	communitykit_privacy_enforce_setup();

	add_action( 'bp_setup_nav', 'communitykit_privacy_setup_nav', 100 );
	add_action( 'bp_member_header_actions', 'communitykit_privacy_header_buttons', 100 );
	add_action( 'bp_directory_members_actions', 'communitykit_privacy_directory_buttons', 100 );
	add_filter( 'bp_nouveau_get_members_buttons', 'communitykit_privacy_nouveau_buttons', 100, 4 );
	add_action( 'bp_actions', 'communitykit_privacy_handle_request', 5 );
	add_action( 'wp_ajax_communitykit_privacy', 'communitykit_privacy_ajax' );
	add_action( 'wp_enqueue_scripts', 'communitykit_privacy_assets', 20 );
}

/**
 * The Settings sub-screen slugs.
 *
 * @since 1.5.0
 *
 * @param string $type block or mute.
 * @return string
 */
function communitykit_privacy_slug( $type ) {
	return 'mute' === $type ? 'muted-members' : 'blocked-members';
}

/**
 * Address of a member's Blocked or Muted members screen.
 *
 * @since 1.5.0
 *
 * @param string $type    block or mute.
 * @param int    $user_id Member (default the logged-in one).
 * @return string
 */
function communitykit_privacy_screen_url( $type, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : (int) bp_loggedin_user_id();

	return bp_members_get_user_url(
		$user_id,
		bp_members_get_path_chunks( array( bp_get_settings_slug(), communitykit_privacy_slug( $type ) ) )
	);
}

/**
 * Adds "Blocked members" and "Muted members" to the member's Settings.
 *
 * @since 1.5.0
 */
function communitykit_privacy_setup_nav() {
	if ( ! bp_is_active( 'settings' ) ) {
		return;
	}

	$parent_slug = bp_get_settings_slug();
	$parent_url  = bp_displayed_user_id() ? bp_displayed_user_url( bp_members_get_path_chunks( array( $parent_slug ) ) ) : '';
	$types       = array( 'block' => __( 'Blocked members', 'communitykit-for-buddypress' ) );
	if ( communitykit_privacy_mute_offered() || ( bp_displayed_user_id() && communitykit_privacy_list( (int) bp_displayed_user_id(), 'mute' ) ) ) {
		$types['mute'] = __( 'Muted members', 'communitykit-for-buddypress' );
	}

	$position = 60;
	foreach ( $types as $type => $name ) {
		bp_core_new_subnav_item(
			array(
				'name'            => $name,
				'slug'            => communitykit_privacy_slug( $type ),
				'parent_url'      => $parent_url,
				'parent_slug'     => $parent_slug,
				'screen_function' => 'mute' === $type ? 'communitykit_privacy_screen_muted' : 'communitykit_privacy_screen_blocked',
				'position'        => $position++,
				'user_has_access' => bp_core_can_edit_settings() && ! communitykit_visibility_is_moderator( (int) bp_displayed_user_id() ),
			),
			'members'
		);
	}
}

/**
 * The Blocked members screen.
 *
 * @since 1.5.0
 */
function communitykit_privacy_screen_blocked() {
	add_action( 'bp_template_content', 'communitykit_privacy_screen_blocked_content' );
	bp_core_load_template( array( 'members/single/plugins' ) );
}

/**
 * The Muted members screen.
 *
 * @since 1.5.0
 */
function communitykit_privacy_screen_muted() {
	add_action( 'bp_template_content', 'communitykit_privacy_screen_muted_content' );
	bp_core_load_template( array( 'members/single/plugins' ) );
}

/**
 * Prints the Blocked members screen.
 *
 * @since 1.5.0
 */
function communitykit_privacy_screen_blocked_content() {
	communitykit_privacy_screen_content( 'block' );
}

/**
 * Prints the Muted members screen.
 *
 * @since 1.5.0
 */
function communitykit_privacy_screen_muted_content() {
	communitykit_privacy_screen_content( 'mute' );
}

/**
 * Prints a Blocked or Muted members screen: the confirmation of a block
 * asked for without JavaScript, then the list with an Unblock or Unmute
 * button per member.
 *
 * @since 1.5.0
 *
 * @param string $type block or mute.
 */
function communitykit_privacy_screen_content( $type ) {
	$user_id = (int) bp_displayed_user_id();
	$action  = communitykit_privacy_screen_url( $type, $user_id );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a confirmation form, which has its own nonce.
	$confirm = 'block' === $type && isset( $_GET['block'] ) ? absint( $_GET['block'] ) : 0;
	if ( $confirm && communitykit_privacy_can( $user_id, $confirm, 'block' ) && ! communitykit_privacy_has( $user_id, $confirm, 'block' ) ) {
		$member = get_userdata( $confirm );
		?>
		<form class="standard-form communitykit-privacy-confirm" method="post" action="<?php echo esc_url( $action ); ?>">
			<h2 class="bp-screen-reader-text screen-heading">
				<?php
				/* translators: %s: member's display name. */
				echo esc_html( sprintf( __( 'Block %s?', 'communitykit-for-buddypress' ), $member ? $member->display_name : '' ) );
				?>
			</h2>
			<p><?php echo esc_html( communitykit_privacy_block_text( $member ? $member->display_name : '' ) ); ?></p>
			<?php wp_nonce_field( 'communitykit_privacy_' . $confirm, '_communitykit_privacy_nonce' ); ?>
			<input type="hidden" name="communitykit_privacy" value="block" />
			<input type="hidden" name="member" value="<?php echo esc_attr( (string) $confirm ); ?>" />
			<p class="submit">
				<input type="submit" class="button" value="<?php esc_attr_e( 'Block', 'communitykit-for-buddypress' ); ?>" />
				<a class="button" href="<?php echo esc_url( bp_members_get_user_url( $confirm ) ); ?>"><?php esc_html_e( 'Cancel', 'communitykit-for-buddypress' ); ?></a>
			</p>
		</form>
		<?php
	}

	$members = communitykit_privacy_list( $user_id, $type );
	cache_users( $members );
	?>
	<div class="communitykit-privacy-screen" data-communitykit-privacy-type="<?php echo esc_attr( $type ); ?>">
		<h2 class="screen-heading"><?php echo esc_html( 'mute' === $type ? __( 'Muted members', 'communitykit-for-buddypress' ) : __( 'Blocked members', 'communitykit-for-buddypress' ) ); ?></h2>
		<p class="info bp-feedback">
			<?php
			echo esc_html(
				'mute' === $type
					? __( 'You don\'t see posts from the members you muted. They are not told, and can still see your posts and contact you.', 'communitykit-for-buddypress' )
					: __( 'You and the members you blocked don\'t see each other and can\'t contact each other. They are not told. Unblocking does not bring back a friendship the block ended.', 'communitykit-for-buddypress' )
			);
			?>
		</p>
		<?php if ( ! $members ) : ?>
			<p class="communitykit-privacy-empty"><?php echo esc_html( 'mute' === $type ? __( 'You have not muted anyone.', 'communitykit-for-buddypress' ) : __( 'You have not blocked anyone.', 'communitykit-for-buddypress' ) ); ?></p>
		<?php else : ?>
			<ul class="communitykit-privacy-list item-list">
				<?php foreach ( $members as $member_id ) : ?>
					<?php $member = get_userdata( $member_id ); ?>
					<li class="communitykit-privacy-item" data-member-id="<?php echo esc_attr( (string) $member_id ); ?>">
						<span class="communitykit-privacy-avatar">
						<?php
						echo wp_kses(
							bp_core_fetch_avatar(
								array(
									'item_id' => $member_id,
									'type'    => 'thumb',
									'width'   => 40,
									'height'  => 40,
									'html'    => true,
									'alt'     => '',
								)
							),
							communitykit_allowed_html()
						);
						?>
						</span>
						<span class="communitykit-privacy-name"><?php echo esc_html( $member ? $member->display_name : '' ); ?></span>
						<form method="post" action="<?php echo esc_url( $action ); ?>" class="communitykit-privacy-undo">
							<?php wp_nonce_field( 'communitykit_privacy_' . $member_id, '_communitykit_privacy_nonce' ); ?>
							<input type="hidden" name="communitykit_privacy" value="<?php echo esc_attr( 'mute' === $type ? 'unmute' : 'unblock' ); ?>" />
							<input type="hidden" name="member" value="<?php echo esc_attr( (string) $member_id ); ?>" />
							<button type="submit" class="button communitykit-privacy-undo-button" data-communitykit-privacy="<?php echo esc_attr( 'mute' === $type ? 'unmute' : 'unblock' ); ?>" data-member-id="<?php echo esc_attr( (string) $member_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'communitykit_privacy_' . $member_id ) ); ?>">
								<?php
								echo esc_html( 'mute' === $type ? __( 'Unmute', 'communitykit-for-buddypress' ) : __( 'Unblock', 'communitykit-for-buddypress' ) );
								?>
								<span class="bp-screen-reader-text"><?php echo esc_html( $member ? $member->display_name : '' ); ?></span>
							</button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * The text of the Block confirmation.
 *
 * @since 1.5.0
 *
 * @param string $name Member's display name.
 * @return string
 */
function communitykit_privacy_block_text( $name ) {
	/* translators: %1$s: member's display name. */
	return sprintf( __( 'Block %1$s? You will no longer see each other\'s posts, profiles or names in lists, and neither of you can message, befriend, mention, tag or invite the other. Your friendship ends. %1$s is not told. You can unblock them under Settings > Blocked members.', 'communitykit-for-buddypress' ), $name );
}

/**
 * The buttons for one member: Block, and Mute or Unmute (when offered). None
 * on one's own profile, for logged-out visitors, or towards moderators.
 *
 * @since 1.5.0
 *
 * @param int $member_id Member the buttons act on.
 * @return array<string, array{text: string, href: string, class: string, attr: array<string, string>}> Key => text, href, class, attributes.
 */
function communitykit_privacy_buttons( $member_id ) {
	$viewer    = (int) bp_loggedin_user_id();
	$member_id = (int) $member_id;
	$buttons   = array();
	if ( ! $viewer || ! communitykit_privacy_can( $viewer, $member_id, 'block' ) ) {
		return $buttons;
	}

	$user  = get_userdata( $member_id );
	$name  = $user ? $user->display_name : '';
	$nonce = wp_create_nonce( 'communitykit_privacy_' . $member_id );

	$muted = communitykit_privacy_has( $viewer, $member_id, 'mute' );
	if ( communitykit_privacy_mute_offered() || $muted ) {
		$buttons['mute'] = array(
			'text'  => $muted ? __( 'Unmute', 'communitykit-for-buddypress' ) : __( 'Mute', 'communitykit-for-buddypress' ),
			'href'  => wp_nonce_url(
				add_query_arg(
					array(
						'communitykit_privacy' => $muted ? 'unmute' : 'mute',
						'member'               => $member_id,
					),
					bp_members_get_user_url( $member_id )
				),
				'communitykit_privacy_' . $member_id,
				'_communitykit_privacy_nonce'
			),
			'class' => 'communitykit-privacy-mute',
			'attr'  => array(
				'role'                      => 'button',
				'aria-pressed'              => $muted ? 'true' : 'false',
				'data-communitykit-privacy' => 'mute',
				'data-member-id'            => (string) $member_id,
				'data-nonce'                => $nonce,
				'data-label'                => __( 'Mute', 'communitykit-for-buddypress' ),
				'data-label-pressed'        => __( 'Unmute', 'communitykit-for-buddypress' ),
			),
		);
	}

	$buttons['block'] = array(
		'text'  => __( 'Block', 'communitykit-for-buddypress' ),
		'href'  => add_query_arg( 'block', $member_id, communitykit_privacy_screen_url( 'block', $viewer ) ),
		'class' => 'communitykit-privacy-block',
		'attr'  => array(
			'data-communitykit-privacy' => 'block',
			'data-member-id'            => (string) $member_id,
			'data-nonce'                => $nonce,
			'data-confirm'              => communitykit_privacy_block_text( $name ),
		),
	);

	return $buttons;
}

/**
 * Attributes as HTML.
 *
 * @since 1.5.0
 *
 * @param array<string, string> $attr Attributes.
 * @return string
 */
function communitykit_privacy_attr( $attr ) {
	$html = '';
	foreach ( $attr as $key => $value ) {
		$html .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
	}

	return $html;
}

/**
 * Prints the buttons the Legacy way (div.generic-button > a).
 *
 * @since 1.5.0
 *
 * @param int $member_id Member.
 */
function communitykit_privacy_print_buttons( $member_id ) {
	foreach ( communitykit_privacy_buttons( $member_id ) as $key => $button ) {
		echo wp_kses(
			sprintf(
				'<div class="generic-button communitykit-privacy-button" id="communitykit-privacy-%1$s-%2$d"><a href="%3$s" class="%4$s"%5$s>%6$s</a></div>',
				esc_attr( $key ),
				(int) $member_id,
				esc_url( $button['href'] ),
				esc_attr( $button['class'] ),
				communitykit_privacy_attr( $button['attr'] ),
				esc_html( $button['text'] )
			),
			communitykit_allowed_html()
		);
	}
}

/**
 * Legacy and Buddy Classic: the buttons in the profile header.
 *
 * @since 1.5.0
 */
function communitykit_privacy_header_buttons() {
	// Nouveau fires this action after printing its button list, which
	// already holds the buttons (communitykit_privacy_nouveau_buttons()).
	if ( communitykit_is_nouveau() ) {
		return;
	}
	communitykit_privacy_print_buttons( (int) bp_displayed_user_id() );
}

/**
 * Legacy and Buddy Classic: the buttons in a members directory row.
 *
 * @since 1.5.0
 */
function communitykit_privacy_directory_buttons() {
	// Nouveau fires this action after printing its button list, which
	// already holds the buttons (communitykit_privacy_nouveau_buttons()).
	if ( communitykit_is_nouveau() ) {
		return;
	}
	communitykit_privacy_print_buttons( (int) bp_get_member_user_id() );
}

/**
 * Nouveau: the buttons in the profile header and the directory rows, after
 * BuddyPress's own.
 *
 * @since 1.5.0
 *
 * @param array<string, mixed> $buttons Buttons.
 * @param int                  $user_id Member.
 * @param string               $type    profile, loop, ...
 * @param array<string, mixed> $args    Arguments.
 * @return array<string, mixed>
 */
function communitykit_privacy_nouveau_buttons( $buttons, $user_id, $type, $args = array() ) {
	if ( ! in_array( $type, array( 'profile', 'loop' ), true ) ) {
		return $buttons;
	}

	$parent_element = false;
	if ( ! empty( $args['container'] ) && 'ul' === $args['container'] ) {
		$parent_element = 'li';
	} elseif ( ! empty( $args['parent_element'] ) ) {
		$parent_element = $args['parent_element'];
	}
	$parent_class = ! empty( $args['parent_attr']['class'] ) ? $args['parent_attr']['class'] : '';

	$position = 200;
	foreach ( communitykit_privacy_buttons( (int) $user_id ) as $key => $button ) {
		$buttons[ 'communitykit_privacy_' . $key ] = array(
			'id'                => 'communitykit_privacy_' . $key,
			'position'          => $position++,
			'component'         => 'members',
			'must_be_logged_in' => true,
			'block_self'        => true,
			'parent_element'    => $parent_element,
			'button_element'    => 'a',
			'link_text'         => esc_html( $button['text'] ),
			'parent_attr'       => array(
				'id'    => 'communitykit-privacy-' . $key . '-' . (int) $user_id,
				'class' => trim( $parent_class . ' communitykit-privacy-button' ),
			),
			'button_attr'       => array_merge(
				array(
					'href'  => $button['href'],
					'class' => $button['class'],
				),
				$button['attr']
			),
		);
	}

	return $buttons;
}

/**
 * Does a block, unblock, mute or unmute for the logged-in member.
 *
 * @since 1.5.0
 *
 * @param string $what   block, unblock, mute or unmute.
 * @param int    $member Member.
 * @return bool Whether it is done.
 */
function communitykit_privacy_do( $what, $member ) {
	$viewer = (int) bp_loggedin_user_id();
	switch ( $what ) {
		case 'block':
			return communitykit_privacy_add( $viewer, $member, 'block' );
		case 'mute':
			return communitykit_privacy_add( $viewer, $member, 'mute' );
		case 'unblock':
			return communitykit_privacy_remove( $viewer, $member, 'block' );
		case 'unmute':
			return communitykit_privacy_remove( $viewer, $member, 'mute' );
	}

	return false;
}

/**
 * The plain requests (without JavaScript): the Block confirmation form,
 * Unblock and Unmute on the Settings screens (POST) and the Mute link (GET,
 * nonced, as BuddyPress's own friend links). Redirects back.
 *
 * @since 1.5.0
 */
function communitykit_privacy_handle_request() {
	if ( ! isset( $_REQUEST['communitykit_privacy'], $_REQUEST['member'] ) || ! is_user_logged_in() ) {
		return;
	}

	$what   = sanitize_key( wp_unslash( $_REQUEST['communitykit_privacy'] ) );
	$member = absint( $_REQUEST['member'] );
	$nonce  = isset( $_REQUEST['_communitykit_privacy_nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_communitykit_privacy_nonce'] ) ) : '';
	if ( ! in_array( $what, array( 'block', 'unblock', 'mute', 'unmute' ), true ) ) {
		return;
	}
	if ( ! wp_verify_nonce( $nonce, 'communitykit_privacy_' . $member ) ) {
		bp_core_add_message( __( 'There was a problem. Please try again.', 'communitykit-for-buddypress' ), 'error' );
		bp_core_redirect( bp_loggedin_user_url() );
	}

	$done = communitykit_privacy_do( $what, $member );
	if ( ! $done ) {
		bp_core_add_message( __( 'There was a problem. Please try again.', 'communitykit-for-buddypress' ), 'error' );
	} else {
		bp_core_add_message( communitykit_privacy_done_text( $what, $member ) );
	}

	// After a block the member's profile is gone for the blocker: go to the list.
	if ( 'block' === $what || 'unblock' === $what ) {
		bp_core_redirect( communitykit_privacy_screen_url( 'block' ) );
	}
	if ( 'unmute' === $what && bp_is_settings_component() ) {
		bp_core_redirect( communitykit_privacy_screen_url( 'mute' ) );
	}
	bp_core_redirect( bp_members_get_user_url( $member ) );
}

/**
 * What a member is told after an action.
 *
 * @since 1.5.0
 *
 * @param string $what   block, unblock, mute or unmute.
 * @param int    $member Member.
 * @return string
 */
function communitykit_privacy_done_text( $what, $member ) {
	$user = get_userdata( (int) $member );
	$name = $user ? $user->display_name : '';
	switch ( $what ) {
		case 'block':
			/* translators: %s: member's display name. */
			return sprintf( __( 'You blocked %s.', 'communitykit-for-buddypress' ), $name );
		case 'unblock':
			/* translators: %s: member's display name. */
			return sprintf( __( 'You unblocked %s.', 'communitykit-for-buddypress' ), $name );
		case 'mute':
			/* translators: %s: member's display name. */
			return sprintf( __( 'You muted %s.', 'communitykit-for-buddypress' ), $name );
	}

	/* translators: %s: member's display name. */
	return sprintf( __( 'You unmuted %s.', 'communitykit-for-buddypress' ), $name );
}

/**
 * The same actions through AJAX (action communitykit_privacy): JSON with
 * the message, the new state and, after a block, where to go.
 *
 * @since 1.5.0
 */
function communitykit_privacy_ajax() {
	$member = isset( $_POST['member'] ) ? absint( $_POST['member'] ) : 0;
	check_ajax_referer( 'communitykit_privacy_' . $member, 'nonce' );

	$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
	if ( ! is_user_logged_in() || ! in_array( $what, array( 'block', 'unblock', 'mute', 'unmute' ), true ) || ! communitykit_privacy_do( $what, $member ) ) {
		wp_send_json_error( array( 'message' => __( 'There was a problem. Please try again.', 'communitykit-for-buddypress' ) ) );
	}

	$data = array(
		'message' => communitykit_privacy_done_text( $what, $member ),
		'pressed' => in_array( $what, array( 'block', 'mute' ), true ),
	);
	if ( 'block' === $what ) {
		bp_core_add_message( $data['message'] );
		$data['redirect'] = communitykit_privacy_screen_url( 'block' );
	}

	wp_send_json_success( $data );
}

/**
 * The script and style, only where the buttons or the screens are: member
 * profiles (not one's own, apart from the Settings screens) and the members
 * directory, for logged-in members.
 *
 * @since 1.5.0
 */
function communitykit_privacy_assets() {
	if ( ! is_user_logged_in() || ! ( bp_is_user() || bp_is_members_directory() ) ) {
		return;
	}

	wp_enqueue_style( 'communitykit_privacy', COMMUNITYKIT_URL . 'assets/css/privacy.css', array(), COMMUNITYKIT_VERSION );
	wp_enqueue_script( 'communitykit_privacy', COMMUNITYKIT_URL . 'assets/js/privacy.js', array(), COMMUNITYKIT_VERSION, true );
	wp_localize_script(
		'communitykit_privacy',
		'communityKitPrivacy',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'error'   => __( 'There was a problem. Please try again.', 'communitykit-for-buddypress' ),
		)
	);
}
