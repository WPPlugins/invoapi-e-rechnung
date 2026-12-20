<?php
/**
 * Optional checkout fields: the buyer's VAT ID and the Leitweg-ID of public buyers.
 *
 * Registered for both the classic checkout (billing fields) and the block
 * checkout (Additional Checkout Fields API). Values from other plugins that
 * already collect a VAT ID are picked up as well.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Checkout {

	private const BLOCK_VAT     = 'invoapi/vat-id';
	private const BLOCK_LEITWEG = 'invoapi/leitweg-id';

	public static function init(): void {
		add_filter( 'woocommerce_billing_fields', array( self::class, 'classic_fields' ) );
		add_filter( 'woocommerce_admin_billing_fields', array( self::class, 'admin_fields' ) );
		add_action( 'woocommerce_init', array( self::class, 'block_fields' ) );
	}

	public static function classic_fields( array $fields ): array {
		if ( 'yes' === Invoapi_WC_Settings::get( 'vat_id_field' ) ) {
			$fields['billing_vat_id'] = array(
				'label'    => __( 'USt-IdNr.', 'invoapi-e-rechnung' ),
				'required' => false,
				'class'    => array( 'form-row-wide' ),
				'priority' => 35,
			);
		}
		if ( 'yes' === Invoapi_WC_Settings::get( 'leitweg_field' ) ) {
			$fields['billing_leitweg_id'] = array(
				'label'    => __( 'Leitweg-ID (nur für Behörden)', 'invoapi-e-rechnung' ),
				'required' => false,
				'class'    => array( 'form-row-wide' ),
				'priority' => 36,
			);
		}
		return $fields;
	}

	public static function admin_fields( array $fields ): array {
		$fields['vat_id']     = array( 'label' => __( 'USt-IdNr.', 'invoapi-e-rechnung' ), 'show' => true );
		$fields['leitweg_id'] = array( 'label' => __( 'Leitweg-ID', 'invoapi-e-rechnung' ), 'show' => true );
		return $fields;
	}

	public static function block_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		if ( 'yes' === Invoapi_WC_Settings::get( 'vat_id_field' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::BLOCK_VAT,
					'label'    => __( 'USt-IdNr. (optional)', 'invoapi-e-rechnung' ),
					'location' => 'order',
					'type'     => 'text',
					'required' => false,
				)
			);
		}
		if ( 'yes' === Invoapi_WC_Settings::get( 'leitweg_field' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::BLOCK_LEITWEG,
					'label'    => __( 'Leitweg-ID (nur für Behörden, optional)', 'invoapi-e-rechnung' ),
					'location' => 'order',
					'type'     => 'text',
					'required' => false,
				)
			);
		}
	}

	public static function vat_id( WC_Order $order ): string {
		$value = self::first_meta(
			$order,
			array( '_billing_vat_id', '_wc_other/' . self::BLOCK_VAT, '_billing_vat', '_vat_number', 'vat_number', '_billing_eu_vat_number', 'billing_eu_vat_number' )
		);
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $value ) );
	}

	public static function leitweg_id( WC_Order $order ): string {
		return trim( self::first_meta( $order, array( '_billing_leitweg_id', '_wc_other/' . self::BLOCK_LEITWEG ) ) );
	}

	private static function first_meta( WC_Order $order, array $keys ): string {
		foreach ( $keys as $key ) {
			$value = $order->get_meta( $key );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return trim( $value );
			}
		}
		return '';
	}
}
