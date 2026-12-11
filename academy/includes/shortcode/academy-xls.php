<?php
namespace Academy\Shortcode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [academy_xls src="https://example.com/report.xlsx" width="100%" height="500px"]
 *
 * Excel workbooks (.xls, .xlsx). See AcademyOfficeEmbed.
 */
class AcademyXls extends AcademyOfficeEmbed {

	protected function kind() {
		return 'xls';
	}

	protected function title() {
		return __( 'Excel spreadsheet', 'academy' );
	}
}
