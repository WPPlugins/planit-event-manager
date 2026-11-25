<?php
/**
 * Event sitemap shortcode template.
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template locals.
$archive_url = get_post_type_archive_link( 'twec_event' );
?>
<nav class="twec-event-sitemap" aria-label="<?php esc_attr_e( 'Event sitemap', 'planit-event-manager' ); ?>">
	<?php if ( $archive_url ) : ?>
		<p class="twec-event-sitemap-intro">
			<?php esc_html_e( 'Browse all events below or view the main events archive:', 'planit-event-manager' ); ?>
			<a href="<?php echo esc_url( $archive_url ); ?>"><?php esc_html_e( 'Events archive', 'planit-event-manager' ); ?></a>
		</p>
	<?php endif; ?>

	<?php if ( empty( $events ) ) : ?>
		<p class="twec-event-sitemap-empty"><?php esc_html_e( 'No events found.', 'planit-event-manager' ); ?></p>
	<?php else : ?>
		<?php foreach ( $groups as $group_label => $group_events ) : ?>
			<?php if ( empty( $group_events ) ) : ?>
				<?php continue; ?>
			<?php endif; ?>
			<section class="twec-event-sitemap-group">
				<?php if ( 'none' !== $group_by ) : ?>
					<h2 class="twec-event-sitemap-group-title"><?php echo esc_html( (string) $group_label ); ?></h2>
				<?php endif; ?>
				<ul class="twec-event-sitemap-list">
					<?php foreach ( $group_events as $event ) : ?>
						<?php
						if ( ! $event instanceof WP_Post ) {
							continue;
						}
						$event_url  = get_permalink( $event );
						$date_line  = $show_dates ? TWEC_Event_Sitemap::format_event_date_line( (int) $event->ID ) : '';
						$venue_id   = (int) get_post_meta( $event->ID, '_twec_event_venue', true );
						$venue_name = '';
						if ( $venue_id > 0 ) {
							$venue_name = get_the_title( $venue_id );
						}
						?>
						<li class="twec-event-sitemap-item">
							<a class="twec-event-sitemap-link" href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( get_the_title( $event ) ); ?></a>
							<?php if ( $date_line ) : ?>
								<span class="twec-event-sitemap-date"><?php echo esc_html( $date_line ); ?></span>
							<?php endif; ?>
							<?php if ( $venue_name ) : ?>
								<span class="twec-event-sitemap-venue"><?php echo esc_html( $venue_name ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>
</nav>
<?php
/**
 * Fires after the event sitemap markup is rendered.
 *
 * @param array<int, WP_Post> $events Events included in the sitemap.
 */
do_action( 'twec_after_event_sitemap_render', $events );
