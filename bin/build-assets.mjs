/**
 * Minifies front-end and admin assets (sources stay next to the .min files).
 */
import { readFileSync, writeFileSync, readdirSync } from 'node:fs';
import { minify } from 'terser';
import CleanCSS from 'clean-css';

const root = new URL( '../assets/', import.meta.url );
let failed = false;

for ( const file of readdirSync( new URL( 'js/', root ) ) ) {
	if ( ! file.endsWith( '.js' ) || file.endsWith( '.min.js' ) ) {
		continue;
	}
	const src = readFileSync( new URL( 'js/' + file, root ), 'utf8' );
	// Keep translator comments and the i18n function names so wp i18n make-json still works on sources.
	const out = await minify( src, { compress: true, mangle: { reserved: [ '__', '_n', '_x', 'sprintf' ] }, format: { comments: false } } );
	const target = file.replace( /\.js$/, '.min.js' );
	writeFileSync( new URL( 'js/' + target, root ), out.code + '\n' );
	console.log( `${ target }: ${ out.code.length } bytes` );
	if ( 'sar-zar-live.min.js' === target && out.code.length >= 5120 ) {
		console.error( 'sar-zar-live.min.js must stay under 5 KB' );
		failed = true;
	}
}

for ( const file of readdirSync( new URL( 'css/', root ) ) ) {
	if ( ! file.endsWith( '.css' ) || file.endsWith( '.min.css' ) ) {
		continue;
	}
	const src = readFileSync( new URL( 'css/' + file, root ), 'utf8' );
	const out = new CleanCSS( { level: 1 } ).minify( src );
	const target = file.replace( /\.css$/, '.min.css' );
	writeFileSync( new URL( 'css/' + target, root ), out.styles + '\n' );
	console.log( `${ target }: ${ out.styles.length } bytes` );
}

process.exit( failed ? 1 : 0 );
