<?php
/**
 * Minimaler XLSX-Schreiber (Office Open XML) ohne externe Bibliothek.
 *
 * Erzeugt Arbeitsmappen mit mehreren Blättern, fetter Kopfzeile,
 * fixierter erster Zeile, Autofilter und Spaltenbreiten.
 *
 * @package MPWoodworkingInventur
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MPW_Xlsx {
	/**
	 * Blätter: Name => array( 'widths' => int[], 'rows' => array<array<int,string|int|float|null>> ).
	 *
	 * @var array<string, array{widths:int[], rows:array<int, array<int, string|int|float|null>>}>
	 */
	private array $sheets = array();

	/**
	 * Fügt ein Blatt hinzu. Die erste Zeile ist die Kopfzeile.
	 *
	 * @param string                                       $name   Blattname (max. 31 Zeichen).
	 * @param array<int, array<int, string|int|float|null>> $rows   Zeilen.
	 * @param int[]                                        $widths Spaltenbreiten in Zeichen.
	 */
	public function add_sheet( string $name, array $rows, array $widths = array() ): void {
		$name                  = mb_substr( str_replace( array( '\\', '/', '?', '*', '[', ']', ':' ), ' ', $name ), 0, 31 );
		$this->sheets[ $name ] = array(
			'widths' => $widths,
			'rows'   => $rows,
		);
	}

	/**
	 * Prüft, ob XLSX erzeugt werden kann.
	 */
	public static function supported(): bool {
		return class_exists( 'ZipArchive' );
	}

	/**
	 * Schreibt die Arbeitsmappe in eine Datei.
	 *
	 * @param string $path Zielpfad.
	 */
	public function save( string $path ): bool {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return false;
		}

		$count = count( $this->sheets );

		$types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
		for ( $i = 1; $i <= $count; $i++ ) {
			$types .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		}
		$types .= '</Types>';
		$zip->addFromString( '[Content_Types].xml', $types );

		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );

		$book = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
		$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
		$defs = '';
		$i    = 0;
		foreach ( $this->sheets as $name => $sheet ) {
			++$i;
			$book .= '<sheet name="' . self::esc( $name ) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
			$rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
			$cols  = max( 1, ...array_map( 'count', $sheet['rows'] ?: array( array( '' ) ) ) );
			$rows  = count( $sheet['rows'] );
			if ( $rows > 1 ) {
				$defs .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . ( $i - 1 ) . '" hidden="1">\'' . str_replace( "'", "''", self::esc( $name ) ) . '\'!$A$1:$' . self::col( $cols ) . '$' . $rows . '</definedName>';
			}
			$zip->addFromString( 'xl/worksheets/sheet' . $i . '.xml', self::sheet_xml( $sheet['rows'], $sheet['widths'] ) );
		}
		$book .= '</sheets>' . ( '' !== $defs ? '<definedNames>' . $defs . '</definedNames>' : '' ) . '</workbook>';
		$rels .= '<Relationship Id="rId' . ( $count + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';

		$zip->addFromString( 'xl/workbook.xml', $book );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $rels );
		$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFB3202A"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>' );

		return $zip->close();
	}

	/**
	 * XML eines Blatts.
	 *
	 * @param array<int, array<int, string|int|float|null>> $rows   Zeilen.
	 * @param int[]                                        $widths Spaltenbreiten.
	 */
	private static function sheet_xml( array $rows, array $widths ): string {
		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
		$xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
		if ( $widths ) {
			$xml .= '<cols>';
			foreach ( $widths as $index => $width ) {
				$n    = $index + 1;
				$xml .= '<col min="' . $n . '" max="' . $n . '" width="' . (int) $width . '" customWidth="1"/>';
			}
			$xml .= '</cols>';
		}
		$xml .= '<sheetData>';
		foreach ( array_values( $rows ) as $r => $row ) {
			$rn   = $r + 1;
			$xml .= '<row r="' . $rn . '">';
			foreach ( array_values( $row ) as $c => $value ) {
				$ref   = self::col( $c + 1 ) . $rn;
				$style = 0 === $r ? ' s="1"' : '';
				if ( null === $value || '' === $value ) {
					$xml .= 0 === $r ? '<c r="' . $ref . '"' . $style . '/>' : '';
				} elseif ( is_int( $value ) || is_float( $value ) ) {
					$xml .= '<c r="' . $ref . '"' . ( is_float( $value ) ? ' s="2"' : $style ) . '><v>' . $value . '</v></c>';
				} else {
					$xml .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . self::esc( (string) $value ) . '</t></is></c>';
				}
			}
			$xml .= '</row>';
		}
		$xml .= '</sheetData>';
		if ( count( $rows ) > 1 ) {
			$xml .= '<autoFilter ref="A1:' . self::col( max( array_map( 'count', $rows ) ) ) . count( $rows ) . '"/>';
		}
		return $xml . '</worksheet>';
	}

	/**
	 * Spaltenbuchstabe (1 = A).
	 *
	 * @param int $n Spaltennummer.
	 */
	private static function col( int $n ): string {
		$s = '';
		while ( $n > 0 ) {
			$m = ( $n - 1 ) % 26;
			$s = chr( 65 + $m ) . $s;
			$n = intdiv( $n - 1, 26 );
		}
		return $s;
	}

	/**
	 * XML-Escaping inkl. Entfernen ungültiger Steuerzeichen.
	 *
	 * @param string $s Text.
	 */
	private static function esc( string $s ): string {
		$s = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s );
		return htmlspecialchars( $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
