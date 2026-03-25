(function () {
	'use strict';

	if ( typeof document === 'undefined' ) {
		return;
	}

	var isDirty = false;
	function markDirty() {
		isDirty = true;
	}

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( ! isDirty ) {
			return;
		}
		e.preventDefault();
		e.returnValue = '';
		return '';
	} );

	function escapeHtml( str ) {
		return String( str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	function closest( el, selector ) {
		while ( el && el.nodeType === 1 ) {
			if ( el.matches( selector ) ) {
				return el;
			}
			el = el.parentElement;
		}
		return null;
	}

	function initPicker( root ) {
		var chips = root.querySelector( '.mm-plg-sc-chips' );
		var search = root.querySelector( '.mm-plg-sc-page-search' );
		var btnAll = root.querySelector( '.mm-plg-sc-select-all' );
		var btnNone = root.querySelector( '.mm-plg-sc-select-none' );
		var list = root.querySelector( '[data-mm-plg-page-list="1"]' );
		if ( ! chips || ! list ) {
			return;
		}

		function getRows() {
			return Array.prototype.slice.call( list.querySelectorAll( '.mm-plg-sc-page-row' ) );
		}

		function isRowSelectable( row ) {
			var cb = row.querySelector( 'input.mm-plg-sc-page-checkbox' );
			return cb && ! cb.disabled;
		}

		function setChecked( row, checked ) {
			var cb = row.querySelector( 'input.mm-plg-sc-page-checkbox' );
			if ( ! cb || cb.disabled ) {
				return;
			}
			if ( cb.checked === checked ) {
				return;
			}
			cb.checked = checked;
			cb.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		function renderChips() {
			var html = '';
			var rows = getRows();
			for ( var i = 0; i < rows.length; i++ ) {
				var row = rows[ i ];
				var cb = row.querySelector( 'input.mm-plg-sc-page-checkbox' );
				if ( ! cb || ! cb.checked ) {
					continue;
				}
				var pid = row.getAttribute( 'data-mm-plg-page-id' ) || '';
				var title = row.getAttribute( 'data-mm-plg-page-title' ) || '';
				var disabled = cb.disabled ? '1' : '0';
				html +=
					'<span class="mm-plg-sc-chip" data-mm-plg-chip-id="' +
					escapeHtml( pid ) +
					'">' +
					'<span class="mm-plg-sc-chip__text">' +
					escapeHtml( title ) +
					'</span>' +
					'<button type="button" class="mm-plg-sc-chip__remove" aria-label="Remove" ' +
					( disabled === '1' ? 'disabled="disabled"' : '' ) +
					'>&times;</button>' +
					'</span>';
			}
			if ( html === '' ) {
				html = '<span class="mm-plg-sc-empty">No pages selected.</span>';
			}
			chips.innerHTML = html;
		}

		function applySearch() {
			if ( ! search ) {
				return;
			}
			var q = String( search.value || '' )
				.toLowerCase()
				.trim();
			var rows = getRows();
			for ( var i = 0; i < rows.length; i++ ) {
				var row = rows[ i ];
				if ( q === '' ) {
					row.style.display = '';
					continue;
				}
				var title = ( row.getAttribute( 'data-mm-plg-page-title' ) || '' ).toLowerCase();
				row.style.display = title.indexOf( q ) !== -1 ? '' : 'none';
			}
		}

		root.addEventListener( 'change', function ( e ) {
			var cb = e.target && e.target.matches ? ( e.target.matches( 'input.mm-plg-sc-page-checkbox' ) ? e.target : null ) : null;
			if ( ! cb ) {
				return;
			}
			markDirty();
			renderChips();
		} );

		root.addEventListener( 'click', function ( e ) {
			var remove = e.target && e.target.matches ? ( e.target.matches( '.mm-plg-sc-chip__remove' ) ? e.target : null ) : null;
			if ( remove ) {
				var chip = closest( remove, '.mm-plg-sc-chip' );
				if ( chip ) {
					var id = chip.getAttribute( 'data-mm-plg-chip-id' );
					if ( id ) {
						var row = list.querySelector( '.mm-plg-sc-page-row[data-mm-plg-page-id="' + CSS.escape( id ) + '"]' );
						if ( row ) {
							setChecked( row, false );
						}
					}
				}
				e.preventDefault();
				return;
			}

			if ( btnAll && e.target === btnAll ) {
				var rowsAll = getRows();
				for ( var i = 0; i < rowsAll.length; i++ ) {
					if ( isRowSelectable( rowsAll[ i ] ) ) {
						setChecked( rowsAll[ i ], true );
					}
				}
				e.preventDefault();
				return;
			}

			if ( btnNone && e.target === btnNone ) {
				var rowsNone = getRows();
				for ( var i = 0; i < rowsNone.length; i++ ) {
					if ( isRowSelectable( rowsNone[ i ] ) ) {
						setChecked( rowsNone[ i ], false );
					}
				}
				e.preventDefault();
				return;
			}
		} );

		if ( search ) {
			search.addEventListener( 'input', applySearch );
			search.addEventListener( 'input', markDirty );
		}

		renderChips();
		applySearch();
	}

	function boot() {
		var adminRoot = document.querySelector( '.mm-plg-sc-admin' );
		if ( adminRoot ) {
			adminRoot.addEventListener( 'input', markDirty, true );
			adminRoot.addEventListener( 'change', markDirty, true );
		}
		var form = document.getElementById( 'post' );
		if ( form ) {
			form.addEventListener( 'submit', function () {
				isDirty = false;
			} );
		}

		var roots = document.querySelectorAll( '[data-mm-plg-page-assign="1"]' );
		for ( var i = 0; i < roots.length; i++ ) {
			initPicker( roots[ i ] );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
})();

