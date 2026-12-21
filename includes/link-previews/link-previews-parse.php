<?php
/**
 * Link Previews: reading a page's title, description, site name and picture
 * (Open Graph, Twitter card, then <title> and the meta description).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain text of at most `$length` characters: tags and entities gone,
 * whitespace collapsed.
 *
 * @since 1.5.0
 *
 * @param string $text   Text.
 * @param int    $length Characters.
 * @return string
 */
function buddy_extras_link_previews_plain( $text, $length ) {
	$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = wp_strip_all_tags( $text, true );
	$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	$text = wp_check_invalid_utf8( $text, true );
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $length ) {
		$text = rtrim( mb_substr( $text, 0, $length - 1, 'UTF-8' ) ) . '…';
	} elseif ( ! function_exists( 'mb_strlen' ) && strlen( $text ) > $length ) {
		$text = rtrim( substr( $text, 0, $length - 1 ) ) . '…';
	}
	return $text;
}

/**
 * Reads a page.
 *
 * @since 1.5.0
 *
 * @param string $html Page (at most the size cap).
 * @param string $url  The page's URL (for relative picture addresses and the site name).
 * @return array|WP_Error `url`, `title`, `description`, `site`, `image` (absolute http(s) URL or '').
 */
function buddy_extras_link_previews_parse( $html, $url ) {
	$html = (string) $html;
	// Only the head matters; a page without one is read up to its body.
	$end = stripos( $html, '</head>' );
	if ( false === $end ) {
		$end = stripos( $html, '<body' );
	}
	if ( false !== $end ) {
		$html = substr( $html, 0, $end );
	}

	$meta = array();
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( array( 'tag_name' => 'meta' ) ) ) {
		$key     = $tags->get_attribute( 'property' );
		$key     = is_string( $key ) && '' !== $key ? $key : $tags->get_attribute( 'name' );
		$content = $tags->get_attribute( 'content' );
		if ( ! is_string( $key ) || ! is_string( $content ) ) {
			continue;
		}
		$key = strtolower( trim( $key ) );
		if ( ! isset( $meta[ $key ] ) ) {
			$meta[ $key ] = $content;
		}
	}

	$title = '';
	if ( preg_match( '#<title\b[^>]*>(.*?)</title>#is', $html, $match ) ) {
		$title = $match[1];
	}

	$pick = function ( array $keys ) use ( $meta ) {
		foreach ( $keys as $key ) {
			if ( isset( $meta[ $key ] ) && '' !== trim( $meta[ $key ] ) ) {
				return $meta[ $key ];
			}
		}
		return '';
	};

	$result = array(
		'url'         => (string) $url,
		'title'       => buddy_extras_link_previews_plain( '' !== $pick( array( 'og:title', 'twitter:title' ) ) ? $pick( array( 'og:title', 'twitter:title' ) ) : $title, 200 ),
		'description' => buddy_extras_link_previews_plain( $pick( array( 'og:description', 'twitter:description', 'description' ) ), 300 ),
		'site'        => buddy_extras_link_previews_plain( $pick( array( 'og:site_name', 'application-name' ) ), 80 ),
		'image'       => '',
	);
	if ( '' === $result['site'] ) {
		$host           = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		$result['site'] = preg_replace( '/^www\./', '', strtolower( $host ) );
	}

	$image = trim( $pick( array( 'og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src' ) ) );
	if ( '' !== $image ) {
		$image = WP_Http::make_absolute_url( $image, (string) $url );
		if ( preg_match( '#^https?://#i', $image ) && strlen( $image ) <= 2048 ) {
			$result['image'] = esc_url_raw( $image, array( 'http', 'https' ) );
		}
	}

	if ( '' === $result['title'] ) {
		return new WP_Error( 'buddy_extras_preview_empty', 'The page has no title.' );
	}

	/**
	 * Filters what was read from a page.
	 *
	 * @since 1.5.0
	 *
	 * @param array  $result `url`, `title`, `description`, `site`, `image`.
	 * @param string $html   The page's head.
	 */
	return apply_filters( 'buddy_extras_link_previews_parsed', $result, $html );
}
