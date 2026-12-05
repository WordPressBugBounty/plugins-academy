/**
 * Learn page light/dark bootstrap (React and PHP render paths).
 *
 * Resolves the theme from the admin colour mode (data-academy-theme on the
 * learn page wrap), a learner's saved choice, or the OS preference, and
 * mirrors it onto the wrap and <body>. A learner's choice counts only while
 * the admin colour mode it was made against is unchanged.
 *
 * Loaded as a file (not an inline <script>) so it can never leak as text
 * through wp_kses() on markup that goes through the shortcode pipeline.
 */
( function () {
	try {
		var wrap =
			document.getElementById( 'academyPhpLessonsWrap' ) ||
			document.getElementById( 'academyLessonsWrap' );
		var base = wrap ? wrap.getAttribute( 'data-academy-theme' ) : null;
		if ( ! base ) {
			return;
		}
		document.body.setAttribute( 'data-academy-theme', base );

		var saved =
			window.localStorage.getItem( 'academy_learn_theme_base' ) === base
				? window.localStorage.getItem( 'academy_theme' )
				: null;
		var resolved = 'dark' === saved || 'light' === saved ? saved : base;
		if ( 'system' === resolved ) {
			var prefersDark =
				window.matchMedia &&
				window.matchMedia( '(prefers-color-scheme: dark)' ).matches;
			resolved = prefersDark ? 'dark' : 'light';
		}
		if ( 'dark' === resolved || 'light' === resolved ) {
			wrap.setAttribute( 'data-academy-user-theme', resolved );
			document.body.setAttribute( 'data-academy-user-theme', resolved );
		}
	} catch ( e ) {}
} )();
