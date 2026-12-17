/**
 * Ghost Dashboard — builds a floating dock + command palette from the real #adminmenu.
 * Copyright (C) 2026 Chiranjit Karmakar — https://chiranjitkarmakar.com
 * Licensed under GPL-2.0-or-later. See LICENSE.txt.
 * The original menu stays in the DOM (only visually hidden), so core and plugin
 * scripts that rely on it keep working. If anything here fails, the stock
 * sidebar comes back.
 */
( function () {
	'use strict';

	var root = document.documentElement;
	var cfg = window.GhostDashboard || {};
	var t = cfg.i18n || {};
	var isMac = /Mac|iPhone|iPad/.test( navigator.platform || navigator.userAgent );

	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function el( tag, cls, attrs, text ) {
		var n = document.createElement( tag );
		if ( cls ) n.className = cls;
		if ( attrs ) Object.keys( attrs ).forEach( function ( k ) { n.setAttribute( k, attrs[ k ] ); } );
		if ( text != null ) n.textContent = text;
		return n;
	}

	function cleanText( node ) {
		if ( ! node ) return '';
		var c = node.cloneNode( true );
		c.querySelectorAll( '.update-plugins, .awaiting-mod, .screen-reader-text, .menu-counter' ).forEach( function ( n ) { n.remove(); } );
		return c.textContent.replace( /\s+/g, ' ' ).trim();
	}

	function badgeOf( node ) {
		if ( ! node ) return '';
		var b = node.querySelector( '.update-plugins:not(.count-0), .awaiting-mod:not(.count-0), .menu-counter:not(.count-0)' );
		if ( ! b ) return '';
		var inner = b.querySelector( '[aria-hidden="true"], .plugin-count, .pending-count, .update-count' ) || b;
		var n = parseInt( inner.textContent.replace( /[^\d]/g, '' ), 10 );
		return n > 0 ? String( n ) : '';
	}

	/* ------------------------------------------------------------------ parse */

	function parseMenu( menu ) {
		var out = [];
		Array.prototype.forEach.call( menu.children, function ( li ) {
			if ( li.tagName !== 'LI' || li.id === 'collapse-menu' ) return;
			if ( li.classList.contains( 'wp-menu-separator' ) ) {
				out.push( { sep: true } );
				return;
			}
			var a = li.querySelector( ':scope > a' );
			if ( ! a ) return;
			var nameEl = a.querySelector( '.wp-menu-name' ) || a;
			var icon = a.querySelector( '.wp-menu-image' );
			var item = {
				name: cleanText( nameEl ),
				href: a.href,
				badge: badgeOf( nameEl ),
				icon: icon ? icon.cloneNode( true ) : el( 'div', 'wp-menu-image dashicons-before dashicons-admin-generic' ),
				current: li.classList.contains( 'wp-has-current-submenu' ) || li.classList.contains( 'current' ) || a.classList.contains( 'current' ),
				subs: []
			};
			item.icon.removeAttribute( 'id' );
			li.querySelectorAll( '.wp-submenu > li:not(.wp-submenu-head) > a' ).forEach( function ( sa ) {
				var name = cleanText( sa );
				if ( ! name ) return;
				item.subs.push( {
					name: name,
					href: sa.href,
					badge: badgeOf( sa ),
					current: sa.parentNode.classList.contains( 'current' )
				} );
			} );
			if ( item.name ) out.push( item );
		} );
		// Trim separators at the edges and collapse runs of them.
		return out.filter( function ( it, i, arr ) {
			if ( ! it.sep ) return true;
			var prev = arr[ i - 1 ];
			return i > 0 && i < arr.length - 1 && prev && ! prev.sep;
		} );
	}

	/* ------------------------------------------------------------------ dock */

	function buildDock( items ) {
		var nav = el( 'nav', 'gw-dock', { 'aria-label': t.nav || 'Admin navigation' } );
		var track = el( 'div', 'gw-dock__track' );
		var pop = el( 'div', 'gw-pop', { id: 'gw-pop' } );
		var openFor = null;
		var showTimer = 0;
		var hideTimer = 0;
		var touched = false;

		items.forEach( function ( it ) {
			if ( it.sep ) {
				track.appendChild( el( 'span', 'gw-dock__sep', { 'aria-hidden': 'true' } ) );
				return;
			}
			var a = el( 'a', 'gw-dock__item' + ( it.current ? ' is-current' : '' ), {
				href: it.href,
				'aria-label': it.name + ( it.badge ? ' (' + it.badge + ')' : '' )
			} );
			if ( it.current ) a.setAttribute( 'aria-current', 'page' );
			if ( it.subs.length ) a.setAttribute( 'aria-controls', 'gw-pop' );
			a.appendChild( it.icon );
			if ( it.badge ) a.appendChild( el( 'span', 'gw-dock__badge', { 'aria-hidden': 'true' }, it.badge ) );
			it.node = a;
			track.appendChild( a );

			a.addEventListener( 'mouseenter', function () {
				clearTimeout( hideTimer );
				clearTimeout( showTimer );
				showTimer = setTimeout( function () { show( it ); }, openFor ? 0 : 60 );
			} );
			a.addEventListener( 'mouseleave', hideSoon );
			a.addEventListener( 'focus', function () { show( it ); } );
			a.addEventListener( 'pointerdown', function ( e ) { touched = e.pointerType === 'touch'; } );
			a.addEventListener( 'click', function ( e ) {
				// First tap on touch opens the submenu instead of navigating.
				if ( touched && it.subs.length && openFor !== it ) {
					e.preventDefault();
					show( it );
				}
			} );
			a.addEventListener( 'keydown', function ( e ) {
				if ( ( e.key === 'ArrowUp' || e.key === 'Enter' && e.altKey ) && it.subs.length ) {
					e.preventDefault();
					show( it );
					var first = pop.querySelector( 'a' );
					if ( first ) first.focus();
				} else if ( e.key === 'ArrowRight' || e.key === 'ArrowLeft' ) {
					e.preventDefault();
					var all = Array.prototype.slice.call( track.querySelectorAll( '.gw-dock__item, .gw-dock__search' ) );
					var i = all.indexOf( a ) + ( e.key === 'ArrowRight' ? 1 : -1 );
					if ( all[ i ] ) all[ i ].focus();
				} else if ( e.key === 'Escape' ) {
					hide();
				}
			} );
		} );

		var searchBtn = el( 'button', 'gw-dock__search', { type: 'button', 'aria-label': t.search || 'Search admin', 'aria-keyshortcuts': isMac ? 'Meta+K' : 'Control+K' } );
		searchBtn.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m16 16 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
		searchBtn.appendChild( el( 'kbd', '', null, isMac ? '⌘K' : 'Ctrl K' ) );
		track.appendChild( el( 'span', 'gw-dock__sep', { 'aria-hidden': 'true' } ) );
		track.appendChild( searchBtn );
		searchBtn.addEventListener( 'mouseenter', hide );
		searchBtn.addEventListener( 'focus', hide );

		nav.appendChild( track );
		document.body.appendChild( nav );
		document.body.appendChild( pop );

		function render( it ) {
			pop.textContent = '';
			pop.classList.toggle( 'is-label', ! it.subs.length );
			if ( ! it.subs.length ) {
				pop.appendChild( el( 'span', 'gw-pop__label', null, it.name ) );
				pop.setAttribute( 'aria-hidden', 'true' );
				return;
			}
			pop.removeAttribute( 'aria-hidden' );
			pop.setAttribute( 'aria-label', it.name );
			pop.appendChild( el( 'p', 'gw-pop__head', null, it.name ) );
			var ul = el( 'ul', 'gw-pop__list' );
			it.subs.forEach( function ( s ) {
				var li = el( 'li' );
				var a = el( 'a', 'gw-pop__link' + ( s.current ? ' is-current' : '' ), { href: s.href } );
				if ( s.current ) a.setAttribute( 'aria-current', 'page' );
				a.appendChild( el( 'span', '', null, s.name ) );
				if ( s.badge ) a.appendChild( el( 'span', 'gw-pop__badge', null, s.badge ) );
				li.appendChild( a );
				ul.appendChild( li );
			} );
			pop.appendChild( ul );
		}

		function position( it ) {
			var r = it.node.getBoundingClientRect();
			var d = nav.getBoundingClientRect();
			var w = pop.offsetWidth;
			var center = r.left + r.width / 2;
			var left = Math.max( 12, Math.min( center - w / 2, window.innerWidth - w - 12 ) );
			pop.style.left = left + 'px';
			pop.style.bottom = ( window.innerHeight - d.top + 10 ) + 'px';
			pop.style.setProperty( '--gw-caret', ( center - left ) + 'px' );
		}

		function show( it ) {
			clearTimeout( hideTimer );
			if ( openFor === it ) return;
			if ( openFor && openFor.node ) openFor.node.removeAttribute( 'aria-expanded' );
			render( it );
			position( it );
			openFor = it;
			if ( it.subs.length ) it.node.setAttribute( 'aria-expanded', 'true' );
			pop.classList.add( 'is-open' );
		}

		function hide() {
			clearTimeout( showTimer );
			pop.classList.remove( 'is-open' );
			if ( openFor && openFor.node ) openFor.node.removeAttribute( 'aria-expanded' );
			openFor = null;
		}

		function hideSoon() {
			clearTimeout( showTimer );
			clearTimeout( hideTimer );
			hideTimer = setTimeout( hide, 180 );
		}

		pop.addEventListener( 'mouseenter', function () { clearTimeout( hideTimer ); } );
		pop.addEventListener( 'mouseleave', hideSoon );
		pop.addEventListener( 'keydown', function ( e ) {
			var links = Array.prototype.slice.call( pop.querySelectorAll( 'a' ) );
			var i = links.indexOf( document.activeElement );
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				var next = links[ i + ( e.key === 'ArrowDown' ? 1 : -1 ) ];
				if ( next ) next.focus();
				else if ( e.key === 'ArrowDown' && openFor ) openFor.node.focus();
			} else if ( e.key === 'Escape' || e.key === 'Tab' ) {
				var back = openFor && openFor.node;
				e.preventDefault();
				hide();
				if ( back ) back.focus();
			}
		} );
		document.addEventListener( 'focusin', function ( e ) {
			if ( ! nav.contains( e.target ) && ! pop.contains( e.target ) ) hide();
		} );
		document.addEventListener( 'pointerdown', function ( e ) {
			if ( ! nav.contains( e.target ) && ! pop.contains( e.target ) ) hide();
		} );
		track.addEventListener( 'scroll', hide, { passive: true } );
		window.addEventListener( 'resize', hide );

		// Keep the current item in view when the dock overflows.
		var cur = track.querySelector( '.is-current' );
		if ( cur && track.scrollWidth > track.clientWidth ) {
			track.scrollLeft = cur.offsetLeft - track.clientWidth / 2;
		}

		return searchBtn;
	}

	/* --------------------------------------------------------- command palette */

	function buildPalette( items, trigger ) {
		var entries = [];
		items.forEach( function ( it ) {
			if ( it.sep ) return;
			if ( ! it.subs.length ) {
				entries.push( { label: it.name, group: '', href: it.href, current: it.current } );
				return;
			}
			it.subs.forEach( function ( s ) {
				entries.push( { label: s.name, group: it.name, href: s.href, current: s.current } );
			} );
		} );
		[
			[ '#wp-admin-bar-site-name > a', t.site || 'Site' ],
			[ '#wp-admin-bar-edit-profile > a', t.account || 'Account' ],
			[ '#wp-admin-bar-logout > a', t.account || 'Account' ]
		].forEach( function ( pair ) {
			var a = document.querySelector( pair[ 0 ] );
			if ( a && a.href ) entries.push( { label: cleanText( a ), group: pair[ 1 ], href: a.href } );
		} );

		var wrap = el( 'div', 'gw-cmd', { hidden: '' } );
		var panel = el( 'div', 'gw-cmd__panel', { role: 'dialog', 'aria-modal': 'true', 'aria-label': t.search || 'Search admin' } );
		var field = el( 'div', 'gw-cmd__field' );
		var input = el( 'input', 'gw-cmd__input', {
			type: 'text',
			role: 'combobox',
			'aria-expanded': 'true',
			'aria-controls': 'gw-cmd-list',
			'aria-autocomplete': 'list',
			autocomplete: 'off',
			spellcheck: 'false',
			placeholder: t.placeholder || 'Jump to anything…'
		} );
		field.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m16 16 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
		field.appendChild( input );
		field.appendChild( el( 'kbd', '', null, 'esc' ) );
		var list = el( 'ul', 'gw-cmd__list', { id: 'gw-cmd-list', role: 'listbox' } );
		var empty = el( 'p', 'gw-cmd__empty', { hidden: '' }, t.empty || 'Nothing matches that.' );
		var foot = el( 'div', 'gw-cmd__foot' );
		foot.innerHTML = '<span><kbd>↑</kbd><kbd>↓</kbd> ' + ( t.navigate || 'navigate' ) + '</span><span><kbd>↵</kbd> ' + ( t.open || 'open' ) + '</span><span><kbd>esc</kbd> ' + ( t.close || 'close' ) + '</span>';
		panel.appendChild( field );
		panel.appendChild( list );
		panel.appendChild( empty );
		panel.appendChild( foot );
		wrap.appendChild( el( 'div', 'gw-cmd__backdrop' ) );
		wrap.appendChild( panel );
		document.body.appendChild( wrap );

		var shown = [];
		var active = 0;
		var lastFocus = null;

		function score( e, q ) {
			if ( ! q ) return 1;
			var l = e.label.toLowerCase();
			var full = ( e.group + ' ' + e.label ).toLowerCase();
			if ( l.indexOf( q ) === 0 ) return 100;
			if ( l.indexOf( q ) > -1 ) return 80;
			if ( full.indexOf( q ) > -1 ) return 60;
			for ( var i = 0, j = 0; i < full.length && j < q.length; i++ ) {
				if ( full[ i ] === q[ j ] ) j++;
			}
			return j === q.length ? 20 : 0;
		}

		function draw() {
			var q = input.value.trim().toLowerCase();
			shown = entries
				.map( function ( e, i ) { return { e: e, s: score( e, q ), i: i }; } )
				.filter( function ( x ) { return x.s > 0; } )
				.sort( function ( a, b ) { return b.s - a.s || a.i - b.i; } )
				.slice( 0, 60 )
				.map( function ( x ) { return x.e; } );
			active = 0;
			list.textContent = '';
			shown.forEach( function ( e, i ) {
				var li = el( 'li', 'gw-cmd__row', { role: 'option', id: 'gw-cmd-' + i } );
				li.appendChild( el( 'span', 'gw-cmd__label', null, e.label ) );
				if ( e.group ) li.appendChild( el( 'span', 'gw-cmd__group', null, e.group ) );
				if ( e.current ) li.classList.add( 'is-here' );
				li.addEventListener( 'mousemove', function () { if ( active !== i ) mark( i ); } );
				li.addEventListener( 'click', function () { go( i ); } );
				list.appendChild( li );
			} );
			empty.hidden = shown.length > 0;
			mark( 0 );
		}

		function mark( i ) {
			var rows = list.children;
			if ( rows[ active ] ) rows[ active ].removeAttribute( 'aria-selected' );
			active = i;
			if ( rows[ i ] ) {
				rows[ i ].setAttribute( 'aria-selected', 'true' );
				input.setAttribute( 'aria-activedescendant', rows[ i ].id );
				rows[ i ].scrollIntoView( { block: 'nearest' } );
			} else {
				input.removeAttribute( 'aria-activedescendant' );
			}
		}

		function go( i ) {
			if ( shown[ i ] ) window.location.href = shown[ i ].href;
		}

		function open() {
			if ( ! wrap.hidden ) return;
			lastFocus = document.activeElement;
			wrap.hidden = false;
			input.value = '';
			draw();
			requestAnimationFrame( function () {
				wrap.classList.add( 'is-open' );
				input.focus();
			} );
		}

		function close() {
			if ( wrap.hidden ) return;
			wrap.classList.remove( 'is-open' );
			wrap.hidden = true;
			if ( lastFocus && lastFocus.focus ) lastFocus.focus();
		}

		input.addEventListener( 'input', draw );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'ArrowDown' ) {
				e.preventDefault();
				mark( Math.min( active + 1, shown.length - 1 ) );
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault();
				mark( Math.max( active - 1, 0 ) );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				go( active );
			} else if ( e.key === 'Escape' ) {
				e.preventDefault();
				close();
			} else if ( e.key === 'Tab' ) {
				e.preventDefault(); // Keep focus inside the dialog.
			}
		} );
		wrap.querySelector( '.gw-cmd__backdrop' ).addEventListener( 'click', close );
		if ( trigger ) trigger.addEventListener( 'click', open );

		document.addEventListener( 'keydown', function ( e ) {
			if ( ( e.key === 'k' || e.key === 'K' ) && ( isMac ? e.metaKey : e.ctrlKey ) && ! e.altKey && ! e.shiftKey ) {
				if ( e.target && e.target.isContentEditable ) return; // Leave rich text editors alone.
				e.preventDefault();
				if ( wrap.hidden ) open();
				else close();
			}
		} );
	}

	/* ------------------------------------------------------------------ boot */

	ready( function () {
		try {
			var menu = document.getElementById( 'adminmenu' );
			if ( ! menu ) throw new Error( '#adminmenu not found' );
			var items = parseMenu( menu );
			if ( ! items.length ) throw new Error( 'empty admin menu' );
			var trigger = buildDock( items );
			// WordPress 6.9+ ships its own Ctrl/⌘+K command palette: defer to it so the
			// shortcut isn't fought over. Our palette is only a fallback for older cores.
			var core = document.querySelector( '#wp-admin-bar-command-palette > a, #wp-admin-bar-command-palette > .ab-item' );
			if ( core ) {
				trigger.addEventListener( 'click', function () { core.click(); } );
			} else {
				buildPalette( items, trigger );
			}
			root.classList.add( 'gw-nav-ready' );
		} catch ( err ) {
			// Fail safe: give the stock WordPress sidebar back.
			root.classList.remove( 'gw-nav' );
			if ( window.console ) window.console.error( '[Ghost Dashboard]', err );
		}
	} );
}() );
