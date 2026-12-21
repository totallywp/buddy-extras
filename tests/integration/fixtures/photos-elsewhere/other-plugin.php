<?php
/**
 * Test plugin that says it runs Photos: it only answers the filters of
 * docs/features/photos-elsewhere.md, and shows no photo itself.
 *
 * Its answers come from the environment (JSON in BX_PHOTOS_ELSEWHERE, for a
 * WP-CLI process of its own, see start.php). Without it, it does nothing.
 *
 * Keys: answer (bool; left out, the filter is not added), active (bool:
 * photos are on), slug, name, url, early (bool: ask who runs Photos while
 * this file loads, which is too early).
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test plugin, not shipped.

defined( 'ABSPATH' ) || exit;

call_user_func(
	function () {
		$answers = getenv( 'BX_PHOTOS_ELSEWHERE' );
		$answers = $answers ? json_decode( $answers, true ) : null;
		if ( ! is_array( $answers ) || ! isset( $answers['answer'] ) ) {
			return;
		}

		if ( ! empty( $answers['early'] ) && function_exists( 'buddy_extras_photos_run_elsewhere' ) ) {
			$wrong = function ( $name ) {
				$GLOBALS['bx_photos_elsewhere_early'][] = $name;
			};
			add_action( 'doing_it_wrong_run', $wrong );
			add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
			$GLOBALS['bx_photos_elsewhere_early']   = array();
			$GLOBALS['bx_photos_elsewhere_early'][] = buddy_extras_photos_run_elsewhere();
			remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
			remove_action( 'doing_it_wrong_run', $wrong );
		}

		// How often it was asked, and when.
		$GLOBALS['bx_photos_elsewhere_asked'] = array();
		add_filter(
			'buddy_extras_photos_run_elsewhere',
			function () use ( $answers ) {
				$GLOBALS['bx_photos_elsewhere_asked'][] = current_action() . ' ' . (int) did_action( 'plugins_loaded' );
				return $answers['answer'];
			}
		);
		if ( ! $answers['answer'] ) {
			return;
		}

		add_filter(
			'buddy_extras_is_module_active',
			function ( $active, $module ) use ( $answers ) {
				return 'photos' === $module ? ! empty( $answers['active'] ) : $active;
			},
			10,
			2
		);
		if ( ! empty( $answers['active'] ) ) {
			add_filter(
				'buddy_extras_photos_component',
				function () {
					return (object) array( 'name' => 'the other plugin' );
				}
			);
		}
		if ( isset( $answers['slug'] ) ) {
			add_filter(
				'buddy_extras_photos_tab_slug',
				function () use ( $answers ) {
					return $answers['slug'];
				}
			);
			if ( ! empty( $answers['active'] ) ) {
				add_action(
					'bp_setup_nav',
					function () use ( $answers ) {
						bp_core_new_nav_item(
							array(
								'name'            => 'Photos elsewhere',
								'slug'            => $answers['slug'],
								'position'        => 95,
								'screen_function' => '__return_false',
							)
						);
					},
					100
				);
			}
		}
		if ( isset( $answers['name'] ) || isset( $answers['url'] ) ) {
			add_filter(
				'buddy_extras_photos_elsewhere_settings',
				function () use ( $answers ) {
					return array(
						'plugin' => $answers['name'] ?? '',
						'url'    => $answers['url'] ?? '',
					);
				}
			);
		}
	}
);
