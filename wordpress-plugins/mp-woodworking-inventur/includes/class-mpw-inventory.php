<?php
/**
 * Inventur-Seite im WordPress-Dashboard.
 *
 * Zeigt die Inventur-Packliste (Fotos mit nummerierten Markierungen und
 * Abhakliste) und speichert die Haken in WordPress, damit sie auf jedem
 * Gerät und für jede berechtigte Person gleich sind.
 *
 * @package MPWoodworkingInventur
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MPW_Inventory {
	private const PAGE_SLUG    = 'mpw-inventur';
	private const OPTION       = 'mpw_inventur_dezember';
	private const NONCE_ACTION = 'mpw_inventur';
	private const MAX_ID       = 999;

	/**
	 * Hook-Suffixe der eigenen Admin-Seiten.
	 *
	 * @var string[]
	 */
	private static array $hooks = array();

	/**
	 * Registriert Admin-Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_action( 'wp_dashboard_setup', array( self::class, 'register_dashboard_widget' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_action( 'wp_ajax_mpw_inventur_toggle', array( self::class, 'ajax_toggle' ) );
		add_action( 'wp_ajax_mpw_inventur_reset', array( self::class, 'ajax_reset' ) );
	}

	/**
	 * Recht, das für Ansicht und Änderungen nötig ist (Shop-Manager oder Admin).
	 */
	public static function capability(): string {
		return current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	/**
	 * Fügt den Menüpunkt „Inventur“ hinzu.
	 */
	public static function register_page(): void {
		self::$hooks[] = (string) add_menu_page(
			__( 'Inventur Dezember', 'mp-woodworking-inventur' ),
			__( 'Inventur', 'mp-woodworking-inventur' ),
			self::capability(),
			self::PAGE_SLUG,
			array( self::class, 'render_page' ),
			'dashicons-clipboard',
			3
		);
		self::$hooks[] = (string) add_submenu_page(
			self::PAGE_SLUG,
			__( 'Inventur Dezember', 'mp-woodworking-inventur' ),
			__( 'Inventur', 'mp-woodworking-inventur' ),
			self::capability(),
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
		self::$hooks[] = (string) add_submenu_page(
			self::PAGE_SLUG,
			__( 'Shop-Abgleich', 'mp-woodworking-inventur' ),
			__( 'Shop-Abgleich', 'mp-woodworking-inventur' ),
			self::capability(),
			MPW_Inventory_Shop::PAGE_SLUG,
			array( MPW_Inventory_Shop::class, 'render_page' )
		);
	}

	/**
	 * URL der Inventur-Seite.
	 */
	public static function page_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Prüft, ob gerade die Inventur-Seite angezeigt wird.
	 */
	private static function is_inventory_screen( string $hook_suffix ): bool {
		return in_array( $hook_suffix, array_filter( self::$hooks ), true );
	}

	/**
	 * Lädt CSS und JS nur auf der Inventur-Seite.
	 *
	 * @param string $hook_suffix Aktuelle Admin-Seite.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( ! self::is_inventory_screen( $hook_suffix ) ) {
			return;
		}

		$base = plugin_dir_url( MPW_INV_FILE ) . 'assets/';

		wp_enqueue_style( 'mpw-inventur', $base . 'css/inventur.css', array(), MPW_INV_VERSION );
		wp_add_inline_style(
			'mpw-inventur',
			sprintf(
				"@font-face{font-family:'Figtree';font-style:normal;font-weight:400 800;font-display:swap;src:url('%s') format('woff2')}",
				esc_url( $base . 'fonts/figtree-latin.woff2' )
			)
		);

		wp_enqueue_script( 'mpw-inventur', $base . 'js/inventur.js', array(), MPW_INV_VERSION, true );
		wp_localize_script(
			'mpw-inventur',
			'mpwInventur',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'checked' => self::checked_ids(),
				'shop'    => self::item_shop_states(),
				'shopLabels' => array(
					'publish' => __( 'Im Shop', 'mp-woodworking-inventur' ),
					'pending' => __( 'Shop: ausstehend', 'mp-woodworking-inventur' ),
					'future'  => __( 'Shop: geplant', 'mp-woodworking-inventur' ),
					'private' => __( 'Shop: privat', 'mp-woodworking-inventur' ),
					'draft'   => __( 'Shop: Entwurf', 'mp-woodworking-inventur' ),
				),
				'error'   => __( 'Speichern fehlgeschlagen – bitte Seite neu laden.', 'mp-woodworking-inventur' ),
				'confirm' => __( 'Alle Haken entfernen?', 'mp-woodworking-inventur' ),
			)
		);
	}

	/**
	 * Body-Klasse für den Seitenhintergrund der Inventur.
	 *
	 * @param string $classes Vorhandene Klassen.
	 */
	public static function body_class( string $classes ): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && self::is_inventory_screen( (string) $screen->id ) ) {
			$classes .= ' mpw-inv-screen';
		}
		return $classes;
	}

	/**
	 * Rendert die Inventur-Seite.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Keine Berechtigung.', 'mp-woodworking-inventur' ) );
		}

		$markup = self::markup();
		if ( '' === $markup ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Die Inventur-Vorlage fehlt.', 'mp-woodworking-inventur' ) . '</p></div>';
			return;
		}

		echo '<div class="mpw-inv">';
		// Statische Vorlage aus dem Plugin; die Bildbasis wird escaped eingesetzt.
		$buttons = sprintf(
			'<a class="btn" href="%1$s">%2$s</a><a class="btn" href="%3$s">%4$s</a><button id="rs"',
			esc_url( admin_url( 'admin.php?page=' . MPW_Inventory_Shop::PAGE_SLUG ) ),
			esc_html__( 'Shop-Abgleich', 'mp-woodworking-inventur' ),
			esc_url( MPW_Inventory_Shop::export_url() ),
			esc_html__( 'Excel', 'mp-woodworking-inventur' )
		);
		$markup  = str_replace( '<button id="rs"', $buttons, $markup );
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<small>' . esc_html__( 'Haken = Teil ist noch da. Mögliche Doppelte: Nr. 22 (Schale mit Astloch) sieht aus wie Nr. 32, Sammelpositionen (ca. X Stk.) bitte nachzählen. Teller-Fotos der ersten Runde können einzelne Schalen der zweiten Runde doppelt zeigen. Die Haken werden in WordPress gespeichert und sind auf jedem Gerät gleich.', 'mp-woodworking-inventur' ) . '</small>';
		echo '</main></div>';
	}

	/**
	 * Liest die Vorlage und setzt den Bildpfad ein.
	 */
	private static function markup(): string {
		$file = MPW_INV_DIR . 'templates/inventur.html';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		$html = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$img  = untrailingslashit( plugin_dir_url( MPW_INV_FILE ) . 'assets/inventur' );

		return str_replace( '{{IMG}}', esc_url( $img ), $html );
	}

	/**
	 * Anzahl aller Inventur-Positionen laut Vorlage.
	 */
	private static function total(): int {
		$markup = self::markup();
		return (int) preg_match_all( '/<input type="checkbox" data-id="\d+"/', $markup );
	}

	/**
	 * Gespeicherte, abgehakte Positionen.
	 *
	 * @return int[]
	 */
	public static function checked_ids(): array {
		$ids = get_option( self::OPTION, array() );
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Shop-Status je Inventur-Nr. für die Kennzeichnung in der Liste.
	 *
	 * @return array<int, string> Nr. => Status-Slug (bester Status bei mehreren Produkten).
	 */
	private static function item_shop_states(): array {
		$rank   = array( 'publish' => 0, 'pending' => 1, 'future' => 2, 'private' => 3, 'draft' => 4 );
		$states = array();
		foreach ( MPW_Inventory_Shop::item_products() as $id => $product_ids ) {
			foreach ( $product_ids as $product_id ) {
				$status = (string) get_post_status( $product_id );
				if ( ! isset( $rank[ $status ] ) ) {
					continue;
				}
				if ( ! isset( $states[ $id ] ) || $rank[ $status ] < $rank[ $states[ $id ] ] ) {
					$states[ $id ] = $status;
				}
			}
		}
		return $states;
	}

	/**
	 * Prüft Nonce und Rechte für AJAX-Anfragen.
	 */
	public static function verify_request(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( null, 403 );
		}
	}

	/**
	 * Setzt oder entfernt einen einzelnen Haken.
	 */
	public static function ajax_toggle(): void {
		self::verify_request();

		$id      = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$checked = isset( $_POST['checked'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['checked'] ) );

		if ( $id < 1 || $id > self::MAX_ID ) {
			wp_send_json_error( null, 400 );
		}

		$ids = self::checked_ids();
		if ( $checked ) {
			$ids[] = $id;
		} else {
			$ids = array_diff( $ids, array( $id ) );
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		update_option( self::OPTION, $ids, false );

		wp_send_json_success( array( 'checked' => $ids ) );
	}

	/**
	 * Entfernt alle Haken.
	 */
	public static function ajax_reset(): void {
		self::verify_request();
		update_option( self::OPTION, array(), false );
		wp_send_json_success( array( 'checked' => array() ) );
	}

	/**
	 * Kleines Dashboard-Widget mit dem aktuellen Stand.
	 */
	public static function register_dashboard_widget(): void {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'mpw_inventur_widget',
			__( 'Inventur Dezember', 'mp-woodworking-inventur' ),
			array( self::class, 'render_dashboard_widget' )
		);
	}

	/**
	 * Rendert das Dashboard-Widget.
	 */
	public static function render_dashboard_widget(): void {
		$done  = count( self::checked_ids() );
		$total = self::total();

		printf(
			'<p style="font-size:16px;margin:0 0 12px"><strong>%1$s</strong></p><p style="margin:0"><a class="button button-primary" href="%2$s">%3$s</a></p>',
			esc_html( sprintf( /* translators: 1: abgehakt, 2: gesamt */ __( '%1$d von %2$d noch da', 'mp-woodworking-inventur' ), $done, $total ) ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Inventur öffnen', 'mp-woodworking-inventur' )
		);
	}
}
