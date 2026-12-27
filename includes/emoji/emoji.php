<?php
/**
 * Emoji Picker: an emoji button in the post form (a composer tool of the
 * interface layer), in the reply forms and in Edit Activity's edit box, which
 * opens one shared picker (assets/js/emoji.js, the emoji in
 * assets/js/emoji-data.js, loaded when the picker first opens).
 *
 * Nothing is stored on the server: the emoji are plain text in the post, and
 * "recently used" lives in the member's browser (localStorage). The one
 * server-side question is whether the database keeps emoji at all: on MySQL
 * tables that are not utf8mb4, WordPress strips 4-byte characters (most
 * emoji) from what is saved, so the picker stays hidden there and the
 * settings page says why (communitykit_emoji_storage_ok()).
 *
 * @package CommunityKit
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option with the storage check's result: array( 'db_version' => WordPress's
 * database version when checked, 'ok' => bool ).
 *
 * @since 1.5.0
 */
const COMMUNITYKIT_EMOJI_STORAGE_OPTION = 'communitykit_emoji_storage';

/**
 * Hooks the picker in while the module is active.
 *
 * @since 1.5.0
 */
function communitykit_emoji_setup() {
	add_action( 'wp_enqueue_scripts', 'communitykit_emoji_register_assets', 5 );

	// Members would lose text: no picker (the settings page explains).
	if ( ! communitykit_emoji_storage_ok() ) {
		return;
	}

	if ( communitykit_get_setting( 'emoji_posts' ) ) {
		communitykit_register_composer_tool(
			'emoji',
			array(
				'label'  => function () {
					return __( 'Add an emoji', 'communitykit-for-buddypress' );
				},
				'icon'   => 'smiley',
				'order'  => 20,
				'module' => 'emoji',
				'script' => 'communitykit_emoji',
				'style'  => 'communitykit_emoji_style',
			)
		);
	}

	// Reply forms and the edit box are not toolbars: the script adds its
	// button to them itself, so it loads wherever entries can appear.
	if ( communitykit_get_setting( 'emoji_comments' ) || communitykit_emoji_edit_enabled() ) {
		communitykit_ui_enqueue_for( 'communitykit_emoji', 'script' );
		// Own handle: the layer's list is keyed by handle, scripts and styles alike.
		communitykit_ui_enqueue_for( 'communitykit_emoji_style', 'style' );
	}
}

/**
 * Whether the edit box gets the button: the setting, and Edit Activity on.
 *
 * @since 1.5.0
 *
 * @return bool
 */
function communitykit_emoji_edit_enabled() {
	return (bool) communitykit_get_setting( 'emoji_edit' ) && communitykit_is_module_active( 'edit_activity' );
}

/**
 * Registers the picker's script and style (loaded by the interface layer
 * where they are needed) and the emoji data's address.
 *
 * @since 1.5.0
 */
function communitykit_emoji_register_assets() {
	wp_register_style( 'communitykit_emoji_style', COMMUNITYKIT_URL . 'assets/css/emoji.css', array( 'dashicons' ), COMMUNITYKIT_VERSION );
	// The interface layer's composer script: its ownEscape() keeps Escape the picker's own.
	wp_register_script( 'communitykit_emoji', COMMUNITYKIT_URL . 'assets/js/emoji.js', array( 'communitykit_composer' ), COMMUNITYKIT_VERSION, true );
	wp_localize_script( 'communitykit_emoji', 'communityKitEmoji', communitykit_emoji_script_data() );
}

/**
 * What the script needs: where the button goes, the data file and the texts.
 *
 * @since 1.5.0
 *
 * @return array<string, mixed>
 */
function communitykit_emoji_script_data() {
	return array(
		'data'       => add_query_arg( 'ver', COMMUNITYKIT_VERSION, COMMUNITYKIT_URL . 'assets/js/emoji-data.js' ),
		'where'      => array(
			'posts'    => (bool) communitykit_get_setting( 'emoji_posts' ),
			'comments' => (bool) communitykit_get_setting( 'emoji_comments' ),
			'edit'     => communitykit_emoji_edit_enabled(),
		),
		// bp-legacy styles no <button> in its reply and edit forms: a link
		// with its button class there. Not with the Rich Text Editor, which
		// puts the button inside the field with a look of its own.
		'link'       => 'legacy' === communitykit_ui_flavour() && ! communitykit_is_module_active( 'rich_text' ),
		'categories' => array(
			'recent'     => __( 'Recently used', 'communitykit-for-buddypress' ),
			'smileys'    => __( 'Smileys & emotion', 'communitykit-for-buddypress' ),
			'people'     => __( 'People & body', 'communitykit-for-buddypress' ),
			'nature'     => __( 'Animals & nature', 'communitykit-for-buddypress' ),
			'food'       => __( 'Food & drink', 'communitykit-for-buddypress' ),
			'activities' => __( 'Activities', 'communitykit-for-buddypress' ),
			'travel'     => __( 'Travel & places', 'communitykit-for-buddypress' ),
			'objects'    => __( 'Objects', 'communitykit-for-buddypress' ),
			'symbols'    => __( 'Symbols', 'communitykit-for-buddypress' ),
		),
		'strings'    => array(
			'button'   => __( 'Add an emoji', 'communitykit-for-buddypress' ),
			'dialog'   => __( 'Emoji', 'communitykit-for-buddypress' ),
			'search'   => __( 'Search emoji', 'communitykit-for-buddypress' ),
			'results'  => __( 'Search results', 'communitykit-for-buddypress' ),
			'none'     => __( 'No emoji found.', 'communitykit-for-buddypress' ),
			'loading'  => __( 'Loading emoji…', 'communitykit-for-buddypress' ),
			'failed'   => __( 'The emoji could not be loaded. Please try again.', 'communitykit-for-buddypress' ),
			'close'    => __( 'Close', 'communitykit-for-buddypress' ),
			/* translators: %d: number of emoji the search found. */
			'found'    => __( 'Results: %d', 'communitykit-for-buddypress' ),
			/* translators: %s: the emoji's name, e.g. "red heart". */
			'inserted' => __( 'Inserted %s.', 'communitykit-for-buddypress' ),
		),
	);
}

/**
 * Whether the activity table keeps emoji (4-byte UTF-8 characters).
 *
 * WordPress strips characters a column's character set cannot hold before it
 * saves (wpdb::strip_invalid_text()): on MySQL with `utf8` (3-byte) or
 * `latin1` tables, a post's emoji vanish and a post of only emoji is refused
 * as empty. Checked once per WordPress database version (a database upgrade
 * may convert the tables) and kept in an option.
 *
 * @since 1.5.0
 *
 * @param bool $recheck Ask the database again.
 * @return bool
 */
function communitykit_emoji_storage_ok( $recheck = false ) {
	$db_version = (string) get_option( 'db_version' );
	$stored     = get_option( COMMUNITYKIT_EMOJI_STORAGE_OPTION );

	if ( ! $recheck && is_array( $stored ) && isset( $stored['db_version'], $stored['ok'] ) && $db_version === (string) $stored['db_version'] ) {
		$ok = (bool) $stored['ok'];
	} else {
		$ok = communitykit_emoji_detect_storage();
		// An answer the database could not give is not kept: ask again later.
		if ( null !== $ok ) {
			update_option(
				COMMUNITYKIT_EMOJI_STORAGE_OPTION,
				array(
					'db_version' => $db_version,
					'ok'         => $ok,
				),
				true
			);
		}
		$ok = false !== $ok;
	}

	/**
	 * Filters whether the database keeps emoji. False hides the picker and
	 * shows a note on the settings page.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $ok Whether emoji survive saving.
	 */
	return (bool) apply_filters( 'communitykit_emoji_storage_ok', $ok );
}

/**
 * Asks the database whether the activity text and the connection hold
 * 4-byte characters.
 *
 * @since 1.5.0
 * @access private
 *
 * @return bool|null Null when the database gave no answer.
 */
function communitykit_emoji_detect_storage() {
	global $wpdb;

	// The connection: WordPress uses utf8mb4 wherever MySQL can.
	if ( ! empty( $wpdb->is_mysql ) && 'utf8mb4' !== $wpdb->charset ) {
		return false;
	}

	if ( ! function_exists( 'bp_core_get_table_prefix' ) ) {
		return true;
	}

	// Built here: the component's table_name is set only after bp_include.
	$table   = bp_core_get_table_prefix() . 'bp_activity';
	$charset = $wpdb->get_col_charset( $table, 'content' );

	if ( is_wp_error( $charset ) ) {
		return null;
	}

	// false: not MySQL or no character set (binary); nothing is stripped.
	return false === $charset || 'binary' === $charset || 'utf8mb4' === $charset;
}

/**
 * The module's settings tab: its status, where the button shows, and the
 * note when the database cannot keep emoji.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function communitykit_emoji_render_tab( $module ) {
	$settings = communitykit_get_settings();
	$option   = COMMUNITYKIT_SETTINGS_OPTION;
	$storage  = communitykit_emoji_storage_ok( true );
	$switches = array(
		'emoji_posts'    => array( __( 'Post forms', 'communitykit-for-buddypress' ), __( 'The Add an emoji button in the post form: the activity page, profiles, groups and Walls.', 'communitykit-for-buddypress' ) ),
		'emoji_comments' => array( __( 'Reply forms', 'communitykit-for-buddypress' ), __( 'A small emoji button next to the reply field of each post.', 'communitykit-for-buddypress' ) ),
		'emoji_edit'     => array( __( 'Edit box', 'communitykit-for-buddypress' ), __( 'An emoji button in Edit Activity\'s edit box, while Edit Activity is on.', 'communitykit-for-buddypress' ) ),
	);
	?>
	<div class="communitykit-admin-stack">
		<?php
		if ( class_exists( 'CommunityKit_Settings' ) ) {
			CommunityKit_Settings::render_module_status( $module );
		}
		?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php
			settings_fields( CommunityKit_Settings::GROUP );
			printf( '<input type="hidden" name="%s" value="emoji" />', esc_attr( $option . '[' . CommunityKit_Settings::TAB_FIELD . ']' ) );
			?>
			<section class="communitykit-admin-card" id="communitykit-emoji-settings" aria-labelledby="communitykit-admin-emoji-title">
				<h2 id="communitykit-admin-emoji-title"><?php esc_html_e( 'Where the emoji button shows', 'communitykit-for-buddypress' ); ?></h2>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'The button opens a picker with categories, a search and the member\'s recently used emoji. Emoji are inserted as plain text where the cursor is.', 'communitykit-for-buddypress' ); ?></p>
				<?php if ( ! $storage ) : ?>
					<p class="communitykit-admin-note" id="communitykit-emoji-storage-note"><span class="dashicons dashicons-warning" aria-hidden="true"></span><span><?php esc_html_e( 'Your database cannot store emoji: its tables use a character set older than utf8mb4, so WordPress removes emoji from posts when they are saved. The picker stays hidden until the tables are converted to utf8mb4 (ask your host, or use a plugin that converts them).', 'communitykit-for-buddypress' ); ?></span></p>
				<?php endif; ?>
				<?php foreach ( $switches as $key => $texts ) : ?>
					<?php $field_id = 'communitykit-' . str_replace( '_', '-', $key ); ?>
					<div class="communitykit-admin-feature communitykit-admin-photos-field">
						<div>
							<h3><label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $texts[0] ); ?></label></h3>
							<p class="communitykit-admin-muted" id="<?php echo esc_attr( $field_id . '-description' ); ?>"><?php echo esc_html( $texts[1] ); ?></p>
						</div>
						<label class="communitykit-admin-switch" for="<?php echo esc_attr( $field_id ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $option . '[' . $key . ']' ); ?>" value="1" aria-describedby="<?php echo esc_attr( $field_id . '-description' ); ?>" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
							<span class="communitykit-admin-switch-text communitykit-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'communitykit-for-buddypress' ); ?></span>
							<span class="communitykit-admin-switch-text communitykit-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'communitykit-for-buddypress' ); ?></span>
						</label>
					</div>
				<?php endforeach; ?>
				<div class="communitykit-admin-section">
					<h3><?php esc_html_e( 'Good to know', 'communitykit-for-buddypress' ); ?></h3>
					<ul class="communitykit-admin-facts">
						<li><?php esc_html_e( 'More than 600 common emoji in eight categories, shown by the member\'s own device. No skin-tone choices and no country flags yet.', 'communitykit-for-buddypress' ); ?></li>
						<li><?php esc_html_e( 'Recently used emoji are remembered in each member\'s browser, not on the site.', 'communitykit-for-buddypress' ); ?></li>
					</ul>
				</div>
			</section>
			<div class="communitykit-admin-savebar">
				<?php submit_button( __( 'Save changes', 'communitykit-for-buddypress' ), 'primary', 'submit', false ); ?>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'Saves the emoji settings. The other pages keep their settings.', 'communitykit-for-buddypress' ); ?></p>
			</div>
		</form>
	</div>
	<?php
}
