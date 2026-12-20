<?php
/**
 * When an order reaches the configured status: create the e-invoice, store it, send it.
 *
 * Each order gets at most one invoice number. Regenerating keeps the number and
 * replaces the file, so a corrected invoice never skips a number.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Invoices {

	public const META_NUMBER   = '_invoapi_invoice_number';
	public const META_FILE     = '_invoapi_file';
	public const META_FILENAME = '_invoapi_filename';
	public const META_MIME     = '_invoapi_mime';
	public const META_STATUS   = '_invoapi_status';   // valid | invalid | error
	public const META_ERRORS   = '_invoapi_errors';
	public const META_CREATED  = '_invoapi_created';
	public const META_SENT     = '_invoapi_sent';

	public static function init(): void {
		foreach ( Invoapi_WC_Settings::trigger_statuses() as $status ) {
			// Before WooCommerce's own e-mails (priority 10), so "attach" finds the file.
			add_action( 'woocommerce_order_status_' . $status, array( self::class, 'on_status' ), 5 );
		}
		add_action( 'invoapi_wc_generate_async', array( self::class, 'process' ) );
		add_action( 'invoapi_wc_backfill_one', array( self::class, 'backfill_one' ), 10, 2 );
		add_filter( 'woocommerce_email_attachments', array( self::class, 'attach_to_email' ), 10, 3 );
	}

	public static function on_status( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( self::META_NUMBER ) || ! self::automatic_allowed( $order ) ) {
			return;
		}
		// Attached to WooCommerce's mail it must exist before that mail goes out; otherwise
		// it runs in the background, so a customer's checkout never waits for invoapi.
		if ( 'attach' !== Invoapi_WC_Settings::get( 'delivery' ) && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'invoapi_wc_generate_async', array( (int) $order_id ), 'invoapi' );
			return;
		}
		self::process( (int) $order_id );
	}

	/** Excluded payment methods and, unless enabled, free orders get no automatic invoice. */
	public static function automatic_allowed( WC_Order $order ): bool {
		if ( in_array( $order->get_payment_method(), Invoapi_WC_Settings::strings( 'exclude_gateways' ), true ) ) {
			return false;
		}
		return 'yes' === Invoapi_WC_Settings::get( 'free_orders' ) || (float) $order->get_total() > 0;
	}

	/** One order of an "older orders" run: invoice only, sent only if asked for. */
	public static function backfill_one( $order_id, $send = false ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order || $order->get_meta( self::META_NUMBER ) ) {
			return;
		}
		if ( self::generate( $order ) && $send && 'separate' === Invoapi_WC_Settings::get( 'delivery' ) ) {
			self::send( wc_get_order( (int) $order_id ) );
		}
	}

	/** Generate and, in "separate" mode, send. Used by the hook, the queue and the order button. */
	public static function process( int $order_id, bool $force = false ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( ! $force && $order->get_meta( self::META_NUMBER ) && $order->get_meta( self::META_FILE ) ) {
			return;
		}
		$ok = self::generate( $order );
		if ( $ok && 'separate' === Invoapi_WC_Settings::get( 'delivery' ) && ! $order->get_meta( self::META_SENT ) ) {
			self::send( $order );
		}
	}

	/** @return bool whether a valid invoice is now stored */
	public static function generate( WC_Order $order ): bool {
		$number = (string) $order->get_meta( self::META_NUMBER );
		if ( '' === $number ) {
			$number = self::next_number( $order );
			$order->update_meta_data( self::META_NUMBER, $number );
			$order->save();
		}

		[ $format, $syntax, $output, $profile ] = self::format();
		$logo   = 'pdf' === $output ? Invoapi_WC_Settings::logo_base64() : null;
		$design = 'pdf' === $output ? Invoapi_WC_Settings::design( array(), $order ) : array();
		$result = Invoapi_WC_API::from_settings()->generate( Invoapi_WC_Invoice_Builder::build( $order, $number ), $format, $syntax, $output, $profile, $logo, $design );

		if ( is_wp_error( $result ) ) {
			$order->update_meta_data( self::META_STATUS, 'error' );
			$order->update_meta_data( self::META_ERRORS, array( $result->get_error_message() ) );
			$order->save();
			$order->add_order_note( sprintf( /* translators: %s: error */ __( 'E-Rechnung konnte nicht erzeugt werden: %s', 'invoapi-e-rechnung' ), $result->get_error_message() ) );
			return false;
		}

		$document = (array) ( $result['document'] ?? array() );
		$content  = isset( $document['content_base64'] ) ? base64_decode( (string) $document['content_base64'], true ) : (string) ( $document['content'] ?? '' );
		$filename = self::filename( $order, $number, 'pdf' === $output ? 'pdf' : 'xml' );
		$stored   = Invoapi_WC_Storage::save( (string) $content, $filename );

		$previous = (string) $order->get_meta( self::META_FILE );
		$errors   = array();
		foreach ( (array) ( $result['validation']['issues'] ?? array() ) as $issue ) {
			if ( 'error' === ( $issue['severity'] ?? '' ) ) {
				$errors[] = trim( ( $issue['rule'] ?? '' ) . ': ' . ( $issue['message'] ?? '' ) );
			}
		}
		$valid = true === ( $result['valid'] ?? null );

		$order->update_meta_data( self::META_FILE, $stored );
		$order->update_meta_data( self::META_FILENAME, $filename );
		$order->update_meta_data( self::META_MIME, (string) ( $document['mime_type'] ?? 'application/xml' ) );
		$order->update_meta_data( self::META_STATUS, $valid ? 'valid' : 'invalid' );
		$order->update_meta_data( self::META_ERRORS, $errors );
		$order->update_meta_data( self::META_CREATED, current_time( 'mysql' ) );
		$order->save();

		if ( $previous && $previous !== $stored ) {
			$order->add_order_note( sprintf( /* translators: %s: invoice number */ __( 'E-Rechnung %s neu erzeugt; die frühere Datei bleibt archiviert.', 'invoapi-e-rechnung' ), $number ) );
		}
		if ( ! $valid ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: invoice number, 2: errors */
					__( 'E-Rechnung %1$s erzeugt, aber nicht gültig und deshalb nicht versendet. Bitte Daten prüfen und neu erzeugen: %2$s', 'invoapi-e-rechnung' ),
					$number,
					implode( ' · ', array_slice( $errors, 0, 5 ) ) ?: __( 'keine Details', 'invoapi-e-rechnung' )
				)
			);
			return false;
		}
		$order->add_order_note( sprintf( /* translators: %s: invoice number */ __( 'E-Rechnung %s erzeugt und mit dem offiziellen Validator geprüft: gültig.', 'invoapi-e-rechnung' ), $number ) );
		return true;
	}

	/** @return bool */
	public static function send( WC_Order $order ): bool {
		$path = Invoapi_WC_Storage::path( (string) $order->get_meta( self::META_FILE ) );
		if ( ! $path || 'valid' !== $order->get_meta( self::META_STATUS ) ) {
			$order->add_order_note( __( 'E-Rechnung nicht versendet: Es liegt keine gültige Rechnung vor.', 'invoapi-e-rechnung' ) );
			return false;
		}
		$result = Invoapi_WC_Mailer::send_invoice( $order, $path, (string) $order->get_meta( self::META_FILENAME ), (string) $order->get_meta( self::META_NUMBER ) );
		if ( is_wp_error( $result ) ) {
			$order->add_order_note( sprintf( /* translators: %s: error */ __( 'E-Rechnung konnte nicht per E-Mail versendet werden: %s', 'invoapi-e-rechnung' ), $result->get_error_message() ) );
			return false;
		}
		$order->update_meta_data( self::META_SENT, current_time( 'mysql' ) );
		$order->save();
		$order->add_order_note( sprintf( /* translators: %s: e-mail */ __( 'E-Rechnung per E-Mail an %s versendet.', 'invoapi-e-rechnung' ), $order->get_billing_email() ) );
		return true;
	}

	/**
	 * Delete an invoice that never left the shop. Sent invoices are kept: they
	 * fall under the retention duty (§ 147 AO); correct them with a credit note.
	 * The order note keeps the gap in the number sequence explainable.
	 */
	public static function delete( WC_Order $order ): bool {
		if ( $order->get_meta( self::META_SENT ) ) {
			return false;
		}
		$number = (string) $order->get_meta( self::META_NUMBER );
		$path   = Invoapi_WC_Storage::path( (string) $order->get_meta( self::META_FILE ) );
		if ( $path ) {
			wp_delete_file( $path );
		}
		foreach ( array( self::META_NUMBER, self::META_FILE, self::META_FILENAME, self::META_MIME, self::META_STATUS, self::META_ERRORS, self::META_CREATED ) as $key ) {
			$order->delete_meta_data( $key );
		}
		$order->save();
		$order->add_order_note( sprintf( /* translators: %s: invoice number */ __( 'E-Rechnung %s gelöscht (war nicht versendet). Die Nummer wird nicht erneut vergeben.', 'invoapi-e-rechnung' ), $number ) );
		return true;
	}

	/** Attach the invoice to WooCommerce's "completed order" and "invoice" e-mails, if configured. */
	public static function attach_to_email( $attachments, $email_id, $object ) {
		if ( 'attach' !== Invoapi_WC_Settings::get( 'delivery' ) || ! $object instanceof WC_Order ) {
			return $attachments;
		}
		if ( ! in_array( $email_id, Invoapi_WC_Settings::strings( 'attach_emails' ), true ) ) {
			return $attachments;
		}
		// The e-mail carries the order object from before the status change, without
		// the invoice generated a moment ago, so read the order again.
		$order = wc_get_order( $object->get_id() );
		if ( ! $order || 'valid' !== $order->get_meta( self::META_STATUS ) ) {
			return $attachments;
		}
		$path = Invoapi_WC_Storage::path( (string) $order->get_meta( self::META_FILE ) );
		if ( $path ) {
			// A string key names the attachment (WordPress 6.2+): no temporary copy needed.
			$attachments = (array) $attachments;
			$attachments[ sanitize_file_name( (string) $order->get_meta( self::META_FILENAME ) ) ] = $path;
			$order->update_meta_data( self::META_SENT, current_time( 'mysql' ) );
			$order->save();
		}
		return $attachments;
	}

	/** @return array{0: string, 1: ?string, 2: string, 3: ?string} format, syntax, output, profile */
	private static function format(): array {
		switch ( Invoapi_WC_Settings::get( 'format' ) ) {
			case 'xrechnung_cii':
				return array( 'xrechnung', 'cii', 'xml', null );
			case 'xrechnung_ubl':
				return array( 'xrechnung', 'ubl', 'xml', null );
			default:
				return array( 'zugferd', null, 'pdf', 'en16931' );
		}
	}

	/** The file name from the configured pattern, e.g. "Rechnung_RE-2026-0042.pdf". */
	private static function filename( WC_Order $order, string $number, string $extension ): string {
		$base = strtr(
			(string) Invoapi_WC_Settings::get( 'filename_format' ),
			array(
				'{invoice_number}' => $number,
				'{order_number}'   => (string) $order->get_order_number(),
				'{shop_name}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
		$base = sanitize_file_name( remove_accents( $base ) );
		return ( '' !== $base ? $base : sanitize_file_name( $number ) ) . '.' . $extension;
	}

	/** The next number of the shop's own sequence, taken atomically so two orders never share one. */
	private static function next_number( WC_Order $order ): string {
		$date = (int) strtotime( Invoapi_WC_Invoice_Builder::issue_date( $order ) . ' 12:00:00 UTC' );
		if ( 'order' === Invoapi_WC_Settings::get( 'number_mode' ) ) {
			return Invoapi_WC_Settings::format_number( (string) $order->get_order_number(), $date, false );
		}
		global $wpdb;
		$option = Invoapi_WC_Settings::PREFIX . 'number_next';
		if ( false === get_option( $option, false ) ) {
			add_option( $option, (string) Invoapi_WC_Settings::get( 'number_next' ), '', false );
		}
		// UPDATE … SET x = LAST_INSERT_ID(x + 1) increments and returns in one statement.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1) WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$next = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return Invoapi_WC_Settings::format_number( (string) ( $next - 1 ), $date );
	}
}
