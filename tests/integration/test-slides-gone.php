<?php
/**
 * Integration test for this plugin without Slides (since 2.0.0 the slideshow
 * is part of the Buddy Classic theme):
 *
 * 1. In no kind of request does this plugin declare, hook or register
 *    anything of Slides but what includes/slides-moved.php has; with the
 *    theme, and without any theme's code.
 * 2. The stored switch stays as it is, whatever page of the settings is
 *    saved, and no module can take its name.
 * 3. The old shortcodes print nothing where nobody else registered them.
 * 4. The notice in wp-admin: what it says, where, to whom, and when it is
 *    gone.
 *
 * That uninstall.php keeps the slides is in test-uninstall.php, that the
 * migration leaves them alone in test-migration.php.
 *
 * Run through tests/integration/run.sh (wp eval-file). What a request loads is
 * decided while it starts, so the file runs itself again: once per kind of
 * request, and for parts 2 to 4 in a process that skips the theme, which would
 * run Slides. The site's own slides are never touched: the notice is asked
 * about posts of another type, which the test makes and deletes.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test script run by wp eval-file, not plugin code.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- How the processes get their case.

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

/**
 * Names of this plugin that are about Slides, one per line of the result.
 *
 * @return string[]
 */
function sg_lines() {
	global $wp_filter;
	$dir   = realpath( BUDDY_EXTRAS_DIR ) . '/';
	$ours  = function ( $reflection ) use ( $dir ) {
		$file = (string) realpath( (string) $reflection->getFileName() );
		return 0 === strpos( $file, $dir ) && 0 !== strpos( $file, $dir . 'tests/' );
	};
	$lines = array();
	foreach ( get_defined_functions()['user'] as $name ) {
		if ( false !== stripos( $name, 'slide' ) && $ours( new ReflectionFunction( $name ) ) ) {
			$lines[] = 'function ' . $name;
		}
	}
	foreach ( get_declared_classes() as $name ) {
		if ( $ours( new ReflectionClass( $name ) ) ) {
			foreach ( array_merge( array( $name ), wp_list_pluck( ( new ReflectionClass( $name ) )->getMethods(), 'name' ), array_keys( ( new ReflectionClass( $name ) )->getConstants() ) ) as $part ) {
				if ( false !== stripos( $part, 'slide' ) ) {
					$lines[] = 'class ' . $name . ' ' . $part;
				}
			}
		}
	}
	foreach ( $wp_filter as $hook => $filter ) {
		foreach ( $filter->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$name = is_string( $callback['function'] ) ? $callback['function'] : '';
				if ( false !== stripos( $name, 'slide' ) && 0 === strpos( $name, 'buddy_extras_' ) ) {
					$lines[] = 'hook ' . $hook . ' ' . $name . ( PHP_INT_MAX === $priority ? ' last' : '' );
				}
			}
		}
	}
	foreach ( array( wp_scripts(), wp_styles() ) as $assets ) {
		foreach ( $assets->registered as $handle => $asset ) {
			if ( is_string( $asset->src ) && false !== strpos( $asset->src, BUDDY_EXTRAS_URL ) && false !== stripos( $handle . $asset->src, 'slide' ) ) {
				$lines[] = 'asset ' . $handle;
			}
		}
	}
	sort( $lines );

	return $lines;
}

/*
 * One kind of request: its facts, for the process that asked.
 */
$sg_kind = (string) getenv( 'BX_SLIDES_GONE' );
if ( '' !== $sg_kind && 'checks' !== $sg_kind ) {
	if ( 'admin' === $sg_kind ) {
		do_action( 'admin_enqueue_scripts', 'settings_page_buddy-extras' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
	} elseif ( 'frontend' === $sg_kind ) {
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's.
	}
	echo "\n@@FACTS@@" . wp_json_encode( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
		array(
			'owner'      => function_exists( 'buddy_classic_slides_owner' ) ? buddy_classic_slides_owner() : '',
			'lines'      => sg_lines(),
			'module'     => array( null !== buddy_extras_get_module( 'slides' ), buddy_extras_is_module_active( 'slides' ), isset( Buddy_Extras_Settings::tabs()['slides'] ), in_array( 'slides', Buddy_Extras_Settings::tab_keys( 'general' ), true ), array_key_exists( 'slides', buddy_extras_default_settings() ) ),
			'registered' => array( post_type_exists( 'buddy_classic_slides' ), isset( wp_get_registered_image_subsizes()['buddy_classic_slides'] ) ),
			'init'       => function_exists( 'buddy_extras_slides_init' ) || function_exists( 'bc_extras_slides_init' ),
			'names'      => function_exists( 'buddy_extras_slides' ) || function_exists( 'bc_extras_slides' ) || defined( 'BUDDY_EXTRAS_SLIDES_POST_TYPE' ) || defined( 'BUDDY_EXTRAS_SLIDES_IMAGE_SIZE' ),
			'version'    => defined( 'BUDDY_EXTRAS_VERSION' ),
			'shortcodes' => array( $GLOBALS['shortcode_tags']['buddy_extras_slides'] ?? null, $GLOBALS['shortcode_tags']['bc_extras_slides'] ?? null ),
		)
	) . "\n";
	exit( 0 );
}

global $sg_failures, $sg_passes, $sg_created, $sg_restored;
$sg_failures = 0;
$sg_passes   = 0;
$sg_restored = false;
$sg_created  = array(
	'users' => array(),
	'posts' => array(),
);

/**
 * Asserts equality.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What is being checked.
 */
function sg_equals( $expected, $actual, $message ) {
	global $sg_failures, $sg_passes;
	if ( $expected === $actual ) {
		++$sg_passes;
	} else {
		++$sg_failures;
		WP_CLI::warning( 'FAIL: ' . $message . ' (expected ' . wp_json_encode( $expected ) . ', got ' . wp_json_encode( $actual ) . ')' );
	}
}

/**
 * Runs this file again in a process of its own.
 *
 * @param string $kind    cli, frontend, admin or checks.
 * @param bool   $theme   Whether the theme's code is loaded.
 * @return object stdout, stderr and return_code.
 */
function sg_process( $kind, $theme ) {
	putenv( 'BX_SLIDES_GONE=' . $kind );
	$child = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( __FILE__ ) . ( $theme ? '' : ' --skip-themes' ) . ( 'checks' === $kind ? '' : ' --context=' . $kind . ' --require=' . escapeshellarg( __DIR__ . '/fixtures/admin-context.php' ) ),
		array(
			'launch'     => true,
			'exit_error' => false,
			'return'     => 'all',
		)
	);
	putenv( 'BX_SLIDES_GONE' );

	return $child;
}

if ( '' === $sg_kind ) {
	WP_CLI::log( '1. Nothing of Slides in any kind of request' );
	$sg_allowed = array(
		'function buddy_extras_slides_moved_concerns_site',
		'function buddy_extras_slides_moved_dismiss',
		'function buddy_extras_slides_moved_notice',
		'function buddy_extras_slides_moved_shortcodes',
		'class Buddy_Extras_Settings render_slides_moved_row',
		'hook admin_notices buddy_extras_slides_moved_notice',
		'hook admin_post_buddy_extras_slides_moved_dismissed buddy_extras_slides_moved_dismiss',
		'hook init buddy_extras_slides_moved_shortcodes last',
	);
	sort( $sg_allowed );
	foreach ( array( false, true ) as $sg_theme ) {
		foreach ( array( 'cli', 'frontend', 'admin' ) as $sg_request ) {
			$sg_child = sg_process( $sg_request, $sg_theme );
			$sg_facts = json_decode( trim( explode( '@@FACTS@@', $sg_child->stdout )[1] ?? '' ), true );
			$sg_about = $sg_request . ( $sg_theme ? ', with the theme: ' : ', without a theme: ' );
			if ( ! is_array( $sg_facts ) ) {
				WP_CLI::error( $sg_about . 'the process failed: ' . substr( $sg_child->stdout . $sg_child->stderr, -2000 ) );
			}
			sg_equals( $sg_allowed, $sg_facts['lines'], $sg_about . 'only what says where Slides are' );
			sg_equals( array( false, false, false, false, false ), $sg_facts['module'], $sg_about . 'no module, page, switch or default' );
			sg_equals( array( false, true ), array( $sg_facts['init'], $sg_facts['version'] ), $sg_about . 'the two set-up functions the theme looks for are gone, the version is there' );
			if ( ! $sg_theme ) {
				sg_equals( array( false, false ), $sg_facts['registered'], $sg_about . 'no post type and no image size' );
				sg_equals( false, $sg_facts['names'], $sg_about . 'none of the names the theme declares for child themes' );
				sg_equals( array( '__return_empty_string', null ), $sg_facts['shortcodes'], $sg_about . 'the shortcode is empty, the one of the former name is not registered (4.0.0)' );
			} elseif ( '' === $sg_facts['owner'] ) {
				WP_CLI::log( '   (the active theme has no Slides: not checked with it)' );
			} else {
				sg_equals( 'theme', $sg_facts['owner'], $sg_about . 'the theme runs Slides' );
				sg_equals( $sg_facts['registered'][0] ? 'buddy_classic_slides_shortcode' : '__return_empty_string', $sg_facts['shortcodes'][0], $sg_about . 'the shortcode is the theme\'s while its slideshow is on' );
				sg_equals( true, in_array( $sg_facts['shortcodes'][1], array( null, $sg_facts['shortcodes'][0] ), true ), $sg_about . 'the one of the former name is the theme\'s or not registered (4.0.0)' );
			}
		}
	}

	$sg_child = sg_process( 'checks', false );
	echo $sg_child->stdout, "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
	if ( $sg_child->stderr ) {
		fwrite( STDERR, $sg_child->stderr ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	}
	// @phpstan-ignore booleanOr.leftAlwaysFalse ($sg_failures is raised by sg_equals() through a global.)
	if ( $sg_failures || 0 !== (int) $sg_child->return_code ) {
		WP_CLI::error( sprintf( 'Slides gone, requests: %d passed, %d failed.', $sg_passes, $sg_failures ) );
	}
	WP_CLI::success( sprintf( 'Slides gone, requests: %d passed.', $sg_passes ) );
	return;
}

/**
 * Deletes what the test created.
 */
function sg_restore() {
	global $sg_created, $sg_restored;
	if ( $sg_restored ) {
		return;
	}
	$sg_restored = true;
	foreach ( $sg_created['posts'] as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $sg_created['users'] as $id ) {
		wp_delete_user( $id );
	}
}
require_once ABSPATH . 'wp-admin/includes/admin.php';
register_shutdown_function( 'sg_restore' );

/**
 * The notice on a screen, for the current user.
 *
 * @param string $screen Screen id.
 * @return string HTML.
 */
function sg_notice( $screen = 'dashboard' ) {
	set_current_screen( $screen );
	ob_start();
	buddy_extras_slides_moved_notice();
	return (string) ob_get_clean();
}

/**
 * Opens the Dismiss link: where it went, or the refusal.
 *
 * @param string $nonce Nonce.
 * @return string
 */
function sg_dismiss( $nonce ) {
	$_REQUEST['_wpnonce'] = $nonce;
	$stop                 = function ( $to ) {
		throw new Exception( 'to ' . $to ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Only compared.
	};
	$die                  = function () {
		return function () {
			throw new Exception( 'refused' );
		};
	};
	// Before WP-CLI's own, which answers with nothing.
	// @phpstan-ignore return.missing (it stops the handler by throwing, before that exits.)
	add_filter( 'wp_redirect', $stop, 1 );
	add_filter( 'wp_die_handler', $die );
	$answer = '';
	try {
		buddy_extras_slides_moved_dismiss();
	} catch ( Exception $e ) {
		$answer = $e->getMessage();
	}
	remove_filter( 'wp_redirect', $stop, 1 );
	remove_filter( 'wp_die_handler', $die );
	unset( $_REQUEST['_wpnonce'] );

	return $answer;
}

/**
 * Creates a user.
 *
 * @param string $role Role.
 * @return int
 */
function sg_user( $role ) {
	global $sg_created;
	$login = 'bcx-slides-' . $role;
	$old   = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
	$id                    = (int) wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '@example.invalid',
			'role'       => $role,
		)
	);
	$sg_created['users'][] = $id;

	return $id;
}

try {
	WP_CLI::log( '2. The stored switch' );
	$sg_stored  = array();
	$sg_pretend = function () use ( &$sg_stored ) {
		return $sg_stored;
	};
	add_filter( 'pre_option_bc_extras_settings', $sg_pretend );
	// As this plugin stored it, and as an older version or a hand may have.
	foreach ( array( true, false, '1', '0', 'odd', null ) as $sg_value ) {
		foreach ( array_merge( array_keys( Buddy_Extras_Settings::tabs() ), array( 'slides', 'no-such-page', null ) ) as $sg_tab ) {
			foreach ( array( array(), array( 'slides' => '7' ) ) as $sg_form ) {
				$sg_stored = array_merge( buddy_extras_default_settings(), array( 'slides' => $sg_value ) );
				$sg_saved  = Buddy_Extras_Settings::sanitize( null === $sg_tab ? $sg_form : array( Buddy_Extras_Settings::TAB_FIELD => $sg_tab ) + $sg_form );
				$sg_about  = wp_json_encode( $sg_value ) . ', a save of ' . ( null === $sg_tab ? 'everything' : "the page {$sg_tab}" ) . ( $sg_form ? ' that sends it too' : '' );
				sg_equals( array( true, $sg_value ), array( array_key_exists( 'slides', $sg_saved ), $sg_saved['slides'] ?? null ), $sg_about );
			}
		}
	}
	$sg_stored = buddy_extras_default_settings();
	sg_equals( false, array_key_exists( 'slides', Buddy_Extras_Settings::sanitize( array( Buddy_Extras_Settings::TAB_FIELD => 'general' ) ) ), 'a site that never stored it gets none' );
	remove_filter( 'pre_option_bc_extras_settings', $sg_pretend );

	add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
	sg_equals( false, buddy_extras_register_module( 'slides', array() ), 'no module can be called slides' );
	sg_equals( false, buddy_extras_register_module( 'sg_test', array( 'settings' => array( 'slides' => true ) ) ), 'no setting either' );
	remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );

	WP_CLI::log( '3. The shortcodes' );
	sg_equals( 'before  after', do_shortcode( 'before [buddy_extras_slides] after' ), 'nobody has Slides: nothing is printed' );
	sg_equals( false, isset( $GLOBALS['shortcode_tags']['bc_extras_slides'] ) && '__return_empty_string' === $GLOBALS['shortcode_tags']['bc_extras_slides'], 'the shortcode of the former name is not registered here (4.0.0)' );
	remove_shortcode( 'buddy_extras_slides' );
	add_shortcode(
		'buddy_extras_slides',
		function () {
			return 'the slideshow';
		}
	);
	buddy_extras_slides_moved_shortcodes();
	sg_equals( 'the slideshow', do_shortcode( '[buddy_extras_slides]' ), 'a shortcode somebody registered is left alone' );

	WP_CLI::log( '4. The notice' );
	// The query asks for posts of another type: what the site has is not seen.
	add_filter(
		'query',
		function ( $query ) {
			return 0 === strpos( $query, 'SELECT 1 FROM' ) ? str_replace( "'buddy_classic_slides'", "'bcx_test_slides'", $query ) : $query;
		}
	);
	$sg_admin  = sg_user( 'administrator' );
	$sg_editor = sg_user( 'editor' );
	wp_set_current_user( $sg_admin );
	sg_equals( '', sg_notice(), 'no slides: no notice' );

	$sg_slide              = (int) wp_insert_post(
		array(
			'post_type'   => 'bcx_test_slides',
			'post_status' => 'trash',
			'post_title'  => 'Slides test',
		)
	);
	$sg_created['posts'][] = $sg_slide;
	foreach ( array(
		'trash'      => 0,
		'auto-draft' => 0,
		'draft'      => 1,
		'private'    => 1,
		'future'     => 1,
		'publish'    => 1,
	) as $sg_status => $sg_count ) {
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => $sg_status ), array( 'ID' => $sg_slide ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only the status.
		sg_equals( $sg_count, substr_count( sg_notice(), 'buddy-extras-slides-moved' ), 'one slide, ' . $sg_status );
	}

	$sg_html = sg_notice();
	sg_equals( true, false !== strpos( $sg_html, 'Slides are no longer part of Buddy Extras. Your slides are kept. The Buddy Classic theme, version 1.4.0 or newer, shows them.' ), 'what it says' );
	foreach ( array(
		'plugins'                    => 1,
		'settings_page_buddy-extras' => 1,
		'edit-post'                  => 0,
		'options-general'            => 0,
		'themes'                     => 0,
	) as $sg_screen => $sg_count ) {
		sg_equals( $sg_count, substr_count( sg_notice( $sg_screen ), 'buddy-extras-slides-moved' ), 'on the screen ' . $sg_screen );
	}
	wp_set_current_user( $sg_editor );
	sg_equals( '', sg_notice(), 'not for an editor' );
	sg_equals( 'refused', sg_dismiss( wp_create_nonce( BUDDY_EXTRAS_SLIDES_MOVED_DISMISS ) ), 'who cannot dismiss it either' );

	wp_set_current_user( $sg_admin );
	register_post_type( 'buddy_classic_slides' );
	sg_equals( '', sg_notice(), 'not while somebody runs Slides' );
	unregister_post_type( 'buddy_classic_slides' );
	$sg_fake = trailingslashit( get_temp_dir() ) . 'bcx-fake-buddyboss-' . wp_generate_password( 6, false );
	wp_mkdir_p( $sg_fake . '/buddyboss-inc' );
	$sg_dir = function () use ( $sg_fake ) {
		return $sg_fake;
	};
	add_filter( 'template_directory', $sg_dir );
	sg_equals( '', sg_notice(), 'not with a BuddyBoss 3.x theme' );
	remove_filter( 'template_directory', $sg_dir );
	rmdir( $sg_fake . '/buddyboss-inc' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The empty folder made above.
	rmdir( $sg_fake ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The empty folder made above.

	sg_equals( 'refused', sg_dismiss( 'wrong' ), 'dismissing needs the nonce' );
	sg_equals( 1, substr_count( sg_notice(), 'buddy-extras-slides-moved' ), 'and the notice is still there' );
	preg_match( '/_wpnonce=([a-z0-9]+)/', sg_notice(), $sg_nonce );
	$_SERVER['HTTP_REFERER'] = admin_url( 'plugins.php' );
	sg_equals( 'to ' . admin_url( 'plugins.php' ), sg_dismiss( $sg_nonce[1] ?? '' ), 'the link of the notice dismisses it and goes back' );
	sg_equals( '', sg_notice(), 'then it is gone' );
	$sg_other = sg_user( 'administrator' );
	wp_set_current_user( $sg_other );
	sg_equals( 1, substr_count( sg_notice(), 'buddy-extras-slides-moved' ), 'for that user only' );

	// Last: it cannot be taken back.
	eval( 'function buddy_classic_slides_owner() { return "theme"; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- A theme with Slides, whose slideshow is switched off.
	sg_equals( '', sg_notice(), 'not while the theme has Slides, also when its slideshow is off' );
} catch ( Throwable $e ) {
	sg_equals( '', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine(), 'no exception' );
}

sg_restore();

// @phpstan-ignore if.alwaysFalse ($sg_failures is raised by sg_equals() through a global.)
if ( $sg_failures ) {
	WP_CLI::error( sprintf( 'Slides gone: %d passed, %d failed.', $sg_passes, $sg_failures ) );
}
WP_CLI::success( sprintf( 'Slides gone: %d passed.', $sg_passes ) );
