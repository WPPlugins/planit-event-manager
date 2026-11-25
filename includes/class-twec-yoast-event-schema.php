<?php
/**
 * Yoast SEO Event schema graph piece for PlanIt events.
 *
 * @package PlanIt_Event_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( '\Yoast\WP\SEO\Generators\Schema\Abstract_Schema_Piece' ) ) {

	/**
	 * Injects PlanIt Event data into Yoast's schema graph on single event pages.
	 */
	class TWEC_Yoast_Event_Schema extends \Yoast\WP\SEO\Generators\Schema\Abstract_Schema_Piece {

		/**
		 * Whether this graph piece should be added.
		 *
		 * @return bool
		 */
		public function is_needed() {
			if ( ! is_singular( 'twec_event' ) || ! class_exists( 'TWEC_SEO', false ) ) {
				return false;
			}

			return true;
		}

		/**
		 * Build the Event schema node from PlanIt event data.
		 *
		 * @return array<string, mixed>|false
		 */
		public function generate() {
			$event_id = 0;
			if ( isset( $this->context->indexable->object_id ) ) {
				$event_id = (int) $this->context->indexable->object_id;
			}
			if ( $event_id < 1 ) {
				$event_id = (int) get_queried_object_id();
			}

			$entity = TWEC_SEO::get_event_schema_entity( $event_id );
			if ( empty( $entity ) ) {
				return false;
			}

			if ( ! empty( $this->context->canonical ) ) {
				$entity['@id'] = $this->context->canonical . '#planit-event';
			}

			return $entity;
		}
	}
}
