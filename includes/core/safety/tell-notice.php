<?php
/**
 * Safety: the notice at the top of every page for a member who is warned or
 * suspended, and "I understand".
 *
 * This is how a warning or suspension reaches its member; the notification
 * and the email are extra. The words come from
 * buddy_extras_safety_notice_lines(), as the moderator's preview does.
 *
 * Where it stands, the first of these the page reaches:
 *
 * | Place | For |
 * | --- | --- |
 * | action `buddy_extras_safety_notice` | a theme that places it itself |
 * | action `buddy_classic_inside_wrapper` | Buddy Classic: under its header, inside what scrolls on a phone |
 * | after the header template part | block themes: under the site's header |
 * | `wp_body_open` | other themes |
 * | `wp_footer` | themes without wp_body_open(); a script moves it up |
 *
 * Whether there is anything to say is in user meta WordPress has already
 * loaded, so nobody else's page costs a query.
 *
 * A suspension is open on the first page and folded from the second on. That
 * it was seen is remembered in a cookie with the suspension's id: the server
 * prints it folded at once, it works without JavaScript, and a new
 * suspension is open again.
 *
 * @package Buddy_Extras
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Action and nonce of "I understand" (on the gate's list of what a suspended
 * member may do).
 */
const BUDDY_EXTRAS_ACKNOWLEDGE_ACTION = 'buddy_extras_acknowledge_warning';

/**
 * Cookie with the id of the suspension this browser has shown.
 */
const BUDDY_EXTRAS_SUSPENSION_SEEN_COOKIE = 'buddy_extras_suspension_seen';

add_action( 'wp_enqueue_scripts', 'buddy_extras_safety_notice_assets' );
add_filter( 'template_include', 'buddy_extras_safety_remember_seen', PHP_INT_MAX );

add_action( 'buddy_extras_safety_notice', 'buddy_extras_safety_print_notices' );
add_action( 'buddy_classic_inside_wrapper', 'buddy_extras_safety_print_notices_early', 5 );
add_filter( 'render_block_core/template-part', 'buddy_extras_safety_notices_after_header', 10, 2 );
add_action( 'wp_body_open', 'buddy_extras_safety_print_notices_body', 5 );
add_action( 'wp_footer', 'buddy_extras_safety_print_notices_footer', 5 );

add_action( 'wp_ajax_' . BUDDY_EXTRAS_ACKNOWLEDGE_ACTION, 'buddy_extras_safety_acknowledge_ajax' );
add_action( 'admin_post_' . BUDDY_EXTRAS_ACKNOWLEDGE_ACTION, 'buddy_extras_safety_acknowledge_post' );
add_action( 'admin_post_nopriv_' . BUDDY_EXTRAS_ACKNOWLEDGE_ACTION, 'buddy_extras_safety_acknowledge_login' );

/*
 * ---------------------------------------------------------------------------
 * Whether
 * ---------------------------------------------------------------------------
 */

/**
 * Whether a member has a notice. No query for a member whose user meta is
 * loaded.
 *
 * @since 1.7.0
 *
 * @param int|null $user_id Member; null = the current user.
 * @return bool
 */
function buddy_extras_safety_has_notice( $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;

	return $user_id > 0 && ( buddy_extras_is_suspended( $user_id ) || (int) get_user_meta( $user_id, BUDDY_EXTRAS_WARNING_META, true ) > 0 );
}

/**
 * Whether this request is a page of the site that can carry the notice: not
 * wp-admin, AJAX, REST, a feed, or an embed in somebody else's page.
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function buddy_extras_safety_is_page() {
	return ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! wp_doing_cron()
		&& ! ( defined( 'IFRAME_REQUEST' ) && IFRAME_REQUEST )
		&& did_action( 'wp' ) && ! is_feed() && ! is_embed() && ! is_robots();
}

/**
 * What a member has to read now: the suspension first, then the oldest
 * warning they have not answered.
 *
 * @since 1.7.0
 *
 * @param int $user_id Member.
 * @return array<int, array> Rows of Buddy_Extras_Member_Actions.
 */
function buddy_extras_safety_notice_rows( $user_id ) {
	$user_id = (int) $user_id;
	$rows    = array();

	$suspension = buddy_extras_get_suspension( $user_id );
	if ( null !== $suspension ) {
		$rows[] = $suspension;
	}

	$open = $user_id > 0 ? (int) get_user_meta( $user_id, BUDDY_EXTRAS_WARNING_META, true ) : 0;
	if ( $open > 0 ) {
		$warning = buddy_extras_safety_row_of( $open, $user_id );
		if ( null !== $warning && null === $warning->date_seen ) {
			$rows[] = get_object_vars( $warning );
		} else {
			// The row is gone or answered: set the user meta right.
			buddy_extras_sync_open_warning( $user_id );
		}
	}

	return $rows;
}

/*
 * ---------------------------------------------------------------------------
 * What
 * ---------------------------------------------------------------------------
 */

/**
 * The sentences under the title, as paragraphs.
 *
 * @since 1.7.0
 *
 * @param array $row  Row of a warning or suspension.
 * @param array $skip Lines to leave out (keys of buddy_extras_safety_notice_lines()).
 * @return array<string, string> Escaped HTML by line.
 */
function buddy_extras_safety_notice_paragraphs( array $row, array $skip = array( 'title' ) ) {
	$html = array();
	foreach ( array_diff_key( buddy_extras_safety_notice_lines( $row ), array_flip( $skip ) ) as $key => $line ) {
		$text = esc_html( $line );
		if ( 'message' === $key ) {
			$text = nl2br( $text );
		} elseif ( 'contact' === $key ) {
			$text = make_clickable( $text );
		} elseif ( 'about' === $key ) {
			$text = buddy_extras_safety_link_about( $text, (string) $row['object_type'], (int) $row['object_id'], (int) $row['user_id'] );
		}
		$html[ $key ] = '<p class="buddy-extras-safety-' . esc_attr( $key ) . '">' . $text . '</p>';
	}

	return $html;
}

/**
 * Links what a warning is about, while the member can open it: its quoted
 * text, or the whole line when it has none. Plain words once it is gone.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $html    The line, escaped.
 * @param string $type    Reportable type.
 * @param int    $id      Object id.
 * @param int    $user_id Member.
 * @return string HTML.
 */
function buddy_extras_safety_link_about( $html, $type, $id, $user_id ) {
	// The types of things are Reporting and Moderation's (Buddy Extras Pro).
	if ( ! function_exists( 'buddy_extras_reportable_load' ) || ! function_exists( 'buddy_extras_reportable_call' ) ) {
		return $html;
	}
	$thing = buddy_extras_reportable_load( $type, $id );
	if ( null === $thing || false === buddy_extras_reportable_call( $type, 'can_see', $thing, $user_id ) ) {
		return $html;
	}
	$link = (string) buddy_extras_reportable_call( $type, 'link', $thing );
	if ( '' === $link ) {
		return $html;
	}

	$text = esc_html( buddy_extras_safety_shorten( (string) buddy_extras_reportable_call( $type, 'excerpt', $thing ), 60 ) );
	$at   = '' !== $text ? strrpos( $html, $text ) : false;
	$open = '<a href="' . esc_url( $link ) . '">';

	return false === $at ? $open . $html . '</a>' : substr( $html, 0, $at ) . $open . $text . '</a>' . substr( $html, $at + strlen( $text ) );
}

/**
 * The button "I understand": a form, so that it works without JavaScript.
 * It carries the id of the warning it stands under, because a second press
 * must not answer the next warning unread.
 *
 * @since 1.7.0
 *
 * @param int $id Row of the warning.
 * @return string HTML.
 */
function buddy_extras_safety_understand_form( $id ) {
	// From AJAX the next warning's form leads back to the page, not to admin-ajax.php.
	$back = wp_doing_ajax() || ! isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_get_raw_referer() : esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );

	return '<form class="buddy-extras-safety-understand" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">'
		. '<input type="hidden" name="action" value="' . esc_attr( BUDDY_EXTRAS_ACKNOWLEDGE_ACTION ) . '" />'
		. '<input type="hidden" name="warning" value="' . esc_attr( (string) $id ) . '" />'
		. '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( $back ) . '" />'
		. wp_nonce_field( BUDDY_EXTRAS_ACKNOWLEDGE_ACTION . '_' . (int) $id, '_wpnonce', false, false )
		. '<button type="submit" class="button">' . esc_html__( 'I understand', 'buddy-extras' ) . '</button></form>';
}

/**
 * One notice.
 *
 * @since 1.7.0
 *
 * @param array $row    Row of a warning or suspension.
 * @param bool  $folded Only the first sentence, with "Details" (a suspension).
 * @return string HTML.
 */
function buddy_extras_safety_notice_html( array $row, $folded = false ) {
	$suspended = Buddy_Extras_Member_Actions::SUSPENSION === $row['kind'];
	$title     = '<strong>' . esc_html( buddy_extras_safety_notice_lines( $row )['title'] ) . '</strong>';
	$rest      = implode( '', buddy_extras_safety_notice_paragraphs( $row ) );

	if ( $suspended && $folded ) {
		$body = '<details><summary>' . $title . ' <span class="buddy-extras-safety-details">' . esc_html__( 'Details', 'buddy-extras' ) . '</span></summary>' . $rest . '</details>';
	} else {
		$body = '<p class="buddy-extras-safety-title">' . $title . '</p>' . $rest . ( $suspended ? '' : buddy_extras_safety_understand_form( (int) $row['id'] ) );
	}

	// Legacy's notices have no sign; Nouveau and Buddy Classic have this one.
	$icon = 'legacy' === buddy_extras_ui_flavour() ? '' : '<span class="buddy-extras-safety-icon" aria-hidden="true"><svg viewBox="0 0 20 20" width="20" height="20" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M10 2 1 18h18L10 2ZM9 8h2v5H9V8Zm0 6h2v2H9v-2Z"/></svg></span>';

	return '<section class="buddy-extras-safety-notice" data-kind="' . esc_attr( (string) $row['kind'] ) . '" tabindex="-1" aria-label="' . esc_attr__( 'From the moderators', 'buddy-extras' ) . '">'
		. $icon . '<div class="buddy-extras-safety-text">' . $body . '</div></section>';
}

/**
 * The notices of a member with the box around them, '' when there is nothing
 * to say.
 *
 * @since 1.7.0
 *
 * @param int  $user_id Member.
 * @param bool $move    For a script: move it to the top of the page.
 * @return string HTML.
 */
function buddy_extras_safety_notices_html( $user_id, $move = false ) {
	if ( ! buddy_extras_safety_has_notice( $user_id ) ) {
		return '';
	}

	// The page of a warning or suspension says it all itself.
	$shown = buddy_extras_safety_page_row();
	$html  = '';
	foreach ( buddy_extras_safety_notice_rows( $user_id ) as $row ) {
		if ( null === $shown || $shown->id !== (int) $row['id'] ) {
			$html .= buddy_extras_safety_notice_html( $row, buddy_extras_safety_was_seen( (int) $row['id'] ) );
		}
	}

	return '<div class="buddy-extras-safety-notices buddy-extras-safety-notices--' . esc_attr( buddy_extras_ui_flavour() ) . '"' . ( $move ? ' data-move' : '' ) . '>'
		. $html . '<p class="buddy-extras-safety-status" role="status" tabindex="-1"></p></div>';
}

/*
 * ---------------------------------------------------------------------------
 * Where
 * ---------------------------------------------------------------------------
 */

/**
 * The notices of the current member for this page, once: a later place gets
 * nothing.
 *
 * @since 1.7.0
 * @access private
 *
 * @param bool $move See buddy_extras_safety_notices_html().
 * @return string HTML.
 */
function buddy_extras_safety_take_notices( $move = false ) {
	static $taken = false;

	if ( $taken || ! buddy_extras_safety_has_notice() || ! buddy_extras_safety_is_page() ) {
		return '';
	}
	$taken = true;

	return buddy_extras_safety_notices_html( get_current_user_id(), $move );
}

/**
 * Prints the notices here: `do_action( 'buddy_extras_safety_notice' )` in a
 * theme. A theme whose place comes after wp_body_open() also calls
 * add_theme_support( 'buddy-extras-safety-notice' ), which keeps the automatic
 * places before it empty; wp_footer stays, for a page without that place.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_print_notices() {
	echo wp_kses( buddy_extras_safety_take_notices(), buddy_extras_allowed_html() );
}

/**
 * Prints them in Buddy Classic, under its header.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_print_notices_early() {
	if ( ! current_theme_supports( 'buddy-extras-safety-notice' ) ) {
		buddy_extras_safety_print_notices();
	}
}

/**
 * Adds them to a block theme's page, after the site's header. The template
 * is rendered before wp_body_open, which then prints nothing.
 *
 * @since 1.7.0
 *
 * @param string $html  The template part.
 * @param array  $block Block.
 * @return string
 */
function buddy_extras_safety_notices_after_header( $html, $block ) {
	$slug = (string) ( $block['attrs']['slug'] ?? '' );
	if ( ( false === strpos( $slug, 'header' ) && 'header' !== ( $block['attrs']['tagName'] ?? '' ) ) || current_theme_supports( 'buddy-extras-safety-notice' ) ) {
		return $html;
	}

	return $html . buddy_extras_safety_take_notices();
}

/**
 * Prints them at the start of the page, except in Buddy Classic, which has a
 * better place further on.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_print_notices_body() {
	if ( ! buddy_extras_buddy_classic_theme_active() ) {
		buddy_extras_safety_print_notices_early();
	}
}

/**
 * Prints them at the end of a page that had no other place. The script moves
 * them to the top; without it they can be read here.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_print_notices_footer() {
	echo wp_kses( buddy_extras_safety_take_notices( true ), buddy_extras_allowed_html() );
}

/**
 * The stylesheet and the script, for a member who has a notice or reads its
 * page.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_notice_assets() {
	if ( ! buddy_extras_safety_is_page() || ( ! buddy_extras_safety_has_notice() && null === buddy_extras_safety_page_row() ) ) {
		return;
	}

	wp_enqueue_style( 'buddy_extras_safety_notice', BUDDY_EXTRAS_URL . 'assets/css/safety-notice.css', array(), BUDDY_EXTRAS_VERSION );
	wp_enqueue_script( 'buddy_extras_safety_notice', BUDDY_EXTRAS_URL . 'assets/js/safety-notice.js', array(), BUDDY_EXTRAS_VERSION, true );
	wp_localize_script( 'buddy_extras_safety_notice', 'buddyExtrasSafetyNotice', array( 'ajaxUrl' => admin_url( 'admin-ajax.php', 'relative' ) ) );
}

/*
 * ---------------------------------------------------------------------------
 * Folding a suspension
 * ---------------------------------------------------------------------------
 */

/**
 * Whether this browser has shown a suspension on an earlier page.
 *
 * @since 1.7.0
 *
 * @param int $id Row of the suspension.
 * @return bool
 */
function buddy_extras_safety_was_seen( $id ) {
	return isset( $_COOKIE[ BUDDY_EXTRAS_SUSPENSION_SEEN_COOKIE ] ) && is_string( $_COOKIE[ BUDDY_EXTRAS_SUSPENSION_SEEN_COOKIE ] )
		&& absint( $_COOKIE[ BUDDY_EXTRAS_SUSPENSION_SEEN_COOKIE ] ) === $id;
}

/**
 * Remembers that this page shows the suspension. Hooked on the choice of the
 * template, the last moment before output: a request that only redirects has
 * shown nothing.
 *
 * @since 1.7.0
 *
 * @param string $template Template, kept.
 * @return string
 */
function buddy_extras_safety_remember_seen( $template ) {
	$stored = buddy_extras_is_suspended() ? buddy_extras_stored_suspension( get_current_user_id() ) : null;
	// A page the browser fetches ahead may never be looked at.
	$ahead = isset( $_SERVER['HTTP_SEC_PURPOSE'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_PURPOSE'] ) ), 'prefetch' );
	if ( null === $stored || $ahead || headers_sent() || ! buddy_extras_safety_is_page() || buddy_extras_safety_was_seen( $stored['id'] ) ) {
		return $template;
	}

	setcookie(
		BUDDY_EXTRAS_SUSPENSION_SEEN_COOKIE,
		(string) $stored['id'],
		array(
			'expires'  => $stored['until'] > 0 ? $stored['until'] : time() + YEAR_IN_SECONDS,
			'path'     => (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ),
			'domain'   => (string) COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);

	return $template;
}

/*
 * ---------------------------------------------------------------------------
 * "I understand"
 * ---------------------------------------------------------------------------
 */

/**
 * Answers the warning a member saw. Pressing twice, or in two tabs, answers
 * one warning only and is no mistake.
 *
 * @since 1.7.0
 *
 * @param int    $user_id Member, the current user.
 * @param int    $id      Row of the warning they saw.
 * @param string $nonce   Nonce of its form.
 * @return bool False when the request is not theirs or too old: nothing changed.
 */
function buddy_extras_safety_answer_warning( $user_id, $id, $nonce ) {
	if ( $user_id <= 0 || $id <= 0 || ! wp_verify_nonce( $nonce, BUDDY_EXTRAS_ACKNOWLEDGE_ACTION . '_' . $id ) ) {
		return false;
	}
	$row = buddy_extras_safety_row_of( $id, $user_id );
	if ( null === $row || Buddy_Extras_Member_Actions::WARNING !== $row->kind ) {
		return false;
	}
	if ( null !== $row->date_seen ) {
		return true;
	}

	return (int) get_user_meta( $user_id, BUDDY_EXTRAS_WARNING_META, true ) === $id && true === buddy_extras_acknowledge_warning( $user_id );
}

/**
 * Reads the form of "I understand" and answers the warning.
 *
 * @since 1.7.0
 * @access private
 *
 * @return int Row of the answered warning, 0 when nothing was answered.
 */
function buddy_extras_safety_acknowledge_request() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is read here and checked in buddy_extras_safety_answer_warning().
	$id    = isset( $_POST['warning'] ) && is_scalar( $_POST['warning'] ) ? absint( $_POST['warning'] ) : 0;
	$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	return buddy_extras_safety_answer_warning( get_current_user_id(), $id, $nonce ) ? $id : 0;
}

/**
 * "I understand" with JavaScript: what to say, and the next warning if there
 * is one.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_acknowledge_ajax() {
	$id = buddy_extras_safety_acknowledge_request();
	if ( 0 === $id ) {
		// The script then sends the form itself, which comes back with a fresh page.
		wp_send_json_error( null, 403 );
	}

	$user_id = get_current_user_id();
	$next    = '';
	foreach ( buddy_extras_safety_notice_rows( $user_id ) as $row ) {
		if ( Buddy_Extras_Member_Actions::WARNING === $row['kind'] ) {
			$next = buddy_extras_safety_notice_html( $row );
		}
	}

	wp_send_json_success(
		array(
			'id'       => $id,
			'next'     => $next,
			'answered' => buddy_extras_safety_answered_sentence( buddy_extras_safety_row_of( $id, $user_id ) ),
			'message'  => buddy_extras_notifications_available()
				? __( 'The notice is gone. You can read the warning again under Notifications.', 'buddy-extras' )
				: __( 'The notice is gone.', 'buddy-extras' ),
		)
	);
}

/**
 * "I understand" without JavaScript: back to the same page. When nothing was
 * answered (a page that was open for days) the notice is still there, with a
 * fresh button.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_acknowledge_post() {
	buddy_extras_safety_acknowledge_request();
	wp_safe_redirect( buddy_extras_safety_back_url() );
	exit;
}

/**
 * The button pressed after the member was logged out: log in, then back.
 *
 * @since 1.7.0
 */
function buddy_extras_safety_acknowledge_login() {
	wp_safe_redirect( wp_login_url( buddy_extras_safety_back_url() ) );
	exit;
}

/**
 * The page the button stood on.
 *
 * @since 1.7.0
 * @access private
 *
 * @return string
 */
function buddy_extras_safety_back_url() {
	return wp_validate_redirect( (string) wp_get_raw_referer(), home_url( '/' ) );
}
