<?php
/**
 * Interface layer: the buttons under an activity entry (bp_activity_entry_meta,
 * which bp-legacy's activity/entry.php, Nouveau's
 * bp_nouveau_activity_entry_buttons() and Buddy Classic's entry templates
 * fire) and under a reply (bp_activity_comment_options, fired by bp-legacy's
 * activity/comment.php and Nouveau's bp_nouveau_activity_comment_buttons()).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The registered entry actions, by id.
 *
 * @since 1.5.0
 * @access private
 *
 * @return array<string, array>
 */
function &buddy_extras_ui_entry_action_registry() {
	static $actions = array();

	return $actions;
}

/**
 * Registers a button under activity entries and/or replies.
 *
 * Arguments:
 * - `label` (string|callable( $activity ): string) the button's text;
 * - `label_pressed` (string|callable) the text while pressed (toggles);
 * - `icon` (string) a Dashicons name without the prefix (`star-filled`),
 *   shown by Nouveau, which prints its buttons as icons with
 *   screen-reader text;
 * - `where` (`activity`, `comment` or `both`; default `activity`);
 * - `show` (callable( $activity, $user_id ): bool; default: logged-in members);
 * - `attributes` (callable( $activity, $user_id ): array) extra attributes
 *   of the link (`data-*`, `href`, `title`);
 * - `pressed` (callable( $activity, $user_id ): bool|null) for a toggle: its
 *   state, printed as aria-pressed; null (default) for a plain button;
 * - `count` (callable( $activity ): int|null) a number shown after the label;
 * - `order` (int; default 10) lower first; the moved buttons use Edit 10,
 *   Album 20, Tag 30;
 * - `module` (string) the module that must be active, and that the member
 *   must be allowed to use (buddy_extras_member_can_use()); '' for none;
 * - `undo` (callable( $activity, $user_id ): bool; since 1.7.0) whether the
 *   button is there for a member who may not use the module, because it takes
 *   back what they did before (unsave, unpin, close a poll). It replaces
 *   `show` for them. A toggle is removed once it is no longer pressed;
 * - `theme_prints` (bool; default false) Buddy Classic prints this button
 *   in its own templates: the layer leaves it out while
 *   buddy_extras_theme_integration() is true;
 * - `render` (callable( $activity, $where, $flavour ): string) markup of
 *   its own instead of the layer's, for buttons whose markup themes already
 *   style (the moved Edit, Album and Tag buttons); '' prints nothing;
 * - `script`, `style` (handles) loaded on the screens with entries;
 * - `enqueue` (callable) loads what the button needs: with Nouveau on the
 *   screens with entries, with Legacy when the button is first printed.
 *
 * @since 1.5.0
 *
 * @param string $id   Unique id (letters, digits, `-`, `_`).
 * @param array  $args Arguments, see above.
 * @return bool Whether it was registered (false for an empty id).
 */
function buddy_extras_register_entry_action( $id, array $args = array() ) {
	static $seq = 0;

	$id = sanitize_key( (string) $id );
	if ( '' === $id ) {
		return false;
	}

	$args = wp_parse_args(
		$args,
		array(
			'label'         => '',
			'label_pressed' => '',
			'icon'          => '',
			'where'         => 'activity',
			'show'          => null,
			'attributes'    => null,
			'pressed'       => null,
			'count'         => null,
			'order'         => 10,
			'module'        => '',
			'undo'          => null,
			'theme_prints'  => false,
			'render'        => null,
			'script'        => '',
			'style'         => '',
			'enqueue'       => null,
		)
	);

	$args['id']           = $id;
	$args['where']        = in_array( $args['where'], array( 'activity', 'comment', 'both' ), true ) ? $args['where'] : 'activity';
	$args['order']        = (int) $args['order'];
	$args['module']       = (string) $args['module'];
	$args['theme_prints'] = (bool) $args['theme_prints'];
	$args['script']       = (string) $args['script'];
	$args['style']        = (string) $args['style'];
	foreach ( array( 'show', 'undo', 'attributes', 'pressed', 'count', 'render', 'enqueue' ) as $key ) {
		$args[ $key ] = is_callable( $args[ $key ] ) ? $args[ $key ] : null;
	}
	$args['_seq'] = ++$seq;

	$actions        = &buddy_extras_ui_entry_action_registry();
	$actions[ $id ] = $args;

	// The hooks only once something is registered.
	if ( ! has_action( 'bp_activity_entry_meta', 'buddy_extras_ui_print_entry_actions' ) ) {
		add_action( 'bp_activity_entry_meta', 'buddy_extras_ui_print_entry_actions' );
		add_action( 'bp_activity_comment_options', 'buddy_extras_ui_print_comment_actions' );
	}

	return true;
}

/**
 * Removes an entry action.
 *
 * @since 1.5.0
 *
 * @param string $id Action id.
 * @return bool Whether it was registered.
 */
function buddy_extras_unregister_entry_action( $id ) {
	$actions = &buddy_extras_ui_entry_action_registry();
	$id      = sanitize_key( (string) $id );
	if ( ! isset( $actions[ $id ] ) ) {
		return false;
	}
	unset( $actions[ $id ] );

	return true;
}

/**
 * A registered entry action, or null.
 *
 * @since 1.5.0
 *
 * @param string $id Action id.
 * @return array|null
 */
function buddy_extras_get_entry_action( $id ) {
	$actions = buddy_extras_ui_entry_action_registry();
	$id      = sanitize_key( (string) $id );

	return $actions[ $id ] ?? null;
}

/**
 * The entry actions, sorted by `order`.
 *
 * @since 1.5.0
 *
 * @param string $where `activity`, `comment`, or '' for all.
 * @return array<string, array>
 */
function buddy_extras_entry_actions( $where = '' ) {
	$actions = array();
	foreach ( buddy_extras_ui_entry_action_registry() as $id => $action ) {
		if ( '' === $where || 'both' === $action['where'] || $where === $action['where'] ) {
			$actions[ $id ] = $action;
		}
	}

	return buddy_extras_ui_sort( $actions );
}

/**
 * The entry actions whose module is active and which the layer prints (not
 * the theme's own), sorted.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $where `activity`, `comment`, or '' for all.
 * @return array<string, array>
 */
function buddy_extras_ui_active_entry_actions( $where = '' ) {
	$theme = 'theme' === buddy_extras_ui_flavour();

	return array_filter(
		buddy_extras_entry_actions( $where ),
		function ( $action ) use ( $theme ) {
			return buddy_extras_ui_module_active( $action ) && ! ( $theme && $action['theme_prints'] );
		}
	);
}

/**
 * The markup of the entry actions for an entry or reply.
 *
 * @since 1.5.0
 *
 * @param object|null $activity Activity item (a post or a reply).
 * @param string      $where    `activity` or `comment`.
 * @param int|null    $user_id  Viewer; null = the current user.
 * @return string
 */
function buddy_extras_ui_entry_actions_html( $activity, $where = 'activity', $user_id = null ) {
	if ( ! is_object( $activity ) || empty( $activity->id ) ) {
		return '';
	}

	$user_id = null === $user_id ? (int) get_current_user_id() : (int) $user_id;
	$flavour = buddy_extras_ui_flavour();
	$html    = '';

	foreach ( buddy_extras_ui_active_entry_actions( $where ) as $action ) {
		if ( ! buddy_extras_ui_member_can( $action, $user_id ) ) {
			if ( ! $action['undo'] || ! call_user_func( $action['undo'], $activity, $user_id ) ) {
				continue;
			}
		} elseif ( $action['show'] ? ! call_user_func( $action['show'], $activity, $user_id ) : $user_id <= 0 ) {
			continue;
		}

		$button = $action['render']
			? (string) call_user_func( $action['render'], $activity, $where, $flavour )
			: buddy_extras_ui_entry_action_markup( $action, $activity, $where, $flavour, $user_id );

		if ( '' === $button ) {
			continue;
		}

		// With Legacy, an action's assets load once it is printed; Nouveau
		// loads them with the page (buddy_extras_ui_enqueue_assets()).
		if ( 'nouveau' !== $flavour ) {
			buddy_extras_ui_enqueue_item( $action, true );
		}
		if ( ! $action['render'] ) {
			wp_enqueue_script( 'buddy_extras_entry_actions' );
			wp_enqueue_style( 'buddy_extras_ui' );
		}

		$html .= $button;
	}

	/**
	 * Filters the entry actions of an entry or reply.
	 *
	 * @since 1.5.0
	 *
	 * @param string $html     Markup.
	 * @param object $activity Activity item.
	 * @param string $where    `activity` or `comment`.
	 */
	return (string) apply_filters( 'buddy_extras_ui_entry_actions_html', $html, $activity, $where );
}

/**
 * The layer's markup of one action, in the pack's style:
 *
 * - Legacy (and Buddy Classic): `<a class="button bp-secondary-action">`
 *   under an entry, like BuddyPress's Favorite; under a reply a plain link
 *   with `bp-secondary-action`, like its Delete.
 * - Nouveau: `<div class="generic-button"><a class="button bp-secondary-action
 *   bp-tooltip">` with the icon and the text for screen readers, like its
 *   Favorite button; under a reply `<div class="generic-button"><a
 *   class="bp-secondary-action">` with the text, like its Reply and Delete.
 *
 * Every flavour adds `buddy-extras-action buddy-extras-action--{id}`,
 * `data-buddy-extras-action`, `data-activity-id`, `role="button"`,
 * `aria-pressed` for a toggle, and the labels as `data-label` /
 * `data-label-pressed` for the script's toggle helper.
 *
 * @since 1.5.0
 * @access private
 *
 * @param array  $action   Registered action.
 * @param object $activity Activity item.
 * @param string $where    `activity` or `comment`.
 * @param string $flavour  `legacy`, `nouveau` or `theme`.
 * @param int    $user_id  Viewer.
 * @return string
 */
function buddy_extras_ui_entry_action_markup( $action, $activity, $where, $flavour, $user_id ) {
	$label         = is_callable( $action['label'] ) ? (string) call_user_func( $action['label'], $activity ) : (string) $action['label'];
	$label_pressed = is_callable( $action['label_pressed'] ) ? (string) call_user_func( $action['label_pressed'], $activity ) : (string) $action['label_pressed'];
	$pressed       = $action['pressed'] ? (bool) call_user_func( $action['pressed'], $activity, $user_id ) : null;
	$count         = $action['count'] ? call_user_func( $action['count'], $activity ) : null;
	$text          = true === $pressed && '' !== $label_pressed ? $label_pressed : $label;
	$nouveau       = 'nouveau' === $flavour;

	$classes = array();
	if ( 'activity' === $where ) {
		$classes[] = 'button';
	}
	$classes[] = 'bp-secondary-action';
	if ( $nouveau && 'activity' === $where ) {
		$classes[] = 'bp-tooltip';
	}
	$classes[] = 'buddy-extras-action';
	$classes[] = 'buddy-extras-action--' . $action['id'];
	if ( true === $pressed ) {
		$classes[] = 'is-pressed';
	}

	$attributes = array(
		'href'                      => '#',
		'class'                     => implode( ' ', $classes ),
		'role'                      => 'button',
		'data-buddy-extras-action'  => $action['id'],
		'data-activity-id'          => (int) $activity->id,
		'data-label'                => $label,
		'data-label-pressed'        => '' !== $label_pressed ? $label_pressed : null,
		'aria-pressed'              => null === $pressed ? null : ( $pressed ? 'true' : 'false' ),
		'data-bp-tooltip'           => $nouveau && 'activity' === $where ? $text : null,
		'data-buddy-extras-context' => $where,
	);
	if ( null !== $pressed && ! buddy_extras_ui_member_can( $action, $user_id ) ) {
		$attributes['data-buddy-extras-undo'] = '1';
	}
	if ( $action['attributes'] ) {
		$attributes = array_merge( $attributes, (array) call_user_func( $action['attributes'], $activity, $user_id ) );
	}

	$count_html = null === $count ? '' : ' <span class="buddy-extras-action__count">' . (int) $count . '</span>';
	if ( $nouveau && 'activity' === $where ) {
		$inner = ( '' !== $action['icon'] ? '<span class="dashicons dashicons-' . esc_attr( $action['icon'] ) . '" aria-hidden="true"></span>' : '' )
			. '<span class="bp-screen-reader-text buddy-extras-action__label">' . esc_html( $text ) . '</span>' . $count_html;

		return '<div class="generic-button"><a' . buddy_extras_ui_attributes( $attributes ) . '>' . $inner . '</a></div>';
	}

	// Nouveau's reply buttons are text links, each in its own div.generic-button.
	if ( $nouveau ) {
		return '<div class="generic-button"><a' . buddy_extras_ui_attributes( $attributes ) . '><span class="buddy-extras-action__label">' . esc_html( $text ) . '</span>' . $count_html . '</a></div>';
	}

	return ' <a' . buddy_extras_ui_attributes( $attributes ) . '><span class="buddy-extras-action__label">' . esc_html( $text ) . '</span>' . $count_html . '</a>';
}

/**
 * Prints the entry actions of the current entry (bp_activity_entry_meta).
 *
 * @since 1.5.0
 */
function buddy_extras_ui_print_entry_actions() {
	global $activities_template;

	$activity = $activities_template->activity ?? null;
	if ( ! is_object( $activity ) ) {
		return;
	}

	echo wp_kses( buddy_extras_ui_entry_actions_html( $activity, 'activity' ), buddy_extras_allowed_html() );
}

/**
 * Prints the entry actions of the current reply (bp_activity_comment_options).
 *
 * @since 1.5.0
 */
function buddy_extras_ui_print_comment_actions() {
	$comment = function_exists( 'bp_activity_current_comment' ) ? bp_activity_current_comment() : null;
	if ( ! is_object( $comment ) || empty( $comment->id ) ) {
		return;
	}
	// The comment loop's items have no type.
	if ( empty( $comment->type ) ) {
		$comment->type = 'activity_comment';
	}

	echo wp_kses( buddy_extras_ui_entry_actions_html( $comment, 'comment' ), buddy_extras_allowed_html() );
}
