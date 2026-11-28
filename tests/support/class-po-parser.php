<?php
/**
 * Minimal PO/POT parser for translation coverage tests.
 *
 * @package SarZar
 */

/**
 * Parses gettext catalogs into entries.
 */
class Sar_Test_Po_Parser {

	/**
	 * Parses a PO/POT file.
	 *
	 * @param string $file Path.
	 * @return array<string,array{msgid:string,plural:string,ctx:string,strings:string[],fuzzy:bool}> Keyed by ctx\x04msgid.
	 */
	public static function parse( $file ) {
		$lines   = file( $file, FILE_IGNORE_NEW_LINES );
		$entries = array();
		$entry   = self::blank();
		$current = null;
		foreach ( $lines as $line ) {
			$line = rtrim( $line, "\r" );
			if ( '' === trim( $line ) ) {
				self::flush( $entries, $entry );
				$entry   = self::blank();
				$current = null;
				continue;
			}
			if ( 0 === strpos( $line, '#,' ) && false !== strpos( $line, 'fuzzy' ) ) {
				$entry['fuzzy'] = true;
				continue;
			}
			if ( '#' === $line[0] ) {
				continue;
			}
			if ( preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+"(.*)"$/', $line, $m ) ) {
				$current = $m[1];
				$value   = stripcslashes( $m[3] );
				if ( 'msgctxt' === $current ) {
					$entry['ctx'] = $value;
				} elseif ( 'msgid' === $current ) {
					$entry['msgid'] = $value;
				} elseif ( 'msgid_plural' === $current ) {
					$entry['plural'] = $value;
				} else {
					$entry['strings'][] = $value;
				}
				continue;
			}
			if ( preg_match( '/^"(.*)"$/', $line, $m ) && null !== $current ) {
				$value = stripcslashes( $m[1] );
				if ( 'msgctxt' === $current ) {
					$entry['ctx'] .= $value;
				} elseif ( 'msgid' === $current ) {
					$entry['msgid'] .= $value;
				} elseif ( 'msgid_plural' === $current ) {
					$entry['plural'] .= $value;
				} else {
					$entry['strings'][ count( $entry['strings'] ) - 1 ] .= $value;
				}
			}
		}
		self::flush( $entries, $entry );
		return $entries;
	}

	/**
	 * Empty entry.
	 *
	 * @return array{msgid:string,plural:string,ctx:string,strings:string[],fuzzy:bool}
	 */
	private static function blank() {
		return array(
			'msgid'   => '',
			'plural'  => '',
			'ctx'     => '',
			'strings' => array(),
			'fuzzy'   => false,
		);
	}

	/**
	 * Stores a finished entry.
	 *
	 * @param array<string,array<string,mixed>> $entries Entries.
	 * @param array<string,mixed>               $entry   Entry.
	 * @return void
	 */
	private static function flush( array &$entries, array $entry ) {
		if ( '' === $entry['msgid'] && empty( $entry['strings'] ) ) {
			return;
		}
		$key             = $entry['ctx'] . "\x04" . $entry['msgid'];
		$entries[ $key ] = $entry;
	}
}
