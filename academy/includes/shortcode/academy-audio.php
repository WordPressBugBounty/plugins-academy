<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [academy_audio src="https://example.com/lecture.mp3"]
 *
 * Plays an audio file with the browser's own player.
 */
class AcademyAudio {

	public function __construct() {
		add_shortcode( 'academy_audio', array( $this, 'render_shortcode' ) );
	}

	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'src' => '' ), $atts, 'academy_audio' );

		$src = esc_url_raw( $atts['src'], array( 'http', 'https' ) );
		if ( '' === $src ) {
			return '';
		}

		$output = sprintf(
			'<div class="academy-audio-embedder"><audio class="academy-audio-embedder__audio" controls preload="metadata" src="%s" style="width:100%%;"></audio></div>',
			esc_url( $src )
		);

		return apply_filters( 'academy/templates/shortcode/audio', $output ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
	}
}
