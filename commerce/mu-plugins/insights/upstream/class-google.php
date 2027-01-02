<?php
/**
 * Server-only OAuth and read-only Google reports.
 *
 * @package WebsiteInsights
 */

namespace WebsiteInsights;

defined( 'ABSPATH' ) || exit;

/** Google API transport and normalisation. */
final class Google {
	/**
	 * Request-local access token.
	 *
	 * @var string
	 */
	private string $token = '';
	private const AUTH    = 'https://oauth2.googleapis.com/token';


	/**
	 * Send an authenticated request to a fixed Google endpoint.
	 *
	 * @param string $operation Token exchange, Analytics batch or Search Console query.
	 * @param array  $payload Request body.
	 * @throws \RuntimeException Google rejects a request or cannot be reached.
	 */
	private function post( string $operation, array $payload ): array {
		// Only the property identifier can vary. Never accept a destination from settings or key JSON.
		$url = match ( $operation ) {
			'token'     => self::AUTH,
			'analytics' => 'https://analyticsdata.googleapis.com/v1beta/properties/' . $this->config['property'] . ':batchRunReports',
			'search'    => 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $this->config['site'] ) . '/searchAnalytics/query',
			default     => throw new \RuntimeException( 'Unsupported Google operation.', 400 ),
		};
		$auth = 'token' === $operation;
		$args = array(
			'timeout'             => 10,
			'redirection'         => 0,
			'limit_response_size' => 2000000,
			'body'                => $payload,
		);
		if ( ! $auth ) {
			$args['headers'] = array(
				'Authorization' => 'Bearer ' . $this->token,
				'Content-Type'  => 'application/json',
			);
			$args['body']    = wp_json_encode( $payload );
		}
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$res    = wp_safe_remote_post( $url, $args );
			$status = (int) wp_remote_retrieve_response_code( $res );
			if ( 200 === $status ) {
				$data = json_decode( wp_remote_retrieve_body( $res ), true );
				if ( is_array( $data ) ) {
					return $data;
				}
				break;
			}
			if ( 429 === $status ) {
				throw new \RuntimeException( 'Google quota reached. Wait before refreshing.', 429 );
			}
			if ( 403 === $status ) {
				throw new \RuntimeException( 'Check API enablement and the service account’s viewer permissions.', 403 );
			}
			if ( 401 === $status || ( $auth && 400 === $status ) ) {
				throw new \RuntimeException( 'Check the hosting key, clock and account access.', 401 );
			}
			if ( $status >= 400 && $status < 500 ) {
				throw new \RuntimeException( 'Check the property, report dimensions and dates.', 400 );
			}
			if ( $attempt < 2 && $status >= 500 ) {
				usleep( 250000 * ( 2 ** $attempt ) );
			} else {
				break;
			}
		}
		throw new \RuntimeException( 'Google is temporarily unavailable. Try again later.', 503 );
	}


	/**
	 * Encode a JWT segment as unpadded base64url.
	 *
	 * @param string $value Raw value.
	 */
	private static function encode( string $value ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required JWT encoding.
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}


	/**
	 * Exchange a short-lived signed assertion for a read-only token.
	 *
	 * @param array $config Site settings.
	 * @param bool  $search Whether to use Search Console.
	 * @throws \RuntimeException No usable credentials are available.
	 */
	public function __construct( private array $config, bool $search ) {
		if ( ! $search && ! preg_match( '/^[0-9]{1,20}$/D', $config['property'] ?? '' ) ) {
			throw new \RuntimeException( 'Check the numeric GA4 property ID.', 400 );
		}
		if ( $search && ! preg_match( '~^(sc-domain:[a-z0-9.-]+|https?://[a-z0-9.-]+/[^?#\s]*)$~iD', $config['site'] ?? '' ) ) {
			throw new \RuntimeException( 'Check the Search Console property.', 400 );
		}
		$key = json_decode( (string) getenv( 'WEBSITE_INSIGHTS_SERVICE_ACCOUNT' ), true );
		if ( ! function_exists( 'openssl_sign' ) || ! is_email( $key['client_email'] ?? '' ) || empty( $key['private_key'] ) ) {
			throw new \RuntimeException( 'Configure the service account in the hosting environment and enable OpenSSL.', 401 );
		}
		$claims  = array(
			'iss'   => $key['client_email'],
			'aud'   => self::AUTH,
			'iat'   => time(),
			'exp'   => time() + 1800,
			'scope' => 'https://www.googleapis.com/auth/' . ( $search ? 'webmasters.readonly' : 'analytics.readonly' ),
		);
		$body    = self::encode( '{"alg":"RS256","typ":"JWT"}' ) . '.' . self::encode( wp_json_encode( $claims ) );
		$private = openssl_pkey_get_private( $key['private_key'] );
		if ( ! $private || ! openssl_sign( $body, $signature, $private, OPENSSL_ALGO_SHA256 ) ) {
			throw new \RuntimeException( 'The service account key is invalid.', 401 );
		}
		$res         = $this->post(
			'token',
			array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $body . '.' . self::encode( $signature ),
			)
		);
		$this->token = $res['access_token'] ?? '';
		if ( ! $this->token ) {
			throw new \RuntimeException( 'Google did not issue an access token.', 401 );
		}
	}


	/**
	 * Batch up to five GA4 requests and normalise dimension and metric rows.
	 *
	 * @param array $specs Report definitions.
	 * @throws \RuntimeException The property or response is inconsistent.
	 */
	public function analytics( array $specs ): array {
		$out = array();
		foreach ( array_chunk( $specs, 5, true ) as $batch ) {
			$requests = array();
			foreach ( $batch as $report_id => [$dates, $dims, $metrics, $events] ) {
				$row = array(
					'dateRanges' => array(
						array(
							'startDate' => $dates[0],
							'endDate'   => $dates[1],
						),
					),
					'dimensions' => array_map( static fn( $name ) => array( 'name' => $name ), $dims ),
					'metrics'    => array_map( static fn( $name ) => array( 'name' => $name ), $metrics ),
					'limit'      => '400',
				);
				if ( $dims ) {
					$row['orderBys'] = array(
						array(
							'metric' => array( 'metricName' => $metrics[0] ),
							'desc'   => true,
						),
					);
				}
				if ( 'referrals' === $report_id ) {
					$row['dimensionFilter'] = array(
						'filter' => array(
							'fieldName'    => 'sessionMedium',
							'stringFilter' => array(
								'matchType' => 'EXACT',
								'value'     => 'referral',
							),
						),
					);
				}
				if ( $events ) {
					$row['dimensionFilter'] = array(
						'filter' => array(
							'fieldName'    => 'eventName',
							'inListFilter' => array(
								'values'        => array_values( $events ),
								'caseSensitive' => true,
							),
						),
					);
				}
				$requests[] = $row;
			}
			$result = $this->post( 'analytics', compact( 'requests' ) );
			if ( count( $result['reports'] ?? array() ) !== count( $batch ) ) {
				throw new \RuntimeException( 'Incomplete Analytics response.', 503 );
			}
			foreach ( array_keys( $batch ) as $index => $id ) {
				$report = $result['reports'][ $index ];
				$zone   = $report['metadata']['timeZone'] ?? '';
				if ( $zone && $zone !== $this->config['timezone'] ) {
					throw new \RuntimeException( 'Match the reporting time zone to the property (' . esc_html( $zone ) . ').', 400 );
				}
				$out[ $id ] = array();
				foreach ( $report['rows'] ?? array() as $row ) {
					$labels       = array_column( $row['dimensionValues'] ?? array(), 'value' );
					$values       = array_map( 'floatval', array_column( $row['metricValues'], 'value' ) );
					$out[ $id ][] = array_merge( array_map( array( self::class, 'label' ), $labels ), $values );
				}
				if ( ! empty( $report['metadata']['subjectToThresholding'] ) || ! empty( $report['metadata']['dataLossFromOtherRow'] ) || ( $report['rowCount'] ?? 0 ) > 400 ) {
					$out['limited'] = true;
				}
			}
		}
		return $out;
	}


	/**
	 * Strip query strings and mask obvious contact details before caching.
	 *
	 * @param string $label Raw dimension.
	 */
	private static function label( string $label ): string {
		$label = preg_replace( '~[?#].*$~', '', rawurldecode( $label ) );
		if ( defined( 'MINISTORE_INSIGHTS' ) ) { return \MiniInsights\clean_label( $label ); }
		return preg_match( '/@|(?:\d[ ().+-]*){7}/', $label ) && ! preg_match( '/^20\d{6}$/D', $label ) ? '[redacted]' : sanitize_text_field( $label );
	}


	/**
	 * Fetch finalised Google Search results for the selected property.
	 *
	 * @param array $dates Calendar dates.
	 */
	public function search( array $dates ): array {
		$out = array();
		foreach ( array(
			'summary' => '',
			'trend'   => 'date',
			'queries' => 'query',
			'devices' => 'device',
			'pages'   => 'page',
		) as $name => $dim ) {
			$res          = $this->post(
				'search',
				array(
					'startDate'  => $dates[0],
					'endDate'    => $dates[1],
					'dimensions' => $dim ? array( $dim ) : array(),
					'rowLimit'   => 400,
					'dataState'  => 'final',
				)
			);
			$out[ $name ] = array();
			foreach ( $res['rows'] ?? array() as $row ) {
				$out[ $name ][] = array( self::label( $row['keys'][0] ?? '' ), $row['clicks'], $row['impressions'], round( 100 * $row['ctr'], 2 ), round( $row['position'], 1 ) );
			}
		}
		return $out;
	}
}
