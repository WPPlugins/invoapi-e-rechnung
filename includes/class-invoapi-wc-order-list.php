<?php
/**
 * WooCommerce's order list: an "E-Rechnung" column and bulk actions to create
 * invoices or download them as one ZIP. Works with HPOS and the classic
 * post-based order screen.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Order_List {

	private const COLUMN = 'invoapi_invoice';
	/** Larger selections run in the background so the request cannot time out. */
	private const SYNC_LIMIT = 10;

	public static function init(): void {
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $screen ) {
			add_filter( "bulk_actions-{$screen}", array( self::class, 'bulk_actions' ) );
			add_filter( "handle_bulk_actions-{$screen}", array( self::class, 'handle_bulk' ), 10, 3 );
		}
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'render_hpos' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'render_legacy' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'bulk_notice' ) );
	}

	public static function columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_total' === $key ) {
				$out[ self::COLUMN ] = __( 'E-Rechnung', 'invoapi-e-rechnung' );
			}
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'E-Rechnung', 'invoapi-e-rechnung' );
		}
		return $out;
	}

	public static function render_hpos( string $column, $order ): void {
		if ( self::COLUMN === $column && $order instanceof WC_Order ) {
			self::cell( $order );
		}
	}

	public static function render_legacy( string $column, int $post_id ): void {
		if ( self::COLUMN === $column ) {
			$order = wc_get_order( $post_id );
			if ( $order ) {
				self::cell( $order );
			}
		}
	}

	private static function cell( WC_Order $order ): void {
		$number = (string) $order->get_meta( Invoapi_WC_Invoices::META_NUMBER );
		$status = (string) $order->get_meta( Invoapi_WC_Invoices::META_STATUS );
		if ( '' === $number ) {
			printf( '<a href="%s" class="button button-small">%s</a>', esc_url( Invoapi_WC_Order_Admin::url( $order, 'generate' ) ), esc_html__( 'Erzeugen', 'invoapi-e-rechnung' ) );
			return;
		}
		$colors = array( 'valid' => '#1f8a4c', 'invalid' => '#b45309', 'error' => '#b32d2e' );
		printf( '<strong style="color:%s">%s</strong>', esc_attr( $colors[ $status ] ?? '#50575e' ), esc_html( $number ) );
		if ( $order->get_meta( Invoapi_WC_Invoices::META_FILE ) ) {
			printf(
				'<br><a href="%s" target="_blank" rel="noopener">%s</a> · <a href="%s">%s</a>',
				esc_url( Invoapi_WC_Order_Admin::url( $order, 'view' ) ),
				esc_html__( 'Ansehen', 'invoapi-e-rechnung' ),
				esc_url( Invoapi_WC_Order_Admin::url( $order, 'download' ) ),
				esc_html__( 'Laden', 'invoapi-e-rechnung' )
			);
		}
		if ( 'valid' !== $status ) {
			echo '<br><span style="color:#b32d2e">' . esc_html__( 'nicht gültig', 'invoapi-e-rechnung' ) . '</span>';
		}
	}

	public static function bulk_actions( array $actions ): array {
		$actions['invoapi_generate'] = __( 'E-Rechnungen erzeugen', 'invoapi-e-rechnung' );
		$actions['invoapi_zip']      = __( 'E-Rechnungen herunterladen (ZIP)', 'invoapi-e-rechnung' );
		return $actions;
	}

	/**
	 * @param string $redirect
	 * @param string $action
	 * @param int[]  $ids
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'invoapi_generate', 'invoapi_zip' ), true ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect;
		}
		$ids = array_map( 'absint', (array) $ids );
		if ( 'invoapi_zip' === $action ) {
			self::zip( $ids ); // exits when there is something to send
			return add_query_arg( 'invoapi_bulk', 'zip-empty', $redirect );
		}

		$todo = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order && 'shop_order' === $order->get_type() && ! $order->get_meta( Invoapi_WC_Invoices::META_NUMBER ) ) {
				$todo[] = $id;
			}
		}
		$skipped = count( $ids ) - count( $todo );
		if ( count( $todo ) > self::SYNC_LIMIT && function_exists( 'as_enqueue_async_action' ) ) {
			foreach ( $todo as $id ) {
				as_enqueue_async_action( 'invoapi_wc_backfill_one', array( $id, false ), 'invoapi' );
			}
			return add_query_arg( array( 'invoapi_bulk' => 'queued', 'invoapi_n' => count( $todo ), 'invoapi_skip' => $skipped ), $redirect );
		}
		$valid = 0;
		foreach ( $todo as $id ) {
			if ( Invoapi_WC_Invoices::generate( wc_get_order( $id ) ) ) {
				++$valid;
			}
		}
		return add_query_arg( array( 'invoapi_bulk' => 'done', 'invoapi_n' => $valid, 'invoapi_bad' => count( $todo ) - $valid, 'invoapi_skip' => $skipped ), $redirect );
	}

	/** Streams the valid invoices of the selected orders as one ZIP. */
	private static function zip( array $ids ): void {
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'Auf diesem Server fehlt die PHP-Erweiterung „zip“.', 'invoapi-e-rechnung' ) );
		}
		$files = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order || 'valid' !== $order->get_meta( Invoapi_WC_Invoices::META_STATUS ) ) {
				continue;
			}
			$path = Invoapi_WC_Storage::path( (string) $order->get_meta( Invoapi_WC_Invoices::META_FILE ) );
			if ( $path ) {
				$files[ sanitize_file_name( (string) $order->get_meta( Invoapi_WC_Invoices::META_FILENAME ) ) ] = $path;
			}
		}
		if ( ! $files ) {
			return;
		}
		$tmp = wp_tempnam( 'invoapi-zip' );
		$zip = new ZipArchive();
		$zip->open( $tmp, ZipArchive::OVERWRITE );
		foreach ( $files as $name => $path ) {
			$zip->addFile( $path, $name );
		}
		$zip->close();
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="e-rechnungen-' . gmdate( 'Y-m-d' ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $tmp );
		exit;
	}

	public static function bulk_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display of a result WooCommerce redirected to
		if ( empty( $_GET['invoapi_bulk'] ) ) {
			return;
		}
		$kind = sanitize_key( wp_unslash( $_GET['invoapi_bulk'] ) );
		$n    = isset( $_GET['invoapi_n'] ) ? absint( $_GET['invoapi_n'] ) : 0;
		$bad  = isset( $_GET['invoapi_bad'] ) ? absint( $_GET['invoapi_bad'] ) : 0;
		$skip = isset( $_GET['invoapi_skip'] ) ? absint( $_GET['invoapi_skip'] ) : 0;
		// phpcs:enable
		$parts = array();
		$type  = 'success';
		if ( 'zip-empty' === $kind ) {
			$type    = 'warning';
			$parts[] = __( 'Unter den gewählten Bestellungen gibt es keine gültige E-Rechnung zum Herunterladen.', 'invoapi-e-rechnung' );
		} elseif ( 'queued' === $kind ) {
			$parts[] = sprintf( /* translators: %d: count */ __( '%d E-Rechnungen werden im Hintergrund erzeugt.', 'invoapi-e-rechnung' ), $n );
		} elseif ( 'done' === $kind ) {
			$parts[] = sprintf( /* translators: %d: count */ __( '%d E-Rechnungen erzeugt und gültig.', 'invoapi-e-rechnung' ), $n );
			if ( $bad ) {
				$type    = 'warning';
				$parts[] = sprintf( /* translators: %d: count */ __( '%d nicht gültig – Details unter WooCommerce → Einstellungen → E-Rechnung.', 'invoapi-e-rechnung' ), $bad );
			}
		}
		if ( $skip ) {
			$parts[] = sprintf( /* translators: %d: count */ __( '%d hatten schon eine Rechnung und wurden übersprungen.', 'invoapi-e-rechnung' ), $skip );
		}
		if ( $parts ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( implode( ' ', $parts ) ) );
		}
	}
}
