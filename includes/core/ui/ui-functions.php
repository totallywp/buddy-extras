<?php
/**
 * Interface layer: what the entry actions and the composer tools share (the
 * markup flavour, the screens, the assets).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The markup the layer prints: `theme` when the active theme integrates
 * Buddy Extras (Buddy Classic: bp-legacy's templates, styled by the theme),
 * `nouveau` with BuddyPress's Nouveau pack, else `legacy`.
 *
 * @since 1.5.0
 *
 * @return string
 */
function buddy_extras_ui_flavour() {
	if ( function_exists( 'buddy_extras_theme_integration' ) && buddy_extras_theme_integration() ) {
		$flavour = 'theme';
	} elseif ( function_exists( 'buddy_extras_is_nouveau' ) && buddy_extras_is_nouveau() ) {
		$flavour = 'nouveau';
	} else {
		$flavour = 'legacy';
	}

	/**
	 * Filters the markup flavour of the interface layer.
	 *
	 * @since 1.5.0
	 *
	 * @param string $flavour `theme`, `nouveau` or `legacy`.
	 */
	return (string) apply_filters( 'buddy_extras_ui_flavour', $flavour );
}

/**
 * Whether a registered item (action or tool) belongs to a module that is
 * active; an item without a module always is.
 *
 * @since 1.5.0
 * @access private
 *
 * @param array $item Registered item.
 * @return bool
 */
function buddy_extras_ui_module_active( $item ) {
	if ( '' === $item['module'] ) {
		return true;
	}

	return function_exists( 'buddy_extras_is_module_active' ) && buddy_extras_is_module_active( $item['module'] );
}

/**
 * Whether a member may use the feature an item belongs to ("Who Can Use
 * What"): what they may not use is not printed. An item without a module is
 * for everyone; Photos' items ask Photos themselves, as they also hold what
 * stays possible ("Remove tag").
 *
 * @since 1.7.0
 * @access private
 *
 * @param array    $item    Registered item.
 * @param int|null $user_id Member; null = the current user.
 * @return bool
 */
function buddy_extras_ui_member_can( $item, $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;

	return in_array( $item['module'], array( '', 'photos' ), true ) || $user_id <= 0 || buddy_extras_member_can_use( $item['module'], $user_id );
}

/**
 * Sorts registered items by `order`, then by registration.
 *
 * @since 1.5.0
 * @access private
 *
 * @param array<string, array> $items Items by id.
 * @return array<string, array>
 */
function buddy_extras_ui_sort( $items ) {
	uasort(
		$items,
		function ( $a, $b ) {
			return array( $a['order'], $a['_seq'] ) <=> array( $b['order'], $b['_seq'] );
		}
	);

	return $items;
}

/**
 * Whether the current page can show activity entries or the post form for
 * the current member: a BuddyPress page, or one another plugin says can (the
 * photos page of Buddy Media is a WordPress page).
 *
 * @since 1.5.0
 *
 * @return bool
 */
function buddy_extras_ui_is_screen() {
	$is = function_exists( 'is_buddypress' ) && is_buddypress();

	/**
	 * Filters whether the page can show activity entries or the post form,
	 * so the layer loads its scripts there (a page with an activity block,
	 * for instance).
	 *
	 * @since 1.5.0
	 *
	 * @param bool $is Whether it can.
	 */
	return (bool) apply_filters( 'buddy_extras_ui_is_screen', $is );
}

/**
 * The handles to load wherever the layer loads (buddy_extras_ui_enqueue_for()).
 *
 * @since 1.5.0
 * @access private
 *
 * @return array<string, string> Handle => `script` or `style`.
 */
function &buddy_extras_ui_extra_handles() {
	static $handles = array();

	return $handles;
}

/**
 * Loads a script or style (registered by then, at wp_enqueue_scripts 20 at
 * the latest) on the screens where the layer loads its own: where entries
 * or the post form can appear. For an action's or tool's own assets that do
 * not go through its `script`/`style` arguments.
 *
 * @since 1.5.0
 *
 * @param string $handle Handle.
 * @param string $type   `script` or `style`.
 */
function buddy_extras_ui_enqueue_for( $handle, $type = 'script' ) {
	$handles            = &buddy_extras_ui_extra_handles();
	$handles[ $handle ] = 'style' === $type ? 'style' : 'script';
}

/**
 * Registers the layer's script and style.
 *
 * - `buddy_extras_entry_actions` (assets/js/entry-actions.js, global
 *   buddyExtras.entryActions): the one click handler of the entry actions.
 * - `buddy_extras_composer` (assets/js/composer.js, global
 *   buddyExtras.composer): the post form's events. In the footer, enqueued
 *   only when a toolbar is printed (buddy_extras_ui_composer_tools_html()):
 *   bp-legacy prints the form in the page, Nouveau its form templates on
 *   wp_footer 10, both before the footer scripts are printed.
 * - `buddy_extras_ui` (assets/css/ui.css): the default look of actions and
 *   the toolbar.
 *
 * @since 1.5.0
 */
function buddy_extras_ui_register_assets() {
	wp_register_script( 'buddy_extras_entry_actions', BUDDY_EXTRAS_URL . 'assets/js/entry-actions.js', array(), BUDDY_EXTRAS_VERSION, true );
	wp_register_script( 'buddy_extras_composer', BUDDY_EXTRAS_URL . 'assets/js/composer.js', array( 'jquery' ), BUDDY_EXTRAS_VERSION, true );
	// Its buttons' icons are Dashicons, which nothing else loads on the front
	// end when the toolbar is hidden.
	wp_register_style( 'buddy_extras_ui', BUDDY_EXTRAS_URL . 'assets/css/ui.css', array( 'dashicons' ), BUDDY_EXTRAS_VERSION );
}

/**
 * Loads the assets of the active entry actions on the screens with entries,
 * for members. (Composer tools load theirs when their toolbar is printed:
 * buddy_extras_ui_composer_tools_html().)
 *
 * Nouveau prints the entries in an AJAX request after the page, and both
 * packs add entries later ("Load more", a new post), so nothing can wait
 * for the first button. An action's `enqueue` callback runs here only with
 * Nouveau; with Legacy it runs when the action is first printed (as Edit
 * Activity did before the layer).
 *
 * @since 1.5.0
 */
function buddy_extras_ui_enqueue_assets() {
	if ( ! is_user_logged_in() || ! buddy_extras_ui_is_screen() ) {
		return;
	}

	$nouveau = 'nouveau' === buddy_extras_ui_flavour();
	$actions = buddy_extras_ui_active_entry_actions();

	foreach ( $actions as $action ) {
		if ( null === $action['undo'] && ! buddy_extras_ui_member_can( $action ) ) {
			continue;
		}
		if ( null === $action['render'] ) {
			wp_enqueue_script( 'buddy_extras_entry_actions' );
			wp_enqueue_style( 'buddy_extras_ui' );
		}
		buddy_extras_ui_enqueue_item( $action, $nouveau );
	}

	foreach ( buddy_extras_ui_extra_handles() as $handle => $type ) {
		if ( 'style' === $type ) {
			wp_enqueue_style( $handle );
		} else {
			wp_enqueue_script( $handle );
		}
	}
}

/**
 * Enqueues an action's or tool's script and style, and runs its `enqueue`
 * callback when asked.
 *
 * @since 1.5.0
 * @access private
 *
 * @param array $item     Registered item.
 * @param bool  $callback Whether to run the `enqueue` callback.
 */
function buddy_extras_ui_enqueue_item( $item, $callback ) {
	if ( '' !== $item['script'] ) {
		wp_enqueue_script( $item['script'] );
	}
	if ( '' !== $item['style'] ) {
		wp_enqueue_style( $item['style'] );
	}
	if ( $callback && is_callable( $item['enqueue'] ) ) {
		call_user_func( $item['enqueue'] );
	}
}

/**
 * Builds an HTML attribute string (keys sanitised, values escaped; `true`
 * prints the bare attribute, `false` and null leave it out).
 *
 * @since 1.5.0
 * @access private
 *
 * @param array<string, mixed> $attributes Attributes.
 * @return string Leading space included when not empty.
 */
function buddy_extras_ui_attributes( $attributes ) {
	$html = '';
	foreach ( $attributes as $name => $value ) {
		$name = preg_replace( '/[^a-z0-9_:.-]/i', '', (string) $name );
		if ( '' === $name || false === $value || null === $value ) {
			continue;
		}
		$html .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) ) . '"';
	}

	return $html;
}
