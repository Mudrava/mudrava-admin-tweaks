/**
 * Admin Tweaks settings behavior.
 *
 * Handles live search, per tab AJAX save, media pickers, force logout and
 * test email. All dynamic feedback is rendered with textContent.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks
 */
( function () {
	'use strict';

	const cfg = () => window.mudravaAdminTweaksAdmin || window.mdkitAdmin || {};

	function initSearch() {
		const input = document.getElementById( 'mdkit-at-search' );
		const tabNav = document.querySelector( '.mdkit-tabs' );
		const panels = document.querySelectorAll( '.mdkit-tab-panel' );
		const noResult = document.getElementById( 'mdkit-at-no-results' );

		if ( ! input ) return;

		let savedTab = 'general';
		const active = tabNav ? tabNav.querySelector( '.mdkit-tabs__item--active' ) : null;
		if ( active && active.dataset.tab ) savedTab = active.dataset.tab;

		input.addEventListener( 'input', function () {
			const query = this.value.trim().toLowerCase();
			clearHighlights();

			if ( ! query ) {
				if ( tabNav ) tabNav.style.display = '';
				panels.forEach( panel => {
					panel.hidden = panel.id !== 'mdkit-panel-' + savedTab;
				} );
				document.querySelectorAll( '.mdkit-at-item' ).forEach( item => {
					item.classList.remove( 'mdkit-at-hidden' );
				} );
				document.querySelectorAll( '.mdkit-card' ).forEach( card => {
					card.style.display = '';
				} );
				document.querySelectorAll( '.mdkit-at-save' ).forEach( button => {
					button.style.display = '';
					if ( button.parentElement ) button.parentElement.style.display = '';
				} );
				if ( noResult ) noResult.hidden = true;
				return;
			}

			if ( tabNav ) tabNav.style.display = 'none';
			panels.forEach( panel => {
				panel.hidden = false;
			} );

			let found = 0;
			document.querySelectorAll( '.mdkit-at-item' ).forEach( item => {
				const keywords = ( item.dataset.keywords || '' ).toLowerCase();
				const text = item.textContent.toLowerCase();
				const match = keywords.includes( query ) || text.includes( query );
				item.classList.toggle( 'mdkit-at-hidden', ! match );
				if ( match ) {
					found++;
					highlightText( item, query );
				}
			} );

			document.querySelectorAll( '.mdkit-card' ).forEach( card => {
				const visible = card.querySelectorAll( '.mdkit-at-item:not(.mdkit-at-hidden)' );
				card.style.display = visible.length ? '' : 'none';
			} );

			panels.forEach( panel => {
				const hasVisible = panel.querySelector( '.mdkit-at-item:not(.mdkit-at-hidden)' );
				const saveButton = panel.querySelector( '.mdkit-at-save' );
				if ( saveButton ) {
					saveButton.style.display = hasVisible ? '' : 'none';
					if ( saveButton.parentElement ) saveButton.parentElement.style.display = hasVisible ? '' : 'none';
				}
			} );

			if ( noResult ) noResult.hidden = found > 0;
		} );

		if ( tabNav ) {
			tabNav.addEventListener( 'click', event => {
				const tab = event.target.closest( '.mdkit-tabs__item' );
				if ( tab && tab.dataset.tab ) savedTab = tab.dataset.tab;
			} );
		}
	}

	function escapeRegex( value ) {
		return value.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	function clearHighlights() {
		document.querySelectorAll( 'mark.mdkit-at-hl' ).forEach( mark => {
			const parent = mark.parentNode;
			mark.replaceWith( document.createTextNode( mark.textContent ) );
			if ( parent ) parent.normalize();
		} );
	}

	function highlightText( container, query ) {
		const regex = new RegExp( '(' + escapeRegex( query ) + ')', 'gi' );
		const walker = document.createTreeWalker( container, NodeFilter.SHOW_TEXT, {
			acceptNode( node ) {
				const tag = node.parentElement ? node.parentElement.tagName : '';
				if ( [ 'INPUT', 'SELECT', 'TEXTAREA', 'SCRIPT', 'STYLE' ].includes( tag ) ) {
					return NodeFilter.FILTER_REJECT;
				}
				if ( node.parentElement && node.parentElement.classList.contains( 'mdkit-at-hl' ) ) {
					return NodeFilter.FILTER_REJECT;
				}
				return node.textContent.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
			},
		} );

		const nodes = [];
		while ( walker.nextNode() ) nodes.push( walker.currentNode );

		nodes.forEach( textNode => {
			regex.lastIndex = 0;
			if ( ! regex.test( textNode.textContent ) ) return;
			regex.lastIndex = 0;

			const fragment = document.createDocumentFragment();
			let last = 0;
			let match;

			while ( ( match = regex.exec( textNode.textContent ) ) !== null ) {
				if ( match.index > last ) {
					fragment.appendChild( document.createTextNode( textNode.textContent.slice( last, match.index ) ) );
				}
				const mark = document.createElement( 'mark' );
				mark.className = 'mdkit-at-hl';
				mark.textContent = match[ 0 ];
				fragment.appendChild( mark );
				last = regex.lastIndex;
			}

			if ( last < textNode.textContent.length ) {
				fragment.appendChild( document.createTextNode( textNode.textContent.slice( last ) ) );
			}
			textNode.replaceWith( fragment );
		} );
	}

	async function post( action, data ) {
		const config = cfg();
		if ( ! config.ajaxUrl || ! config.nonce ) throw new Error( 'AJAX configuration is missing.' );

		data.append( 'action', action );
		data.append( 'nonce', config.nonce );

		const response = await fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: data,
		} );
		const contentType = response.headers.get( 'content-type' ) || '';
		if ( ! contentType.includes( 'application/json' ) ) throw new Error( 'Invalid AJAX response.' );
		return response.json();
	}

	function setButtonBusy( button, busy, text ) {
		const label = button.querySelector( '.mdkit-btn__label' );
		if ( busy ) {
			button.dataset.originalLabel = label ? label.textContent : button.textContent;
			button.disabled = true;
			if ( label ) label.textContent = text;
			else button.textContent = text;
			return;
		}

		button.disabled = false;
		const original = button.dataset.originalLabel || '';
		if ( label ) label.textContent = original;
		else button.textContent = original;
		delete button.dataset.originalLabel;
	}

	function initSave() {
		document.addEventListener( 'click', async event => {
			const button = event.target.closest( '.mdkit-at-save' );
			if ( ! button || button.disabled ) return;

			const tab = button.dataset.tab;
			const panel = document.getElementById( 'mdkit-panel-' + tab );
			if ( ! panel ) return;

			const data = new FormData();
			data.append( 'tab', tab );

			panel.querySelectorAll( '.mdkit-toggle__input, .mdkit-checkbox__input' ).forEach( input => {
				if ( input.name ) data.append( input.name, input.checked ? '1' : '0' );
			} );
			panel.querySelectorAll( 'input[type="text"], input[type="number"], input[type="url"], input[type="color"], input[type="email"]' ).forEach( input => {
				if ( input.name && ! input.classList.contains( 'mdkit-toggle__input' ) && ! input.classList.contains( 'mdkit-checkbox__input' ) ) {
					data.append( input.name, input.value );
				}
			} );
			panel.querySelectorAll( 'input[type="hidden"]' ).forEach( input => {
				if ( input.name && input.name !== '_wpnonce' && input.name !== 'tab' ) data.append( input.name, input.value );
			} );
			panel.querySelectorAll( 'select' ).forEach( select => {
				if ( select.name ) data.append( select.name, select.value );
			} );
			panel.querySelectorAll( 'textarea' ).forEach( textarea => {
				if ( textarea.name ) data.append( textarea.name, textarea.value );
			} );

			const config = cfg();
			setButtonBusy( button, true, config.i18n && config.i18n.saving ? config.i18n.saving : 'Saving…' );

			try {
				const result = await post( 'mudrava_mt_admin_tweaks_save', data );
				if ( result.success ) {
					window.location.reload();
					return;
				}
				window.alert( result.data && result.data.message ? result.data.message : ( config.i18n && config.i18n.error ? config.i18n.error : 'Something went wrong.' ) );
			} catch ( error ) {
				window.alert( config.i18n && config.i18n.error ? config.i18n.error : 'Something went wrong.' );
			} finally {
				setButtonBusy( button, false );
			}
		} );
	}

	function initMediaPickers() {
		setupPicker( 'mdkit-at-choose-footer-logo', 'mdkit-at-remove-footer-logo', 'mdkit-at-footer-logo-id', 'mdkit-at-footer-logo-preview', 40 );
		setupPicker( 'mdkit-at-choose-bar-logo', 'mdkit-at-remove-bar-logo', 'mdkit-at-bar-logo-id', 'mdkit-at-bar-logo-preview', 30 );
	}

	function setupPicker( chooseId, removeId, inputId, previewId, maxHeight ) {
		const chooseButton = document.getElementById( chooseId );
		const removeButton = document.getElementById( removeId );
		const hiddenInput = document.getElementById( inputId );
		const preview = document.getElementById( previewId );

		if ( ! chooseButton || ! hiddenInput ) return;

		chooseButton.addEventListener( 'click', event => {
			event.preventDefault();
			if ( ! window.wp || ! window.wp.media ) return;

			const frame = window.wp.media( { title: 'Choose Image', multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				const selectionModel = frame.state().get( 'selection' );
				const selection = selectionModel ? selectionModel.first() : null;
				if ( ! selection ) return;
				const attachment = selection.toJSON();
				hiddenInput.value = attachment.id;
				if ( preview ) {
					preview.replaceChildren();
					const image = document.createElement( 'img' );
					image.src = attachment.url;
					image.alt = '';
					image.style.maxHeight = maxHeight + 'px';
					image.style.borderRadius = '4px';
					preview.appendChild( image );
				}
			} );
			frame.open();
		} );

		if ( removeButton ) {
			removeButton.addEventListener( 'click', function () {
				hiddenInput.value = '0';
				if ( preview ) preview.replaceChildren();
			} );
		}
	}

	function initForceLogout() {
		const button = document.getElementById( 'mdkit-at-force-logout' );
		if ( ! button ) return;

		button.addEventListener( 'mdkit:confirmed', async function () {
			const config = cfg();
			setButtonBusy( button, true, config.i18n && config.i18n.processing ? config.i18n.processing : 'Processing…' );
			try {
				const result = await post( 'mudrava_mt_admin_tweaks_force_logout', new FormData() );
				const message = result.data && result.data.message
					? result.data.message
					: ( result.success ? 'Done' : 'Error' );
				window.alert( message );
			} catch ( error ) {
				window.alert( config.i18n && config.i18n.error ? config.i18n.error : 'Network error.' );
			} finally {
				setButtonBusy( button, false );
			}
		} );
	}

	function setMessage( element, text, colorVariable ) {
		if ( ! element ) return;
		const span = document.createElement( 'span' );
		span.style.color = 'var(' + colorVariable + ')';
		span.textContent = text;
		element.replaceChildren( span );
	}

	function initTestEmail() {
		const button = document.getElementById( 'mdkit-at-send-test' );
		const result = document.getElementById( 'mdkit-at-test-result' );
		if ( ! button ) return;

		button.addEventListener( 'click', async function () {
			const config = cfg();
			const emailInput = document.getElementById( 'mdkit-input-test_email' );
			const to = emailInput ? emailInput.value.trim() : '';

			if ( ! to ) {
				setMessage( result, config.i18n && config.i18n.enterEmail ? config.i18n.enterEmail : 'Please enter an email address.', '--mdkit-color-danger' );
				return;
			}

			setButtonBusy( button, true, config.i18n && config.i18n.sending ? config.i18n.sending : 'Sending…' );
			const data = new FormData();
			data.append( 'test_email', to );

			try {
				const response = await post( 'mudrava_mt_admin_tweaks_send_test', data );
				setMessage(
					result,
					response.data && response.data.message ? response.data.message : '',
					response.success ? '--mdkit-color-success' : '--mdkit-color-danger'
				);
			} catch ( error ) {
				setMessage( result, config.i18n && config.i18n.networkError ? config.i18n.networkError : 'Network error.', '--mdkit-color-danger' );
			} finally {
				setButtonBusy( button, false );
			}
		} );
	}

	function init() {
		initSearch();
		initSave();
		initMediaPickers();
		initForceLogout();
		initTestEmail();
	}

	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', init );
	else init();
} )();
