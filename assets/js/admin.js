/*! AriLinks admin – https://www.arihub.com/ */
( function () {
	'use strict';

	var cfg = window.AriLinksAdmin || {};
	var t = cfg.i18n || {};

	function $( sel, root ) {
		return ( root || document ).querySelector( sel );
	}
	function $$( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}

	/* Select all ---------------------------------------------------------- */
	$$( '[data-arilinks-all]' ).forEach( function ( box ) {
		box.addEventListener( 'change', function () {
			var table = box.closest( 'table' );
			$$( 'tbody input[type=checkbox]:not(:disabled)', table ).forEach( function ( i ) {
				i.checked = box.checked;
			} );
		} );
	} );

	/* Confirmations ------------------------------------------------------- */
	$$( '[data-arilinks-confirm]' ).forEach( function ( el ) {
		el.addEventListener( 'click', function ( e ) {
			if ( ! window.confirm( el.getAttribute( 'data-arilinks-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
	$$( '[data-arilinks-confirm-bulk]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function ( e ) {
			var sel = $( '#arilinks-bulk' );
			if ( sel && 'delete' === sel.value && ! window.confirm( t.confirm || 'Are you sure?' ) ) {
				e.preventDefault();
			}
		} );
	} );

	/* Target picker ------------------------------------------------------- */
	var modes = $$( '[data-arilinks-mode]' );
	function syncMode() {
		var checked = modes.filter( function ( r ) {
			return r.checked;
		} )[ 0 ];
		var mode = checked ? checked.value : 'post';
		$$( '[data-arilinks-for]' ).forEach( function ( box ) {
			box.hidden = box.getAttribute( 'data-arilinks-for' ) !== mode;
		} );
		var url = $( '#al-url' );
		if ( url ) {
			url.required = 'url' === mode;
		}
	}
	modes.forEach( function ( r ) {
		r.addEventListener( 'change', syncMode );
	} );
	if ( modes.length ) {
		syncMode();
	}

	var search = $( '[data-arilinks-search]' );
	var results = $( '[data-arilinks-results]' );
	var picker = $( '[data-arilinks-picker]' );
	var picked = $( '[data-arilinks-picked]' );
	var idField = $( '[data-arilinks-target-id]' );
	var timer = null;
	var seq = 0;

	function choose( item ) {
		idField.value = item.id;
		$( '[data-arilinks-picked-title]' ).textContent = item.title + ( item.status ? ' (' + item.status + ')' : '' );
		$( '[data-arilinks-picked-url]' ).textContent = item.url;
		picked.hidden = false;
		picker.hidden = true;
		results.innerHTML = '';
		idField.dispatchEvent( new Event( 'change' ) );
		var kw = $( '#al-keyword' );
		if ( kw && ! kw.value ) {
			kw.value = item.title;
		}
	}

	function render( items ) {
		results.innerHTML = '';
		if ( ! items.length ) {
			var li = document.createElement( 'li' );
			li.className = 'arilinks-results__empty';
			li.textContent = t.noResults || 'Nothing found.';
			results.appendChild( li );
			return;
		}
		items.forEach( function ( item ) {
			var li = document.createElement( 'li' );
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.setAttribute( 'role', 'option' );
			var strong = document.createElement( 'strong' );
			strong.textContent = item.title || '#' + item.id;
			var meta = document.createElement( 'span' );
			meta.className = 'arilinks-muted';
			meta.textContent = ' ' + item.type + ( item.status ? ' · ' + item.status : '' );
			btn.appendChild( strong );
			btn.appendChild( meta );
			btn.addEventListener( 'click', function () {
				choose( item );
			} );
			li.appendChild( btn );
			results.appendChild( li );
		} );
	}

	if ( search && results ) {
		search.addEventListener( 'input', function () {
			clearTimeout( timer );
			var q = search.value.trim();
			if ( q.length < 2 ) {
				results.innerHTML = '';
				return;
			}
			timer = setTimeout( function () {
				var mine = ++seq;
				var url = cfg.ajax + '?action=arilinks_find_posts&nonce=' + encodeURIComponent( cfg.findNonce ) + '&q=' + encodeURIComponent( q );
				fetch( url, { credentials: 'same-origin' } )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						if ( mine === seq ) {
							render( res && res.success ? res.data : [] );
						}
					} )
					.catch( function () {} );
			}, 250 );
		} );
		search.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				var first = $( 'button', results );
				if ( first ) {
					first.click();
				}
			}
		} );
	}

	var change = $( '[data-arilinks-change]' );
	if ( change ) {
		change.addEventListener( 'click', function () {
			picked.hidden = true;
			picker.hidden = false;
			idField.value = '0';
			idField.dispatchEvent( new Event( 'change' ) );
			search.focus();
		} );
	}

	/* Page lists (Only on these pages, Pages to ignore) ----------------- */
	$$( 'input[data-arilinks-multipick]' ).forEach( function ( field ) {
		var titles = {};
		try {
			titles = JSON.parse( field.getAttribute( 'data-titles' ) || '{}' ) || {};
		} catch ( e ) {}
		var ids = field.value.split( /[\s,]+/ ).filter( function ( v ) {
			return /^\d+$/.test( v );
		} );

		var box = document.createElement( 'div' );
		box.className = 'arilinks-multipick';
		var chips = document.createElement( 'ul' );
		chips.className = 'arilinks-chips';
		var input = document.createElement( 'input' );
		input.type = 'search';
		input.className = 'regular-text';
		input.placeholder = t.pickSearch || 'Search pages…';
		input.setAttribute( 'aria-label', t.pickSearch || 'Search pages' );
		if ( field.id ) {
			field.removeAttribute( 'id' );
			input.id = field.getAttribute( 'name' ) === 'only_posts' ? 'al-only' : 'al-ign';
		}
		var list = document.createElement( 'ul' );
		list.className = 'arilinks-results';
		list.setAttribute( 'role', 'listbox' );
		box.appendChild( chips );
		box.appendChild( input );
		box.appendChild( list );
		field.type = 'hidden';
		field.parentNode.insertBefore( box, field.nextSibling );

		function sync() {
			field.value = ids.join( ', ' );
			chips.innerHTML = '';
			if ( ! ids.length ) {
				var none = document.createElement( 'li' );
				none.className = 'arilinks-muted arilinks-chips__none';
				none.textContent = t.pickNone || '';
				chips.appendChild( none );
			}
			ids.forEach( function ( id ) {
				var li = document.createElement( 'li' );
				li.className = 'arilinks-chip';
				var label = document.createElement( 'span' );
				label.textContent = titles[ id ] || '#' + id;
				var rm = document.createElement( 'button' );
				rm.type = 'button';
				rm.className = 'arilinks-chip__remove';
				rm.setAttribute( 'aria-label', ( t.pickRemove || 'Remove' ) + ': ' + ( titles[ id ] || '#' + id ) );
				rm.textContent = '×';
				rm.addEventListener( 'click', function () {
					ids = ids.filter( function ( x ) {
						return x !== id;
					} );
					sync();
					input.focus();
				} );
				li.appendChild( label );
				li.appendChild( rm );
				chips.appendChild( li );
			} );
		}

		function add( item ) {
			var id = String( item.id );
			titles[ id ] = item.title || '#' + id;
			if ( ids.indexOf( id ) === -1 ) {
				ids.push( id );
			}
			input.value = '';
			list.innerHTML = '';
			sync();
			input.focus();
		}

		var mtimer = null;
		var mseq = 0;
		input.addEventListener( 'input', function () {
			clearTimeout( mtimer );
			var q = input.value.trim();
			if ( q.length < 2 ) {
				list.innerHTML = '';
				return;
			}
			mtimer = setTimeout( function () {
				var mine = ++mseq;
				fetch( cfg.ajax + '?action=arilinks_find_posts&nonce=' + encodeURIComponent( cfg.findNonce ) + '&q=' + encodeURIComponent( q ), { credentials: 'same-origin' } )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						if ( mine !== mseq ) {
							return;
						}
						list.innerHTML = '';
						var items = res && res.success ? res.data : [];
						if ( ! items.length ) {
							var e = document.createElement( 'li' );
							e.className = 'arilinks-results__empty';
							e.textContent = t.noResults || 'Nothing found.';
							list.appendChild( e );
						}
						items.forEach( function ( item ) {
							var li = document.createElement( 'li' );
							var b = document.createElement( 'button' );
							b.type = 'button';
							b.setAttribute( 'role', 'option' );
							var s = document.createElement( 'strong' );
							s.textContent = item.title || '#' + item.id;
							var m = document.createElement( 'span' );
							m.className = 'arilinks-muted';
							m.textContent = ' ' + item.type + ( item.status ? ' · ' + item.status : '' );
							b.appendChild( s );
							b.appendChild( m );
							b.addEventListener( 'click', function () {
								add( item );
							} );
							li.appendChild( b );
							list.appendChild( li );
						} );
					} )
					.catch( function () {} );
			}, 250 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				var first = $( 'button', list );
				if ( first ) {
					first.click();
				}
			}
		} );
		sync();
	} );

	/* Reach: on how many pages does the keyword appear? ------------------ */
	var reachBox = $( '[data-arilinks-reach]' );
	if ( reachBox ) {
		var reachTimer = null;
		var reachSeq = 0;
		var kwField = $( '#al-keyword' );
		var varField = $( '#al-variants' );
		var caseField = $( 'input[name=case_sensitive][type=checkbox]' );
		var editing = parseInt( reachBox.getAttribute( 'data-rule' ), 10 ) || 0;

		var line = function ( cls, text ) {
			var p = document.createElement( 'p' );
			p.className = cls;
			p.textContent = text;
			reachBox.appendChild( p );
		};

		var showReach = function ( d ) {
			reachBox.innerHTML = '';
			if ( ! d || d.empty ) {
				reachBox.hidden = true;
				return;
			}
			reachBox.hidden = false;
			reachBox.className = 'arilinks-reach ' + ( d.count ? 'arilinks-reach--ok' : 'arilinks-reach--none' );
			if ( d.count ) {
				line( 'arilinks-reach__msg', 1 === d.count ? t.reachOne : ( t.reachSome || '%d' ).replace( '%d', d.count ) );
				var ul = document.createElement( 'ul' );
				d.posts.forEach( function ( post ) {
					var li = document.createElement( 'li' );
					var a = document.createElement( 'a' );
					a.href = post.url;
					a.target = '_blank';
					a.rel = 'noopener noreferrer';
					a.textContent = post.title;
					li.appendChild( a );
					ul.appendChild( li );
				} );
				reachBox.appendChild( ul );
				if ( d.capped ) {
					line( 'arilinks-muted', t.reachCap );
				}
			} else {
				line( 'arilinks-reach__msg', t.reachNone );
			}
			if ( d.generic ) {
				line( 'arilinks-reach__warn', t.generic );
			}
			if ( d.suggest && d.suggest.length ) {
				var sp = document.createElement( 'p' );
				sp.className = 'arilinks-reach__suggest';
				var sl = document.createElement( 'span' );
				sl.textContent = t.suggestLine || '';
				sp.appendChild( sl );
				d.suggest.forEach( function ( s ) {
					var b = document.createElement( 'button' );
					b.type = 'button';
					b.className = 'button button-small';
					b.title = t.addVariant || '';
					b.textContent = '+ "' + s.keyword + '" · ' + s.reach;
					b.addEventListener( 'click', function () {
						if ( ! varField ) {
							return;
						}
						varField.value = ( varField.value.replace( /\s+$/, '' ) + '\n' + s.keyword ).replace( /^\n/, '' );
						varField.dispatchEvent( new Event( 'input', { bubbles: true } ) );
					} );
					sp.appendChild( b );
				} );
				reachBox.appendChild( sp );
			}
			if ( d.titleClash ) {
				var tp = document.createElement( 'p' );
				tp.className = 'arilinks-reach__warn';
				tp.textContent = ( t.titleLine || '' ).replace( '%1$s', d.titleClash.phrase ).replace( '%2$s', d.titleClash.title ) + ' ';
				var ta = document.createElement( 'a' );
				ta.href = d.titleClash.url;
				ta.target = '_blank';
				ta.rel = 'noopener';
				ta.textContent = ( t.openLink || 'Open' ) + ': ' + d.titleClash.title;
				tp.appendChild( ta );
				reachBox.appendChild( tp );
			}
			var seen = {};
			( d.conflicts || [] ).forEach( function ( c ) {
				// Several links can share one keyword; one line per message is enough (the oldest is listed first).
				var sig = c.type + '|' + c.phrase + '|' + c.keyword;
				if ( seen[ sig ] ) {
					return;
				}
				seen[ sig ] = true;
				var p = document.createElement( 'p' );
				p.className = 'duplicate' === c.type ? 'arilinks-reach__warn' : 'arilinks-reach__info';
				var msg = 'duplicate' === c.type ? t.dupLine : ( 'contains' === c.type ? t.containsLine : t.insideLine );
				p.textContent = ( msg || '' ).replace( '%1$s', c.phrase ).replace( '%2$s', c.keyword ).replace( '%s', c.keyword ) + ' ';
				var a = document.createElement( 'a' );
				a.href = c.url;
				a.textContent = ( t.openLink || 'Open' ) + ': ' + c.keyword;
				p.appendChild( a );
				reachBox.appendChild( p );
			} );
		};

		var checkReach = function () {
			clearTimeout( reachTimer );
			var kw = kwField ? kwField.value.trim() : '';
			if ( kw.length < 2 ) {
				showReach( null );
				return;
			}
			reachTimer = setTimeout( function () {
				var mine = ++reachSeq;
				reachBox.hidden = false;
				reachBox.className = 'arilinks-reach';
				reachBox.textContent = t.checking || '…';
				var body = new FormData();
				body.append( 'action', 'arilinks_reach' );
				body.append( 'nonce', cfg.reachNonce );
				body.append( 'keyword', kw );
				body.append( 'variants', varField ? varField.value : '' );
				body.append( 'target', idField ? idField.value : '0' );
				body.append( 'rule', String( editing ) );
				body.append( 'case', caseField && caseField.checked ? '1' : '' );
				fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						if ( mine === reachSeq ) {
							showReach( res && res.success ? res.data : null );
						}
					} )
					.catch( function () {
						reachBox.hidden = true;
					} );
			}, 450 );
		};

		$$( '[data-arilinks-reach-input]' ).forEach( function ( el ) {
			el.addEventListener( 'input', checkReach );
			el.addEventListener( 'change', checkReach );
		} );
		if ( idField ) {
			idField.addEventListener( 'change', checkReach );
		}
		checkReach();
	}

	/* Scanner ------------------------------------------------------------- */
	$$( '[data-arilinks-scan]' ).forEach( function ( wrap ) {
		var start = $( '[data-arilinks-scan-start]', wrap );
		var bar = $( '[data-arilinks-scan-bar]', wrap );
		var text = $( '[data-arilinks-scan-text]', wrap );
		var progress = $( '.arilinks-progress', wrap );
		var auto = wrap.hasAttribute( 'data-arilinks-scan-auto' );
		var back = wrap.getAttribute( 'data-arilinks-scan-return' ) || cfg.reportUrl;

		function step( restart ) {
			var body = new FormData();
			body.append( 'action', 'arilinks_scan' );
			body.append( 'nonce', cfg.scanNonce );
			if ( restart ) {
				body.append( 'restart', '1' );
			}
			fetch( cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( ! res || ! res.success ) {
						throw new Error( 'scan' );
					}
					var d = res.data;
					var pct = d.total ? Math.min( 100, Math.round( ( d.next / d.total ) * 100 ) ) : 100;
					bar.style.width = pct + '%';
					text.textContent = ( t.scanning || '%1$d / %2$d' ).replace( '%1$d', d.next ).replace( '%2$d', d.total );
					if ( d.done ) {
						window.location.href = back;
					} else {
						step( false );
					}
				} )
				.catch( function () {
					// The background job keeps going, so an automatic run fails quietly.
					if ( ! auto ) {
						text.textContent = t.scanError || 'Error';
						start.disabled = false;
					}
				} );
		}

		if ( auto ) {
			step( false );
			return;
		}
		start.addEventListener( 'click', function () {
			start.disabled = true;
			progress.hidden = false;
			bar.style.width = '0%';
			step( true );
		} );
	} );
} )();
