<?php
/**
 * Old-site addresses answered at plugin load, before WooCommerce, the other modules and the theme load.
 *
 * 1. Filter URLs of the old theme (?dina_brand=…, Redirects::LEGACY_PARAM_PREFIXES) get their 301 to the
 *    same path without a query string (and, since 1.14.1, without a trailing /page/N/, see
 *    redirect_target()) here instead of on parse_request. Search Console, 2026-12-07: in 90
 *    days Google reached 294 of these redirects, at 824 ms each on average; the 660 old filter URLs in its
 *    sample of indexed pages were last crawled 2026-11-05..12, before the redirect went live; and in the 28
 *    days to 2026-12-05 these addresses took 25% of the site's page impressions. Google's site-move guide
 *    says the speed of processing moved URLs depends on the number of URLs and the server speed.
 * 2. /old-urls-sitemap.xml lists those old addresses (data/old-urls.txt, built by tools/old-urls-list.php
 *    from the Search Console exports) with the date their redirect went live as <lastmod>, later than
 *    Google's last crawl of them. The same guide asks for a sitemap of the old URLs next to the new one.
 *    It is submitted in Search Console only: not in the sitemap index and not in robots.txt.
 *
 * Redirects::drop_legacy_params() (parse_request) stays as the fallback for what this check skips.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Catalog;

use Gadgetim\Core\Support\Context;

/**
 * Early 301 for the old theme's filter URLs, and the sitemap of old addresses.
 */
final class LegacyUrls {

	/**
	 * Path of the old-address sitemap (site root, no language prefix).
	 */
	public const SITEMAP_PATH = '/old-urls-sitemap.xml';

	/**
	 * Old addresses, relative to the plugin folder: one path with its query string per line, '#' comments.
	 */
	public const LIST_FILE = 'data/old-urls.txt';

	/**
	 * The old filter URLs answer 301 since release 1.3.1 (commit f50916d, live on 2026-11-22).
	 */
	public const REDIRECT_LIVE_SINCE = '2026-11-22';

	/**
	 * Most URLs one sitemap file may hold (sitemaps.org).
	 */
	private const MAX_URLS = 50000;

	/**
	 * A trailing page segment of a listing (/page/N or /page/N/). WordPress's pagination base cannot be read
	 * at plugin load (WP_Rewrite does not exist yet), and this site never changes it from 'page'.
	 */
	private const PAGE_SEGMENT = '#/page/[0-9]+/?$#';

	/**
	 * Called by Plugin::boot() before any module registers. Answers and exits, or returns.
	 */
	public static function handle_early(): void {
		if ( Context::is_cli() || Context::is_cron() || is_admin() || wp_doing_ajax() || Context::is_wc_ajax() ) {
			return;
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}
		if ( Context::is_rest_request() ) {
			return;
		}

		if ( self::SITEMAP_PATH === Context::path_without_home() ) {
			$xml = self::sitemap_xml( self::list_paths( GADGETIM_CORE_DIR . self::LIST_FILE ), (string) get_option( 'home' ), self::REDIRECT_LIVE_SINCE );
			if ( '' !== $xml ) {
				header( 'Content-Type: application/xml; charset=UTF-8' );
				header( 'X-Robots-Tag: noindex, follow' );
				header( 'Content-Length: ' . strlen( $xml ) );
				if ( 'HEAD' !== $method ) {
					echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by sitemap_xml(), every value escaped there.
				}
				exit;
			}
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the parameter names are read.
		if ( self::has_legacy_param( array_map( 'strval', array_keys( $_GET ) ) ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to a clean path below.
			$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';
			$path = (string) ( wp_parse_url( $uri, PHP_URL_PATH ) ?? '/' );
			// wp_safe_redirect() is pluggable and not loaded yet; the target is built on the site's own host.
			header( 'X-Redirect-By: Gadgetim' );
			header( 'Location: ' . self::redirect_target( $path, (string) get_option( 'home' ) ), true, 301 );
			exit;
		}
	}

	/**
	 * Whether any parameter name starts with a prefix of the old theme.
	 *
	 * @param string[] $keys Query parameter names.
	 */
	public static function has_legacy_param( array $keys ): bool {
		foreach ( $keys as $key ) {
			foreach ( Redirects::LEGACY_PARAM_PREFIXES as $prefix ) {
				if ( str_starts_with( $key, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Absolute target of the 301: the site's scheme and host, then the request path without a query string
	 * and without a trailing page segment. The path keeps a language prefix (/en/…). Redirects::drop_legacy_params()
	 * uses the same target.
	 *
	 * The page segment goes since 1.14.1, so an old address lands on the first page of the same listing.
	 * The old theme paged the filtered list: 139 of the 954 addresses in data/old-urls.txt end in /page/2/
	 * to /page/7/. Without the filter the list is shorter or different, so the same page number shows
	 * other products, or none: on 2026-12-08 /shop/page/7/ and a category's /page/2/ answered 404, and the
	 * Search Console 404 report already held 11 old paged addresses (crawled before the 301 went live).
	 *
	 * @param string $path Request path, not decoded.
	 * @param string $home The `home` option.
	 */
	public static function redirect_target( string $path, string $home ): string {
		$parts = wp_parse_url( $home );
		$base  = ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$path  = self::clean_path( $path );
		if ( '' === $path || '/' !== $path[0] ) {
			$path = '/' . $path;
		}
		return $base . (string) preg_replace( self::PAGE_SEGMENT, '/', $path );
	}

	/**
	 * The characters wp_sanitize_redirect() keeps, for a path: bytes outside printable ASCII are
	 * percent-encoded, encoded line breaks and anything else unsafe are dropped.
	 *
	 * @param string $path Request path.
	 */
	public static function clean_path( string $path ): string {
		$path = (string) preg_replace_callback( '/[^\x21-\x7E]/', static fn( array $m ): string => rawurlencode( $m[0] ), $path );
		$path = (string) preg_replace( '|[^a-z0-9\-~+_.=&;,/:%!*\[\]()@]|i', '', $path );
		do {
			$before = $path;
			$path   = str_ireplace( [ '%0d', '%0a' ], '', $path );
		} while ( $before !== $path );
		return $path;
	}

	/**
	 * Paths of the list file: lines that start with '/', printable ASCII only (already percent-encoded),
	 * without duplicates, at most MAX_URLS.
	 *
	 * @param string $file Absolute path of the list.
	 * @return string[]
	 */
	public static function list_paths( string $file ): array {
		if ( ! is_readable( $file ) ) {
			return [];
		}
		$lines = file( $file, FILE_IGNORE_NEW_LINES );
		if ( false === $lines ) {
			return [];
		}
		$paths = [];
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '/' !== $line[0] || 1 !== preg_match( '/^[\x21-\x7E]+$/', $line ) ) {
				continue;
			}
			$paths[ $line ] = true;
			if ( count( $paths ) >= self::MAX_URLS ) {
				break;
			}
		}
		return array_keys( $paths );
	}

	/**
	 * The sitemap document, or '' when there is nothing to list.
	 *
	 * @param string[] $paths   Paths with their query strings.
	 * @param string   $home    The `home` option (scheme and host are used).
	 * @param string   $lastmod W3C date of the change.
	 */
	public static function sitemap_xml( array $paths, string $home, string $lastmod ): string {
		if ( [] === $paths ) {
			return '';
		}
		$parts = wp_parse_url( $home );
		$base  = ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$mod   = htmlspecialchars( $lastmod, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$xml   = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $paths as $path ) {
			$xml .= '<url><loc>' . htmlspecialchars( $base . $path, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</loc><lastmod>' . $mod . '</lastmod></url>' . "\n";
		}
		return $xml . '</urlset>' . "\n";
	}
}
