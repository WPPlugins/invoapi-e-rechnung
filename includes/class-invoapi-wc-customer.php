<?php
/**
 * Lets customers download their own invoice: in My Account (order list and
 * order details) and through a link in the order e-mails.
 *
 * The link carries WooCommerce's order key, the same secret that protects the
 * "order received" page, so it works for guests too and opens nobody else's
 * invoice. Only valid invoices are offered.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Customer {

	private const ACTION = 'invoapi_wc_invoice';

	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'download' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'download' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'account_list' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'account_details' ) );
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'email_link' ), 20, 4 );
	}

	private static function enabled( string $place ): bool {
		return in_array( $place, Invoapi_WC_Settings::strings( 'customer_download' ), true );
	}

	private static function available( WC_Order $order ): bool {
		return 'valid' === $order->get_meta( Invoapi_WC_Invoices::META_STATUS ) && (bool) $order->get_meta( Invoapi_WC_Invoices::META_FILE );
	}

	public static function url( WC_Order $order ): string {
		return add_query_arg(
			array( 'action' => self::ACTION, 'order' => $order->get_id(), 'key' => $order->get_order_key() ),
			admin_url( 'admin-post.php' )
		);
	}

	public static function account_list( array $actions, $order ): array {
		if ( $order instanceof WC_Order && self::enabled( 'account_list' ) && self::available( $order ) ) {
			$actions['invoapi_invoice'] = array( 'url' => self::url( $order ), 'name' => Invoapi_WC_Settings::t( 'Rechnung', 'Invoice' ) );
		}
		return $actions;
	}

	public static function account_details( $order ): void {
		if ( ! $order instanceof WC_Order || ! self::enabled( 'account_details' ) || ! self::available( $order ) ) {
			return;
		}
		printf(
			'<section class="woocommerce-invoapi-invoice"><h2>%s</h2><p><a class="button" href="%s">%s</a></p></section>',
			esc_html( Invoapi_WC_Settings::t( 'Rechnung', 'Invoice' ) ),
			esc_url( self::url( $order ) ),
			esc_html( sprintf( /* translators: %s: invoice number */ Invoapi_WC_Settings::t( 'Rechnung %s herunterladen', 'Download invoice %s' ), $order->get_meta( Invoapi_WC_Invoices::META_NUMBER ) ) )
		);
	}

	public static function email_link( $order, $sent_to_admin, $plain_text, $email = null ): void {
		if ( $sent_to_admin || ! $order instanceof WC_Order || ! self::enabled( 'email_link' ) ) {
			return;
		}
		$order = wc_get_order( $order->get_id() ); // the e-mail may carry an object from before the invoice existed
		if ( ! $order || ! self::available( $order ) ) {
			return;
		}
		$label = sprintf( /* translators: %s: invoice number */ Invoapi_WC_Settings::t( 'Ihre Rechnung %s', 'Your invoice %s' ), $order->get_meta( Invoapi_WC_Invoices::META_NUMBER ) );
		if ( $plain_text ) {
			echo "\n" . esc_html( $label ) . ': ' . esc_url_raw( self::url( $order ) ) . "\n";
			return;
		}
		printf( '<p style="margin:16px 0"><a href="%s">%s</a></p>', esc_url( self::url( $order ) ), esc_html( $label . ' ' . Invoapi_WC_Settings::t( 'herunterladen', '(download)' ) ) );
	}

	public static function download(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- authorised by the order key, like WooCommerce's order-received page
		$order = wc_get_order( isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0 );
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable
		if ( ! $order || '' === $key || ! hash_equals( (string) $order->get_order_key(), $key ) || ! self::available( $order ) || ! Invoapi_WC_Settings::strings( 'customer_download' ) ) {
			wp_die( esc_html( Invoapi_WC_Settings::t( 'Diese Rechnung ist nicht verfügbar.', 'This invoice is not available.' ) ), '', array( 'response' => 404 ) );
		}
		$path = Invoapi_WC_Storage::path( (string) $order->get_meta( Invoapi_WC_Invoices::META_FILE ) );
		if ( ! $path ) {
			wp_die( esc_html( Invoapi_WC_Settings::t( 'Diese Rechnung ist nicht verfügbar.', 'This invoice is not available.' ) ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Content-Type: ' . sanitize_mime_type( (string) $order->get_meta( Invoapi_WC_Invoices::META_MIME ) ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( (string) $order->get_meta( Invoapi_WC_Invoices::META_FILENAME ) ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
