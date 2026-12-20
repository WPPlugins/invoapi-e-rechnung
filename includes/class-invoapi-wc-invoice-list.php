<?php
/**
 * The "Rechnungen" sub-tab: every e-invoice of the shop, with create, view,
 * download, regenerate, send and (for invoices never sent) delete.
 *
 * Invoices live on their orders (order meta), so the list is an order query;
 * that keeps it working with and without HPOS.
 *
 * WooCommerce wraps every settings tab in its own <form>, and forms cannot be
 * nested, so this view has none: filters are links, search and create build
 * their URL in a few lines of script.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Invoice_List {

	private const PER_PAGE = 20;

	public static function output(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters of a list view
		$filter = isset( $_GET['invoapi_status'] ) ? sanitize_key( wp_unslash( $_GET['invoapi_status'] ) ) : '';
		$search = isset( $_GET['invoapi_s'] ) ? sanitize_text_field( wp_unslash( $_GET['invoapi_s'] ) ) : '';
		$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		// phpcs:enable

		$result = wc_get_orders( self::query( $filter, $search, $paged, self::PER_PAGE ) );
		$orders = $result->orders ?? array();
		$total  = (int) ( $result->total ?? 0 );
		$pages  = (int) ( $result->max_num_pages ?? 1 );
		$base   = Invoapi_WC_Settings::section_url( '' );

		?>
		<div class="invoapi-list">
			<div class="invoapi-toolbar">
				<ul class="subsubsub invoapi-filters">
					<?php
					$links = array();
					foreach ( self::filters() as $key => $label ) {
						$count   = self::count( $key );
						$url     = '' === $key ? $base : add_query_arg( 'invoapi_status', $key, $base );
						$links[] = sprintf(
							'<li><a href="%s" class="%s">%s <span class="count">(%d)</span></a></li>',
							esc_url( $url ),
							$filter === $key && '' === $search ? 'current' : '',
							esc_html( $label ),
							$count
						);
					}
					echo implode( ' | ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
					?>
				</ul>
				<p class="search-box">
					<label class="screen-reader-text" for="invoapi-search"><?php esc_html_e( 'Rechnungen durchsuchen', 'invoapi-e-rechnung' ); ?></label>
					<input type="search" id="invoapi-search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Rechnungs- oder Bestellnummer', 'invoapi-e-rechnung' ); ?>" />
					<button type="button" class="button" id="invoapi-search-go"><?php esc_html_e( 'Suchen', 'invoapi-e-rechnung' ); ?></button>
				</p>
			</div>

			<table class="wp-list-table widefat fixed striped table-view-list invoapi-table">
				<thead>
					<tr>
						<th class="column-primary"><?php esc_html_e( 'Rechnung', 'invoapi-e-rechnung' ); ?></th>
						<th class="col-order"><?php esc_html_e( 'Bestellung', 'invoapi-e-rechnung' ); ?></th>
						<th><?php esc_html_e( 'Kunde', 'invoapi-e-rechnung' ); ?></th>
						<th class="col-date"><?php esc_html_e( 'Erstellt', 'invoapi-e-rechnung' ); ?></th>
						<th class="col-amount"><?php esc_html_e( 'Betrag', 'invoapi-e-rechnung' ); ?></th>
						<th class="col-status"><?php esc_html_e( 'Status', 'invoapi-e-rechnung' ); ?></th>
						<th class="col-date"><?php esc_html_e( 'Versendet', 'invoapi-e-rechnung' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $orders ) : ?>
					<tr class="no-items"><td colspan="7" class="colspanchange">
						<?php echo esc_html( $search || $filter ? __( 'Keine Rechnungen für diesen Filter.', 'invoapi-e-rechnung' ) : __( 'Noch keine E-Rechnungen. Sie entstehen automatisch beim eingestellten Bestellstatus oder unter „Erstellen“.', 'invoapi-e-rechnung' ) ); ?>
					</td></tr>
				<?php endif; ?>
				<?php foreach ( $orders as $order ) : ?>
					<?php self::row( $order ); ?>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav bottom"><div class="tablenav-pages">
					<span class="displaying-num"><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d Rechnung', '%d Rechnungen', $total, 'invoapi-e-rechnung' ), $total ) ); ?></span>
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>

		</div>
		<?php
	}

	/** The "Erstellen" sub-tab: one invoice by order number, or many for older orders. */
	public static function output_create(): void {
		?>
		<div class="invoapi-list">
			<div class="invoapi-create">
				<h3><?php esc_html_e( 'Rechnung manuell erstellen', 'invoapi-e-rechnung' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Für eine Bestellung, die noch keine Rechnung hat. Hat sie schon eine, wird diese mit derselben Nummer neu erzeugt.', 'invoapi-e-rechnung' ); ?></p>
				<p>
					<label class="screen-reader-text" for="invoapi-create-order"><?php esc_html_e( 'Bestellnummer', 'invoapi-e-rechnung' ); ?></label>
					<input type="number" min="1" id="invoapi-create-order" placeholder="<?php esc_attr_e( 'Bestellnummer', 'invoapi-e-rechnung' ); ?>" />
					<button type="button" class="button button-primary" id="invoapi-create-go"><?php esc_html_e( 'Rechnung erstellen', 'invoapi-e-rechnung' ); ?></button>
				</p>
			</div>

			<div class="invoapi-create">
				<h3><?php esc_html_e( 'Rechnungen für ältere Bestellungen', 'invoapi-e-rechnung' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Erzeugt Rechnungen für Bestellungen, die noch keine haben – im Hintergrund, bis zu 500 auf einmal. Jede zählt auf Ihr invoapi-Kontingent.', 'invoapi-e-rechnung' ); ?></p>
				<p>
					<label for="invoapi-backfill-status"><?php esc_html_e( 'Status', 'invoapi-e-rechnung' ); ?></label>
					<select id="invoapi-backfill-status">
						<option value="paid"><?php esc_html_e( 'In Bearbeitung und Abgeschlossen', 'invoapi-e-rechnung' ); ?></option>
						<option value="completed"><?php esc_html_e( 'Nur Abgeschlossen', 'invoapi-e-rechnung' ); ?></option>
					</select>
					<label for="invoapi-backfill-from" style="margin-left:8px"><?php esc_html_e( 'bestellt ab', 'invoapi-e-rechnung' ); ?></label>
					<input type="date" id="invoapi-backfill-from" value="<?php echo esc_attr( gmdate( 'Y-01-01' ) ); ?>" />
				</p>
				<p>
					<label><input type="checkbox" id="invoapi-backfill-send" /> <?php esc_html_e( 'Rechnungen auch an die Kunden senden', 'invoapi-e-rechnung' ); ?></label>
				</p>
				<p><button type="button" class="button" id="invoapi-backfill-go"><?php esc_html_e( 'Rechnungen erzeugen', 'invoapi-e-rechnung' ); ?></button></p>
			</div>
		</div>
		<?php
	}

	private static function filters(): array {
		return array(
			''        => __( 'Alle', 'invoapi-e-rechnung' ),
			'valid'   => __( 'Gültig', 'invoapi-e-rechnung' ),
			'invalid' => __( 'Ungültig', 'invoapi-e-rechnung' ),
			'error'   => __( 'Fehler', 'invoapi-e-rechnung' ),
			'unsent'  => __( 'Nicht versendet', 'invoapi-e-rechnung' ),
		);
	}

	private static function count( string $filter ): int {
		$result = wc_get_orders( array_merge( self::query( $filter, '', 1, 1 ), array( 'return' => 'ids' ) ) );
		return (int) ( $result->total ?? 0 );
	}

	private static function query( string $filter, string $search, int $paged, int $per_page ): array {
		$meta = array( array( 'key' => Invoapi_WC_Invoices::META_NUMBER, 'compare' => 'EXISTS' ) );
		if ( in_array( $filter, array( 'valid', 'invalid', 'error' ), true ) ) {
			$meta[] = array( 'key' => Invoapi_WC_Invoices::META_STATUS, 'value' => $filter );
		} elseif ( 'unsent' === $filter ) {
			$meta[] = array( 'key' => Invoapi_WC_Invoices::META_SENT, 'compare' => 'NOT EXISTS' );
		}
		$args = array(
			'limit'      => $per_page,
			'paged'      => $paged,
			'paginate'   => true,
			'orderby'    => 'date',
			'order'      => 'DESC',
			'status'     => array_keys( wc_get_order_statuses() ),
			'meta_query' => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);
		if ( '' !== $search ) {
			if ( ctype_digit( $search ) && wc_get_order( (int) $search ) ) {
				$args['include'] = array( (int) $search );
			} else {
				$args['meta_query'][] = array( 'key' => Invoapi_WC_Invoices::META_NUMBER, 'value' => $search, 'compare' => 'LIKE' );
			}
		}
		return $args;
	}

	private static function row( WC_Order $order ): void {
		$number  = (string) $order->get_meta( Invoapi_WC_Invoices::META_NUMBER );
		$status  = (string) $order->get_meta( Invoapi_WC_Invoices::META_STATUS );
		$sent    = (string) $order->get_meta( Invoapi_WC_Invoices::META_SENT );
		$created = (string) $order->get_meta( Invoapi_WC_Invoices::META_CREATED );
		$file    = (string) $order->get_meta( Invoapi_WC_Invoices::META_FILE );
		$mime    = (string) $order->get_meta( Invoapi_WC_Invoices::META_MIME );
		$errors  = (array) $order->get_meta( Invoapi_WC_Invoices::META_ERRORS );
		$labels  = array(
			'valid'   => __( 'Gültig', 'invoapi-e-rechnung' ),
			'invalid' => __( 'Ungültig', 'invoapi-e-rechnung' ),
			'error'   => __( 'Fehler', 'invoapi-e-rechnung' ),
		);
		$customer = trim( $order->get_billing_company() ) ?: trim( $order->get_formatted_billing_full_name() );

		$actions = array();
		if ( $file ) {
			$actions['view']     = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( Invoapi_WC_Order_Admin::url( $order, 'view' ) ), esc_html__( 'Ansehen', 'invoapi-e-rechnung' ) );
			$actions['download'] = sprintf( '<a href="%s">%s</a>', esc_url( Invoapi_WC_Order_Admin::url( $order, 'download' ) ), esc_html__( 'Herunterladen', 'invoapi-e-rechnung' ) );
		}
		$actions['generate'] = sprintf( '<a href="%s">%s</a>', esc_url( Invoapi_WC_Order_Admin::url( $order, 'generate' ) ), esc_html__( 'Neu erzeugen', 'invoapi-e-rechnung' ) );
		if ( 'valid' === $status ) {
			$actions['send'] = sprintf( '<a href="%s">%s</a>', esc_url( Invoapi_WC_Order_Admin::url( $order, 'send' ) ), esc_html( $sent ? __( 'Erneut senden', 'invoapi-e-rechnung' ) : __( 'Senden', 'invoapi-e-rechnung' ) ) );
		}
		if ( ! $sent ) {
			$actions['trash'] = sprintf(
				'<a href="%s" class="submitdelete" onclick="return confirm(%s)">%s</a>',
				esc_url( Invoapi_WC_Order_Admin::url( $order, 'delete' ) ),
				esc_attr( wp_json_encode( sprintf( /* translators: %s: invoice number */ __( 'Rechnung %s löschen? Sie wurde noch nicht versendet.', 'invoapi-e-rechnung' ), $number ) ) ),
				esc_html__( 'Löschen', 'invoapi-e-rechnung' )
			);
		}
		$parts = array();
		foreach ( $actions as $class => $link ) {
			$parts[] = '<span class="' . esc_attr( $class ) . '">' . $link . '</span>';
		}
		?>
		<tr>
			<td class="column-primary">
				<strong><?php echo esc_html( $number ); ?></strong>
				<span class="invoapi-format"><?php echo esc_html( 'application/pdf' === $mime ? 'ZUGFeRD-PDF' : ( $file ? 'XRechnung' : '' ) ); ?></span>
				<div class="row-actions visible"><?php echo implode( ' | ', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts ?></div>
			</td>
			<td class="col-order"><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( (string) $order->get_order_number() ); ?></a></td>
			<td><?php echo esc_html( $customer ?: '–' ); ?><br><span class="description"><?php echo esc_html( $order->get_billing_email() ); ?></span></td>
			<td class="col-date"><?php echo esc_html( $created ? mysql2date( 'd.m.Y, H:i', $created ) : '–' ); ?></td>
			<td class="col-amount"><?php echo wp_kses_post( wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></td>
			<td class="col-status">
				<?php if ( isset( $labels[ $status ] ) ) : ?>
					<mark class="invoapi-pill invoapi-pill-<?php echo esc_attr( $status ); ?>"><span><?php echo esc_html( $labels[ $status ] ); ?></span></mark>
					<?php if ( 'valid' !== $status && $errors ) : ?>
						<div class="description" title="<?php echo esc_attr( implode( "\n", array_map( 'strval', $errors ) ) ); ?>"><?php echo esc_html( mb_strimwidth( (string) reset( $errors ), 0, 70, '…' ) ); ?></div>
					<?php endif; ?>
				<?php else : ?>
					–
				<?php endif; ?>
			</td>
			<td class="col-date"><?php echo $sent ? esc_html( mysql2date( 'd.m.Y, H:i', $sent ) ) : '<span class="description">' . esc_html__( 'noch nicht', 'invoapi-e-rechnung' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts ?></td>
		</tr>
		<?php
	}
}
