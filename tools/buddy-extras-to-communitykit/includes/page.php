<?php
/**
 * Tools > Move to CommunityKit: what will happen, the button, and the result.
 *
 * @package CommunityKit_Move
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The address of the page.
 *
 * @return string
 */
function communitykit_move_url() {
	return admin_url( 'tools.php?page=communitykit-move' );
}

/**
 * Adds the page.
 */
function communitykit_move_menu() {
	add_management_page( 'Move to CommunityKit', 'Move to CommunityKit', 'manage_options', 'communitykit-move', 'communitykit_move_page' );
}
add_action( 'admin_menu', 'communitykit_move_menu' );

/**
 * A link to the page in the plugin's row.
 *
 * @param string[] $links Links.
 * @return string[]
 */
function communitykit_move_links( $links ) {
	array_unshift( $links, sprintf( '<a href="%s">Start</a>', esc_url( communitykit_move_url() ) ) );
	return $links;
}
add_filter( 'plugin_action_links_buddy-extras-to-communitykit/buddy-extras-to-communitykit.php', 'communitykit_move_links' );

/**
 * Checks who asks.
 */
function communitykit_move_check_request() {
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'activate_plugins' ) ) {
		wp_die( 'You are not allowed to do this.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'communitykit_move' );
}

/**
 * The button: closes the site and switches both plugins off. The move needs a request without them.
 */
function communitykit_move_start() {
	communitykit_move_check_request();

	if ( empty( $_POST['backup'] ) && ! communitykit_move_running() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in communitykit_move_check_request().
		wp_safe_redirect( add_query_arg( 'need', 'backup', communitykit_move_url() ) );
		exit;
	}
	if ( communitykit_move_problems() ) {
		wp_safe_redirect( communitykit_move_url() );
		exit;
	}
	update_option( COMMUNITYKIT_MOVE_STATE, array( 'status' => 'running' ), true );
	deactivate_plugins( array( COMMUNITYKIT_MOVE_OLD, 'buddy-classic-extras/buddy-classic-extras.php', COMMUNITYKIT_MOVE_NEW ) );

	wp_safe_redirect( add_query_arg( array( 'action' => 'communitykit_move_run', '_wpnonce' => wp_create_nonce( 'communitykit_move' ) ), admin_url( 'admin-post.php' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
	exit;
}
add_action( 'admin_post_communitykit_move_start', 'communitykit_move_start' );

/**
 * The move, and CommunityKit on. The site opens again only when all of it worked.
 */
function communitykit_move_do() {
	communitykit_move_check_request();

	if ( communitykit_move_running() ) {
		$state = array( 'status' => 'running' );
		try {
			$state['report'] = communitykit_move_run();
			$active          = activate_plugin( COMMUNITYKIT_MOVE_NEW );
			if ( is_wp_error( $active ) ) {
				$state['error'] = 'CommunityKit could not be activated: ' . $active->get_error_message();
			} else {
				$state['status'] = 'done';
			}
		} catch ( Throwable $e ) {
			$state['error'] = $e->getMessage();
		}
		update_option( COMMUNITYKIT_MOVE_STATE, $state, true );
	}
	wp_safe_redirect( communitykit_move_url() );
	exit;
}
add_action( 'admin_post_communitykit_move_run', 'communitykit_move_do' );

/**
 * The titles of the published posts and pages with the slideshow's shortcode.
 *
 * @return string[]
 */
function communitykit_move_slides_pages() {
	global $wpdb;
	return $wpdb->get_col( "SELECT post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE '%[buddy_classic_slides%' LIMIT 20" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One look at a page an administrator opens once.
}

/**
 * Prints the page.
 */
function communitykit_move_page() {
	$state   = get_option( COMMUNITYKIT_MOVE_STATE, array() );
	$state   = is_array( $state ) ? $state : array();
	$running = communitykit_move_running();
	$theme   = wp_get_theme( 'buddy-classic' );
	echo '<div class="wrap"><h1>Move to CommunityKit</h1>';

	if ( 'done' === ( $state['status'] ?? '' ) ) {
		echo '<div class="notice notice-success inline"><p><strong>Done. CommunityKit is on and your site is open again.</strong></p></div><p>Your settings were moved, and with them:</p><ul class="ul-disc">';
		foreach ( (array) ( $state['report'] ?? array() ) as $word => $number ) {
			printf( '<li>%s %s</li>', esc_html( number_format_i18n( (int) $number ) ), esc_html( (string) $word ) );
		}
		echo '</ul><h2>What to do now</h2><ol>';
		if ( 'buddy-classic' === get_template() && version_compare( (string) $theme->get( 'Version' ), '1.5.0', '<' ) ) {
			echo '<li>Update the Buddy Classic theme to 1.5.0 or newer. Older versions do not know CommunityKit.</li>';
		}
		if ( 'buddy-classic' !== get_template() && communitykit_move_slides_pages() ) {
			printf( '<li>These pages have a slideshow of the Buddy Classic theme, which your theme does not show. Take the shortcode <code>[buddy_classic_slides]</code> out: %s.</li>', esc_html( implode( ', ', communitykit_move_slides_pages() ) ) );
		}
		printf( '<li>Look at your settings under <a href="%s">Settings &gt; CommunityKit</a>, and at a few pages of your community.</li>', esc_url( admin_url( 'options-general.php?page=communitykit' ) ) );
		printf( '<li>Delete Buddy Extras and Buddy Extras to CommunityKit on the <a href="%s">Plugins screen</a>. Nothing of your site goes with them.</li></ol></div>', esc_url( admin_url( 'plugins.php' ) ) );
		return;
	}

	$problems = communitykit_move_problems();
	if ( ! empty( $state['error'] ) ) {
		printf( '<div class="notice notice-error inline"><p><strong>The move stopped.</strong> %s</p><p>Visitors see a message that the site is being updated. Nothing is lost: choose Go on to try again from where it stopped. If it stops again, put your backup back.</p></div>', esc_html( (string) $state['error'] ) );
	} elseif ( $running ) {
		echo '<div class="notice notice-warning inline"><p>The move was started and has not finished. Visitors see a message that the site is being updated. Choose Go on.</p></div>';
	} elseif ( isset( $_GET['need'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses a message.
		echo '<div class="notice notice-error inline"><p>Make a backup first, and tick the box.</p></div>';
	}

	echo '<p>Buddy Extras is now called CommunityKit for BuddyPress. This moves your settings and what your members stored with Buddy Extras: follows, blocks, reactions, saved posts, who can see a post, privacy choices, warnings and suspensions. Posts, likes and members are BuddyPress’s own and stay as they are.</p>';

	if ( $problems ) {
		echo '<h2>Not yet</h2><ul class="ul-disc">';
		foreach ( $problems as $problem ) {
			printf( '<li>%s</li>', esc_html( $problem ) );
		}
		echo '</ul></div>';
		return;
	}

	echo '<h2>What happens</h2><ol><li>Visitors and members see a message that the site is being updated, so nobody sees a post that is not meant for them.</li><li>Buddy Extras is switched off, and its records get their new names.</li><li>Everything is checked, CommunityKit is switched on, and the site opens again.</li></ol><p>This usually takes a few seconds, on a big community longer. Do not close this window.</p>';
	if ( 'buddy-classic' === get_template() && version_compare( (string) $theme->get( 'Version' ), '1.5.0', '<' ) ) {
		echo '<p><strong>Your theme:</strong> update Buddy Classic to 1.5.0 or newer right after the move. Older versions do not know CommunityKit.</p>';
	}
	echo '<p><strong>Your own code:</strong> a child theme or snippet that uses names starting with <code>buddy_extras_</code> or <code>bc_extras_</code> needs the new names. This plugin does not change code.</p>';

	printf( '<form method="post" action="%s"><input type="hidden" name="action" value="communitykit_move_start">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'communitykit_move' );
	if ( ! $running ) {
		echo '<p><label><input type="checkbox" name="backup" value="1" required> I made a backup of the database and the uploads folder. The way back is putting that backup back.</label></p>';
	}
	submit_button( $running ? 'Go on' : 'Move to CommunityKit' );
	echo '</form></div>';
}
