<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_menu_items = array(
	'settings'       => __( 'Profile', 'academy' ),
	'reset-password' => __( 'Reset Password', 'academy' ),
);

if ( \Academy\Helper::current_user_has_access_frontend_dashboard_menu( 'withdraw' ) ) {
	$academy_menu_items['withdraw'] = __( 'Withdraw', 'academy' );
}

\Academy\Helper::get_template(
	'frontend-dashboard/pages/partials/sub-menu.php',
	[
		'menu' => apply_filters( 'academy/templates/frontend-dashboard/settings-content-menu', $academy_menu_items ),
	]
);

$academy_user = get_userdata( $user_id );
if ( ! $academy_user ) {
	return;
}
$academy_can_erase  = ! user_can( $academy_user, 'manage_options' );
$academy_notices    = [
	'sent'      => [ 'success', __( 'We sent you an email. Open the link in it to confirm your request.', 'academy' ) ],
	'exists'    => [ 'info', __( 'You already have an open request of this kind. Check your email for the confirmation link, or wait for the site administrator.', 'academy' ) ],
	'forbidden' => [ 'error', __( 'Administrator accounts cannot be erased from here.', 'academy' ) ],
	'error'     => [ 'error', __( 'We could not send your request. Please try again or contact the site administrator.', 'academy' ) ],
];
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, the request itself is nonce-checked.
$academy_result = isset( $_GET['academy_privacy'] ) ? sanitize_key( wp_unslash( $_GET['academy_privacy'] ) ) : '';

$academy_forms = [
	'export' => [
		'title'  => __( 'Download my data', 'academy' ),
		'text'   => __( 'Ask for a copy of the personal data this site holds about you: your profile, enrolments, quiz results, notes, reviews and more.', 'academy' ),
		'button' => __( 'Request my data', 'academy' ),
		'action' => 'export_personal_data',
	],
];
if ( $academy_can_erase ) {
	$academy_forms['erase'] = [
		'title'  => __( 'Delete my data', 'academy' ),
		'text'   => __( 'Ask for your personal data to be erased: your enrolments, quiz attempts, notes, wishlist and profile details. Some records, such as instructor earnings and payouts, may be kept where the law requires it. This cannot be undone.', 'academy' ),
		'button' => __( 'Request erasure', 'academy' ),
		'action' => 'remove_personal_data',
	];
}
?>

<div class="academy-dashboard-settings__privacy">
	<?php if ( isset( $academy_notices[ $academy_result ] ) ) : ?>
		<div class="academy-notice academy-notice--<?php echo esc_attr( $academy_notices[ $academy_result ][0] ); ?>" role="status">
			<?php echo esc_html( $academy_notices[ $academy_result ][1] ); ?>
		</div>
	<?php endif; ?>

	<?php foreach ( $academy_forms as $academy_type => $academy_form ) : ?>
		<form class="academy-form-block" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'academy_nonce', 'security' ); ?>
			<input type="hidden" name="action" value="academy/request_privacy_action">
			<input type="hidden" name="privacy_action" value="<?php echo esc_attr( $academy_type ); ?>">
			<h3><?php echo esc_html( $academy_form['title'] ); ?></h3>
			<p><?php echo esc_html( $academy_form['text'] ); ?></p>
			<?php $academy_open = \Academy\Privacy::open_request( $academy_user, $academy_form['action'] ); ?>
			<?php $academy_expired = $academy_open && \Academy\Privacy::confirmation_expired( $academy_open ); ?>
			<?php if ( $academy_open && ! $academy_expired ) : ?>
				<p><em>
				<?php
				if ( 'request-pending' === get_post_status( $academy_open ) ) {
					esc_html_e( 'You have an open request. Open the link in the email we sent you to confirm it.', 'academy' );
				} else {
					esc_html_e( 'Your request is confirmed. It is waiting for the site administrator.', 'academy' );
				}
				?>
				</em></p>
			<?php else : ?>
				<?php if ( $academy_expired ) : ?>
					<p class="academy-notice academy-notice--info" role="status"><?php esc_html_e( 'The confirmation link in our last email has expired. Send a new email to confirm your request.', 'academy' ); ?></p>
				<?php endif; ?>
				<?php $academy_ready = 'export' === $academy_type ? \Academy\Privacy::ready_export( $academy_user ) : false; ?>
				<?php if ( $academy_ready ) : ?>
					<p class="academy-notice academy-notice--success" role="status">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: date and time the download link stops working */
								__( 'Your data export is ready. We emailed you the download link; it works until %s.', 'academy' ),
								wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $academy_ready['expires'] )
							)
						);
						?>
					</p>
				<?php endif; ?>
				<button
					class="academy-btn academy-btn--bg-purple"
					type="submit"
					<?php if ( 'erase' === $academy_type ) : ?>
					onclick="return confirm('<?php echo esc_js( __( 'Are you sure you want your data erased? This cannot be undone.', 'academy' ) ); ?>');"
					<?php endif; ?>
				><?php echo esc_html( $academy_form['button'] ); ?></button>
			<?php endif; ?>
		</form>
	<?php endforeach; ?>
</div>
