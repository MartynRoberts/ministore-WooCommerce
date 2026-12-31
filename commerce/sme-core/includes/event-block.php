<?php
/**
 * Server-rendered event lists and detail pages.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/**
 * Keep only the earliest rows after each batch, independent of publication order.
 *
 * @param array  $args Display options.
 * @param string $category Optional slug.
 */
function event_rows( array $args, string $category ): array {
	$now   = apply_filters( 'sme_availability_now', current_datetime() );
	$query = array(
		'post_type'      => 'sme_event',
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => 50,
		'paged'          => 1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
	);
	if ( $args['event'] ) {
		$query['p'] = $args['event'];
	}
	if ( $category ) {
		$query['tax_query'] = array(
			array(
				'taxonomy' => 'sme_event_category',
				'field'    => 'slug',
				'terms'    => $category,
			),
		);
	}
	$rows = array();
	do {
		$posts = get_posts( $query );
		foreach ( $posts as $post ) {
			$event = get_post_meta( $post->ID, EVENT_META, true );
			if ( 'sme_event' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password || ! $event || ( 'featured' === $args['layout'] && ! $event['featured'] ) ) {
				continue;
			}
			foreach ( event_occurrences( $event, $now, $args['days'] ) as $row ) {
				$rows[] = array( 'id' => $post->ID ) + $row;
			}
		}
		usort( $rows, static fn( $a, $b ) => array( $a['from'], $a['id'], $a['original'] ) <=> array( $b['from'], $b['id'], $b['original'] ) );
		$rows = array_slice( $rows, 0, max( 1, min( 50, $args['limit'] ) ) );
		$more = 50 === count( $posts );
		++$query['paged'];
	} while ( ! $args['event'] && $more );
	return $rows;
}

/**
 * Render one occurrence. Never show ticket instructions on a cancellation.
 *
 * @param array  $row Occurrence.
 * @param string $layout Presentation.
 * @param bool   $single Already on the detail page.
 */
function event_item( array $row, string $layout, bool $single ): string {
	$id    = $row['id'];
	$title = esc_html( get_the_title( $id ) );
	$group = 'grouped' === $layout;
	$tag   = $group ? 'h3' : 'h2';
	$html  = '<li>';
	if ( ! $single ) {
		if ( in_array( $layout, array( 'cards', 'featured', 'detail' ), true ) ) {
			$html .= get_the_post_thumbnail( $id, 'medium_large' );
		}
		if ( is_post_type_viewable( 'sme_event' ) ) {
			$title = '<a href="' . esc_url( get_permalink( $id ) ) . '">' . $title . '</a>';
		}
		$html .= "<$tag>$title</$tag>";
	}
	if ( $row['cancelled'] ) {
		$html .= '<strong class="event-cancelled">' . esc_html__( 'Cancelled', 'sme-core' ) . '</strong> ';
	}
	if ( isset( $row['changes'][ $row['original'] ]['date'] ) ) {
		/* translators: %s: original local date. */
		$html .= '<strong>' . esc_html( sprintf( __( 'Rescheduled from %s', 'sme-core' ), $row['original'] ) ) . '</strong> ';
	}
	$from  = $row['from'];
	$html .= '<time datetime="' . esc_attr( $from->format( DATE_ATOM ) ) . '">' . esc_html( wp_date( $group ? 'H:i' : 'l j F Y, H:i', $from->getTimestamp() ) ) . '</time>';
	if ( $row['end'] ) {
		$format = $row['end'] < $row['start'] ? 'D j M H:i' : 'H:i';
		$html  .= ' &ndash; <time datetime="' . esc_attr( $row['to']->format( DATE_ATOM ) ) . '">' . esc_html( wp_date( $format, $row['to']->getTimestamp() ) ) . '</time>';
	}
	$location = event_locations()[ $row['location'] ] ?? __( 'Location to be confirmed', 'sme-core' );
	$html    .= ' &middot; ' . esc_html( $location );
	if ( 'compact' !== $layout ) {
		if ( $row['host'] ) {
			/* translators: %s: event host. */
			$html .= '<p>' . esc_html( sprintf( __( 'Hosted by %s', 'sme-core' ), $row['host'] ) ) . '</p>';
		}
		if ( $row['description'] ) {
			$html .= '<p>' . nl2br( esc_html( $row['description'] ) ) . '</p>';
		}
		if ( ! $row['cancelled'] ) {
			if ( $row['admission'] || $row['tickets'] ) {
				$html .= '<p>' . esc_html( trim( $row['admission'] . ' ' . $row['tickets'] ) ) . '</p>';
			}
			if ( $row['url'] ) {
				/* translators: %s: event title. */
				$html .= '<a data-wi-click="ticket" href="' . esc_url( $row['url'], array( 'https' ) ) . '">' . esc_html( sprintf( __( 'Book tickets for %s', 'sme-core' ), get_the_title( $id ) ) ) . '</a>';
			}
		}
	}
	return $html . '</li>';
}

/**
 * Ordinary links remain functional without scripting.
 *
 * @param array $args Validated block attributes.
 */
function render_events( array $args ): string {
	$layout   = $args['layout'];
	$single   = ! empty( $args['single'] );
	$html     = '<div class="wp-block-sme-core-events events-' . esc_attr( $layout ) . '">';
	$category = '';
	if ( ! $single && $args['filters'] ) {
		$terms   = get_terms( array( 'taxonomy' => 'sme_event_category' ) );
		$choices = array( '' => __( 'All events', 'sme-core' ) ) + ( is_wp_error( $terms ) ? array() : wp_list_pluck( $terms, 'name', 'slug' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public filter.
		$slug     = isset( $_GET['event_category'] ) && is_string( $_GET['event_category'] ) ? sanitize_title( wp_unslash( $_GET['event_category'] ) ) : '';
		$category = isset( $choices[ $slug ] ) ? $slug : '';
		$html    .= '<div class="event-filters">';
		foreach ( $choices as $value => $label ) {
			$url   = add_query_arg( 'event_category', '' === $value ? false : $value, get_permalink() );
			$html .= '<a href="' . esc_url( $url ) . '"' . ( $category === (string) $value ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		$html .= '</div>';
	}
	$rows = event_rows( $args, $category );
	if ( ! $rows ) {
		return $html . '<p>' . esc_html__( 'No upcoming events in this period. Please check back soon.', 'sme-core' ) . '</p></div>';
	}
	if ( $single ) {
		$html .= '<span hidden data-wi-view="event"></span>';
	}
	$previous = '';
	foreach ( $rows as $row ) {
		$date = $row['from']->format( 'Y-m-d' );
		if ( 'grouped' === $layout && $date !== $previous ) {
			$html .= ( $previous ? '</ul>' : '' ) . '<h2>' . esc_html( wp_date( 'l j F Y', $row['from']->getTimestamp() ) ) . '</h2><ul>';
		} elseif ( ! $previous ) {
			$html .= '<ul>';
		}
		$html    .= event_item( $row, $layout, $single );
		$previous = $date;
	}
	return $html . '</ul></div>';
}

add_action(
	'template_redirect',
	static function () {
		if ( is_singular( 'sme_event' ) || has_block( 'sme-core/events' ) ) {
			nocache_headers();
		}
	}
);
add_filter(
	'the_content',
	static function ( $content ) {
		if ( is_singular( 'sme_event' ) && get_the_ID() === get_queried_object_id() && ! post_password_required() ) {
			return render_events(
				array(
					'single' => true,
					'event'  => get_the_ID(),
					'layout' => 'detail',
					'days'   => 90,
					'limit'  => 10,
				)
			);
		}
		return $content;
	}
);
wp_register_script( 'sme-event-editor', plugins_url( '../event-editor.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ), '1', true );
register_block_type(
	'sme-core/events',
	array(
		'api_version'           => 3,
		'title'                 => __( 'Events', 'sme-core' ),
		'category'              => 'widgets',
		'editor_script_handles' => array( 'sme-event-editor' ),
		'render_callback'       => __NAMESPACE__ . '\render_events',
		'attributes'            => array(
			'layout'  => array(
				'type'    => 'string',
				'default' => 'upcoming',
				'enum'    => array( 'upcoming', 'grouped', 'compact', 'cards', 'featured', 'detail' ),
			),
			'filters' => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'days'    => array(
				'type'    => 'integer',
				'default' => 14,
				'minimum' => 1,
				'maximum' => 90,
			),
			'limit'   => array(
				'type'    => 'integer',
				'default' => 10,
				'minimum' => 1,
				'maximum' => 50,
			),
			'event'   => array(
				'type'    => 'integer',
				'default' => 0,
				'minimum' => 0,
			),
		),
	)
);
