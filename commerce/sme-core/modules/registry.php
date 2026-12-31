<?php
/**
 * Content definitions shared by setup and the active plugin. No hooks on include.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/** Define native record types. Only selected registration callbacks run. */
function module_types(): array {
	static $registry;
	if ( isset( $registry ) ) {
		return $registry;
	}
	$record   = array(
		'requires' => array(),
		'register' => __NAMESPACE__ . '\register_module_record',
		'public'   => true,
		'cap'      => 'page',
		'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
	);
	$registry = array(
		'testimonials'   => array(
			'type'     => 'sme_testimonial',
			'block'    => 'sme-core/testimonials',
			'icon'     => 'format-quote',
			'public'   => false,
			'register' => __NAMESPACE__ . '\register_shared_record',
			'help'     => __( 'Share verified quotations with permission.', 'sme-core' ),
			'labels'   => array(
				'name'          => __( 'Testimonials', 'sme-core' ),
				'singular_name' => __( 'Testimonial', 'sme-core' ),
				'add_new_item'  => __( 'Add Testimonial', 'sme-core' ),
				'edit_item'     => __( 'Edit Testimonial', 'sme-core' ),
			),
		) + $record,
		'accreditations' => array(
			'type'     => 'sme_accreditation',
			'block'    => 'sme-core/accreditations',
			'icon'     => 'awards',
			'public'   => false,
			'register' => __NAMESPACE__ . '\register_shared_record',
			'help'     => __( 'Show approved badges and check expiry dates.', 'sme-core' ),
			'labels'   => array(
				'name'          => __( 'Accreditations', 'sme-core' ),
				'singular_name' => __( 'Accreditation', 'sme-core' ),
				'add_new_item'  => __( 'Add Accreditation', 'sme-core' ),
				'edit_item'     => __( 'Edit Accreditation', 'sme-core' ),
			),
		) + $record,
		'faqs'           => array(
			'type'     => 'sme_faq',
			'block'    => 'sme-core/faqs',
			'icon'     => 'editor-help',
			'public'   => false,
			'register' => __NAMESPACE__ . '\register_shared_record',
			'help'     => __( 'Reuse answers across pages.', 'sme-core' ),
			'labels'   => array(
				'name'          => __( 'FAQs', 'sme-core' ),
				'singular_name' => __( 'FAQ', 'sme-core' ),
				'add_new_item'  => __( 'Add FAQ', 'sme-core' ),
				'edit_item'     => __( 'Edit FAQ', 'sme-core' ),
			),
		) + $record,
		'events'         => array(
			'type'     => 'sme_event',
			'icon'     => 'calendar-alt',
			'public'   => false,
			'register' => __NAMESPACE__ . '\register_events',
			'help'     => __( 'Publish upcoming events, repeat dates and cancellations.', 'sme-core' ),
			'labels'   => array(
				'name'          => __( 'Events', 'sme-core' ),
				'singular_name' => __( 'Event', 'sme-core' ),
				'add_new_item'  => __( 'Add event', 'sme-core' ),
				'edit_item'     => __( 'Edit event', 'sme-core' ),
			),
		) + $record,
		'menus'          => array(
			'type'     => 'sme_menu_item',
			'icon'     => 'food',
			'public'   => false,
			'register' => __NAMESPACE__ . '\register_menus',
			'help'     => __( 'Share prices, descriptions and availability across menus.', 'sme-core' ),
			'labels'   => array(
				'name'          => __( 'Menu items', 'sme-core' ),
				'singular_name' => __( 'Menu item', 'sme-core' ),
				'add_new_item'  => __( 'Add menu item', 'sme-core' ),
				'edit_item'     => __( 'Edit menu item', 'sme-core' ),
			),
		) + $record,
		'services'       => array(
			'type'     => 'sme_service',
			'slug'     => 'service-detail',
			'icon'     => 'clipboard',
			'help'     => __( 'Give each service its own page to explain what you offer and how customers can enquire.', 'sme-core' ),
			'schema'   => 'Service',
			'listing'  => array( __( 'Service records', 'sme-core' ), __( 'Details of new services will appear here once published.', 'sme-core' ) ),
			'labels'   => array(
				'name'          => __( 'Services', 'sme-core' ),
				'singular_name' => __( 'Service', 'sme-core' ),
				'add_new_item'  => __( 'Add service', 'sme-core' ),
				'edit_item'     => __( 'Edit service', 'sme-core' ),
				'not_found'     => __( 'No services found.', 'sme-core' ),
			),
			'template' => array( array( 'core/paragraph', array( 'placeholder' => __( 'Describe the service, who it helps and what it includes.', 'sme-core' ) ) ) ),
		) + $record,
		'projects'       => array(
			'type'     => 'sme_project',
			'slug'     => 'project-detail',
			'icon'     => 'portfolio',
			'help'     => __( 'Show completed work with a separate case study for each project.', 'sme-core' ),
			'listing'  => array( __( 'Project records', 'sme-core' ), __( 'New case studies will appear here once published.', 'sme-core' ) ),
			'shortcut' => __( 'Add a project', 'sme-core' ),
			'guide'    => array(
				__( 'Adding a project', 'sme-core' ),
				__( 'Start with a short description. Add a featured photograph and a useful image description. Preview the project before publishing.', 'sme-core' ),
			),
			'labels'   => array(
				'name'          => __( 'Projects', 'sme-core' ),
				'singular_name' => __( 'Project', 'sme-core' ),
				'add_new_item'  => __( 'Add project', 'sme-core' ),
				'edit_item'     => __( 'Edit project', 'sme-core' ),
				'not_found'     => __( 'No projects found.', 'sme-core' ),
			),
			'template' => array(
				array( 'core/paragraph', array( 'placeholder' => __( 'Introduce the project and its location, if appropriate.', 'sme-core' ) ) ),
				array( 'core/heading', array( 'content' => __( 'Challenge', 'sme-core' ) ) ),
				array( 'core/paragraph', array( 'placeholder' => __( 'Describe what the client needed.', 'sme-core' ) ) ),
				array( 'core/heading', array( 'content' => __( 'Outcome', 'sme-core' ) ) ),
				array( 'core/paragraph', array( 'placeholder' => __( 'Describe the result and add approved images.', 'sme-core' ) ) ),
			),
		) + $record,
	);
	return $registry;
}

/**
 * Require explicit opt-in for prerequisites and return dependency-first order.
 *
 * @param array $selected Requested IDs.
 * @param array $registry Available definitions.
 */
function resolve_modules( array $selected, array $registry ): array|\WP_Error {
	if ( ! array_is_list( $selected ) || count( $selected ) !== count( array_unique( array_filter( $selected, 'is_string' ) ) ) || array_diff( $selected, array_keys( $registry ) ) ) {
		return new \WP_Error( 'invalid_modules', __( 'Choose each listed content module at most once. Check the module identifiers.', 'sme-core' ) );
	}
	$pending = array_intersect_key( $registry, array_flip( $selected ) );
	$ordered = array();
	while ( $pending ) {
		$before = count( $pending );
		foreach ( $pending as $id => $definition ) {
			$missing = array_diff( $definition['requires'], $selected );
			if ( $missing ) {
				/* translators: 1: module name, 2: required module IDs. */
				return new \WP_Error( 'missing_module', sprintf( __( '%1$s requires these modules: %2$s.', 'sme-core' ), $definition['labels']['name'], implode( ', ', $missing ) ) );
			}
			if ( ! array_diff( $definition['requires'], $ordered ) ) {
				$ordered[] = $id;
				unset( $pending[ $id ] );
			}
		}
		if ( count( $pending ) === $before ) {
			return new \WP_Error( 'circular_modules', __( 'Circular content module dependencies. Review the module definitions.', 'sme-core' ) );
		}
	}
	return $ordered;
}
