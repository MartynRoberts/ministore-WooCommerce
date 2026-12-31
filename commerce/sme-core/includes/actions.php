<?php
/**
 * Public customer actions.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

const ACTION_ICONS = array(
	'arrow' => '→',
	'phone' => '☎',
	'mail'  => '✉',
	'pin'   => '⌖',
);

/** Exact destinations reviewed during provisioning. */
function approved_action_urls(): array {
	return get_option( 'sme_core_client_brief', array() )['integrations']['approvedUrls'] ?? array();
}

/**
 * No credentials, relative references or alternate protocols.
 *
 * @param mixed $url Candidate public destination.
 */
function valid_action_url( mixed $url ): bool {
	return is_string( $url ) && strlen( $url ) <= 300 && str_starts_with( $url, 'https://' )
		&& filter_var( $url, FILTER_VALIDATE_URL ) && ! wp_parse_url( $url, PHP_URL_USER )
		&& ! str_contains( explode( '/', substr( $url, 8 ) )[0], '@' )
		&& esc_url_raw( $url, array( 'https' ) ) === $url;
}

/**
 * Validate one complete action, including its destination type.
 *
 * @param mixed $row      Action settings.
 * @param array $approved Approved external targets.
 */
function valid_action( mixed $row, array $approved ): bool {
	if ( ! is_array( $row ) || array_diff( array_keys( $row ), array( 'id', 'type', 'label', 'icon', 'target' ) )
		|| array_filter( $row, static fn( $v ) => ! is_string( $v ) ) ) {
		return false;
	}
	$id     = $row['id'] ?? '';
	$label  = $row['label'] ?? '';
	$target = $row['target'] ?? '';
	$icon   = $row['icon'] ?? '';
	if ( ! preg_match( '/^[a-z][a-z0-9-]{0,39}$/D', $id ) || in_array( $id, array( 'primary', 'secondary' ), true )
		|| '' === $label || mb_strlen( $label ) > 70 || sanitize_text_field( $label ) !== $label
		|| ( '' !== $icon && ! isset( ACTION_ICONS[ $icon ] ) ) || strlen( $target ) > 300 ) {
		return false;
	}
	return match ( $row['type'] ?? '' ) {
		'page', 'reservation' => (bool) preg_match( '~^[a-z0-9-]+(?:/[a-z0-9-]+)*(?:#[a-zA-Z][\w-]*)?$~D', $target ),
		'anchor' => (bool) preg_match( '/^#[a-zA-Z][\w-]*$/D', $target ),
		'external' => valid_action_url( $target ) && in_array( $target, $approved, true ),
		'phone', 'email', 'directions', 'enquiry', 'booking' => '' === $target,
		default => false,
	};
}

/**
 * Render a shared slot or a specific stable ID.
 *
 * @param array  $data Public business fields.
 * @param string $slot Placement selection.
 */
function customer_action( array $data, string $slot = 'primary' ): string {
	if ( ! isset( $data['actions'] ) ) {
		return 'primary' === $slot ? public_action( $data ) : '';
	}
	$rows = $data['actions'];
	$row  = match ( $slot ) {
		'primary' => $rows[0] ?? null,
		'secondary' => $rows[1] ?? null,
		default => array_column( $rows, null, 'id' )[ $slot ] ?? null,
	};
	if ( ! valid_action( $row, approved_action_urls() ) ) {
		return '';
	}
	$target = $row['target'] ?? '';
	$icon   = ACTION_ICONS[ $row['icon'] ?? '' ] ?? '';
	$label  = ( $icon ? '<span aria-hidden="true">' . esc_html( $icon ) . '</span> ' : '' ) . esc_html( $row['label'] );
	$class  = 'wp-element-button' . ( 'secondary' === $slot ? ' sme-secondary' : '' );
	if ( 'directions' === $row['type'] && ! empty( $data['travel'] ) ) {
		return '<details class="sme-travel"><summary data-wi-click="route" class="' . $class . '">' . $label . '</summary><div>' . nl2br( esc_html( $data['travel'] ) ) . '</div></details>';
	}
	if ( in_array( $row['type'], array( 'page', 'reservation' ), true ) ) {
		$parts = explode( '#', $target );
		$page  = get_page_by_path( $parts[0], OBJECT, array( 'page' ) );
		$url   = contact_url( array( 'contact_page' => $page->ID ?? 0 ) );
		if ( $url && isset( $parts[1] ) ) {
			$url .= '#' . $parts[1];
		}
	} else {
		$url = match ( $row['type'] ) {
			'phone' => ! empty( $data['phone'] ) ? phone_url( $data['phone'] ) : '',
			'email' => is_email( $data['email'] ?? '' ) ? 'mailto:' . $data['email'] : '',
			'directions' => valid_action_url( $data['directions'] ?? '' ) ? $data['directions'] : '',
			'booking' => reservation_link( $data ),
			'enquiry' => active_form() ? contact_url( $data ) : '',
			default => $target,
		};
	}
	$intent = match ( $row['type'] ) {
		'booking' => ' data-wi-click="reserve"',
		'directions' => ' data-wi-click="route"',
		default => '',
	};
	return $url ? '<a' . $intent . ' class="' . $class . '" href="' . esc_url( $url ) . '">' . $label . '</a>' : '';
}
