/**
 * Settings > Buddy Extras > Profile & Group Tabs: reorders the tabs.
 *
 * Each tab has Move up and Move down buttons (keyboard) and a drag handle
 * (jQuery UI Sortable, from WordPress). The order is the order of the
 * hidden fields in the form, so moving a list item is all there is to do.
 * Each move is announced in the live region.
 *
 * @package Buddy_Extras
 */
( function ( $ ) {
	'use strict';

	var strings = window.BuddyExtrasAdminTabs || {};

	function format( text, label, position, total ) {
		return String( text || '' )
			.replace( '%1$s', label )
			.replace( '%2$d', position )
			.replace( '%3$d', total );
	}

	function items( $list ) {
		return $list.children( '.buddy-extras-tabs-item' );
	}

	function label( $item ) {
		return $.trim( $item.find( '> .buddy-extras-tabs-row .buddy-extras-tabs-label' ).text() );
	}

	// First item: no Move up; last: no Move down.
	function refresh( $list ) {
		var $items = items( $list );

		$items.each( function ( i ) {
			var $row = $( this ).children( '.buddy-extras-tabs-row' );
			$row.find( '.buddy-extras-tabs-up' ).prop( 'disabled', 0 === i );
			$row.find( '.buddy-extras-tabs-down' ).prop( 'disabled', $items.length - 1 === i );
		} );
	}

	function announce( $item ) {
		var $list  = $item.parent();
		var $items = items( $list );

		$( '#buddy-extras-tabs-live' ).text( format( strings.moved, label( $item ), $items.index( $item ) + 1, $items.length ) );
	}

	function move( $button, up ) {
		var $item = $button.closest( '.buddy-extras-tabs-item' );
		var $list = $item.parent();
		var $to   = up ? $item.prev( '.buddy-extras-tabs-item' ) : $item.next( '.buddy-extras-tabs-item' );

		if ( ! $to.length ) {
			return;
		}

		if ( up ) {
			$item.insertBefore( $to );
		} else {
			$item.insertAfter( $to );
		}

		refresh( $list );

		// Keep the focus on the button pressed; at the top or bottom it is
		// disabled, so go to the other one.
		if ( $button.prop( 'disabled' ) ) {
			$button = $item.find( '> .buddy-extras-tabs-row ' + ( up ? '.buddy-extras-tabs-down' : '.buddy-extras-tabs-up' ) );
		}
		$button.trigger( 'focus' );

		announce( $item );
	}

	$( function () {
		var $form = $( '.buddy-extras-tabs-form' );

		if ( ! $form.length ) {
			return;
		}

		$form.addClass( 'has-js' );
		$form.find( '.buddy-extras-tabs-buttons' ).prop( 'hidden', false );

		$form.on( 'click', '.buddy-extras-tabs-up', function () {
			move( $( this ), true );
		} );

		$form.on( 'click', '.buddy-extras-tabs-down', function () {
			move( $( this ), false );
		} );

		if ( $.fn.sortable ) {
			$form.find( '.buddy-extras-tabs-list' ).each( function () {
				var $list = $( this );

				$list.sortable( {
					items: '> .buddy-extras-tabs-item',
					handle: '> .buddy-extras-tabs-row .buddy-extras-tabs-handle',
					axis: 'y',
					containment: 'parent',
					tolerance: 'pointer',
					placeholder: 'buddy-extras-tabs-placeholder',
					forcePlaceholderSize: true,
					update: function ( event, ui ) {
						refresh( $list );
						announce( ui.item );
					}
				} );
			} );
		}
	} );
}( jQuery ) );
