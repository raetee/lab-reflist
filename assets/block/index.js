/**
 * "Reference list" block: editor side. Plain JavaScript using WordPress's global packages, so there is
 * no build step. The block stores only the list slug and view slug; the server renders the HTML.
 *
 * @package LabReflist
 */
( function ( wp ) {
	'use strict';

	const el = wp.element.createElement;
	const { useEffect, useState } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, Placeholder, SelectControl, Spinner, ExternalLink } = wp.components;
	const { __, sprintf } = wp.i18n;
	const ServerSideRender = wp.serverSideRender.ServerSideRender || wp.serverSideRender;

	// One request per editor session, shared by every Reference list block on the page.
	let request = null;
	function loadLists() {
		if ( ! request ) {
			request = wp.apiFetch( { path: '/lab-reflist/v1/lists' } ).catch( ( error ) => {
				request = null;
				throw error;
			} );
		}
		return request;
	}

	function listOptions( lists, current ) {
		const options = [ { label: __( 'Choose a list…', 'lab-reflist' ), value: '' } ];
		lists.forEach( ( list ) => options.push( { label: list.title, value: list.slug } ) );
		if ( current && ! lists.some( ( list ) => list.slug === current ) ) {
			/* translators: %s: slug of a list or view that no longer exists. */
			options.push( { label: sprintf( __( '%s (not found)', 'lab-reflist' ), current ), value: current } );
		}
		return options;
	}

	function viewOptions( list, shared, current ) {
		const own = list ? list.views : [];
		const options = [ { label: __( 'Default view', 'lab-reflist' ), value: '' } ];
		own.forEach( ( view ) => options.push( { label: view.name, value: view.slug } ) );
		shared
			.filter( ( view ) => ! own.some( ( mine ) => mine.slug === view.slug ) )
			.forEach( ( view ) => {
				/* translators: %s: name of a shared view. */
				const label = sprintf( __( '%s (shared)', 'lab-reflist' ), view.name );
				options.push( { label, value: view.slug } );
			} );
		if ( current && ! options.some( ( option ) => option.value === current ) ) {
			/* translators: %s: slug of a list or view that no longer exists. */
			options.push( { label: sprintf( __( '%s (not found)', 'lab-reflist' ), current ), value: current } );
		}
		return options;
	}

	function Edit( { attributes, setAttributes } ) {
		const blockProps = useBlockProps();
		const [ data, setData ] = useState( null );
		const [ error, setError ] = useState( '' );

		useEffect( () => {
			let active = true;
			loadLists()
				.then( ( result ) => active && setData( result ) )
				.catch( ( e ) => active && setError( ( e && e.message ) || __( 'The reference lists could not be loaded.', 'lab-reflist' ) ) );
			return () => {
				active = false;
			};
		}, [] );

		const lists = data ? data.lists : [];
		const shared = data ? data.shared : [];
		const list = lists.find( ( item ) => item.slug === attributes.list );

		const listPicker = el( SelectControl, {
			label: __( 'List', 'lab-reflist' ),
			value: attributes.list,
			options: listOptions( lists, attributes.list ),
			onChange: ( value ) => setAttributes( { list: value, view: '' } ),
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );

		const viewPicker = el( SelectControl, {
			label: __( 'View', 'lab-reflist' ),
			value: attributes.view,
			options: viewOptions( list, shared, attributes.view ),
			onChange: ( value ) => setAttributes( { view: value } ),
			disabled: ! attributes.list,
			help: __( 'How the list looks. Views are set on the list\'s edit screen; shared views in Reference Lists → Settings.', 'lab-reflist' ),
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );

		let status = null;
		if ( error ) {
			status = el( 'p', { role: 'alert' }, error );
		} else if ( ! data ) {
			status = el( Spinner );
		} else if ( 0 === lists.length ) {
			status = el( 'p', null, __( 'There are no published reference lists yet. Create one under Reference Lists.', 'lab-reflist' ) );
		}

		const sidebar = el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __( 'Reference list', 'lab-reflist' ) },
				status,
				data && lists.length > 0 ? listPicker : null,
				data ? viewPicker : null,
				el( ExternalLink, { href: 'edit.php?post_type=labrl_list' }, __( 'Manage reference lists', 'lab-reflist' ) )
			)
		);

		const body = attributes.list
			? el( ServerSideRender, { block: 'lab-reflist/list', attributes } )
			: el(
				Placeholder,
				{
					icon: 'book-alt',
					label: __( 'Reference list', 'lab-reflist' ),
					instructions: __( 'Choose which list to show. You can pick one of its views in the block settings.', 'lab-reflist' ),
				},
				status,
				data && lists.length > 0 ? listPicker : null
			);

		return el( 'div', blockProps, sidebar, body );
	}

	wp.blocks.registerBlockType( 'lab-reflist/list', {
		edit: Edit,
		save: () => null,
	} );
}( window.wp ) );
