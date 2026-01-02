<?php
/**
 * Register custom post types and taxonomies.
 *
 * @package    The_Event_Calendar
 * @subpackage includes
 * @since      1.0.0
 * @file       class-twec-post-types.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register custom post types and taxonomies.
 *
 * Handles registration of events, venues, organizers, and related taxonomies.
 */
class TWEC_Post_Types {

	/**
	 * Register custom post types.
	 */
	public function register_post_types() {
		// Register Event post type.
		$labels = array(
			'name'               => _x( 'Events', 'post type general name', 'planit-event-manager' ),
			'singular_name'      => _x( 'Event', 'post type singular name', 'planit-event-manager' ),
			'menu_name'          => _x( 'Events', 'admin menu', 'planit-event-manager' ),
			'name_admin_bar'     => _x( 'Event', 'add new on admin bar', 'planit-event-manager' ),
			'add_new'            => _x( 'Add New', 'event', 'planit-event-manager' ),
			'add_new_item'       => __( 'Add New Event', 'planit-event-manager' ),
			'new_item'           => __( 'New Event', 'planit-event-manager' ),
			'edit_item'          => __( 'Edit Event', 'planit-event-manager' ),
			'view_item'          => __( 'View Event', 'planit-event-manager' ),
			'all_items'          => __( 'All Events', 'planit-event-manager' ),
			'search_items'       => __( 'Search Events', 'planit-event-manager' ),
			'parent_item_colon'  => __( 'Parent Events:', 'planit-event-manager' ),
			'not_found'          => __( 'No events found.', 'planit-event-manager' ),
			'not_found_in_trash' => __( 'No events found in Trash.', 'planit-event-manager' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'events' ),
			'capability_type'    => 'post',
			'has_archive'        => true,
			'hierarchical'       => false,
			'menu_position'      => 20,
			'menu_icon'          => 'dashicons-calendar-alt',
			'supports'           => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' ),
			'show_in_rest'       => true,
		);

		register_post_type( 'twec_event', $args );

		// Register Venue post type.
		$venue_labels = array(
			'name'          => _x( 'Venues', 'post type general name', 'planit-event-manager' ),
			'singular_name' => _x( 'Venue', 'post type singular name', 'planit-event-manager' ),
			'menu_name'     => _x( 'Venues', 'admin menu', 'planit-event-manager' ),
			'add_new_item'  => __( 'Add New Venue', 'planit-event-manager' ),
			'edit_item'     => __( 'Edit Venue', 'planit-event-manager' ),
			'view_item'     => __( 'View Venue', 'planit-event-manager' ),
			'all_items'     => __( 'All Venues', 'planit-event-manager' ),
		);

		$venue_args = array(
			'labels'             => $venue_labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'edit.php?post_type=twec_event',
			'query_var'          => true,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'hierarchical'       => false,
			'supports'           => array( 'title', 'editor', 'custom-fields' ),
		);

		register_post_type( 'twec_venue', $venue_args );

		// Register Organizer post type.
		$organizer_labels = array(
			'name'          => _x( 'Organizers', 'post type general name', 'planit-event-manager' ),
			'singular_name' => _x( 'Organizer', 'post type singular name', 'planit-event-manager' ),
			'menu_name'     => _x( 'Organizers', 'admin menu', 'planit-event-manager' ),
			'add_new_item'  => __( 'Add New Organizer', 'planit-event-manager' ),
			'edit_item'     => __( 'Edit Organizer', 'planit-event-manager' ),
			'view_item'     => __( 'View Organizer', 'planit-event-manager' ),
			'all_items'     => __( 'All Organizers', 'planit-event-manager' ),
		);

		$organizer_args = array(
			'labels'             => $organizer_labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'edit.php?post_type=twec_event',
			'query_var'          => true,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'hierarchical'       => false,
			'supports'           => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
		);

		register_post_type( 'twec_organizer', $organizer_args );
	}

	/**
	 * Register taxonomies.
	 */
	public function register_taxonomies() {
		// Event Categories.
		$category_labels = array(
			'name'              => _x( 'Event Categories', 'taxonomy general name', 'planit-event-manager' ),
			'singular_name'     => _x( 'Event Category', 'taxonomy singular name', 'planit-event-manager' ),
			'search_items'      => __( 'Search Categories', 'planit-event-manager' ),
			'all_items'         => __( 'All Categories', 'planit-event-manager' ),
			'parent_item'       => __( 'Parent Category', 'planit-event-manager' ),
			'parent_item_colon' => __( 'Parent Category:', 'planit-event-manager' ),
			'edit_item'         => __( 'Edit Category', 'planit-event-manager' ),
			'update_item'       => __( 'Update Category', 'planit-event-manager' ),
			'add_new_item'      => __( 'Add New Category', 'planit-event-manager' ),
			'new_item_name'     => __( 'New Category Name', 'planit-event-manager' ),
			'menu_name'         => __( 'Categories', 'planit-event-manager' ),
		);

		register_taxonomy(
			'twec_event_category',
			array( 'twec_event' ),
			array(
				'hierarchical'      => true,
				'labels'            => $category_labels,
				'show_ui'           => true,
				'show_admin_column' => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'event-category' ),
				'show_in_rest'      => true,
			)
		);

		// Event Tags.
		$tag_labels = array(
			'name'                       => _x( 'Event Tags', 'taxonomy general name', 'planit-event-manager' ),
			'singular_name'              => _x( 'Event Tag', 'taxonomy singular name', 'planit-event-manager' ),
			'search_items'               => __( 'Search Tags', 'planit-event-manager' ),
			'popular_items'              => __( 'Popular Tags', 'planit-event-manager' ),
			'all_items'                  => __( 'All Tags', 'planit-event-manager' ),
			'edit_item'                  => __( 'Edit Tag', 'planit-event-manager' ),
			'update_item'                => __( 'Update Tag', 'planit-event-manager' ),
			'add_new_item'               => __( 'Add New Tag', 'planit-event-manager' ),
			'new_item_name'              => __( 'New Tag Name', 'planit-event-manager' ),
			'separate_items_with_commas' => __( 'Separate tags with commas', 'planit-event-manager' ),
			'add_or_remove_items'        => __( 'Add or remove tags', 'planit-event-manager' ),
			'choose_from_most_used'      => __( 'Choose from the most used tags', 'planit-event-manager' ),
			'not_found'                  => __( 'No tags found.', 'planit-event-manager' ),
			'menu_name'                  => __( 'Tags', 'planit-event-manager' ),
		);

		register_taxonomy(
			'twec_event_tag',
			array( 'twec_event' ),
			array(
				'hierarchical'          => false,
				'labels'                => $tag_labels,
				'show_ui'               => true,
				'show_admin_column'     => true,
				'update_count_callback' => '_update_post_term_count',
				'query_var'             => true,
				'rewrite'               => array( 'slug' => 'event-tag' ),
				'show_in_rest'          => true,
			)
		);
	}
}

// Initialize post types - handled by TWEC class.
