/**
 * Category tabs above a Portava listing (Portava_Tabs).
 *
 * Every card a tab can reveal is already in the page, wrapped in a
 * [data-portava-tab-item] marker that carries its category, so filtering is
 * a matter of toggling `hidden`: a tab shows the first `limit` cards of its
 * category, "All" the first `limit` of everything.
 *
 * Handlers are delegated from the document rather than bound per listing, so
 * markup that arrives after load — Elementor's editor preview re-renders
 * widgets in place — works without re-initialising anything.
 *
 * @package Portava
 */
( function () {
	'use strict';

	if ( window.__portavaTabs ) {
		return;
	}
	window.__portavaTabs = true;

	function closest( node, selector ) {
		return node && node.closest ? node.closest( selector ) : null;
	}

	/**
	 * @param {Element} root     The [data-portava-tabs] listing.
	 * @param {string}  category Category name, '' for all.
	 */
	function select( root, category ) {
		var limit = parseInt( root.getAttribute( 'data-portava-limit' ), 10 ) || 0;
		var items = root.querySelectorAll( '[data-portava-tab-item]' );
		var shown = 0;
		var i;

		for ( i = 0; i < items.length; i++ ) {
			var matches = '' === category || items[ i ].getAttribute( 'data-portava-category' ) === category;
			var visible = matches && ( ! limit || shown < limit );
			if ( visible ) {
				shown++;
			}
			items[ i ].hidden = ! visible;
		}

		var tabs = root.querySelectorAll( '[data-portava-tab]' );
		for ( i = 0; i < tabs.length; i++ ) {
			var on = tabs[ i ].getAttribute( 'data-portava-tab' ) === category;
			tabs[ i ].classList.toggle( 'is-active', on );
			tabs[ i ].setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		}

		// A category from the overflow menu: the menu shows it and wears the
		// active underline; anything else puts the menu back to its label.
		var menu = root.querySelector( '[data-portava-tab-select]' );
		if ( menu ) {
			var inMenu = false;
			for ( i = 0; i < menu.options.length; i++ ) {
				if ( '' !== menu.options[ i ].value && menu.options[ i ].value === category ) {
					inMenu = true;
				}
			}
			menu.value = inMenu ? category : '';
			menu.classList.toggle( 'is-active', inMenu );
		}

		var status = root.querySelector( '[data-portava-tab-status]' );
		if ( status ) {
			var allTab = root.querySelector( '[data-portava-tab=""]' );
			var label = '' !== category ? category : ( allTab ? allTab.textContent : '' );
			// Function replacers: a category name is data and may contain "$".
			status.textContent = ( root.getAttribute( 'data-portava-status' ) || '%1$s: %2$s shown' )
				.replace( '%1$s', function () {
					return label;
				} )
				.replace( '%2$s', function () {
					return String( shown );
				} );
		}
	}

	/**
	 * Fade the row's right edge only while there is more to scroll to.
	 *
	 * @param {Element} row A .portava-tabs row.
	 */
	function updateOverflow( row ) {
		var more = row.scrollWidth - row.clientWidth - row.scrollLeft > 1;
		row.classList.toggle( 'is-overflowing', more );
	}

	function updateAllOverflow() {
		var rows = document.querySelectorAll( '[data-portava-tabs] .portava-tabs' );
		for ( var i = 0; i < rows.length; i++ ) {
			updateOverflow( rows[ i ] );
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var tab = closest( event.target, '[data-portava-tab]' );
		var root = closest( tab, '[data-portava-tabs]' );
		if ( tab && root ) {
			select( root, tab.getAttribute( 'data-portava-tab' ) || '' );
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		var menu = event.target;
		if ( ! menu || ! menu.matches || ! menu.matches( '[data-portava-tab-select]' ) ) {
			return;
		}
		var root = closest( menu, '[data-portava-tabs]' );
		if ( root ) {
			// Choosing the menu's own label goes back to "All".
			select( root, menu.value );
		}
	} );

	// Scroll does not bubble; capture sees every row's.
	document.addEventListener(
		'scroll',
		function ( event ) {
			var row = event.target;
			if ( row && row.classList && row.classList.contains( 'portava-tabs' ) ) {
				updateOverflow( row );
			}
		},
		true
	);

	window.addEventListener( 'resize', updateAllOverflow );
	// Web fonts can widen the labels after DOMContentLoaded.
	window.addEventListener( 'load', updateAllOverflow );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', updateAllOverflow );
	} else {
		updateAllOverflow();
	}
} )();
