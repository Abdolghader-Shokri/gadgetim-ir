<?php
/**
 * Old-site addresses answered at plugin load (Catalog\LegacyUrls, 1.14.0): the early 301 for the old
 * theme's filter URLs, and /old-urls-sitemap.xml.
 *
 * - has_legacy_param: a dina_ parameter name anywhere in the query, nothing else;
 * - redirect_target: the site's scheme, host and port, then the request path without its query
 *   string and without a trailing /page/N/ (1.14.1); bytes outside printable ASCII percent-encoded,
 *   line breaks (raw, encoded or nested) and unsafe characters dropped, and never another host;
 * - list_paths: comments, blank lines, relative and non-ASCII lines skipped, duplicates removed;
 * - sitemap_xml: well-formed, every & escaped, the given lastmod, nothing for an empty list;
 * - the shipped list (data/old-urls.txt): LF only, ASCII, every line an old filter URL, and the
 *   whole list a valid sitemap;
 * - robots.txt (Seo\Robots) lets Google fetch the sitemap and every address in it, so the 301 is
 *   seen (Google's rule: the longest matching pattern wins, a tie goes to Allow).
 *
 * Reads only. Run it through WordPress like the other tests:
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php --path=<clone> tests/Catalog/LegacyUrlsTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\Catalog\LegacyUrls;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Unit tests (WordPress loaded for wp_parse_url and the plugin constants).
 */
final class LegacyUrlsTest extends TestCase {

	private string $tmp = '';

	protected function tearDownSuite(): void {
		if ( '' !== $this->tmp && is_file( $this->tmp ) ) {
			unlink( $this->tmp );
		}
	}

	public function test_has_legacy_param(): void {
		$this->assertTrue( LegacyUrls::has_legacy_param( [ 'dina_brand' ] ) );
		$this->assertTrue( LegacyUrls::has_legacy_param( [ 'orderby', 'stock_status', 'dina_brand' ] ), 'anywhere in the query' );
		$this->assertTrue( LegacyUrls::has_legacy_param( [ 'dina_color' ] ), 'any parameter of the old theme' );
		$this->assertFalse( LegacyUrls::has_legacy_param( [] ) );
		$this->assertFalse( LegacyUrls::has_legacy_param( [ 'orderby', 'filter_color', 'stock_status' ] ), 'WooCommerce filters stay' );
		$this->assertFalse( LegacyUrls::has_legacy_param( [ 'xdina_brand', 'brand' ] ), 'a prefix, not a substring' );
	}

	public function test_redirect_target(): void {
		$home    = 'https://gadgetim.ir';
		$encoded = '/product-category/%D8%B4%D8%A7%D8%B1%DA%98%D8%B1/';
		$this->assertSame( 'https://gadgetim.ir/shop/', LegacyUrls::redirect_target( '/shop/', $home ) );
		$this->assertSame( 'https://gadgetim.ir/shop/', LegacyUrls::redirect_target( '/shop/page/3/', $home . '/' ), 'home with a trailing slash' );

		// 1.14.1: the old theme paged the filtered list; page N of the unfiltered list is another page or a 404.
		$this->assertSame( 'https://gadgetim.ir/shop/', LegacyUrls::redirect_target( '/shop/page/7/', $home ), 'past the last page of the whole list' );
		$this->assertSame( 'https://gadgetim.ir/shop/', LegacyUrls::redirect_target( '/shop/page/12', $home ), 'without the trailing slash' );
		$this->assertSame( $home . $encoded, LegacyUrls::redirect_target( $encoded . 'page/2/', $home ), 'an encoded category' );
		$this->assertSame( $home . $encoded, LegacyUrls::redirect_target( '/product-category/شارژر/page/2/', $home ), 'a raw UTF-8 category' );
		$this->assertSame( 'http://127.0.0.1:8765/en/shop/', LegacyUrls::redirect_target( '/en/shop/page/2/', 'http://127.0.0.1:8765' ), 'language prefix kept, page dropped' );
		$this->assertSame( 'https://gadgetim.ir/', LegacyUrls::redirect_target( '/page/3/', $home ), 'a paged home' );
		$this->assertSame( 'https://gadgetim.ir/shop/page/', LegacyUrls::redirect_target( '/shop/page/', $home ), 'no number, nothing dropped' );
		$this->assertSame( 'https://gadgetim.ir/product/page-2/', LegacyUrls::redirect_target( '/product/page-2/', $home ), 'a slug that only looks like a page' );
		$this->assertSame( 'https://gadgetim.ir/page/3/shop/', LegacyUrls::redirect_target( '/page/3/shop/', $home ), 'only a trailing segment' );
		$this->assertSame( $home . $encoded, LegacyUrls::redirect_target( $encoded, $home ), 'an encoded path is kept as it is' );
		$this->assertSame( $home . $encoded, LegacyUrls::redirect_target( '/product-category/شارژر/', $home ), 'a raw UTF-8 path is encoded' );
		$this->assertSame( 'http://127.0.0.1:8765/en/shop/', LegacyUrls::redirect_target( '/en/shop/', 'http://127.0.0.1:8765' ), 'port and language prefix kept' );
		$this->assertSame( 'https://gadgetim.ir/', LegacyUrls::redirect_target( '', $home ) );
		$this->assertSame( 'https://gadgetim.ir/shop/Set-Cookie:%20x=1', LegacyUrls::redirect_target( "/shop/\r\nSet-Cookie: x=1", $home ), 'raw line breaks dropped' );
		$this->assertSame( 'https://gadgetim.ir/shop/Set-Cookie:x', LegacyUrls::redirect_target( '/shop/%0d%0ASet-Cookie:x', $home ), 'encoded line breaks dropped' );
		$this->assertSame( 'https://gadgetim.ir/shop/', LegacyUrls::redirect_target( '/shop/%0%0dd', $home ), 'a nested encoded line break dropped' );
		$this->assertSame( 'https://gadgetim.ir/shop/x', LegacyUrls::redirect_target( '/shop/<x>"\'{}|^`', $home ), 'unsafe characters dropped' );
		foreach ( [ '//evil.example/x', '/\\evil.example/x', 'evil.example/x', '/@evil.example' ] as $path ) {
			$target = LegacyUrls::redirect_target( $path, $home );
			$this->assertSame( 'gadgetim.ir', wp_parse_url( $target, PHP_URL_HOST ), 'never another host: ' . $path );
			$this->assertTrue( str_starts_with( $target, 'https://gadgetim.ir/' ), 'always under the site: ' . $target );
		}
	}

	public function test_list_paths(): void {
		$this->tmp = (string) tempnam( sys_get_temp_dir(), 'gadgetim-old-urls' );
		file_put_contents(
			$this->tmp,
			"# a comment\n\n/shop/?dina_brand=1\n/shop/?dina_brand=1\n/shop/?orderby=price&dina_brand=2\r\n"
			. "relative/?dina_brand=3\n/شارژر/?dina_brand=4\n/has space/?dina_brand=5\n  /trimmed/?dina_brand=6  \n"
		);
		$this->assertSame(
			[ '/shop/?dina_brand=1', '/shop/?orderby=price&dina_brand=2', '/trimmed/?dina_brand=6' ],
			LegacyUrls::list_paths( $this->tmp )
		);
		$this->assertSame( [], LegacyUrls::list_paths( $this->tmp . '-missing' ), 'no file, no list' );
	}

	public function test_sitemap_xml(): void {
		$this->assertSame( '', LegacyUrls::sitemap_xml( [], 'https://gadgetim.ir', '2026-11-22' ), 'nothing to list' );

		$xml = LegacyUrls::sitemap_xml( [ '/shop/?orderby=price&dina_brand=1', '/a/?dina_brand="<x>\'' ], 'https://gadgetim.ir/', '2026-11-22' );
		$this->assertStringContains( '<loc>https://gadgetim.ir/shop/?orderby=price&amp;dina_brand=1</loc><lastmod>2026-11-22</lastmod>', $xml );
		$doc = $this->parse( $xml );
		$this->assertSame( 'http://www.sitemaps.org/schemas/sitemap/0.9', $doc->documentElement->namespaceURI );
		$locs = $doc->getElementsByTagName( 'loc' );
		$this->assertSame( 2, $locs->length );
		$this->assertSame( 'https://gadgetim.ir/a/?dina_brand="<x>\'', $locs->item( 1 )->textContent, 'quotes and brackets escaped and read back' );
	}

	public function test_shipped_list(): void {
		$file = GADGETIM_CORE_DIR . LegacyUrls::LIST_FILE;
		$raw  = (string) file_get_contents( $file );
		$this->assertFalse( str_contains( $raw, "\r" ), 'LF line endings' );
		$this->assertSame( 0, preg_match( '/[^\x00-\x7F]/', $raw ), 'ASCII only (paths percent-encoded)' );
		$this->assertSame( 1, preg_match( '/^\d{4}-\d{2}-\d{2}$/', LegacyUrls::REDIRECT_LIVE_SINCE ) );

		$paths = LegacyUrls::list_paths( $file );
		$this->assertGreaterThan( 0, count( $paths ) );
		$paged = 0;
		foreach ( $paths as $path ) {
			parse_str( (string) wp_parse_url( $path, PHP_URL_QUERY ), $query );
			if ( ! LegacyUrls::has_legacy_param( array_map( 'strval', array_keys( $query ) ) ) ) {
				$this->fail( 'not an old filter URL: ' . $path );
			}
			$request = (string) wp_parse_url( $path, PHP_URL_PATH );
			$paged  += 1 === preg_match( '#/page/[0-9]+/?$#', $request ) ? 1 : 0;
			if ( 1 === preg_match( '#/page/[0-9]+/?$#', LegacyUrls::redirect_target( $request, 'https://gadgetim.ir' ) ) ) {
				$this->fail( 'lands on a paged list: ' . $path );
			}
		}
		$this->assertGreaterThan( 0, $paged, 'the list holds paged addresses, so the check above means something' );

		$xml = LegacyUrls::sitemap_xml( $paths, 'https://gadgetim.ir', LegacyUrls::REDIRECT_LIVE_SINCE );
		$this->assertSame( count( $paths ), $this->parse( $xml )->getElementsByTagName( 'url' )->length, 'one <url> per address' );
		$this->assertTrue( strlen( $xml ) < 50 * 1024 * 1024, 'under the 50 MB sitemap limit' );
	}

	public function test_robots_lets_google_fetch_them(): void {
		// The body WordPress serves: core's lines, then every robots_txt filter (WooCommerce, Seo\Robots).
		$body = (string) apply_filters( 'robots_txt', "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n", '1' );
		$this->assertStringContains( 'Allow: /*&dina_brand=', $body, 'Seo\Robots is hooked' );
		$rules = [];
		foreach ( explode( "\n", $body ) as $line ) {
			if ( preg_match( '/^(Allow|Disallow):\s*(\S+)/', trim( $line ), $m ) ) {
				$rules[] = [ 'Allow' === $m[1], $m[2] ];
			}
		}
		$this->assertNotEmpty( $rules, 'robots.txt has rules' );
		$paths = array_merge( [ LegacyUrls::SITEMAP_PATH ], LegacyUrls::list_paths( GADGETIM_CORE_DIR . LegacyUrls::LIST_FILE ) );
		foreach ( $paths as $path ) {
			if ( ! $this->robots_allows( $rules, $path ) ) {
				$this->fail( 'robots.txt blocks ' . $path );
			}
		}
		$this->assertFalse( $this->robots_allows( $rules, '/shop/?orderby=price&filter_color=white' ), 'the check itself sees a block' );
	}

	/**
	 * Google's matching: the longest matching pattern decides, a tie goes to Allow.
	 *
	 * @param array<int,array{0:bool,1:string}> $rules [ allow, pattern ] pairs.
	 */
	private function robots_allows( array $rules, string $path ): bool {
		$best = null;
		foreach ( $rules as [ $allow, $pattern ] ) {
			$regex = '#^' . str_replace( [ '\*', '\$' ], [ '.*', '$' ], preg_quote( $pattern, '#' ) ) . '#';
			if ( 1 !== preg_match( $regex, $path ) ) {
				continue;
			}
			$length = strlen( $pattern );
			if ( null === $best || $length > $best[1] || ( $length === $best[1] && $allow ) ) {
				$best = [ $allow, $length ];
			}
		}
		return null === $best || $best[0];
	}

	private function parse( string $xml ): DOMDocument {
		$doc = new DOMDocument();
		$old = libxml_use_internal_errors( true );
		$ok  = $doc->loadXML( $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $old );
		if ( ! $ok ) {
			$this->fail( 'not well-formed XML' );
		}
		return $doc;
	}
}

exit( ( new LegacyUrlsTest() )->run() );
