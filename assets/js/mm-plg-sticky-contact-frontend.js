(function ( w ) {
	'use strict';

	if ( typeof document === 'undefined' ) {
		return;
	}

	function bars() {
		return document.querySelectorAll( '.mm-plg-ecbar' );
	}

	function detailFromBar( el ) {
		if ( ! el || ! el.getAttribute ) {
			return {};
		}
		var pid = parseInt( el.getAttribute( 'data-mm-plg-page-id' ), 10 );
		return {
			widgetId: el.getAttribute( 'data-mm-plg-widget-id' ) || '',
			pageId: isNaN( pid ) ? 0 : pid,
			dataSource: el.getAttribute( 'data-mm-plg-data-source' ) || '',
			position: el.getAttribute( 'data-mm-plg-position' ) || '',
			mobileDisplayMode: el.getAttribute( 'data-mm-plg-mobile-mode' ) || '',
			stickyEnabled: el.getAttribute( 'data-mm-plg-sticky' ) === '1',
			phonePresent: el.getAttribute( 'data-mm-plg-phone-present' ) === '1',
		};
	}

	w.mmPlgStickyContactTrack = function ( eventName, bar ) {
		if ( typeof w.CustomEvent === 'undefined' ) {
			return;
		}
		try {
			w.dispatchEvent(
				new w.CustomEvent( eventName, {
					detail: detailFromBar( bar ),
				} )
			);
		} catch ( err ) {}
	};

	// Ensure fixed positioning is viewport-based (avoid transformed ancestors).
	function relocateStickyBars() {
		var nodes = document.querySelectorAll( '.mm-plg-ecbar--sticky' );
		if ( ! nodes.length || ! document.body ) {
			return;
		}
		for ( var i = 0; i < nodes.length; i++ ) {
			var bar = nodes[ i ];
			if ( bar.parentNode !== document.body ) {
				document.body.appendChild( bar );
			}
		}
	}

	// Analytics: shown + clicked
	function bootAnalytics() {
		var nodes = document.querySelectorAll( '[data-mm-plg-analytics="1"]' );
		for ( var i = 0; i < nodes.length; i++ ) {
			(function ( bar ) {
				if (
					bar.classList.contains( 'mm-plg-ecbar--session-dismissed' ) ||
					bar.classList.contains( 'mm-plg-ecbar--prehidden' )
				) {
					return;
				}
				w.mmPlgStickyContactTrack( 'mm_plg_sticky_contact_shown', bar );
				var link = bar.querySelector( '.mm-plg-ecbar__link' );
				if ( link ) {
					link.addEventListener( 'click', function () {
						w.mmPlgStickyContactTrack( 'mm_plg_sticky_contact_clicked', bar );
					} );
				}
			})( nodes[ i ] );
		}
	}

	// Dismiss (sessionStorage)
	var storageOk = false;
	try {
		storageOk = typeof w.sessionStorage !== 'undefined';
	} catch ( e ) {
		storageOk = false;
	}

	function getKey( bar ) {
		return bar.getAttribute( 'data-mm-plg-dismiss-key' ) || '';
	}

	function applyDismissed( bar ) {
		bar.classList.remove( 'mm-plg-ecbar--prehidden' );
		bar.classList.add( 'mm-plg-ecbar--session-dismissed' );
		bar.classList.remove( 'mm-plg-visible' );
		bar.classList.remove( 'mm-plg-hidden' );
	}

	function onClose( e ) {
		var btn = e.target.closest( '.mm-plg-ecbar__close' );
		if ( ! btn ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		var bar = btn.closest( '.mm-plg-ecbar--dismissible' );
		if ( ! bar ) {
			return;
		}
		var key = getKey( bar );
		if ( storageOk && key ) {
			try {
				w.sessionStorage.setItem( key, '1' );
			} catch ( err ) {}
		}
		if ( typeof w.mmPlgStickyContactTrack === 'function' ) {
			w.mmPlgStickyContactTrack( 'mm_plg_sticky_contact_dismissed', bar );
		}
		bar.classList.add( 'mm-plg-ecbar--dismissing' );
		var done = false;
		function finish() {
			if ( done ) {
				return;
			}
			done = true;
			bar.removeEventListener( 'transitionend', onTransEnd );
			bar.classList.remove( 'mm-plg-ecbar--dismissing' );
			applyDismissed( bar );
		}
		function onTransEnd( ev ) {
			if ( ev.target !== bar || ev.propertyName !== 'opacity' ) {
				return;
			}
			finish();
		}
		bar.addEventListener( 'transitionend', onTransEnd );
		w.setTimeout( finish, 400 );
	}

	function bootDismiss() {
		var nodes = document.querySelectorAll( '.mm-plg-ecbar--dismissible' );
		for ( var i = 0; i < nodes.length; i++ ) {
			var bar = nodes[ i ];
			var btn = bar.querySelector( '.mm-plg-ecbar__close' );
			var key = getKey( bar );
			if ( storageOk && key ) {
				try {
					if ( w.sessionStorage.getItem( key ) === '1' ) {
						applyDismissed( bar );
						continue;
					}
				} catch ( err ) {}
			}
			bar.classList.remove( 'mm-plg-ecbar--prehidden' );
			if ( btn ) {
				btn.addEventListener( 'click', onClose );
			}
		}
	}

	// Scroll auto-hide
	var lastY = w.pageYOffset || document.documentElement.scrollTop || 0;
	var ticking = false;
	var idleTimer = 0;
	var IDLE_SHOW_MS = 250;

	function setScrollState( el, visible ) {
		var wantHidden = ! visible;
		var prev = el._mmPlgScrollHidden;
		if ( visible ) {
			el.classList.add( 'mm-plg-visible' );
			el.classList.remove( 'mm-plg-hidden' );
		} else {
			el.classList.add( 'mm-plg-hidden' );
			el.classList.remove( 'mm-plg-visible' );
		}
		el._mmPlgScrollHidden = wantHidden;
		if ( prev === undefined || prev === wantHidden ) {
			return;
		}
		if ( el.getAttribute( 'data-mm-plg-analytics' ) !== '1' ) {
			return;
		}
		if ( typeof w.mmPlgStickyContactTrack === 'function' ) {
			w.mmPlgStickyContactTrack(
				wantHidden ? 'mm_plg_sticky_contact_hidden' : 'mm_plg_sticky_contact_revealed',
				el
			);
		}
	}

	function tick() {
		ticking = false;
		var y = w.pageYOffset || document.documentElement.scrollTop || 0;
		var dy = y - lastY;
		lastY = y;

		var nodes = document.querySelectorAll( '.mm-plg-ecbar--scroll' );
		for ( var i = 0; i < nodes.length; i++ ) {
			var bar = nodes[ i ];
			if ( bar.getAttribute( 'data-mm-plg-auto-hide' ) === 'no' ) {
				continue;
			}
			if (
				bar.classList.contains( 'mm-plg-ecbar--session-dismissed' ) ||
				bar.classList.contains( 'mm-plg-ecbar--dismissing' ) ||
				bar.classList.contains( 'mm-plg-ecbar--prehidden' )
			) {
				continue;
			}
			// Visible by default. Hide while actively scrolling; show again after user stops.
			if ( dy !== 0 ) {
				setScrollState( bar, false );
			}
		}
	}

	function onScroll() {
		if ( idleTimer ) {
			w.clearTimeout( idleTimer );
			idleTimer = 0;
		}
		idleTimer = w.setTimeout( function () {
			var nodes = document.querySelectorAll( '.mm-plg-ecbar--scroll' );
			for ( var i = 0; i < nodes.length; i++ ) {
				var bar = nodes[ i ];
				if ( bar.getAttribute( 'data-mm-plg-auto-hide' ) === 'no' ) {
					continue;
				}
				if (
					bar.classList.contains( 'mm-plg-ecbar--session-dismissed' ) ||
					bar.classList.contains( 'mm-plg-ecbar--dismissing' ) ||
					bar.classList.contains( 'mm-plg-ecbar--prehidden' )
				) {
					continue;
				}
				setScrollState( bar, true );
			}
		}, IDLE_SHOW_MS );

		if ( ! ticking ) {
			ticking = true;
			w.requestAnimationFrame( tick );
		}
	}

	function bootScroll() {
		w.addEventListener( 'scroll', onScroll, { passive: true } );
		w.addEventListener( 'resize', function () {
			lastY = w.pageYOffset || document.documentElement.scrollTop || 0;
			onScroll();
		} );
		// Show on load (until user starts scrolling).
		var nodes = document.querySelectorAll( '.mm-plg-ecbar--scroll' );
		for ( var i = 0; i < nodes.length; i++ ) {
			var bar = nodes[ i ];
			if ( bar.getAttribute( 'data-mm-plg-auto-hide' ) === 'no' ) {
				continue;
			}
			if (
				bar.classList.contains( 'mm-plg-ecbar--session-dismissed' ) ||
				bar.classList.contains( 'mm-plg-ecbar--dismissing' ) ||
				bar.classList.contains( 'mm-plg-ecbar--prehidden' )
			) {
				continue;
			}
			setScrollState( bar, true );
		}
	}

	function boot() {
		relocateStickyBars();
		bootAnalytics();
		bootDismiss();
		bootScroll();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
})( window );

