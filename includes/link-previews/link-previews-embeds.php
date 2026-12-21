<?php
/**
 * Link Previews, CMP-07: BuddyPress's own embeds (YouTube, Vimeo and every
 * oEmbed provider WordPress knows) in posts and replies, made to fit the
 * screen. BuddyPress already embeds and lazy-loads them; what it lacks is a
 * responsive size: the player keeps the provider's fixed width and height
 * (500 by 281 for YouTube), which overflows a phone and leaves a fixed
 * height on a wide column. See docs/features/link-previews.md.
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks the embeds in.
 *
 * @since 1.5.0
 */
function buddy_extras_link_previews_embeds_setup() {
	add_filter( 'bp_embed_oembed_html', 'buddy_extras_link_previews_responsive_embed', 20, 2 );
}

/**
 * Wraps a player (an iframe with a width and a height) in a box of the same
 * aspect ratio that fills the column. WordPress's own post embeds (a quote
 * and an iframe that sizes itself) are left as they are.
 *
 * @since 1.5.0
 *
 * @param string $html Embed.
 * @param string $url  URL.
 * @return string
 */
function buddy_extras_link_previews_responsive_embed( $html, $url = '' ) {
	$html = (string) $html;
	if ( false === stripos( $html, '<iframe' ) || false !== strpos( $html, 'wp-embedded-content' ) || false !== strpos( $html, 'buddy-extras-embed' ) ) {
		return $html;
	}

	$tags = new WP_HTML_Tag_Processor( $html );
	if ( ! $tags->next_tag( array( 'tag_name' => 'iframe' ) ) ) {
		return $html;
	}
	$width  = (int) $tags->get_attribute( 'width' );
	$height = (int) $tags->get_attribute( 'height' );
	if ( $width < 1 || $height < 1 ) {
		return $html;
	}

	/**
	 * Whether an embed gets the responsive box.
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $wrap Players with a size.
	 * @param string $html Embed.
	 * @param string $url  URL.
	 */
	if ( ! apply_filters( 'buddy_extras_link_previews_responsive_embed', true, $html, (string) $url ) ) {
		return $html;
	}

	wp_enqueue_style( 'buddy_extras_link_previews' );
	return '<div class="buddy-extras-embed" style="aspect-ratio: ' . esc_attr( $width . ' / ' . $height ) . '">' . $html . '</div>';
}
