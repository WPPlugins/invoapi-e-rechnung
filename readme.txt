=== invoapi E-Rechnung ===
Contributors: invoapi
Tags: e-invoice, xrechnung, zugferd, invoice, woocommerce
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.7.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Validated German e-invoices (XRechnung, ZUGFeRD) for every WooCommerce order, created automatically and sent by email.

== Description ==

Since 2025, businesses in Germany must be able to send and receive structured e-invoices (E-Rechnung) in B2B trade. This plugin creates a structured e-invoice for every WooCommerce order through the [invoapi.de](https://invoapi.de) API:

* **XRechnung** (UBL or CII) or **ZUGFeRD PDF** (a readable PDF with the invoice data embedded as XML)
* Four invoice designs (Simple, Modern, Band, Two-column) with a live preview: logo, colours, font, product images, "paid" stamp, signature, texts and footer
* Invoice list with filters, search and all actions; an e-invoice column and bulk actions (create, download as ZIP) in the order list
* Customers download their invoice in "My account" or via a link in the order email
* Invoice numbers with prefix, suffix, date and minimum length; invoices for older orders can be created afterwards
* Paid orders show the invoice total as "paid in full" without a payment deadline; only open amounts get a due date
* Every invoice is checked with the official KoSIT validator before it is sent; invalid invoices are never sent
* Created automatically at an order status of your choice, or with one click in the order
* Sent by its own email through WordPress (so your SMTP plugin such as WP Mail SMTP applies) or a custom SMTP server, or attached to WooCommerce emails
* Your own sequential invoice numbers or the order number
* Correct VAT: standard and reduced rates, EU reverse charge for businesses with a VAT ID, exports, German small business rule (§ 19 UStG)
* Optional checkout fields for the VAT ID and the Leitweg-ID (German public sector buyers), in the classic and the block checkout
* Invoices in German or English, following the site language
* Compatible with HPOS (High-Performance Order Storage)
* Invoices are kept after uninstalling, because German law requires invoices to be retained

The plugin is free. Creating e-invoices requires an invoapi account: 100 invoices are free, after that the plans on [invoapi.de/preise](https://invoapi.de/preise) apply. The plugin's admin screens are in German, as its audience is German businesses.

= External service =

This plugin relies on the invoapi.de API, a third-party service operated by invoapi (Germany), to create and validate the e-invoices. It sends the invoice data of an order (seller and buyer details, line items, amounts, VAT, payment details) and, if configured, your logo and design settings to `https://api.invoapi.de`. Data is only sent when an invoice is created or regenerated, when you check the connection in the settings, and when the design preview is shown in the admin. invoapi does not store invoice contents.

* Service: [invoapi.de](https://invoapi.de)
* Terms of service: [invoapi.de/agb](https://invoapi.de/agb)
* Privacy policy: [invoapi.de/datenschutz](https://invoapi.de/datenschutz)
* Data processing agreement: [invoapi.de/avv](https://invoapi.de/avv)

== Installation ==

1. Install and activate the plugin (WooCommerce must be active).
2. Go to WooCommerce → Settings → E-Rechnung, enter the API key from your invoapi dashboard and save. The connection is checked when you save.
3. Set your company details, format, trigger and delivery.

== Frequently Asked Questions ==

= Which format should I choose? =

ZUGFeRD PDF if your customers also want to read the invoice: it is a normal PDF with the data embedded. German public sector buyers require XRechnung.

= What happens if an invoice is not valid? =

It is stored but not sent. The order shows the errors with the rule concerned. After correcting the data, create it again with "Neu erzeugen"; the invoice number stays the same.

= Where are the invoices stored, and are they protected? =

In `wp-content/uploads/invoapi-rechnungen/`, with random file names. On Apache an `.htaccess` file blocks the folder. nginx does not read `.htaccess`; add `location ^~ /wp-content/uploads/invoapi-rechnungen/ { deny all; }` to your server block.

= Can I put my logo on the invoice? =

Yes, under E-Rechnung → Design (PNG or JPEG), together with colours, font and texts. The preview next to it shows the result immediately and is free of charge. The design applies to the ZUGFeRD PDF; XRechnung is pure XML without a layout.

= Can I delete an invoice? =

Only as long as it has not been sent. Sent invoices must be retained; correct them with a credit note.

= Can developers change the invoice data? =

Yes: the filter `invoapi_wc_invoice_data` receives the finished invoice and the order.

== Changelog ==

= 0.7.1 =
* Admin scripts and styles are now loaded with wp_enqueue_script / wp_enqueue_style, only on the plugin's own settings tab.
* The "WooCommerce required" notice is shown on the Plugins screen only.

= 0.7.0 =
* Prepared for the WordPress.org plugin directory: updates now come through WordPress.org.
* Tested with WordPress 7.1 and WooCommerce 11.2.

= 0.6.0 =
* Four clear designs: Simple, Modern, Band and Two-column. Earlier designs are mapped to the closest new one.
* Paid orders show the invoice total and "paid in full" instead of "amount due 0.00".
* More compact layout with slightly larger text; the VAT breakdown is no longer split across pages.

= 0.5.0 =
* English invoices when WordPress does not run in German (or set explicitly), including the invoice email and the customer account.
* Additional design options and the amount due as a coloured bar.

= 0.4.0 =
* New layouts, delivery address on the invoice, barcode of the invoice number, rotated "paid" stamp.
* No IBAN needed for card, PayPal and similar payments; buyer reference falls back to the order or customer number.

= 0.3.0 =
* E-invoice column and bulk actions in the order list; customer download in "My account" and in order emails.
* More automation, numbering and content options; invoices for older orders.

= 0.2.0 =
* Invoice list with filters and search; design settings with live preview.

= 0.1.0 =
* First version.
