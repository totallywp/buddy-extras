/**
 * Settings > CommunityKit > Profile & Group Tabs: reorders the tabs.
 *
 * Each tab has Move up and Move down buttons (keyboard) and a drag handle
 * (jQuery UI Sortable, from WordPress). The order is the order of the
 * hidden fields in the form, so moving a list item is all there is to do.
 * Each move is announced in the live region.
 *
 * @package CommunityKit
 */
( function ( $ ) {
	'use strict';

	var strings = window.CommunityKitAdminTabs || {};

	function format( text, label, position, total ) {
		return String( text || '' )
			.replace( '%1$s', label )
			.replace( '%2$d', position )
			.replace( '%3$d', total );
	}

	function items( $list ) {
		return $list.children( '.communitykit-tabs-item' );
	}

	function label( $item ) {
		return $.trim( $item.find( '> .communitykit-tabs-row .communitykit-tabs-label' ).text() );
	}

	// First item: no Move up; last: no Move down.
	function refresh( $list ) {
		var $items = items( $list );

		$items.each( function ( i ) {
			var $row = $( this ).children( '.communitykit-tabs-row' );
			$row.find( '.communitykit-tabs-up' ).prop( 'disabled', 0 === i );
			$row.find( '.communitykit-tabs-down' ).prop( 'disabled', $items.length - 1 === i );
		} );
	}

	function announce( $item ) {
		var $list  = $item.parent();
		var $items = items( $list );

		$( '#communitykit-tabs-live' ).text( format( strings.moved, label( $item ), $items.index( $item ) + 1, $items.length ) );
	}

	function move( $button, up ) {
		var $item = $button.closest( '.communitykit-tabs-item' );
		var $list = $item.parent();
		var $to   = up ? $item.prev( '.communitykit-tabs-item' ) : $item.next( '.communitykit-tabs-item' );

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
			$button = $item.find( '> .communitykit-tabs-row ' + ( up ? '.communitykit-tabs-down' : '.communitykit-tabs-up' ) );
		}
		$button.trigger( 'focus' );

		announce( $item );
	}

	$( function () {
		var $form = $( '.communitykit-tabs-form' );

		if ( ! $form.length ) {
			return;
		}

		$form.addClass( 'has-js' );
		$form.find( '.communitykit-tabs-buttons' ).prop( 'hidden', false );

		$form.on( 'click', '.communitykit-tabs-up', function () {
			move( $( this ), true );
		} );

		$form.on( 'click', '.communitykit-tabs-down', function () {
			move( $( this ), false );
		} );

		if ( $.fn.sortable ) {
			$form.find( '.communitykit-tabs-list' ).each( function () {
				var $list = $( this );

				$list.sortable( {
					items: '> .communitykit-tabs-item',
					handle: '> .communitykit-tabs-row .communitykit-tabs-handle',
					axis: 'y',
					containment: 'parent',
					tolerance: 'pointer',
					placeholder: 'communitykit-tabs-placeholder',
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
