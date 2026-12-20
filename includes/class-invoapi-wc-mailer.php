<?php
/**
 * Sends the invoice e-mail through wp_mail().
 *
 * "WordPress" mode leaves the transport alone, so whatever SMTP plugin the shop
 * uses (WP Mail SMTP, FluentSMTP, Post SMTP …) delivers it. "SMTP" mode points
 * PHPMailer at the server configured here — for this one message only, so the
 * rest of the site keeps its own setup.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Mailer {

	/** Last wp_mail failure, captured for the order note. */
	private static string $last_error = '';

	/**
	 * @return true|WP_Error
	 */
	public static function send_invoice( WC_Order $order, string $file_path, string $filename, string $invoice_number ) {
		$to = $order->get_billing_email();
		if ( ! is_email( $to ) ) {
			return new WP_Error( 'invoapi_no_email', __( 'Die Bestellung hat keine gültige E-Mail-Adresse.', 'invoapi-e-rechnung' ) );
		}

		$replacements = array(
			'{invoice_number}' => $invoice_number,
			'{order_number}'   => (string) $order->get_order_number(),
			'{customer_name}'  => trim( $order->get_formatted_billing_full_name() ) ?: $order->get_billing_company(),
			'{shop_name}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		$subject = strtr( (string) Invoapi_WC_Settings::get( 'mail_subject' ), $replacements );
		$body    = strtr( (string) Invoapi_WC_Settings::get( 'mail_body' ), $replacements );

		$headers   = array( 'Content-Type: text/plain; charset=UTF-8' );
		$from      = sanitize_email( (string) Invoapi_WC_Settings::get( 'mail_from' ) );
		$from_name = (string) Invoapi_WC_Settings::get( 'mail_from_name' );
		if ( $from ) {
			$headers[] = sprintf( 'From: %s <%s>', $from_name ?: wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $from );
		}
		$bcc = sanitize_email( (string) Invoapi_WC_Settings::get( 'mail_bcc' ) );
		if ( $bcc ) {
			$headers[] = 'Bcc: ' . $bcc;
		}


		$use_smtp = 'smtp' === Invoapi_WC_Settings::get( 'mail_transport' ) && '' !== trim( (string) Invoapi_WC_Settings::get( 'smtp_host' ) );
		if ( $use_smtp ) {
			add_action( 'phpmailer_init', array( self::class, 'configure_smtp' ), PHP_INT_MAX );
		}
		self::$last_error = '';
		add_action( 'wp_mail_failed', array( self::class, 'capture_error' ) );

		// A string key names the attachment (WordPress 6.2+), so the stored file goes out as RE-….pdf.
		$sent = wp_mail( $to, $subject, $body, $headers, array( sanitize_file_name( $filename ) => $file_path ) );

		remove_action( 'wp_mail_failed', array( self::class, 'capture_error' ) );
		if ( $use_smtp ) {
			remove_action( 'phpmailer_init', array( self::class, 'configure_smtp' ), PHP_INT_MAX );
		}

		if ( ! $sent ) {
			return new WP_Error( 'invoapi_mail_failed', self::$last_error ?: __( 'Die E-Mail konnte nicht versendet werden.', 'invoapi-e-rechnung' ) );
		}
		return true;
	}

	/** @param PHPMailer\PHPMailer\PHPMailer $mailer */
	public static function configure_smtp( $mailer ): void {
		$mailer->isSMTP();
		$mailer->Host     = (string) Invoapi_WC_Settings::get( 'smtp_host' );
		$mailer->Port     = (int) Invoapi_WC_Settings::get( 'smtp_port' );
		$secure           = (string) Invoapi_WC_Settings::get( 'smtp_secure' );
		$mailer->SMTPSecure  = 'none' === $secure ? '' : $secure;
		$mailer->SMTPAutoTLS = 'none' !== $secure;
		$user             = (string) Invoapi_WC_Settings::get( 'smtp_user' );
		$mailer->SMTPAuth = '' !== $user;
		if ( $mailer->SMTPAuth ) {
			$mailer->Username = $user;
			$mailer->Password = (string) Invoapi_WC_Settings::get( 'smtp_pass' );
		}
	}

	public static function capture_error( WP_Error $error ): void {
		self::$last_error = $error->get_error_message();
	}
}
