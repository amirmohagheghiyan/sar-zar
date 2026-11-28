<?php
/**
 * Translation coverage: the fa_IR catalog must translate 100% of the plugin strings.
 *
 * @package SarZar
 */

require_once dirname( __DIR__ ) . '/support/class-po-parser.php';

/**
 * Compares the .pot template with the fa_IR catalog.
 */
class I18nTest extends Sar_Test_Case {

	/**
	 * Every template string is translated, nothing is fuzzy, placeholders match.
	 */
	public function test_fa_ir_covers_every_string() {
		$pot = Sar_Test_Po_Parser::parse( SAR_ZAR_DIR . 'languages/sar-zar.pot' );
		$po  = Sar_Test_Po_Parser::parse( SAR_ZAR_DIR . 'languages/sar-zar-fa_IR.po' );
		$this->assertGreaterThan( 300, count( $pot ) );

		$untranslated = array();
		$fuzzy        = array();
		$placeholders = array();
		foreach ( $pot as $key => $entry ) {
			if ( "\x04" === $key ) {
				continue; // Header.
			}
			if ( ! isset( $po[ $key ] ) ) {
				$untranslated[] = $entry['msgid'];
				continue;
			}
			$translation = $po[ $key ];
			if ( $translation['fuzzy'] ) {
				$fuzzy[] = $entry['msgid'];
			}
			$expected = '' !== $entry['plural'] ? 2 : 1;
			if ( count( $translation['strings'] ) < $expected || in_array( '', $translation['strings'], true ) ) {
				$untranslated[] = $entry['msgid'];
				continue;
			}
			preg_match_all( '/%(\d+\$)?[sdf]/', $entry['msgid'], $a );
			preg_match_all( '/%(\d+\$)?[sdf]/', $translation['strings'][0], $b );
			$x = $a[0];
			$y = $b[0];
			sort( $x );
			sort( $y );
			if ( $x !== $y ) {
				$placeholders[] = $entry['msgid'];
			}
		}
		$this->assertSame( array(), $untranslated, 'Untranslated strings' );
		$this->assertSame( array(), $fuzzy, 'Fuzzy strings' );
		$this->assertSame( array(), $placeholders, 'Placeholder mismatches' );
	}

	/**
	 * The plugin header is translated as required.
	 */
	public function test_plugin_header_translations() {
		$po = Sar_Test_Po_Parser::parse( SAR_ZAR_DIR . 'languages/sar-zar-fa_IR.po' );
		$this->assertSame( 'سارزر – قیمت لحظه‌ای طلا با MCP برای ووکامرس', $po[ "\x04Sar-Zar – Live Gold Prices via MCP for WooCommerce" ]['strings'][0] );
		$this->assertSame( 'ساردیناوب', $po[ "\x04sardinaweb" ]['strings'][0] );
	}

	/**
	 * Compiled files exist: .mo and the JSON files for every translated script.
	 */
	public function test_compiled_catalogs_exist() {
		$this->assertFileExists( SAR_ZAR_DIR . 'languages/sar-zar-fa_IR.mo' );
		foreach ( array( 'assets/js/sar-zar-live.js', 'assets/js/admin.js', 'assets/js/blocks.js', 'assets/js/admin-product.js' ) as $script ) {
			$this->assertFileExists( SAR_ZAR_DIR . 'languages/sar-zar-fa_IR-' . md5( $script ) . '.json', $script );
		}
	}

	/**
	 * The live script stays under 5 KB.
	 */
	public function test_live_script_size() {
		$this->assertLessThan( 5120, filesize( SAR_ZAR_DIR . 'assets/js/sar-zar-live.min.js' ) );
	}
}
