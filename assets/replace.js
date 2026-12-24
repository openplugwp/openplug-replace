/**
 * Saves each tick at once.
 */
document.querySelectorAll( '[data-openplug-picks]' ).forEach( ( list ) => {
	const form = list.closest( 'form' );
	let queue = Promise.resolve();
	list.addEventListener( 'change', ( event ) => {
		const box = event.target;
		if ( box.name !== 'picked[]' ) {
			return;
		}
		const body = new URLSearchParams( { action: 'openplug_replace_pick', _wpnonce: form.elements._wpnonce.value, run: form.elements.run.value, 'shown[]': box.value } );
		if ( box.checked ) {
			body.append( 'picked[]', box.value );
		}
		queue = queue.then( async () => {
			const row = box.closest( 'li' );
			row.querySelector( '[role="alert"]' )?.remove();
			try {
				const response = await fetch( list.dataset.openplugPicks, { method: 'POST', credentials: 'same-origin', body } );
				if ( ! response.ok || ! ( await response.json() ).success ) {
					throw new Error();
				}
			} catch {
				box.checked = ! box.checked;
				const note = Object.assign( document.createElement( 'p' ), { textContent: list.dataset.failed } );
				note.setAttribute( 'role', 'alert' );
				row.append( note );
			}
		} );
		// The button that replaces waits for the ticks.
		window.openplugPicks = queue;
	} );
} );
document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( window.openplugPicks && ! form.openplugReady && form.elements.action?.value === 'openplug_replace_go' ) {
		event.preventDefault();
		await window.openplugPicks;
		form.openplugReady = true;
		form.requestSubmit();
	}
} );
