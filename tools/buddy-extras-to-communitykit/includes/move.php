<?php
/**
 * The move itself: what must be right before it starts, the renames, and the check afterwards.
 *
 * Every step looks at what is there and can run again, so a move that stopped halfway goes on where it was.
 * Names are listed from the database and compared in PHP, never with LIKE and an escaped underscore, which
 * WordPress on SQLite does not find.
 *
 * @package CommunityKit_Move
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A one-time move of stored names: there is no API for it, and nothing may come from a cache.

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a move was started and has not finished.
 *
 * @return bool
 */
function communitykit_move_running() {
	$state = get_option( COMMUNITYKIT_MOVE_STATE, array() );
	return is_array( $state ) && 'running' === ( $state['status'] ?? '' );
}

/**
 * BuddyPress's table prefix.
 *
 * @return string
 */
function communitykit_move_bp_prefix() {
	global $wpdb;
	return function_exists( 'bp_core_get_table_prefix' ) ? (string) bp_core_get_table_prefix() : $wpdb->base_prefix;
}

/**
 * Tables: old => new, with their full names.
 *
 * @return array<string, string>
 */
function communitykit_move_tables() {
	$bp = communitykit_move_bp_prefix();
	return array(
		$bp . 'buddy_extras_member_relations'  => $bp . 'communitykit_member_relations',
		$bp . 'buddy_extras_content_relations' => $bp . 'communitykit_content_relations',
		$bp . 'buddy_extras_member_actions'    => $bp . 'communitykit_member_actions',
		$bp . 'buddy_extras_moderation_log'    => $bp . 'communitykit_moderation_log',
		$bp . 'bc_extras_photos'               => $bp . 'mediakit_bp_photos',
		$bp . 'bc_extras_albums'               => $bp . 'mediakit_bp_albums',
	);
}

/**
 * Whether a table exists.
 *
 * @param string $table Full name.
 * @return bool
 */
function communitykit_move_table_exists( $table ) {
	global $wpdb;
	return in_array( $table, $wpdb->get_col( 'SHOW TABLES' ), true );
}

/**
 * The number of rows of a table.
 *
 * @param string $table Full name.
 * @return int
 */
function communitykit_move_rows( $table ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
}

/**
 * The new name of an option, '' for one to delete, null for one that is not touched.
 *
 * @param string $name Option name.
 * @return string|null
 */
function communitykit_move_option_name( $name ) {
	$delete = array( 'buddy_extras_last_release', 'buddy_extras_photos_elsewhere', 'buddy_extras_photos_settings_return', 'bc_extras_tabs_seen', 'bc_extras_migration_log' );
	if ( in_array( $name, $delete, true ) || preg_match( '/^_(site_)?transient_(timeout_)?(buddy|bc)_extras_/', $name ) ) {
		return '';
	}
	$media = array( 'bc_extras_media_copied', 'bc_extras_media_copy_state', 'bc_extras_media_album_map', 'bc_extras_media_settings_copied', 'bc_extras_photos_1_cursor' );
	if ( in_array( $name, $media, true ) ) {
		return 'mediakit_bp_' . substr( $name, 10 );
	}
	if ( 'buddy_extras_photos_library' === $name || 'buddy_extras_photos_library_step' === $name ) {
		return 'mediakit_bp_' . substr( $name, 13 );
	}
	if ( in_array( $name, array( 'bc_extras_settings', 'bc_extras_tabs', 'bc_extras_db_version', 'bc_extras_old_plugins_copied' ), true ) ) {
		return 'communitykit_' . substr( $name, 10 );
	}
	return 0 === strpos( $name, 'buddy_extras_' ) ? 'communitykit_' . substr( $name, 13 ) : null;
}

/**
 * The new name of a meta key of users, activity, groups or posts, null for one that is not touched.
 *
 * @param string $key Meta key.
 * @return string|null
 */
function communitykit_move_meta_key( $key ) {
	$exact = array(
		'bc_extras_edited'          => 'communitykit_edited',
		'bc_extras_edited_by'       => 'communitykit_edited_by',
		'buddy_classic_wall_action' => 'communitykit_wall_action',
		'buddy_classic_pics_aid'    => 'mediakit_bp_photo_id',
		'buddy_classic_pics_action' => 'mediakit_bp_photo_action',
		'bc_extras_tagged_member'   => 'mediakit_bp_tagged_member',
		'bc_extras_untagged_member' => 'mediakit_bp_untagged_member',
		'bc_extras_album_creators'  => 'mediakit_bp_album_creators',
		'_bc_extras_pending_upload' => '_mediakit_bp_pending_upload',
		'_buddy_extras_photo'       => '_mediakit_bp_photo',
		'_buddy_extras_photo_used'  => '_mediakit_bp_photo_used',
	);
	if ( isset( $exact[ $key ] ) ) {
		return $exact[ $key ];
	}
	if ( 0 !== strpos( $key, 'buddy_extras_' ) ) {
		return null;
	}
	$key = preg_replace( array( '/^buddy_extras_notify_bb_extras_/', '/^buddy_extras_notify_bc_extras_/' ), array( 'communitykit_notify_forumkit_', 'communitykit_notify_mediakit_bp_' ), $key );
	return preg_replace( '/^buddy_extras_/', 'communitykit_', $key );
}

/**
 * The meta tables that exist: full name => the column with the object's id.
 *
 * @return array<string, string>
 */
function communitykit_move_meta_tables() {
	global $wpdb;
	$bp     = communitykit_move_bp_prefix();
	$tables = array(
		$wpdb->usermeta             => 'user_id',
		$wpdb->postmeta             => 'post_id',
		$bp . 'bp_activity_meta'    => 'activity_id',
		$bp . 'bp_groups_groupmeta' => 'group_id',
	);
	return array_filter( $tables, 'communitykit_move_table_exists', ARRAY_FILTER_USE_KEY );
}

/**
 * The meta keys to rename in a table: old => new.
 *
 * @param string $table Full name.
 * @return array<string, string>
 */
function communitykit_move_old_meta( $table ) {
	global $wpdb;
	$keys = array_merge(
		$wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $table, '%extras%' ) ),
		$wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM %i WHERE meta_key IN ( 'buddy_classic_wall_action', 'buddy_classic_pics_aid', 'buddy_classic_pics_action' )", $table ) )
	);
	$map  = array();
	foreach ( $keys as $key ) {
		$new = communitykit_move_meta_key( $key );
		if ( null !== $new ) {
			$map[ $key ] = $new;
		}
	}
	return $map;
}

/**
 * The options to rename or delete: old => new or ''.
 *
 * @return array<string, string>
 */
function communitykit_move_old_options() {
	global $wpdb;
	$map = array();
	foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%extras%'" ) as $name ) {
		$new = communitykit_move_option_name( $name );
		if ( null !== $new ) {
			$map[ $name ] = $new;
		}
	}
	return $map;
}

/**
 * What stands in the way of the move, as sentences; empty when it can start or go on.
 *
 * @return string[]
 */
function communitykit_move_problems() {
	global $wpdb;

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_multisite() ) {
		return array( 'This is a multisite network. This plugin only moves single sites. Ask us for help before you switch.' );
	}
	if ( ! function_exists( 'buddypress' ) ) {
		return array( 'BuddyPress is not active. Activate it first.' );
	}

	$problems = array();
	$plugins  = get_plugins();
	if ( ! isset( $plugins[ COMMUNITYKIT_MOVE_NEW ] ) || version_compare( $plugins[ COMMUNITYKIT_MOVE_NEW ]['Version'], '1.1.0', '<' ) ) {
		$problems[] = 'CommunityKit for BuddyPress 1.1.0 or newer is not installed. Install it, but do not activate it: this plugin does that.';
	}
	if ( isset( $plugins['buddy-extras-pro/buddy-extras-pro.php'] ) || communitykit_move_table_exists( communitykit_move_bp_prefix() . 'buddy_extras_reports' ) ) {
		$problems[] = 'This site has records of Buddy Extras Pro, which this plugin does not move.';
	}

	// While a stopped move goes on, the options may have their new names already.
	$version = get_option( 'bc_extras_db_version', communitykit_move_running() ? get_option( 'communitykit_db_version' ) : false );
	if ( false === $version ) {
		$problems[] = 'There is nothing to move: this site has no settings of Buddy Extras.';
	} elseif ( 7 !== (int) $version ) {
		$problems[] = 'The records are not those of Buddy Extras 1.0.0, but of an older version. This plugin does not move them.';
	}

	// CommunityKit may have made its tables already. Copies of likes in them can go: Buddy Extras has them too.
	$used = false;
	foreach ( communitykit_move_tables() as $old => $new ) {
		if ( ! communitykit_move_table_exists( $old ) || ! communitykit_move_table_exists( $new ) ) {
			continue;
		}
		$rows = communitykit_move_rows( $new );
		if ( $rows && substr( $new, -17 ) === 'content_relations' ) {
			$rows -= (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE type = 'like'", $new ) );
		}
		$used = $used || $rows > 0;
	}
	if ( $used && ! communitykit_move_running() ) {
		$problems[] = 'CommunityKit has been used on this site already: members followed, blocked, reacted or saved something with it. Moving now would lose that, so this plugin does not do it.';
	}

	return $problems;
}

/**
 * Stops the move with an exception when a query failed.
 *
 * @param mixed  $result What $wpdb answered.
 * @param string $what   What was being done.
 * @throws RuntimeException When the query failed.
 */
function communitykit_move_must( $result, $what ) {
	global $wpdb;
	if ( false === $result ) {
		throw new RuntimeException( esc_html( $what . ': ' . substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $wpdb->last_error ) ) ), 0, 500 ) ) );
	}
}

/**
 * Gives a table its new name.
 *
 * @param string $old Full old name.
 * @param string $new Full new name.
 * @throws RuntimeException When the table is not whole under its new name.
 */
function communitykit_move_table( $old, $new ) {
	global $wpdb;

	if ( ! communitykit_move_table_exists( $old ) ) {
		return;
	}
	$rows = communitykit_move_rows( $old );

	// Checked in communitykit_move_problems(): empty, or only copies of likes.
	if ( communitykit_move_table_exists( $new ) ) {
		communitykit_move_must( $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $new ) ), "Drop $new" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Makes room for the table with the records.
	}
	$quiet = $wpdb->suppress_errors( true );
	$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $old, $new ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- The move; the next lines look whether it worked.
	$wpdb->suppress_errors( $quiet );

	// WordPress on SQLite and a database user who may not rename: copy the table.
	if ( ! communitykit_move_table_exists( $new ) ) {
		$create = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $old ), ARRAY_N );
		if ( empty( $create[1] ) ) {
			throw new RuntimeException( esc_html( "Read the structure of $old" ) );
		}
		$sql = str_replace( "CREATE TABLE `$old`", "CREATE TABLE `$new`", $create[1] );
		communitykit_move_must( $wpdb->query( $sql ), "Create $new" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The database's own statement with the new name.
		communitykit_move_must( $wpdb->query( $wpdb->prepare( 'INSERT INTO %i SELECT * FROM %i', $new, $old ) ), "Copy $old" );
		if ( communitykit_move_rows( $new ) !== $rows ) {
			throw new RuntimeException( esc_html( "$new does not hold every row of $old" ) );
		}
		communitykit_move_must( $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $old ) ), "Drop $old" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Every row was copied.
	}

	if ( ! communitykit_move_table_exists( $new ) || communitykit_move_rows( $new ) !== $rows ) {
		throw new RuntimeException( esc_html( "$new does not hold every row of $old" ) );
	}
}

/**
 * Renames the meta keys of one table. A value stored under the new name since then stays, except the counts
 * of followers, which belong to the old records.
 *
 * @param string $table  Full name.
 * @param string $column The column with the object's id.
 * @return int Rows renamed.
 */
function communitykit_move_meta( $table, $column ) {
	global $wpdb;

	$done = 0;
	foreach ( communitykit_move_old_meta( $table ) as $old => $new ) {
		$double = $wpdb->get_col( $wpdb->prepare( 'SELECT o.%i FROM %i o INNER JOIN %i n ON n.%i = o.%i AND n.meta_key = %s WHERE o.meta_key = %s', $column, $table, $table, $column, $column, $new, $old ) );
		$lose   = in_array( $new, array( 'communitykit_following_count', 'communitykit_followers_count' ), true ) ? $new : $old;
		foreach ( array_unique( $double ) as $id ) {
			communitykit_move_must( $wpdb->delete( $table, array( $column => $id, 'meta_key' => $lose ) ), "Clear $lose" ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One object at a time.
		}
		$rows = $wpdb->update( $table, array( 'meta_key' => $new ), array( 'meta_key' => $old ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The move.
		communitykit_move_must( $rows, "Rename $old" );
		$done += (int) $rows;
	}
	return $done;
}

/**
 * Replaces text in every string of a value.
 *
 * @param mixed  $value Value.
 * @param string $old   Old text.
 * @param string $new   New text.
 * @return mixed
 */
function communitykit_move_replace( $value, $old, $new ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = communitykit_move_replace( $item, $old, $new );
		}
		return $value;
	}
	return is_string( $value ) ? str_replace( $old, $new, $value ) : $value;
}

/**
 * Options: rename, delete, and what is inside the settings.
 */
function communitykit_move_options() {
	global $wpdb;

	$map      = communitykit_move_old_options();
	$audience = get_option( 'communitykit_audience', array() );

	foreach ( $map as $old => $new ) {
		if ( '' !== $new ) {
			// What CommunityKit made by itself on activation gives way to what the site had.
			communitykit_move_must( $wpdb->delete( $wpdb->options, array( 'option_name' => $new ) ), "Clear $new" );
			communitykit_move_must( $wpdb->update( $wpdb->options, array( 'option_name' => $new ), array( 'option_name' => $old ) ), "Rename $old" );
		} else {
			communitykit_move_must( $wpdb->delete( $wpdb->options, array( 'option_name' => $old ) ), "Delete $old" );
		}
	}
	wp_cache_flush();

	// Never forget that limited posts exist: it keeps them closed.
	$moved = get_option( 'communitykit_audience', array() );
	if ( is_array( $audience ) && ! empty( $audience['limited'] ) && is_array( $moved ) && empty( $moved['limited'] ) ) {
		$moved['limited'] = true;
		update_option( 'communitykit_audience', $moved, true );
	}

	$settings = get_option( 'communitykit_settings', array() );
	if ( ! is_array( $settings ) ) {
		return;
	}
	$photos = array();
	foreach ( $settings as $key => $value ) {
		if ( 'photos' === $key || 0 === strpos( (string) $key, 'photos_' ) ) {
			$photos[ $key ] = $value;
			unset( $settings[ $key ] );
		}
	}
	if ( $photos && false === get_option( 'mediakit_bp_settings' ) && communitykit_move_table_exists( communitykit_move_bp_prefix() . 'mediakit_bp_photos' ) ) {
		add_option( 'mediakit_bp_settings', $photos );
	}
	if ( array_key_exists( 'slides', $settings ) ) {
		if ( false === get_option( 'buddy_classic_slides' ) ) {
			add_option( 'buddy_classic_slides', $settings['slides'] ? '1' : '' );
		}
		unset( $settings['slides'] );
	}
	if ( isset( $settings['notifications_policy'] ) ) {
		$settings['notifications_policy'] = communitykit_move_replace( $settings['notifications_policy'], 'bb_extras_', 'forumkit_' );
		$settings['notifications_policy'] = communitykit_move_replace( $settings['notifications_policy'], 'bc_extras_photo_tagged', 'mediakit_bp_photo_tagged' );
	}
	update_option( 'communitykit_settings', $settings );
}

/**
 * Notifications, email types, shortcodes, pictures of link previews and scheduled events.
 */
function communitykit_move_the_rest() {
	global $wpdb;

	$bp     = communitykit_move_bp_prefix();
	$notify = $bp . 'bp_notifications';
	if ( communitykit_move_table_exists( $notify ) ) {
		communitykit_move_must( $wpdb->update( $notify, array( 'component_name' => 'communitykit' ), array( 'component_name' => 'buddy_extras' ) ), 'Notifications' );
		communitykit_move_must(
			$wpdb->update(
				$notify,
				array(
					'component_name'   => 'mediakit_bp_photos',
					'component_action' => 'mediakit_bp_photo_tagged',
				),
				array(
					'component_name'   => 'bc_extras_photos',
					'component_action' => 'bc_extras_photo_tagged',
				)
			),
			'Notifications of photos'
		);
	}

	// Email types: the texts a site changed stay in use. One that CommunityKit made already is left alone.
	$terms = $wpdb->get_results( "SELECT term_id, slug, name FROM {$wpdb->terms} WHERE slug LIKE 'buddy-extras-%'" );
	foreach ( $terms as $term ) {
		$slug = 'communitykit-' . substr( $term->slug, 13 );
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->terms} WHERE slug = %s", $slug ) ) ) {
			communitykit_move_must(
				$wpdb->update(
					$wpdb->terms,
					array(
						'slug' => $slug,
						'name' => str_replace( 'buddy-extras-', 'communitykit-', $term->name ),
					),
					array( 'term_id' => $term->term_id )
				),
				'Emails'
			);
		}
	}

	$posts = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE '%extras%slides%'" );
	foreach ( $posts as $post ) {
		$content = str_replace( array( '[buddy_extras_slides', '[bc_extras_slides' ), '[buddy_classic_slides', $post->post_content );
		if ( $content !== $post->post_content ) {
			communitykit_move_must( $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post->ID ) ), 'Shortcodes' );
		}
	}

	communitykit_move_pictures( $bp . 'bp_activity_meta' );

	foreach ( array( 'buddy_extras_log_cleanup', 'bc_extras_photos_cleanup_pending_uploads' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

/**
 * The pictures of link previews: the folder in uploads, then where the posts say they are.
 *
 * @param string $meta Full name of the activity meta table.
 * @throws RuntimeException When a picture cannot be moved.
 */
function communitykit_move_pictures( $meta ) {
	global $wpdb;

	$uploads = wp_upload_dir( null, false );
	$from    = $uploads['basedir'] . '/buddy-extras/link-previews';
	$to      = $uploads['basedir'] . '/communitykit/link-previews';
	if ( is_dir( $from ) ) {
		if ( ! wp_mkdir_p( $to ) ) {
			throw new RuntimeException( esc_html( "Make the folder $to" ) );
		}
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $from, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $files as $file ) {
			$target = $to . substr( $file->getPathname(), strlen( $from ) );
			if ( $file->isDir() ) {
				@rmdir( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- Only when it is empty.
				continue;
			}
			wp_mkdir_p( dirname( $target ) );
			if ( ! file_exists( $target ) && ! rename( $file->getPathname(), $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Within the uploads folder.
				throw new RuntimeException( esc_html( "Move the picture to $target" ) );
			}
		}
		@rmdir( $from ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- Only when it is empty.
		@rmdir( dirname( $from ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- Only when it is empty.
	}

	if ( ! communitykit_move_table_exists( $meta ) ) {
		return;
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, meta_value FROM %i WHERE meta_value LIKE %s', $meta, '%buddy-extras/link-previews%' ) );
	// Also as it is written inside JSON.
	$rows = array_merge( $rows, $wpdb->get_results( $wpdb->prepare( 'SELECT id, meta_value FROM %i WHERE meta_value LIKE %s', $meta, '%buddy-extras_/link-previews%' ) ) );
	foreach ( $rows as $row ) {
		$value = maybe_unserialize( $row->meta_value );
		$value = communitykit_move_replace( $value, 'buddy-extras/link-previews', 'communitykit/link-previews' );
		$value = communitykit_move_replace( $value, 'buddy-extras\/link-previews', 'communitykit\/link-previews' );
		communitykit_move_must( $wpdb->update( $meta, array( 'meta_value' => maybe_serialize( $value ) ), array( 'id' => $row->id ) ), 'Link previews' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- By id.
	}
}

/**
 * What still has an old name.
 *
 * @return string[]
 */
function communitykit_move_left() {
	$left = array_keys( communitykit_move_old_options() );
	foreach ( array_keys( communitykit_move_tables() ) as $old ) {
		if ( communitykit_move_table_exists( $old ) ) {
			$left[] = $old;
		}
	}
	foreach ( array_keys( communitykit_move_meta_tables() ) as $table ) {
		$left = array_merge( $left, array_keys( communitykit_move_old_meta( $table ) ) );
	}
	return $left;
}

/**
 * Moves everything. Neither Buddy Extras nor CommunityKit may be loaded.
 *
 * @return array<string, int> What was moved: words => number.
 * @throws RuntimeException When a step failed; running it again goes on.
 */
function communitykit_move_run() {
	if ( defined( 'BUDDY_EXTRAS_VERSION' ) || defined( 'COMMUNITYKIT_VERSION' ) ) {
		throw new RuntimeException( 'Buddy Extras or CommunityKit is still active.' );
	}
	$problems = communitykit_move_problems();
	if ( $problems ) {
		throw new RuntimeException( esc_html( implode( ' ', $problems ) ) );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A big site must not stop halfway.
	}
	ignore_user_abort( true );

	foreach ( communitykit_move_tables() as $old => $new ) {
		communitykit_move_table( $old, $new );
	}
	$meta = 0;
	foreach ( communitykit_move_meta_tables() as $table => $column ) {
		$meta += communitykit_move_meta( $table, $column );
	}
	communitykit_move_the_rest();
	// The options last: they say which version the records are.
	communitykit_move_options();
	wp_cache_flush();

	$left = communitykit_move_left();
	if ( $left ) {
		throw new RuntimeException( esc_html( 'These still have their old name: ' . implode( ', ', $left ) ) );
	}

	$bp     = communitykit_move_bp_prefix();
	$report = array();
	$words  = array(
		'communitykit_member_relations'  => 'follows, blocks and mutes',
		'communitykit_content_relations' => 'likes, reactions, saved and pinned posts',
		'communitykit_member_actions'    => 'warnings and suspensions',
		'mediakit_bp_photos'             => 'photos (shown again by MediaKit for BuddyPress)',
	);
	foreach ( $words as $table => $word ) {
		if ( communitykit_move_table_exists( $bp . $table ) ) {
			$report[ $word ] = communitykit_move_rows( $bp . $table );
		}
	}
	$report['choices of members and marks on posts'] = $meta;
	return array_filter( $report );
}
