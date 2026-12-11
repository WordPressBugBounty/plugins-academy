<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base for the shortcodes that show an Office file (PowerPoint, Word, Excel)
 * through Microsoft's Office Online viewer, since browsers can't render those
 * files themselves. The viewer downloads the file itself, so the file must be
 * reachable from the public internet (it will not load on a local or
 * password-protected site).
 *
 * [academy_{kind} src="https://example.com/file.ext" width="100%" height="500px"]
 *
 * A subclass only names its kind, the iframe title and, if it differs, the
 * default height.
 */
abstract class AcademyOfficeEmbed {

	const VIEWER_URL = 'https://view.officeapps.live.com/op/embed.aspx?src=';

	/**
	 * Default value of the height attribute.
	 *
	 * @var string
	 */
	protected $default_height = '500px';

	public function __construct() {
		add_shortcode( 'academy_' . $this->kind(), array( $this, 'render_shortcode' ) );
	}

	/**
	 * Short name of the file type, e.g. "ppt". The shortcode is
	 * [academy_{kind}], and the kind also names the CSS classes and filters.
	 *
	 * @return string
	 */
	abstract protected function kind();

	/**
	 * Accessible title of the viewer iframe.
	 *
	 * @return string
	 */
	abstract protected function title();

	public function render_shortcode( $atts, $content = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- shortcode callback signature.
		$kind = $this->kind();
		$atts = shortcode_atts(
			array(
				'src'    => '',
				'width'  => '100%',
				'height' => $this->default_height,
			),
			$atts,
			'academy_' . $kind
		);

		$src = esc_url_raw( $atts['src'], array( 'http', 'https' ) );
		if ( '' === $src ) {
			return '';
		}

		/**
		 * Filters the viewer URL of a file, e.g. to use another viewer. The
		 * dynamic part is the kind ("ppt", ...). Another viewer's host also
		 * has to be added through `academy/video_embed_allowed_hosts`.
		 *
		 * @param string $viewer_url Full iframe URL.
		 * @param string $src        The file URL.
		 */
		$viewer_url = apply_filters( "academy/shortcode/{$kind}/viewer_url", self::VIEWER_URL . rawurlencode( $src ), $src ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores

		// Same size rules as [academy_pdf]: in CSS, so vh / em / rem work.
		$width  = AcademyPDF::css_size( $atts['width'], [ 'px', '%', 'vw', 'em', 'rem' ], '100%' );
		$height = AcademyPDF::css_size( $atts['height'], [ 'px', 'vh', 'em', 'rem' ], $this->default_height );

		ob_start();
		?>
		<div class="academy-<?php echo esc_attr( $kind ); ?>-embedder">
			<iframe class="academy-<?php echo esc_attr( $kind ); ?>-embedder__iframe" style="<?php echo esc_attr( sprintf( 'width:%1$s;height:%2$s;max-width:100%%;border:0;', $width, $height ) ); ?>" src="<?php echo esc_url( $viewer_url ); ?>" width="<?php echo esc_attr( $width ); ?>" height="<?php echo esc_attr( $height ); ?>" title="<?php echo esc_attr( $this->title() ); ?>" allowfullscreen></iframe>
		</div>
		<?php
		$output = ob_get_clean();
		return apply_filters( "academy/templates/shortcode/{$kind}", $output ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
	}
}
