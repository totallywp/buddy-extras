<?php
/**
 * Interface layer: the tools of the activity post form (the "composer").
 *
 * One toolbar per post form, printed by PHP in every pack:
 *
 * - Buddy Classic (and any theme that fires it): inside the theme's icon
 *   area, on buddy_classic_activity_post_form_icons (the theme's
 *   `#whats-new-icons` is the toolbar).
 * - bp-legacy's form, and a form without the theme's action (a child
 *   theme's copy of bp-legacy's or BuddyBoss 4.x's post-form.php): in
 *   `div.communitykit-photo-tools` on bp_activity_post_form_options. The
 *   class name is historical (the photo uploader was the first tool); Buddy
 *   Classic's css/extras.css and child themes style it, so it stays.
 * - Nouveau: the same `div.communitykit-photo-tools`, which Nouveau prints
 *   into its `tmpl-activity-post-form-options` template and so builds anew
 *   each time the form opens.
 *
 * Every form gets exactly one toolbar: the fallback stands down for a form
 * that fired the theme's action, while the theme integrates CommunityKit
 * (the rule the photo uploader had since 1.1.0). assets/js/composer.js gives
 * the tools' scripts the same events in every pack.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The registered composer tools, by id.
 *
 * @since 1.5.0
 * @access private
 *
 * @return array<string, array>
 */
function &communitykit_ui_composer_tool_registry() {
	static $tools = array();

	return $tools;
}

/**
 * Registers a tool of the post form's toolbar.
 *
 * Arguments:
 * - `label` (string|callable): the button's text (for screen readers when
 *   it has an icon);
 * - `icon` (string): a Dashicons name without the prefix;
 * - `script`, `style` (handles): loaded when the toolbar is printed (in
 *   the footer); the script registers its events with
 *   communityKit.composer.register( id, {...} ) and depends on
 *   `communitykit_composer`;
 * - `show` (callable( $context ): bool; default: logged-in members);
 * - `order` (int; default 10; the photo uploader is 10);
 * - `module` (string): the module that must be active, and that the member
 *   must be allowed to use (communitykit_member_can_use()); '' for none;
 * - `render` (callable( $context, $flavour, $links ): string): markup of its
 *   own instead of the layer's button (the photo uploader); '' prints nothing.
 *   With `$links` the other tools are links with the pack's button class;
 * - `enqueue` (callable): loads anything else it needs, when the toolbar
 *   is printed.
 *
 * @since 1.5.0
 *
 * @param string $id   Unique id.
 * @param array  $args Arguments, see above.
 * @return bool
 */
function communitykit_register_composer_tool( $id, array $args = array() ) {
	static $seq = 0;

	$id = sanitize_key( (string) $id );
	if ( '' === $id ) {
		return false;
	}

	$args = wp_parse_args(
		$args,
		array(
			'label'   => '',
			'icon'    => '',
			'script'  => '',
			'style'   => '',
			'show'    => null,
			'order'   => 10,
			'module'  => '',
			'render'  => null,
			'enqueue' => null,
		)
	);

	$args['id']     = $id;
	$args['order']  = (int) $args['order'];
	$args['module'] = (string) $args['module'];
	$args['script'] = (string) $args['script'];
	$args['style']  = (string) $args['style'];
	foreach ( array( 'show', 'render', 'enqueue' ) as $key ) {
		$args[ $key ] = is_callable( $args[ $key ] ) ? $args[ $key ] : null;
	}
	$args['_seq'] = ++$seq;

	$tools        = &communitykit_ui_composer_tool_registry();
	$tools[ $id ] = $args;

	// Only once something is registered: Nouveau gives its form an options
	// area (its template) only when bp_activity_post_form_options has a hook.
	if ( ! has_action( 'bp_activity_post_form_options', 'communitykit_ui_print_fallback_toolbar' ) ) {
		add_action( 'buddy_classic_activity_post_form_icons', 'communitykit_ui_print_theme_toolbar' );
		add_action( 'bp_activity_post_form_options', 'communitykit_ui_print_fallback_toolbar' );
	}

	return true;
}

/**
 * Removes a composer tool.
 *
 * @since 1.5.0
 *
 * @param string $id Tool id.
 * @return bool Whether it was registered.
 */
function communitykit_unregister_composer_tool( $id ) {
	$tools = &communitykit_ui_composer_tool_registry();
	$id    = sanitize_key( (string) $id );
	if ( ! isset( $tools[ $id ] ) ) {
		return false;
	}
	unset( $tools[ $id ] );

	return true;
}

/**
 * The composer tools, sorted by `order`.
 *
 * @since 1.5.0
 *
 * @return array<string, array>
 */
function communitykit_composer_tools() {
	return communitykit_ui_sort( communitykit_ui_composer_tool_registry() );
}

/**
 * The composer tools whose module is active and that the current member
 * gets, sorted.
 *
 * @since 1.5.0
 * @access private
 *
 * @param string $context Form: `post`.
 * @return array<string, array>
 */
function communitykit_ui_active_composer_tools( $context = 'post' ) {
	return array_filter(
		communitykit_composer_tools(),
		function ( $tool ) use ( $context ) {
			return communitykit_ui_module_active( $tool ) && communitykit_ui_member_can( $tool ) && ( $tool['show'] ? (bool) call_user_func( $tool['show'], $context ) : is_user_logged_in() );
		}
	);
}

/**
 * The markup of the tools of a form, in order (without the toolbar).
 *
 * @since 1.5.0
 *
 * @param string $context Form: `post`.
 * @param bool   $links   Whether the tools are links with the pack's button
 *                        class instead of `<button>`s: in bp-legacy's own
 *                        place for them, as it styles no `<button>` in that form.
 * @return string
 */
function communitykit_ui_composer_tools_html( $context = 'post', $links = false ) {
	$flavour = communitykit_ui_flavour();
	$html    = '';

	foreach ( communitykit_ui_active_composer_tools( $context ) as $tool ) {
		if ( $tool['render'] ) {
			$tool_html = (string) call_user_func( $tool['render'], $context, $flavour, $links );
			if ( '' !== $tool_html ) {
				communitykit_ui_enqueue_item( $tool, true );
			}
			$html .= $tool_html;
			continue;
		}

		$label = is_callable( $tool['label'] ) ? (string) call_user_func( $tool['label'] ) : (string) $tool['label'];
		$icon  = '' !== $tool['icon'] ? '<span class="dashicons dashicons-' . esc_attr( $tool['icon'] ) . '" aria-hidden="true"></span>' : '';

		$html .= ( $links ? '<a href="#" role="button" class="button ' : '<button type="button" class="' )
			. 'communitykit-composer-tool communitykit-composer-tool--' . esc_attr( $tool['id'] ) . '" data-communitykit-tool="' . esc_attr( $tool['id'] ) . '" aria-expanded="false">'
			. $icon . '<span class="communitykit-composer-tool__label' . ( '' !== $icon ? ' bp-screen-reader-text' : '' ) . '">' . esc_html( $label ) . '</span>' . ( $links ? '</a>' : '</button>' );
		wp_enqueue_style( 'communitykit_ui' );
		communitykit_ui_enqueue_item( $tool, true );
	}

	// Only where a toolbar is printed: bp-legacy prints the form with the
	// page, Nouveau its form templates on wp_footer 10, both before the
	// footer scripts. Pages without a post form load none of this.
	if ( '' !== $html ) {
		wp_enqueue_script( 'communitykit_composer' );
	}

	/**
	 * Filters the tools of a post form.
	 *
	 * @since 1.5.0
	 *
	 * @param string $html    Markup.
	 * @param string $context Form.
	 */
	return (string) apply_filters( 'communitykit_ui_composer_tools_html', $html, $context );
}

/**
 * Prints the tools in the theme's icon area (buddy_classic_activity_post_form_icons).
 *
 * @since 1.5.0
 */
function communitykit_ui_print_theme_toolbar() {
	echo wp_kses( communitykit_ui_composer_tools_html( 'post' ), communitykit_allowed_html() );
}

/**
 * Prints the toolbar in bp-legacy's and Nouveau's post form
 * (bp_activity_post_form_options), unless the form fired the theme's icons
 * action and the theme integrates CommunityKit.
 *
 * @since 1.5.0
 */
function communitykit_ui_print_fallback_toolbar() {
	// How often the theme's icons action had run at the previous form.
	static $icons_before = 0;

	$icons        = did_action( 'buddy_classic_activity_post_form_icons' );
	$had_icons    = $icons > $icons_before;
	$icons_before = $icons;
	if ( communitykit_theme_integration() && $had_icons ) {
		return;
	}

	// This form's toolbar was already printed elsewhere (communitykit_ui_print_toolbar_here()).
	if ( communitykit_ui_toolbar_placed( false ) ) {
		return;
	}

	$tools = communitykit_ui_composer_tools_html( 'post', 'legacy' === communitykit_ui_flavour() );
	if ( '' === $tools ) {
		return;
	}

	// The whitespace is the one the uploader's fallback printed before 1.5.0.
	echo "\t<div class=\"communitykit-photo-tools\">\n\t\t" . wp_kses( $tools, communitykit_allowed_html() ) . "\t</div>\n\t";
}

/**
 * Whether the toolbar of the form being printed was already placed by
 * communitykit_ui_print_toolbar_here().
 *
 * @since 1.5.0
 * @access private
 *
 * @param bool|null $set True: mark it placed (for the form's coming
 *                       bp_activity_post_form_options); false: read and
 *                       forget; null: read only.
 * @return bool Whether it was placed, before this call.
 */
function communitykit_ui_toolbar_placed( $set = null ) {
	static $placed = false;

	$was = $placed;
	if ( null !== $set ) {
		$placed = (bool) $set;
	}

	return $was;
}

/**
 * Prints the post form's toolbar here instead of on
 * bp_activity_post_form_options: the same `div.communitykit-photo-tools`
 * the tools' scripts know, with the same tools and assets. That form's
 * bp_activity_post_form_options then prints no second toolbar (one toolbar
 * per form); a form whose template never fires it keeps this one.
 *
 * Call it inside `<form id="whats-new-form">`, before the form's
 * bp_activity_post_form_options (bp-legacy's bp_before_activity_post_form),
 * and only where the fallback toolbar would print: not with Buddy Classic's
 * icon area, and never into Nouveau's templates (built in the browser).
 *
 * @since 1.5.0
 *
 * @param string $css_class More classes for the toolbar.
 * @return bool Whether a toolbar was printed (false: no tool for this member;
 *              the fallback then prints none either).
 */
function communitykit_ui_print_toolbar_here( $css_class = '' ) {
	$tools = communitykit_ui_composer_tools_html( 'post' );
	if ( '' === $tools ) {
		return false;
	}

	$classes = trim( 'communitykit-photo-tools ' . (string) $css_class );
	echo "\t<div class=\"" . esc_attr( $classes ) . "\">\n\t\t" . wp_kses( $tools, communitykit_allowed_html() ) . "\t</div>\n\t";
	communitykit_ui_toolbar_placed( true );

	return true;
}
