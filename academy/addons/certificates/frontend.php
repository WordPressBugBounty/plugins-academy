<?php
namespace AcademyCertificates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use Academy\Helper;
use AcademyCertificates\Helper as CertificateHelper;

class Frontend {
	public static function init() {
		$self = new self();
		add_action( 'academy/templates/single_course/enroll_complete_form', [ $self, 'download_certificate_link' ] );
		add_filter( 'template_include', array( $self, 'download_certificate' ), 40 );
		add_action( 'template_include', array( $self, 'preview_certificate' ) );
		add_filter( 'academy/assets/frontend_scripts_data', array( $self, 'get_download_certificate_link' ) );
	}

	public function download_certificate_link( $is_complete ) {
		$post_id = get_the_id();
		$certificate_id = get_post_meta( $post_id, 'academy_course_certificate_id', true );
		if ( ! $certificate_id ) {
			$certificate_id = \Academy\Helper::get_settings( 'academy_primary_certificate_id' );
		}

		$is_enable_certificate = get_post_meta( $post_id, 'academy_course_enable_certificate', true );
		if ( ! $is_complete || ! $is_enable_certificate || ! $certificate_id ) {
			return;
		}

		?>
		<div class="academy-widget-enroll__continue">
			<a class="academy-btn academy-btn--bg-light-purple" target="_blank" href="<?php echo esc_url( add_query_arg( array( 'source' => 'certificate' ), get_the_permalink() ) ); ?>"><?php esc_html_e( 'Download Certificate', 'academy' ); ?></a>
		</div>
		<?php
	}
	public function download_certificate( $template ) {
		if ( get_query_var( 'post_type' ) === 'academy_courses' && get_query_var( 'source' ) === 'certificate' ) {
			add_filter( 'ablocks/is_allow_block_inline_assets', '__return_true' );
			$course_id = get_the_ID();
			$verification_id = isset( $_GET['verify'] ) ? sanitize_text_field( wp_unslash( $_GET['verify'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public certificate verification link.
			$certificate_id = get_post_meta( $course_id, 'academy_course_certificate_id', true );
			// A course can point at a certificate that no longer exists. Treat
			// that as "not set" so it falls back to the primary, rather than
			// handing a dead id to the renderer, which bails silently and
			// serves the course page in place of the PDF.
			if ( $certificate_id && ! CertificateHelper::certificate_exists( $certificate_id ) ) {
				$certificate_id = 0;
			}
			if ( ! $certificate_id ) {
				$certificate_id = Helper::get_settings( 'academy_primary_certificate_id' );
			}
			$certificate_template_id = apply_filters( 'academy_certificates/certificate_template_id', $certificate_id, $course_id );
			$student_id = apply_filters( 'academy_certificates/certificate_student_id', get_current_user_id() );
			$student_id = $this->authorize_certificate_download( $course_id, (int) $student_id, $verification_id );
			try {
				CertificateHelper::render_certificate( $course_id, $certificate_template_id, $student_id, $verification_id );
			} catch ( \Throwable $e ) {
				// A PDF library problem (fonts, temp directory) is not a reason for a
				// fatal error page: answer in a controlled way, without the details.
				wp_die( esc_html__( 'The certificate could not be generated right now. Please try again later or contact the site administrator.', 'academy' ), '', array( 'response' => 503 ) );
			}
		}
		return $template;
	}
	public function preview_certificate( $template ) {
		if ( is_singular( 'academy_certificate' ) && ! is_admin() ) {
			// A template preview renders the certificate with the viewer's own
			// data. Only people who build templates may open it.
			if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_academy_instructor' ) ) {
				wp_die( esc_html__( 'You are not allowed to preview this certificate.', 'academy' ), '', array( 'response' => 403 ) );
			}
			add_filter( 'ablocks/is_allow_block_inline_assets', '__return_true' );

			$certificate_preview_id = get_the_id();
			$course_id = Helper::get_last_course_id();

			if ( ! $course_id ) {
				wp_die( esc_html_e( 'Sorry, you have no course', 'academy' ) );
				exit;
			}

			CertificateHelper::render_certificate( $course_id, $certificate_preview_id, get_current_user_id() );

		}//end if

		return $template;
	}
	/**
	 * Stop the PDF unless the request is allowed to have it: either a valid
	 * verification code issued for this course, or a signed-in learner who has
	 * completed it. Anonymous or not-yet-completed requests never reach the
	 * renderer.
	 *
	 * @param int    $course_id       Course ID.
	 * @param int    $student_id      Learner the certificate is for.
	 * @param string $verification_id Public verification code, if any.
	 */
	private function authorize_certificate_download( $course_id, $student_id, $verification_id ) {
		// The course has to offer a certificate at all.
		// Enabled on the course, or never set on it and a primary certificate exists
		// (the course page offers the download in both cases). Only an explicit
		// "off" on the course blocks it.
		$enable_meta = get_post_meta( $course_id, 'academy_course_enable_certificate', true );
		$enabled     = $enable_meta || ( ! metadata_exists( 'post', $course_id, 'academy_course_enable_certificate' ) && Helper::get_settings( 'academy_primary_certificate_id' ) );
		if ( ! $enabled ) {
			wp_die( esc_html__( 'This course does not offer a certificate.', 'academy' ), '', array( 'response' => 404 ) );
		}

		if ( '' !== $verification_id ) {
			// The certificate is the one the code was issued for: its learner comes
			// from the code, never from whoever happens to be signed in.
			// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR__ -- only the connecting address is read, to rate-limit guesses.
			$client_ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$throttle_key = 'academy_cert_verify_' . md5( $client_ip );
			// Policy: an address locked out by 10 wrong codes is refused even with a right one until the window ends.
			if ( CertificateHelper::throttle_count( $throttle_key ) >= 10 ) {
				wp_die( esc_html__( 'Too many attempts. Please try again later.', 'academy' ), '', array( 'response' => 429 ) );
			}
			$code_student = CertificateHelper::get_verification_student( $course_id, $verification_id );
			if ( $code_student ) {
				return $code_student;
			}
			CertificateHelper::throttle_hit( $throttle_key );
			wp_die( esc_html__( 'This certificate verification code is not valid.', 'academy' ), '', array( 'response' => 404 ) );
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( add_query_arg( 'source', 'certificate', get_permalink( $course_id ) ) ) );
			exit;
		}

		if ( current_user_can( 'manage_options' ) ) {
			return $student_id;
		}

		if ( ! $student_id || ! Helper::is_enrolled( $course_id, $student_id ) || ! Helper::is_completed_course( $course_id, $student_id ) ) {
			wp_die( esc_html__( 'You can download the certificate after you complete this course.', 'academy' ), '', array( 'response' => 403 ) );
		}
		return $student_id;
	}
	public function get_download_certificate_link( $args ) {
		$permalink = get_permalink( get_the_ID() );

		if ( $permalink ) {
			$args['download_link'] = esc_url(
				add_query_arg( 'source', 'certificate', $permalink )
			);
		}

		return $args;
	}
}
