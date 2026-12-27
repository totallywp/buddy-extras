<?php
/**
 * Link Previews: building a preview (cache, picture), storing it on a post,
 * and the cleanup when a post goes. Loaded whenever BuddyPress is active.
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activity meta holding a post's preview.
 */
const COMMUNITYKIT_LINK_PREVIEW_META = 'communitykit_link_preview';

/**
 * Activity meta holding the URL whose preview the author removed.
 */
const COMMUNITYKIT_LINK_PREVIEW_REMOVED_META = 'communitykit_link_preview_removed';

/**
 * Activity meta holding the picture file (relative to the uploads folder), for cleanup.
 */
const COMMUNITYKIT_LINK_PREVIEW_FILE_META = 'communitykit_link_preview_file';

/**
 * Transient prefix of the per-URL cache.
 */
const COMMUNITYKIT_LINK_PREVIEW_CACHE = 'communitykit_lp_';

/**
 * The folder, under the uploads folder, that holds the pictures.
 */
const COMMUNITYKIT_LINK_PREVIEW_DIR = 'communitykit/link-previews';

/**
 * Hooks that run whether or not the module is on.
 *
 * @since 1.5.0
 */
function communitykit_link_previews_setup_always() {
	add_action( 'bp_activity_after_delete', 'communitykit_link_previews_after_delete', 10, 1 );
}

/**
 * The URLs of a post's text, in order (the text as stored: plain URLs or links).
 *
 * The Rich Text Editor stores links as <a href="…">, and at bp_activity_add
 * the content is still slashed (href=\"…\"): a backslash ends an address
 * (it is never part of a valid one), as quotes and tags do.
 *
 * @since 1.5.0
 *
 * @param string $content Text.
 * @return string[]
 */
function communitykit_link_previews_urls( $content ) {
	$urls = array();
	if ( preg_match_all( '#https?://[^\s<>"\'`\\\\]+#i', (string) $content, $matches ) ) {
		foreach ( $matches[0] as $url ) {
			$url = html_entity_decode( rtrim( $url, '.,;:!?)]}\'"' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( ! in_array( $url, $urls, true ) ) {
				$urls[] = $url;
			}
		}
	}
	return $urls;
}

/**
 * Whether WordPress embeds a URL itself (an oEmbed provider or an embed
 * handler): BuddyPress then shows a player, not a card.
 *
 * @since 1.5.0
 *
 * @param string $url URL.
 * @return bool
 */
function communitykit_link_previews_is_embed( $url ) {
	$embed = false;
	if ( function_exists( '_wp_oembed_get_object' ) && false !== _wp_oembed_get_object()->get_provider( $url, array( 'discover' => false ) ) ) {
		$embed = true;
	}
	if ( ! $embed && isset( $GLOBALS['wp_embed'] ) && is_object( $GLOBALS['wp_embed'] ) && ! empty( $GLOBALS['wp_embed']->handlers ) ) {
		foreach ( (array) $GLOBALS['wp_embed']->handlers as $handlers ) {
			foreach ( (array) $handlers as $handler ) {
				if ( ! empty( $handler['regex'] ) && preg_match( $handler['regex'], $url ) ) {
					$embed = true;
					break 2;
				}
			}
		}
	}

	/**
	 * Whether a URL is shown as an embed (no preview card).
	 *
	 * @since 1.5.0
	 *
	 * @param bool   $embed Whether WordPress knows a provider or handler for it.
	 * @param string $url   URL.
	 */
	return (bool) apply_filters( 'communitykit_link_previews_is_embed', $embed, $url );
}

/**
 * The address patterns of what WordPress embeds itself (its oEmbed providers
 * and embed handlers), for the script: it shows no loading box for a link
 * that becomes a player. communitykit_link_previews_is_embed() decides.
 *
 * @since 1.5.0
 *
 * @return string[] Regular expressions, as "#…#" or "#…#i".
 */
function communitykit_link_previews_embed_patterns() {
	$patterns = array();
	if ( function_exists( '_wp_oembed_get_object' ) ) {
		foreach ( (array) _wp_oembed_get_object()->providers as $match => $provider ) {
			// As WP_oEmbed::get_provider() reads a provider given with asterisks.
			$match = (string) $match;
			if ( empty( $provider[1] ) ) {
				$match = '#' . str_replace( '___wildcard___', '(.+)', preg_quote( str_replace( '*', '___wildcard___', $match ), '#' ) ) . '#i';
				$match = (string) preg_replace( '|^#http\\\\\\://|', '#https?\://', $match );
			}
			$patterns[] = $match;
		}
	}
	if ( isset( $GLOBALS['wp_embed'] ) && is_object( $GLOBALS['wp_embed'] ) && ! empty( $GLOBALS['wp_embed']->handlers ) ) {
		foreach ( (array) $GLOBALS['wp_embed']->handlers as $handlers ) {
			foreach ( (array) $handlers as $handler ) {
				if ( ! empty( $handler['regex'] ) ) {
					$patterns[] = (string) $handler['regex'];
				}
			}
		}
	}
	return array_values( array_unique( $patterns ) );
}

/**
 * The first URL of a text that gets a card (not an embed), or ''.
 *
 * @since 1.5.0
 *
 * @param string $content Text.
 * @return string
 */
function communitykit_link_previews_first_url( $content ) {
	foreach ( communitykit_link_previews_urls( $content ) as $url ) {
		if ( ! communitykit_link_previews_is_embed( $url ) ) {
			return $url;
		}
	}
	return '';
}

/**
 * The cache key of a URL.
 *
 * @since 1.5.0
 *
 * @param string $url URL.
 * @return string
 */
function communitykit_link_previews_cache_key( $url ) {
	return COMMUNITYKIT_LINK_PREVIEW_CACHE . md5( (string) $url );
}

/**
 * Whether a URL's preview is cached (a card or a failure).
 *
 * @since 1.5.0
 *
 * @param string $url URL.
 * @return bool
 */
function communitykit_link_previews_is_cached( $url ) {
	return false !== get_transient( communitykit_link_previews_cache_key( $url ) );
}

/**
 * The preview of a URL: from the cache, or fetched once and cached (a
 * failure too, for less time).
 *
 * @since 1.5.0
 *
 * @param string $url URL.
 * @return array|WP_Error `url`, `title`, `description`, `site`, `image`, `file`.
 */
function communitykit_link_previews_get( $url ) {
	$key    = communitykit_link_previews_cache_key( $url );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		if ( isset( $cached['error'] ) ) {
			return new WP_Error( (string) $cached['error'], 'Cached failure.' );
		}
		// A picture removed since (its last post deleted): fetch it again below.
		if ( '' === $cached['file'] || file_exists( communitykit_link_previews_file_path( $cached['file'] ) ) ) {
			return $cached;
		}
	}

	$preview = communitykit_link_previews_fetch( $url );
	if ( is_wp_error( $preview ) ) {
		/**
		 * Seconds a failed fetch is remembered.
		 *
		 * @since 1.5.0
		 *
		 * @param int $seconds An hour.
		 */
		set_transient( $key, array( 'error' => $preview->get_error_code() ), (int) apply_filters( 'communitykit_link_previews_failure_ttl', HOUR_IN_SECONDS ) );
		return $preview;
	}

	/**
	 * Seconds a preview is kept for new posts of the same URL.
	 *
	 * @since 1.5.0
	 *
	 * @param int $seconds A day.
	 */
	set_transient( $key, $preview, (int) apply_filters( 'communitykit_link_previews_cache_ttl', DAY_IN_SECONDS ) );
	return $preview;
}

/**
 * Fetches and reads a page, and its picture as the settings say.
 *
 * @since 1.5.0
 *
 * @param string $url URL.
 * @return array|WP_Error
 */
function communitykit_link_previews_fetch( $url ) {
	$page = communitykit_link_previews_request( $url, array( 'text/html', 'application/xhtml+xml' ), COMMUNITYKIT_LINK_PREVIEWS_PAGE_MAX );
	if ( is_wp_error( $page ) ) {
		return $page;
	}
	$preview = communitykit_link_previews_parse( $page['body'], $url );
	if ( is_wp_error( $preview ) ) {
		return $preview;
	}
	// The card links to what the member wrote, not where it redirected.
	$preview['url']  = $url;
	$preview['file'] = '';

	$images = (string) communitykit_get_setting( 'link_previews_images' );
	if ( '' !== $preview['image'] && 'local' === $images ) {
		$file             = communitykit_link_previews_store_image( $preview['image'] );
		$preview['file']  = is_wp_error( $file ) ? '' : $file;
		$preview['image'] = '';
	} elseif ( 'remote' !== $images ) {
		$preview['image'] = '';
	}

	return $preview;
}

/**
 * Absolute path of a stored picture.
 *
 * @since 1.5.0
 *
 * @param string $file Relative to the uploads folder.
 * @return string
 */
function communitykit_link_previews_file_path( $file ) {
	$uploads = wp_upload_dir( null, false );
	return trailingslashit( $uploads['basedir'] ) . ltrim( (string) $file, '/' );
}

/**
 * URL of a stored picture.
 *
 * @since 1.5.0
 *
 * @param string $file Relative to the uploads folder.
 * @return string
 */
function communitykit_link_previews_file_url( $file ) {
	$uploads = wp_upload_dir( null, false );
	return trailingslashit( $uploads['baseurl'] ) . ltrim( (string) $file, '/' );
}

/**
 * Fetches a picture under the same rules and keeps a copy in
 * uploads/communitykit/link-previews/ (not an attachment: it is not in the
 * Media Library; it goes with the last post that shows it).
 *
 * @since 1.5.0
 *
 * @param string $url Picture URL.
 * @return string|WP_Error The file, relative to the uploads folder.
 */
function communitykit_link_previews_store_image( $url ) {
	$types = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
	);
	$image = communitykit_link_previews_request( $url, array_keys( $types ), COMMUNITYKIT_LINK_PREVIEWS_IMAGE_MAX );
	if ( is_wp_error( $image ) ) {
		return $image;
	}
	// The header is the server's word; the bytes must agree.
	$info = '' !== $image['body'] ? @getimagesizefromstring( $image['body'] ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Not a picture warns; false is the answer.
	if ( ! is_array( $info ) || empty( $info['mime'] ) || ! isset( $types[ $info['mime'] ] ) || empty( $info[0] ) || empty( $info[1] ) ) {
		return new WP_Error( 'communitykit_image_invalid', 'Not a picture.' );
	}

	$relative = COMMUNITYKIT_LINK_PREVIEW_DIR . '/' . md5( $url ) . '.' . $types[ $info['mime'] ];
	$path     = communitykit_link_previews_file_path( $relative );
	if ( file_exists( $path ) ) {
		return $relative;
	}
	if ( ! wp_mkdir_p( dirname( $path ) ) ) {
		return new WP_Error( 'communitykit_image_write', 'The uploads folder is not writable.' );
	}

	global $wp_filesystem;
	if ( ! $wp_filesystem ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}
	if ( ! $wp_filesystem || ! $wp_filesystem->put_contents( $path, $image['body'], FS_CHMOD_FILE ) ) {
		return new WP_Error( 'communitykit_image_write', 'The picture could not be saved.' );
	}

	// A smaller copy (cards are at most 600 pixels wide); an animated GIF stays as it is.
	if ( 'image/gif' !== $info['mime'] && ( $info[0] > 800 || $info[1] > 800 ) ) {
		$editor = wp_get_image_editor( $path );
		if ( ! is_wp_error( $editor ) && ! is_wp_error( $editor->resize( 800, 800 ) ) ) {
			$editor->save( $path );
		}
	}

	return $relative;
}

/**
 * Whether another post still shows a picture.
 *
 * @since 1.5.0
 *
 * @param string $file        Relative file.
 * @param int[]  $except_ids  Posts to leave out.
 * @return bool
 */
function communitykit_link_previews_file_in_use( $file, array $except_ids = array() ) {
	global $wpdb;
	$bp = buddypress();
	if ( empty( $bp->activity->table_name_meta ) ) {
		return false;
	}
	$except_ids = wp_parse_id_list( $except_ids );
	if ( ! $except_ids ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- BuddyPress's table; a fresh count is the point.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s AND meta_value = %s', $bp->activity->table_name_meta, COMMUNITYKIT_LINK_PREVIEW_FILE_META, $file ) ) > 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- BuddyPress's table; a fresh count is the point.
	$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s AND meta_value = %s AND activity_id NOT IN (' . implode( ',', array_fill( 0, count( $except_ids ), '%d' ) ) . ')', array_merge( array( $bp->activity->table_name_meta, COMMUNITYKIT_LINK_PREVIEW_FILE_META, $file ), $except_ids ) ) );
	return $count > 0;
}

/**
 * Deletes a picture no post shows any more.
 *
 * @since 1.5.0
 *
 * @param string $file       Relative file.
 * @param int[]  $except_ids Posts leaving.
 */
function communitykit_link_previews_maybe_delete_file( $file, array $except_ids = array() ) {
	$file = (string) $file;
	if ( '' === $file || 0 !== strpos( $file, COMMUNITYKIT_LINK_PREVIEW_DIR . '/' ) || false !== strpos( $file, '..' ) ) {
		return;
	}
	if ( communitykit_link_previews_file_in_use( $file, $except_ids ) ) {
		return;
	}
	wp_delete_file( communitykit_link_previews_file_path( $file ) );
}

/**
 * A post's preview, or null.
 *
 * @since 1.5.0
 *
 * @param int $activity_id Post.
 * @return array|null
 */
function communitykit_link_previews_for_activity( $activity_id ) {
	$preview = bp_activity_get_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_META, true );
	return is_array( $preview ) && ! empty( $preview['url'] ) && ! empty( $preview['title'] ) ? $preview : null;
}

/**
 * Stores a preview on a post (the picture's file in its own meta, for cleanup).
 *
 * @since 1.5.0
 *
 * @param int   $activity_id Post.
 * @param array $preview     Preview.
 */
function communitykit_link_previews_store( $activity_id, array $preview ) {
	$old  = communitykit_link_previews_for_activity( $activity_id );
	$keep = array_intersect_key( $preview, array_flip( array( 'url', 'title', 'description', 'site', 'image', 'file' ) ) );
	bp_activity_update_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_META, $keep );
	if ( ! empty( $keep['file'] ) ) {
		bp_activity_update_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_FILE_META, $keep['file'] );
	} else {
		bp_activity_delete_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_FILE_META );
	}
	if ( $old && ! empty( $old['file'] ) && ( empty( $keep['file'] ) || $old['file'] !== $keep['file'] ) ) {
		communitykit_link_previews_maybe_delete_file( $old['file'] );
	}
}

/**
 * Removes a post's preview (and its picture, unless another post shows it).
 *
 * @since 1.5.0
 *
 * @param int    $activity_id Post.
 * @param string $removed_url The URL the author does not want a card for ('' when the link went).
 */
function communitykit_link_previews_remove( $activity_id, $removed_url = '' ) {
	$old = communitykit_link_previews_for_activity( $activity_id );
	bp_activity_delete_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_META );
	bp_activity_delete_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_FILE_META );
	if ( '' !== $removed_url ) {
		bp_activity_update_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_REMOVED_META, esc_url_raw( $removed_url ) );
	}
	if ( $old && ! empty( $old['file'] ) ) {
		communitykit_link_previews_maybe_delete_file( $old['file'] );
	}
}

/**
 * Gives a post the preview of its first link, or takes it away when the link
 * went (on save and after an edit; never while a page is shown).
 *
 * @since 1.5.0
 *
 * @param int    $activity_id Post.
 * @param string $content     Its text.
 * @param bool   $off         The author removed the preview while writing.
 * @return array|null The stored preview.
 */
function communitykit_link_previews_attach( $activity_id, $content, $off = false ) {
	$url     = communitykit_link_previews_first_url( $content );
	$current = communitykit_link_previews_for_activity( $activity_id );
	$removed = (string) bp_activity_get_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_REMOVED_META, true );

	if ( '' === $url ) {
		if ( $current ) {
			communitykit_link_previews_remove( $activity_id );
		}
		return null;
	}
	if ( $off ) {
		communitykit_link_previews_remove( $activity_id, $url );
		return null;
	}
	if ( $current && $url === $current['url'] ) {
		return $current;
	}
	if ( esc_url_raw( $url ) === $removed ) {
		return null;
	}

	$preview = communitykit_link_previews_get( $url );
	if ( is_wp_error( $preview ) ) {
		if ( $current ) {
			communitykit_link_previews_remove( $activity_id );
		}
		return null;
	}
	bp_activity_delete_meta( (int) $activity_id, COMMUNITYKIT_LINK_PREVIEW_REMOVED_META );
	communitykit_link_previews_store( $activity_id, $preview );
	return communitykit_link_previews_for_activity( $activity_id );
}

/**
 * Deleted posts: their pictures go unless another post shows them (the meta
 * is still there when this runs; BuddyPress deletes it next).
 *
 * @since 1.5.0
 *
 * @param array $activities Deleted activities.
 */
function communitykit_link_previews_after_delete( $activities ) {
	$ids = array();
	foreach ( (array) $activities as $activity ) {
		if ( is_object( $activity ) && ! empty( $activity->id ) ) {
			$ids[] = (int) $activity->id;
		}
	}
	foreach ( $ids as $id ) {
		$file = (string) bp_activity_get_meta( $id, COMMUNITYKIT_LINK_PREVIEW_FILE_META, true );
		if ( '' !== $file ) {
			communitykit_link_previews_maybe_delete_file( $file, $ids );
		}
	}
}

/**
 * The card's markup.
 *
 * @since 1.5.0
 *
 * @param array  $preview Preview.
 * @param string $extra   Markup after the link (the Remove button), escaped.
 * @return string
 */
function communitykit_link_previews_card_html( array $preview, $extra = '' ) {
	$image = '';
	if ( ! empty( $preview['file'] ) ) {
		$image = communitykit_link_previews_file_url( $preview['file'] );
	} elseif ( ! empty( $preview['image'] ) ) {
		$image = (string) $preview['image'];
	}

	$html  = '<div class="communitykit-link-preview' . ( '' !== $image ? ' has-image' : '' ) . '">';
	$html .= '<a class="communitykit-link-preview__link" href="' . esc_url( $preview['url'] ) . '" rel="nofollow ugc noopener">';
	if ( '' !== $image ) {
		// Decorative: the title next to it says the same.
		$html .= '<span class="communitykit-link-preview__image"><img src="' . esc_url( $image ) . '" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" /></span>';
	}
	$html .= '<span class="communitykit-link-preview__body">';
	if ( ! empty( $preview['site'] ) ) {
		$html .= '<span class="communitykit-link-preview__site">' . esc_html( $preview['site'] ) . '</span>';
	}
	$html .= '<span class="communitykit-link-preview__title">' . esc_html( $preview['title'] ) . '</span>';
	if ( ! empty( $preview['description'] ) ) {
		$html .= '<span class="communitykit-link-preview__description">' . esc_html( $preview['description'] ) . '</span>';
	}
	$html .= '</span></a>' . $extra . '</div>';

	/**
	 * Filters a preview card.
	 *
	 * @since 1.5.0
	 *
	 * @param string $html    Markup.
	 * @param array  $preview Preview.
	 */
	return (string) apply_filters( 'communitykit_link_previews_card_html', $html, $preview );
}
