( function () {
	'use strict';

	const { registerPlugin } = wp.plugins;
	const { PluginSidebar, store: editorStore } = wp.editor;
	const { store: blockEditorStore } = wp.blockEditor;
	const { Button, Notice, PanelBody } = wp.components;
	const { select, dispatch, useSelect } = wp.data;
	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { create, insert, toHTMLString, RichTextData } = wp.richText;
	const { sprintf } = wp.i18n;
	const settings = window.zwLanguageTool;
	const strings = settings.strings;

	const API_URL = 'https://api.languagetool.org/v2/check';
	const SOURCE = 'languagetool';
	const annotations = () => dispatch( 'core/annotations' );

	// The newsroom's word list. A word in lower case may also start with a capital.
	const accepted = new Set();
	const accept = ( word ) => {
		accepted.add( word );
		if ( word === word.toLowerCase() ) {
			accepted.add( word.charAt( 0 ).toUpperCase() + word.slice( 1 ) );
		}
	};
	settings.words.forEach( accept );

	// Only a one-word spelling mistake can go on the word list.
	const listable = ( type, word ) => type === 'misspelling' && /^\S+$/.test( word );

	// Spaces are invisible on a button: show them as a count.
	const visible = ( text ) => ( text.trim() || ! text ? text : ( text.length === 1 ? strings.space : sprintf( strings.spaces, text.length ) ) );

	// LanguageTool's issue types, in the order the sidebar shows them.
	const TYPES = strings.types;

	// Every rich-text field of every block, with where each field starts in the checked text.
	function collectText() {
		const editor = select( blockEditorStore );
		const parts = [];
		let text = '';
		editor.getClientIdsWithDescendants().forEach( ( clientId ) => {
			const block = editor.getBlock( clientId );
			const type = wp.blocks.getBlockType( block.name );
			Object.entries( ( type && type.attributes ) || {} ).forEach( ( [ key, schema ] ) => {
				const value = block.attributes[ key ];
				const plain = schema.type === 'rich-text' && value ? create( { html: value } ).text : '';
				if ( plain.trim() ) {
					text += ( text ? '\n\n' : '' );
					parts.push( { clientId, key, offset: text.length, length: plain.length } );
					text += plain;
				}
			} );
		} );
		return { text, parts };
	}

	// Group the issues by type, and within a type the same word with the same rule.
	function group( text, parts, matches, run ) {
		const groups = {};
		matches.forEach( ( match, i ) => {
			const part = parts.find( ( p ) => match.offset >= p.offset && match.offset + match.length <= p.offset + p.length );
			const type = TYPES[ match.rule && match.rule.issueType ] ? match.rule.issueType : 'other';
			const word = text.slice( match.offset, match.offset + match.length );
			if ( listable( type, word ) && accepted.has( word ) ) {
				return;
			}
			// One row: the same word with the same rule and the same explanation.
			const id = type + ':' + word + ':' + ( match.rule ? match.rule.id : '' ) + ':' + match.message;
			const occurrence = part && {
				annotation: SOURCE + '-' + run + '-' + i,
				clientId: part.clientId,
				key: part.key,
				start: match.offset - part.offset,
				end: match.offset - part.offset + match.length,
				// The characters right before and after. If they changed, for example because someone
				// already fixed it by hand, the issue leaves the text alone.
				around: [
					match.offset > part.offset ? text[ match.offset - 1 ] : '',
					text.slice( match.offset + match.length, part.offset + part.length ).charAt( 0 ),
				],
			};
			groups[ type ] = groups[ type ] || {};
			const row = groups[ type ][ id ] || ( groups[ type ][ id ] = {
				id,
				type,
				word,
				message: type === 'misspelling' ? '' : match.message,
				replacements: ( match.replacements || [] ).slice( 0, 3 ).map( ( r ) => r.value ),
				occurrences: [],
			} );
			if ( occurrence ) {
				row.occurrences.push( occurrence );
			}
		} );
		return groups;
	}

	// Where the word is now: the annotation moves along as someone types. Null when it is no longer
	// exactly there; then the issue can no longer select or replace anything.
	function currentRange( o, word ) {
		const live = select( 'core/annotations' ).__experimentalGetAnnotationsForRichText( o.clientId, o.key ).find( ( a ) => a.id === o.annotation );
		const value = live && ( select( blockEditorStore ).getBlockAttributes( o.clientId ) || {} )[ o.key ];
		const record = value && create( { html: value } );
		if ( ! record || record.text.slice( live.start, live.end ) !== word ) {
			return null;
		}
		if ( ( record.text[ live.start - 1 ] || '' ) !== o.around[ 0 ] || record.text.charAt( live.end ) !== o.around[ 1 ] ) {
			return null;
		}
		return { start: live.start, end: live.end, record, value };
	}

	const formatKey = ( formats ) => JSON.stringify( formats || [] );

	// Replace the word in the right field of the right block, keeping formatting and undo.
	function replace( o, word, replacement ) {
		const range = currentRange( o, word );
		if ( ! range ) {
			return false;
		}
		const { start, end, record, value } = range;
		// Only the part that differs, so a link or formatting around the rest stays.
		let from = 0;
		while ( from < word.length && from < replacement.length && word[ from ] === replacement[ from ] ) {
			from++;
		}
		let to = 0;
		while ( to < word.length - from && to < replacement.length - from && word[ word.length - 1 - to ] === replacement[ replacement.length - 1 - to ] ) {
			to++;
		}
		// Does the changed part cross different formatting, such as half a link? Then not.
		// Array.from, because unformatted positions are holes in the list that map() skips.
		const changed = Array.from( record.formats.slice( start + from, end - to ), formatKey );
		if ( changed.some( ( key ) => key !== changed[ 0 ] ) ) {
			return false;
		}
		// Only removing, and that is a whole link or other formatted run? Then not either.
		const removed = replacement.length - to === from && changed.length && changed[ 0 ] !== '[]';
		if ( removed && formatKey( record.formats[ start + from - 1 ] ) !== changed[ 0 ] && formatKey( record.formats[ end - to ] ) !== changed[ 0 ] ) {
			return false;
		}
		const piece = create( { text: replacement.slice( from, replacement.length - to ) } );
		// The formatting of what is replaced; when only adding, that of the letter before.
		const format = record.formats[ changed.length ? start + from : start + Math.max( from - 1, 0 ) ];
		if ( format ) {
			piece.formats = Array.from( { length: piece.text.length }, () => format );
		}
		const next = insert( record, piece, start + from, end - to );
		dispatch( blockEditorStore ).updateBlockAttributes( o.clientId, {
			[ o.key ]: typeof value === 'string' ? toHTMLString( { value: next } ) : new RichTextData( next ),
		} );
		dispatch( blockEditorStore ).__unstableMarkLastChangeAsPersistent();
		// Annotations further on in the same field move along.
		const shift = replacement.length - word.length;
		select( 'core/annotations' ).__experimentalGetAnnotationsForRichText( o.clientId, o.key )
			.filter( ( a ) => a.source === SOURCE && a.start >= end )
			.forEach( ( a ) => annotations().__experimentalUpdateAnnotationRange( a.id, a.start + shift, a.end + shift ) );
		return true;
	}

	function Row( { row, onDone, onAdd, onPartial } ) {
		const [ next, setNext ] = useState( 0 );
		const [ saving, setSaving ] = useState( false );
		const located = row.occurrences.length > 0;

		function add() {
			setSaving( true );
			onAdd( row.word ).catch( () => setSaving( false ) );
		}

		function show() {
			const o = row.occurrences[ next % row.occurrences.length ];
			setNext( next + 1 );
			const range = currentRange( o, row.word );
			if ( ! range ) {
				onPartial( row, [] );
				return;
			}
			const { start, end } = range;
			dispatch( blockEditorStore ).selectBlock( o.clientId );
			// Only after the block has focus, or the editor puts the caret back at the start. When the block
			// was already selected, the editor does not focus it and the caret stays in the sidebar.
			window.requestAnimationFrame( () => {
				const canvas = document.querySelector( 'iframe[name="editor-canvas"]' );
				const node = ( canvas ? canvas.contentDocument : document ).getElementById( 'block-' + o.clientId );
				if ( node ) {
					node.focus();
				}
				dispatch( blockEditorStore ).selectionChange( o.clientId, o.key, start, end );
			} );
		}

		function apply( replacement ) {
			// Back to front, so earlier places in the same field do not move.
			const done = row.occurrences.slice().reverse().filter( ( o ) => replace( o, row.word, replacement ) );
			if ( done.length < row.occurrences.length ) {
				onPartial( row, done );
			} else {
				onDone( row );
			}
		}

		return el( 'div', { className: 'ltc-row' },
			el( 'div', null,
				located
					? el( Button, { variant: 'link', onClick: show, label: sprintf( strings.show, visible( row.word ) ), showTooltip: false }, visible( row.word ) )
					: el( 'span', null, visible( row.word ) ),
				row.occurrences.length > 1 && el( 'span', { className: 'ltc-times' }, ' ' + row.occurrences.length + '×' )
			),
			row.message && el( 'p', { className: 'ltc-message' }, row.message ),
			el( 'div', { className: 'ltc-actions' },
				row.replacements.map( ( replacement, i ) => el( Button, {
					key: i,
					size: 'compact',
					variant: i === 0 ? 'secondary' : 'tertiary',
					disabled: ! located,
					accessibleWhenDisabled: true,
					label: sprintf( strings.replace, visible( row.word ), visible( replacement ) ),
					showTooltip: false,
					onClick: () => apply( replacement ),
				}, visible( replacement ) || strings.remove ) ),
				el( Button, { size: 'compact', variant: 'tertiary', onClick: () => onDone( row ) }, strings.ignore )
			),
			settings.canAdd && listable( row.type, row.word ) && el( 'div', { className: 'ltc-add' }, el( Button, {
				variant: 'link',
				isBusy: saving,
				disabled: saving,
				accessibleWhenDisabled: true,
				onClick: add,
			}, strings.add ) )
		);
	}

	function LanguageToolPanel() {
		const [ state, setState ] = useState( { status: 'idle' } );
		const hasText = useSelect( ( s ) => !! s( editorStore ).getEditedPostContent().replace( /<[^>]*>/g, '' ).trim(), [] );

		async function check() {
			setState( { status: 'busy' } );
			const { text, parts } = collectText();
			if ( ! text ) {
				setState( { status: 'error', message: strings.noText } );
				return;
			}
			try {
				const response = await fetch( API_URL, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: new URLSearchParams( { text, language: 'auto' } ),
				} );
				if ( ! response.ok ) {
					throw new Error( response.status === 429 ? strings.tooMany : sprintf( strings.failed, response.status ) );
				}
				const data = await response.json();
				// Blocks may have changed meanwhile, even with the same text (a paragraph became a heading).
				const current = collectText();
				if ( current.text !== text ) {
					throw new Error( strings.changed );
				}
				const groups = group( text, current.parts, data.matches || [], Date.now() );
				const code = ( ( data.language && data.language.detectedLanguage && data.language.detectedLanguage.code ) || settings.language ).split( '-' )[ 0 ];
				setState( {
					status: 'done',
					groups,
					language: code === settings.language ? '' : new Intl.DisplayNames( [ settings.language ], { type: 'language' } ).of( code ),
					time: new Date().toLocaleTimeString( settings.language, { hour: '2-digit', minute: '2-digit' } ),
				} );
			} catch ( error ) {
				setState( { status: 'error', message: error instanceof TypeError ? strings.offline : error.message } );
			}
		}

		// Handled issues: out of the list and out of the text.
		function drop( test ) {
			setState( ( old ) => {
				if ( ! old.groups ) {
					return old;
				}
				const groups = {};
				Object.entries( old.groups ).forEach( ( [ type, rows ] ) => {
					const rest = Object.values( rows ).filter( ( r ) => ! test( r ) );
					if ( rest.length ) {
						groups[ type ] = Object.fromEntries( rest.map( ( r ) => [ r.id, r ] ) );
					}
				} );
				return { ...old, groups };
			} );
		}

		// The wavy lines follow the list: a new issue gets one once, a handled one loses it.
		// When the editor drops one because the word is gone, it does not come back.
		const added = useRef( new Set() );
		useEffect( () => {
			const want = new Map( Object.values( state.groups || {} ).flatMap( Object.values ).flatMap( ( r ) => r.occurrences.map( ( o ) => [ o.annotation, o ] ) ) );
			select( 'core/annotations' ).__experimentalGetAnnotations()
				.filter( ( a ) => a.source === SOURCE && ! want.has( a.id ) )
				.forEach( ( a ) => annotations().__experimentalRemoveAnnotation( a.id ) );
			want.forEach( ( o, id ) => {
				if ( added.current.has( id ) ) {
					return;
				}
				added.current.add( id );
				annotations().__experimentalAddAnnotation( {
					id,
					source: SOURCE,
					blockClientId: o.clientId,
					richTextIdentifier: o.key,
					range: { start: o.start, end: o.end },
				} );
			} );
		}, [ state.groups ] );

		// Sidebar closed: no wavy lines without a list.
		useEffect( () => () => annotations().__experimentalRemoveAnnotationsBySource( SOURCE ), [] );

		// Not everything worked: the fixed places leave the issue, the rest stays with a warning.
		function settle( row, done ) {
			setState( ( old ) => {
				const rows = old.groups && old.groups[ row.type ];
				if ( ! rows || ! rows[ row.id ] ) {
					return { ...old, stale: true };
				}
				const occurrences = rows[ row.id ].occurrences.filter( ( o ) => ! done.includes( o ) );
				return { ...old, stale: true, groups: { ...old.groups, [ row.type ]: { ...rows, [ row.id ]: { ...rows[ row.id ], occurrences } } } };
			} );
		}

		// On the word list: other issues the word now covers go too.
		async function addWord( word ) {
			try {
				if ( ! await wp.apiFetch( { path: '/wp-abilities/v1/abilities/' + settings.ability + '/run', method: 'POST', data: { input: { word } } } ) ) {
					throw new Error();
				}
			} catch ( error ) {
				setState( ( old ) => ( { ...old, addError: true } ) );
				throw error;
			}
			accept( word );
			setState( ( old ) => ( { ...old, addError: false } ) );
			drop( ( r ) => listable( r.type, r.word ) && accepted.has( r.word ) );
		}

		const busy = state.status === 'busy';
		const rows = state.groups ? Object.values( state.groups ).reduce( ( n, g ) => n + Object.keys( g ).length, 0 ) : 0;

		return el( Fragment, null,
			el( PanelBody, null,
				state.status === 'idle' && el( 'p', null, hasText ? strings.intro : strings.empty ),
				state.status === 'done' && ! rows && ! state.stale && el( Notice, { status: 'success', isDismissible: false }, strings.clean ),
				state.stale && el( Notice, { status: 'warning', isDismissible: false }, strings.stale ),
				state.language && el( Notice, { status: 'warning', isDismissible: false }, sprintf( strings.language, state.language ) ),
				state.status === 'error' && el( Notice, { status: 'error', isDismissible: false }, state.message ),
				state.addError && el( Notice, { status: 'error', isDismissible: false }, strings.notAdded ),
				el( Button, {
					variant: state.status === 'idle' ? 'primary' : 'secondary',
					__next40pxDefaultSize: true,
					style: { width: '100%', justifyContent: 'center' },
					isBusy: busy,
					disabled: busy || ! hasText,
					accessibleWhenDisabled: true,
					onClick: check,
				}, busy ? strings.busy : ( state.status === 'idle' ? strings.check : strings.again ) ),
				state.time && el( 'p', { className: 'ltc-time' }, sprintf( strings.checked, state.time ) )
			),
			state.groups && Object.keys( TYPES ).filter( ( type ) => state.groups[ type ] ).map( ( type, i ) => el( PanelBody, {
				key: type,
				title: TYPES[ type ] + ' (' + Object.keys( state.groups[ type ] ).length + ')',
				initialOpen: i === 0,
			}, Object.values( state.groups[ type ] ).map( ( row ) => el( Row, {
				key: row.id,
				row,
				onDone: ( done ) => drop( ( r ) => r.id === done.id ),
				onAdd: addWord,
				onPartial: settle,
			} ) ) ) )
		);
	}

	registerPlugin( 'zw-languagetool', {
		render: function () {
			return el( PluginSidebar, {
				name: 'zw-languagetool',
				title: 'LanguageTool',
				icon: 'editor-spellcheck',
				className: 'ltc-sidebar',
				// A header of its own leaves out the star that unpins the icon, like WordPress's Notes sidebar.
				header: settings.pinned ? el( 'h2', { className: 'interface-complementary-area-header__title' }, 'LanguageTool' ) : undefined,
			}, el( LanguageToolPanel ) );
		},
	} );

	// With the setting on, the icon is pinned again for editors who unpinned it before,
	// now and whenever the saved preferences change.
	if ( settings.pinned ) {
		const pin = function () {
			if ( ! select( 'core/interface' ).isItemPinned( 'core', 'zw-languagetool/zw-languagetool' ) ) {
				dispatch( 'core/interface' ).pinItem( 'core', 'zw-languagetool/zw-languagetool' );
			}
		};
		pin();
		wp.data.subscribe( pin, 'core/preferences' );
	}
} )();
