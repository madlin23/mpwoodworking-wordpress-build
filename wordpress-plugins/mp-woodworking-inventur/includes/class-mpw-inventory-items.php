<?php
/**
 * Liest die Inventur-Positionen (Nr., Bereich, Gruppe, Bezeichnung) aus der Vorlage.
 *
 * @package MPWoodworkingInventur
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MPW_Inventory_Items {
	/**
	 * Zwischenspeicher pro Request.
	 *
	 * @var array<int, array{id:int, section:string, group:string, label:string}>|null
	 */
	private static ?array $items = null;

	/**
	 * Alle Positionen, sortiert nach Nummer.
	 *
	 * @return array<int, array{id:int, section:string, group:string, label:string}>
	 */
	public static function all(): array {
		if ( null !== self::$items ) {
			return self::$items;
		}

		self::$items = array();
		$file        = MPW_INV_DIR . 'templates/inventur.html';
		if ( ! is_readable( $file ) ) {
			return self::$items;
		}

		$html = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		// Abschnitte: <section><h2>Bereich</h2> … </section>.
		preg_match_all( '#<section><h2>(.*?)</h2>(.*?)</section>#s', $html, $sections, PREG_SET_ORDER );
		foreach ( $sections as $section ) {
			$section_name = self::text( $section[1] );
			$body         = $section[2];

			// Foto-Gruppen mit Überschrift.
			preg_match_all( '#<h3>(.*?)</h3><ol>(.*?)</ol>#s', $body, $groups, PREG_SET_ORDER );
			foreach ( $groups as $group ) {
				self::collect( $group[2], $section_name, self::text( $group[1] ) );
			}

			// Einzelfotos als Karten.
			preg_match_all( '#<div class=cards>(.*?)</div>#s', $body, $cards );
			foreach ( $cards[1] as $card_block ) {
				self::collect( $card_block, $section_name, __( 'Einzelfotos', 'mp-woodworking-inventur' ) );
			}
		}

		ksort( self::$items );
		return self::$items;
	}

	/**
	 * Sammelt Positionen aus einem Markup-Ausschnitt.
	 *
	 * @param string $fragment Markup.
	 * @param string $section  Bereich.
	 * @param string $group    Gruppe.
	 */
	private static function collect( string $fragment, string $section, string $group ): void {
		preg_match_all( '#data-id="(\d+)"><b>\d+</b>\s*(.*?)</(?:label|span)>#s', $fragment, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$id                 = (int) $match[1];
			self::$items[ $id ] = array(
				'id'      => $id,
				'section' => $section,
				'group'   => $group,
				'label'   => self::text( $match[2] ),
			);
		}
	}

	/**
	 * HTML zu Klartext.
	 *
	 * @param string $html Markup.
	 */
	private static function text( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
