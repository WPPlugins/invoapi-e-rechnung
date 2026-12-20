<?php
/**
 * The "E-Rechnung" box on the order screen: status, download, regenerate, resend.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Order_Admin {

	private const ACTION = 'invoapi_wc_order';

	public static function init(): void {
		add_action( 'add_meta_boxes', array( self::class, 'register' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_invoapi_wc_create', array( self::class, 'create' ) );
		add_action( 'admin_post_invoapi_wc_backfill', array( self::class, 'backfill' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function register(): void {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'invoapi-e-rechnung', __( 'E-Rechnung (invoapi)', 'invoapi-e-rechnung' ), array( self::class, 'render' ), $screen, 'side', 'high' );
	}

	/** @param WP_Post|WC_Order $object */
	public static function render( $object ): void {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order ) {
			return;
		}
		$number = (string) $order->get_meta( Invoapi_WC_Invoices::META_NUMBER );
		$status = (string) $order->get_meta( Invoapi_WC_Invoices::META_STATUS );
		$errors = (array) $order->get_meta( Invoapi_WC_Invoices::META_ERRORS );
		$sent   = (string) $order->get_meta( Invoapi_WC_Invoices::META_SENT );
		$labels = array(
			'valid'   => array( '#1f8a4c', __( 'gültig', 'invoapi-e-rechnung' ) ),
			'invalid' => array( '#b45309', __( 'nicht gültig', 'invoapi-e-rechnung' ) ),
			'error'   => array( '#b32d2e', __( 'Fehler', 'invoapi-e-rechnung' ) ),
		);

		if ( '' === $number && '' === $status ) {
			echo '<p>' . esc_html__( 'Für diese Bestellung wurde noch keine E-Rechnung erzeugt.', 'invoapi-e-rechnung' ) . '</p>';
		} else {
			echo '<p><strong>' . esc_html__( 'Rechnungsnummer:', 'invoapi-e-rechnung' ) . '</strong> ' . esc_html( $number ?: '–' ) . '</p>';
			if ( isset( $labels[ $status ] ) ) {
				printf( '<p><strong>%s</strong> <span style="color:%s;font-weight:600">%s</span></p>', esc_html__( 'Status:', 'invoapi-e-rechnung' ), esc_attr( $labels[ $status ][0] ), esc_html( $labels[ $status ][1] ) );
			}
			if ( $errors && 'valid' !== $status ) {
				echo '<ul style="margin:0 0 8px 16px;list-style:disc">';
				foreach ( array_slice( $errors, 0, 5 ) as $error ) {
					echo '<li>' . esc_html( (string) $error ) . '</li>';
				}
				echo '</ul>';
			}
			if ( $sent ) {
				echo '<p>' . esc_html( sprintf( /* translators: %s: date */ __( 'Versendet am %s', 'invoapi-e-rechnung' ), mysql2date( 'd.m.Y H:i', $sent ) ) ) . '</p>';
			}
			if ( $order->get_meta( Invoapi_WC_Invoices::META_FILE ) ) {
				printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( self::url( $order, 'download' ) ), esc_html__( 'Herunterladen', 'invoapi-e-rechnung' ) );
			}
		}
		echo '<p>';
		printf(
			'<a class="button" href="%s">%s</a> ',
			esc_url( self::url( $order, 'generate' ) ),
			esc_html( $number ? __( 'Neu erzeugen', 'invoapi-e-rechnung' ) : __( 'Jetzt erzeugen', 'invoapi-e-rechnung' ) )
		);
		if ( 'valid' === $status ) {
			printf( '<a class="button" href="%s">%s</a>', esc_url( self::url( $order, 'send' ) ), esc_html( $sent ? __( 'Erneut senden', 'invoapi-e-rechnung' ) : __( 'Per E-Mail senden', 'invoapi-e-rechnung' ) ) );
		}
		echo '</p>';
	}

	public static function url( WC_Order $order, string $do ): string {
		return wp_nonce_url(
			add_query_arg( array( 'action' => self::ACTION, 'do' => $do, 'order_id' => $order->get_id() ), admin_url( 'admin-post.php' ) ),
			self::ACTION . '_' . $do . '_' . $order->get_id()
		);
	}

	public static function handle(): void {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below
		$do       = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( self::ACTION . '_' . $do . '_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'invoapi-e-rechnung' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Bestellung nicht gefunden.', 'invoapi-e-rechnung' ), 404 );
		}

		if ( 'download' === $do || 'view' === $do ) {
			$path = Invoapi_WC_Storage::path( (string) $order->get_meta( Invoapi_WC_Invoices::META_FILE ) );
			if ( ! $path ) {
				wp_die( esc_html__( 'Datei nicht gefunden.', 'invoapi-e-rechnung' ), 404 );
			}
			$mime = sanitize_mime_type( (string) $order->get_meta( Invoapi_WC_Invoices::META_MIME ) );
			nocache_headers();
			header( 'X-Content-Type-Options: nosniff' );
			// XML is shown as plain text, so the browser never interprets it as a document.
			header( 'Content-Type: ' . ( 'view' === $do && 'application/pdf' !== $mime ? 'text/plain; charset=utf-8' : $mime ) );
			header( 'Content-Disposition: ' . ( 'view' === $do ? 'inline' : 'attachment' ) . '; filename="' . sanitize_file_name( (string) $order->get_meta( Invoapi_WC_Invoices::META_FILENAME ) ) . '"' );
			header( 'Content-Length: ' . filesize( $path ) );
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
			exit;
		}

		$message = '';
		if ( 'generate' === $do ) {
			$ok      = Invoapi_WC_Invoices::generate( $order );
			$message = $ok ? __( 'E-Rechnung erzeugt und gültig.', 'invoapi-e-rechnung' ) : __( 'E-Rechnung konnte nicht gültig erzeugt werden – siehe Box und Bestellnotizen.', 'invoapi-e-rechnung' );
		} elseif ( 'send' === $do ) {
			$ok      = Invoapi_WC_Invoices::send( $order );
			$message = $ok ? __( 'E-Rechnung versendet.', 'invoapi-e-rechnung' ) : __( 'Versand fehlgeschlagen – siehe Bestellnotizen.', 'invoapi-e-rechnung' );
		} elseif ( 'delete' === $do ) {
			$ok      = Invoapi_WC_Invoices::delete( $order );
			$message = $ok ? __( 'E-Rechnung gelöscht.', 'invoapi-e-rechnung' ) : __( 'Versendete Rechnungen können nicht gelöscht werden (Aufbewahrungspflicht). Erstellen Sie stattdessen eine Gutschrift.', 'invoapi-e-rechnung' );
		}
		set_transient( 'invoapi_wc_notice_' . get_current_user_id(), array( 'ok' => ! empty( $ok ), 'message' => $message ), 60 );
		wp_safe_redirect( wp_get_referer() ?: $order->get_edit_order_url() );
		exit;
	}

	/** "Rechnung erstellen" in the invoice list. */
	public static function create(): void {
		check_admin_referer( 'invoapi_wc_create' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'invoapi-e-rechnung' ), 403 );
		}
		$order = wc_get_order( isset( $_REQUEST['order_id'] ) ? absint( $_REQUEST['order_id'] ) : 0 );
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			$ok      = false;
			$message = __( 'Bestellung nicht gefunden.', 'invoapi-e-rechnung' );
		} else {
			$ok      = Invoapi_WC_Invoices::generate( $order );
			$number  = (string) wc_get_order( $order->get_id() )->get_meta( Invoapi_WC_Invoices::META_NUMBER );
			$message = $ok
				? sprintf( /* translators: 1: invoice number, 2: order number */ __( 'E-Rechnung %1$s für Bestellung #%2$s erstellt und gültig.', 'invoapi-e-rechnung' ), $number, $order->get_order_number() )
				: sprintf( /* translators: %s: order number */ __( 'E-Rechnung für Bestellung #%s konnte nicht gültig erstellt werden – siehe Status in der Liste.', 'invoapi-e-rechnung' ), $order->get_order_number() );
		}
		set_transient( 'invoapi_wc_notice_' . get_current_user_id(), array( 'ok' => $ok, 'message' => $message ), 60 );
		wp_safe_redirect( Invoapi_WC_Settings::section_url( '' ) );
		exit;
	}

	/** "Rechnungen für ältere Bestellungen": queues orders without an invoice. */
	public static function backfill(): void {
		check_admin_referer( 'invoapi_wc_backfill' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'invoapi-e-rechnung' ), 403 );
		}
		$status = isset( $_GET['status'] ) && 'completed' === $_GET['status'] ? array( 'wc-completed' ) : array( 'wc-processing', 'wc-completed' );
		$from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$send   = ! empty( $_GET['send'] );
		$args   = array(
			'limit'      => 500,
			'status'     => $status,
			'type'       => 'shop_order',
			'return'     => 'ids',
			'orderby'    => 'date',
			'order'      => 'ASC',
			'meta_query' => array( array( 'key' => Invoapi_WC_Invoices::META_NUMBER, 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
			$args['date_created'] = '>=' . $from;
		}
		$ids = function_exists( 'as_enqueue_async_action' ) ? wc_get_orders( $args ) : array();
		foreach ( $ids as $id ) {
			as_enqueue_async_action( 'invoapi_wc_backfill_one', array( (int) $id, $send ), 'invoapi' );
		}
		$message = $ids
			? sprintf( /* translators: %d: count */ __( '%d Bestellungen eingeplant. Die Rechnungen entstehen im Hintergrund und erscheinen nach und nach in der Liste.', 'invoapi-e-rechnung' ), count( $ids ) )
			: __( 'Keine passenden Bestellungen ohne Rechnung gefunden.', 'invoapi-e-rechnung' );
		set_transient( 'invoapi_wc_notice_' . get_current_user_id(), array( 'ok' => true, 'message' => $message ), 60 );
		wp_safe_redirect( Invoapi_WC_Settings::section_url( 'erstellen' ) );
		exit;
	}

	public static function notice(): void {
		$key    = 'invoapi_wc_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $notice['ok'] ? 'success' : 'error', esc_html( (string) $notice['message'] ) );
	}
}
