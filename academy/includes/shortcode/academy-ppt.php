<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [academy_ppt src="https://example.com/slides.pptx" width="100%" height="500px"]
 *
 * See AcademyOfficeEmbed.
 */
class AcademyPPT extends AcademyOfficeEmbed {

	protected function kind() {
		return 'ppt';
	}

	protected function title() {
		return __( 'PowerPoint presentation', 'academy' );
	}
}
