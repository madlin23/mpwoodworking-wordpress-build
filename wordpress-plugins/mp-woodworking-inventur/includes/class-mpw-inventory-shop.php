<?php
/**
 * Shop-Abgleich und Excel-Export der Inventur.
 *
 * - Listet alle WooCommerce-Produkte (alle Status) mit Lager und Preis.
 * - Jedes Produkt kann mit Inventur-Nummern verknüpft werden.
 * - Excel-Export: Übersicht, Inventur mit Status und Shop-Produkt, Shop-Produkte.
 *
 * @package MPWoodworkingInventur
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MPW_Inventory_Shop {
	public const PAGE_SLUG     = 'mpw-inventur-shop';
	public const LINKS_OPTION  = 'mpw_inventur_shop_links';
	private const EXPORT_ACTION = 'mpw_inventur_excel';

	/**
	 * Registriert Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( self::class, 'export' ) );
		add_action( 'wp_ajax_mpw_inventur_link', array( self::class, 'ajax_link' ) );
	}

	/**
	 * Lesbare Bezeichnungen der Beitragsstatus.
	 *
	 * @param string $status Status-Slug.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'publish' => __( 'Veröffentlicht', 'mp-woodworking-inventur' ),
			'draft'   => __( 'Entwurf', 'mp-woodworking-inventur' ),
			'pending' => __( 'Ausstehend', 'mp-woodworking-inventur' ),
			'private' => __( 'Privat', 'mp-woodworking-inventur' ),
			'future'  => __( 'Geplant', 'mp-woodworking-inventur' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Lesbare Lagerstatus.
	 *
	 * @param string $status Lagerstatus-Slug.
	 */
	public static function stock_label( string $status ): string {
		$labels = array(
			'instock'     => __( 'Auf Lager', 'mp-woodworking-inventur' ),
			'outofstock'  => __( 'Nicht vorrätig', 'mp-woodworking-inventur' ),
			'onbackorder' => __( 'Lieferrückstand', 'mp-woodworking-inventur' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Verknüpfungen Produkt-ID => Inventur-Nummern.
	 *
	 * @return array<int, int[]>
	 */
	public static function links(): array {
		$raw = get_option( self::LINKS_OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$links = array();
		foreach ( $raw as $product_id => $ids ) {
			$ids = self::sanitize_ids( is_array( $ids ) ? $ids : array() );
			if ( $ids && absint( $product_id ) ) {
				$links[ absint( $product_id ) ] = $ids;
			}
		}
		return $links;
	}

	/**
	 * Umgekehrte Zuordnung Inventur-Nr. => Produkt-IDs.
	 *
	 * @return array<int, int[]>
	 */
	public static function item_products(): array {
		$map = array();
		foreach ( self::links() as $product_id => $ids ) {
			foreach ( $ids as $id ) {
				$map[ $id ][] = $product_id;
			}
		}
		return $map;
	}

	/**
	 * Bereinigt eine Liste von Inventur-Nummern.
	 *
	 * @param array<int|string, mixed> $ids Rohwerte.
	 * @return int[]
	 */
	private static function sanitize_ids( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ), static fn( int $id ): bool => $id > 0 && $id < 1000 ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Alle Shop-Produkte (alle Status außer Papierkorb).
	 *
	 * @return array<int, array{id:int, name:string, status:string, stock_status:string, stock:int|null, price:float|null, sku:string, categories:string, edit:string, view:string}>
	 */
	public static function products(): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$products = wc_get_products(
			array(
				'status'  => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'limit'   => -1,
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		);

		$rows = array();
		foreach ( $products as $product ) {
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$id    = $product->get_id();
			$price = $product->get_price();
			$terms = get_the_terms( $id, 'product_cat' );

			$rows[ $id ] = array(
				'id'           => $id,
				'name'         => html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'status'       => $product->get_status(),
				'stock_status' => $product->get_stock_status(),
				'stock'        => $product->managing_stock() ? (int) $product->get_stock_quantity() : null,
				'price'        => '' === $price ? null : (float) $price,
				'sku'          => $product->get_sku(),
				'categories'   => is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '',
				'edit'         => (string) get_edit_post_link( $id, 'raw' ),
				'view'         => (string) get_permalink( $id ),
			);
		}

		uasort(
			$rows,
			static function ( array $a, array $b ): int {
				$order = array( 'publish' => 0, 'pending' => 1, 'future' => 2, 'private' => 3, 'draft' => 4 );
				return ( ( $order[ $a['status'] ] ?? 9 ) <=> ( $order[ $b['status'] ] ?? 9 ) ) ?: strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $rows;
	}

	/**
	 * Download-URL der Excel-Datei.
	 */
	public static function export_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::EXPORT_ACTION ), self::EXPORT_ACTION );
	}

	/**
	 * Rendert die Seite „Shop-Abgleich“.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( MPW_Inventory::capability() ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'mp-woodworking-inventur' ) );
		}

		$products = self::products();
		$links    = self::links();
		$items    = MPW_Inventory_Items::all();
		$checked  = array_flip( MPW_Inventory::checked_ids() );
		$counts   = array_count_values( array_column( $products, 'status' ) );

		echo '<div class="mpw-inv mpw-shop">';
		echo '<header><h1>' . esc_html__( 'Shop-Abgleich', 'mp-woodworking-inventur' ) . '</h1>';
		printf(
			'<span id="tot">%s</span>',
			esc_html( sprintf( /* translators: %d: Anzahl Produkte */ __( '%d Produkte im Shop angelegt', 'mp-woodworking-inventur' ), count( $products ) ) )
		);
		printf( '<a class="btn" href="%s">%s</a>', esc_url( MPW_Inventory::page_url() ), esc_html__( 'Zur Inventur', 'mp-woodworking-inventur' ) );
		printf( '<a class="btn" href="%s">%s</a>', esc_url( self::export_url() ), esc_html__( 'Excel herunterladen', 'mp-woodworking-inventur' ) );
		echo '</header><main>';

		if ( ! function_exists( 'wc_get_products' ) ) {
			echo '<section><p>' . esc_html__( 'WooCommerce ist nicht aktiv – es können keine Shop-Produkte gelesen werden.', 'mp-woodworking-inventur' ) . '</p></section></main></div>';
			return;
		}

		// Kennzahlen.
		echo '<section><h2>' . esc_html__( 'Status der Shop-Produkte', 'mp-woodworking-inventur' ) . '</h2><div class="stats">';
		foreach ( array( 'publish', 'pending', 'future', 'private', 'draft' ) as $status ) {
			if ( empty( $counts[ $status ] ) ) {
				continue;
			}
			printf(
				'<div class="stat s-%1$s"><strong>%2$d</strong><span>%3$s</span></div>',
				esc_attr( $status ),
				(int) $counts[ $status ],
				esc_html( self::status_label( $status ) )
			);
		}
		$linked_items  = $links ? array_unique( array_merge( ...array_values( $links ) ) ) : array();
		$unlinked_here = array_diff_key( $checked, array_flip( $linked_items ) );
		printf(
			'<div class="stat"><strong>%1$d</strong><span>%2$s</span></div><div class="stat"><strong>%3$d</strong><span>%4$s</span></div>',
			count( $linked_items ),
			esc_html__( 'Inventur-Teile verknüpft', 'mp-woodworking-inventur' ),
			count( $unlinked_here ),
			esc_html__( 'noch da, ohne Shop-Produkt', 'mp-woodworking-inventur' )
		);
		echo '</div></section>';

		// Produkttabelle.
		echo '<section><h2>' . esc_html__( 'Produkte im Shop', 'mp-woodworking-inventur' ) . '</h2>';
		echo '<p class="hint">' . esc_html__( 'Trage bei jedem Produkt die passenden Inventur-Nummern ein (z. B. „18“ oder „71, 72“). Gespeichert wird beim Verlassen des Feldes.', 'mp-woodworking-inventur' ) . '</p>';
		echo '<div class="tbl"><table><thead><tr>';
		foreach ( array( 'ID', 'Produkt', 'Status', 'Lager', 'Preis', 'Kategorie', 'Inventur-Nr.' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $products as $p ) {
			$stock = self::stock_label( $p['stock_status'] ) . ( null !== $p['stock'] ? ' (' . $p['stock'] . ')' : '' );
			printf(
				'<tr><td>%1$d</td><td><a href="%2$s">%3$s</a></td><td><span class="pill s-%4$s">%5$s</span></td><td>%6$s</td><td>%7$s</td><td>%8$s</td><td><input type="text" class="links" inputmode="numeric" data-product="%1$d" value="%9$s" aria-label="%10$s"></td></tr>',
				(int) $p['id'],
				esc_url( $p['edit'] ),
				esc_html( $p['name'] ),
				esc_attr( $p['status'] ),
				esc_html( self::status_label( $p['status'] ) ),
				esc_html( $stock ),
				null !== $p['price'] ? esc_html( number_format_i18n( $p['price'], 2 ) . ' €' ) : '–',
				esc_html( $p['categories'] ),
				esc_attr( implode( ', ', $links[ $p['id'] ] ?? array() ) ),
				esc_attr( sprintf( /* translators: %s: Produktname */ __( 'Inventur-Nummern für %s', 'mp-woodworking-inventur' ), $p['name'] ) )
			);
		}
		echo '</tbody></table></div></section>';

		// Noch vorhandene Teile ohne Shop-Produkt.
		echo '<section><h2>' . esc_html__( 'Noch da, aber nicht im Shop', 'mp-woodworking-inventur' ) . '</h2>';
		if ( ! $unlinked_here ) {
			echo '<p class="hint">' . esc_html__( 'Keine – alle abgehakten Teile sind mit einem Shop-Produkt verknüpft.', 'mp-woodworking-inventur' ) . '</p>';
		} else {
			echo '<ol class="plain">';
			foreach ( array_keys( $unlinked_here ) as $id ) {
				$item = $items[ $id ] ?? null;
				printf(
					'<li><b>%1$d</b> %2$s <em>%3$s</em></li>',
					(int) $id,
					esc_html( $item['label'] ?? '' ),
					esc_html( $item ? $item['section'] : '' )
				);
			}
			echo '</ol>';
		}
		echo '</section></main></div>';
	}

	/**
	 * Speichert die Inventur-Nummern eines Produkts.
	 */
	public static function ajax_link(): void {
		MPW_Inventory::verify_request();

		$product_id = isset( $_POST['product'] ) ? absint( wp_unslash( $_POST['product'] ) ) : 0;
		$raw        = isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : '';

		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			wp_send_json_error( null, 400 );
		}

		$ids   = self::sanitize_ids( preg_split( '/[^0-9]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array() );
		$links = self::links();
		if ( $ids ) {
			$links[ $product_id ] = $ids;
		} else {
			unset( $links[ $product_id ] );
		}
		update_option( self::LINKS_OPTION, $links, false );

		wp_send_json_success( array( 'ids' => implode( ', ', $ids ) ) );
	}

	/**
	 * Liefert die Excel-Datei aus.
	 */
	public static function export(): void {
		if ( ! current_user_can( MPW_Inventory::capability() ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'mp-woodworking-inventur' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::EXPORT_ACTION );

		$items         = MPW_Inventory_Items::all();
		$checked       = array_flip( MPW_Inventory::checked_ids() );
		$products      = self::products();
		$item_products = self::item_products();
		$links         = self::links();
		$yes           = __( 'Noch da', 'mp-woodworking-inventur' );
		$no            = __( 'Nicht abgehakt', 'mp-woodworking-inventur' );

		// Blatt „Inventur“.
		$inventory = array( array( 'Nr.', 'Bereich', 'Gruppe', 'Bezeichnung', 'Status Inventur', 'Shop-Produkt-ID', 'Shop-Produkt', 'Produktstatus', 'Lager' ) );
		foreach ( $items as $id => $item ) {
			$pids  = $item_products[ $id ] ?? array();
			$names = $statuses = $stocks = array();
			foreach ( $pids as $pid ) {
				$p          = $products[ $pid ] ?? null;
				$names[]    = $p ? $p['name'] : '#' . $pid;
				$statuses[] = $p ? self::status_label( $p['status'] ) : __( 'Gelöscht', 'mp-woodworking-inventur' );
				$stocks[]   = $p ? self::stock_label( $p['stock_status'] ) : '';
			}
			$inventory[] = array(
				$id,
				$item['section'],
				$item['group'],
				$item['label'],
				isset( $checked[ $id ] ) ? $yes : $no,
				implode( ', ', $pids ),
				implode( ' | ', $names ),
				$pids ? implode( ' | ', $statuses ) : __( 'Nicht im Shop', 'mp-woodworking-inventur' ),
				implode( ' | ', array_filter( $stocks ) ),
			);
		}

		// Blatt „Shop-Produkte“.
		$shop = array( array( 'ID', 'Produkt', 'Status', 'Lagerstatus', 'Bestand', 'Preis (€)', 'Artikelnummer', 'Kategorie', 'Inventur-Nr.', 'Bearbeiten' ) );
		foreach ( $products as $p ) {
			$shop[] = array(
				$p['id'],
				$p['name'],
				self::status_label( $p['status'] ),
				self::stock_label( $p['stock_status'] ),
				$p['stock'],
				$p['price'],
				$p['sku'],
				$p['categories'],
				implode( ', ', $links[ $p['id'] ] ?? array() ),
				$p['edit'],
			);
		}

		// Blatt „Übersicht“.
		$counts   = array_count_values( array_column( $products, 'status' ) );
		$linked   = array_keys( $item_products );
		$overview = array(
			array( 'Kennzahl', 'Wert' ),
			array( 'Stand', wp_date( 'd.m.Y H:i' ) ),
			array( 'Inventur-Positionen gesamt', count( $items ) ),
			array( 'Davon noch da (abgehakt)', count( array_intersect_key( $items, $checked ) ) ),
			array( 'Davon nicht abgehakt', count( $items ) - count( array_intersect_key( $items, $checked ) ) ),
			array( 'Inventur-Positionen mit Shop-Produkt', count( array_intersect_key( $items, array_flip( $linked ) ) ) ),
			array( 'Noch da, aber nicht im Shop', count( array_diff_key( array_intersect_key( $items, $checked ), array_flip( $linked ) ) ) ),
			array( 'Shop-Produkte gesamt', count( $products ) ),
		);
		foreach ( array( 'publish', 'pending', 'future', 'private', 'draft' ) as $status ) {
			if ( ! empty( $counts[ $status ] ) ) {
				$overview[] = array( 'Shop-Produkte: ' . self::status_label( $status ), (int) $counts[ $status ] );
			}
		}

		$file = wp_tempnam( 'inventur.xlsx' );
		$name = 'Inventur-Uebersicht-' . wp_date( 'Y-m-d' );

		if ( MPW_Xlsx::supported() ) {
			$book = new MPW_Xlsx();
			$book->add_sheet( 'Übersicht', $overview, array( 42, 22 ) );
			$book->add_sheet( 'Inventur', $inventory, array( 6, 28, 30, 40, 16, 14, 50, 18, 16 ) );
			$book->add_sheet( 'Shop-Produkte', $shop, array( 8, 60, 16, 16, 9, 10, 14, 22, 14, 60 ) );
			if ( $book->save( $file ) ) {
				self::send( $file, $name . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			}
		}

		// Ersatz ohne ZipArchive: CSV (Semikolon, UTF-8 mit BOM) – öffnet direkt in Excel.
		$out = fopen( $file, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		foreach ( $inventory as $row ) {
			fputcsv( $out, $row, ';' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		self::send( $file, $name . '.csv', 'text/csv; charset=UTF-8' );
	}

	/**
	 * Sendet eine Datei als Download und beendet den Request.
	 *
	 * @param string $file Pfad.
	 * @param string $name Dateiname.
	 * @param string $type MIME-Typ.
	 */
	private static function send( string $file, string $name, string $type ): void {
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $file ) );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $file );
		exit;
	}
}
