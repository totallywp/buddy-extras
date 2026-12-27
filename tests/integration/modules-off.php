<?php
/**
 * Loaded with `wp --require` to run one test file alone on a site that has
 * feature modules switched on: for this process, and the ones it starts, the
 * site's own settings read as if every feature module (every registered module
 * that is not built in) were off. run.sh stores the same for its run; this
 * file stores nothing.
 *
 *     wp --require=tests/integration/modules-off.php eval-file tests/integration/features/test-following.php
 *
 * What a test stores itself is stored and read as usual. A test puts back what
 * it read at its start, which is the settings with the modules off: that is
 * turned into the site's own settings again before it is stored. So the option
 * holds the site's settings whenever the test has not changed them.
 *
 * @package CommunityKit
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test tool loaded by WP-CLI, not plugin code.
// phpcs:disable WordPress.Files.FileName -- Named for the command line it is used on.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * The site's own settings and the forms with the modules off that were given
 * out for them (more modules may be registered from one read to the next).
 */
final class BX_Modules_Off {

	/**
	 * Environment variable with the checksum of the site's own settings, for
	 * the processes a test starts: what those read first may be what the test
	 * stored for them, which must stay as it is.
	 */
	const ENV = 'BX_MODULES_OFF_SITE';

	/**
	 * Checksum of the site's own settings, '' before the first read.
	 *
	 * @var string
	 */
	private static $site = '';

	/**
	 * The site's own settings, once read.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $settings = null;

	/**
	 * The forms given out, by checksum.
	 *
	 * @var array<string, bool>
	 */
	private static $given = array();

	/**
	 * Checksum of settings.
	 *
	 * @param mixed $value Settings.
	 * @return string
	 */
	private static function sum( $value ) {
		return md5( serialize( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Compared, never stored.
	}

	/**
	 * Reading: the site's own settings with the feature modules off.
	 *
	 * @param mixed $value Stored settings.
	 * @return mixed
	 */
	public static function read( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( '' === self::$site ) {
			self::$site = (string) getenv( self::ENV );
			if ( '' === self::$site ) {
				self::$site = self::sum( $value );
				putenv( self::ENV . '=' . self::$site ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- For the processes this one starts.
			}
		}
		if ( self::sum( $value ) !== self::$site || ! function_exists( 'communitykit_registered_modules' ) ) {
			return $value;
		}
		self::$settings = $value;
		foreach ( array_diff( array_keys( communitykit_registered_modules() ), communitykit_builtin_module_ids() ) as $id ) {
			$value[ $id ] = false;
		}
		self::$given[ self::sum( $value ) ] = true;

		return $value;
	}

	/**
	 * Storing: one of the forms given out becomes the site's own settings.
	 *
	 * @param mixed $value Settings to store.
	 * @return mixed
	 */
	public static function store( $value ) {
		return null !== self::$settings && isset( self::$given[ self::sum( $value ) ] ) ? self::$settings : $value;
	}
}

// sanitize_option_* and not pre_update_option_*: it runs for add_option() too.
WP_CLI::add_wp_hook( 'option_communitykit_settings', array( 'BX_Modules_Off', 'read' ), PHP_INT_MAX );
WP_CLI::add_wp_hook( 'sanitize_option_communitykit_settings', array( 'BX_Modules_Off', 'store' ), PHP_INT_MAX );
