/**
 * CartBond — settings screen: tabs, rows that depend on other choices and the unsaved-changes hint.
 */
( function () {
	'use strict';

	var form = document.querySelector( '[data-cartbond-settings]' );
	if ( ! form ) {
		return;
	}
	document.documentElement.classList.add( 'cartbond-js' );
	var data = window.cartbondAdmin || {};

	var tabs = Array.prototype.slice.call( document.querySelectorAll( '[data-cartbond-tab]' ) );
	var panels = Array.prototype.slice.call( document.querySelectorAll( '[data-cartbond-panel]' ) );
	var current = form.querySelector( '[data-cartbond-current-tab]' );
	var savebar = form.querySelector( '[data-cartbond-savebar]' );
	var dirty = false;

	// Tabs.

	function activate( id, focus ) {
		if ( ! tabs.some( function ( tab ) {
			return tab.getAttribute( 'data-cartbond-tab' ) === id;
		} ) ) {
			id = tabs.length ? tabs[ 0 ].getAttribute( 'data-cartbond-tab' ) : '';
		}
		tabs.forEach( function ( tab ) {
			var on = tab.getAttribute( 'data-cartbond-tab' ) === id;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			if ( on && focus ) {
				tab.focus();
			}
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-cartbond-panel' ) !== id;
		} );
		if ( current ) {
			current.value = id;
		}
		// Tabs that only show information (like Overview or Pro) do not need a save button,
		// and neither do fields with their own button (data-cartbond-no-savebar, like the licence key).
		var panel = document.querySelector( '[data-cartbond-panel="' + id + '"]' );
		if ( savebar ) {
			savebar.hidden = !! ( panel && ( panel.querySelector( '[data-cartbond-no-savebar]' ) || ! panel.querySelector( 'input:not([type=hidden]), select, textarea' ) ) );
		}
	}

	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			var id = tab.getAttribute( 'data-cartbond-tab' );
			activate( id );
			if ( window.history.replaceState ) {
				window.history.replaceState( null, '', '#' + id );
			}
		} );
		tab.addEventListener( 'keydown', function ( event ) {
			var next = null;
			if ( event.key === 'ArrowRight' ) {
				next = tabs[ ( index + 1 ) % tabs.length ];
			} else if ( event.key === 'ArrowLeft' ) {
				next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
			}
			if ( next ) {
				event.preventDefault();
				next.click();
				next.focus();
			}
		} );
	} );

	activate( window.location.hash.replace( '#', '' ) );
	window.addEventListener( 'hashchange', function () {
		activate( window.location.hash.replace( '#', '' ) );
	} );

	// Reading values. Keys are setting names; add-on fields use "group:key" (e.g. "cartbond_pro:hide_cod").

	function value( key ) {
		var group = 'cartbond';
		var parts = key.split( ':' );
		if ( parts.length === 2 ) {
			group = parts[ 0 ];
			key = parts[ 1 ];
		}
		var els = form.querySelectorAll( '[name="' + group + '[' + key + ']"]' );
		var result = '';
		Array.prototype.forEach.call( els, function ( el ) {
			if ( el.type === 'checkbox' ) {
				result = el.checked;
			} else if ( el.type === 'radio' ) {
				if ( el.checked ) {
					result = el.value;
				}
			} else if ( el.type !== 'hidden' || els.length === 1 ) {
				result = el.value;
			}
		} );
		return result;
	}

	// Rows shown only for a given choice: data-cartbond-show-when="key=value" (value "1" for switches that are on).
	function applyConditions() {
		form.querySelectorAll( '[data-cartbond-show-when]' ).forEach( function ( row ) {
			var rule = row.getAttribute( 'data-cartbond-show-when' ).split( '=' );
			var v = value( rule[ 0 ] );
			row.hidden = ( v === true ? '1' : ( v === false ? '0' : String( v ) ) ) !== rule[ 1 ];
		} );
	}

	// Unsaved changes.

	var hint = document.createElement( 'span' );
	hint.className = 'cartbond-savebar__dirty';
	hint.hidden = true;
	hint.textContent = data.unsaved || 'You have unsaved changes.';
	if ( savebar ) {
		savebar.appendChild( hint );
	}

	function changed( event ) {
		if ( event && event.target && event.target.hasAttribute && event.target.hasAttribute( 'data-cartbond-no-savebar' ) ) {
			return; // Saved by its own button.
		}
		dirty = true;
		hint.hidden = false;
		applyConditions();
	}
	form.addEventListener( 'input', changed );
	form.addEventListener( 'change', changed );
	form.addEventListener( 'submit', function () {
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( dirty ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	applyConditions();
	window.cartbondSettings = { value: value, refresh: applyConditions };
}() );
