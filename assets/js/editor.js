/**
 * AriLinks panel in the block editor sidebar: keywords that link to this page
 * (with a live check of how many pages mention them), the per-page switch and
 * the page's link counts. Saves straight away through the REST API.
 */
( function ( wp ) {
	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data ) {
		return;
	}
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var C = wp.components;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! Panel ) {
		return;
	}
	var cfg = window.arilinksEditor || {};

	function path( id, check ) {
		return '/arilinks/v1/editor/' + id + ( check !== undefined ? '?check=' + encodeURIComponent( check ) : '' );
	}

	function AriLinksPanel() {
		var postId = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostId();
		}, [] );
		var s = useState( null );
		var state = s[ 0 ];
		var setState = s[ 1 ];
		var k = useState( '' );
		var keywords = k[ 0 ];
		var setKeywords = k[ 1 ];
		var b = useState( false );
		var busy = b[ 0 ];
		var setBusy = b[ 1 ];
		var m = useState( '' );
		var message = m[ 0 ];
		var setMessage = m[ 1 ];
		var timer = useRef( null );
		var seq = useRef( 0 );

		useEffect(
			function () {
				if ( ! postId ) {
					return;
				}
				wp.apiFetch( { path: path( postId ) } ).then( function ( d ) {
					setState( d );
					setKeywords( d.keywords || '' );
				} ).catch( function () {} );
			},
			[ postId ]
		);

		function check( value ) {
			setKeywords( value );
			setMessage( '' );
			clearTimeout( timer.current );
			timer.current = setTimeout( function () {
				var mine = ++seq.current;
				wp.apiFetch( { path: path( postId, value ) } ).then( function ( d ) {
					if ( mine === seq.current ) {
						setState( function ( prev ) {
							return Object.assign( {}, prev, { reach: d.reach, sample: d.sample, duplicates: d.duplicates, generic: d.generic } );
						} );
					}
				} ).catch( function () {} );
			}, 500 );
		}

		function save( data, done ) {
			setBusy( true );
			wp.apiFetch( { path: path( postId ), method: 'POST', data: data } )
				.then( function ( d ) {
					setState( d );
					if ( undefined !== data.keywords ) {
						setKeywords( d.keywords || '' );
					}
					setMessage( done );
				} )
				.catch( function ( e ) {
					setMessage( ( e && e.message ) || __( 'Could not save.', 'arilinks' ) );
				} )
				.then( function () {
					setBusy( false );
				} );
		}

		if ( ! state ) {
			return el( Panel, { name: 'arilinks-panel', title: 'AriLinks', className: 'arilinks-panel' }, el( C.Spinner ) );
		}

		var children = [];

		if ( state.canKeywords ) {
			children.push(
				el( C.TextareaControl, {
					key: 'kw',
					label: __( 'Keywords that link here', 'arilinks' ),
					help: __( 'One per line. Where these words appear on other pages, visitors see a link to this page.', 'arilinks' ),
					value: keywords,
					rows: 3,
					onChange: check,
				} )
			);
			if ( keywords.trim() && null !== state.reach && undefined !== state.reach ) {
				children.push(
					el(
						'p',
						{ key: 'reach', className: state.reach ? 'arilinks-panel__ok' : 'arilinks-panel__warn' },
						state.reach
							? sprintf( _n( 'Mentioned on %d other page.', 'Mentioned on %d other pages.', state.reach, 'arilinks' ), state.reach )
							: __( 'Not found on any other published page yet, so no link would appear. Use the words you really write.', 'arilinks' )
					)
				);
				if ( state.sample && state.sample.length ) {
					children.push(
						el(
							'ul',
							{ key: 'sample', className: 'arilinks-panel__list' },
							state.sample.map( function ( p, i ) {
								return el( 'li', { key: i }, el( 'a', { href: p.url, target: '_blank', rel: 'noopener noreferrer' }, p.title ) );
							} )
						)
					);
				}
			}
			if ( state.generic ) {
				children.push( el( 'p', { key: 'gen', className: 'arilinks-panel__warn' }, __( 'Very common word: it would link almost everywhere. A longer phrase works better.', 'arilinks' ) ) );
			}
			( state.duplicates || [] ).forEach( function ( kw, i ) {
				children.push(
					el( 'p', { key: 'dup' + i, className: 'arilinks-panel__warn' }, sprintf( __( 'Another page already uses "%s" in this language. Only the older link appears.', 'arilinks' ), kw ) )
				);
			} );
			children.push(
				el(
					C.Button,
					{
						key: 'save',
						className: 'arilinks-panel__save',
						variant: 'secondary',
						isBusy: busy,
						disabled: busy || keywords === ( state.keywords || '' ),
						onClick: function () {
							save( { keywords: keywords }, __( 'Keywords saved.', 'arilinks' ) );
						},
					},
					__( 'Save keywords', 'arilinks' )
				)
			);
			if ( ! state.published && keywords.trim() ) {
				children.push( el( 'p', { key: 'pub', className: 'arilinks-panel__muted' }, __( 'Links to this page start when it is published.', 'arilinks' ) ) );
			}
			if ( state.others && state.others.length ) {
				children.push(
					el(
						'p',
						{ key: 'others', className: 'arilinks-panel__muted' },
						__( 'Also linking here:', 'arilinks' ) + ' ',
						state.others.map( function ( o, i ) {
							var label = ( i ? ', ' : '' ) + o.keyword;
							return o.url ? el( 'a', { key: i, href: o.url }, label ) : el( 'span', { key: i }, label );
						} )
					)
				);
			}
		}

		if ( state.enabled ) {
			children.push(
				el( C.CheckboxControl, {
					key: 'off',
					label: __( 'Do not add automatic links on this page', 'arilinks' ),
					checked: !! state.off,
					disabled: busy,
					onChange: function ( v ) {
						save( { off: v }, v ? __( 'Automatic links are off for this page.', 'arilinks' ) : __( 'Automatic links are on for this page.', 'arilinks' ) );
					},
				} )
			);
		}

		if ( state.counts ) {
			children.push(
				el(
					'p',
					{ key: 'counts', className: 'arilinks-panel__muted' },
					sprintf( __( 'Links in: %1$d · Links out: %2$d (%3$d automatic) · External: %4$d', 'arilinks' ), state.counts.in, state.counts.out, state.counts.auto, state.counts.ext )
				)
			);
			if ( 0 === state.counts.in ) {
				children.push( el( 'p', { key: 'orphan', className: 'arilinks-panel__warn' }, __( 'No other page links here yet. Add a keyword that other pages use.', 'arilinks' ) ) );
			}
		}

		if ( message ) {
			children.push( el( 'p', { key: 'msg', className: 'arilinks-panel__msg', role: 'status' }, message ) );
		}
		if ( cfg.adminUrl ) {
			children.push( el( 'p', { key: 'all' }, el( 'a', { href: cfg.adminUrl }, __( 'All links', 'arilinks' ) ) ) );
		}

		return el( Panel, { name: 'arilinks-panel', title: 'AriLinks', className: 'arilinks-panel' }, children );
	}

	wp.plugins.registerPlugin( 'arilinks', { render: AriLinksPanel, icon: null } );
} )( window.wp );
