( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var btn = document.getElementById( 'md4ai-copy-btn' );
		var status = document.getElementById( 'md4ai-copy-status' );
		var details = document.getElementById( 'md4ai-preview-details' );
		var previewBox = document.getElementById( 'md4ai-preview-box' );

		if ( ! btn || ! status ) {
			return;
		}

		function fetchMarkdown() {
			var data = new FormData();

			data.append( 'action', 'md4ai_preview_markdown' );
			data.append( 'post_id', btn.dataset.postId );
			data.append( 'nonce', btn.dataset.nonce );

			return fetch( window.ajaxurl, {
				method: 'POST',
				body: data,
				credentials: 'same-origin',
			} ).then( function ( response ) {
				return response.json();
			} );
		}

		btn.addEventListener( 'click', function () {
			status.textContent = btn.dataset.fetchingText || 'Fetching...';

			fetchMarkdown()
				.then( function ( json ) {
					if ( ! json.success ) {
						status.textContent = btn.dataset.errorText || 'Error.';
						return;
					}

					if ( previewBox ) {
						previewBox.textContent = json.data.markdown.slice( 0, 500 );
						previewBox.dataset.loaded = '1';
					}

					return navigator.clipboard.writeText( json.data.markdown ).then( function () {
						status.textContent = btn.dataset.copiedText || 'Copied!';
						setTimeout( function () {
							status.textContent = '';
						}, 2000 );
					} );
				} )
				.catch( function () {
					status.textContent = btn.dataset.errorText || 'Error.';
				} );
		} );

		if ( details && previewBox ) {
			details.addEventListener( 'toggle', function () {
				if ( ! details.open || '1' === previewBox.dataset.loaded ) {
					return;
				}
				previewBox.textContent = previewBox.dataset.loadingText || 'Loading...';
				fetchMarkdown()
					.then( function ( json ) {
						if ( ! json.success ) {
							previewBox.textContent = btn.dataset.errorText || 'Error.';
							return;
						}
						previewBox.textContent = json.data.markdown.slice( 0, 500 );
						previewBox.dataset.loaded = '1';
					} )
					.catch( function () {
						previewBox.textContent = btn.dataset.errorText || 'Error.';
					} );
			} );
		}
	} );
}() );
