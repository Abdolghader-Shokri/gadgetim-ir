<?php
/**
 * Builds wp-content/plugins/gadgetim-core/data/old-urls.txt, the list behind /old-urls-sitemap.xml
 * (Catalog\LegacyUrls), from Search Console exports:
 *
 *   "$PHP" -d extension=zip tools/old-urls-list.php <export.zip>... [--out <file>] [--date <Y-m-d>]
 *
 * <export.zip>: Performance → Export → Download CSV (its Pages.csv), and Pages → "View data about indexed
 * pages" → Export → Download CSV (its Table.csv). Any number of them, in any order.
 *
 * Kept: addresses on gadgetim.ir whose query string carries a parameter of the old theme (dina_...), the
 * ones that answer 301 since 2026-11-22. Each is written as path plus query string, exactly as Google
 * knows it except that characters outside printable ASCII are percent-encoded; one per line, sorted,
 * without duplicates. Output for the user is Persian; technical tokens stay Latin.
 */

declare( strict_types=1 );

const HOST          = 'gadgetim.ir';
const LEGACY_PREFIX = 'dina_';
const TABLES        = [ 'Pages.csv', 'Table.csv' ];

$repo = dirname( __DIR__ );
$out  = $repo . '/wp-content/plugins/gadgetim-core/data/old-urls.txt';
$date = gmdate( 'Y-m-d', time() + 12600 );
$zips = [];

$args = array_slice( $argv, 1 );
for ( $i = 0; $i < count( $args ); $i++ ) {
	if ( '--out' === $args[ $i ] && isset( $args[ $i + 1 ] ) ) {
		$out = $args[ ++$i ];
	} elseif ( '--date' === $args[ $i ] && isset( $args[ $i + 1 ] ) ) {
		$date = $args[ ++$i ];
	} else {
		$zips[] = $args[ $i ];
	}
}
if ( [] === $zips ) {
	fwrite( STDERR, "استفاده: php tools/old-urls-list.php <export.zip>... [--out <file>] [--date <Y-m-d>]\n" );
	exit( 1 );
}
if ( ! class_exists( ZipArchive::class ) ) {
	fwrite( STDERR, "افزونهٔ zip در PHP فعال نیست (-d extension=zip).\n" );
	exit( 1 );
}

/**
 * Path and query of an old-theme address on the site, percent-encoded, or null.
 */
function old_address( string $url ): ?string {
	$parts = parse_url( trim( $url ) );
	if ( ! is_array( $parts ) || HOST !== strtolower( (string) ( $parts['host'] ?? '' ) ) || ! isset( $parts['query'] ) ) {
		return null;
	}
	$legacy = false;
	foreach ( explode( '&', (string) $parts['query'] ) as $pair ) {
		$key = rawurldecode( explode( '=', $pair, 2 )[0] );
		if ( str_starts_with( $key, LEGACY_PREFIX ) ) {
			$legacy = true;
			break;
		}
	}
	if ( ! $legacy ) {
		return null;
	}
	$address = ( $parts['path'] ?? '/' ) . '?' . $parts['query'];
	return (string) preg_replace_callback( '/[^\x21-\x7E]/', static fn( array $m ): string => rawurlencode( $m[0] ), $address );
}

$found  = [];
$counts = [];
foreach ( $zips as $zip_file ) {
	$zip = new ZipArchive();
	if ( true !== $zip->open( $zip_file ) ) {
		fwrite( STDERR, "باز نشد: {$zip_file}\n" );
		exit( 1 );
	}
	foreach ( TABLES as $table ) {
		$csv = $zip->getFromName( $table );
		if ( false === $csv ) {
			continue;
		}
		$csv    = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $csv );
		$stream = fopen( 'php://memory', 'r+' );
		fwrite( $stream, $csv );
		rewind( $stream );
		$header = true;
		$kept   = 0;
		while ( false !== ( $row = fgetcsv( $stream, null, ',', '"', '' ) ) ) {
			if ( $header ) {
				$header = false;
				continue;
			}
			$address = old_address( (string) ( $row[0] ?? '' ) );
			if ( null !== $address ) {
				$found[ $address ] = true;
				++$kept;
			}
		}
		fclose( $stream );
		$counts[] = basename( $zip_file ) . ' / ' . $table . ': ' . $kept;
	}
	$zip->close();
}

$list = array_keys( $found );
sort( $list, SORT_STRING );
$text = "# Old addresses for /old-urls-sitemap.xml (Catalog\\LegacyUrls), built by tools/old-urls-list.php on {$date}\n"
	. '# from Search Console exports: ' . count( $list ) . " addresses with a parameter of the old theme (dina_...).\n"
	. implode( "\n", $list ) . "\n";
if ( ! is_dir( dirname( $out ) ) && ! mkdir( dirname( $out ), 0775, true ) ) {
	fwrite( STDERR, "پوشهٔ خروجی ساخته نشد: {$out}\n" );
	exit( 1 );
}
file_put_contents( $out, $text );

echo implode( "\n", $counts ) . "\n";
echo count( $list ) . " نشانی قدیمی (بی‌تکرار) در {$out} نوشته شد.\n";
