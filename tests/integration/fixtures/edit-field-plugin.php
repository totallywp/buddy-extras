<?php
/**
 * Test plugin: a "place" on posts and replies, added to Edit Activity's form
 * the way another plugin would do it, through the hooks and DOM events only.
 *
 * - The form shows a text field with the place and a Find button. Find looks
 *   the place up until it is pressed a second time (so a test decides how
 *   long it takes); Save waits meanwhile.
 * - "nowhere" is refused. A post with a place needs no text.
 * - The place is stored in the activity meta bx_test_place.
 * - Its field's name is given to buddy_extras_edit_activity_field_names.
 *
 * Loaded by tests/integration/core/test-edit-hooks.php, and as a must-use
 * plugin by tests/e2e/specs/core-edit-hooks.spec.js. Never shipped.
 *
 * @package Buddy_Extras
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- A plugin of its own, for tests.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BX_TEST_PLACE = 'bx_test_place';

add_action(
	'buddy_extras_edit_activity_enqueue',
	function () {
		wp_register_script( 'bx_test_place', false, array(), '1', true );
		wp_enqueue_script( 'bx_test_place' );
		wp_add_inline_script(
			'bx_test_place',
			<<<'JS'
window.bxTestPlace = [];
[ 'open', 'save', 'close' ].forEach( function ( name ) {
	document.addEventListener( 'buddy-extras-edit-form:' + name, function ( e ) {
		window.bxTestPlace.push( { name: name, id: e.detail.id, comment: e.detail.comment, saved: e.detail.saved, inPage: document.contains( e.target ) } );
	} );
} );
document.addEventListener( 'buddy-extras-edit-form:open', function ( e ) {
	var part = e.target.querySelector( '.bx-test-place' );
	part.querySelector( 'button' ).addEventListener( 'click', function () {
		if ( part.classList.toggle( 'is-busy' ) ) {
			return;
		}
		part.querySelector( 'input' ).value = 'Oslo';
		part.dispatchEvent( new CustomEvent( 'buddy-extras-edit-form:change', { bubbles: true } ) );
	} );
} );
document.addEventListener( 'buddy-extras-edit-form:save', function ( e ) {
	if ( e.target.querySelector( '.bx-test-place.is-busy' ) ) {
		e.preventDefault();
		e.detail.message = 'Please wait until the place is found.';
	}
} );
JS
		);
	}
);

// The name of its field, which the save reads (since 4.0.0 nothing else is read).
add_filter(
	'buddy_extras_edit_activity_field_names',
	function ( $names ) {
		$names[] = BX_TEST_PLACE;
		return $names;
	}
);

add_filter(
	'buddy_extras_edit_activity_fields',
	function ( $fields, $activity ) {
		return $fields . '<p class="bx-test-place"><label>Place <input type="text" name="bx_test_place" value="' . esc_attr( (string) bp_activity_get_meta( (int) $activity->id, BX_TEST_PLACE ) ) . '" /></label> <button type="button">Find</button></p>';
	},
	20,
	2
);

add_filter(
	'buddy_extras_edit_activity_prepare',
	function ( $prepared, $activity, $edit ) {
		if ( is_wp_error( $prepared ) || ! isset( $edit['fields'][ BX_TEST_PLACE ] ) || ! is_string( $edit['fields'][ BX_TEST_PLACE ] ) ) {
			return $prepared;
		}
		$place = sanitize_text_field( $edit['fields'][ BX_TEST_PLACE ] );
		if ( 'nowhere' === $place ) {
			return new WP_Error( 'bx_test_nowhere', 'That is not a place.', array( 'status' => 422 ) );
		}
		$prepared[ BX_TEST_PLACE ] = $place;

		return $prepared;
	},
	20,
	3
);

add_filter(
	'buddy_extras_edit_activity_holds_content',
	function ( $holds, $activity, $prepared ) {
		return $holds || '' !== ( $prepared[ BX_TEST_PLACE ] ?? (string) bp_activity_get_meta( (int) $activity->id, BX_TEST_PLACE ) );
	},
	20,
	3
);

add_filter(
	'buddy_extras_edit_activity_empty_message',
	function () {
		return 'Write something or add a place.';
	},
	99 // After a plugin that adds photos or files and has its own sentence.
);

add_filter(
	'buddy_extras_edit_activity_store',
	function ( $result, $activity, $prepared ) {
		if ( isset( $prepared[ BX_TEST_PLACE ] ) ) {
			bp_activity_update_meta( (int) $activity->id, BX_TEST_PLACE, $prepared[ BX_TEST_PLACE ] );
		}

		return $result;
	},
	20,
	3
);
