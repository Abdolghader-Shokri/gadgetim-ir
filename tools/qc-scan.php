<?php
/**
 * Quality check of a delivery zip before it goes to the host (daily-seo-operations 2.0.0, phase 7):
 * - local addresses: localhost, 127.0.0.1, [::1], *.local / *.test / *.localhost hosts, a URL with
 *   an explicit port;
 * - CRLF line endings in text files, and a byte-order mark in PHP files;
 * - <img> without alt, or without width and height, in content (HTML, Markdown, and HTML inside JSON).
 * Zips inside the zip (an update bundle carries the plugin and theme zips and the drops) are
 * opened too.
 *
 *   "$PHP" tools/qc-scan.php <zip> [--allow <file>] [--canary]
 *
 * --allow <file>: one "path-glob<TAB>check<TAB>regex" per line (# comments allowed). A hit whose
 *   path matches the glob, whose check matches and whose line matches the regex is listed as
 *   explained instead of as a failure. Code that names local hosts on purpose (to stay silent on a
 *   local copy) is explained this way.
 * --canary: builds a deliberately broken package in the temp folder, scans it, and fails unless
 *   every planted fault is reported (a scan that finds nothing means nothing until this passes).
 *
 * Exit code 0 when there is no unexplained hit (and the canary passed), 1 otherwise.
 * Output for the user is Persian; technical tokens stay Latin.
 */

declare( strict_types=1 );

const TEXT_EXT    = [ 'php', 'js', 'mjs', 'css', 'json', 'html', 'htm', 'txt', 'md', 'xml', 'svg', 'po', 'pot', 'sh', 'csv' ];
const CONTENT_EXT = [ 'html', 'htm', 'md', 'json' ];

/**
 * Scans one zip (path) and returns hits: [path, check, line number, excerpt].
 *
 * @return array<int,array{0:string,1:string,2:int,3:string}>
 */
function qc_scan_zip( string $file, string $prefix = '' ): array {
	$zip = new ZipArchive();
	if ( true !== $zip->open( $file ) ) {
		return [ [ $prefix . basename( $file ), 'unreadable', 0, 'zip cannot be opened' ] ];
	}
	$hits = [];
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$name = (string) $zip->getNameIndex( $i );
		if ( str_ends_with( $name, '/' ) ) {
			continue;
		}
		$data = (string) $zip->getFromIndex( $i );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'zip' === $ext ) {
			$tmp = tempnam( sys_get_temp_dir(), 'qc' );
			file_put_contents( $tmp, $data );
			$hits = array_merge( $hits, qc_scan_zip( $tmp, $prefix . $name . '!/' ) );
			unlink( $tmp );
			continue;
		}
		if ( in_array( $ext, TEXT_EXT, true ) ) {
			$hits = array_merge( $hits, qc_scan_text( $prefix . $name, $ext, $data ) );
		}
	}
	$zip->close();
	return $hits;
}

/**
 * Checks one text file.
 *
 * @return array<int,array{0:string,1:string,2:int,3:string}>
 */
function qc_scan_text( string $path, string $ext, string $data ): array {
	$hits = [];
	if ( 'php' === $ext && str_starts_with( $data, "\xEF\xBB\xBF" ) ) {
		$hits[] = [ $path, 'bom', 1, 'UTF-8 BOM at the start' ];
	}
	if ( str_contains( $data, "\r\n" ) ) {
		$hits[] = [ $path, 'crlf', substr_count( substr( $data, 0, (int) strpos( $data, "\r\n" ) ), "\n" ) + 1, 'CRLF line ending' ];
	}
	// A host ending in .local/.test/.localhost, but not a method call such as RegExp .test( in JS.
	$local = '~(\blocalhost\b|\b127\.0\.0\.1\b|\[::1\]|\b[a-z0-9-]+\.(?:local|test|localhost)\b(?!\s*\()|https?://[^\s"\'<>/]+:\d{2,5}\b)~i';
	foreach ( preg_split( '/\R/', $data ) as $n => $line ) {
		if ( preg_match( $local, $line, $m ) ) {
			$hits[] = [ $path, 'local-address', $n + 1, qc_excerpt( $line, $m[0] ) ];
		}
	}
	if ( in_array( $ext, CONTENT_EXT, true ) ) {
		$html = 'json' === $ext ? str_replace( [ '\\"', '\\/' ], [ '"', '/' ], $data ) : $data;
		if ( preg_match_all( '~<img\b[^>]*>~i', $html, $all ) ) {
			foreach ( $all[0] as $tag ) {
				if ( ! preg_match( '~\balt\s*=~i', $tag ) ) {
					$hits[] = [ $path, 'img-no-alt', 0, mb_substr( $tag, 0, 120 ) ];
				} elseif ( ! preg_match( '~\bwidth\s*=~i', $tag ) || ! preg_match( '~\bheight\s*=~i', $tag ) ) {
					$hits[] = [ $path, 'img-no-size', 0, mb_substr( $tag, 0, 120 ) ];
				}
			}
		}
	}
	return $hits;
}

function qc_excerpt( string $line, string $match ): string {
	$at = mb_strpos( $line, $match );
	return trim( mb_substr( $line, max( 0, (int) $at - 40 ), 120 ) );
}

/**
 * Reads the allow list: [glob, check, regex].
 *
 * @return array<int,array{0:string,1:string,2:string}>
 */
function qc_allow( string $file ): array {
	$rules = [];
	foreach ( (array) file( $file, FILE_IGNORE_NEW_LINES ) as $row ) {
		$row = trim( (string) $row );
		if ( '' === $row || str_starts_with( $row, '#' ) ) {
			continue;
		}
		$parts = explode( "\t", $row );
		if ( 3 === count( $parts ) ) {
			$rules[] = $parts;
		}
	}
	return $rules;
}

function qc_explained( array $hit, array $rules ): bool {
	foreach ( $rules as [ $glob, $check, $regex ] ) {
		if ( $check === $hit[1] && fnmatch( $glob, $hit[0] ) && preg_match( '~' . str_replace( '~', '\~', $regex ) . '~i', $hit[3] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Builds the canary package and returns its path: a nested zip with one fault of each kind.
 */
function qc_canary(): string {
	$inner = tempnam( sys_get_temp_dir(), 'qci' );
	$z     = new ZipArchive();
	$z->open( $inner, ZipArchive::OVERWRITE );
	$z->addFromString( 'content/canary.html', "<p><img src=\"https://gadgetim.ir/x.webp\"></p>\n<a href=\"http://gadgetim.local/x/\">x</a>\n" );
	$z->addFromString( 'content/canary.json', '{"html":"<img src=\"a.webp\" alt=\"a\">"}' . "\n" );
	$z->addFromString( 'plugin/canary.php', "\xEF\xBB\xBF<?php\r\necho 1;\r\n" );
	$z->close();
	$outer = tempnam( sys_get_temp_dir(), 'qco' );
	$z     = new ZipArchive();
	$z->open( $outer, ZipArchive::OVERWRITE );
	$z->addFile( $inner, 'drops/canary-drop.zip' );
	$z->close();
	return $outer;
}

$args   = array_slice( $argv, 1 );
$canary = in_array( '--canary', $args, true );
$allow  = [];
$at     = array_search( '--allow', $args, true );
if ( false !== $at && isset( $args[ $at + 1 ] ) ) {
	$allow = qc_allow( $args[ $at + 1 ] );
	unset( $args[ $at ], $args[ $at + 1 ] );
}
$args = array_values( array_diff( $args, [ '--canary' ] ) );
$fail = false;

if ( $canary ) {
	$planted = [ 'img-no-alt', 'img-no-size', 'local-address', 'crlf', 'bom' ];
	$found   = array_unique( array_column( qc_scan_zip( qc_canary() ), 1 ) );
	$missing = array_diff( $planted, $found );
	if ( $missing ) {
		echo '✘ آزمون کانری شکست خورد؛ این خطاهای کاشته‌شده پیدا نشدند: ', implode( '، ', $missing ), "\n";
		$fail = true;
	} else {
		echo '✔ آزمون کانری: هر ', count( $planted ), ' خطای کاشته‌شده پیدا شد (', implode( '، ', $planted ), ")\n";
	}
}

foreach ( $args as $file ) {
	$hits      = qc_scan_zip( $file );
	$explained = array_values( array_filter( $hits, static fn ( $h ) => qc_explained( $h, $allow ) ) );
	$open      = array_values( array_filter( $hits, static fn ( $h ) => ! qc_explained( $h, $allow ) ) );
	echo '— ', basename( $file ), ': ', count( $open ), ' مورد باز، ', count( $explained ), " مورد توضیح‌داده‌شده\n";
	foreach ( $open as [ $path, $check, $line, $text ] ) {
		echo "  ✘ {$check} {$path}:{$line}  {$text}\n";
	}
	foreach ( $explained as [ $path, $check, $line, $text ] ) {
		echo "  · {$check} {$path}:{$line}  {$text}\n";
	}
	$fail = $fail || (bool) $open;
}

exit( $fail ? 1 : 0 );
