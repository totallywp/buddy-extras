<?php
/**
 * The end-to-end tests' bridge: runs the PHP snippets and the few WP-CLI
 * commands of tests/e2e/lib/wp.js inside a normal HTTP request, so a call
 * costs one request instead of one WP-CLI start (about 1 s on WordPress
 * Studio). Test tooling only, never shipped: tests/ is in .distignore, and
 * .github/scripts/build.sh fails on a zip that contains this file.
 *
 * Global setup (tests/e2e/lib/bridge.js) copies it to
 * wp-content/mu-plugins/bc-e2e-bridge.php with the SHA-256 of a random
 * per-run token and an expiry time written in; global teardown removes it,
 * and the next setup removes a copy that a killed run left behind. It
 * answers only when all of these hold, and does nothing otherwise:
 *
 * - wp_get_environment_type() is `local`;
 * - the request is a POST from 127.0.0.1 or ::1;
 * - its X-BC-E2E-Bridge header hashes to the token written in, and the
 *   expiry has not passed (the copy in the repo has no token, so it never
 *   answers).
 *
 * A request runs like `wp eval-file -`: once WordPress has loaded (last on
 * `wp_loaded`), logged out, before any query or template. The answer is
 * JSON with `exit`, `stdout` and `stderr`, as WP-CLI would give them: an
 * uncaught exception or a fatal error is exit 255 with "PHP Fatal error:
 * ..." in stderr. Commands it does not know (see $command) are answered
 * `unsupported`, and lib/wp.js runs them with WP-CLI instead.
 *
 * The file is the same in Buddy Classic and Buddy Extras (but for
 * the package tag); keep the two copies in step.
 *
 * Bridge token SHA-256: none (written in when installed)
 * Bridge expires: 0
 *
 * @package Buddy_Extras
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Test bridge: compares the raw header and runs the raw body, from the test runner only (see above).
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Test bridge: answers JSON to the test runner, never to a browser.

( static function () {
	// The two header lines above, as lib/bridge.js wrote them in.
	$config = get_file_data(
		__FILE__,
		array(
			'hash'    => 'Bridge token SHA-256',
			'expires' => 'Bridge expires',
		)
	);
	$hash   = $config['hash'];
	if ( 64 !== strlen( $hash ) || ! ctype_xdigit( $hash ) || time() > (int) $config['expires'] ) {
		return;
	}
	if ( ! function_exists( 'wp_get_environment_type' ) || 'local' !== wp_get_environment_type() ) {
		return;
	}
	if ( ! isset( $_SERVER['HTTP_X_BC_E2E_BRIDGE'], $_SERVER['REQUEST_METHOD'], $_SERVER['REMOTE_ADDR'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return;
	}
	if ( ! in_array( $_SERVER['REMOTE_ADDR'], array( '127.0.0.1', '::1', '::ffff:127.0.0.1' ), true ) ) {
		return;
	}
	if ( ! hash_equals( $hash, hash( 'sha256', (string) $_SERVER['HTTP_X_BC_E2E_BRIDGE'] ) ) ) {
		return;
	}
	$request = json_decode( (string) file_get_contents( 'php://input' ), true );
	if ( ! is_array( $request ) ) {
		return;
	}

	// WordPress's fatal error handler would print its error page and stop
	// the other shutdown functions; the bridge reports the error itself.
	if ( ! defined( 'WP_SANDBOX_SCRAPING' ) ) {
		define( 'WP_SANDBOX_SCRAPING', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core's constant.
	}
	// No cron spawn from these requests, and the output buffers stay for the
	// bridge's shutdown function to read (WordPress flushes them first).
	remove_action( 'wp_loaded', '_wp_cron', 20 );
	remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );

	/*
	 * The WP-CLI commands the tests use, done as WP-CLI does them (with the
	 * activation and switch hooks). Returns array( exit code, stderr ) and
	 * prints stdout, or null for a command it does not know.
	 */
	$command = static function ( array $args ) {
		$find_plugin = static function ( $slug ) {
			foreach ( array_keys( get_plugins() ) as $file ) {
				$name = false === strpos( $file, '/' ) ? basename( $file, '.php' ) : dirname( $file );
				if ( in_array( $slug, array( $file, $name ), true ) ) {
					return $file;
				}
			}
			return '';
		};

		$verb = implode( ' ', array_slice( $args, 0, 2 ) );
		$rest = array_slice( $args, 2 );

		foreach ( $rest as $arg ) {
			if ( 0 === strpos( $arg, '-' ) ) {
				return null;
			}
		}
		/*
		 * Activating goes to WP-CLI: this is a front-end request, where another
		 * plugin or the theme may have declared old names of the plugin being
		 * activated, for templates ("Cannot redeclare"). A site activates plugins
		 * in wp-admin or with WP-CLI, where nobody declares them.
		 */
		if ( 'plugin activate' === $verb ) {
			return null;
		}
		if ( 'plugin deactivate' === $verb ) {
			if ( ! $rest ) {
				return null;
			}
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$stderr = '';
			$done   = 0;
			foreach ( $rest as $slug ) {
				$file = $find_plugin( $slug );
				if ( '' === $file ) {
					$stderr .= "Warning: The '{$slug}' plugin could not be found.\n";
					continue;
				}
				++$done;
				if ( ! is_plugin_active( $file ) ) {
					$stderr .= "Warning: Plugin '{$slug}' isn't active.\n";
					continue;
				}
				deactivate_plugins( $file );
				echo "Plugin '{$slug}' deactivated.\n";
			}
			if ( count( $rest ) === $done ) {
				echo "Success: Deactivated {$done} of " . count( $rest ) . " plugins.\n";
				return array( 0, $stderr );
			}
			return array( 1, $stderr . "Error: Only deactivated {$done} of " . count( $rest ) . " plugins.\n" );
		}
		if ( 'theme activate' === $verb && 1 === count( $rest ) ) {
			$theme = wp_get_theme( $rest[0] );
			if ( ! $theme->exists() || $theme->errors() ) {
				return array( 1, "Error: The '{$rest[0]}' theme could not be found.\n" );
			}
			if ( get_stylesheet() === $theme->get_stylesheet() ) {
				echo "Success: The '{$theme->get( 'Name' )}' theme is already active.\n";
				return array( 0, '' );
			}
			switch_theme( $theme->get_stylesheet() );
			echo "Success: Switched to '{$theme->get( 'Name' )}' theme.\n";
			return array( 0, '' );
		}
		if ( 'option get' === $verb && 1 === count( $rest ) ) {
			$value = get_option( $rest[0] );
			if ( false === $value ) {
				return array( 1, "Error: Could not get '{$rest[0]}' option. Does it exist?\n" );
			}
			if ( ! is_scalar( $value ) ) {
				return null;
			}
			echo $value . "\n";
			return array( 0, '' );
		}
		return null;
	};

	add_action(
		'wp_loaded',
		static function () use ( $request, $command ) {
			$done = false;
			$send = static function ( array $answer ) use ( &$done ) {
				$done = true;
				while ( ob_get_level() ) {
					ob_end_clean();
				}
				if ( ! headers_sent() ) {
					status_header( 200 );
					header( 'Content-Type: application/json; charset=utf-8' );
					header( 'Cache-Control: no-store' );
				}
				// After a marker: whatever PHP flushed before it is output too.
				echo "\n@@BC_E2E_BRIDGE@@" . wp_json_encode( array( 'bridge' => 1 ) + $answer, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );
				exit;
			};
			// A fatal error, or `exit` in the code: answer with what it printed.
			register_shutdown_function(
				static function () use ( &$done, $send ) {
					if ( $done ) {
						return;
					}
					$stdout = '';
					while ( ob_get_level() ) {
						$stdout = (string) ob_get_clean() . $stdout;
					}
					$error = error_get_last();
					$fatal = $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true );
					$send(
						array(
							'exit'   => $fatal ? 255 : 0,
							'stdout' => $stdout,
							'stderr' => $fatal ? sprintf( 'PHP Fatal error:  %s in %s on line %d', $error['message'], $error['file'], $error['line'] ) : '',
						)
					);
				}
			);
			// What WordPress printed while loading is not the code's output.
			while ( ob_get_level() ) {
				ob_end_clean();
			}
			ob_start();
			$exit   = 0;
			$stderr = '';
			try {
				if ( isset( $request['php'] ) && is_string( $request['php'] ) ) {
					// In a scope of its own, like `wp eval-file -`.
					( static function ( $code ) {
						eval( '?>' . $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Test bridge: runs the test's code, as `wp eval-file -` does.
					} )( $request['php'] );
				} else {
					$result = isset( $request['wp'] ) && is_array( $request['wp'] ) ? $command( array_map( 'strval', $request['wp'] ) ) : null;
					if ( null === $result ) {
						$send( array( 'unsupported' => true ) );
					}
					list( $exit, $stderr ) = $result;
				}
			} catch ( Throwable $e ) {
				$exit   = 255;
				$stderr = sprintf( "PHP Fatal error:  Uncaught %s: %s in %s:%d\nStack trace:\n%s", get_class( $e ), $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString() );
			}
			$send(
				array(
					'exit'   => $exit,
					'stdout' => (string) ob_get_clean(),
					'stderr' => $stderr,
				)
			);
		},
		PHP_INT_MAX
	);
} )();
