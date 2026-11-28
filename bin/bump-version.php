<?php
/**
 * Bumps the plugin version everywhere it is declared.
 *
 * Usage: php bin/bump-version.php 1.0.0
 *
 * @package SarZar
 */

// phpcs:disable -- build tool, not part of the plugin.

$version = isset( $argv[1] ) ? $argv[1] : '';
if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
	fwrite( STDERR, "Usage: php bin/bump-version.php X.Y.Z\n" );
	exit( 1 );
}
$root  = dirname( __DIR__ );
$edits = array(
	'sar-zar.php'            => array(
		'/^(\s*\*\s*Version:\s*)\S+/m'                 => '${1}' . $version,
		"/define\( 'SAR_ZAR_VERSION', '[^']+' \);/"   => "define( 'SAR_ZAR_VERSION', '" . $version . "' );",
	),
	'readme.txt'             => array( '/^(Stable tag:\s*)\S+/m' => '${1}' . $version ),
	'package.json'           => array( '/^(\t"version": ")[^"]+(",)/m' => '${1}' . $version . '${2}' ),
	'blocks/price/block.json' => array( '/^(\t"version": ")[^"]+(",)/m' => '${1}' . $version . '${2}' ),
	'blocks/table/block.json' => array( '/^(\t"version": ")[^"]+(",)/m' => '${1}' . $version . '${2}' ),
);
foreach ( $edits as $file => $patterns ) {
	$path    = $root . '/' . $file;
	$content = file_get_contents( $path );
	foreach ( $patterns as $pattern => $replacement ) {
		$new = preg_replace( $pattern, $replacement, $content, 1, $count );
		if ( 1 !== $count ) {
			fwrite( STDERR, "Pattern not found in {$file}: {$pattern}\n" );
			exit( 1 );
		}
		$content = $new;
	}
	file_put_contents( $path, $content );
	echo "{$file} → {$version}\n";
}
