<?php
/**
 * Public projections for the Business information block.
 *
 * @package SMECore
 */

namespace SMECore;

defined( 'ABSPATH' ) || exit;

/**
 * Stable location keys only. Unnamed legacy branches keep their static row.
 *
 * @param array $business Public details.
 */
function hours_locations( array $business ): array {
	$places = array( 'main' => $business );
	foreach ( $business['branches'] ?? array() as $branch ) {
		if ( isset( $branch['calendar'] ) ) {
			$places[ $branch['calendar']['id'] ] = $branch;
		}
	}
	return $places;
}

/**
 * Only the text and scheduling hints needed by a visitor.
 *
 * @param array $place One public location.
 */
function hours_snapshot( array $place ): array {
	$rows = array();
	$ids  = array_merge( array( 'primary' ), array_column( $place['calendar']['services'] ?? array(), 'id' ) );
	foreach ( $ids as $id ) {
		$state = availability( $place, $id );
		if ( ! $state ) {
			continue;
		}
		$text = $state['open'] ? __( 'Open now', 'sme-core' ) : __( 'Closed now', 'sme-core' );
		if ( $state['open'] && $state['transition'] ) {
			$text .= ' · ' . __( 'Closes', 'sme-core' ) . ' ' . wp_date( 'D j M H:i T', $state['transition'] );
		}
		if ( $state['next'] ) {
			$text .= ' · ' . __( 'Next opening', 'sme-core' ) . ' ' . wp_date( 'D j M H:i T', $state['next'] );
		}
		$times = array();
		foreach ( $state['today'] as [$start, $end] ) {
			$times[] = wp_date( 'H:i', $start ) . '–' . wp_date( 'H:i', $end );
		}
		$today = __( 'Today', 'sme-core' ) . ' · ' . ( $times ? implode( ', ', $times ) : __( 'Closed', 'sme-core' ) );
		if ( $state['reason'] ) {
			$today .= ' · ' . $state['reason'];
		}
		$rows[ $id ] = array(
			'label'   => $state['label'],
			'status'  => $text,
			'today'   => $today,
			'weekday' => $state['weekday'],
			'refresh' => $state['refresh'],
			'week'    => array_map(
				static fn( $pairs ) => $pairs ? str_replace( '-', '–', implode( ', ', $pairs ) ) : __( 'Closed', 'sme-core' ),
				$state['week']
			),
		);
	}
	return $rows;
}

/**
 * Intentional anonymous, read-only projection. No privileged state or writes.
 * Accept only scalar query parameters, independent of cookies and POST fields.
 */
function public_hours_read(): void {
	$ids   = filter_input( INPUT_GET, 'places', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-z][a-z0-9-]{0,39}(,[a-z][a-z0-9-]{0,39}){0,7}$/D' ) ) );
	$stamp = filter_input( INPUT_GET, 'stamp', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[0-9]{10,16}$/D' ) ) );
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! $ids || ! $stamp ) {
		wp_send_json_error( null, 400 );
	}
	$places = hours_locations( public_business() );
	$wanted = array_intersect_key( $places, array_flip( explode( ',', $ids ) ) );
	header( 'Cache-Control: no-store, max-age=0' );
	wp_send_json(
		array(
			'stamp'  => $stamp,
			'places' => array_map( __NAMESPACE__ . '\hours_snapshot', $wanted ),
		)
	);
}
add_action( 'wp_ajax_nopriv_sme_hours', __NAMESPACE__ . '\public_hours_read' );
add_action( 'wp_ajax_sme_hours', __NAMESPACE__ . '\public_hours_read' );

/**
 * Render a live selection. Keep disclosure and links stable on refresh.
 *
 * @param array $attributes Block settings.
 * @param array $business Public details.
 */
function render_hours( array $attributes, array $business ): void {
	global $wp_locale;
	$view  = $attributes['view'];
	$key   = $attributes['location'] ?? 'main';
	$place = hours_locations( $business )[ $key ] ?? null;
	if ( ! $place ) {
		return;
	}
	$rows      = hours_snapshot( $place );
	$selection = $attributes['service'] ?? 'primary';
	if ( 'all' !== $selection ) {
		$rows = array_intersect_key( $rows, array_flip( explode( ',', $selection ) ) );
	}
	if ( ! $rows ) {
		return;
	}
	if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		wp_enqueue_script( 'sme-hours', plugins_url( 'hours.js', __DIR__ ), array(), (string) filemtime( dirname( __DIR__ ) . '/hours.js' ), true );
	}
	?>
	<div class="sme-hours sme-hours-<?php echo esc_attr( $view ); ?>" data-place="<?php echo esc_attr( $key ); ?>" data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php?action=sme_hours' ) ); ?>" data-failure="<?php esc_attr_e( 'Current hours unavailable.', 'sme-core' ); ?>">
		<?php if ( 'main' !== $key && empty( $attributes['embedded'] ) && ( $rows['primary']['label'] ?? '' ) !== $place['name'] ) : ?>
			<strong><?php echo esc_html( $place['name'] ); ?></strong>
		<?php endif; ?>
		<?php foreach ( $rows as $id => $row ) : ?>
			<div data-service="<?php echo esc_attr( $id ); ?>">
				<strong data-label><?php echo esc_html( $row['label'] ); ?></strong>
				<div aria-live="polite" aria-atomic="true">
					<span data-status><?php echo esc_html( $row['status'] ); ?></span>
					<span data-today><?php echo esc_html( $row['today'] ); ?></span>
				</div>
				<?php if ( 'hours' !== $view ) : ?>
					<details><summary><?php esc_html_e( 'Weekly hours', 'sme-core' ); ?></summary>
				<?php endif; ?>
				<table>
					<caption><?php esc_html_e( 'Regular hours', 'sme-core' ); ?> · <?php echo esc_html( wp_timezone_string() ); ?></caption>
					<tbody>
					<?php foreach ( $row['week'] as $i => $periods ) : ?>
						<tr <?php echo $i === $row['weekday'] ? 'aria-current="date"' : ''; ?>>
							<th scope="row"><?php echo esc_html( $wp_locale->get_weekday( ( $i + 1 ) % 7 ) ); ?></th>
							<td><?php echo esc_html( $periods ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( 'hours' !== $view ) : ?>
					</details>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<?php if ( $attributes['actions'] ?? true ) : ?>
			<div class="sme-contact-links">
				<?php echo wp_kses_post( customer_action( $place ) ); ?>
				<?php if ( ! empty( $place['directions'] ) && 'directions' !== ( $place['actions'][0]['type'] ?? '' ) ) : ?>
					<a data-wi-click="route" href="<?php echo esc_url( $place['directions'] ); ?>"><?php esc_html_e( 'Get directions', 'sme-core' ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}
