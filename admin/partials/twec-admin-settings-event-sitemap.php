<?php
/**
 * Event sitemap page controls (shared by free + premium settings).
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial: included from inside a function, so these variables are local, not global.

if ( ! class_exists( 'TWEC_Event_Sitemap', false ) ) {
	return;
}

$sitemap_page     = TWEC_Event_Sitemap::get_page();
$sitemap_page_url = TWEC_Event_Sitemap::get_page_url();
?>
<div id="twec-event-sitemap-settings" class="twec-settings-section" style="margin-top: 30px; padding: 20px; background: #fff; border: 1px solid #ccd0d4;">
	<h2><?php esc_html_e( 'Event sitemap page', 'planit-event-manager' ); ?></h2>
	<p>
		<?php esc_html_e( 'Optionally create a public HTML sitemap page that lists all events (grouped by month by default). Useful for visitors and search engines. The page includes ItemList structured data.', 'planit-event-manager' ); ?>
		<?php if ( class_exists( 'TWEC_Event_Sitemap', false ) ) : ?>
			<a href="<?php echo esc_url( TWEC_Event_Sitemap::get_admin_page_url() ); ?>"><?php esc_html_e( 'Open Event Sitemap screen', 'planit-event-manager' ); ?></a>
		<?php endif; ?>
	</p>
	<?php if ( $sitemap_page instanceof WP_Post && $sitemap_page_url ) : ?>
		<p>
			<strong><?php esc_html_e( 'Status:', 'planit-event-manager' ); ?></strong>
			<?php esc_html_e( 'Active', 'planit-event-manager' ); ?>
			—
			<a href="<?php echo esc_url( $sitemap_page_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View page', 'planit-event-manager' ); ?></a>
			|
			<a href="<?php echo esc_url( get_edit_post_link( $sitemap_page->ID, 'raw' ) ); ?>"><?php esc_html_e( 'Edit page', 'planit-event-manager' ); ?></a>
		</p>
		<p class="description">
			<?php esc_html_e( 'Shortcode on the page:', 'planit-event-manager' ); ?>
			<code>[twec_event_sitemap]</code>
			<?php esc_html_e( 'Options:', 'planit-event-manager' ); ?>
			<code>[twec_event_sitemap past_events="show" group_by="category"]</code>
		</p>
		<form method="post" action="" style="margin-top: 12px;">
			<?php wp_nonce_field( 'twec_remove_event_sitemap_page' ); ?>
			<?php submit_button( __( 'Remove Event Sitemap Page', 'planit-event-manager' ), 'delete', 'twec_remove_event_sitemap_page', false ); ?>
		</form>
	<?php else : ?>
		<form method="post" action="" style="margin-top: 12px;">
			<?php wp_nonce_field( 'twec_create_event_sitemap_page' ); ?>
			<?php submit_button( __( 'Create Event Sitemap Page', 'planit-event-manager' ), 'primary', 'twec_create_event_sitemap_page', false ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'Creates a published page (default slug: event-sitemap) with the [twec_event_sitemap] shortcode. You can also add the shortcode to any page manually.', 'planit-event-manager' ); ?></p>
	<?php endif; ?>

	<?php if ( class_exists( 'TWEC_Xml_Sitemap', false ) && TWEC_Xml_Sitemap::is_enabled() ) : ?>
		<hr style="margin: 24px 0;" />
		<h3><?php esc_html_e( 'XML sitemap (Google & Bing)', 'planit-event-manager' ); ?></h3>
		<p><?php esc_html_e( 'Submit this URL in Google Search Console or Bing Webmaster Tools. The sitemap lists published event pages, your events archive, and the HTML sitemap page when it exists.', 'planit-event-manager' ); ?></p>
		<p>
			<strong><?php esc_html_e( 'Submit URL:', 'planit-event-manager' ); ?></strong>
			<a href="<?php echo esc_url( TWEC_Xml_Sitemap::get_submission_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( TWEC_Xml_Sitemap::get_submission_url() ); ?></a>
		</p>
		<p class="description">
			<?php esc_html_e( 'Standalone URL:', 'planit-event-manager' ); ?>
			<code><?php echo esc_html( TWEC_Xml_Sitemap::get_standalone_url() ); ?></code>
			<?php if ( TWEC_Xml_Sitemap::wp_sitemaps_active() ) : ?>
				<br />
				<?php esc_html_e( 'WordPress sitemap:', 'planit-event-manager' ); ?>
				<code><?php echo esc_html( TWEC_Xml_Sitemap::get_wp_sitemap_url() ); ?></code>
			<?php endif; ?>
			<br />
			<?php esc_html_e( 'If you see a 404, use “Flush Permalinks” below (or Settings → Permalinks → Save), then try the link again.', 'planit-event-manager' ); ?>
		</p>
	<?php elseif ( class_exists( 'TWEC_Xml_Sitemap', false ) ) : ?>
		<hr style="margin: 24px 0;" />
		<p class="description"><?php esc_html_e( 'XML event sitemap is disabled. Enable it under XML event sitemap in the settings form above.', 'planit-event-manager' ); ?></p>
	<?php endif; ?>
</div>
