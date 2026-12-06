<?php
/**
 * XML event sitemap settings (inside main Events → Settings form).
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template partial: included from inside a function, so these variables are local, not global.

if ( ! class_exists( 'TWEC_Xml_Sitemap', false ) ) {
	return;
}

$event_xml_sitemap            = isset( $settings['event_xml_sitemap'] ) ? (string) $settings['event_xml_sitemap'] : 'yes';
$event_xml_sitemap_past_events = isset( $settings['event_xml_sitemap_past_events'] ) ? (string) $settings['event_xml_sitemap_past_events'] : 'default';
?>
<tr>
	<th scope="row"><?php esc_html_e( 'XML event sitemap', 'planit-event-manager' ); ?></th>
	<td>
		<select name="twec_settings[event_xml_sitemap]" id="event_xml_sitemap">
			<option value="yes" <?php selected( $event_xml_sitemap, 'yes' ); ?>><?php esc_html_e( 'Enabled', 'planit-event-manager' ); ?></option>
			<option value="no" <?php selected( $event_xml_sitemap, 'no' ); ?>><?php esc_html_e( 'Disabled', 'planit-event-manager' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Outputs a Google/Bing-compatible XML sitemap of event URLs. Also registers with WordPress core sitemaps when enabled on your site.', 'planit-event-manager' ); ?></p>
	</td>
</tr>
<tr>
	<th scope="row"><?php esc_html_e( 'XML sitemap: past events', 'planit-event-manager' ); ?></th>
	<td>
		<select name="twec_settings[event_xml_sitemap_past_events]" id="event_xml_sitemap_past_events">
			<option value="default" <?php selected( $event_xml_sitemap_past_events, 'default' ); ?>><?php esc_html_e( 'Same as “Hide Past Events”', 'planit-event-manager' ); ?></option>
			<option value="hide" <?php selected( $event_xml_sitemap_past_events, 'hide' ); ?>><?php esc_html_e( 'Hide past events', 'planit-event-manager' ); ?></option>
			<option value="show" <?php selected( $event_xml_sitemap_past_events, 'show' ); ?>><?php esc_html_e( 'Include past events', 'planit-event-manager' ); ?></option>
		</select>
	</td>
</tr>
