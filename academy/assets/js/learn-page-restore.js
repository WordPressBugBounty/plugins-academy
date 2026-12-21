/**
 * Block learn page: put a learner's saved colour mode and content width on the
 * page before it is first painted.
 *
 * The admin choices are read from the learn page wrap (data-academy-theme and
 * data-width). A learner's choice counts only while the admin choice it was
 * made against is unchanged. Keep the storage keys and rules in step with
 * includes/blocks/learn-page/view.js.
 *
 * Loaded in <head>, so it waits for the wrap to be parsed.
 *
 * A file (not an inline <script>) because the learn page markup goes through
 * wp_kses(), which drops scripts.
 */
( function () {
	function restore( wrap ) {
		try {
			var storage = window.localStorage;
			var base = wrap.getAttribute( 'data-academy-theme' );
			var saved =
				storage.getItem( 'academy_learn_theme_base' ) === base
					? storage.getItem( 'academy_theme' )
					: null;
			var theme = 'dark' === saved || 'light' === saved ? saved : base;
			if ( 'system' === theme ) {
				var prefersDark =
					window.matchMedia &&
					window.matchMedia( '(prefers-color-scheme: dark)' ).matches;
				theme = prefersDark ? 'dark' : 'light';
			}
			document.body.setAttribute( 'data-academy-user-theme', theme );
			wrap.setAttribute( 'data-academy-user-theme', theme );

			var width = storage.getItem( 'academy_learn_width' );
			if (
				width &&
				storage.getItem( 'academy_learn_width_base' ) ===
					wrap.getAttribute( 'data-width' )
			) {
				wrap.setAttribute( 'data-width', width );
			}
		} catch ( e ) {}
	}

	var existing = document.querySelector( '.academy-learn' );
	if ( existing ) {
		restore( existing );
		return;
	}

	var observer = new window.MutationObserver( function () {
		var wrap = document.querySelector( '.academy-learn' );
		if ( wrap ) {
			observer.disconnect();
			restore( wrap );
		}
	} );
	observer.observe( document.documentElement, {
		childList: true,
		subtree: true,
	} );
} )();
