<?php
namespace Academy\Shortcode;

use Academy\Classes\Faq;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AcademyCourseFaq {

	public function __construct() {
		add_shortcode( 'academy_course_faq', array( $this, 'render' ) );
	}

	/**
	 * [academy_course_faq course_id="123"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ) {
		$atts      = shortcode_atts( array( 'course_id' => 0 ), $atts, 'academy_course_faq' );
		$course_id = absint( $atts['course_id'] ) ? absint( $atts['course_id'] ) : (int) get_the_ID();

		// A course that is not public yet keeps its questions to those who may read it.
		if ( ! $course_id || ( 'publish' !== get_post_status( $course_id ) && ! current_user_can( 'edit_post', $course_id ) ) ) {
			return '';
		}

		return Faq::get_html( $course_id );
	}
}
