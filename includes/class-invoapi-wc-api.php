<?php
/**
 * The invoapi REST API, through the WordPress HTTP API.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_API {

	public function __construct( private string $api_key, private string $base_url ) {
		$this->base_url = untrailingslashit( $base_url );
	}

	public static function from_settings(): self {
		return new self( (string) Invoapi_WC_Settings::get( 'api_key' ), (string) Invoapi_WC_Settings::get( 'api_base_url' ) );
	}

	/**
	 * Create an e-invoice. Returns the API response (document, validation, totals) or a WP_Error
	 * carrying the API's own message.
	 *
	 * @param array<string, mixed> $invoice canonical invoice
	 * @return array<string, mixed>|WP_Error
	 */
	public function generate( array $invoice, string $format, ?string $syntax, string $output, ?string $profile, ?string $logo = null, array $design = array() ) {
		$body = array(
			'format'   => $format,
			'output'   => $output,
			'validate' => true,
			'invoice'  => $invoice,
		);
		if ( $syntax ) {
			$body['syntax'] = $syntax;
		}
		if ( $profile ) {
			$body['profile'] = $profile;
		}
		if ( $logo && 'pdf' === $output ) {
			$body['logo'] = $logo;
		}
		if ( $design && 'pdf' === $output ) {
			$body['design'] = $design;
		}
		return $this->post( '/api/v1/generate', $body );
	}

	/**
	 * A watermarked sample PDF in the given design; free of charge.
	 *
	 * @return string|WP_Error PDF bytes
	 */
	public function preview( array $design, ?string $logo, array $seller ) {
		$body = array( 'design' => $design, 'seller' => $seller );
		if ( $logo ) {
			$body['logo'] = $logo;
		}
		$response = wp_remote_post(
			$this->base_url . '/api/v1/design-preview',
			array(
				'timeout' => 30,
				'headers' => array( 'Authorization' => 'Bearer ' . $this->api_key, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = wp_remote_retrieve_body( $response );
		if ( 200 !== $code ) {
			$error = json_decode( $data, true );
			return new WP_Error( 'invoapi_preview', (string) ( $error['error']['message'] ?? sprintf( 'HTTP %d', $code ) ) );
		}
		return $data;
	}

	/**
	 * A key check that costs no allowance.
	 *
	 * @return true|WP_Error
	 */
	public function check_connection() {
		$result = $this->post(
			'/api/v1/calculate',
			array(
				'invoice' => array(
					'invoice_number' => 'TEST-1',
					'issue_date'     => gmdate( 'Y-m-d' ),
					'currency'       => 'EUR',
					'seller'         => array( 'name' => 'Test', 'address' => array( 'country_code' => 'DE' ) ),
					'buyer'          => array( 'name' => 'Test', 'address' => array( 'country_code' => 'DE' ) ),
					'line_items'     => array( array( 'name' => 'Test', 'quantity' => 1, 'unit_price' => 1, 'vat_rate' => 19 ) ),
				),
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * @param array<string, mixed> $body
	 * @return array<string, mixed>|WP_Error
	 */
	private function post( string $path, array $body ) {
		if ( '' === trim( $this->api_key ) ) {
			return new WP_Error( 'invoapi_no_key', __( 'Kein API-Schlüssel eingetragen (WooCommerce → Einstellungen → E-Rechnung).', 'invoapi-e-rechnung' ) );
		}
		$response = wp_remote_post(
			$this->base_url . $path,
			array(
				'timeout'    => 90,
				'headers'    => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'user-agent' => 'invoapi-woocommerce/' . INVOAPI_WC_VERSION . '; ' . home_url(),
				'body'       => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'invoapi_unreachable', sprintf( /* translators: %s: error */ __( 'invoapi ist nicht erreichbar: %s', 'invoapi-e-rechnung' ), $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status >= 400 ) {
			$error   = is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ? $data['error'] : array();
			$message = isset( $error['message'] ) ? (string) $error['message'] : sprintf( /* translators: %d: HTTP status */ __( 'invoapi antwortete mit HTTP %d.', 'invoapi-e-rechnung' ), $status );
			$details = array();
			foreach ( (array) ( $error['details'] ?? array() ) as $detail ) {
				if ( is_array( $detail ) && isset( $detail['message'] ) ) {
					$details[] = ( isset( $detail['field'] ) ? $detail['field'] . ': ' : '' ) . $detail['message'];
				}
			}
			if ( $details ) {
				$message .= ' (' . implode( '; ', array_slice( $details, 0, 3 ) ) . ')';
			}
			return new WP_Error( 'invoapi_' . strtolower( (string) ( $error['code'] ?? 'http_' . $status ) ), $message, array( 'status' => $status ) );
		}
		return is_array( $data ) ? $data : new WP_Error( 'invoapi_bad_response', __( 'Unerwartete Antwort von invoapi.', 'invoapi-e-rechnung' ) );
	}
}
