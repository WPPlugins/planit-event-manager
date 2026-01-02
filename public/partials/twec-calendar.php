<?php
/**
 * Calendar view template.
 *
 * @package    The_Event_Calendar
 * @subpackage public/partials
 * @since      1.0.0
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local scope, not globals
$view = isset( $atts['view'] ) ? $atts['view'] : 'month';
// Use WordPress query var instead of direct $_GET access (WordPress.org security requirement).
// date is registered as a query var in register_query_vars().
$current_date = sanitize_text_field( get_query_var( 'date' ) );
if ( empty( $current_date ) ) {
	$current_date = current_time( 'Y-m-d' );
}
?>
<div class="twec-calendar-wrapper" data-view="<?php echo esc_attr( $view ); ?>" data-current-date="<?php echo esc_attr( $current_date ); ?>">
	<div class="twec-calendar-header">
		<div class="twec-calendar-nav">
			<button class="twec-nav-btn" data-action="prev"><?php esc_html_e( '← Previous', 'planit-event-manager' ); ?></button>
			<h2 class="twec-calendar-title">
				<?php
				// Set initial title.
				try {
					$date_obj = new DateTime( $current_date );
				} catch ( Exception $e ) {
					$date_obj = new DateTime( current_time( 'Y-m-d' ) );
				}
				switch ( $view ) {
					case 'day':
						echo esc_html( $date_obj->format( 'F j, Y' ) );
						break;
					case 'week':
						$start = clone $date_obj;
						$start->modify( 'monday this week' );
						$end = clone $start;
						$end->modify( '+6 days' );
						echo esc_html( $start->format( 'M j' ) . ' - ' . $end->format( 'M j, Y' ) );
						break;
					case 'month':
						echo esc_html( $date_obj->format( 'F Y' ) );
						break;
					case 'year':
						echo esc_html( $date_obj->format( 'Y' ) );
						break;
					default:
						echo esc_html( $date_obj->format( 'F Y' ) );
				}
				?>
			</h2>
			<button class="twec-nav-btn" data-action="next"><?php esc_html_e( 'Next →', 'planit-event-manager' ); ?></button>
		</div>
		<div class="twec-view-switcher">
			<?php
			$day_active   = ( 'day' === $view ) ? 'active' : '';
			$week_active  = ( 'week' === $view ) ? 'active' : '';
			$month_active = ( 'month' === $view ) ? 'active' : '';
			$year_active  = ( 'year' === $view ) ? 'active' : '';
			$photo_active = ( 'photo' === $view ) ? 'active' : '';
			$map_active   = ( 'map' === $view ) ? 'active' : '';
			?>
			<button class="twec-view-btn <?php echo esc_attr( $day_active ); ?>" data-view="day"><?php esc_html_e( 'Day', 'planit-event-manager' ); ?></button>
			<?php if ( TWEC_Premium::is_available( 'week' ) ) : ?>
				<button class="twec-view-btn <?php echo esc_attr( $week_active ); ?>" data-view="week"><?php esc_html_e( 'Week', 'planit-event-manager' ); ?></button>
			<?php endif; ?>
			<button class="twec-view-btn <?php echo esc_attr( $month_active ); ?>" data-view="month"><?php esc_html_e( 'Month', 'planit-event-manager' ); ?></button>
			<?php if ( TWEC_Premium::is_available( 'year' ) ) : ?>
				<button class="twec-view-btn <?php echo esc_attr( $year_active ); ?>" data-view="year"><?php esc_html_e( 'Year', 'planit-event-manager' ); ?></button>
			<?php endif; ?>
			<?php if ( TWEC_Premium::is_available( 'photo' ) ) : ?>
				<button class="twec-view-btn <?php echo esc_attr( $photo_active ); ?>" data-view="photo"><?php esc_html_e( 'Photo', 'planit-event-manager' ); ?></button>
			<?php endif; ?>
			<?php if ( TWEC_Premium::is_available( 'map' ) ) : ?>
				<button class="twec-view-btn <?php echo esc_attr( $map_active ); ?>" data-view="map"><?php esc_html_e( 'Map', 'planit-event-manager' ); ?></button>
			<?php endif; ?>
		</div>
		<button class="twec-today-btn"><?php esc_html_e( 'Today', 'planit-event-manager' ); ?></button>
	</div>
	<div class="twec-calendar-content">
		<div class="twec-calendar-loading">
			<?php esc_html_e( 'Loading calendar...', 'planit-event-manager' ); ?>
		</div>
		<div class="twec-calendar-view">
			<?php
			// Load initial calendar view server-side to avoid AJAX dependency.
			global $twec_public_instance;
			if ( $twec_public_instance ) {
				$initial_html = $twec_public_instance->render_calendar_view( $view, $current_date );
				// Output is already escaped in render methods.
				echo $initial_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				// Fallback: create instance if not available.
				$twec_public_instance = new TWEC_Public();
				$initial_html         = $twec_public_instance->render_calendar_view( $view, $current_date );
				// Output is already escaped in render methods.
				echo $initial_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
	</div>
</div>
<?php
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php if ( TWEC_Premium::is_available( 'rss' ) ) : ?>
	<div class="twec-calendar-rss-link">
		<a href="<?php echo esc_url( home_url( '/feed/events' ) ); ?>" class="button"><?php esc_html_e( 'Subscribe to Events RSS Feed', 'planit-event-manager' ); ?></a>
	</div>
<?php endif; ?>
</div>

