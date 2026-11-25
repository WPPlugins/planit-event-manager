<?php
/**
 * Diagnostics when Event Sitemap settings UI is missing or debug is forced.
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'twec_event_sitemap_collect_settings_debug' ) ) {
	/**
	 * Collect visibility checks for the Event Sitemap settings UI.
	 *
	 * @return array<string, mixed>
	 */
	function twec_event_sitemap_collect_settings_debug() {
		$free_basename     = 'planit-event-manager/planit-event-manager.php';
		$premium_basename  = 'planit-event-manager-premium/planit-event-manager-premium.php';
		$active_plugins    = (array) get_option( 'active_plugins', array() );
		$dir_defined       = defined( 'PLANIT_EVENT_MANAGER_DIR' );
		$planit_dir        = $dir_defined ? (string) PLANIT_EVENT_MANAGER_DIR : '';
		$class_file        = $dir_defined ? $planit_dir . 'includes/class-twec-event-sitemap.php' : '';
		$partial_file      = $dir_defined ? $planit_dir . 'admin/partials/twec-admin-settings-event-sitemap.php' : '';
		$class_exists      = class_exists( 'TWEC_Event_Sitemap', false );
		$class_booted      = $class_exists && is_callable( array( 'TWEC_Event_Sitemap', 'is_booted' ) ) && TWEC_Event_Sitemap::is_booted();
		$settings_screen   = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$settings_template = defined( 'TWEC_PLUGIN_DIR' ) ? 'premium (TWEC_PLUGIN_DIR)' : 'free (PLANIT_EVENT_MANAGER_DIR)';

		$checks = array(
			'free_plugin_active'        => in_array( $free_basename, $active_plugins, true ),
			'premium_plugin_active'     => in_array( $premium_basename, $active_plugins, true ),
			'planit_event_manager_dir'  => $dir_defined,
			'planit_dir_path'           => $planit_dir,
			'class_file_readable'       => '' !== $class_file && is_readable( $class_file ),
			'class_file_path'           => $class_file,
			'twec_event_sitemap_class'  => $class_exists,
			'twec_event_sitemap_booted' => $class_booted,
			'settings_partial_readable' => '' !== $partial_file && is_readable( $partial_file ),
			'settings_partial_path'     => $partial_file,
			'post_type_twec_event'      => post_type_exists( 'twec_event' ),
			'settings_template'         => $settings_template,
			'current_screen_id'         => $settings_screen ? (string) $settings_screen->id : '',
			'wp_debug'                  => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'force_debug_constant'      => defined( 'TWEC_EVENT_SITEMAP_DEBUG' ) && TWEC_EVENT_SITEMAP_DEBUG,
		);

		$checks['ui_should_display'] = $checks['twec_event_sitemap_class'] && $checks['settings_partial_readable'];

		$blockers = array();
		if ( ! $checks['free_plugin_active'] ) {
			$blockers[] = __( 'Free plugin planit-event-manager is not active (required for sitemap files when using Premium).', 'planit-event-manager' );
		}
		if ( ! $checks['planit_event_manager_dir'] ) {
			$blockers[] = __( 'PLANIT_EVENT_MANAGER_DIR is not defined — free companion bootstrap did not run.', 'planit-event-manager' );
		}
		if ( $checks['planit_event_manager_dir'] && ! $checks['class_file_readable'] ) {
			$blockers[] = __( 'class-twec-event-sitemap.php is missing or not readable in the free plugin folder.', 'planit-event-manager' );
		}
		if ( ! $checks['twec_event_sitemap_class'] ) {
			$blockers[] = __( 'TWEC_Event_Sitemap class is not loaded.', 'planit-event-manager' );
		}
		if ( $checks['twec_event_sitemap_class'] && ! $checks['twec_event_sitemap_booted'] ) {
			$blockers[] = __( 'TWEC_Event_Sitemap::init() has not run yet (plugins_loaded hook).', 'planit-event-manager' );
		}
		if ( ! $checks['settings_partial_readable'] ) {
			$blockers[] = __( 'Settings partial twec-admin-settings-event-sitemap.php is missing or not readable.', 'planit-event-manager' );
		}
		if ( ! $checks['post_type_twec_event'] ) {
			$blockers[] = __( 'Post type twec_event is not registered on this request.', 'planit-event-manager' );
		}

		$checks['blockers'] = $blockers;

		return $checks;
	}
}

if ( ! function_exists( 'twec_event_sitemap_should_show_settings_debug' ) ) {
	/**
	 * Whether to render the debug panel on the settings screen.
	 *
	 * @return bool
	 */
	function twec_event_sitemap_should_show_settings_debug() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$debug = twec_event_sitemap_collect_settings_debug();
		$force = (bool) apply_filters(
			'twec_event_sitemap_force_settings_debug',
			( ! empty( $debug['wp_debug'] ) ) || ( ! empty( $debug['force_debug_constant'] ) )
		);

		return $force || empty( $debug['ui_should_display'] );
	}
}

if ( ! function_exists( 'twec_event_sitemap_render_settings_debug_panel' ) ) {
	/**
	 * Output an admin-visible debug panel for Event Sitemap settings visibility.
	 *
	 * @return void
	 */
	function twec_event_sitemap_render_settings_debug_panel() {
		static $twec_sitemap_debug_rendered = false;
		if ( $twec_sitemap_debug_rendered || ! twec_event_sitemap_should_show_settings_debug() ) {
			return;
		}
		$twec_sitemap_debug_rendered = true;

		$debug = twec_event_sitemap_collect_settings_debug();
		?>
		<div id="twec-event-sitemap-debug" class="twec-settings-section notice notice-warning" style="margin-top: 30px; padding: 16px 20px; background: #fff; border-left: 4px solid #dba617;">
			<h2 style="margin-top: 0;"><?php esc_html_e( 'Event Sitemap — debug', 'planit-event-manager' ); ?></h2>
			<p><?php esc_html_e( 'The Create Event Sitemap Page control is hidden because one or more checks below failed. Share this panel when reporting the issue.', 'planit-event-manager' ); ?></p>
			<?php if ( ! empty( $debug['blockers'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Likely causes:', 'planit-event-manager' ); ?></strong></p>
				<ul style="list-style: disc; margin-left: 20px;">
					<?php foreach ( $debug['blockers'] as $blocker ) : ?>
						<li><?php echo esc_html( (string) $blocker ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<table class="widefat striped" style="max-width: 960px;">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Check', 'planit-event-manager' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Value', 'planit-event-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $debug as $key => $value ) : ?>
						<?php
						if ( 'blockers' === $key ) {
							continue;
						}
						if ( is_bool( $value ) ) {
							$display = $value ? 'true' : 'false';
						} elseif ( is_array( $value ) ) {
							$display = wp_json_encode( $value );
						} else {
							$display = (string) $value;
						}
						?>
						<tr>
							<td><code><?php echo esc_html( (string) $key ); ?></code></td>
							<td><code><?php echo esc_html( $display ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description" style="margin-top: 12px;">
				<?php esc_html_e( 'Tip: define TWEC_EVENT_SITEMAP_DEBUG as true in wp-config.php to always show this panel. Remove after troubleshooting.', 'planit-event-manager' ); ?>
			</p>
		</div>
		<?php

		if ( ! empty( $debug['wp_debug'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional troubleshooting output when WP_DEBUG is on.
			error_log( 'PlanIt Event Sitemap settings debug: ' . wp_json_encode( $debug ) );
		}
	}
}

twec_event_sitemap_render_settings_debug_panel();
