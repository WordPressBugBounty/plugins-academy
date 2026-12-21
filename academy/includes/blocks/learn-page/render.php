<?php
/**
 * Learn page: the frame around the top bar, curriculum, content and footer,
 * and the store they share.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner blocks.
 * @var WP_Block $block      Block.
 *
 * @package Academy
 */

use Academy\LearnPage\Data;
use Academy\LearnPage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_learn    = Data::current();
$academy_settings = Settings::get();
$academy_sidebar  = ! empty( $attributes['sidebar'] ) ? $attributes['sidebar'] : $academy_settings['sidebar'];
$academy_width    = ! empty( $attributes['width'] ) ? $attributes['width'] : $academy_settings['width'];

\Academy\LearnPage\State::ensure();
// Child blocks render first and set the site width, so put this block's back.
\Academy\LearnPage\State::set_width( $academy_width );
// For a page that is not a learn page address; those load it in the head.
\Academy\LearnPage::enqueue_restore_script();

$academy_wrapper = get_block_wrapper_attributes(
	[
		'class'                         => 'academy-learn',
		'data-wp-interactive'           => 'academy/learn',
		'data-wp-init'                  => 'callbacks.init',
		'data-wp-watch'                 => 'callbacks.syncServerState',
		'data-sidebar'                  => $academy_sidebar,
		'data-width'                    => $academy_width,
		'data-academy-theme'            => $academy_settings['theme'],
		'data-wp-bind--data-width'      => 'state.width',
		'data-wp-bind--data-academy-user-theme' => 'state.userTheme',
		'data-wp-class--is-sidebar-open' => 'state.sidebarOpen',
		'data-wp-class--has-drawer'     => 'state.drawer',
		'data-wp-on-document--keydown'  => 'actions.onKeydown',
		'style'                         => sprintf( '--academy-learn-sidebar:%dpx;', $academy_settings['sidebarWidth'] ),
	]
);
?>
<div <?php echo wp_kses_data( $academy_wrapper ); ?>>
	<?php
	// On a learn page address the colours are already in the head. Elsewhere the
	// block prints them itself.
	$academy_colors_css = \Academy\LearnPage::is_request() ? '' : \Academy\LearnPage::colors_css();
	if ( '' !== $academy_colors_css ) {
		academy_print_inline_style( wp_unique_id( 'academy-learn-colors-' ), $academy_colors_css );
	}
	?>
	<span class="academy-learn__loading" aria-hidden="true" data-wp-class--is-active="state.navigating"></span>
	<a class="academy-learn__skip" href="#academy-learn-main"><?php esc_html_e( 'Skip to the lesson', 'academy' ); ?></a>
	<?php echo \Academy\Helper::kses_rendered( $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>

	<button
		type="button"
		class="academy-learn__scrim"
		tabindex="-1"
		aria-hidden="true"
		data-wp-on--click="actions.closeOverlays"
	></button>

	<?php
	$academy_drawers = [];
	if ( $academy_learn['courseId'] && get_post_meta( $academy_learn['courseId'], 'academy_is_enabled_course_announcements', true ) ) {
		$academy_drawers['announcements'] = [ __( 'Announcements', 'academy' ), do_shortcode( '[academy_course_announcements]' ) ];
	}
	if ( $academy_learn['courseId'] && $academy_learn['loggedIn'] && get_post_meta( $academy_learn['courseId'], 'academy_is_enabled_course_qa', true ) ) {
		$academy_drawers['qa'] = [ __( 'Questions & Answers', 'academy' ), do_shortcode( '[academy_course_questions_answers]' ) ];
	}
	if ( $academy_learn['courseId'] && $academy_learn['loggedIn'] && \Academy\Helper::get_addon_active_status( 'notes' ) ) {
		// The React Notes app mounts here; it reads the topic on screen from #academy-notes-context.
		$academy_drawers['notes'] = [ __( 'My Notes', 'academy' ), '<div id="academy-notes-mount"></div>' ];
	}
	foreach ( $academy_drawers as $academy_drawer => $academy_panel ) :
		?>
		<aside
			class="academy-learn-panel"
			id="<?php echo esc_attr( 'academy-learn-panel-' . $academy_drawer ); ?>"
			aria-label="<?php echo esc_attr( $academy_panel[0] ); ?>"
			<?php echo 'data-wp-context="' . esc_attr( wp_json_encode( (object) [ 'drawer' => $academy_drawer ] ) ) . '"'; ?>
			data-wp-class--is-open="state.isDrawerOpen"
			data-wp-bind--inert="!state.isDrawerOpen"
		>
			<header class="academy-learn-panel__head">
				<span class="academy-learn-panel__titles">
					<b><?php echo esc_html( $academy_panel[0] ); ?></b>
					<small><?php echo esc_html( $academy_learn['courseTitle'] ); ?></small>
				</span>
				<button type="button" class="academy-learn-icon-button" data-wp-on--click="actions.closeOverlays" aria-label="<?php esc_attr_e( 'Close', 'academy' ); ?>">
					<span class="academy-icon academy-icon--close" aria-hidden="true"></span>
				</button>
			</header>
			<div class="academy-learn-panel__body">
				<?php echo \Academy\Helper::kses_rendered( $academy_panel[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered(). ?>
			</div>
		</aside>
	<?php endforeach; ?>

	<div class="academy-learn__notice" role="status" aria-live="polite" data-wp-class--is-visible="state.notice">
		<span data-wp-text="state.notice"></span>
		<button type="button" class="academy-learn-icon-button" data-wp-on--click="actions.dismissNotice" aria-label="<?php esc_attr_e( 'Dismiss', 'academy' ); ?>">
			<span class="academy-icon academy-icon--close" aria-hidden="true"></span>
		</button>
	</div>
</div>
