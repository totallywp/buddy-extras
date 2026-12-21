/**
 * Settings > Buddy Extras: the menu's button on narrow screens, the menu that
 * stays in view, the number of switches that are not saved yet, and the row
 * of a feature whose page was asked for while it is off.
 *
 * Without this script the menu is open and the forms work the same.
 *
 * @package Buddy_Extras
 */
( function () {
	'use strict';

	var nav = document.querySelector( '.buddy-extras-admin-nav' );
	if ( ! nav ) {
		return;
	}

	var button = nav.querySelector( '.buddy-extras-admin-menu-button' );
	var menu = nav.querySelector( '.buddy-extras-admin-menu' );

	function setOpen( open ) {
		button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		menu.classList.toggle( 'is-open', open );
	}

	function isOpen() {
		return 'true' === button.getAttribute( 'aria-expanded' );
	}

	button.addEventListener( 'click', function () {
		setOpen( ! isOpen() );
	} );

	nav.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && isOpen() ) {
			setOpen( false );
			button.focus();
		}
	} );

	menu.addEventListener( 'click', function ( event ) {
		if ( event.target.closest( 'a' ) && ! event.metaKey && ! event.ctrlKey && ! event.shiftKey ) {
			setOpen( false );
		}
	} );

	// The menu stays in view only when all of it fits under the Toolbar.
	function fit() {
		nav.classList.toggle( 'is-fitting', menu.offsetHeight > 0 && menu.offsetHeight + 56 <= window.innerHeight );
	}

	fit();
	window.addEventListener( 'resize', fit );

	// Features: how many switches are not saved yet.
	var form = document.querySelector( '.buddy-extras-admin-switchboard' );
	if ( ! form ) {
		return;
	}

	var status = form.querySelector( '.buddy-extras-admin-unsaved' );
	var lines = JSON.parse( status.getAttribute( 'data-lines' ) );

	function count() {
		var changed = 0;
		form.querySelectorAll( '.buddy-extras-admin-switch input[type="checkbox"]' ).forEach( function ( input ) {
			changed += input.checked !== input.defaultChecked ? 1 : 0;
		} );
		var line = changed ? lines[ changed - 1 ] : '';
		if ( status.textContent !== line ) {
			status.textContent = line;
		}
	}

	form.addEventListener( 'change', count );
	// Also when the browser brings back what was ticked before.
	window.addEventListener( 'pageshow', count );

	// The address of a feature that is off: to its switch.
	var asked = form.querySelector( '.buddy-extras-admin-feature.is-asked' );
	if ( asked && ! window.location.hash ) {
		asked.scrollIntoView( { block: 'center' } );
		asked.querySelector( 'input[type="checkbox"]' ).focus( { preventScroll: true } );
	}
}() );
