<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [academy_doc src="https://example.com/handout.docx" width="100%" height="500px"]
 *
 * Word documents (.doc, .docx). See AcademyOfficeEmbed.
 */
class AcademyDoc extends AcademyOfficeEmbed {

	protected function kind() {
		return 'doc';
	}

	protected function title() {
		return __( 'Word document', 'academy' );
	}
}
