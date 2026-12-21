<?php
namespace Academy\Guardian;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Learner consent for linking an existing account to a guardian.
 *
 * Knowing a learner's email address must not be enough to see their progress.
 * When a guardian adds an existing account, nothing is linked yet: the learner
 * gets an email with a one-time link and the link is only made once the learner
 * opens it while signed in to their own account.
 */
class Consent {

	const META_KEY = 'academy_guardian_link_requests';
	const TTL      = 3 * DAY_IN_SECONDS;
	/** Do not email the same learner for the same guardian more often than this. */
	const RESEND_AFTER = 10 * MINUTE_IN_SECONDS;
	/** Pending requests kept per learner, so one account cannot be flooded. */
	const MAX_PENDING = 5;

	public static function init() {
		add_action( 'template_redirect', array( new self(), 'handle_confirmation' ), 1 );
	}

	/**
	 * Ask the learner to approve being linked to a guardian.
	 *
	 * @param int   $guardian_id Guardian asking.
	 * @param int   $student_id  Existing learner account.
	 * @param array $args        Relationship / is_primary, kept until approval.
	 * @return bool Whether a request is now pending (an email may be throttled).
	 */
	public static function request_link( $guardian_id, $student_id, $args = array() ) {
		$guardian_id = (int) $guardian_id;
		$student_id  = (int) $student_id;
		$student     = get_user_by( 'id', $student_id );
		$guardian    = get_user_by( 'id', $guardian_id );
		if ( ! $student || ! $guardian ) {
			return false;
		}

		// The request itself lives in the guardian map as a pending row: it shares
		// nothing until the learner approves.
		$row_id = Store::link( $guardian_id, $student_id, array_merge( (array) $args, array( 'status' => 'pending' ) ) );
		if ( is_wp_error( $row_id ) ) {
			return false;
		}

		$requests = self::pending( $student_id );
		$now      = time();

		foreach ( $requests as $hash => $request ) {
			if ( (int) $request['guardian_id'] === $guardian_id ) {
				if ( $now - (int) $request['created'] < self::RESEND_AFTER ) {
					return true; // Already asked a moment ago; do not send another email.
				}
				unset( $requests[ $hash ] ); // Replace the older request.
			}
		}
		if ( count( $requests ) >= self::MAX_PENDING ) {
			$requests = array_slice( $requests, - ( self::MAX_PENDING - 1 ), null, true );
		}

		$token                                   = wp_generate_password( 32, false, false );
		$requests[ hash( 'sha256', $token ) ] = array(
			'guardian_id' => $guardian_id,
			'row_id'      => (int) $row_id,
			'args'        => array(
				'relationship' => isset( $args['relationship'] ) ? sanitize_text_field( (string) $args['relationship'] ) : '',
				'is_primary'   => ! empty( $args['is_primary'] ),
			),
			'created'     => $now,
			'expires'     => $now + self::TTL,
		);
		update_user_meta( $student_id, self::META_KEY, $requests );

		$url = add_query_arg(
			array(
				'academy_guardian_consent' => $token,
				'academy_guardian_student' => $student_id,
			),
			home_url( '/' )
		);

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] A guardian wants to follow your learning progress', 'academy' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
		$message = sprintf(
			/* translators: 1: guardian name, 2: confirmation URL */
			__( "%1\$s asked to be linked to your account as a guardian. A guardian can see your courses and progress.\n\nIf you know them and agree, sign in and open this link:\n%2\$s\n\nIf you do not recognise this request, ignore this email and nothing will be shared. The link expires in 3 days.", 'academy' ),
			$guardian->display_name,
			$url
		);
		wp_mail( $student->user_email, $subject, $message );

		return true;
	}

	/**
	 * Complete a link when the learner opens the emailed link.
	 */
	public function handle_confirmation() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the one-time emailed token is the credential.
		if ( empty( $_GET['academy_guardian_consent'] ) || empty( $_GET['academy_guardian_student'] ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$token      = sanitize_text_field( wp_unslash( $_GET['academy_guardian_consent'] ) );
		$student_id = absint( $_GET['academy_guardian_student'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! is_user_logged_in() ) {
			$here = add_query_arg(
				array(
					'academy_guardian_consent' => $token,
					'academy_guardian_student' => $student_id,
				),
				home_url( '/' )
			);
			wp_safe_redirect( wp_login_url( $here ) );
			exit;
		}

		// Only the learner themselves can approve; a guardian or admin opening
		// the link does nothing.
		if ( get_current_user_id() !== $student_id ) {
			wp_die( esc_html__( 'Sign in as the learner this request was sent to.', 'academy' ), '', array( 'response' => 403 ) );
		}

		$requests = self::pending( $student_id );
		$hash     = hash( 'sha256', $token );
		if ( ! isset( $requests[ $hash ] ) ) {
			wp_die( esc_html__( 'This link is invalid or has expired.', 'academy' ), '', array( 'response' => 410 ) );
		}
		$request = $requests[ $hash ];
		unset( $requests[ $hash ] );
		update_user_meta( $student_id, self::META_KEY, $requests );

		$student = get_user_by( 'id', $student_id );
		if (
			! $student
			|| ! in_array( 'academy_student', (array) $student->roles, true )
			|| user_can( $student, 'manage_options' )
			|| user_can( $student, 'manage_academy_instructor' )
		) {
			wp_die( esc_html__( 'This account cannot be linked to a guardian.', 'academy' ), '', array( 'response' => 400 ) );
		}

		if ( empty( $request['row_id'] ) || ! Store::answer_request( (int) $request['row_id'], true, $student_id ) ) {
			wp_die( esc_html__( 'This request is no longer waiting.', 'academy' ), '', array( 'response' => 410 ) );
		}

		wp_die(
			esc_html__( 'Done. Your guardian can now follow your progress. You can remove them at any time from your account.', 'academy' ),
			esc_html__( 'Guardian linked', 'academy' ),
			array( 'response' => 200 )
		);
	}

	/**
	 * Unexpired pending requests for a learner, keyed by token hash.
	 *
	 * @param int $student_id Learner user ID.
	 * @return array
	 */
	private static function pending( $student_id ) {
		$requests = get_user_meta( (int) $student_id, self::META_KEY, true );
		if ( ! is_array( $requests ) ) {
			return array();
		}
		$now = time();
		return array_filter(
			$requests,
			static function ( $request ) use ( $now ) {
				return is_array( $request ) && ! empty( $request['guardian_id'] ) && (int) ( $request['expires'] ?? 0 ) > $now;
			}
		);
	}
}
