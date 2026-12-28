<?php
/**
 * Photo safety: the rule of photos-library.php in wp-admin, for who may upload
 * files there but does not see every image (authors, as a rule).
 *
 * - Lists get the rule in their query: the Media Library, the media modals,
 *   the old upload window, XML-RPC, the comments screens, an export. So do
 *   the counts, types and months around them.
 * - One image asked by its number is answered as one that does not exist. Most
 *   screens get that by asking WordPress for a number nothing has
 *   (communitykit_photos_library_nowhere()), so the answer is its own.
 * - A photo someone may not see cannot become a featured image, and a gallery
 *   or a lightbox does not give out its address: either would show it to
 *   everybody who sees the post.
 *
 * Who sees all (communitykit_photos_library_sees_all()) costs nothing here, nor
 * does a site without photos. Every place, with what was seen before and
 * after, is in docs/features/photos-library.md. Loaded with photos-library.php.
 *
 * @package CommunityKit
 * @since 1.7.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Lists.
add_filter( 'ajax_query_attachments_args', 'communitykit_photos_library_rest_query', 99 );
add_action( 'pre_get_posts', 'communitykit_photos_library_admin_query', 99 );
add_action( 'pre_get_comments', 'communitykit_photos_library_admin_comments', 99 );
add_filter( 'query', 'communitykit_photos_library_admin_sql' );

// What is said about them.
add_filter( 'wp_count_attachments', 'communitykit_photos_library_count', 99, 2 );
add_filter( 'pre_get_available_post_mime_types', 'communitykit_photos_library_types', 99, 2 );
add_filter( 'media_library_months_with_files', 'communitykit_photos_library_modal_months', 99 );
add_filter( 'pre_months_dropdown_query', 'communitykit_photos_library_list_months', 99, 2 );
add_filter( 'wp_count_comments', 'communitykit_photos_library_count_comments', 99, 2 );

// One image.
add_action( 'admin_init', 'communitykit_photos_library_admin_request', 0 );
add_filter( 'media_send_to_editor', 'communitykit_photos_library_send', 99, 2 );
add_filter( 'admin_post_thumbnail_html', 'communitykit_photos_library_thumbnail_html', 99, 3 );
add_action( 'xmlrpc_call', 'communitykit_photos_library_xmlrpc_call' );
add_filter( 'xmlrpc_prepare_media_item', 'communitykit_photos_library_xmlrpc_item', 99, 2 );

// An image in a post.
add_filter( 'add_post_metadata', 'communitykit_photos_library_set_thumbnail', 10, 4 );
add_filter( 'update_post_metadata', 'communitykit_photos_library_set_thumbnail', 10, 4 );
add_action( 'init', 'communitykit_photos_library_preview_thumbnail' );
add_filter( 'shortcode_atts_gallery', 'communitykit_photos_library_gallery', 99 );
add_filter( 'render_block_data', 'communitykit_photos_library_lightbox', 99 );

/**
 * Whether the rule leaves anything out for the current user.
 *
 * @since 1.7.0
 * @access private
 *
 * @return bool
 */
function communitykit_photos_library_limited() {
	return communitykit_photos_library_active() && ! communitykit_photos_library_sees_all( (int) get_current_user_id() );
}

/**
 * A number no post has. What asks WordPress for a hidden photo asks for this
 * one instead, so that WordPress itself answers as it does for a missing id.
 *
 * @since 1.7.0
 * @access private
 *
 * @return int
 */
function communitykit_photos_library_nowhere() {
	return PHP_INT_MAX;
}

/*
 * ---------------------------------------------------------------------------
 * Lists
 * ---------------------------------------------------------------------------
 */

/**
 * Asks the rule for wp-admin's lists of attachments: the Media Library's own
 * query, every list in the old upload window, and XML-RPC's. Other queries of
 * plugins are left alone, as everywhere.
 *
 * @since 1.7.0
 *
 * @param WP_Query $query Query.
 */
function communitykit_photos_library_admin_query( $query ) {
	$xmlrpc = defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST;
	if ( ( ! $xmlrpc && ! is_admin() ) || ! in_array( 'attachment', (array) $query->get( 'post_type' ), true ) ) {
		return;
	}
	if ( ! $xmlrpc && ! $query->is_main_query() && 'media-upload.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
		return;
	}
	if ( ! communitykit_photos_library_limited() ) {
		return;
	}

	$query->set( COMMUNITYKIT_PHOTO_LIBRARY_VAR, (int) get_current_user_id() );
	$query->set( 'cache_results', false );
	// get_posts() switches the filters off that add the rule.
	$query->set( 'suppress_filters', false );
}

/**
 * Asks the rule for the comments wp-admin lists (the Comments screen, the
 * dashboard's recent ones): a comment on an image comes with its title and
 * picture.
 *
 * @since 1.7.0
 *
 * @param WP_Comment_Query $query Query.
 */
function communitykit_photos_library_admin_comments( $query ) {
	if ( is_admin() && null === communitykit_photos_library_query_viewer( $query ) ) {
		$query->query_vars = communitykit_photos_library_rest_comments( $query->query_vars );
	}
}

/**
 * The two places where WordPress asks the database for attachments without a
 * hook: the months of the old upload window, and the content of an export
 * (for a role that was given the right to export, but not to edit what others
 * uploaded). An unknown query is left as it is.
 *
 * @since 1.7.0
 *
 * @param string $sql Query.
 * @return string
 */
function communitykit_photos_library_admin_sql( $sql ) {
	global $wpdb, $pagenow;

	if ( 'media-upload.php' !== $pagenow && 'export.php' !== $pagenow ) {
		return $sql;
	}

	$posts = preg_quote( $wpdb->posts, '~' );
	$at    = 'export.php' === $pagenow
		? "~^(\s*SELECT \* FROM {$posts} WHERE )(ID IN \([\d,]+\)\s*)$~"
		: "~^(\s*SELECT DISTINCT YEAR\( post_date \) AS year, MONTH\( post_date \) AS month\s+FROM {$posts}\s+WHERE )(post_type = 'attachment'\s+ORDER BY post_date DESC\s*)$~";
	if ( ! preg_match( $at, (string) $sql, $parts ) || ! communitykit_photos_library_limited() ) {
		return $sql;
	}

	$rule = communitykit_photos_library_sql( "{$wpdb->posts}.ID" );

	return '' === $rule ? $sql : $parts[1] . $rule . ' AND ' . $parts[2];
}

/*
 * ---------------------------------------------------------------------------
 * Counts, types, months
 * ---------------------------------------------------------------------------
 */

/**
 * How many attachments of each type there are (the old upload window), as
 * wp_count_attachments() counts, for the viewer.
 *
 * @since 1.7.0
 *
 * @param stdClass        $counts    Number by type, and `trash`.
 * @param string|string[] $mime_type Types asked for.
 * @return stdClass
 */
function communitykit_photos_library_count( $counts, $mime_type ) {
	global $wpdb;

	$rule = communitykit_photos_library_limited() ? communitykit_photos_library_sql( "{$wpdb->posts}.ID" ) : '';
	if ( '' === $rule ) {
		return $counts;
	}

	$mine = array( 'trash' => 0 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Depends on the viewer; built from prepared parts and WordPress's own condition.
	foreach ( $wpdb->get_results( "SELECT post_mime_type, post_status = 'trash' AS trash, COUNT( * ) AS num FROM {$wpdb->posts} WHERE post_type = 'attachment' AND {$rule}" . wp_post_mime_type_where( $mime_type ) . " GROUP BY post_mime_type, post_status = 'trash'" ) as $row ) {
		if ( $row->trash ) {
			$mine['trash'] += (int) $row->num;
		} else {
			$mine[ $row->post_mime_type ] = (int) $row->num;
		}
	}

	return (object) $mine;
}

/**
 * Which types of attachments there are, for the filter over the list.
 *
 * @since 1.7.0
 *
 * @param string[]|null $types Types, or null to let WordPress ask.
 * @param string        $type  Post type.
 * @return string[]|null
 */
function communitykit_photos_library_types( $types, $type ) {
	global $wpdb;

	$rule = null === $types && 'attachment' === $type && communitykit_photos_library_limited() ? communitykit_photos_library_sql( "{$wpdb->posts}.ID" ) : '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Depends on the viewer; built from prepared parts.
	return '' === $rule ? $types : $wpdb->get_col( "SELECT DISTINCT post_mime_type FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type != '' AND {$rule}" );
}

/**
 * The months that have attachments the viewer may see.
 *
 * @since 1.7.0
 * @access private
 *
 * @param string $status Condition on the status, beginning with AND, or ''.
 * @return stdClass[]|null Objects with `year` and `month`; null when the viewer sees all.
 */
function communitykit_photos_library_months( $status ) {
	global $wpdb;

	$rule = communitykit_photos_library_limited() ? communitykit_photos_library_sql( "{$wpdb->posts}.ID" ) : '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Depends on the viewer; built from prepared parts and fixed text.
	return '' === $rule ? null : $wpdb->get_results( "SELECT DISTINCT YEAR( post_date ) AS year, MONTH( post_date ) AS month FROM {$wpdb->posts} WHERE post_type = 'attachment' {$status} AND {$rule} ORDER BY post_date DESC" );
}

/**
 * The months in the filter of the grid and the modals.
 *
 * @since 1.7.0
 *
 * @param stdClass[]|null $months Months, or null to let WordPress ask.
 * @return stdClass[]|null
 */
function communitykit_photos_library_modal_months( $months ) {
	return is_array( $months ) ? $months : communitykit_photos_library_months( '' );
}

/**
 * The months in the filter of the list view.
 *
 * @since 1.7.0
 *
 * @param stdClass[]|false $months    Months, or false to let WordPress ask.
 * @param string           $post_type Post type.
 * @return stdClass[]|false
 */
function communitykit_photos_library_list_months( $months, $post_type ) {
	if ( is_array( $months ) || 'attachment' !== $post_type ) {
		return $months;
	}

	return communitykit_photos_library_months( "AND post_status NOT IN ( 'auto-draft', 'trash' )" ) ?? $months;
}

/**
 * The number of comments in wp-admin's menu and over the Comments screen.
 * WordPress keeps its own for everybody; this one is the viewer's.
 *
 * @since 1.7.0
 *
 * @param array<mixed>|stdClass $count   Counts of another plugin, or empty.
 * @param int                   $post_id Post id, 0 for all.
 * @return array<mixed>|stdClass
 */
function communitykit_photos_library_count_comments( $count, $post_id ) {
	static $counted = array();

	if ( ! empty( $count ) || ! is_admin() || ! communitykit_photos_library_limited() ) {
		return $count;
	}

	$key = get_current_user_id() . '-' . (int) $post_id . '-' . wp_cache_get_last_changed( 'comment' );
	if ( ! isset( $counted[ $key ] ) ) {
		$stats              = get_comment_count( (int) $post_id );
		$stats['moderated'] = $stats['awaiting_moderation'];
		unset( $stats['awaiting_moderation'] );
		$counted[ $key ] = $stats;
	}

	return (object) $counted[ $key ];
}

/*
 * ---------------------------------------------------------------------------
 * One image
 * ---------------------------------------------------------------------------
 */

/**
 * A screen or script that is asked for one hidden photo by its number answers
 * as for a number nothing has. WordPress checks "may edit" on the others
 * (saving, cropping, turning, attaching, deleting), and there its answer is
 * the same for both.
 *
 * @since 1.7.0
 */
function communitykit_photos_library_admin_request() {
	global $pagenow;

	// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only compares and replaces a number; the screen itself checks the rest.
	$action = wp_doing_ajax() && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
	if ( ! in_array( $pagenow, array( 'post.php', 'async-upload.php', 'edit-comments.php' ), true ) && ! in_array( $action, array( 'get-attachment', 'media-create-image-subsizes', 'send-attachment-to-editor' ), true ) ) {
		return;
	}
	if ( ! communitykit_photos_library_limited() ) {
		return;
	}

	$hidden = function ( $value ) {
		return is_scalar( $value ) && ! communitykit_photos_library_can_see( absint( $value ) );
	};

	if ( 'async-upload.php' === $pagenow ) {
		// WordPress reads the type of a post that is not there, with a PHP warning, and says this.
		if ( ! empty( $_REQUEST['fetch'] ) && $hidden( $_REQUEST['attachment_id'] ?? 0 ) ) {
			wp_die( esc_html__( 'Invalid post type.', 'communitykit-for-buddypress' ) );
		}
		return;
	}
	if ( 'send-attachment-to-editor' === $action ) {
		if ( isset( $_POST['attachment'] ) && is_array( $_POST['attachment'] ) && $hidden( $_POST['attachment']['id'] ?? 0 ) ) {
			$_POST['attachment']['id'] = (string) communitykit_photos_library_nowhere();
		}
		return;
	}
	if ( '' !== $action ) {
		// These two name the number they were asked for, so it stays; what they tell about the image goes.
		if ( $hidden( $_REQUEST[ 'get-attachment' === $action ? 'id' : 'attachment_id' ] ?? 0 ) ) {
			add_filter( 'wp_prepare_attachment_for_js', '__return_false', 999 );
		}
		return;
	}

	foreach ( 'post.php' === $pagenow ? array( 'post', 'post_ID' ) : array( 'p' ) as $name ) {
		foreach ( array( '_GET', '_POST', '_REQUEST' ) as $from ) {
			if ( isset( $GLOBALS[ $from ][ $name ] ) && $hidden( $GLOBALS[ $from ][ $name ] ) ) {
				$GLOBALS[ $from ][ $name ] = (string) communitykit_photos_library_nowhere(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- The request's own arrays.
			}
		}
	}
	// phpcs:enable
}

/**
 * The HTML the old upload window puts into a post: nothing for a hidden photo.
 *
 * @since 1.7.0
 *
 * @param string $html    HTML.
 * @param int    $send_id Attachment id.
 * @return string
 */
function communitykit_photos_library_send( $html, $send_id ) {
	return communitykit_photos_library_can_see( (int) $send_id ) ? $html : '';
}

/**
 * The "Featured image" box, also when a script asks for it with a number: a
 * hidden photo looks as one that does not exist. The number stays in the
 * form, so that saving a post keeps what an editor chose.
 *
 * The filter has the name of an admin-post.php action (`thumbnail_html`), which
 * would call this without a post: hence the defaults.
 *
 * @since 1.7.0
 *
 * @param string   $content      HTML.
 * @param int      $post_id      Post id.
 * @param int|null $thumbnail_id Attachment id, if any.
 * @return string
 */
function communitykit_photos_library_thumbnail_html( $content, $post_id = 0, $thumbnail_id = null ) {
	if ( ! $thumbnail_id || (int) $thumbnail_id < 1 || communitykit_photos_library_can_see( (int) $thumbnail_id ) ) {
		return $content;
	}

	return str_replace( 'value="-1"', 'value="' . (int) $thumbnail_id . '"', _wp_post_thumbnail_html( null, $post_id ) );
}

/**
 * Remembers the XML-RPC method that begins, to tell one image from a list.
 *
 * @since 1.7.0
 *
 * @param string $method Method.
 */
function communitykit_photos_library_xmlrpc_call( $method ) {
	$GLOBALS['communitykit_photos_library_xmlrpc'] = (string) $method;
}

/**
 * One image over XML-RPC: the answer for a missing id. In a post (its
 * featured image) it is left empty. The list has the rule in its query.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $item  What is told about the image.
 * @param WP_Post              $image Attachment.
 * @return array<string, mixed>|IXR_Error
 */
function communitykit_photos_library_xmlrpc_item( $item, $image ) {
	$method = $GLOBALS['communitykit_photos_library_xmlrpc'] ?? '';
	if ( 'wp.getMediaLibrary' === $method || communitykit_photos_library_can_see( (int) $image->ID ) ) {
		return $item;
	}

	// WordPress's own words for an id that does not exist, so a hidden photo looks like none.
	return 'wp.getMediaItem' === $method ? new IXR_Error( 404, __( 'Invalid attachment ID.', 'communitykit-for-buddypress' ) ) : array();
}

/*
 * ---------------------------------------------------------------------------
 * An image in a post
 * ---------------------------------------------------------------------------
 */

/**
 * A photo someone may not see does not become a featured image, however it is
 * asked (the editors, scripts, REST, XML-RPC): that would show it to everyone
 * who sees the post, and make it count as public. One that is there stays.
 *
 * @since 1.7.0
 *
 * @param bool|null $check     Answer so far; null lets WordPress store it.
 * @param int       $object_id Post id.
 * @param string    $key       Meta key.
 * @param mixed     $value     Meta value.
 * @return bool|null
 */
function communitykit_photos_library_set_thumbnail( $check, $object_id, $key, $value ) {
	if ( '_thumbnail_id' !== $key || null !== $check || ! is_scalar( $value ) || ! is_user_logged_in() || communitykit_photos_library_can_see( (int) $value ) ) {
		return $check;
	}

	return (int) get_post_meta( $object_id, '_thumbnail_id', true ) === (int) $value ? $check : false;
}

/**
 * A preview shows the featured image its address names, before it is saved.
 *
 * @since 1.7.0
 */
function communitykit_photos_library_preview_thumbnail() {
	// phpcs:disable WordPress.Security.NonceVerification -- Only compares and replaces a number, as WordPress itself reads it.
	if ( isset( $_REQUEST['_thumbnail_id'], $_REQUEST['preview_id'] ) && is_scalar( $_REQUEST['_thumbnail_id'] ) && ! communitykit_photos_library_can_see( (int) $_REQUEST['_thumbnail_id'] ) ) {
		$_REQUEST['_thumbnail_id'] = (string) communitykit_photos_library_nowhere();
	}
	// phpcs:enable
}

/**
 * Which of these images a post may show by their number: those its author may
 * see, since what is in a post is shown to everyone who sees it. In the
 * editors' previews the one who asks must see them too.
 *
 * @since 1.7.0
 * @access private
 *
 * @param int[] $ids Attachment ids.
 * @return int[]
 */
function communitykit_photos_library_in_post( $ids ) {
	global $wpdb;

	if ( ! $ids || ! communitykit_photos_library_active() ) {
		return $ids;
	}

	$post    = get_post();
	$viewers = array( $post instanceof WP_Post ? (int) $post->post_author : (int) get_current_user_id() );
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		$viewers[] = (int) get_current_user_id();
	}

	foreach ( array_unique( $viewers ) as $viewer_id ) {
		$rule = communitykit_photos_library_sql( "{$wpdb->posts}.ID", $viewer_id );
		if ( '' !== $rule && $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Depends on the viewer; whole numbers and prepared parts.
			$ids = array_values( array_intersect( $ids, array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE ID IN ( " . implode( ', ', array_map( 'intval', $ids ) ) . " ) AND {$rule}" ) ) ) );
		}
	}

	return $ids;
}

/**
 * The images a [gallery ids="…"] names by their number.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $atts Attributes.
 * @return array<string, mixed>
 */
function communitykit_photos_library_gallery( $atts ) {
	$ids = wp_parse_id_list( $atts['include'] ?? '' );
	if ( ! $ids ) {
		return $atts;
	}

	$shown = communitykit_photos_library_in_post( $ids );
	if ( count( $shown ) !== count( $ids ) ) {
		// Never empty: that would mean the images attached to the post.
		$atts['include'] = implode( ',', $shown ? $shown : array( communitykit_photos_library_nowhere() ) );
	}

	return $atts;
}

/**
 * An Image block that enlarges on click asks WordPress for the address of the
 * image with the block's number, whatever picture it shows. Without the number
 * it enlarges the picture in the block.
 *
 * @since 1.7.0
 *
 * @param array<string, mixed> $block Parsed block.
 * @return array<string, mixed>
 */
function communitykit_photos_library_lightbox( $block ) {
	if ( 'core/image' !== ( $block['blockName'] ?? '' ) || empty( $block['attrs']['id'] ) || ! function_exists( 'block_core_image_get_lightbox_settings' ) ) {
		return $block;
	}

	$lightbox = block_core_image_get_lightbox_settings( $block );
	if ( ! empty( $lightbox['enabled'] ) && ! communitykit_photos_library_in_post( array( (int) $block['attrs']['id'] ) ) ) {
		unset( $block['attrs']['id'] );
	}

	return $block;
}
