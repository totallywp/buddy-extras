<?php
/**
 * Copies the settings of the two BuddyBoss plugins whose features Extras now
 * has: BuddyPress Edit Activity 1.1.1 (option b_e_a_plugin_options) into
 * the Edit Activity settings, and BuddyPress Reorder Tabs 2.0.1 (option
 * b_r_t_plugin_options) into Profile & Group Tabs (option communitykit_tabs).
 *
 * Run from the settings page (Tools tab, and the module's own tab while the
 * old plugin is active) or `wp communitykit migrate --edit-activity`
 * / `--reorder-tabs`. A copy only reads the old option; it replaces the
 * Extras settings it maps to (it is what the owner asked for), so running
 * it again gives the same result. It doesn't switch the module on or
 * deactivate the old plugin.
 *
 * @package CommunityKit
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The copies, their admin actions and the Tools cards.
 */
final class CommunityKit_Old_Plugins {

	/**
	 * Option of BuddyPress Edit Activity.
	 */
	const EDIT_ACTIVITY_OPTION = 'b_e_a_plugin_options';

	/**
	 * Option of BuddyPress Reorder Tabs.
	 */
	const REORDER_TABS_OPTION = 'b_r_t_plugin_options';

	/**
	 * Option recording when each copy last ran: plugin => time.
	 */
	const COPIED_OPTION = 'communitykit_old_plugins_copied';

	/**
	 * Admin action of the copy buttons.
	 */
	const ACTION = 'communitykit_copy_old_plugin';

	/**
	 * Hooks the copy buttons.
	 */
	public static function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'form' ) );
	}

	/**
	 * The old plugins: id => name, option, main file name and the Extras
	 * module and settings tab.
	 *
	 * @return array<string, array{name: string, option: string, file: string, module: string, tab: string}>
	 */
	public static function plugins() {
		return array(
			'edit-activity' => array(
				'name'   => __( 'BuddyPress Edit Activity', 'communitykit-for-buddypress' ),
				'option' => self::EDIT_ACTIVITY_OPTION,
				'file'   => 'buddypress-edit-activity.php',
				'module' => 'edit_activity',
				'tab'    => 'edit-activity',
			),
			'reorder-tabs'  => array(
				'name'   => __( 'BuddyPress Reorder Tabs', 'communitykit-for-buddypress' ),
				'option' => self::REORDER_TABS_OPTION,
				'file'   => 'bp-reorder-tabs.php',
				'module' => 'tabs',
				'tab'    => 'tabs',
			),
		);
	}

	/**
	 * Whether an old plugin is active.
	 *
	 * @param string $plugin edit-activity or reorder-tabs.
	 * @return bool
	 */
	public static function is_active( $plugin ) {
		return 'edit-activity' === $plugin ? communitykit_edit_activity_plugin_active() : communitykit_reorder_tabs_plugin_active();
	}

	/**
	 * Whether an old plugin is installed (active or not).
	 *
	 * @param string $plugin edit-activity or reorder-tabs.
	 * @return bool
	 */
	public static function is_installed( $plugin ) {
		$plugins = self::plugins();
		if ( ! isset( $plugins[ $plugin ] ) ) {
			return false;
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( wp_basename( $file ) === $plugins[ $plugin ]['file'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The old plugin's stored option (also network-wide for Edit Activity),
	 * or null when it has none.
	 *
	 * @param string $plugin edit-activity or reorder-tabs.
	 * @return mixed|null
	 */
	public static function stored( $plugin ) {
		$plugins = self::plugins();
		$option  = $plugins[ $plugin ]['option'] ?? '';
		if ( '' === $option ) {
			return null;
		}

		$value = get_option( $option, null );
		if ( null === $value && is_multisite() ) {
			$value = get_site_option( $option, null );
		}

		return null === $value ? null : maybe_unserialize( $value );
	}

	/**
	 * When a copy last ran (Unix time), or 0.
	 *
	 * @param string $plugin edit-activity or reorder-tabs.
	 * @return int
	 */
	public static function copied_time( $plugin ) {
		$copied = get_option( self::COPIED_OPTION, array() );

		return is_array( $copied ) && isset( $copied[ $plugin ] ) ? (int) $copied[ $plugin ] : 0;
	}

	/**
	 * Turns a stored value with objects (the old plugins stored decoded JSON
	 * objects) into arrays.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function to_array( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::to_array( $item );
			}
		}

		return $value;
	}

	/*
	 * ---------------------------------------------------------------------
	 * BuddyPress Edit Activity
	 * ---------------------------------------------------------------------
	 */

	/**
	 * The Edit Activity settings of the old plugin's option, or of its
	 * defaults when it has none: members edit their own posts and admins
	 * any (user_access author), updates and replies (editable_types), no
	 * time limit (editable_timeout false), admins always (exclude_admins
	 * yes).
	 *
	 * @param mixed $stored The old option (null for none).
	 * @return array<string, bool|int|string> Extras setting => value.
	 */
	public static function edit_activity_settings( $stored ) {
		$old   = wp_parse_args(
			is_array( self::to_array( $stored ) ) ? self::to_array( $stored ) : array(),
			array(
				'user_access'      => 'author',
				'editable_types'   => array( 'activity_comment', 'activity_update' ),
				'editable_timeout' => false,
				'exclude_admins'   => 'yes',
			)
		);
		$types = is_array( $old['editable_types'] ) ? $old['editable_types'] : array();

		return array(
			'edit_activity_access'           => 'admin' === $old['user_access'] ? 'admin' : 'author',
			'edit_activity_updates'          => in_array( 'activity_update', $types, true ),
			'edit_activity_comments'         => in_array( 'activity_comment', $types, true ),
			'edit_activity_timeout'          => (int) communitykit_sanitize_setting( 'edit_activity_timeout', is_numeric( $old['editable_timeout'] ) ? (int) $old['editable_timeout'] : 0 ),
			'edit_activity_admins_unlimited' => 'yes' === $old['exclude_admins'],
		);
	}

	/**
	 * Copies BuddyPress Edit Activity's settings.
	 *
	 * @param bool $dry_run Only report.
	 * @return array<int, array<string, string|int>> Report rows (step, from, to, result, count).
	 */
	public static function copy_edit_activity( $dry_run = false ) {
		$stored = self::stored( 'edit-activity' );
		$values = self::edit_activity_settings( $stored );

		if ( ! $dry_run ) {
			$settings = get_option( COMMUNITYKIT_SETTINGS_OPTION, array() );
			$settings = is_array( $settings ) ? $settings : array();
			update_option( COMMUNITYKIT_SETTINGS_OPTION, array_merge( $settings, $values ) );
			self::record( 'edit-activity' );
		}

		return array(
			array(
				'step'   => 'edit_activity_settings',
				'from'   => self::EDIT_ACTIVITY_OPTION . ( null === $stored ? ' (none saved: its defaults)' : '' ),
				'to'     => COMMUNITYKIT_SETTINGS_OPTION . '[edit_activity_*]',
				'result' => $dry_run ? 'would copy' : 'copied',
				'count'  => count( $values ),
			),
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * BuddyPress Reorder Tabs
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Slug => tab key for the old plugin's profile tabs (it stored slugs):
	 * `profile` => xprofile, the Photos slugs (the current one, the Photos
	 * 1.0 and Media ones) => photos, and each BuddyPress component's slug
	 * => its id. Other slugs stay (they still match their tab).
	 *
	 * @return array<string, string>
	 */
	public static function profile_slug_map() {
		$map = array( 'profile' => 'xprofile' );

		if ( function_exists( 'buddypress' ) ) {
			$bp = buddypress();
			foreach ( array_merge( array_keys( (array) $bp->active_components ), array_values( (array) $bp->loaded_components ) ) as $id ) {
				if ( is_string( $id ) && isset( $bp->{$id} ) && is_object( $bp->{$id} ) && ! empty( $bp->{$id}->slug ) && is_string( $bp->{$id}->slug ) ) {
					$map[ $bp->{$id}->slug ] = 'members' === $id ? $bp->{$id}->slug : $id;
				}
			}
		}

		return array_merge( $map, array_fill_keys( self::photos_slugs(), 'photos' ) );
	}

	/**
	 * The slugs the Photos tab has had: the current one, `photos`,
	 * `pictures` (Photos 1.0) and BuddyBoss Media's (`component-slug`).
	 *
	 * @return string[]
	 */
	public static function photos_slugs() {
		$slugs = array( 'photos', 'pictures', communitykit_photos_tab_slug() );
		$media = self::to_array( get_option( 'buddyboss_media_plugin_options', array() ) );
		if ( is_array( $media ) && ! empty( $media['component-slug'] ) && is_string( $media['component-slug'] ) ) {
			$slugs[] = sanitize_title( $media['component-slug'] );
		}

		return array_values( array_unique( array_filter( $slugs ) ) );
	}

	/**
	 * Keys of an old config_data list (slug => position, subnavs), by
	 * position (then as stored), mapped to tab keys.
	 *
	 * @param mixed                 $config Old config_data.
	 * @param array<string, string> $map    Slug => key.
	 * @return string[]
	 */
	public static function ordered_keys( $config, $map ) {
		$config = self::to_array( $config );
		if ( ! is_array( $config ) ) {
			return array();
		}

		$list = array();
		$i    = 0;
		foreach ( $config as $slug => $props ) {
			$slug = (string) $slug;
			if ( '' === $slug ) {
				continue;
			}
			$position = is_array( $props ) && isset( $props['position'] ) && is_numeric( $props['position'] ) ? (int) $props['position'] : PHP_INT_MAX;
			$list[]   = array( $position, $i++, $map[ $slug ] ?? $slug );
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $a[0] === $b[0] ? $a[1] - $b[1] : ( $a[0] < $b[0] ? -1 : 1 );
			}
		);

		return communitykit_tabs_clean_keys( wp_list_pluck( $list, 2 ) );
	}

	/**
	 * The Profile & Group Tabs configuration of the old plugin's option (see
	 * communitykit_tabs_get_config()).
	 *
	 * @param mixed $stored The old option (null for none).
	 * @return array
	 */
	public static function reorder_tabs_config( $stored ) {
		$old     = self::to_array( $stored );
		$old     = is_array( $old ) ? $old : array();
		$profile = isset( $old['profile'] ) && is_array( $old['profile'] ) ? $old['profile'] : array();
		$groups  = isset( $old['groups'] ) && is_array( $old['groups'] ) ? $old['groups'] : array();
		$map     = self::profile_slug_map();
		$photos  = array_fill_keys( self::photos_slugs(), 'photos' );

		$subnavs = array();
		if ( isset( $profile['config_data'] ) && is_array( $profile['config_data'] ) ) {
			foreach ( $profile['config_data'] as $slug => $props ) {
				if ( is_array( $props ) && ! empty( $props['subnavs'] ) ) {
					$keys = self::ordered_keys( $props['subnavs'], array() );
					if ( $keys ) {
						$subnavs[ $map[ (string) $slug ] ?? (string) $slug ] = $keys;
					}
				}
			}
		}

		$profile_default = isset( $profile['default'] ) && is_string( $profile['default'] ) ? $profile['default'] : '';
		$groups_default  = isset( $groups['default'] ) && is_string( $groups['default'] ) ? $groups['default'] : '';

		return communitykit_tabs_sanitize_config(
			array(
				'profile' => array(
					'order'   => self::ordered_keys( $profile['config_data'] ?? array(), $map ),
					'subnavs' => $subnavs,
					'default' => '' !== $profile_default ? ( $map[ $profile_default ] ?? $profile_default ) : '',
				),
				'groups'  => array(
					'order'   => self::ordered_keys( $groups['config_data'] ?? array(), $photos ),
					'default' => '' !== $groups_default ? ( $photos[ $groups_default ] ?? $groups_default ) : '',
				),
				// The old plugin reordered the Toolbar unless it was set to "no".
				'toolbar' => ! isset( $profile['rd_adminbar_nav'] ) || 'yes' === $profile['rd_adminbar_nav'],
			)
		);
	}

	/**
	 * Copies BuddyPress Reorder Tabs' settings.
	 *
	 * @param bool $dry_run Only report.
	 * @return array<int, array<string, string|int>> Report rows.
	 */
	public static function copy_reorder_tabs( $dry_run = false ) {
		$stored = self::stored( 'reorder-tabs' );
		if ( ! function_exists( 'communitykit_tabs_sanitize_config' ) ) {
			// The tabs' functions need BuddyPress.
			return array(
				array(
					'step'   => 'reorder_tabs_settings',
					'from'   => self::REORDER_TABS_OPTION,
					'to'     => CommunityKit_Settings::TABS_OPTION,
					'result' => 'needs BuddyPress',
					'count'  => 0,
				),
			);
		}
		if ( null === $stored || ! is_array( self::to_array( $stored ) ) ) {
			return array(
				array(
					'step'   => 'reorder_tabs_settings',
					'from'   => self::REORDER_TABS_OPTION,
					'to'     => CommunityKit_Settings::TABS_OPTION,
					'result' => 'nothing to copy',
					'count'  => 0,
				),
			);
		}

		$config = self::reorder_tabs_config( $stored );
		if ( ! $dry_run ) {
			update_option( CommunityKit_Settings::TABS_OPTION, $config );
			self::record( 'reorder-tabs' );
		}

		return array(
			array(
				'step'   => 'reorder_tabs_settings',
				'from'   => self::REORDER_TABS_OPTION,
				'to'     => CommunityKit_Settings::TABS_OPTION,
				'result' => $dry_run ? 'would copy' : 'copied',
				'count'  => count( $config['profile']['order'] ) + count( $config['groups']['order'] ),
			),
		);
	}

	/**
	 * Runs a copy.
	 *
	 * @param string $plugin  edit-activity or reorder-tabs.
	 * @param bool   $dry_run Only report.
	 * @return array<int, array<string, string|int>> Report rows.
	 */
	public static function copy( $plugin, $dry_run = false ) {
		return 'edit-activity' === $plugin ? self::copy_edit_activity( $dry_run ) : self::copy_reorder_tabs( $dry_run );
	}

	/**
	 * Records when a copy ran.
	 *
	 * @param string $plugin edit-activity or reorder-tabs.
	 */
	private static function record( $plugin ) {
		$copied            = get_option( self::COPIED_OPTION, array() );
		$copied            = is_array( $copied ) ? $copied : array();
		$copied[ $plugin ] = time();
		update_option( self::COPIED_OPTION, $copied, false );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Settings page
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Handles a copy button (admin-post): checks the capability and the
	 * nonce, copies, and returns to the page it came from.
	 */
	public static function form() {
		$plugin = isset( $_POST['plugin'] ) ? sanitize_key( wp_unslash( $_POST['plugin'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! isset( self::plugins()[ $plugin ] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'communitykit-for-buddypress' ), 403 );
		}
		check_admin_referer( self::ACTION . '-' . $plugin );

		self::copy( $plugin );

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'tools';
		wp_safe_redirect( add_query_arg( 'communitykit_copied', $plugin, CommunityKit_Settings::url( $tab ) ) . '#communitykit-copy-' . $plugin );
		exit;
	}

	/**
	 * Prints the card of an old plugin: whether it is active, what its
	 * settings become, the copy button, and the steps to take.
	 *
	 * @param string $plugin edit-activity or reorder-tabs.
	 * @param string $tab    Settings tab the card is on (the button returns there).
	 */
	public static function render_card( $plugin, $tab ) {
		$info   = self::plugins()[ $plugin ];
		$active = self::is_active( $plugin );
		$copied = self::copied_time( $plugin );
		$id     = 'communitykit-copy-' . $plugin;
		if ( $active ) {
			/* translators: %s: plugin name. */
			$title = sprintf( __( '%s is active', 'communitykit-for-buddypress' ), $info['name'] );
		} else {
			/* translators: %s: plugin name. */
			$title = sprintf( __( 'Settings of %s', 'communitykit-for-buddypress' ), $info['name'] );
		}
		$module = communitykit_modules()[ $info['module'] ];
		?>
		<section class="communitykit-admin-card communitykit-admin-old-plugin<?php echo $active ? ' is-warning' : ''; ?>" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="<?php echo esc_attr( $id . '-title' ); ?>">
			<h2 id="<?php echo esc_attr( $id . '-title' ); ?>"><?php echo esc_html( $title ); ?></h2>
			<?php if ( $active ) : ?>
				<p>
					<?php
					/* translators: 1: Extras module name, 2: plugin name. */
					echo esc_html( sprintf( __( '%1$s stays off while %2$s is active, so members don\'t get both. To move to %1$s:', 'communitykit-for-buddypress' ), $module, $info['name'] ) );
					?>
				</p>
				<ol class="communitykit-admin-steps">
					<li><?php esc_html_e( 'Copy its settings with the button below. The copy changes nothing in the plugin\'s own settings.', 'communitykit-for-buddypress' ); ?></li>
					<li>
						<?php
						printf(
							/* translators: 1: plugin name, 2: link to the Plugins screen. */
							esc_html__( 'Deactivate %1$s on the %2$s screen.', 'communitykit-for-buddypress' ),
							esc_html( $info['name'] ),
							'<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'communitykit-for-buddypress' ) . '</a>'
						);
						?>
					</li>
					<li>
						<?php
						printf(
							/* translators: 1: module name, 2: link to the Features page. */
							esc_html__( 'Switch %1$s on under %2$s.', 'communitykit-for-buddypress' ),
							esc_html( $module ),
							'<a href="' . esc_url( CommunityKit_Settings::url( 'general' ) . '#communitykit-' . $info['module'] ) . '">' . esc_html__( 'Features', 'communitykit-for-buddypress' ) . '</a>'
						);
						?>
					</li>
				</ol>
			<?php else : ?>
				<p>
					<?php
					/* translators: 1: plugin name, 2: Extras module name. */
					echo esc_html( sprintf( __( 'Copies the settings of %1$s into %2$s, for a site that used that plugin. The copy replaces the current %2$s settings.', 'communitykit-for-buddypress' ), $info['name'], $module ) );
					?>
				</p>
			<?php endif; ?>

			<?php if ( $copied > 0 ) : ?>
				<?php
				CommunityKit_Settings::note(
					sprintf(
						/* translators: %s: date and time. */
						__( 'Copied on %s.', 'communitykit-for-buddypress' ),
						wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $copied )
					)
				);
				?>
			<?php elseif ( null === self::stored( $plugin ) && 'edit-activity' === $plugin ) : ?>
				<?php CommunityKit_Settings::note( __( 'The plugin has no saved settings, so its defaults are copied: members edit their own posts and replies, admins any, without a time limit.', 'communitykit-for-buddypress' ) ); ?>
			<?php elseif ( null === self::stored( $plugin ) ) : ?>
				<?php CommunityKit_Settings::note( __( 'The plugin has no saved tab order: there is nothing to copy.', 'communitykit-for-buddypress' ) ); ?>
			<?php endif; ?>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="communitykit-admin-copy-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<input type="hidden" name="plugin" value="<?php echo esc_attr( $plugin ); ?>" />
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
				<?php wp_nonce_field( self::ACTION . '-' . $plugin ); ?>
				<?php
				submit_button(
					/* translators: %s: plugin name. */
					sprintf( __( 'Copy the settings of %s', 'communitykit-for-buddypress' ), $info['name'] ),
					$active ? 'primary' : 'secondary',
					'submit',
					false,
					array( 'id' => $id . '-button' )
				);
				?>
			</form>
			<p class="communitykit-admin-muted">
				<?php
				printf(
					/* translators: %s: WP-CLI command. */
					esc_html__( 'Or with WP-CLI: %s', 'communitykit-for-buddypress' ),
					'<code>wp communitykit migrate --' . esc_html( $plugin ) . '</code>'
				);
				?>
			</p>
		</section>
		<?php
	}
}
