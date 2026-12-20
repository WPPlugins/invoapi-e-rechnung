<?php
/**
 * Turns a WooCommerce order into invoapi's canonical invoice.
 *
 * Amounts are taken net and after discounts, exactly as WooCommerce booked them;
 * invoapi then recomputes the VAT breakdown and totals by the EN 16931 rules.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Invoice_Builder {

	private const EU = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );

	/**
	 * @return array<string, mixed>
	 */
	public static function build( WC_Order $order, string $invoice_number ): array {
		$issue      = self::issue_date( $order );
		$seller     = self::seller();
		$buyer      = self::buyer( $order );
		$small      = 'yes' === Invoapi_WC_Settings::get( 'small_business' );
		$category   = self::zero_rate_category( $order, $seller['address']['country_code'], $buyer, $small );
		$lines      = array();

		$hide_free  = 'yes' === Invoapi_WC_Settings::get( 'hide_free_lines' );
		foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item ) {
			if ( $hide_free && 0.0 === (float) $item->get_total() ) {
				continue;
			}
			$lines[] = self::line( $order, $item, $category, $small );
		}
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( (float) $item->get_total() !== 0.0 ) {
				$line         = self::line( $order, $item, $category, $small );
				$line['name'] = sprintf( /* translators: %s: shipping method */ Invoapi_WC_Settings::t( 'Versand: %s', 'Shipping: %s' ), $item->get_name() );
				$lines[]      = $line;
			}
		}
		// Position numbers 1, 2, 3 on the invoice, not WooCommerce's internal item IDs.
		foreach ( $lines as $index => &$numbered ) {
			$numbered['id'] = (string) ( $index + 1 );
		}
		unset( $numbered );

		$invoice = array(
			'invoice_number'       => $invoice_number,
			'issue_date'           => $issue,
			'currency'             => $order->get_currency(),
			'buyer_reference'      => self::buyer_reference( $order ),
			'sales_order_reference' => (string) $order->get_order_number(),
			'seller'               => $seller,
			'buyer'                => $buyer,
			'line_items'           => $lines,
			'payment'              => self::payment( $order, $issue ),
			'notes'                => array(),
		);

		$delivered = $order->get_date_completed() ?: $order->get_date_created();
		if ( $delivered ) {
			$invoice['delivery'] = array( 'delivery_date' => $delivered->date( 'Y-m-d' ) );
		}
		$ship_to = self::delivery_address( $order );
		if ( $ship_to ) {
			$invoice['delivery'] = array_merge( $invoice['delivery'] ?? array(), $ship_to );
		}
		if ( ! $order->is_paid() ) {
			$invoice['due_date'] = gmdate( 'Y-m-d', strtotime( $issue . ' +' . max( 0, (int) Invoapi_WC_Settings::get( 'due_days' ) ) . ' days' ) );
		} else {
			$invoice['prepaid_amount'] = self::money( (float) $order->get_total() );
		}
		if ( $small ) {
			$invoice['notes'][] = array( 'text' => Invoapi_WC_Settings::t( 'Gemäß § 19 UStG wird keine Umsatzsteuer berechnet.', 'No VAT charged under the German small business rule (§ 19 UStG).' ) );
		} elseif ( 'AE' === $category ) {
			$invoice['notes'][] = array( 'text' => Invoapi_WC_Settings::t( 'Steuerschuldnerschaft des Leistungsempfängers (Reverse Charge).', 'Reverse charge: VAT is payable by the recipient.' ) );
		}
		if ( 'yes' === Invoapi_WC_Settings::get( 'include_customer_note' ) && '' !== trim( (string) $order->get_customer_note() ) ) {
			$invoice['notes'][] = array( 'text' => sprintf( /* translators: %s: note */ Invoapi_WC_Settings::t( 'Ihre Anmerkung: %s', 'Your note: %s' ), trim( wp_strip_all_tags( $order->get_customer_note() ) ) ) );
		}
		foreach ( self::order_meta_notes( $order ) as $note ) {
			$invoice['notes'][] = array( 'text' => $note );
		}
		if ( empty( $invoice['notes'] ) ) {
			unset( $invoice['notes'] );
		}

		/**
		 * Last chance to adjust the invoice before it is sent to invoapi.
		 *
		 * @param array    $invoice Canonical invoice, see https://invoapi.de/docs.
		 * @param WC_Order $order   The order.
		 */
		return apply_filters( 'invoapi_wc_invoice_data', $invoice, $order );
	}

	/**
	 * The shipping address as delivery address (BG-15), only when it differs from
	 * the billing address – the same address twice adds nothing.
	 */
	private static function delivery_address( WC_Order $order ): array {
		if ( ! $order->has_shipping_address() || '' === trim( $order->get_shipping_address_1() ) ) {
			return array();
		}
		$shipping = array( $order->get_shipping_address_1(), $order->get_shipping_postcode(), $order->get_shipping_city(), $order->get_shipping_country() );
		$billing  = array( $order->get_billing_address_1(), $order->get_billing_postcode(), $order->get_billing_city(), $order->get_billing_country() );
		$name     = trim( $order->get_shipping_company() ) ?: trim( $order->get_formatted_shipping_full_name() );
		$bname    = trim( $order->get_billing_company() ) ?: trim( $order->get_formatted_billing_full_name() );
		if ( $shipping === $billing && $name === $bname ) {
			return array();
		}
		return array(
			'party_name' => $name ?: null,
			'address'    => array_filter(
				array(
					'street'            => $order->get_shipping_address_1(),
					'additional_street' => $order->get_shipping_address_2(),
					'city'              => $order->get_shipping_city(),
					'postal_code'       => $order->get_shipping_postcode(),
					'country_code'      => $order->get_shipping_country() ?: 'DE',
				)
			),
		);
	}

	/** The invoice date: the day of creation, or the order date if so configured. */
	public static function issue_date( WC_Order $order ): string {
		$created = $order->get_date_created();
		if ( 'order' === Invoapi_WC_Settings::get( 'invoice_date' ) && $created ) {
			return $created->date( 'Y-m-d' );
		}
		return current_time( 'Y-m-d' );
	}

	/** "Bezeichnung: Wert" for every configured order meta field that is filled. */
	private static function order_meta_notes( WC_Order $order ): array {
		$notes = array();
		foreach ( preg_split( '/\R/', (string) Invoapi_WC_Settings::get( 'order_meta_fields' ) ) as $row ) {
			$parts = array_map( 'trim', explode( '|', $row, 2 ) );
			if ( '' === $parts[0] ) {
				continue;
			}
			$value = $order->get_meta( $parts[0] );
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				$notes[] = ( $parts[1] ?? '' ? $parts[1] : $parts[0] ) . ': ' . trim( wp_strip_all_tags( (string) $value ) );
			}
		}
		return array_slice( $notes, 0, 20 );
	}

	/**
	 * @param WC_Order_Item_Product|WC_Order_Item_Fee|WC_Order_Item_Shipping $item
	 * @return array<string, mixed>
	 */
	private static function line( WC_Order $order, $item, string $zero_category, bool $small ): array {
		$quantity = $item instanceof WC_Order_Item_Product ? max( 1, (float) $item->get_quantity() ) : 1.0;
		$net      = (float) $item->get_total();
		$tax      = (float) $item->get_total_tax();
		$rate     = self::rate_of( $item, $net, $tax );

		$line = array(
			'id'         => (string) $item->get_id(),
			'name'       => wp_strip_all_tags( $item->get_name() ),
			'quantity'   => $quantity,
			'unit_code'  => $item instanceof WC_Order_Item_Product ? 'H87' : 'C62',
			// Four decimals keep quantity × price on the line total WooCommerce booked.
			'unit_price' => round( $net / $quantity, 4 ),
		);
		if ( $small ) {
			$line['vat_category'] = 'E';
			$line['vat_rate']     = 0;
		} elseif ( $rate > 0 ) {
			$line['vat_category'] = 'S';
			$line['vat_rate']     = $rate;
		} else {
			$line['vat_category'] = $zero_category;
			$line['vat_rate']     = 0;
		}
		if ( $item instanceof WC_Order_Item_Product ) {
			$product = $item->get_product();
			if ( $product && $product->get_sku() ) {
				$line['seller_item_id'] = $product->get_sku();
			}
			// GTIN/EAN from WooCommerce's own field (9.2+), only if it is a well-formed GTIN.
			$gtin = $product && method_exists( $product, 'get_global_unique_id' ) ? preg_replace( '/\s+/', '', (string) $product->get_global_unique_id() ) : '';
			if ( preg_match( '/^\d{8}$|^\d{12,14}$/', $gtin ) ) {
				$line['standard_item_id']        = $gtin;
				$line['standard_item_id_scheme'] = '0160';
			}
			if ( 'yes' === Invoapi_WC_Settings::get( 'show_variation' ) ) {
				$details = array();
				foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
					$details[] = wp_strip_all_tags( $meta->display_key ) . ': ' . trim( wp_strip_all_tags( $meta->display_value ) );
				}
				if ( $details ) {
					$line['description'] = mb_substr( implode( ', ', $details ), 0, 500 );
				}
			}
		}
		return $line;
	}

	/** The VAT rate WooCommerce applied, read from the tax rate itself and not inferred from rounded amounts. */
	private static function rate_of( $item, float $net, float $tax ): float {
		if ( $tax <= 0 ) {
			return 0.0;
		}
		$taxes = $item->get_taxes();
		foreach ( (array) ( $taxes['total'] ?? array() ) as $rate_id => $amount ) {
			if ( '' !== $amount && (float) $amount !== 0.0 ) {
				$percent = WC_Tax::get_rate_percent_value( (int) $rate_id );
				if ( $percent > 0 ) {
					return (float) $percent;
				}
			}
		}
		// Fallback for rates that no longer exist: derive it and snap to the German rates.
		$derived = $net > 0 ? $tax / $net * 100 : 0;
		foreach ( array( 19.0, 7.0, 0.0 ) as $known ) {
			if ( abs( $derived - $known ) < 0.6 ) {
				return $known;
			}
		}
		return round( $derived, 2 );
	}

	/** Why a line carries no VAT: EU reverse charge, export outside the EU, or a plain exemption. */
	private static function zero_rate_category( WC_Order $order, string $seller_country, array $buyer, bool $small ): string {
		if ( $small ) {
			return 'E';
		}
		$country = $buyer['address']['country_code'];
		if ( $country !== $seller_country && in_array( $country, self::EU, true ) && ! empty( $buyer['vat_id'] ) ) {
			return 'AE';
		}
		if ( ! in_array( $country, self::EU, true ) ) {
			return 'G';
		}
		return 'Z';
	}

	/** @return array<string, mixed> */
	public static function seller(): array {
		$get     = static fn ( string $key, string $fallback = '' ) => trim( (string) Invoapi_WC_Settings::get( $key, $fallback ) );
		$country = wc_format_country_state_string( (string) get_option( 'woocommerce_default_country', 'DE' ) );
		$name    = $get( 'seller_name' ) ?: get_bloginfo( 'name' );
		$email   = $get( 'seller_email' ) ?: (string) get_option( 'admin_email' );
		$phone   = $get( 'seller_phone' );
		$party   = array(
			'name'    => $name,
			'email'   => $email,
			'address' => array(
				'street'            => (string) get_option( 'woocommerce_store_address' ),
				'additional_street' => (string) get_option( 'woocommerce_store_address_2' ) ?: null,
				'city'              => (string) get_option( 'woocommerce_store_city' ),
				'postal_code'       => (string) get_option( 'woocommerce_store_postcode' ),
				'country_code'      => $country['country'] ?: 'DE',
			),
			'contact' => array_filter(
				array(
					'name'  => $get( 'seller_contact' ) ?: $name,
					'phone' => $phone,
					'email' => $email,
				)
			),
		);
		if ( $get( 'seller_vat_id' ) ) {
			$party['vat_id'] = strtoupper( str_replace( ' ', '', $get( 'seller_vat_id' ) ) );
		}
		if ( $get( 'seller_tax_number' ) ) {
			$party['tax_number'] = $get( 'seller_tax_number' );
		}
		if ( $get( 'seller_register' ) ) {
			$party['additional_legal_information'] = $get( 'seller_register' );
		}
		if ( $phone ) {
			$party['phone'] = $phone;
		}
		// XRechnung asks for the seller's electronic address; the invoice e-mail is the usual one.
		$party['electronic_address']        = $email;
		$party['electronic_address_scheme'] = 'EM';
		$party['address']                   = array_filter( $party['address'], static fn ( $value ) => null !== $value && '' !== $value );
		return $party;
	}

	/** @return array<string, mixed> */
	/**
	 * The region as a name, and none in Germany, Austria and Switzerland, where
	 * addresses do not carry one (WooCommerce stores codes such as "DE-BY").
	 */
	private static function state_name( string $country, string $state ): string {
		if ( '' === $state || in_array( $country, array( 'DE', 'AT', 'CH' ), true ) ) {
			return '';
		}
		$states = WC()->countries->get_states( $country );
		return is_array( $states ) && isset( $states[ $state ] ) ? html_entity_decode( (string) $states[ $state ], ENT_QUOTES ) : $state;
	}

	private static function buyer( WC_Order $order ): array {
		$company = trim( $order->get_billing_company() );
		$person  = trim( $order->get_formatted_billing_full_name() );
		$email   = $order->get_billing_email();
		$party   = array(
			'name'    => $company ?: ( $person ?: Invoapi_WC_Settings::t( 'Kunde', 'Customer' ) ),
			'email'   => $email,
			'address' => array_filter(
				array(
					'street'            => $order->get_billing_address_1(),
					'additional_street' => $order->get_billing_address_2(),
					'city'              => $order->get_billing_city(),
					'postal_code'       => $order->get_billing_postcode(),
					'state'             => self::state_name( $order->get_billing_country(), $order->get_billing_state() ),
					'country_code'      => $order->get_billing_country() ?: 'DE',
				)
			),
		);
		if ( $company && $person ) {
			$party['contact'] = array_filter( array( 'name' => $person, 'email' => $email, 'phone' => $order->get_billing_phone() ) );
		}
		if ( $email ) {
			$party['electronic_address']        = $email;
			$party['electronic_address_scheme'] = 'EM';
		}
		$vat_id = Invoapi_WC_Checkout::vat_id( $order );
		if ( $vat_id ) {
			$party['vat_id'] = $vat_id;
		}
		return $party;
	}

	/** The Leitweg-ID when the buyer gave one; otherwise the order number, which XRechnung accepts as buyer reference. */
	/**
	 * BT-10: the Leitweg-ID of public buyers; otherwise the order number or the
	 * customer number, as configured (XRechnung requires the field, BR-DE-15).
	 * Guests have no customer number, so they fall back to the order number.
	 */
	private static function buyer_reference( WC_Order $order ): string {
		$leitweg = Invoapi_WC_Checkout::leitweg_id( $order );
		if ( '' !== $leitweg ) {
			return $leitweg;
		}
		$customer_id = (int) $order->get_customer_id();
		if ( 'customer' === Invoapi_WC_Settings::get( 'buyer_reference_fallback' ) && $customer_id ) {
			$key    = trim( (string) Invoapi_WC_Settings::get( 'customer_number_meta' ) );
			$number = '' !== $key ? trim( (string) get_user_meta( $customer_id, $key, true ) ) : '';
			return '' !== $number ? $number : (string) $customer_id;
		}
		return (string) $order->get_order_number();
	}

	/** @return array<string, mixed> */
	private static function payment( WC_Order $order, string $issue ): array {
		$method  = $order->get_payment_method();
		$payment = array(
			'means_code'        => self::means_code( $method ),
			'means_text'        => $order->get_payment_method_title() ?: null,
			'payment_reference' => (string) $order->get_order_number(),
		);
		if ( '58' === $payment['means_code'] ) {
			list( $iban, $bic ) = self::bank_account();
			if ( $iban ) {
				$payment['iban'] = $iban;
				if ( $bic ) {
					$payment['bic'] = $bic;
				}
			}
		}
		if ( $order->is_paid() ) {
			$paid             = $order->get_date_paid();
			$payment['terms'] = $paid
				? sprintf( /* translators: %s: date */ Invoapi_WC_Settings::t( 'Bereits bezahlt am %s.', 'Paid on %s.' ), $paid->date( Invoapi_WC_Settings::t( 'd.m.Y', 'j M Y' ) ) )
				: Invoapi_WC_Settings::t( 'Bereits bezahlt.', 'Already paid.' );
		} else {
			$days             = max( 0, (int) Invoapi_WC_Settings::get( 'due_days' ) );
			$payment['terms'] = sprintf( /* translators: %d: days */ Invoapi_WC_Settings::t( 'Zahlbar innerhalb von %d Tagen ohne Abzug.', 'Payable within %d days without deduction.' ), $days );
		}
		return array_filter( $payment, static fn ( $value ) => null !== $value && '' !== $value );
	}

	/**
	 * UNTDID 4461 payment means. Bank transfer, cheque and cash on delivery are
	 * WooCommerce's own offline methods; everything else (WooPayments, Stripe,
	 * PayPal, Klarna, Apple Pay, Mollie …) is paid through a payment service, so
	 * 68 "online payment service". Card codes 48/54 would oblige XRechnung to
	 * carry card digits (BR-DE-24) that a shop never sees.
	 */
	private static function means_code( string $method ): string {
		$map = array(
			'bacs'   => '58', // SEPA credit transfer
			'cheque' => '20',
			'cod'    => '10', // cash on delivery
		);
		return $map[ $method ] ?? '68';
	}

	/**
	 * IBAN and BIC for bank transfer: from the plugin settings, otherwise from
	 * WooCommerce's own "Überweisung" settings, where every shop that offers bank
	 * transfer has entered its account.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function bank_account(): array {
		$clean = static fn( $value ) => strtoupper( str_replace( ' ', '', trim( (string) $value ) ) );
		$iban  = $clean( Invoapi_WC_Settings::get( 'seller_iban' ) );
		if ( '' !== $iban ) {
			return array( $iban, $clean( Invoapi_WC_Settings::get( 'seller_bic' ) ) );
		}
		foreach ( (array) get_option( 'woocommerce_bacs_accounts', array() ) as $account ) {
			if ( ! empty( $account['iban'] ) ) {
				return array( $clean( $account['iban'] ), $clean( $account['bic'] ?? '' ) );
			}
		}
		return array( '', '' );
	}

	private static function money( float $amount ): string {
		return number_format( $amount, 2, '.', '' );
	}
}
