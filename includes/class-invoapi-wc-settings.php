<?php
/**
 * The settings tab under WooCommerce → Einstellungen → E-Rechnung.
 *
 * Uses WooCommerce's own settings framework, so nonces, capability checks and
 * the save button come from WooCommerce itself.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Settings {

	public const TAB    = 'invoapi';
	public const PREFIX = 'invoapi_wc_';

	/**
	 * The four designs. A template fixes the structure (layout, decoration, total
	 * bar) and suggests colours, font and logo position, which stay adjustable.
	 */
	private const TEMPLATES = array(
		'schlicht'    => array( 'design_decor' => 'none', 'design_total_box' => 'no', 'design_layout' => 'standard', 'design_font' => 'sans', 'design_accent' => '', 'design_header_bg' => '', 'design_header_text' => '', 'design_logo_position' => 'left', 'design_font_scale' => 'normal' ),
		'modern'      => array( 'design_decor' => 'none', 'design_total_box' => 'no', 'design_layout' => 'standard', 'design_font' => 'sans', 'design_accent' => '#2563eb', 'design_header_bg' => '#2563eb', 'design_header_text' => '#ffffff', 'design_logo_position' => 'right', 'design_font_scale' => 'normal' ),
		'band'        => array( 'design_decor' => 'band', 'design_total_box' => 'yes', 'design_layout' => 'standard', 'design_font' => 'sans', 'design_accent' => '#f59e0b', 'design_header_bg' => '#1f2937', 'design_header_text' => '#ffffff', 'design_logo_position' => 'left', 'design_font_scale' => 'normal' ),
		'zweispaltig' => array( 'design_decor' => 'none', 'design_total_box' => 'no', 'design_layout' => 'split', 'design_font' => 'sans', 'design_accent' => '#1d9bf0', 'design_header_bg' => '', 'design_header_text' => '', 'design_logo_position' => 'left', 'design_font_scale' => 'normal' ),
	);

	/** Design settings sent to the live preview: text-like fields and checkboxes. */
	private const DESIGN_KEYS   = array( 'design_template', 'design_payment', 'design_stamp_style', 'seller_logo', 'design_signature', 'design_signature_name', 'design_logo_position', 'design_logo_size', 'design_accent', 'design_header_bg', 'design_header_text', 'design_font', 'design_font_scale', 'design_intro', 'design_closing', 'design_extra_title', 'design_extra_text', 'design_footer_mode', 'design_footer' );
	private const DESIGN_CHECKS = array( 'design_show_name', 'design_item_ids', 'design_paid_stamp', 'design_barcode' );

	/** Templates from 0.5 and earlier, mapped to the nearest of the four. */
	private const LEGACY_TEMPLATES = array(
		'standard' => 'schlicht',
		'classic'  => 'schlicht',
		'minimal'  => 'schlicht',
		'bold'     => 'modern',
		'boxed'    => 'modern',
		'split'    => 'zweispaltig',
		'diagonal' => 'band',
		'wave'     => 'band',
		'contrast' => 'band',
		'soft'     => 'band',
	);

	/** The chosen template, one of the four; older names are mapped. */
	public static function template( ?string $value = null ): string {
		$value = (string) ( $value ?? self::get( 'design_template' ) );
		$value = self::LEGACY_TEMPLATES[ $value ] ?? $value;
		return isset( self::TEMPLATES[ $value ] ) ? $value : 'schlicht';
	}

	public static function init(): void {
		add_filter( 'woocommerce_settings_tabs_array', array( self::class, 'add_tab' ), 60 );
		add_action( 'woocommerce_sections_' . self::TAB, array( self::class, 'output_sections' ) );
		add_action( 'woocommerce_settings_tabs_' . self::TAB, array( self::class, 'output' ) );
		add_action( 'woocommerce_update_options_' . self::TAB, array( self::class, 'save' ) );
		add_action( 'woocommerce_admin_field_invoapi_color', array( self::class, 'color_field' ) );
		add_action( 'woocommerce_admin_field_invoapi_logo', array( self::class, 'logo_field' ) );
		add_action( 'woocommerce_admin_field_invoapi_number_preview', array( self::class, 'number_preview_field' ) );
		add_action( 'wp_ajax_invoapi_wc_preview', array( self::class, 'ajax_preview' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::PREFIX . 'seller_logo', 'absint' );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::PREFIX . 'design_signature', 'absint' );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	// -- reading settings ---------------------------------------------------------

	/** One option, with its default when it was never saved. */
	public static function get( string $key, $fallback = '' ) {
		$value = get_option( self::PREFIX . $key, null );
		if ( null === $value || '' === $value ) {
			$defaults = self::defaults();
			return $defaults[ $key ] ?? $fallback;
		}
		return $value;
	}

	public static function defaults(): array {
		return array(
			'api_base_url'         => 'https://api.invoapi.de',
			'format'               => 'zugferd_pdf',
			'trigger_statuses'     => array( 'completed' ),
			'exclude_gateways'     => array(),
			'free_orders'          => 'yes',
			'invoice_date'         => 'created',
			'number_mode'          => 'sequence',
			'number_prefix'        => 'RE-[Y]-',
			'number_suffix'        => '',
			'number_padding'       => '4',
			'number_next'          => '1',
			'filename_format'      => '{invoice_number}',
			'due_days'             => '14',
			'small_business'       => 'no',
			'include_customer_note' => 'no',
			'show_variation'       => 'yes',
			'hide_free_lines'      => 'no',
			'delivery'             => 'separate',
			'attach_emails'        => array( 'customer_completed_order', 'customer_invoice' ),
			'mail_transport'       => 'wordpress',
			'smtp_port'            => '587',
			'smtp_secure'          => 'tls',
			'mail_subject'         => self::t( 'Ihre Rechnung {invoice_number} zu Bestellung {order_number}', 'Your invoice {invoice_number} for order {order_number}' ),
			'mail_body'            => self::t(
				"Guten Tag {customer_name},\n\nvielen Dank für Ihre Bestellung {order_number}. Im Anhang finden Sie Ihre Rechnung {invoice_number} als E-Rechnung.\n\nMit freundlichen Grüßen\n{shop_name}",
				"Hello {customer_name},\n\nthank you for your order {order_number}. Please find your invoice {invoice_number} attached as an e-invoice.\n\nKind regards\n{shop_name}"
			),
			'customer_download'    => array( 'account_list', 'account_details' ),
			'vat_id_field'         => 'yes',
			'leitweg_field'        => 'yes',
			'design_template'      => 'schlicht',
			'design_font'          => 'sans',
			'design_font_scale'    => 'normal',
			'design_logo_position' => 'left',
			'design_logo_size'     => 'medium',
			'design_footer_mode'   => 'auto',
			'design_item_ids'      => 'yes',
			'design_item_images'   => 'no',
			'design_paid_stamp'    => 'no',
			'design_stamp_style'   => 'box',
			'design_barcode'       => 'no',
			'design_payment'       => 'never',
			'buyer_reference_fallback' => 'order',
			'invoice_language'     => 'auto',
		);
	}

	/**
	 * Order statuses that create an invoice. Empty means manual only.
	 * Reads the single status of version 0.2 and earlier until the settings are saved again.
	 */
	public static function trigger_statuses(): array {
		if ( null === get_option( self::PREFIX . 'trigger_statuses', null ) ) {
			$old = get_option( self::PREFIX . 'trigger_status', null );
			if ( null !== $old ) {
				return 'manual' === $old ? array() : array( (string) $old );
			}
		}
		return array_values( array_filter( (array) self::get( 'trigger_statuses' ) ) );
	}

	/**
	 * The language of the invoice and of everything the customer sees: German
	 * when WordPress runs in German (de_DE, de_AT, de_CH …), English otherwise,
	 * unless fixed in the settings.
	 */
	public static function invoice_language(): string {
		$choice = (string) get_option( self::PREFIX . 'invoice_language', 'auto' );
		if ( in_array( $choice, array( 'de', 'en' ), true ) ) {
			return $choice;
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return str_starts_with( (string) $locale, 'de' ) ? 'de' : 'en';
	}

	/** Customer-facing text in the invoice language. */
	public static function t( string $de, string $en ): string {
		return 'de' === self::invoice_language() ? $de : $en;
	}

	public static function strings( string $key ): array {
		return array_values( array_filter( array_map( 'strval', (array) self::get( $key ) ) ) );
	}

	// -- tab, sub-tabs, output, save ------------------------------------------------

	public static function add_tab( array $tabs ): array {
		$tabs[ self::TAB ] = __( 'E-Rechnung', 'invoapi-e-rechnung' );
		return $tabs;
	}

	/** Sub-tabs: Rechnungen (default), Erstellen, Einstellungen, Design. */
	public static function sections(): array {
		return array(
			''              => __( 'Rechnungen', 'invoapi-e-rechnung' ),
			'erstellen'     => __( 'Erstellen', 'invoapi-e-rechnung' ),
			'einstellungen' => __( 'Einstellungen', 'invoapi-e-rechnung' ),
			'design'        => __( 'Design', 'invoapi-e-rechnung' ),
		);
	}

	public static function current_section(): string {
		global $current_section;
		$section = (string) $current_section;
		return array_key_exists( $section, self::sections() ) ? $section : '';
	}

	public static function section_url( string $section ): string {
		return admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB . ( '' !== $section ? '&section=' . $section : '' ) );
	}

	public static function output_sections(): void {
		$current = self::current_section();
		$links   = array();
		foreach ( self::sections() as $id => $label ) {
			$links[] = sprintf( '<li><a href="%s" class="%s">%s</a></li>', esc_url( self::section_url( $id ) ), $current === $id ? 'current' : '', esc_html( $label ) );
		}
		echo '<ul class="subsubsub">' . implode( ' | ', $links ) . '</ul><br class="clear" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
	}

	public static function output(): void {
		$notice = get_transient( 'invoapi_wc_connection_notice' );
		if ( is_array( $notice ) ) {
			delete_transient( 'invoapi_wc_connection_notice' );
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['message'] ) );
		}
		switch ( self::current_section() ) {
			case 'einstellungen':
				woocommerce_admin_fields( self::settings_fields() );
				break;
			case 'design':
				self::output_design();
				break;
			case 'erstellen':
				$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own switch for pages without settings
				Invoapi_WC_Invoice_List::output_create();
				break;
			default:
				$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own switch for pages without settings
				Invoapi_WC_Invoice_List::output();
		}
	}

	public static function save(): void {
		$section = self::current_section();
		if ( 'design' === $section ) {
			woocommerce_update_options( self::design_fields() );
			return;
		}
		if ( 'einstellungen' !== $section ) {
			return;
		}
		woocommerce_update_options( self::settings_fields() );
		delete_option( self::PREFIX . 'trigger_status' );
		// Check the key right away, so a typo shows up here and not on the first order.
		if ( '' !== (string) self::get( 'api_key' ) ) {
			$result = Invoapi_WC_API::from_settings()->check_connection();
			set_transient(
				'invoapi_wc_connection_notice',
				is_wp_error( $result )
					? array( 'type' => 'error', 'message' => sprintf( /* translators: %s: error message */ __( 'Verbindung zu invoapi fehlgeschlagen: %s', 'invoapi-e-rechnung' ), $result->get_error_message() ) )
					: array( 'type' => 'success', 'message' => __( 'Verbindung zu invoapi erfolgreich. Der API-Schlüssel ist gültig.', 'invoapi-e-rechnung' ) ),
				60
			);
		}
	}

	/** Styles and scripts for this settings tab only, nowhere else in the admin. */
	public static function enqueue_assets(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only decides which assets to load
		if ( ! isset( $_GET['page'], $_GET['tab'] ) || 'wc-settings' !== $_GET['page'] || self::TAB !== $_GET['tab'] ) {
			return;
		}
		$section = isset( $_GET['section'] ) ? sanitize_title( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable
		$section = array_key_exists( $section, self::sections() ) ? $section : '';

		wp_enqueue_style( 'invoapi-wc-admin', plugins_url( 'assets/admin.css', INVOAPI_WC_FILE ), array(), INVOAPI_WC_VERSION );
		wp_enqueue_script( 'invoapi-wc-admin', plugins_url( 'assets/admin.js', INVOAPI_WC_FILE ), array( 'jquery' ), INVOAPI_WC_VERSION, true );

		$config = array(
			'prefix' => self::PREFIX,
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'   => array(
				'updating'        => __( 'Aktualisiert …', 'invoapi-e-rechnung' ),
				'unavailable'     => __( 'Vorschau nicht verfügbar', 'invoapi-e-rechnung' ),
				'confirmBackfill' => __( 'Rechnungen für alle passenden Bestellungen ohne Rechnung erzeugen? Jede zählt auf Ihr Kontingent.', 'invoapi-e-rechnung' ),
			),
		);
		if ( '' === $section ) {
			$config['listBase'] = self::section_url( '' );
		}
		if ( 'erstellen' === $section ) {
			$config['createUrl']   = add_query_arg( array( 'action' => 'invoapi_wc_create', '_wpnonce' => wp_create_nonce( 'invoapi_wc_create' ) ), admin_url( 'admin-post.php' ) );
			$config['backfillUrl'] = add_query_arg( array( 'action' => 'invoapi_wc_backfill', '_wpnonce' => wp_create_nonce( 'invoapi_wc_backfill' ) ), admin_url( 'admin-post.php' ) );
		}
		if ( 'design' === $section ) {
			wp_enqueue_media();
			$config['design'] = array(
				'nonce'     => wp_create_nonce( 'invoapi_wc_preview' ),
				'keys'      => self::DESIGN_KEYS,
				'checks'    => self::DESIGN_CHECKS,
				'templates' => self::TEMPLATES,
			);
		}
		wp_add_inline_script( 'invoapi-wc-admin', 'window.invoapiWc = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	// -- the Einstellungen sub-tab ----------------------------------------------------

	private static function settings_fields(): array {
		$p        = self::PREFIX;
		$d        = self::defaults();
		$statuses = array();
		foreach ( wc_get_order_statuses() as $key => $label ) {
			$statuses[ substr( $key, 3 ) ] = $label;
		}
		$gateways = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
				$gateways[ $id ] = wp_strip_all_tags( $gateway->get_method_title() ?: $gateway->get_title() );
			}
		}
		$emails = array();
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			foreach ( WC()->mailer()->get_emails() as $email ) {
				if ( $email->is_customer_email() ) {
					$emails[ $email->id ] = $email->get_title();
				}
			}
		}
		$multi = array( 'class' => 'wc-enhanced-select', 'css' => 'min-width:420px' );

		return array(
			array(
				'title' => __( 'Verbindung zu invoapi', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'desc'  => wp_kses(
					__( 'Den API-Schlüssel legen Sie im <a href="https://invoapi.de/dashboard" target="_blank" rel="noopener">invoapi-Dashboard</a> unter API-Schlüssel an. Erzeugen zählt eine Rechnung auf Ihr Kontingent.', 'invoapi-e-rechnung' ),
					array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
				),
				'id'    => $p . 'section_api',
			),
			array(
				'title'             => __( 'API-Schlüssel', 'invoapi-e-rechnung' ),
				'id'                => $p . 'api_key',
				'type'              => 'password',
				'desc_tip'          => __( 'Beginnt mit inv_live_ oder inv_test_. Wird beim Speichern geprüft.', 'invoapi-e-rechnung' ),
				'custom_attributes' => array( 'autocomplete' => 'off' ),
			),
			array(
				'title'    => __( 'API-Adresse', 'invoapi-e-rechnung' ),
				'id'       => $p . 'api_base_url',
				'type'     => 'text',
				'default'  => $d['api_base_url'],
				'desc_tip' => __( 'Nur ändern, wenn Sie eine eigene invoapi-Instanz betreiben.', 'invoapi-e-rechnung' ),
			),
			array( 'type' => 'sectionend', 'id' => $p . 'section_api' ),

			array(
				'title' => __( 'Automatik', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'id'    => $p . 'section_auto',
			),
			array(
				'title'   => __( 'Format', 'invoapi-e-rechnung' ),
				'id'      => $p . 'format',
				'type'    => 'select',
				'default' => $d['format'],
				'options' => array(
					'zugferd_pdf'   => __( 'ZUGFeRD – PDF mit eingebettetem XML (empfohlen)', 'invoapi-e-rechnung' ),
					'xrechnung_ubl' => __( 'XRechnung (UBL) – XML', 'invoapi-e-rechnung' ),
					'xrechnung_cii' => __( 'XRechnung (CII) – XML', 'invoapi-e-rechnung' ),
				),
				'desc'    => __( 'ZUGFeRD-PDF ist für Kunden lesbar und zugleich maschinenlesbar; XRechnung verlangen öffentliche Auftraggeber.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Rechnungssprache', 'invoapi-e-rechnung' ),
				'id'      => $p . 'invoice_language',
				'type'    => 'select',
				'default' => $d['invoice_language'],
				'options' => array(
					'auto' => sprintf( /* translators: %s: language */ __( 'Automatisch nach WordPress-Sprache (jetzt: %s)', 'invoapi-e-rechnung' ), 'de' === self::invoice_language() ? __( 'Deutsch', 'invoapi-e-rechnung' ) : __( 'Englisch', 'invoapi-e-rechnung' ) ),
					'de'   => __( 'Immer Deutsch', 'invoapi-e-rechnung' ),
					'en'   => __( 'Immer Englisch', 'invoapi-e-rechnung' ),
				),
				'desc'    => __( 'Deutsch bei deutscher WordPress-Sprache, sonst Englisch. Gilt für die Rechnung, die Rechnungs-Mail und den Download im Kundenkonto.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Rechnung erzeugen bei Status', 'invoapi-e-rechnung' ),
				'id'      => $p . 'trigger_statuses',
				'type'    => 'multiselect',
				'default' => $d['trigger_statuses'],
				'value'   => self::trigger_statuses(),
				'options' => $statuses,
				'desc'    => __( 'Bei jedem gewählten Status wird einmal eine Rechnung erzeugt. Leer = nur manuell. Empfehlung: „In Bearbeitung“ – dann ist die Bestellung bezahlt.', 'invoapi-e-rechnung' ),
			) + $multi,
			array(
				'title'   => __( 'Nicht automatisch bei Zahlungsart', 'invoapi-e-rechnung' ),
				'id'      => $p . 'exclude_gateways',
				'type'    => 'multiselect',
				'default' => $d['exclude_gateways'],
				'options' => $gateways,
				'desc'    => __( 'Für diese Zahlungsarten entsteht keine automatische Rechnung; per Hand geht es weiterhin.', 'invoapi-e-rechnung' ),
			) + $multi,
			array(
				'title'   => __( 'Kostenlose Bestellungen', 'invoapi-e-rechnung' ),
				'id'      => $p . 'free_orders',
				'type'    => 'checkbox',
				'default' => $d['free_orders'],
				'desc'    => __( 'Auch für kostenlose Bestellungen automatisch eine Rechnung erzeugen.', 'invoapi-e-rechnung' ),
			),
			array( 'type' => 'sectionend', 'id' => $p . 'section_auto' ),

			array(
				'title' => __( 'Rechnungsnummer und Datum', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'id'    => $p . 'section_number',
			),
			array(
				'title'   => __( 'Rechnungsnummer', 'invoapi-e-rechnung' ),
				'id'      => $p . 'number_mode',
				'type'    => 'select',
				'default' => $d['number_mode'],
				'options' => array(
					'sequence' => __( 'Eigener fortlaufender Nummernkreis', 'invoapi-e-rechnung' ),
					'order'    => __( 'Bestellnummer verwenden', 'invoapi-e-rechnung' ),
				),
			),
			array(
				'title'   => __( 'Präfix', 'invoapi-e-rechnung' ),
				'id'      => $p . 'number_prefix',
				'type'    => 'text',
				'default' => $d['number_prefix'],
				'desc'    => __( 'Platzhalter: [Y] Jahr, [y] Jahr zweistellig, [m] Monat, [d] Tag – vom Rechnungsdatum.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Suffix', 'invoapi-e-rechnung' ),
				'id'      => $p . 'number_suffix',
				'type'    => 'text',
				'default' => $d['number_suffix'],
				'desc'    => __( 'Gleiche Platzhalter, z. B. -[m].', 'invoapi-e-rechnung' ),
			),
			array(
				'title'             => __( 'Mindestlänge der Zahl', 'invoapi-e-rechnung' ),
				'id'                => $p . 'number_padding',
				'type'              => 'number',
				'default'           => $d['number_padding'],
				'custom_attributes' => array( 'min' => 1, 'max' => 12, 'step' => 1 ),
				'desc'              => __( 'Mit führenden Nullen aufgefüllt, z. B. 4 → 0042.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'             => __( 'Nächste Nummer', 'invoapi-e-rechnung' ),
				'id'                => $p . 'number_next',
				'type'              => 'number',
				'default'           => $d['number_next'],
				'custom_attributes' => array( 'min' => 1, 'step' => 1 ),
			),
			array(
				'title' => __( 'Vorschau', 'invoapi-e-rechnung' ),
				'id'    => $p . 'number_preview',
				'type'  => 'invoapi_number_preview',
			),
			array(
				'title'   => __( 'Rechnungsdatum', 'invoapi-e-rechnung' ),
				'id'      => $p . 'invoice_date',
				'type'    => 'select',
				'default' => $d['invoice_date'],
				'options' => array(
					'created' => __( 'Tag, an dem die Rechnung erzeugt wird', 'invoapi-e-rechnung' ),
					'order'   => __( 'Bestelldatum', 'invoapi-e-rechnung' ),
				),
			),
			array(
				'title'             => __( 'Zahlungsziel (Tage)', 'invoapi-e-rechnung' ),
				'id'                => $p . 'due_days',
				'type'              => 'number',
				'default'           => $d['due_days'],
				'custom_attributes' => array( 'min' => 0, 'step' => 1 ),
				'desc'              => __( 'Nur für noch nicht bezahlte Bestellungen. Bezahlte erhalten „Bereits bezahlt am …“.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Dateiname', 'invoapi-e-rechnung' ),
				'id'      => $p . 'filename_format',
				'type'    => 'text',
				'default' => $d['filename_format'],
				'desc'    => __( 'Ohne Endung. Platzhalter: {invoice_number}, {order_number}, {shop_name}, z. B. Rechnung_{invoice_number}.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Kleinunternehmer (§ 19 UStG)', 'invoapi-e-rechnung' ),
				'id'      => $p . 'small_business',
				'type'    => 'checkbox',
				'default' => $d['small_business'],
				'desc'    => __( 'Keine Umsatzsteuer ausweisen; die Rechnung erhält den gesetzlichen Hinweis.', 'invoapi-e-rechnung' ),
			),
			array( 'type' => 'sectionend', 'id' => $p . 'section_number' ),

			array(
				'title' => __( 'Rechnungsinhalt', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'id'    => $p . 'section_content',
			),
			array(
				'title'   => __( 'Variantenangaben', 'invoapi-e-rechnung' ),
				'id'      => $p . 'show_variation',
				'type'    => 'checkbox',
				'default' => $d['show_variation'],
				'desc'    => __( 'Größe, Farbe und andere Artikelangaben unter dem Produktnamen.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Kundennotiz', 'invoapi-e-rechnung' ),
				'id'      => $p . 'include_customer_note',
				'type'    => 'checkbox',
				'default' => $d['include_customer_note'],
				'desc'    => __( 'Die Anmerkung des Kunden zur Bestellung als Hinweis auf die Rechnung setzen.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( '0-€-Positionen', 'invoapi-e-rechnung' ),
				'id'      => $p . 'hide_free_lines',
				'type'    => 'checkbox',
				'default' => $d['hide_free_lines'],
				'desc'    => __( 'Kostenlose Positionen (z. B. Gratisbeigaben) nicht aufführen.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'             => __( 'Zusätzliche Bestellfelder', 'invoapi-e-rechnung' ),
				'id'                => $p . 'order_meta_fields',
				'type'              => 'textarea',
				'placeholder'       => "_kundennummer|Kundennummer\n_lieferzeit|Lieferzeit",
				'desc'              => __( 'Eine Zeile je Feld: Meta-Schlüssel|Bezeichnung. Gefüllte Felder erscheinen als Hinweis auf der Rechnung.', 'invoapi-e-rechnung' ),
				'custom_attributes' => array( 'rows' => 3 ),
				'css'               => 'min-width:420px',
			),
			array( 'type' => 'sectionend', 'id' => $p . 'section_content' ),

			array(
				'title' => __( 'Ihre Firmendaten (Verkäufer)', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'desc'  => __( 'Pflichtangaben für die E-Rechnung. Leere Felder werden aus der WooCommerce-Shopadresse übernommen.', 'invoapi-e-rechnung' ),
				'id'    => $p . 'section_seller',
			),
			array( 'title' => __( 'Firmenname', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_name', 'type' => 'text', 'placeholder' => get_bloginfo( 'name' ) ),
			array( 'title' => __( 'Inhaber / Geschäftsführung', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_contact', 'type' => 'text', 'desc_tip' => __( 'Bei Einzelunternehmen der vollständige Name des Inhabers.', 'invoapi-e-rechnung' ) ),
			array( 'title' => __( 'USt-IdNr.', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_vat_id', 'type' => 'text', 'placeholder' => 'DE123456789' ),
			array( 'title' => __( 'Steuernummer', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_tax_number', 'type' => 'text', 'desc_tip' => __( 'Nur nötig, wenn Sie keine USt-IdNr. haben.', 'invoapi-e-rechnung' ) ),
			array( 'title' => __( 'Handelsregister', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_register', 'type' => 'text', 'placeholder' => 'HRB 12345, Amtsgericht Würzburg' ),
			array( 'title' => __( 'E-Mail für Rechnungsfragen', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_email', 'type' => 'email', 'placeholder' => get_option( 'admin_email' ) ),
			array( 'title' => __( 'Telefon', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_phone', 'type' => 'text', 'desc_tip' => __( 'XRechnung verlangt eine Telefonnummer des Verkäufers.', 'invoapi-e-rechnung' ) ),
			array( 'title' => __( 'IBAN', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_iban', 'type' => 'text', 'desc' => __( 'Nur nötig, wenn Kunden per Überweisung zahlen. Leer = aus WooCommerce → Zahlungen → Überweisung. Für Karte, PayPal, Klarna usw. braucht die E-Rechnung keine IBAN.', 'invoapi-e-rechnung' ) ),
			array( 'title' => __( 'BIC', 'invoapi-e-rechnung' ), 'id' => $p . 'seller_bic', 'type' => 'text' ),
			array( 'type' => 'sectionend', 'id' => $p . 'section_seller' ),

			array(
				'title' => __( 'Versand an den Kunden', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'id'    => $p . 'section_mail',
			),
			array(
				'title'   => __( 'Versand', 'invoapi-e-rechnung' ),
				'id'      => $p . 'delivery',
				'type'    => 'select',
				'default' => $d['delivery'],
				'options' => array(
					'separate' => __( 'Eigene E-Mail mit der Rechnung', 'invoapi-e-rechnung' ),
					'attach'   => __( 'An WooCommerce-Mails anhängen (Auswahl unten)', 'invoapi-e-rechnung' ),
					'none'     => __( 'Nicht versenden (nur in der Bestellung speichern)', 'invoapi-e-rechnung' ),
				),
			),
			array(
				'title'   => __( 'Anhängen an', 'invoapi-e-rechnung' ),
				'id'      => $p . 'attach_emails',
				'type'    => 'multiselect',
				'default' => $d['attach_emails'],
				'options' => $emails,
				'desc'    => __( 'Gilt bei „An WooCommerce-Mails anhängen“. Die Rechnung muss beim Versand der Mail schon erzeugt sein.', 'invoapi-e-rechnung' ),
			) + $multi,
			array(
				'title'   => __( 'Versandweg', 'invoapi-e-rechnung' ),
				'id'      => $p . 'mail_transport',
				'type'    => 'select',
				'default' => $d['mail_transport'],
				'options' => array(
					'wordpress' => __( 'WordPress (nutzt Ihr SMTP-Plugin, z. B. WP Mail SMTP)', 'invoapi-e-rechnung' ),
					'smtp'      => __( 'Eigener SMTP-Server (unten eintragen)', 'invoapi-e-rechnung' ),
				),
				'desc'    => __( 'Gilt für die eigene Rechnungs-E-Mail.', 'invoapi-e-rechnung' ),
			),
			array( 'title' => __( 'SMTP-Server', 'invoapi-e-rechnung' ), 'id' => $p . 'smtp_host', 'type' => 'text', 'placeholder' => 'smtp.example.com' ),
			array( 'title' => __( 'SMTP-Port', 'invoapi-e-rechnung' ), 'id' => $p . 'smtp_port', 'type' => 'number', 'default' => $d['smtp_port'] ),
			array(
				'title'   => __( 'Verschlüsselung', 'invoapi-e-rechnung' ),
				'id'      => $p . 'smtp_secure',
				'type'    => 'select',
				'default' => $d['smtp_secure'],
				'options' => array( 'tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => __( 'Keine', 'invoapi-e-rechnung' ) ),
			),
			array( 'title' => __( 'SMTP-Benutzer', 'invoapi-e-rechnung' ), 'id' => $p . 'smtp_user', 'type' => 'text', 'custom_attributes' => array( 'autocomplete' => 'off' ) ),
			array( 'title' => __( 'SMTP-Passwort', 'invoapi-e-rechnung' ), 'id' => $p . 'smtp_pass', 'type' => 'password', 'custom_attributes' => array( 'autocomplete' => 'new-password' ) ),
			array( 'title' => __( 'Absender-Adresse', 'invoapi-e-rechnung' ), 'id' => $p . 'mail_from', 'type' => 'email', 'placeholder' => get_option( 'admin_email' ) ),
			array( 'title' => __( 'Absender-Name', 'invoapi-e-rechnung' ), 'id' => $p . 'mail_from_name', 'type' => 'text', 'placeholder' => get_bloginfo( 'name' ) ),
			array( 'title' => __( 'Kopie an (BCC)', 'invoapi-e-rechnung' ), 'id' => $p . 'mail_bcc', 'type' => 'email', 'desc_tip' => __( 'Zum Beispiel Ihre Buchhaltung.', 'invoapi-e-rechnung' ) ),
			array(
				'title'   => __( 'Betreff', 'invoapi-e-rechnung' ),
				'id'      => $p . 'mail_subject',
				'type'    => 'text',
				'default' => $d['mail_subject'],
				'css'     => 'min-width:420px',
			),
			array(
				'title'   => __( 'Text', 'invoapi-e-rechnung' ),
				'id'      => $p . 'mail_body',
				'type'    => 'textarea',
				'default' => $d['mail_body'],
				'css'     => 'min-width:420px;height:160px',
				'desc'    => __( 'Platzhalter: {invoice_number}, {order_number}, {customer_name}, {shop_name}', 'invoapi-e-rechnung' ),
			),
			array( 'type' => 'sectionend', 'id' => $p . 'section_mail' ),

			array(
				'title' => __( 'Kundenbereich', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'desc'  => __( 'Wo Ihre Kunden ihre Rechnung selbst herunterladen können. Angezeigt wird nur eine gültige Rechnung, und nur dem Kunden der Bestellung.', 'invoapi-e-rechnung' ),
				'id'    => $p . 'section_customer',
			),
			array(
				'title'   => __( 'Rechnung zum Download', 'invoapi-e-rechnung' ),
				'id'      => $p . 'customer_download',
				'type'    => 'multiselect',
				'default' => $d['customer_download'],
				'options' => array(
					'account_list'    => __( 'Mein Konto – Bestellliste', 'invoapi-e-rechnung' ),
					'account_details' => __( 'Mein Konto – Bestelldetails', 'invoapi-e-rechnung' ),
					'email_link'      => __( 'Link in den Bestell-Mails an den Kunden', 'invoapi-e-rechnung' ),
				),
			) + $multi,
			array( 'type' => 'sectionend', 'id' => $p . 'section_customer' ),

			array(
				'title' => __( 'Kasse', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'id'    => $p . 'section_checkout',
			),
			array(
				'title'   => __( 'Feld „USt-IdNr.“', 'invoapi-e-rechnung' ),
				'id'      => $p . 'vat_id_field',
				'type'    => 'checkbox',
				'default' => $d['vat_id_field'],
				'desc'    => __( 'Optionales Feld; Firmen aus dem EU-Ausland mit USt-IdNr. erhalten eine Reverse-Charge-Rechnung, wenn Ihr Shop für sie keine Steuer berechnet.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Feld „Leitweg-ID“', 'invoapi-e-rechnung' ),
				'id'      => $p . 'leitweg_field',
				'type'    => 'checkbox',
				'default' => $d['leitweg_field'],
				'desc'    => __( 'Optionales Feld für Behörden und öffentliche Auftraggeber (Pflicht bei XRechnung an die öffentliche Hand).', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Ohne Leitweg-ID', 'invoapi-e-rechnung' ),
				'id'      => $p . 'buyer_reference_fallback',
				'type'    => 'select',
				'default' => $d['buyer_reference_fallback'],
				'options' => array(
					'order'    => __( 'Bestellnummer als Käuferreferenz', 'invoapi-e-rechnung' ),
					'customer' => __( 'Kundennummer als Käuferreferenz', 'invoapi-e-rechnung' ),
				),
				'desc'    => __( 'Die XRechnung verlangt immer eine Käuferreferenz. Gäste ohne Kundenkonto erhalten die Bestellnummer.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'       => __( 'Kundennummer aus Feld', 'invoapi-e-rechnung' ),
				'id'          => $p . 'customer_number_meta',
				'type'        => 'text',
				'placeholder' => __( 'leer = Kunden-ID von WordPress', 'invoapi-e-rechnung' ),
				'desc'        => __( 'Meta-Schlüssel am Kundenkonto, falls Sie eigene Kundennummern führen (z. B. aus Ihrer Warenwirtschaft).', 'invoapi-e-rechnung' ),
			),
			array( 'type' => 'sectionend', 'id' => $p . 'section_checkout' ),
		);
	}

	// -- invoice numbers --------------------------------------------------------------

	/** Prefix/suffix with [Y] [y] [m] [d] filled from $date (Unix time). */
	public static function number_affix( string $text, int $date ): string {
		return strtr( $text, array( '[Y]' => gmdate( 'Y', $date ), '[y]' => gmdate( 'y', $date ), '[m]' => gmdate( 'm', $date ), '[d]' => gmdate( 'd', $date ) ) );
	}

	/** The complete invoice number for a sequence number or an order number. */
	public static function format_number( string $core, int $date, bool $pad = true ): string {
		$padding = max( 1, min( 12, (int) self::get( 'number_padding' ) ) );
		$core    = $pad && ctype_digit( $core ) ? str_pad( $core, $padding, '0', STR_PAD_LEFT ) : $core;
		return self::number_affix( (string) self::get( 'number_prefix' ), $date ) . $core . self::number_affix( (string) self::get( 'number_suffix' ), $date );
	}

	public static function number_preview_field( array $field ): void {
		$next = 'order' === self::get( 'number_mode' ) ? '1234' : (string) max( 1, (int) get_option( self::PREFIX . 'number_next', self::get( 'number_next' ) ) );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $field['title'] ); ?></th>
			<td class="forminp">
				<code id="invoapi-number-preview" style="font-size:14px;padding:4px 8px"><?php echo esc_html( self::format_number( $next, time(), 'order' !== self::get( 'number_mode' ) ) ); ?></code>
				<p class="description"><?php esc_html_e( 'So sieht die nächste Rechnungsnummer aus (bei „Bestellnummer verwenden“ am Beispiel 1234).', 'invoapi-e-rechnung' ); ?></p>
			</td>
		</tr>
		<?php
	}

	// -- the Design sub-tab ------------------------------------------------------------

	private static function design_fields(): array {
		$p = self::PREFIX;
		$d = self::defaults();
		return array(
			array(
				'title' => __( 'Rechnungsdesign', 'invoapi-e-rechnung' ),
				'type'  => 'title',
				'desc'  => __( 'So sieht die ZUGFeRD-PDF-Rechnung aus. Die Vorschau rechts zeigt jede Änderung sofort; gespeichert wird erst mit „Änderungen speichern“. Die Vorschau ist kostenlos und zählt nicht auf Ihr Kontingent.', 'invoapi-e-rechnung' ),
				'id'    => $p . 'section_design',
			),
			array(
				'title'   => __( 'Vorlage', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_template',
				'type'    => 'select',
				'default' => $d['design_template'],
				'options' => array(
					'schlicht'    => __( 'Schlicht – schwarz-weiß, ohne Farbflächen', 'invoapi-e-rechnung' ),
					'modern'      => __( 'Modern – farbiger Tabellenkopf', 'invoapi-e-rechnung' ),
					'band'        => __( 'Band – dunkle Leisten, Betrag im Farbbalken', 'invoapi-e-rechnung' ),
					'zweispaltig' => __( 'Zweispaltig – Rechnungs- und Lieferadresse nebeneinander', 'invoapi-e-rechnung' ),
				),
				'desc'    => __( 'Legt den Aufbau der Rechnung fest. Farben, Schrift und Logo lassen sich danach anpassen.', 'invoapi-e-rechnung' ),
			),
			array(
				'title' => __( 'Logo', 'invoapi-e-rechnung' ),
				'id'    => $p . 'seller_logo',
				'type'  => 'invoapi_logo',
				'desc'  => __( 'PNG oder JPEG.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Firmenname', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_show_name',
				'type'    => 'checkbox',
				'default' => 'no',
				'desc'    => __( 'Firmenname zusätzlich unter dem Logo anzeigen (sinnvoll, wenn Ihr Logo nur ein Symbol ist). Name und Adresse stehen immer unter „Rechnungssteller“.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Logo-Position', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_logo_position',
				'type'    => 'select',
				'default' => $d['design_logo_position'],
				'options' => array( 'left' => __( 'Links', 'invoapi-e-rechnung' ), 'right' => __( 'Rechts', 'invoapi-e-rechnung' ) ),
			),
			array(
				'title'   => __( 'Logo-Größe', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_logo_size',
				'type'    => 'select',
				'default' => $d['design_logo_size'],
				'options' => array( 'small' => __( 'Klein', 'invoapi-e-rechnung' ), 'medium' => __( 'Mittel', 'invoapi-e-rechnung' ), 'large' => __( 'Groß', 'invoapi-e-rechnung' ) ),
			),
			array(
				'title'       => __( 'Akzentfarbe', 'invoapi-e-rechnung' ),
				'id'          => $p . 'design_accent',
				'type'        => 'invoapi_color',
				'clear_label' => __( 'Keine Akzentfarbe', 'invoapi-e-rechnung' ),
				'desc'        => __( 'Für Überschrift, Linien und Zahlbetrag. Leer = schlichtes Dunkelgrau.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'       => __( 'Tabellenkopf Hintergrund', 'invoapi-e-rechnung' ),
				'id'          => $p . 'design_header_bg',
				'type'        => 'invoapi_color',
				'clear_label' => __( 'Kein Hintergrund', 'invoapi-e-rechnung' ),
				'desc'        => __( 'Farbiger Balken über den Positionen und der Steueraufstellung.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'       => __( 'Tabellenkopf Schrift', 'invoapi-e-rechnung' ),
				'id'          => $p . 'design_header_text',
				'type'        => 'invoapi_color',
				'clear_label' => __( 'Standard', 'invoapi-e-rechnung' ),
				'desc'        => __( 'Bei dunklem Hintergrund Weiß wählen.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Schrift', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_font',
				'type'    => 'select',
				'default' => $d['design_font'],
				'options' => array( 'sans' => __( 'Serifenlos (modern)', 'invoapi-e-rechnung' ), 'serif' => __( 'Mit Serifen (klassisch)', 'invoapi-e-rechnung' ) ),
			),
			array(
				'title'   => __( 'Schriftgröße', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_font_scale',
				'type'    => 'select',
				'default' => $d['design_font_scale'],
				'options' => array( 'small' => __( 'Klein', 'invoapi-e-rechnung' ), 'normal' => __( 'Normal', 'invoapi-e-rechnung' ), 'large' => __( 'Groß', 'invoapi-e-rechnung' ) ),
			),
			array(
				'title'   => __( 'Artikelnummer und GTIN', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_item_ids',
				'type'    => 'checkbox',
				'default' => $d['design_item_ids'],
				'desc'    => __( 'SKU und GTIN/EAN des Produkts unter dem Namen anzeigen.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Produktbilder', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_item_images',
				'type'    => 'checkbox',
				'default' => $d['design_item_images'],
				'desc'    => __( 'Kleines Produktbild neben jeder Position (nicht in der Vorschau, dort gibt es keine echten Produkte).', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Stempel „Bezahlt“', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_paid_stamp',
				'type'    => 'checkbox',
				'default' => $d['design_paid_stamp'],
				'desc'    => __( 'Bei vollständig bezahlten Bestellungen neben den Summen.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Stempelform', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_stamp_style',
				'type'    => 'select',
				'default' => $d['design_stamp_style'],
				'options' => array( 'box' => __( 'Gerade', 'invoapi-e-rechnung' ), 'rotated' => __( 'Schräg (wie ein Stempel)', 'invoapi-e-rechnung' ) ),
			),
			array(
				'title'   => __( 'Barcode', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_barcode',
				'type'    => 'checkbox',
				'default' => $d['design_barcode'],
				'desc'    => __( 'Rechnungsnummer als Barcode (nur in der Vorlage Zweispaltig).', 'invoapi-e-rechnung' ),
			),
			array(
				'title'   => __( 'Zahlungsinformationen', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_payment',
				'type'    => 'select',
				'default' => $d['design_payment'],
				'options' => array(
					'never'  => __( 'Nicht anzeigen', 'invoapi-e-rechnung' ),
					'unpaid' => __( 'Nur bei noch offenen Rechnungen', 'invoapi-e-rechnung' ),
					'always' => __( 'Immer anzeigen', 'invoapi-e-rechnung' ),
				),
				'desc'    => __( 'Der Kasten mit Zahlungsart, IBAN und Zahlungsbedingungen im PDF. In den maschinenlesbaren Daten der E-Rechnung bleiben die Angaben immer enthalten – das verlangt die XRechnung.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'             => __( 'Einleitungstext', 'invoapi-e-rechnung' ),
				'id'                => $p . 'design_intro',
				'type'              => 'textarea',
				'placeholder'       => __( 'z. B. Vielen Dank für Ihre Bestellung, {customer_name}!', 'invoapi-e-rechnung' ),
				'desc'              => __( 'Steht über den Positionen. Platzhalter: {customer_name}, {order_number}, {shop_name}.', 'invoapi-e-rechnung' ),
				'custom_attributes' => array( 'rows' => 2, 'maxlength' => 600 ),
			),
			array(
				'title'             => __( 'Schlusstext', 'invoapi-e-rechnung' ),
				'id'                => $p . 'design_closing',
				'type'              => 'textarea',
				'placeholder'       => __( 'z. B. Wir freuen uns auf Ihren nächsten Einkauf.', 'invoapi-e-rechnung' ),
				'desc'              => __( 'Steht nach den Zahlungsinformationen. Gleiche Platzhalter.', 'invoapi-e-rechnung' ),
				'custom_attributes' => array( 'rows' => 2, 'maxlength' => 600 ),
			),
			array(
				'title' => __( 'Unterschrift', 'invoapi-e-rechnung' ),
				'id'    => $p . 'design_signature',
				'type'  => 'invoapi_logo',
				'label' => __( 'Unterschrift wählen', 'invoapi-e-rechnung' ),
				'desc'  => __( 'Bild der Unterschrift (PNG mit transparentem Hintergrund am schönsten), erscheint nach dem Schlusstext.', 'invoapi-e-rechnung' ),
			),
			array( 'title' => __( 'Name unter der Unterschrift', 'invoapi-e-rechnung' ), 'id' => $p . 'design_signature_name', 'type' => 'text', 'placeholder' => __( 'z. B. Erika Muster, Inhaberin', 'invoapi-e-rechnung' ) ),
			array(
				'title'       => __( 'Zusatzabschnitt', 'invoapi-e-rechnung' ),
				'id'          => $p . 'design_extra_title',
				'type'        => 'text',
				'placeholder' => __( 'z. B. Rückgaberecht', 'invoapi-e-rechnung' ),
				'desc'        => __( 'Überschrift eines eigenen Abschnitts am Ende, etwa Rückgaberecht oder Garantie.', 'invoapi-e-rechnung' ),
			),
			array(
				'title'             => __( 'Text des Zusatzabschnitts', 'invoapi-e-rechnung' ),
				'id'                => $p . 'design_extra_text',
				'type'              => 'textarea',
				'custom_attributes' => array( 'rows' => 3, 'maxlength' => 1500 ),
			),
			array(
				'title'   => __( 'Fußzeile', 'invoapi-e-rechnung' ),
				'id'      => $p . 'design_footer_mode',
				'type'    => 'select',
				'default' => $d['design_footer_mode'],
				'options' => array(
					'auto'   => __( 'Automatisch aus Ihren Firmendaten', 'invoapi-e-rechnung' ),
					'custom' => __( 'Eigener Text (unten)', 'invoapi-e-rechnung' ),
					'none'   => __( 'Keine Fußzeile', 'invoapi-e-rechnung' ),
				),
			),
			array(
				'title'             => __( 'Eigene Fußzeile', 'invoapi-e-rechnung' ),
				'id'                => $p . 'design_footer',
				'type'              => 'textarea',
				'desc'              => __( 'Bis zu 4 Zeilen, steht klein auf jeder Seite.', 'invoapi-e-rechnung' ),
				'custom_attributes' => array( 'rows' => 3, 'maxlength' => 600 ),
			),
			array( 'type' => 'sectionend', 'id' => $p . 'section_design' ),
		);
	}

	/** A native colour picker: fires input events, so the preview follows while dragging. */
	public static function color_field( array $field ): void {
		$value = (string) get_option( $field['id'], '' );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $field['id'] ); ?>_picker"><?php echo esc_html( $field['title'] ); ?></label></th>
			<td class="forminp">
				<input type="hidden" name="<?php echo esc_attr( $field['id'] ); ?>" id="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $value ); ?>" />
				<input type="color" class="invoapi-color-picker" data-target="<?php echo esc_attr( $field['id'] ); ?>" id="<?php echo esc_attr( $field['id'] ); ?>_picker" value="<?php echo esc_attr( $value ?: '#16181d' ); ?>" style="width:56px;height:32px;padding:0;vertical-align:middle<?php echo $value ? '' : ';opacity:.45'; ?>" />
				<button type="button" class="button-link invoapi-color-clear" data-target="<?php echo esc_attr( $field['id'] ); ?>" style="margin-left:8px"><?php echo esc_html( $field['clear_label'] ?? __( 'Zurücksetzen', 'invoapi-e-rechnung' ) ); ?></button>
				<p class="description"><?php echo esc_html( $field['desc'] ?? '' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/** An image from the media library (logo, signature): stores the attachment ID. */
	public static function logo_field( array $field ): void {
		$key   = $field['id'];
		$id    = absint( get_option( $key ) );
		$image = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $key ); ?>_choose"><?php echo esc_html( $field['title'] ); ?></label></th>
			<td class="forminp invoapi-media-field" data-key="<?php echo esc_attr( $key ); ?>" data-title="<?php echo esc_attr( $field['title'] ); ?>">
				<input type="hidden" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) ( $id ?: '' ) ); ?>" />
				<div id="<?php echo esc_attr( $key ); ?>_preview" style="margin-bottom:8px;<?php echo $image ? '' : 'display:none;'; ?>">
					<img src="<?php echo esc_url( (string) $image ); ?>" alt="" style="max-width:220px;max-height:80px;border:1px solid #dcdcde;padding:6px;background:#fff" />
				</div>
				<button type="button" class="button" id="<?php echo esc_attr( $key ); ?>_choose"><?php echo esc_html( $field['label'] ?? __( 'Logo wählen', 'invoapi-e-rechnung' ) ); ?></button>
				<button type="button" class="button-link" id="<?php echo esc_attr( $key ); ?>_remove" style="margin-left:8px;<?php echo $id ? '' : 'display:none;'; ?>"><?php esc_html_e( 'Entfernen', 'invoapi-e-rechnung' ); ?></button>
				<p class="description"><?php echo esc_html( $field['desc'] ?? '' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * An image attachment as base64 PNG/JPEG for the API, scaled down if needed.
	 * Null when none is set or the file cannot be used. Defaults to the logo.
	 */
	public static function logo_base64( ?int $id = null, int $max_side = 1200 ): ?string {
		$id   = null === $id ? absint( get_option( self::PREFIX . 'seller_logo' ) ) : $id;
		$path = $id ? get_attached_file( $id ) : '';
		if ( ! $path || ! is_readable( $path ) ) {
			return null;
		}
		$type = wp_check_filetype( $path );
		if ( ! in_array( $type['type'], array( 'image/png', 'image/jpeg' ), true ) ) {
			return null;
		}
		$size = wp_getimagesize( $path );
		if ( filesize( $path ) <= 400 * 1024 && $size && max( $size[0], $size[1] ) <= $max_side ) {
			return base64_encode( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		// Too big for the API's 512 KB: a smaller copy is plenty on paper.
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return null;
		}
		$editor->resize( $max_side, $max_side, false );
		$tmp   = wp_tempnam( 'invoapi-image' ) . ( 'image/png' === $type['type'] ? '.png' : '.jpg' );
		$saved = $editor->save( $tmp, $type['type'] );
		if ( is_wp_error( $saved ) ) {
			return null;
		}
		$data = (string) file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $saved['path'] );
		wp_delete_file( $tmp );
		return strlen( $data ) <= 500 * 1024 ? base64_encode( $data ) : null;
	}

	/**
	 * The design as the API expects it. $values overrides the saved options (the
	 * unsaved form in the preview); $order fills the text placeholders and the
	 * product images.
	 */
	public static function design( array $values = array(), ?WC_Order $order = null ): array {
		$get    = static fn( string $key ) => array_key_exists( $key, $values ) ? $values[ $key ] : self::get( $key );
		$choice = static fn( string $key, array $allowed, string $default ) => in_array( $get( $key ), $allowed, true ) ? (string) $get( $key ) : $default;
		$design = array(
			'language'      => self::invoice_language(),
			'decor'         => self::TEMPLATES[ self::template( (string) $get( 'design_template' ) ) ]['design_decor'],
			'layout'        => self::TEMPLATES[ self::template( (string) $get( 'design_template' ) ) ]['design_layout'],
			'stamp_style'   => $choice( 'design_stamp_style', array( 'box', 'rotated' ), 'box' ),
			'font'          => $choice( 'design_font', array( 'sans', 'serif' ), 'sans' ),
			'font_scale'    => $choice( 'design_font_scale', array( 'small', 'normal', 'large' ), 'normal' ),
			'logo_position' => $choice( 'design_logo_position', array( 'left', 'right' ), 'left' ),
			'logo_size'     => $choice( 'design_logo_size', array( 'small', 'medium', 'large' ), 'medium' ),
		);
		foreach ( array( 'show_seller_name' => 'design_show_name', 'show_item_ids' => 'design_item_ids', 'paid_stamp' => 'design_paid_stamp', 'show_barcode' => 'design_barcode' ) as $api_key => $option ) {
			if ( 'yes' === $get( $option ) ) {
				$design[ $api_key ] = true;
			}
		}
		if ( 'yes' === self::TEMPLATES[ self::template( (string) $get( 'design_template' ) ) ]['design_total_box'] ) {
			$design['total_box'] = true;
		}
		foreach ( array( 'accent_color' => 'design_accent', 'table_header_background' => 'design_header_bg', 'table_header_text_color' => 'design_header_text' ) as $api_key => $option ) {
			if ( preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $get( $option ) ) ) {
				$design[ $api_key ] = (string) $get( $option );
			}
		}
		$payment = $choice( 'design_payment', array( 'never', 'unpaid', 'always' ), 'never' );
		if ( 'never' === $payment || ( 'unpaid' === $payment && $order && $order->is_paid() ) ) {
			$design['show_payment'] = false;
		}
		$replace = array(
			'{customer_name}' => $order ? ( trim( $order->get_formatted_billing_full_name() ) ?: $order->get_billing_company() ) : self::t( 'Erika Musterkundin', 'Jane Sample' ),
			'{order_number}'  => $order ? (string) $order->get_order_number() : '1234',
			'{shop_name}'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		$texts = array( 'intro_text' => array( 'design_intro', 600 ), 'closing_text' => array( 'design_closing', 600 ), 'signature_name' => array( 'design_signature_name', 120 ), 'extra_title' => array( 'design_extra_title', 80 ), 'extra_text' => array( 'design_extra_text', 1500 ) );
		foreach ( $texts as $api_key => list( $option, $max ) ) {
			$text = trim( strtr( (string) $get( $option ), $replace ) );
			if ( '' !== $text ) {
				$design[ $api_key ] = mb_substr( $text, 0, $max );
			}
		}
		$mode   = (string) $get( 'design_footer_mode' );
		$footer = 'custom' === $mode ? trim( (string) $get( 'design_footer' ) ) : ( 'auto' === $mode ? self::auto_footer() : '' );
		if ( '' !== $footer ) {
			$design['footer_text'] = mb_substr( $footer, 0, 600 );
		}
		$signature = self::logo_base64( absint( $get( 'design_signature' ) ), 800 );
		if ( $signature ) {
			$design['signature'] = $signature;
		}
		if ( $order && 'yes' === $get( 'design_item_images' ) ) {
			$images = self::item_images( $order );
			if ( $images ) {
				$design['item_images'] = $images;
			}
		}
		return $design;
	}

	/**
	 * Product thumbnails keyed by the position numbers the invoice builder gives
	 * its lines (products and fees first, counted from 1).
	 */
	private static function item_images( WC_Order $order ): array {
		$images   = array();
		$position = 0;
		foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item ) {
			if ( 'yes' === self::get( 'hide_free_lines' ) && 0.0 === (float) $item->get_total() ) {
				continue;
			}
			++$position;
			if ( count( $images ) >= 60 || ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product  = $item->get_product();
			$image_id = $product ? (int) $product->get_image_id() : 0;
			if ( ! $image_id && $product && $product->get_parent_id() ) {
				$parent   = wc_get_product( $product->get_parent_id() );
				$image_id = $parent ? (int) $parent->get_image_id() : 0;
			}
			$data = $image_id ? ( self::logo_base64( $image_id, 300 ) ?? self::remote_thumbnail( $image_id ) ) : null;
			if ( $data ) {
				$images[ (string) $position ] = $data;
			}
		}
		return $images;
	}

	/**
	 * Product images that live elsewhere (dropshipping plugins often store only a
	 * URL): fetched once, scaled to 300 px and cached for a week.
	 */
	private static function remote_thumbnail( int $image_id ): ?string {
		$cache  = 'invoapi_wc_thumb_' . $image_id;
		$cached = get_transient( $cache );
		if ( is_string( $cached ) ) {
			return '' !== $cached ? $cached : null;
		}
		$url  = (string) wp_get_attachment_image_url( $image_id, 'thumbnail' );
		$data = null;
		if ( preg_match( '#^https?://#i', $url ) ) {
			if ( ! function_exists( 'download_url' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$tmp = download_url( $url, 10 );
			if ( ! is_wp_error( $tmp ) ) {
				$editor = wp_get_image_editor( $tmp );
				if ( ! is_wp_error( $editor ) ) {
					$editor->resize( 300, 300, false );
					$saved = $editor->save( $tmp . '.jpg', 'image/jpeg' );
					if ( ! is_wp_error( $saved ) ) {
						$bytes = (string) file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
						$data  = '' !== $bytes && strlen( $bytes ) <= 200 * 1024 ? base64_encode( $bytes ) : null;
						wp_delete_file( $saved['path'] );
					}
				}
				wp_delete_file( $tmp );
			}
		}
		set_transient( $cache, (string) $data, WEEK_IN_SECONDS );
		return $data;
	}

	/** Company, contact, tax and bank details in up to three lines. */
	public static function auto_footer(): string {
		$join  = static fn( array $parts ) => implode( ' · ', array_filter( array_map( 'trim', $parts ) ) );
		$name  = (string) self::get( 'seller_name' ) ?: get_bloginfo( 'name' );
		$lines = array(
			$join( array( $name, (string) get_option( 'woocommerce_store_address' ), trim( get_option( 'woocommerce_store_postcode' ) . ' ' . get_option( 'woocommerce_store_city' ) ), (string) self::get( 'seller_email' ), (string) self::get( 'seller_phone' ) ) ),
			$join( array( self::get( 'seller_contact' ) ? sprintf( self::t( 'Inhaber/GF: %s', 'Managing director: %s' ), self::get( 'seller_contact' ) ) : '', (string) self::get( 'seller_register' ), self::get( 'seller_vat_id' ) ? self::t( 'USt-IdNr. ', 'VAT ID ' ) . self::get( 'seller_vat_id' ) : ( self::get( 'seller_tax_number' ) ? self::t( 'St.-Nr. ', 'Tax no. ' ) . self::get( 'seller_tax_number' ) : '' ) ) ),
			$join( array( self::get( 'seller_iban' ) ? 'IBAN ' . self::get( 'seller_iban' ) : '', self::get( 'seller_bic' ) ? 'BIC ' . self::get( 'seller_bic' ) : '' ) ),
		);
		return implode( "\n", array_filter( $lines ) );
	}

	private static function output_design(): void {
		$is_pdf = 'zugferd_pdf' === self::get( 'format' );
		?>
		<div class="invoapi-design">
			<div><?php woocommerce_admin_fields( self::design_fields() ); ?></div>
			<aside class="invoapi-preview" aria-label="<?php esc_attr_e( 'Vorschau', 'invoapi-e-rechnung' ); ?>">
				<h2 style="margin-top:0"><?php esc_html_e( 'Vorschau', 'invoapi-e-rechnung' ); ?></h2>
				<?php if ( ! $is_pdf ) : ?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'Das Design gilt für das Format ZUGFeRD-PDF. Eingestellt ist XRechnung (reines XML ohne Layout); ändern unter Einstellungen → Format.', 'invoapi-e-rechnung' ); ?></p></div>
				<?php endif; ?>
				<div class="invoapi-preview-frame">
					<iframe id="invoapi-preview-pdf" title="<?php esc_attr_e( 'Rechnungsvorschau', 'invoapi-e-rechnung' ); ?>"></iframe>
					<span class="invoapi-preview-status" id="invoapi-preview-status"><?php esc_html_e( 'Lädt …', 'invoapi-e-rechnung' ); ?></span>
				</div>
				<p class="description"><?php esc_html_e( 'Musterrechnung mit Ihren Firmendaten und Ihrem Design, mit Wasserzeichen „VORSCHAU“.', 'invoapi-e-rechnung' ); ?></p>
			</aside>
		</div>
		<?php
	}

	/** Renders the preview through invoapi's free, watermarked /design-preview. */
	public static function ajax_preview(): void {
		check_ajax_referer( 'invoapi_wc_preview' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'invoapi-e-rechnung' ) ), 403 );
		}
		if ( '' === (string) self::get( 'api_key' ) ) {
			wp_send_json_error( array( 'message' => __( 'Bitte zuerst unter Einstellungen den API-Schlüssel eintragen.', 'invoapi-e-rechnung' ) ) );
		}
		$raw    = isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per key below
		$values = array();
		foreach ( array( 'design_template', 'design_payment', 'design_stamp_style', 'design_logo_position', 'design_logo_size', 'design_font', 'design_font_scale', 'design_footer_mode' ) as $key ) {
			$values[ $key ] = sanitize_key( (string) ( $raw[ $key ] ?? '' ) );
		}
		foreach ( array( 'design_show_name', 'design_item_ids', 'design_paid_stamp', 'design_barcode' ) as $key ) {
			$values[ $key ] = 'yes' === ( $raw[ $key ] ?? '' ) ? 'yes' : 'no';
		}
		foreach ( array( 'design_accent', 'design_header_bg', 'design_header_text' ) as $key ) {
			$values[ $key ] = sanitize_hex_color( (string) ( $raw[ $key ] ?? '' ) ) ?: '';
		}
		foreach ( array( 'design_intro', 'design_closing', 'design_footer', 'design_extra_text' ) as $key ) {
			$values[ $key ] = sanitize_textarea_field( (string) ( $raw[ $key ] ?? '' ) );
		}
		foreach ( array( 'design_signature_name', 'design_extra_title' ) as $key ) {
			$values[ $key ] = sanitize_text_field( (string) ( $raw[ $key ] ?? '' ) );
		}
		$values['design_signature'] = absint( $raw['design_signature'] ?? 0 );
		$logo   = self::logo_base64( absint( $raw['seller_logo'] ?? 0 ) );
		$result = Invoapi_WC_API::from_settings()->preview( self::design( $values ), $logo, Invoapi_WC_Invoice_Builder::seller() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'pdf' => base64_encode( $result ) ) );
	}
}
