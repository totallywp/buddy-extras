<?php
/**
 * The settings page: Settings > Buddy Extras.
 *
 * @package Buddy_Extras
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page: a menu beside the page it shows. Features has a switch per
 * module and the uninstall choice; every module that is switched on and has
 * a page of its own stands in the menu under its group; then Tools (the
 * copies from BuddyBoss 3.x and the old BuddyBoss plugins).
 *
 * The pages are links (?tab=, the name from when they were tabs), each with
 * its own form. The forms post to options.php (Settings API: it checks the
 * nonce and manage_options). A form of bc_extras_settings sends the hidden
 * field `_tab`, and the sanitiser changes only that page's settings, so
 * saving one never resets another's, whatever the menu shows. The tab order
 * of Profile & Group Tabs is its own option (bc_extras_tabs) with its own
 * form.
 *
 * @since 1.2.0 In tabs.
 * @since 1.6.0 With a menu of what is switched on.
 */
final class Buddy_Extras_Settings {

	/**
	 * Settings page slug.
	 */
	const PAGE = 'buddy-extras';

	/**
	 * Settings group of bc_extras_settings.
	 */
	const GROUP = 'buddy_extras';

	/**
	 * Settings group of buddy_extras_tabs (Profile & Group Tabs).
	 */
	const TABS_GROUP = 'bc_extras_tabs';

	/**
	 * Option of Profile & Group Tabs (the same as BUDDY_EXTRAS_TABS_OPTION,
	 * which is only defined while BuddyPress is active).
	 *
	 * @since 1.2.0
	 */
	const TABS_OPTION = 'bc_extras_tabs';

	/**
	 * The user guide, where every "Documentation" link in wp-admin goes.
	 */
	const DOCS_URL = 'https://totallywp.com/docs/product/buddy-extras/';

	/**
	 * Where problems are reported: the plugin's support forum on WordPress.org.
	 *
	 * @since 4.0.0
	 */
	const ISSUES_URL = 'https://wordpress.org/support/plugin/buddy-extras/';

	/**
	 * Hidden field that says which page a form belongs to.
	 */
	const TAB_FIELD = '_tab';

	/**
	 * Admin action of the "Run the migration again" button (Tools).
	 */
	const MIGRATE_ACTION = 'buddy_extras_run_migration';

	/**
	 * Hooks the page.
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'add_option_' . BUDDY_EXTRAS_SETTINGS_OPTION, array( __CLASS__, 'features_added' ), 10, 2 );
		add_action( 'update_option_' . BUDDY_EXTRAS_SETTINGS_OPTION, array( __CLASS__, 'features_saved' ), 10, 2 );
		add_action( 'admin_post_' . self::MIGRATE_ACTION, array( __CLASS__, 'run_migration' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BUDDY_EXTRAS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Every page there can be: id => label. Features (its id is still
	 * general), the modules' pages (in their order;
	 * buddy_extras_register_module()), Tools. Also the pages of
	 * modules that are off: menu() is what the page shows.
	 *
	 * @since 1.2.0
	 * @since 1.5.0 The modules' tabs come from the module registry.
	 * @since 1.6.0 General is called Features; added Updates.
	 * @since 4.0.0 No Updates: WordPress.org updates the plugin.
	 *
	 * @return array<string, string>
	 */
	public static function tabs() {
		$tabs = array( 'general' => __( 'Features', 'buddy-extras' ) );

		foreach ( buddy_extras_modules_with_tabs() as $id => $module ) {
			$tabs[ $module['tab']['id'] ] = self::page_label( $id );
		}

		$tabs['tools'] = __( 'Tools', 'buddy-extras' );

		return $tabs;
	}

	/**
	 * The name of a module's page: its tab's label, else the module's.
	 *
	 * @since 1.6.0
	 *
	 * @param string $module Module id.
	 * @return string
	 */
	private static function page_label( $module ) {
		$registered = buddy_extras_get_module( $module );

		return null !== $registered && null !== $registered['tab'] && null !== $registered['tab']['label'] ? buddy_extras_modules_text( $registered['tab']['label'] ) : buddy_extras_module_label( $module );
	}

	/**
	 * The modules' part of the menu: per group that has any, the pages of the
	 * modules that are switched on, page id => label.
	 *
	 * @since 1.6.0
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function menu() {
		$menu = array();

		foreach ( buddy_extras_modules_by_group() as $group => $modules ) {
			foreach ( $modules as $id => $module ) {
				if ( self::has_page( $id ) ) {
					$menu[ $group ][ $module['tab']['id'] ] = self::page_label( $id );
				}
			}
		}

		return $menu;
	}

	/**
	 * Whether a module's page can be opened now: it has one and the module is
	 * switched on. The saved switch counts, not whether the module runs: what
	 * it still needs is often said, or entered, on its page. A module that a
	 * constant in wp-config.php switches on counts as on.
	 *
	 * @since 1.6.0
	 *
	 * @param string $module Module id.
	 * @return bool
	 */
	public static function has_page( $module ) {
		$registered = buddy_extras_get_module( $module );

		if ( null === $registered || null === $registered['tab'] ) {
			return false;
		}

		return (bool) buddy_extras_get_setting( $module )
			|| true === buddy_extras_legacy_module_override( $module );
	}

	/**
	 * Whether a module has anything to set on its page. The Wall has not: its
	 * page holds information.
	 *
	 * @since 1.6.0
	 *
	 * @param string $module Module id.
	 * @return bool
	 */
	private static function has_settings( $module ) {
		$registered = buddy_extras_get_module( $module );

		return null !== $registered && ( array() !== $registered['settings'] || array() !== $registered['options'] );
	}

	/**
	 * The names of the groups.
	 *
	 * @since 1.6.0
	 *
	 * @return array<string, string>
	 */
	private static function group_labels() {
		return array(
			'posting' => __( 'Posting', 'buddy-extras' ),
			'stream'  => __( 'Activity stream', 'buddy-extras' ),
			'members' => __( 'Members', 'buddy-extras' ),
			'safety'  => __( 'Safety', 'buddy-extras' ),
			'site'    => __( 'Site', 'buddy-extras' ),
			'more'    => _x( 'More', 'Group of features from other plugins', 'buddy-extras' ),
		);
	}

	/**
	 * The module of a tab, or ''.
	 *
	 * @since 1.2.0
	 *
	 * @param string $tab Tab id.
	 * @return string
	 */
	public static function tab_module( $tab ) {
		foreach ( buddy_extras_modules_with_tabs() as $id => $module ) {
			if ( $module['tab']['id'] === $tab ) {
				return $id;
			}
		}

		return '';
	}

	/**
	 * The page asked for: ?tab=, '' when there is none by that name.
	 *
	 * @since 1.6.0
	 *
	 * @return string
	 */
	private static function requested_tab() {
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the page shown.

		return isset( self::tabs()[ $tab ] ) ? $tab : '';
	}

	/**
	 * The page shown: ?tab=, else Features (general).
	 *
	 * @since 1.2.0
	 * @since 1.6.0 Features too for a module that is off.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tab = self::requested_tab();

		return '' === $tab || '' !== self::requested_off_module() ? 'general' : $tab;
	}

	/**
	 * The module whose page was asked for while it is off, or ''. Features is
	 * shown instead, at its row.
	 *
	 * @since 1.6.0
	 *
	 * @return string Module id.
	 */
	private static function requested_off_module() {
		$module = self::tab_module( self::requested_tab() );

		return '' !== $module && ! self::has_page( $module ) ? $module : '';
	}

	/**
	 * The Pro module whose page was asked for (an old bookmark, a link in an
	 * old email) while Buddy Extras Pro is not there, or ''. Features says
	 * where it is.
	 *
	 * @since 3.0.0
	 *
	 * @return string Module id.
	 */
	private static function requested_pro_module() {
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what the page says.
		foreach ( buddy_extras_pro_modules_missing() as $id ) {
			if ( '' !== $tab && buddy_extras_pro_modules()[ $id ]['tab'] === $tab ) {
				return $id;
			}
		}

		return '';
	}

	/**
	 * URL of the settings screen, or of one of its pages.
	 *
	 * @since 1.2.0 Added $tab.
	 *
	 * @param string $tab Page id; '' or general for Features.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );

		return '' !== $tab && 'general' !== $tab ? add_query_arg( 'tab', rawurlencode( $tab ), $url ) : $url;
	}

	/**
	 * The settings a page's form saves: on Features the module switches and
	 * delete_data, on a module's page the settings that module registered.
	 *
	 * @since 1.2.0
	 * @since 1.5.0 From the module registry.
	 *
	 * @param string $tab Tab id.
	 * @return string[] Setting keys.
	 */
	public static function tab_keys( $tab ) {
		$keys = array();

		if ( 'general' === $tab ) {
			// The module switches, then the settings of no module (delete_data).
			$keys = array_keys( buddy_extras_registered_modules() );
			foreach ( array_keys( buddy_extras_default_settings() ) as $key ) {
				$owner = buddy_extras_setting_owner( $key );
				if ( null !== $owner && '' === $owner['module'] ) {
					$keys[] = $key;
				}
			}

			return $keys;
		}

		$module = self::tab_module( $tab );
		if ( '' === $module ) {
			return array();
		}

		// The module's own settings, in the option's order (not its switch:
		// that is on Features).
		foreach ( array_keys( buddy_extras_default_settings() ) as $key ) {
			$owner = buddy_extras_setting_owner( $key );
			if ( $key !== $module && null !== $owner && $module === $owner['module'] ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Registers the options with their sanitisers.
	 */
	public static function register_setting() {
		register_setting(
			self::GROUP,
			BUDDY_EXTRAS_SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => buddy_extras_default_settings(),
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::TABS_GROUP,
			self::TABS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_tabs' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Keeps only the known settings.
	 *
	 * From a tab's form (with `_tab`): only that tab's settings change; a
	 * switch of the tab that was not sent is off (an unticked box is not
	 * submitted), every other setting keeps its current value.
	 *
	 * Without `_tab` (the whole set, e.g. from code): switches as booleans,
	 * a missing switch off; a setting that is not a switch and was not sent
	 * keeps its current value.
	 *
	 * Values are cleaned by buddy_extras_sanitize_setting(); see
	 * sanitize_field() for the ones the page explains.
	 *
	 * What is stored and belongs to no module that is there stays exactly as
	 * it is, whichever page is saved (keep_stored_settings()).
	 *
	 * @since 1.2.0 Saves one tab at a time.
	 *
	 * @param mixed $input Submitted value.
	 * @return array<string, bool|int|string>
	 */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = buddy_extras_get_settings();
		$clean   = array();
		$tab     = isset( $input[ self::TAB_FIELD ] ) && is_scalar( $input[ self::TAB_FIELD ] ) ? sanitize_key( (string) $input[ self::TAB_FIELD ] ) : '';
		$keys    = '' !== $tab ? self::tab_keys( $tab ) : null;

		foreach ( buddy_extras_default_settings() as $key => $default ) {
			if ( null !== $keys && ! in_array( $key, $keys, true ) ) {
				$clean[ $key ] = $current[ $key ];
			} elseif ( is_bool( $default ) ) {
				$clean[ $key ] = ! empty( $input[ $key ] );
			} elseif ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = self::sanitize_field( $key, $input[ $key ], $current[ $key ] );
			} else {
				$clean[ $key ] = $current[ $key ];
			}
		}

		return self::keep_stored_settings( $clean, null === $keys ? $input : array() );
	}

	/**
	 * Puts back, exactly as it is stored, every setting that no module here
	 * has registered: the switches and settings of Buddy Extras Pro's modules
	 * while Pro is switched off, and of another plugin's module while that
	 * plugin is; the settings Photos had in this plugin, which Buddy Media
	 * copies when it is activated; and the switch of Slides, which the Buddy
	 * Classic theme copies when it takes the slideshow over. A site must never
	 * lose them by saving a page.
	 *
	 * @since 1.6.0
	 * @since 2.0.0 Also the switch of Slides.
	 * @since 3.0.0 Every setting nobody registered, not a list.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 * @param array<string, mixed> $whole    The whole set saved from code, which may add settings of Photos and Slides that are not stored yet (the migration); else empty.
	 * @return array<string, mixed>
	 */
	private static function keep_stored_settings( $settings, $whole ) {
		$stored = get_option( BUDDY_EXTRAS_SETTINGS_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array_merge(
			$settings,
			array_intersect_key( $whole, array_flip( buddy_extras_kept_setting_keys() ) ),
			array_diff_key( $stored, buddy_extras_default_settings() )
		);
	}

	/**
	 * What became of Photos: one sentence, with a link to its settings while
	 * the plugin that runs it says where they are.
	 *
	 * @since 1.6.0
	 *
	 * @return string Escaped HTML.
	 */
	public static function photos_elsewhere_html() {
		if ( ! buddy_extras_photos_run_elsewhere() ) {
			return esc_html__( 'Photos is now a plugin of its own, Buddy Media.', 'buddy-extras' );
		}

		/**
		 * Filters where the settings page sends people for Photos while
		 * another plugin runs it.
		 *
		 * @since 1.6.0
		 *
		 * @param array<string, mixed> $where `plugin`: the plugin's name; `url`: the address of its settings page. Empty: a sentence without a link.
		 */
		$where = (array) apply_filters( 'buddy_extras_photos_elsewhere_settings', array() );
		$name  = isset( $where['plugin'] ) && is_string( $where['plugin'] ) ? trim( $where['plugin'] ) : '';
		$url   = isset( $where['url'] ) && is_string( $where['url'] ) ? esc_url( $where['url'] ) : '';
		$name  = esc_html( '' !== $name ? $name : 'Buddy Media' );

		return sprintf(
			/* translators: %s: the name of the plugin Buddy Media, usually a link to its settings. */
			esc_html__( 'Photos is now a plugin of its own, %s, where you find its settings.', 'buddy-extras' ),
			'' !== $url ? '<a href="' . $url . '">' . $name . '</a>' : $name
		);
	}

	/**
	 * The first save of the settings (add_option): compared with the defaults.
	 *
	 * @since 1.6.0
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved settings.
	 */
	public static function features_added( $option, $value ) {
		self::features_saved( buddy_extras_default_settings(), $value );
	}

	/**
	 * After a save of the Features form: says which features are on or off
	 * now, with links to their pages, in place of WordPress's "Settings
	 * saved." (which stays when no switch changed).
	 *
	 * @since 1.6.0
	 *
	 * @param mixed $old   Settings before.
	 * @param mixed $value Settings now.
	 */
	public static function features_saved( $old, $value ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- options.php checked it before it saved.
		$posted = isset( $_POST[ BUDDY_EXTRAS_SETTINGS_OPTION ] ) && is_array( $_POST[ BUDDY_EXTRAS_SETTINGS_OPTION ] ) ? $_POST[ BUDDY_EXTRAS_SETTINGS_OPTION ] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared.
		$form   = isset( $_POST['option_page'] ) && self::GROUP === $_POST['option_page'] && 'general' === ( $posted[ self::TAB_FIELD ] ?? '' );
		// phpcs:enable
		if ( ! $form || ! function_exists( 'add_settings_error' ) ) {
			return;
		}

		$message = self::changes_html( (array) $old, (array) $value );
		if ( '' !== $message ) {
			// The code WordPress uses for its own message.
			add_settings_error( BUDDY_EXTRAS_SETTINGS_OPTION, 'settings_updated', $message, 'success' );
		}
	}

	/**
	 * What a save switched on and off: "Polls is on. Open its settings."
	 *
	 * @since 1.6.0
	 *
	 * @param array<string, mixed> $old   Settings before.
	 * @param array<string, mixed> $value Settings now.
	 * @return string Escaped HTML, '' when no switch changed.
	 */
	private static function changes_html( $old, $value ) {
		$on  = array();
		$off = array();
		foreach ( buddy_extras_modules_by_group() as $modules ) {
			foreach ( array_keys( $modules ) as $id ) {
				if ( empty( $old[ $id ] ) && ! empty( $value[ $id ] ) ) {
					$on[ $id ] = esc_html( buddy_extras_module_label( $id ) );
				} elseif ( ! empty( $old[ $id ] ) && empty( $value[ $id ] ) ) {
					$off[ $id ] = esc_html( buddy_extras_module_label( $id ) );
				}
			}
		}

		$text = array();
		if ( $on ) {
			/* translators: %s: name of a feature, or several ("Polls and Hashtags"). */
			$text[] = sprintf( esc_html( _n( '%s is on.', '%s are on.', count( $on ), 'buddy-extras' ) ), wp_sprintf( '%l', array_values( $on ) ) );

			$links = array();
			foreach ( $on as $id => $label ) {
				$module = buddy_extras_get_module( $id );
				if ( null === $module || null === $module['tab'] ) {
					continue;
				}
				$url = esc_url( self::url( $module['tab']['id'] ) );
				if ( count( $on ) > 1 ) {
					$links[] = '<a href="' . $url . '">' . $label . '</a>';
				} elseif ( self::has_settings( $id ) ) {
					$text[] = '<a href="' . $url . '">' . esc_html__( 'Open its settings', 'buddy-extras' ) . '</a>.';
				} else {
					$text[] = '<a href="' . $url . '">' . esc_html__( 'Open its page', 'buddy-extras' ) . '</a>.';
				}
			}
			if ( $links ) {
				/* translators: %s: links with the names of features. */
				$text[] = sprintf( esc_html__( 'Open the settings of %s.', 'buddy-extras' ), wp_sprintf( '%l', $links ) );
			}
		}
		if ( $off ) {
			/* translators: %s: name of a feature, or several ("Polls and Hashtags"). */
			$text[] = sprintf( esc_html( _n( '%s is off.', '%s are off.', count( $off ), 'buddy-extras' ) ), wp_sprintf( '%l', array_values( $off ) ) );
		}

		return implode( ' ', $text );
	}

	/**
	 * Cleans the Profile & Group Tabs form (see
	 * buddy_extras_tabs_sanitize_config()); "Reset to BuddyPress's order"
	 * empties the order and keeps the rest.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize_tabs( $input ) {
		if ( ! function_exists( 'buddy_extras_tabs_sanitize_config' ) ) {
			// Without BuddyPress there is no form to save: keep what is stored.
			return get_option( self::TABS_OPTION, array() );
		}

		$config = buddy_extras_tabs_sanitize_config( $input );

		if ( is_array( $input ) && ! empty( $input['reset'] ) ) {
			$config['profile']['order']   = array();
			$config['profile']['subnavs'] = array();
			$config['groups']['order']    = array();
		}

		return $config;
	}

	/**
	 * Cleans one submitted value that is not a switch. A "Time
	 * limit" the setting can't take keeps the current value and says why on
	 * the page; anything else goes through
	 * buddy_extras_sanitize_setting().
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $value   Submitted value.
	 * @param mixed  $current Current value.
	 * @return bool|int|string
	 */
	private static function sanitize_field( $key, $value, $current ) {
		// A list of fields (checkboxes, one input per line) goes as submitted
		// to the cleaner of a module that is not built in; the built-ins'
		// cleaners only ever got text.
		if ( ! is_scalar( $value ) ) {
			$owner  = buddy_extras_setting_owner( (string) $key );
			$module = null !== $owner && '' !== $owner['module'] ? buddy_extras_get_module( $owner['module'] ) : null;
			if ( null !== $module && empty( $module['builtin'] ) && is_callable( $owner['sanitize'] ) ) {
				return buddy_extras_sanitize_setting( $key, $value );
			}
		}

		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( 'edit_activity_timeout' === $key && ( ! preg_match( '/^\d+$/', $value ) || (int) $value > BUDDY_EXTRAS_EDIT_ACTIVITY_MAX_TIMEOUT ) ) {
			/* translators: %s: the largest number of minutes. */
			self::error( 'edit_activity_timeout', sprintf( __( 'The time limit must be a whole number of minutes from 0 (no limit) to %s. It was not changed.', 'buddy-extras' ), number_format_i18n( BUDDY_EXTRAS_EDIT_ACTIVITY_MAX_TIMEOUT ) ) );
			return $current;
		}

		return buddy_extras_sanitize_setting( $key, $value );
	}

	/**
	 * Adds an error notice for the settings page once (WordPress may run the
	 * sanitiser twice for one save).
	 *
	 * @param string $code    Error code.
	 * @param string $message Plain text.
	 */
	private static function error( $code, $message ) {
		foreach ( get_settings_errors( BUDDY_EXTRAS_SETTINGS_OPTION ) as $error ) {
			if ( 'buddy_extras_' . $code === $error['code'] ) {
				return;
			}
		}

		add_settings_error( BUDDY_EXTRAS_SETTINGS_OPTION, 'buddy_extras_' . $code, $message, 'error' );
	}

	/**
	 * Adds the page under Settings.
	 */
	public static function add_page() {
		add_options_page(
			__( 'Buddy Extras', 'buddy-extras' ),
			__( 'Buddy Extras', 'buddy-extras' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'buddy-extras' ) . '</a>' );

		return $links;
	}

	/**
	 * Explains a missing requirement.
	 *
	 * @param string $requirement Key from buddy_extras_module_missing_requirements().
	 * @return string Plain text.
	 */
	public static function requirement_label( $requirement ) {
		switch ( $requirement ) {
			case 'buddypress':
				return __( 'the BuddyPress plugin', 'buddy-extras' );
			case 'legacy':
				if ( buddy_extras_buddy_classic_theme_active() ) {
					return __( 'the BuddyPress Legacy template pack, which the Buddy Classic theme is built on (Settings > BuddyPress > Options)', 'buddy-extras' );
				}

				return __( 'the BuddyPress Nouveau or Legacy template pack (Settings > BuddyPress > Options)', 'buddy-extras' );
			case 'activity':
				return __( 'the BuddyPress Activity Streams component', 'buddy-extras' );
			case 'friends':
				return __( 'the BuddyPress Friend Connections component', 'buddy-extras' );
			case 'buddyboss-theme':
				return __( 'a theme other than BuddyBoss 3.x or 4.x, which have their own versions of these features (switch to Buddy Classic)', 'buddy-extras' );
			case 'buddypress-edit-activity':
				return __( 'the BuddyPress Edit Activity plugin to be deactivated, after its settings are copied (see Tools)', 'buddy-extras' );
			case 'bp-reorder-tabs':
				return __( 'the BuddyPress Reorder Tabs plugin to be deactivated, after its settings are copied (see Tools)', 'buddy-extras' );
		}

		// A requirement of a module's own (its `requirement_labels`).
		foreach ( buddy_extras_registered_modules() as $module ) {
			if ( isset( $module['requirement_labels'][ $requirement ] ) ) {
				return buddy_extras_modules_text( $module['requirement_labels'][ $requirement ] );
			}
		}

		return $requirement;
	}

	/**
	 * Loads the page's stylesheet and script, and on the Profile & Group Tabs
	 * page the script that reorders the tabs; on this screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'buddy-extras-admin', BUDDY_EXTRAS_URL . 'assets/css/admin.css', array( 'dashicons' ), BUDDY_EXTRAS_VERSION );
		wp_enqueue_script( 'buddy-extras-admin-settings', BUDDY_EXTRAS_URL . 'assets/js/admin-settings.js', array(), BUDDY_EXTRAS_VERSION, true );

		if ( 'tabs' === self::current_tab() && function_exists( 'buddy_extras_tabs_admin_lists' ) ) {
			wp_enqueue_script( 'buddy-extras-admin-tabs', BUDDY_EXTRAS_URL . 'assets/js/admin-tabs.js', array( 'jquery', 'jquery-ui-sortable' ), BUDDY_EXTRAS_VERSION, true );
			wp_localize_script(
				'buddy-extras-admin-tabs',
				'BuddyExtrasAdminTabs',
				array(
					/* translators: 1: tab name, 2: its position, 3: number of tabs. */
					'moved' => __( '%1$s moved to position %2$d of %3$d.', 'buddy-extras' ),
				)
			);
		}
	}

	/**
	 * Prints a link that opens in a new tab, with an optional dashicon.
	 *
	 * @param string $url   Link target.
	 * @param string $label Link text.
	 * @param string $icon  Dashicon name without the "dashicons-" prefix, or ''.
	 */
	private static function external_link( $url, $label, $icon = '' ) {
		printf(
			'<a href="%1$s" target="_blank" rel="noopener">%2$s%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_url( $url ),
			'' !== $icon ? '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' : '',
			esc_html( $label ),
			esc_html__( '(opens in a new tab)', 'buddy-extras' )
		);
	}

	/**
	 * Prints a note in a feature row.
	 *
	 * @param string $text Plain text.
	 */
	public static function note( $text ) {
		printf(
			'<p class="buddy-extras-admin-note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>%s</span></p>',
			esc_html( $text )
		);
	}

	/**
	 * Prints a note with links (HTML limited to links and code).
	 *
	 * @since 1.2.0
	 *
	 * @param string $html Escaped HTML.
	 * @param string $id   Element id, or ''.
	 */
	public static function note_html( $html, $id = '' ) {
		printf(
			'<p class="buddy-extras-admin-note"%1$s><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>%2$s</span></p>',
			'' !== $id ? ' id="' . esc_attr( $id ) . '"' : '',
			wp_kses(
				$html,
				array(
					'a'    => array( 'href' => array() ),
					'code' => array(),
				)
			)
		);
	}

	/**
	 * Prints the hidden fields of a bc_extras_settings form: the nonce and
	 * the tab.
	 *
	 * @since 1.2.0
	 *
	 * @param string $tab Tab id.
	 */
	public static function settings_fields( $tab ) {
		settings_fields( self::GROUP );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( BUDDY_EXTRAS_SETTINGS_OPTION . '[' . self::TAB_FIELD . ']' ), esc_attr( $tab ) );
	}

	/**
	 * Prints a form's save bar.
	 *
	 * @since 1.2.0
	 *
	 * @param string $text What the button saves (plain text).
	 */
	public static function savebar( $text ) {
		self::print_savebar( $text );
	}

	/**
	 * Prints a save bar, on Features with the line that counts the switches
	 * that are not saved yet (assets/js/admin-settings.js fills it).
	 *
	 * @since 1.6.0
	 *
	 * @param string   $text    What the button saves (plain text).
	 * @param string[] $unsaved The line for 1, 2, 3 ... switches.
	 */
	private static function print_savebar( $text, $unsaved = array() ) {
		?>
		<div class="buddy-extras-admin-savebar">
			<?php submit_button( __( 'Save changes', 'buddy-extras' ), 'primary', 'submit', false ); ?>
			<p class="buddy-extras-admin-muted">
				<?php echo esc_html( $text ); ?>
				<?php if ( $unsaved ) : ?>
					<span class="buddy-extras-admin-unsaved" role="status" data-lines="<?php echo esc_attr( (string) wp_json_encode( $unsaved ) ); ?>"></span>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Prints a card's "Good to know" list.
	 *
	 * @since 1.5.0
	 *
	 * @param string[] $items Plain text, one fact each.
	 */
	public static function facts( $items ) {
		?>
		<div class="buddy-extras-admin-section">
			<h3><?php esc_html_e( 'Good to know', 'buddy-extras' ); ?></h3>
			<ul class="buddy-extras-admin-facts">
				<?php foreach ( $items as $item ) : ?>
					<li><?php echo esc_html( $item ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Prints the start of a setting's row (the name is from when only Photos
	 * had settings): the heading with the label,
	 * the description and, when the setting can't be changed, why.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Field label.
	 * @param string $description Plain text.
	 * @param string $unavailable Why it can't be changed, or ''.
	 * @param bool   $legend      Whether the label is a fieldset's legend (radio buttons) rather than a label.
	 */
	public static function photos_field_intro( $key, $label, $description, $unavailable, $legend = false ) {
		$field_id = self::photos_field_id( $key );

		if ( $legend ) {
			printf( '<legend class="buddy-extras-admin-legend"><h3>%s</h3></legend>', esc_html( $label ) );
		} else {
			printf( '<h3><label for="%1$s">%2$s</label></h3>', esc_attr( $field_id ), esc_html( $label ) );
		}
		printf( '<p class="buddy-extras-admin-muted" id="%1$s">%2$s</p>', esc_attr( $field_id . '-description' ), esc_html( $description ) );

		if ( '' !== $unavailable ) {
			printf(
				'<p class="buddy-extras-admin-note" id="%1$s"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>%2$s</span></p>',
				esc_attr( $field_id . '-unavailable' ),
				esc_html( $unavailable )
			);
		}
	}

	/**
	 * The id of a setting's field: buddy-extras-edit-activity-timeout ...
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function photos_field_id( $key ) {
		return 'buddy-extras-' . str_replace( '_', '-', $key );
	}

	/**
	 * The ids a field is described by.
	 *
	 * @param string $key         Setting key.
	 * @param string $unavailable Why it can't be changed, or ''.
	 * @return string
	 */
	public static function photos_field_describedby( $key, $unavailable ) {
		$field_id = self::photos_field_id( $key );

		return $field_id . '-description' . ( '' !== $unavailable ? ' ' . $field_id . '-unavailable' : '' );
	}

	/**
	 * Prints a setting's switch row.
	 *
	 * @param array<string, bool|int|string> $settings    Current settings.
	 * @param string                         $key         Setting key.
	 * @param string                         $label       Label.
	 * @param string                         $description Plain text.
	 */
	public static function photos_switch( $settings, $key, $label, $description ) {
		$field_id = self::photos_field_id( $key );
		$name     = BUDDY_EXTRAS_SETTINGS_OPTION . '[' . $key . ']';
		?>
		<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field">
			<div>
				<?php self::photos_field_intro( $key, $label, $description, '' ); ?>
			</div>
			<label class="buddy-extras-admin-switch" for="<?php echo esc_attr( $field_id ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" aria-describedby="<?php echo esc_attr( self::photos_field_describedby( $key, '' ) ); ?>" <?php checked( (bool) $settings[ $key ] ); ?> />
				<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'buddy-extras' ); ?></span>
				<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'buddy-extras' ); ?></span>
			</label>
		</div>
		<?php
	}

	/*
	 * ---------------------------------------------------------------------
	 * The page
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Prints the settings page: the header, the menu and the current page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$current = self::current_tab();
		?>
		<div class="wrap buddy-extras-admin">

			<div class="buddy-extras-admin-header">
				<div class="buddy-extras-admin-heading">
					<h1><?php esc_html_e( 'Buddy Extras', 'buddy-extras' ); ?></h1>
					<span class="buddy-extras-admin-badge"><span class="screen-reader-text"><?php esc_html_e( 'Version', 'buddy-extras' ); ?> </span><?php echo esc_html( BUDDY_EXTRAS_VERSION ); ?></span>
				</div>
				<ul class="buddy-extras-admin-header-links">
					<li><?php self::external_link( self::DOCS_URL, __( 'Documentation', 'buddy-extras' ) ); ?></li>
					<li><?php self::external_link( self::ISSUES_URL, __( 'Report a problem', 'buddy-extras' ) ); ?></li>
				</ul>
				<p class="buddy-extras-admin-description"><?php esc_html_e( 'Switch on what you want. What is on and has settings is in the menu. Switching something off keeps its settings.', 'buddy-extras' ); ?></p>
			</div>

			<div class="buddy-extras-admin-layout">
				<?php self::render_menu( $current ); ?>

				<div class="buddy-extras-admin-content">
					<?php // WordPress moves the notices to here: beside the menu, above the page. ?>
					<hr class="wp-header-end">
					<?php
					self::render_action_notices();

					$module = buddy_extras_get_module( self::tab_module( $current ) );

					if ( null !== $module && is_callable( $module['tab']['render'] ) ) {
						// A module's page (includes/<module>/module.php).
						call_user_func( $module['tab']['render'], $module['id'] );
					} elseif ( 'tools' === $current ) {
						self::render_tools_tab();
					} else {
						self::render_general_tab();
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints the menu: Features, the modules that are switched on under their
	 * groups, Tools. On a narrow screen a button opens it
	 * (assets/js/admin-settings.js); without JavaScript it is open.
	 *
	 * @since 1.6.0
	 *
	 * @param string $current Page shown.
	 */
	private static function render_menu( $current ) {
		$tabs   = self::tabs();
		$groups = self::group_labels();
		?>
		<nav class="buddy-extras-admin-nav" aria-label="<?php esc_attr_e( 'Buddy Extras settings', 'buddy-extras' ); ?>">
			<button type="button" class="buddy-extras-admin-menu-button" aria-expanded="false" aria-controls="buddy-extras-admin-menu">
				<span>
					<?php
					printf(
						/* translators: %s: name of the page shown, e.g. "Post Audience". */
						esc_html__( 'Menu: %s', 'buddy-extras' ),
						'<strong>' . esc_html( $tabs[ $current ] ) . '</strong>'
					);
					?>
				</span>
				<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
			</button>
			<div class="buddy-extras-admin-menu" id="buddy-extras-admin-menu">
				<ul>
					<?php self::menu_entry( 'general', $tabs['general'], $current ); ?>
				</ul>
				<div class="buddy-extras-admin-menu-groups">
					<?php foreach ( self::menu() as $group => $entries ) : ?>
						<div>
							<p class="buddy-extras-admin-menu-group" id="<?php echo esc_attr( 'buddy-extras-admin-menu-' . $group ); ?>"><?php echo esc_html( $groups[ $group ] ); ?></p>
							<ul aria-labelledby="<?php echo esc_attr( 'buddy-extras-admin-menu-' . $group ); ?>">
								<?php
								foreach ( $entries as $tab => $label ) {
									self::menu_entry( $tab, $label, $current );
								}
								?>
							</ul>
						</div>
					<?php endforeach; ?>
				</div>
				<ul class="buddy-extras-admin-menu-end">
					<?php
					self::menu_entry( 'tools', $tabs['tools'], $current );
					?>
				</ul>
			</div>
		</nav>
		<?php
	}

	/**
	 * Prints one entry of the menu.
	 *
	 * @since 1.6.0
	 * @since 3.0.0 A page of a Pro module has its mark at the end of the line.
	 *
	 * @param string $tab     Page id.
	 * @param string $label   Its name.
	 * @param string $current Page shown.
	 */
	private static function menu_entry( $tab, $label, $current ) {
		$module = buddy_extras_get_module( self::tab_module( $tab ) );
		// Only Pro's: "Free" on every other line would say nothing.
		$pro = null !== $module && 'pro' === $module['edition'];
		?>
		<li>
			<a href="<?php echo esc_url( self::url( $tab ) ); ?>" id="<?php echo esc_attr( 'buddy-extras-tab-' . $tab ); ?>"<?php echo $tab === $current ? ' aria-current="page"' : ''; ?>><span><?php echo esc_html( $label ); ?></span><?php self::edition_badge( $pro ? 'pro' : '' ); ?></a>
		</li>
		<?php
	}

	/**
	 * Prints the top of a page: its title, a sentence and maybe a link.
	 *
	 * @since 1.6.0
	 *
	 * @param string $title  Plain text.
	 * @param string $text   Plain text.
	 * @param string $module Module id, for its marks and its switch; or ''.
	 * @param string $id     Element id, or ''.
	 */
	private static function page_title( $title, $text, $module = '', $id = '' ) {
		?>
		<div class="buddy-extras-admin-title"<?php echo '' !== $id ? ' id="' . esc_attr( $id ) . '"' : ''; ?>>
			<h2>
				<?php
				echo esc_html( $title );
				self::badges( $module );
				?>
			</h2>
			<?php if ( '' !== $module ) : ?>
				<a href="<?php echo esc_url( self::url( 'general' ) . '#buddy-extras-' . $module ); ?>"><?php echo esc_html( buddy_extras_get_setting( $module ) ? __( 'Switch off in Features', 'buddy-extras' ) : __( 'Switch on in Features', 'buddy-extras' ) ); ?></a>
			<?php endif; ?>
			<p class="buddy-extras-admin-muted"><?php echo esc_html( $text ); ?></p>
		</div>
		<?php
	}

	/**
	 * Prints the result of a button that left the page (a copy, the
	 * migration).
	 */
	private static function render_action_notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only shows a message.
		$copied   = isset( $_GET['buddy_extras_copied'] ) ? sanitize_key( wp_unslash( $_GET['buddy_extras_copied'] ) ) : '';
		$migrated = isset( $_GET['buddy_extras_migrated'] ) ? sanitize_key( wp_unslash( $_GET['buddy_extras_migrated'] ) ) : '';
		$publish  = isset( $_GET['buddy_extras_published'] ) ? sanitize_key( wp_unslash( $_GET['buddy_extras_published'] ) ) : '';
		$left     = isset( $_GET['buddy_extras_left'] ) ? absint( $_GET['buddy_extras_left'] ) : 0;
		$failed   = isset( $_GET['buddy_extras_failed'] ) ? absint( $_GET['buddy_extras_failed'] ) : 0;
		// phpcs:enable
		if ( 'error' === $publish ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Sorry, you are not allowed to moderate.', 'buddy-extras' ) . '</p></div>';
		} elseif ( '' !== $publish ) {
			$lines = array(
				sprintf(
					/* translators: %s: number of posts and replies. */
					_n( '%s post or reply is published.', '%s posts and replies are published.', (int) $publish, 'buddy-extras' ),
					number_format_i18n( (int) $publish )
				),
			);
			if ( $left > 0 ) {
				/* translators: %s: number of posts and replies. */
				$lines[] = sprintf( _n( '%s more waits: press the button again.', '%s more wait: press the button again.', $left, 'buddy-extras' ), number_format_i18n( $left ) );
			}
			if ( $failed > 0 ) {
				/* translators: %s: number of posts and replies. */
				$lines[] = sprintf( _n( '%s could not be published, for example a reply to a post that a moderator refused.', '%s could not be published, for example replies to a post that a moderator refused.', $failed, 'buddy-extras' ), number_format_i18n( $failed ) );
			}
			echo '<div class="notice notice-' . ( $left + $failed > 0 ? 'warning' : 'success' ) . '"><p>' . esc_html( implode( ' ', $lines ) ) . '</p></div>';
		}
		$plugins = Buddy_Extras_Old_Plugins::plugins();

		if ( isset( $plugins[ $copied ] ) ) {
			$module = buddy_extras_modules()[ $plugins[ $copied ]['module'] ];
			if ( buddy_extras_is_module_active( $plugins[ $copied ]['module'] ) ) {
				/* translators: 1: plugin name, 2: module name. */
				$text = sprintf( __( 'The settings of %1$s are copied into %2$s.', 'buddy-extras' ), $plugins[ $copied ]['name'], $module );
			} else {
				/* translators: 1: plugin name, 2: module name. */
				$text = sprintf( __( 'The settings of %1$s are copied into %2$s. Switch %2$s on in Features once the plugin is deactivated.', 'buddy-extras' ), $plugins[ $copied ]['name'], $module );
			}
			echo '<div class="notice notice-success"><p>' . esc_html( $text ) . '</p></div>';
		}

		if ( 'done' === $migrated ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'The migration ran; its report is below.', 'buddy-extras' ) . '</p></div>';
		} elseif ( 'paused' === $migrated ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'The migration copied part of the likes; it goes on by itself on the next page loads, or press the button again.', 'buddy-extras' ) . '</p></div>';
		}
	}

	/**
	 * Whether the Favorite buttons say "Like": only where the theme places the
	 * Wall's Like buttons itself (Buddy Classic), never with Nouveau, whose
	 * buttons keep BuddyPress's wording. Elsewhere only the "You like this"
	 * line is the Wall's.
	 *
	 * @since 1.4.0
	 * @since 1.5.0 Public: the Wall's description (includes/wall/module.php) asks.
	 *
	 * @return bool
	 */
	public static function wall_says_like() {
		return buddy_extras_theme_integration() && ! buddy_extras_is_nouveau();
	}

	/**
	 * Prints, on a module's row on Features, why it is off or is on but has
	 * no effect (a constant in wp-config.php, or something it needs), and the
	 * module's own note.
	 *
	 * @param string $module Module id.
	 */
	private static function module_notes( $module ) {
		$missing    = buddy_extras_module_missing_requirements( $module );
		$enabled    = (bool) buddy_extras_get_setting( $module );
		$registered = buddy_extras_get_module( $module );
		$own        = null !== $registered && 1 === count( $missing ) ? ( $registered['requirement_notes'][ $missing[0] ] ?? null ) : null;

		self::override_note( $module );

		if ( null !== $own && is_callable( $own ) ) {
			self::note( (string) call_user_func( $own, $enabled ) );
		} elseif ( ! empty( $missing ) ) {
			self::note(
				sprintf(
					/* translators: %s: list of missing requirements. */
					__( 'Needs %s. Until then it stays off.', 'buddy-extras' ),
					self::requirements_text( $missing )
				)
			);
		}

		$note = null !== $registered && is_callable( $registered['note'] ) ? (string) call_user_func( $registered['note'], $enabled ) : '';
		if ( '' !== $note ) {
			self::note( $note );
		}

		// Shown by the stylesheet while the switch stands off, also before
		// the page is saved.
		$off_note = null !== $registered && is_callable( $registered['off_note'] ) ? (string) call_user_func( $registered['off_note'], $enabled ) : '';
		if ( '' !== $off_note ) {
			echo '<div class="buddy-extras-admin-while-off">';
			self::note( $off_note );
			echo '</div>';
		}
	}

	/**
	 * Prints that a constant in wp-config.php decides about a module.
	 *
	 * @since 1.6.0
	 *
	 * @param string $module Module id.
	 */
	private static function override_note( $module ) {
		$override = buddy_extras_legacy_module_override( $module );

		if ( null !== $override ) {
			self::note(
				$override
					? __( 'Turned on by a constant in wp-config.php; this switch has no effect.', 'buddy-extras' )
					: __( 'Turned off by a constant in wp-config.php; this switch has no effect.', 'buddy-extras' )
			);
		}
	}

	/**
	 * Missing requirements as one phrase.
	 *
	 * @since 1.6.0
	 *
	 * @param string[] $missing Requirement keys.
	 * @return string Plain text.
	 */
	private static function requirements_text( $missing ) {
		return implode( ', ', array_map( array( __CLASS__, 'requirement_label' ), $missing ) );
	}

	/**
	 * Prints the top of a module's page: its name, what it does, a link to its
	 * switch, and why it does not run when it does not. A module's `render`
	 * callback prints it first, as the built-in modules do.
	 *
	 * @since 1.5.0 Public.
	 * @since 1.6.0 A title instead of a card with the status.
	 *
	 * @param string $module Module id.
	 */
	public static function render_module_status( $module ) {
		$missing = buddy_extras_module_missing_requirements( $module );
		$label   = buddy_extras_module_label( $module );

		self::page_title( $label, buddy_extras_module_description( $module ), $module, 'buddy-extras-admin-' . str_replace( '_', '-', $module ) . '-status' );
		self::override_note( $module );

		if ( ! empty( $missing ) && buddy_extras_is_module_enabled( $module ) ) {
			self::note(
				sprintf(
					/* translators: 1: module name, 2: list of missing requirements. */
					__( '%1$s is switched on, but not running yet: it needs %2$s.', 'buddy-extras' ),
					$label,
					self::requirements_text( $missing )
				)
			);
		}
	}

	/**
	 * Prints the marks after the name of a module, as it was registered
	 * (buddy_extras_register_module()): "Free" or "Pro", then "Experimental".
	 *
	 * @since 3.0.0
	 *
	 * @param string $module Module id.
	 */
	private static function badges( $module ) {
		$registered = buddy_extras_get_module( $module );
		if ( null === $registered ) {
			return;
		}

		self::edition_badge( $registered['edition'] );
		if ( $registered['experimental'] ) {
			echo ' <span class="buddy-extras-admin-badge buddy-extras-admin-experimental">' . esc_html__( 'Experimental', 'buddy-extras' ) . '</span>';
		}
	}

	/**
	 * Prints the mark "Free" or "Pro", with a space before it, so that a screen
	 * reader reads it as a word of its own after the name.
	 *
	 * @since 3.0.0
	 *
	 * @param string $edition `free`, `pro`, or '' for a module of another plugin, which gets none.
	 */
	private static function edition_badge( $edition ) {
		if ( 'pro' === $edition ) {
			echo ' <span class="buddy-extras-admin-badge buddy-extras-admin-badge-pro">' . esc_html_x( 'Pro', 'mark of a feature that is in the add-on', 'buddy-extras' ) . '</span>';
		} elseif ( 'free' === $edition ) {
			echo ' <span class="buddy-extras-admin-badge buddy-extras-admin-badge-free">' . esc_html_x( 'Free', 'mark of a feature that is in this plugin', 'buddy-extras' ) . '</span>';
		}
	}

	/**
	 * Features: the module switches in their groups, and the uninstall choice.
	 */
	private static function render_general_tab() {
		$settings = buddy_extras_get_settings();
		$groups   = self::group_labels();
		$off      = self::requested_off_module();
		$unsaved  = array();
		$count    = count( buddy_extras_registered_modules() );
		for ( $i = 1; $i <= $count; $i++ ) {
			/* translators: %s: a number. */
			$unsaved[] = sprintf( _n( '%s switch not saved yet.', '%s switches not saved yet.', $i, 'buddy-extras' ), number_format_i18n( $i ) );
		}
		?>
		<h2 class="screen-reader-text"><?php esc_html_e( 'Features', 'buddy-extras' ); ?></h2>
		<?php
		if ( '' !== $off ) {
			self::off_note( $off );
		}
		self::render_pro_notes();
		?>
		<form class="buddy-extras-admin-main buddy-extras-admin-switchboard" action="options.php" method="post">
			<?php self::settings_fields( 'general' ); ?>
			<?php // Back to Features after saving, also from the address of a module that was off. ?>
			<input type="hidden" name="_wp_http_referer" value="<?php echo esc_url( self::url() ); ?>" />

			<?php
			// Site is always there, for the rows of Photos and Slides, and in its place: before More.
			$by_group = array_merge( array_fill_keys( buddy_extras_module_group_ids(), array() ), buddy_extras_modules_by_group() );
			foreach ( $by_group as $group => $modules ) :
				if ( array() === $modules && 'site' !== $group ) {
					continue;
				}
				?>
				<section class="buddy-extras-admin-card" aria-labelledby="<?php echo esc_attr( 'buddy-extras-admin-group-' . $group ); ?>">
					<h3 class="buddy-extras-admin-card-title" id="<?php echo esc_attr( 'buddy-extras-admin-group-' . $group ); ?>"><?php echo esc_html( $groups[ $group ] ); ?></h3>
					<?php
					foreach ( array_keys( $modules ) as $module ) {
						self::render_feature_row( $module, ! empty( $settings[ $module ] ), $off === $module );
					}
					if ( 'site' === $group ) {
						self::render_photos_elsewhere_row();
						self::render_slides_moved_row();
					}
					?>
				</section>
			<?php endforeach; ?>

			<?php self::render_pro_card(); ?>

			<section class="buddy-extras-admin-card is-danger" aria-labelledby="buddy-extras-admin-uninstall-title">
				<h3 class="buddy-extras-admin-card-title" id="buddy-extras-admin-uninstall-title"><?php esc_html_e( 'Uninstall', 'buddy-extras' ); ?></h3>
				<p>
					<label class="buddy-extras-admin-check" for="buddy-extras-delete-data">
						<input type="checkbox" id="buddy-extras-delete-data" name="<?php echo esc_attr( BUDDY_EXTRAS_SETTINGS_OPTION . '[delete_data]' ); ?>" value="1" aria-describedby="buddy-extras-delete-data-description" <?php checked( (bool) $settings['delete_data'] ); ?> />
						<span><?php esc_html_e( 'Delete these settings when the plugin is deleted', 'buddy-extras' ); ?></span>
					</label>
				</p>
				<p class="buddy-extras-admin-muted" id="buddy-extras-delete-data-description"><?php esc_html_e( 'Off by default: deleting the plugin keeps everything, so it can be installed again without losing anything. Ticked, it also removes the plugin\'s own records, such as members\' notification choices. It never deletes Wall posts, likes, photos or slides, even with this ticked.', 'buddy-extras' ); ?></p>
			</section>

			<?php self::print_savebar( __( 'Saves the features and the uninstall choice.', 'buddy-extras' ), $unsaved ); ?>
		</form>
		<?php
	}

	/**
	 * A module's row on Features: its name, one sentence, its notes, a link to
	 * its page while it has one to open, and its switch.
	 *
	 * @since 1.6.0
	 *
	 * @param string $module Module id.
	 * @param bool   $on     Whether its switch is on.
	 * @param bool   $asked  Whether its page was asked for while it is off.
	 */
	private static function render_feature_row( $module, $on, $asked ) {
		$registered = (array) buddy_extras_get_module( $module );
		$field_id   = 'buddy-extras-' . $module;
		$label      = buddy_extras_module_label( $module );
		$summary    = null !== $registered['summary'] ? buddy_extras_modules_text( $registered['summary'] ) : buddy_extras_module_description( $module );
		?>
		<div class="buddy-extras-admin-feature<?php echo $asked ? ' is-asked' : ''; ?>">
			<div>
				<h4><label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?></label><?php self::badges( $module ); ?></h4>
				<p class="buddy-extras-admin-muted" id="<?php echo esc_attr( $field_id . '-description' ); ?>"><?php echo esc_html( $summary ); ?></p>
				<?php
				self::module_notes( $module );
				if ( $asked ) {
					self::off_note( $module, 'buddy-extras-admin-asked' );
				}
				?>
			</div>
			<?php if ( self::has_page( $module ) ) : ?>
				<?php
				/* translators: %s: name of a feature. */
				$link_label = self::has_settings( $module ) ? __( 'Settings: %s', 'buddy-extras' ) : __( 'Details: %s', 'buddy-extras' );
				?>
				<a class="buddy-extras-admin-feature-link" href="<?php echo esc_url( self::url( $registered['tab']['id'] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( $link_label, $label ) ); ?>"><?php echo esc_html( self::has_settings( $module ) ? __( 'Settings', 'buddy-extras' ) : __( 'Details', 'buddy-extras' ) ); ?></a>
			<?php endif; ?>
			<label class="buddy-extras-admin-switch" for="<?php echo esc_attr( $field_id ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( BUDDY_EXTRAS_SETTINGS_OPTION . '[' . $module . ']' ); ?>" value="1" aria-describedby="<?php echo esc_attr( $field_id . '-description' . ( $asked ? ' buddy-extras-admin-asked' : '' ) ); ?>" <?php checked( $on ); ?> />
				<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'buddy-extras' ); ?></span>
				<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'buddy-extras' ); ?></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Prints that the module whose page was asked for is off: above the first
	 * card, and in its row, where the page scrolls to.
	 *
	 * @since 1.6.0
	 *
	 * @param string $module Module id.
	 * @param string $id     Element id, or ''.
	 */
	private static function off_note( $module, $id = '' ) {
		$text = self::has_settings( $module )
			/* translators: %s: module name. */
			? __( '%s is switched off. Switch it on to see its settings.', 'buddy-extras' )
			/* translators: %s: module name. */
			: __( '%s is switched off. Switch it on to see its page.', 'buddy-extras' );

		printf(
			'<p class="buddy-extras-admin-note is-info"%1$s><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>%2$s</span></p>',
			'' !== $id ? ' id="' . esc_attr( $id ) . '"' : '',
			esc_html( sprintf( $text, buddy_extras_module_label( $module ) ) )
		);
	}

	/**
	 * At the top of Features without Buddy Extras Pro: which features this
	 * site used are in Pro now, and, when the page of one was asked for, where
	 * it is. Nothing on a site that used none.
	 *
	 * @since 3.0.0
	 */
	private static function render_pro_notes() {
		$names   = wp_list_pluck( buddy_extras_pro_module_texts(), 'label' );
		$stopped = array_intersect_key( $names, array_flip( buddy_extras_pro_modules_stopped() ) );
		$asked   = self::requested_pro_module();

		if ( $stopped ) {
			$text = sprintf(
				/* translators: %s: name of a feature, or several ("Polls and Hashtags"). */
				_n( '%s was switched on here and is now part of the add-on Buddy Extras Pro, so it does not run without it. Its settings, and what members made with it, are kept for when Pro is active.', '%s were switched on here and are now part of the add-on Buddy Extras Pro, so they do not run without it. Their settings, and what members made with them, are kept for when Pro is active.', count( $stopped ), 'buddy-extras' ),
				wp_sprintf( '%l', array_values( $stopped ) )
			);
			self::note_html( esc_html( $text ), 'buddy-extras-admin-pro-stopped' );
		}
		if ( '' !== $asked && ! isset( $stopped[ $asked ] ) ) {
			/* translators: %s: name of a feature. */
			self::note_html( esc_html( sprintf( __( '%s is part of the add-on Buddy Extras Pro.', 'buddy-extras' ), $names[ $asked ] ) ), 'buddy-extras-admin-pro-asked' );
		}
	}

	/**
	 * The card that names the modules of Buddy Extras Pro, while Pro is not
	 * there: one line each, without a switch. Only here: the plugin says
	 * nothing about Pro anywhere else.
	 *
	 * @since 3.0.0
	 */
	private static function render_pro_card() {
		$missing = buddy_extras_pro_modules_missing();
		if ( ! $missing ) {
			return;
		}

		$stopped = buddy_extras_pro_modules_stopped();
		$texts   = buddy_extras_pro_module_texts();
		$notes   = array(
			'moderation'    => function_exists( 'buddy_extras_moderation_running_note' ) ? buddy_extras_moderation_running_note() : '',
			'posting_rules' => '',
		);
		$waiting = buddy_extras_pro_waiting_posts();
		if ( $waiting > 0 ) {
			$notes['posting_rules'] = sprintf(
				/* translators: %s: number of posts and replies. */
				_n( '%s post or reply waits for approval. It stays hidden: only its author and administrators see it. Publish it on Tools.', '%s posts and replies wait for approval. They stay hidden: only their authors and administrators see them. Publish them on Tools.', $waiting, 'buddy-extras' ),
				number_format_i18n( $waiting )
			);
		}
		?>
		<section class="buddy-extras-admin-card" id="buddy-extras-admin-pro" aria-labelledby="buddy-extras-admin-pro-title">
			<h3 class="buddy-extras-admin-card-title" id="buddy-extras-admin-pro-title"><?php esc_html_e( 'In Buddy Extras Pro', 'buddy-extras' ); ?></h3>
			<p class="buddy-extras-admin-muted"><?php esc_html_e( 'These features are in a separate add-on, Buddy Extras Pro, which works together with this plugin. With Pro active, each has its switch in the groups above.', 'buddy-extras' ); ?></p>
			<?php
			if ( buddy_extras_pro_too_old() ) {
				self::note( __( 'The Buddy Extras Pro on this site is too old for this version of Buddy Extras, so its features are off. Update Buddy Extras Pro to 3.1.0 or newer. Their settings and data are kept.', 'buddy-extras' ) );
			}
			?>
			<?php foreach ( array_intersect_key( $texts, array_flip( $missing ) ) as $id => $text ) : ?>
				<div class="buddy-extras-admin-feature" data-pro-module="<?php echo esc_attr( $id ); ?>">
					<div>
						<h4><?php echo esc_html( $text['label'] ); ?><?php self::edition_badge( 'pro' ); ?></h4>
						<p class="buddy-extras-admin-muted"><?php echo esc_html( $text['summary'] ); ?></p>
						<?php
						if ( in_array( $id, $stopped, true ) ) {
							self::note( __( 'Was switched on here. Its settings and data are kept.', 'buddy-extras' ) );
						}
						if ( ! empty( $notes[ $id ] ) ) {
							self::note( $notes[ $id ] );
						}
						?>
					</div>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
	}

	/**
	 * The row on Features where Photos had its switch: where it is now.
	 *
	 * @since 1.6.0
	 */
	private static function render_photos_elsewhere_row() {
		?>
		<div class="buddy-extras-admin-feature" id="buddy-extras-photos-elsewhere">
			<div>
				<h4><?php esc_html_e( 'Photos', 'buddy-extras' ); ?></h4>
				<?php self::note_html( self::photos_elsewhere_html() ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * The row on Features where Slides had its switch: where it is now.
	 *
	 * @since 2.0.0
	 */
	private static function render_slides_moved_row() {
		?>
		<div class="buddy-extras-admin-feature" id="buddy-extras-slides-moved">
			<div>
				<h4><?php esc_html_e( 'Slides', 'buddy-extras' ); ?></h4>
				<?php self::note( __( 'The slideshow is now part of the Buddy Classic theme.', 'buddy-extras' ) ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Wall: its status and what it does (it has no settings of its own).
	 */
	public static function render_wall_tab() {
		?>
		<div class="buddy-extras-admin-stack">
			<?php self::render_module_status( 'wall' ); ?>
			<section class="buddy-extras-admin-card" aria-labelledby="buddy-extras-admin-wall-facts-title">
				<h2 id="buddy-extras-admin-wall-facts-title"><?php esc_html_e( 'Good to know', 'buddy-extras' ); ?></h2>
				<ul class="buddy-extras-admin-facts">
					<li><?php esc_html_e( 'The Wall has no settings of its own: it follows BuddyPress\'s components. Posting on a friend\'s Wall needs Friend Connections. A member\'s News Feed shows their friends\' updates and the activity of the groups they belong to (with User Groups on).', 'buddy-extras' ); ?></li>
					<?php if ( self::wall_says_like() ) : ?>
						<li><?php esc_html_e( 'Wall posts and likes are ordinary BuddyPress activity, so they stay when the Wall is switched off; "Like" then shows as BuddyPress\'s "Favorite" again.', 'buddy-extras' ); ?></li>
					<?php else : ?>
						<li><?php esc_html_e( 'Wall posts and likes are ordinary BuddyPress activity (likes are BuddyPress\'s favorites), so they stay when the Wall is switched off.', 'buddy-extras' ); ?></li>
					<?php endif; ?>
				</ul>
			</section>
		</div>
		<?php
	}

	/**
	 * Edit Activity: its status, the card of the old plugin while it is
	 * active, and its settings.
	 */
	public static function render_edit_activity_tab() {
		$settings = buddy_extras_get_settings();
		$option   = BUDDY_EXTRAS_SETTINGS_OPTION;
		$old      = Buddy_Extras_Old_Plugins::is_active( 'edit-activity' );
		?>
		<div class="buddy-extras-admin-stack">
			<?php
			self::render_module_status( 'edit_activity' );
			if ( $old ) {
				Buddy_Extras_Old_Plugins::render_card( 'edit-activity', 'edit-activity' );
			}
			?>
			<form class="buddy-extras-admin-main" action="options.php" method="post">
				<?php self::settings_fields( 'edit-activity' ); ?>
				<section class="buddy-extras-admin-card" id="buddy-extras-edit-activity-settings" aria-labelledby="buddy-extras-admin-edit-activity-title">
					<h2 id="buddy-extras-admin-edit-activity-title"><?php esc_html_e( 'Editing', 'buddy-extras' ); ?></h2>
					<p class="buddy-extras-admin-muted"><?php esc_html_e( 'Who may edit what, and for how long. Members edit in place: an Edit button opens the text under the post.', 'buddy-extras' ); ?></p>

					<fieldset class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked" aria-describedby="buddy-extras-edit-activity-access-description">
						<?php self::photos_field_intro( 'edit_activity_access', __( 'Who may edit', 'buddy-extras' ), __( 'Admins are the site\'s administrators (on a multisite network, also its network administrators); they may edit any post.', 'buddy-extras' ), '', true ); ?>
						<p class="buddy-extras-admin-control buddy-extras-admin-radios">
							<label><input type="radio" name="<?php echo esc_attr( $option . '[edit_activity_access]' ); ?>" id="buddy-extras-edit-activity-access-author" value="author" <?php checked( 'author', $settings['edit_activity_access'] ); ?> /> <?php esc_html_e( 'Members edit their own posts, admins any post', 'buddy-extras' ); ?></label>
							<label><input type="radio" name="<?php echo esc_attr( $option . '[edit_activity_access]' ); ?>" id="buddy-extras-edit-activity-access-admin" value="admin" <?php checked( 'admin', $settings['edit_activity_access'] ); ?> /> <?php esc_html_e( 'Only admins', 'buddy-extras' ); ?></label>
						</p>
					</fieldset>

					<?php
					self::photos_switch( $settings, 'edit_activity_updates', __( 'Updates', 'buddy-extras' ), __( 'Updates can be edited (posts in the activity stream, on Walls and in groups).', 'buddy-extras' ) );
					self::photos_switch( $settings, 'edit_activity_comments', __( 'Replies', 'buddy-extras' ), __( 'Replies (comments on updates) can be edited.', 'buddy-extras' ) );
					?>

					<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked">
						<div>
							<?php self::photos_field_intro( 'edit_activity_timeout', __( 'Time limit', 'buddy-extras' ), __( 'How many minutes after posting a post can still be edited. 0: no limit.', 'buddy-extras' ), '' ); ?>
						</div>
						<p class="buddy-extras-admin-control">
							<input type="number" class="small-text" id="buddy-extras-edit-activity-timeout" name="<?php echo esc_attr( $option . '[edit_activity_timeout]' ); ?>" value="<?php echo esc_attr( (string) $settings['edit_activity_timeout'] ); ?>" min="0" max="<?php echo esc_attr( (string) BUDDY_EXTRAS_EDIT_ACTIVITY_MAX_TIMEOUT ); ?>" step="1" required aria-describedby="buddy-extras-edit-activity-timeout-description" />
							<span aria-hidden="true"><?php esc_html_e( 'minutes', 'buddy-extras' ); ?></span>
						</p>
					</div>

					<?php self::photos_switch( $settings, 'edit_activity_admins_unlimited', __( 'No time limit for admins', 'buddy-extras' ), __( 'Admins can edit any post at any time, whatever the time limit.', 'buddy-extras' ) ); ?>

					<div class="buddy-extras-admin-section">
						<h3><?php esc_html_e( 'Good to know', 'buddy-extras' ); ?></h3>
						<ul class="buddy-extras-admin-facts">
							<li><?php esc_html_e( 'An edited post or reply shows "Edited" with the time of the last edit. Earlier versions are not kept.', 'buddy-extras' ); ?></li>
							<li><?php esc_html_e( 'Members mentioned for the first time in an edit get a notification; those mentioned before don\'t get another one.', 'buddy-extras' ); ?></li>
						</ul>
					</div>
				</section>
				<?php self::savebar( __( 'Saves the editing settings. The other pages keep their settings.', 'buddy-extras' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Profile & Group Tabs: its status, the card of the old plugin while it
	 * is active, and the order of the tabs.
	 */
	public static function render_tabs_tab() {
		$old = Buddy_Extras_Old_Plugins::is_active( 'reorder-tabs' );
		?>
		<div class="buddy-extras-admin-stack">
			<?php
			self::render_module_status( 'tabs' );
			if ( $old ) {
				Buddy_Extras_Old_Plugins::render_card( 'reorder-tabs', 'tabs' );
			}

			if ( ! function_exists( 'buddy_extras_tabs_admin_lists' ) ) {
				echo '</div>';
				return;
			}

			$config = buddy_extras_tabs_get_config();
			$lists  = buddy_extras_tabs_admin_lists();
			$name   = self::TABS_OPTION;
			?>
			<form class="buddy-extras-admin-main buddy-extras-tabs-form" action="options.php" method="post">
				<?php settings_fields( self::TABS_GROUP ); ?>

				<p class="screen-reader-text" id="buddy-extras-tabs-help"><?php esc_html_e( 'Use the Move up and Move down buttons, or drag a tab by its handle.', 'buddy-extras' ); ?></p>
				<div class="screen-reader-text" id="buddy-extras-tabs-live" role="status" aria-live="polite"></div>

				<section class="buddy-extras-admin-card" id="buddy-extras-tabs-profile-card" aria-labelledby="buddy-extras-tabs-profile-title">
					<h2 id="buddy-extras-tabs-profile-title"><?php esc_html_e( 'Profile tabs', 'buddy-extras' ); ?></h2>
					<p class="buddy-extras-admin-muted"><?php esc_html_e( 'The order of the tabs on member profiles, and of the sub-tabs under each. Members see the tabs they may see, in this order. Tabs added later by a plugin keep their place next to the tab they follow now.', 'buddy-extras' ); ?></p>
					<?php self::render_tab_list( 'profile', $lists['profile'] ); ?>

					<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked">
						<div>
							<h3><label for="buddy-extras-tabs-profile-default"><?php esc_html_e( 'Default profile tab', 'buddy-extras' ); ?></label></h3>
							<p class="buddy-extras-admin-muted" id="buddy-extras-tabs-profile-default-description"><?php esc_html_e( 'The tab a profile opens on. Tabs only their member sees (Messages, Notifications, Settings) can\'t be chosen.', 'buddy-extras' ); ?></p>
							<?php if ( defined( 'BP_DEFAULT_COMPONENT' ) && BP_DEFAULT_COMPONENT ) : ?>
								<?php
								/* translators: %s: the value of the constant. */
								self::note_html( sprintf( esc_html__( 'Set to %s by BP_DEFAULT_COMPONENT in wp-config.php, which wins over this choice.', 'buddy-extras' ), '<code>' . esc_html( (string) BP_DEFAULT_COMPONENT ) . '</code>' ), 'buddy-extras-tabs-profile-default-unavailable' );
								?>
							<?php endif; ?>
						</div>
						<p class="buddy-extras-admin-control">
							<select id="buddy-extras-tabs-profile-default" name="<?php echo esc_attr( $name . '[profile][default]' ); ?>" aria-describedby="buddy-extras-tabs-profile-default-description">
								<option value=""><?php esc_html_e( 'BuddyPress\'s choice', 'buddy-extras' ); ?></option>
								<?php foreach ( $lists['profile'] as $key => $tab ) : ?>
									<?php
									if ( in_array( $key, buddy_extras_tabs_private_profile_keys(), true ) ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $config['profile']['default'], $key ); ?>><?php echo esc_html( $tab['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
					</div>

					<div class="buddy-extras-admin-feature">
						<div>
							<h3><label for="buddy-extras-tabs-toolbar"><?php esc_html_e( 'Toolbar menu in the same order', 'buddy-extras' ); ?></label></h3>
							<p class="buddy-extras-admin-muted" id="buddy-extras-tabs-toolbar-description"><?php esc_html_e( 'The account menu in the Toolbar (under the member\'s name) lists its items in the order of the profile tabs.', 'buddy-extras' ); ?></p>
						</div>
						<label class="buddy-extras-admin-switch" for="buddy-extras-tabs-toolbar">
							<input type="hidden" name="<?php echo esc_attr( $name . '[toolbar]' ); ?>" value="" />
							<input type="checkbox" id="buddy-extras-tabs-toolbar" name="<?php echo esc_attr( $name . '[toolbar]' ); ?>" value="1" aria-describedby="buddy-extras-tabs-toolbar-description" <?php checked( $config['toolbar'] ); ?> />
							<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-on" aria-hidden="true"><?php esc_html_e( 'On', 'buddy-extras' ); ?></span>
							<span class="buddy-extras-admin-switch-text buddy-extras-admin-switch-off" aria-hidden="true"><?php esc_html_e( 'Off', 'buddy-extras' ); ?></span>
						</label>
					</div>
				</section>

				<?php if ( $lists['groups'] ) : ?>
					<section class="buddy-extras-admin-card" id="buddy-extras-tabs-groups-card" aria-labelledby="buddy-extras-tabs-groups-title">
						<h2 id="buddy-extras-tabs-groups-title"><?php esc_html_e( 'Group tabs', 'buddy-extras' ); ?></h2>
						<p class="buddy-extras-admin-muted"><?php esc_html_e( 'The order of the tabs in groups. Tabs other plugins add to groups appear here once a group page with them has been opened while this feature is on.', 'buddy-extras' ); ?></p>
						<?php self::render_tab_list( 'groups', $lists['groups'] ); ?>

						<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked">
							<div>
								<h3><label for="buddy-extras-tabs-groups-default"><?php esc_html_e( 'Default group tab', 'buddy-extras' ); ?></label></h3>
								<p class="buddy-extras-admin-muted" id="buddy-extras-tabs-groups-default-description"><?php esc_html_e( 'The tab a group opens on. A group without that tab (no forum, say), or a visitor who may not see it, gets the group\'s Home.', 'buddy-extras' ); ?></p>
								<?php if ( defined( 'BP_GROUPS_DEFAULT_EXTENSION' ) ) : ?>
									<?php
									/* translators: %s: the value of the constant. */
									self::note_html( sprintf( esc_html__( 'Set to %s by BP_GROUPS_DEFAULT_EXTENSION in wp-config.php, which wins over this choice.', 'buddy-extras' ), '<code>' . esc_html( (string) BP_GROUPS_DEFAULT_EXTENSION ) . '</code>' ) );
									?>
								<?php endif; ?>
							</div>
							<p class="buddy-extras-admin-control">
								<select id="buddy-extras-tabs-groups-default" name="<?php echo esc_attr( $name . '[groups][default]' ); ?>" aria-describedby="buddy-extras-tabs-groups-default-description">
									<option value=""><?php esc_html_e( 'BuddyPress\'s choice (Home)', 'buddy-extras' ); ?></option>
									<?php foreach ( $lists['groups'] as $key => $tab ) : ?>
										<?php
										if ( 'home' === $key || in_array( $key, buddy_extras_tabs_private_group_keys(), true ) ) {
											continue;
										}
										?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $config['groups']['default'], $key ); ?>><?php echo esc_html( $tab['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
						</div>
					</section>
				<?php endif; ?>

				<div class="buddy-extras-admin-savebar">
					<?php submit_button( __( 'Save changes', 'buddy-extras' ), 'primary', 'submit', false ); ?>
					<button type="submit" class="button" name="<?php echo esc_attr( $name . '[reset]' ); ?>" value="1" id="buddy-extras-tabs-reset" aria-describedby="buddy-extras-tabs-reset-description"><?php esc_html_e( 'Reset to BuddyPress\'s order', 'buddy-extras' ); ?></button>
					<p class="buddy-extras-admin-muted" id="buddy-extras-tabs-reset-description"><?php esc_html_e( 'Reset forgets the order of the tabs and sub-tabs; the default tabs and the Toolbar choice stay.', 'buddy-extras' ); ?></p>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Prints a reorderable list of tabs: each with Move up and Move down
	 * buttons and a drag handle (both need JavaScript), and a hidden field
	 * per tab, so the form sends the order shown.
	 *
	 * @param string $scope profile or groups.
	 * @param array  $tabs  Key => label, slug (and subnavs for profile).
	 * @param string $parent_key Parent tab key for sub-tabs, or ''.
	 */
	private static function render_tab_list( $scope, $tabs, $parent_key = '' ) {
		$name  = '' === $parent_key ? self::TABS_OPTION . '[' . $scope . '][order][]' : self::TABS_OPTION . '[profile][subnavs][' . $parent_key . '][]';
		$id    = 'buddy-extras-tabs-' . $scope . ( '' !== $parent_key ? '-' . $parent_key : '' );
		$count = count( $tabs );
		?>
		<ol class="buddy-extras-tabs-list<?php echo '' !== $parent_key ? ' is-sub' : ''; ?>" id="<?php echo esc_attr( $id ); ?>" aria-describedby="buddy-extras-tabs-help">
			<?php
			$i = 0;
			foreach ( $tabs as $key => $tab ) :
				++$i;
				$label_id = $id . '-' . $key . '-label';
				?>
				<li class="buddy-extras-tabs-item" data-key="<?php echo esc_attr( $key ); ?>">
					<div class="buddy-extras-tabs-row">
						<span class="buddy-extras-tabs-handle dashicons dashicons-move" aria-hidden="true"></span>
						<span class="buddy-extras-tabs-label" id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $tab['label'] ); ?></span>
						<code class="buddy-extras-tabs-key"><?php echo esc_html( $tab['slug'] ); ?></code>
						<span class="buddy-extras-tabs-buttons" hidden>
							<button type="button" class="button buddy-extras-tabs-up" <?php disabled( 1 === $i ); ?>>
								<span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span>
								<span class="screen-reader-text">
									<?php
									/* translators: %s: tab name. */
									echo esc_html( sprintf( __( 'Move %s up', 'buddy-extras' ), $tab['label'] ) );
									?>
								</span>
							</button>
							<button type="button" class="button buddy-extras-tabs-down" <?php disabled( $count === $i ); ?>>
								<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
								<span class="screen-reader-text">
									<?php
									/* translators: %s: tab name. */
									echo esc_html( sprintf( __( 'Move %s down', 'buddy-extras' ), $tab['label'] ) );
									?>
								</span>
							</button>
						</span>
						<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $key ); ?>" />
					</div>
					<?php if ( ! empty( $tab['subnavs'] ) && count( $tab['subnavs'] ) > 1 ) : ?>
						<details class="buddy-extras-tabs-subs">
							<summary>
								<?php
								/* translators: 1: tab name, 2: number of sub-tabs. */
								echo esc_html( sprintf( _n( 'Sub-tabs of %1$s (%2$d)', 'Sub-tabs of %1$s (%2$d)', count( $tab['subnavs'] ), 'buddy-extras' ), $tab['label'], count( $tab['subnavs'] ) ) );
								?>
							</summary>
							<?php
							$subs = array();
							foreach ( $tab['subnavs'] as $sub_key => $sub_label ) {
								$subs[ $sub_key ] = array(
									'label' => $sub_label,
									'slug'  => $sub_key,
								);
							}
							self::render_tab_list( $scope, $subs, $key );
							?>
						</details>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	/**
	 * Tools: what waits for approval, and the copies (BuddyBoss 3.x, the
	 * old BuddyBoss plugins).
	 */
	private static function render_tools_tab() {
		$old_plugins = array();
		foreach ( array_keys( Buddy_Extras_Old_Plugins::plugins() ) as $plugin ) {
			if ( Buddy_Extras_Old_Plugins::is_installed( $plugin ) || null !== Buddy_Extras_Old_Plugins::stored( $plugin ) || Buddy_Extras_Old_Plugins::copied_time( $plugin ) ) {
				$old_plugins[] = $plugin;
			}
		}
		?>
		<div class="buddy-extras-admin-stack">
			<?php
			self::page_title( __( 'Tools', 'buddy-extras' ), __( 'Copy what older plugins left behind.', 'buddy-extras' ) );

			self::render_waiting_card();
			self::render_migration_card();

			foreach ( $old_plugins as $plugin ) {
				Buddy_Extras_Old_Plugins::render_card( $plugin, 'tools' );
			}

			if ( ! $old_plugins ) {
				?>
				<section class="buddy-extras-admin-card" id="buddy-extras-old-plugins" aria-labelledby="buddy-extras-admin-old-plugins-title">
					<h2 id="buddy-extras-admin-old-plugins-title"><?php esc_html_e( 'BuddyPress Edit Activity and BuddyPress Reorder Tabs', 'buddy-extras' ); ?></h2>
					<p><?php esc_html_e( 'Neither plugin, nor settings of them, is on this site: there is nothing to copy.', 'buddy-extras' ); ?></p>
				</section>
				<?php
			}
			?>
		</div>
		<?php
	}

	/**
	 * Posts and replies that wait for a moderator while nothing holds new
	 * ones (Posting Rules is off or not there): how many, and a button that
	 * publishes them all. Nothing while none wait.
	 *
	 * @since 4.0.0
	 */
	private static function render_waiting_card() {
		if ( ! function_exists( 'buddy_extras_publish_waiting_offered' ) || ! buddy_extras_publish_waiting_offered() ) {
			return;
		}

		$waiting = buddy_extras_pro_waiting_posts();
		?>
		<section class="buddy-extras-admin-card" id="buddy-extras-waiting" aria-labelledby="buddy-extras-admin-waiting-title">
			<h2 id="buddy-extras-admin-waiting-title"><?php esc_html_e( 'Posts waiting for approval', 'buddy-extras' ); ?></h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of posts and replies. */
						_n( '%s post or reply waits for a moderator, and nothing on this site approves it now. It stays hidden: only its author and administrators see it.', '%s posts and replies wait for a moderator, and nothing on this site approves them now. They stay hidden: only their authors and administrators see them.', $waiting, 'buddy-extras' ),
						number_format_i18n( $waiting )
					)
				);
				?>
			</p>
			<p><?php esc_html_e( 'Publish them all: each appears for the people its author chose, with the present moment as its date, and the members it mentions are told. Posts a moderator refused stay with their authors.', 'buddy-extras' ); ?></p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( BUDDY_EXTRAS_PUBLISH_WAITING_ACTION ); ?>" />
				<?php wp_nonce_field( BUDDY_EXTRAS_PUBLISH_WAITING_ACTION ); ?>
				<?php submit_button( __( 'Publish all', 'buddy-extras' ), 'secondary', 'submit', false, array( 'id' => 'buddy-extras-publish-waiting-button' ) ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * The BuddyBoss 3.x migration: when it last ran, what it
	 * copied, and a button to run it again.
	 */
	private static function render_migration_card() {
		$log     = get_option( Buddy_Extras_Migration::LOG_OPTION, array() );
		$log     = is_array( $log ) ? $log : array();
		$version = (int) get_option( Buddy_Extras_Migration::VERSION_OPTION, 0 );
		$changes = isset( $log['changes'] ) && is_array( $log['changes'] ) ? $log['changes'] : array();
		?>
		<section class="buddy-extras-admin-card" id="buddy-extras-migration" aria-labelledby="buddy-extras-admin-migration-title">
			<h2 id="buddy-extras-admin-migration-title"><?php esc_html_e( 'BuddyBoss 3.x', 'buddy-extras' ); ?></h2>
			<p><?php esc_html_e( 'Copies the Wall settings and data of BuddyBoss 3.x and of the Buddy Classic theme before the split. It runs by itself when the plugin is activated, after a theme switch and after an update that brings a new copy step. Old settings and data are kept. Running it again only copies what is missing. Slides are copied by the Buddy Classic theme.', 'buddy-extras' ); ?></p>
			<dl class="buddy-extras-admin-list">
				<dt><?php esc_html_e( 'Status', 'buddy-extras' ); ?></dt>
				<dd>
					<?php
					if ( $version >= Buddy_Extras_Migration::DB_VERSION ) {
						esc_html_e( 'Up to date', 'buddy-extras' );
					} else {
						esc_html_e( 'Not run yet', 'buddy-extras' );
					}
					?>
				</dd>
				<dt><?php esc_html_e( 'Last run', 'buddy-extras' ); ?></dt>
				<dd>
					<?php
					echo esc_html(
						! empty( $log['time'] )
							? wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), (int) $log['time'] )
							: __( 'Never', 'buddy-extras' )
					);
					?>
				</dd>
			</dl>
			<?php if ( $changes ) : ?>
				<details class="buddy-extras-media-report-details">
					<summary>
						<?php
						/* translators: %d: number of changes. */
						echo esc_html( sprintf( _n( 'What the last run copied (%d change)', 'What the last run copied (%d changes)', count( $changes ), 'buddy-extras' ), count( $changes ) ) );
						?>
					</summary>
					<ul>
						<?php foreach ( $changes as $row ) : ?>
							<li><?php echo esc_html( sprintf( '%s: %s → %s (%s, %d)', (string) ( $row['step'] ?? '' ), (string) ( $row['from'] ?? '' ), (string) ( $row['to'] ?? '' ), (string) ( $row['result'] ?? '' ), (int) ( $row['count'] ?? 0 ) ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
			<?php if ( buddy_extras_buddyboss_theme_active() ) : ?>
				<?php self::note( __( 'It waits while a BuddyBoss 3.x or 4.x theme is active, which still uses the old data. Switch to Buddy Classic first.', 'buddy-extras' ) ); ?>
			<?php else : ?>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::MIGRATE_ACTION ); ?>" />
					<?php wp_nonce_field( self::MIGRATE_ACTION ); ?>
					<?php submit_button( __( 'Run the migration again', 'buddy-extras' ), 'secondary', 'submit', false, array( 'id' => 'buddy-extras-migration-button' ) ); ?>
				</form>
			<?php endif; ?>
			<p class="buddy-extras-admin-muted">
				<?php
				printf(
					/* translators: %s: WP-CLI command. */
					esc_html__( 'Or with WP-CLI, with a full report: %s', 'buddy-extras' ),
					'<code>wp buddy-extras migrate</code>'
				);
				?>
			</p>
		</section>
		<?php
	}

	/**
	 * Runs the migration from the Tools page (admin-post): a few passes of the
	 * likes copy, so a big site doesn't time out; the rest goes on by
	 * itself.
	 */
	public static function run_migration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'buddy-extras' ), 403 );
		}
		check_admin_referer( self::MIGRATE_ACTION );

		$result = 'done';
		if ( ! buddy_extras_buddyboss_theme_active() && ! get_transient( Buddy_Extras_Migration::LOCK ) ) {
			set_transient( Buddy_Extras_Migration::LOCK, 1, 5 * MINUTE_IN_SECONDS );
			$migration = new Buddy_Extras_Migration();
			$migration->set_likes_batches( Buddy_Extras_Likes_Backfill::BATCH, 5 );
			$migration->run();
			delete_transient( Buddy_Extras_Migration::LOCK );
			$result = $migration->is_complete() ? 'done' : 'paused';
		}

		wp_safe_redirect( add_query_arg( 'buddy_extras_migrated', $result, self::url( 'tools' ) ) . '#buddy-extras-migration' );
		exit;
	}
}
