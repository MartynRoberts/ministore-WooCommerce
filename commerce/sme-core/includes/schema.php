<?php
/**
 * Extend The SEO Framework's final graph. Never print a second script.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

add_filter( 'the_seo_framework_schema_graph_data', __NAMESPACE__ . '\business_graph', 30, 2 );

/**
 * Map verified public premises only. Never fall back to registered details.
 *
 * @param array  $data Public fields.
 * @param string $type Selected subtype.
 */
function location_schema( array $data, string $type ): array {
	$address = visiting_address( $data );
	if ( ! isset( business_catalogue()[ $type ] ) || empty( $data['name'] ) || ! complete_address( $data ) ) {
		return array();
	}
	$node = array_filter(
		array(
			'@type'        => $type,
			'name'         => $data['name'],
			'address'      => array( '@type' => 'PostalAddress' ) + $address,
			'telephone'    => $data['phone'] ?? '',
			'openingHours' => availability( $data )['weekly'] ?? array(),
		)
	);
	if ( ! empty( $data['coordinates'] ) ) {
		[$lat, $lng] = explode( ',', $data['coordinates'] );
		$node['geo'] = array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => (float) $lat,
			'longitude' => (float) $lng,
		);
	}
	return $node;
}

/**
 * Detect owned entity types including embedded entities.
 *
 * @param array $node Graph or nested entity.
 * @param array $types Conflicting types.
 */
function has_schema_type( array $node, array $types ): bool {
	if ( array_intersect( (array) ( $node['@type'] ?? array() ), $types ) ) {
		return true;
	}
	foreach ( $node as $child ) {
		if ( is_array( $child ) && has_schema_type( $child, $types ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Extend the publisher in place, preserving its identity and provider links.
 *
 * @param array      $graph Final provider entities.
 * @param array|null $args Explicit provider queries are outside the visitor integration.
 */
function business_graph( array $graph, ?array $args = null ): array {
	$services = array();
	$event    = is_singular( 'sme_event' ) && is_post_type_viewable( 'sme_event' ) && in_array( 'events', enabled_modules(), true );
	foreach ( enabled_modules() as $id ) {
		$module = module_types()[ $id ];
		if ( $module['public'] && 'Service' === ( $module['schema'] ?? '' ) ) {
			$services[] = $module['type'];
		}
	}
	if ( null !== $args || is_admin() || is_preview() || is_feed() || ( ! $event && ! is_singular( array_merge( array( 'page', 'post' ), $services ) ) ) ) {
		return $graph;
	}
	$post = get_queried_object();
	if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return $graph;
	}
	foreach ( $graph as $index => $item ) {
		if ( 'WebSite' === ( $item['@type'] ?? '' ) ) {
			$site = $index;
		}
		if ( in_array( 'WebPage', (array) ( $item['@type'] ?? array() ), true ) ) {
			$page = $index;
		}
	}
	if ( ! isset( $site, $page ) || empty( $graph[ $page ]['@id'] ) ) {
		return $graph;
	}
	$publisher = $graph[ $site ]['publisher']['@id'] ?? '';
	$data      = public_business();
	$areas     = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $data['areas'] ?? '' ) ), 'strlen' ) );
	$type      = $data['local_type'] ?? '';
	$catalogue = business_catalogue();
	// Avoid emitting a retired class while the editor chooses a replacement.
	if ( $type && ! isset( $catalogue[ $type ] ) ) {
		$type = 'LocalBusiness';
	}
	$local = location_schema( $data, $type );
	if ( $publisher && $local && ! has_schema_type( $graph, array_keys( $catalogue ) ) ) {
		$owner = &$graph[ $site ]['publisher'];
		foreach ( $graph as $index => $item ) {
			if ( ( $item['@id'] ?? '' ) === $publisher ) {
				$owner = &$graph[ $index ];
				break;
			}
		}
		if ( 'Organization' === ( $owner['@type'] ?? '' ) && empty( $owner['address'] ) && empty( $owner['department'] ) ) {
			$types = array_values( array_unique( array_merge( array( $type ), array_intersect( $data['additional_types'] ?? array(), array_keys( $catalogue ) ) ) ) );
			if ( count( $types ) > 1 && 'LocalBusiness' !== $type ) {
				$local['@type'] = $types;
			}
			if ( ! empty( $data['specialism'] ) ) {
				$local['knowsAbout'] = $data['specialism'];
			}
			if ( $areas ) {
				$local['areaServed'] = $areas;
			}
			if ( is_front_page() || (int) ( $data['contact_page'] ?? 0 ) === $post->ID ) {
				foreach ( $data['branches'] ?? array() as $branch ) {
					$child = location_schema( $branch, $type );
					if ( $child && $child['address'] !== $local['address'] ) {
						$child['@type']        = $local['@type'];
						$child['@id']          = $publisher . '/branch/' . hash( 'sha256', implode( '|', visiting_address( $branch ) ) );
						$local['department'][] = $child;
					}
				}
			}
			if ( 'FoodEstablishment' === $type || in_array( 'FoodEstablishment', $catalogue[ $type ]['parents'] ?? array(), true ) ) {
				if ( 'page' === $post->post_type && in_array( 'menus', enabled_modules(), true ) && has_block( 'sme-core/menu', $post ) && empty( $owner['hasMenu'] ) && ! empty( $graph[ $page ]['url'] ) ) {
					$local['hasMenu'] = $graph[ $page ]['url'];
				}
				if ( 'external' === reservation_settings()['mode'] && ! isset( $owner['acceptsReservations'] ) && reservation_link( $data ) ) {
					$local['acceptsReservations'] = reservation_link( $data );
				}
			}
			$owner = $local + $owner;
		}
		unset( $owner );
	}
	$service = in_array( $post->post_type, $services, true ) || ( 'page' === $post->post_type && '1' === get_post_meta( $post->ID, '_sme_single_service', true ) );
	if ( ! $event && ! $service && 'post' !== $post->post_type ) {
		return $graph;
	}
	$conflicts = match ( true ) {
		$event => array( 'Event' ),
		$service => array( 'Service' ),
		default => array( 'Article', 'NewsArticle', 'BlogPosting' ),
	};
	$url   = $graph[ $page ]['url'] ?? '';
	$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
	if ( ! $url || '' === $title || ! empty( $graph[ $page ]['mainEntity'] ) || has_schema_type( $graph, $conflicts ) ) {
		return $graph;
	}
	$entity = array(
		'@type'            => $service ? 'Service' : 'BlogPosting',
		'@id'              => $url . ( $service ? '#service' : '#article' ),
		'url'              => $url,
		'mainEntityOfPage' => array( '@id' => $graph[ $page ]['@id'] ),
	);
	if ( $publisher ) {
		$entity[ $service ? 'provider' : 'publisher' ] = array( '@id' => $publisher );
	}
	if ( ! empty( $graph[ $page ]['description'] ) ) {
		$entity['description'] = $graph[ $page ]['description'];
	}
	if ( $event ) {
		$details = event_schema( $post, $data );
		if ( ! $details ) {
			return $graph;
		}
		$entity        = $details + $entity;
		$entity['@id'] = $url . '#event';
		unset( $entity['publisher'] );
	} elseif ( $service ) {
		$entity['name'] = $title;
		if ( $areas ) {
			$entity['areaServed'] = $areas;
		}
	} else {
		$entity['headline']      = $title;
		$entity['datePublished'] = get_the_date( DATE_W3C, $post );
		$entity['dateModified']  = get_the_modified_date( DATE_W3C, $post );
		$image                   = get_the_post_thumbnail_url( $post, 'full' );
		if ( $image ) {
			$entity['image'] = $image;
		}
		if ( ! empty( $graph[ $page ]['author'] ) ) {
			$author           = $graph[ $page ]['author'];
			$entity['author'] = empty( $author['@id'] ) ? $author : array( '@id' => $author['@id'] );
		}
	}
	$graph[ $page ]['mainEntity'] = array( '@id' => $entity['@id'] );
	$graph[]                      = $entity;
	return $graph;
}

/**
 * Only single dates with their own public page and verified venue.
 *
 * @param \WP_Post $post Published detail.
 * @param array    $data Public business data.
 */
function event_schema( \WP_Post $post, array $data ): array {
	$event = get_post_meta( $post->ID, EVENT_META, true );
	if ( 'once' !== ( $event['repeat'] ?? '' ) || ! empty( $event['changes'] ) || $event['cancelled'] ) {
		return array();
	}
	$location = hours_locations( $data )[ $event['location'] ] ?? array();
	$row      = event_occurrences( $event, current_datetime(), 90 )[0] ?? null;
	if ( ! $row || empty( $location['name'] ) || ! complete_address( $location ) ) {
		return array();
	}
	return array_filter(
		array(
			'@type'     => 'Event',
			'name'      => wp_strip_all_tags( get_the_title( $post ) ),
			'startDate' => $row['from']->format( DATE_ATOM ),
			'endDate'   => $row['end'] ? $row['to']->format( DATE_ATOM ) : '',
			'location'  => array(
				'@type'   => 'Place',
				'name'    => $location['name'],
				'address' => array( '@type' => 'PostalAddress' ) + visiting_address( $location ),
			),
		)
	);
}
