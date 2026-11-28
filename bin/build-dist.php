<?php
/**
 * Builds build/sar-zar/ and dist/sar-zar-{version}.zip, honouring .distignore.
 *
 * Usage: php bin/build-dist.php
 *
 * @package SarZar
 */

// phpcs:disable -- build tool, not part of the plugin.

$root    = dirname( __DIR__ );
$version = '';
if ( preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', (string) file_get_contents( $root . '/sar-zar.php' ), $m ) ) {
	$version = $m[1];
}
if ( '' === $version ) {
	fwrite( STDERR, "Version not found\n" );
	exit( 1 );
}

$patterns = array();
foreach ( file( $root . '/.distignore', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
	$line = trim( $line );
	if ( '' !== $line && '#' !== $line[0] ) {
		$patterns[] = $line;
	}
}

/**
 * Whether a relative path is ignored.
 *
 * @param string   $rel      Relative path with forward slashes.
 * @param string[] $patterns Patterns.
 * @return bool
 */
function sar_zar_build_ignored( $rel, array $patterns ) {
	foreach ( $patterns as $p ) {
		if ( '/' === $p[0] ) {
			$p = substr( $p, 1 );
			if ( $rel === $p || 0 === strpos( $rel, $p . '/' ) ) {
				return true;
			}
		} elseif ( fnmatch( $p, basename( $rel ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Removes a directory recursively.
 *
 * @param string $dir Dir.
 * @return void
 */
function sar_zar_build_rmdir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	}
	rmdir( $dir );
}

$build = $root . '/build/sar-zar';
sar_zar_build_rmdir( $build );
@mkdir( $build, 0777, true );
@mkdir( $root . '/dist', 0777, true );

$zip_path = $root . '/dist/sar-zar-' . $version . '.zip';
@unlink( $zip_path );
$zip = new ZipArchive();
$zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE );

$count = 0;
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
foreach ( $it as $file ) {
	$rel = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	if ( sar_zar_build_ignored( $rel, $patterns ) ) {
		continue;
	}
	// Skip children of ignored directories.
	$parts  = explode( '/', $rel );
	$skip   = false;
	$prefix = '';
	foreach ( $parts as $part ) {
		$prefix = '' === $prefix ? $part : $prefix . '/' . $part;
		if ( sar_zar_build_ignored( $prefix, $patterns ) ) {
			$skip = true;
			break;
		}
	}
	if ( $skip ) {
		continue;
	}
	if ( $file->isDir() ) {
		@mkdir( $build . '/' . $rel, 0777, true );
		$zip->addEmptyDir( 'sar-zar/' . $rel );
		continue;
	}
	copy( $file->getPathname(), $build . '/' . $rel );
	$zip->addFile( $file->getPathname(), 'sar-zar/' . $rel );
	++$count;
}
$zip->close();

// Guard: no secrets in the package.
$env = $root . '/.env.local';
if ( is_readable( $env ) ) {
	foreach ( file( $env, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
		$parts = explode( '=', $line, 2 );
		if ( 2 === count( $parts ) && false !== strpos( $parts[0], 'TOKEN' ) && strlen( trim( $parts[1] ) ) > 8 ) {
			$needle = trim( $parts[1] );
			$it2    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $build, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it2 as $f ) {
				if ( $f->isFile() && false !== strpos( (string) file_get_contents( $f->getPathname() ), $needle ) ) {
					fwrite( STDERR, 'SECRET FOUND in ' . $f->getPathname() . "\n" );
					exit( 1 );
				}
			}
		}
	}
}

echo "Built {$count} files into build/sar-zar and dist/sar-zar-{$version}.zip\n";
