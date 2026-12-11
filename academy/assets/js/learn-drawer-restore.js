/**
 * PHP learn page: paint the docked curriculum drawer already open on reload.
 *
 * Loaded in <head> (blocking) so it runs before the first paint. The page
 * markup doesn't exist yet, so it only decides open/closed and puts a class on
 * <html>; _learn-drawers.scss turns that class into the open drawer and the
 * pushed content column. The drawer controller in the frontendPhpCurriculums
 * bundle then applies the real classes with transitions off and removes the
 * <html> class (see utils/phpLearnDrawers.js).
 *
 * The admin "Open the curriculum" default arrives as ?default=1|0 on this
 * script's own URL. Keep the storage keys and rules in step with
 * utils/phpLearnDrawers.js.
 *
 * A file (not an inline <script>) so it can never leak as text through
 * wp_kses() on markup that goes through the shortcode pipeline.
 */
( function () {
	try {
		if ( window.innerWidth < 783 ) {
			return;
		}
		var src = document.currentScript && document.currentScript.src;
		var adminDefaultOpen = src
			? '0' !== new URL( src ).searchParams.get( 'default' )
			: true;

		var open = adminDefaultOpen;
		var saved = window.localStorage.getItem( 'isSidebarOpen' );
		if (
			null !== saved &&
			window.localStorage.getItem( 'academy_learn_sidebar_base' ) ===
				( adminDefaultOpen ? '1' : '0' )
		) {
			open = JSON.parse( saved );
		}
		if ( open ) {
			document.documentElement.classList.add(
				'academy-learn-restore-open'
			);
		}
	} catch ( e ) {}
} )();
