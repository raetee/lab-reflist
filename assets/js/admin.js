/**
 * Lab Reflist admin screens: copy shortcode, slug suggestion, query helper and "Test query" preview.
 * Plain JavaScript using wp.apiFetch (which adds the REST nonce) and wp.i18n. No build step.
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const $ = ( id ) => document.getElementById( id );

	function el( tag, attrs, children ) {
		const node = document.createElement( tag );
		Object.entries( attrs || {} ).forEach( ( [ k, v ] ) => {
			if ( 'text' === k ) {
				node.textContent = v;
			} else if ( 'html' === k ) {
				node.innerHTML = v; // Only used for HTML escaped by the server.
			} else {
				node.setAttribute( k, v );
			}
		} );
		( children || [] ).forEach( ( c ) => c && node.appendChild( c ) );
		return node;
	}

	function messages( container, list, type ) {
		( list || [] ).forEach( ( text ) => {
			container.appendChild( el( 'div', { class: 'notice inline notice-' + type }, [ el( 'p', { text } ) ] ) );
		} );
	}

	/* Copy shortcode buttons. */
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.labrl-copy' );
		if ( ! button ) {
			return;
		}
		const done = () => {
			const label = button.textContent;
			button.textContent = __( 'Copied', 'lab-reflist' );
			wp.a11y.speak( __( 'Shortcode copied to the clipboard.', 'lab-reflist' ) );
			setTimeout( () => ( button.textContent = label ), 1500 );
		};
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( button.dataset.copy ).then( done );
		}
	} );

	/* Slug: suggest from the title until the user edits the slug; warn when a published slug changes. */
	const slug = $( 'labrl-slug' );
	const title = $( 'title' );
	if ( slug ) {
		let touched = '' !== slug.value;
		const toSlug = ( text ) =>
			text
				.normalize( 'NFD' )
				.replace( /[̀-ͯ]/g, '' )
				.toLowerCase()
				.replace( /[^a-z0-9]+/g, '-' )
				.replace( /^-+|-+$/g, '' )
				.slice( 0, 60 );
		if ( title ) {
			if ( ! touched && '' !== title.value ) {
				slug.value = toSlug( title.value );
			}
			title.addEventListener( 'input', () => {
				if ( ! touched ) {
					slug.value = toSlug( title.value );
				}
			} );
		}
		slug.addEventListener( 'input', () => {
			touched = true;
			const original = slug.dataset.original;
			$( 'labrl-slug-warning' ).hidden = ! original || slug.value === original;
		} );
		slug.addEventListener( 'change', () => {
			slug.value = toSlug( slug.value );
		} );
	}

	/* Collects the labrl[...] fields of the edit form into a plain object. */
	function collectSettings() {
		const form = $( 'post' );
		const out = {};
		new FormData( form ).forEach( ( value, name ) => {
			const m = name.match( /^labrl\[([a-z_]+)\](\[\])?$/ );
			if ( ! m ) {
				return;
			}
			if ( m[ 2 ] ) {
				( out[ m[ 1 ] ] = out[ m[ 1 ] ] || [] ).push( value );
			} else {
				out[ m[ 1 ] ] = value;
			}
		} );
		if ( ! out.exclude_types ) {
			out.exclude_types = [];
		}
		return out;
	}

	/* Query helper. */
	const build = $( 'labrl-qh-build' );
	if ( build ) {
		build.addEventListener( 'click', () => {
			const fields = {};
			document.querySelectorAll( '[data-qh]' ).forEach( ( input ) => {
				fields[ input.dataset.qh ] = input.value;
			} );
			build.disabled = true;
			wp.apiFetch( {
				path: '/lab-reflist/v1/build-query',
				method: 'POST',
				data: { source: $( 'labrl-source' ).value, fields },
			} )
				.then( ( res ) => {
					$( 'labrl-qh-result' ).hidden = false;
					$( 'labrl-qh-output' ).value = res.query;
					$( 'labrl-qh-output' ).dataset.year = res.year_from || '';
					const box = $( 'labrl-qh-warnings' );
					box.textContent = '';
					messages( box, res.warnings, 'warning' );
					$( 'labrl-qh-insert' ).disabled = '' === res.query;
				} )
				.catch( ( err ) => window.alert( err.message ) )
				.finally( () => ( build.disabled = false ) );
		} );

		$( 'labrl-qh-insert' ).addEventListener( 'click', () => {
			const query = $( 'labrl-query' );
			const suggestion = $( 'labrl-qh-output' ).value;
			if (
				'' !== query.value.trim() &&
				query.value.trim() !== suggestion &&
				! window.confirm( __( 'Replace the current query with the suggested one?', 'lab-reflist' ) )
			) {
				return;
			}
			query.value = suggestion;
			const year = $( 'labrl-qh-output' ).dataset.year;
			if ( year && '' === $( 'labrl-year-from' ).value ) {
				$( 'labrl-year-from' ).value = year;
			}
			query.focus();
		} );
	}

	/* Test query preview. */
	const test = $( 'labrl-test' );
	if ( test ) {
		const out = $( 'labrl-preview' );
		const spinner = $( 'labrl-test-spinner' );

		test.addEventListener( 'click', () => {
			test.disabled = true;
			spinner.classList.add( 'is-active' );
			out.textContent = '';
			out.appendChild( el( 'p', { text: __( 'Searching… Europe PMC can take up to half a minute.', 'lab-reflist' ) } ) );

			wp.apiFetch( {
				path: '/lab-reflist/v1/preview',
				method: 'POST',
				data: { post_id: parseInt( test.dataset.post, 10 ) || 0, settings: collectSettings() },
			} )
				.then( render )
				.catch( ( err ) => {
					out.textContent = '';
					messages( out, [ err.message || __( 'The test failed.', 'lab-reflist' ) ], 'error' );
				} )
				.finally( () => {
					test.disabled = false;
					spinner.classList.remove( 'is-active' );
				} );
		} );

		function render( res ) {
			out.textContent = '';
			const s = res.stats;
			const summary = [
				sprintf(
					/* translators: 1: number of hits, 2: database name. */
					_n( '%1$s hit reported by %2$s.', '%1$s hits reported by %2$s.', res.total_hits, 'lab-reflist' ),
					res.total_hits.toLocaleString(),
					res.source
				),
				sprintf(
					/* translators: %s: number of references. */
					_n( '%s reference in the list after filters.', '%s references in the list after filters.', res.count, 'lab-reflist' ),
					res.count.toLocaleString()
				),
			];
			const removed = [];
			if ( s.excluded_ids ) {
				/* translators: %d: count. */
				removed.push( sprintf( __( '%d always-excluded', 'lab-reflist' ), s.excluded_ids ) );
			}
			if ( s.excluded_types ) {
				/* translators: %d: count. */
				removed.push( sprintf( __( '%d by publication type', 'lab-reflist' ), s.excluded_types ) );
			}
			if ( s.duplicates ) {
				/* translators: %d: count. */
				removed.push( sprintf( __( '%d duplicates or published preprints', 'lab-reflist' ), s.duplicates ) );
			}
			if ( s.capped ) {
				/* translators: %d: count. */
				removed.push( sprintf( __( '%d over the maximum', 'lab-reflist' ), s.capped ) );
			}
			if ( s.included ) {
				/* translators: %d: count. */
				removed.push( sprintf( __( '%d added by "Always include"', 'lab-reflist' ), s.included ) );
			}
			if ( removed.length ) {
				/* translators: %s: comma-separated list of counts. */
				summary.push( sprintf( __( 'Changes: %s.', 'lab-reflist' ), removed.join( ', ' ) ) );
			}
			if ( res.diff ) {
				summary.push(
					sprintf(
						/* translators: 1: new count, 2: removed count. */
						__( 'Compared with the saved results: %1$d new, %2$d no longer matched.', 'lab-reflist' ),
						res.diff.new,
						res.diff.removed
					)
				);
			}
			out.appendChild( el( 'p', { class: 'labrl-summary', text: summary.join( ' ' ) } ) );

			messages( out, res.warnings, 'warning' );

			if ( res.diff && res.diff.removed_titles.length ) {
				const details = el( 'details', {}, [ el( 'summary', { text: __( 'No longer matched', 'lab-reflist' ) } ) ] );
				const ul = el( 'ul' );
				res.diff.removed_titles.forEach( ( t ) => ul.appendChild( el( 'li', { text: t } ) ) );
				details.appendChild( ul );
				out.appendChild( details );
			}

			out.appendChild(
				el( 'p', {}, [
					el( 'a', {
						href: res.web_url,
						target: '_blank',
						rel: 'noopener',
						/* translators: %s: database name. */
						text: sprintf( __( 'Open this search on %s', 'lab-reflist' ), res.source ),
					} ),
				] )
			);

			if ( ! res.items.length ) {
				out.appendChild( el( 'p', { text: __( 'No results.', 'lab-reflist' ) } ) );
				return;
			}
			if ( res.shown < res.count ) {
				/* translators: 1: shown, 2: total. */
				out.appendChild( el( 'h3', { text: sprintf( __( 'First %1$d of %2$d', 'lab-reflist' ), res.shown, res.count ) } ) );
			}
			const list = el( 'ol', { class: 'labrl-preview__list' } );
			res.items.forEach( ( item ) => {
				const li = el( 'li', { class: item.is_new ? 'labrl-preview__item is-new' : 'labrl-preview__item' } );
				if ( item.is_new ) {
					li.appendChild( el( 'span', { class: 'labrl-badge labrl-badge--ok', text: __( 'New', 'lab-reflist' ) } ) );
					li.appendChild( document.createTextNode( ' ' ) );
				}
				li.appendChild( el( 'span', { html: item.html } ) );
				if ( item.exclude ) {
					const button = el( 'button', {
						type: 'button',
						class: 'button button-small labrl-exclude',
						/* translators: %s: article title. */
						'aria-label': sprintf( __( 'Exclude %s', 'lab-reflist' ), item.title ),
						text: __( 'Exclude', 'lab-reflist' ),
					} );
					button.addEventListener( 'click', () => exclude( item, li, button ) );
					li.appendChild( document.createTextNode( ' ' ) );
					li.appendChild( button );
				}
				list.appendChild( li );
			} );
			out.appendChild( list );
		}

		function exclude( item, li, button ) {
			const box = $( 'labrl-exclude' );
			const comment = item.title.length > 60 ? item.title.slice( 0, 57 ) + '...' : item.title;
			const line = item.exclude + '  # ' + comment.replace( /[\r\n]+/g, ' ' );
			box.value = ( box.value.trim() ? box.value.replace( /\s+$/, '' ) + '\n' : '' ) + line;
			li.classList.add( 'is-excluded' );
			button.disabled = true;
			button.textContent = __( 'Excluded (save to keep)', 'lab-reflist' );
		}
	}

	/* Refresh now (edit screen), and the automatic refresh straight after saving. */
	function refreshList( postId, trigger ) {
		return wp.apiFetch( {
			path: '/lab-reflist/v1/lists/' + postId + '/refresh',
			method: 'POST',
			data: { trigger },
		} );
	}

	const refreshButton = $( 'labrl-refresh-now' );
	if ( refreshButton ) {
		const spinner = $( 'labrl-refresh-spinner' );
		const box = $( 'labrl-refresh-message' );
		const run = ( trigger ) => {
			refreshButton.disabled = true;
			spinner.classList.add( 'is-active' );
			box.textContent = '';
			box.appendChild(
				el( 'p', {
					text: 'save' === trigger
						? __( 'Fetching the list from the database… This can take up to half a minute.', 'lab-reflist' )
						: __( 'Refreshing… This can take up to half a minute.', 'lab-reflist' ),
				} )
			);
			refreshList( refreshButton.dataset.post, trigger )
				.then( ( res ) => {
					box.textContent = '';
					if ( res.panel ) {
						$( 'labrl-status-panel' ).innerHTML = res.panel; // Escaped by the server.
					}
					if ( 'ok' === res.state ) {
						/* translators: %s: number of references. */
						messages( box, [ sprintf( _n( 'Done: %s reference stored.', 'Done: %s references stored.', res.count, 'lab-reflist' ), res.count.toLocaleString() ) ], 'success' );
					} else {
						const kept = res.kept ? ' ' + __( 'The previous results are still shown on the site.', 'lab-reflist' ) : '';
						messages( box, [ res.message + kept ], 'busy' === res.state ? 'info' : 'error' );
					}
				} )
				.catch( ( err ) => {
					box.textContent = '';
					messages( box, [ ( err.message || __( 'The refresh failed.', 'lab-reflist' ) ) + ' ' + __( 'It will be tried again in the background.', 'lab-reflist' ) ], 'error' );
				} )
				.finally( () => {
					refreshButton.disabled = false;
					spinner.classList.remove( 'is-active' );
				} );
		};
		refreshButton.addEventListener( 'click', () => run( 'manual' ) );
		if ( '1' === refreshButton.dataset.auto ) {
			run( 'save' );
		}
	}
} )();
