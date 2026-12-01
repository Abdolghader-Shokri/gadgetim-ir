<?php
/**
 * Search Console / Bing verification tags and <lastmod> for category and brand sitemaps
 * (2026-12-01: no Search Console data in three weeks of daily SEO work, and the category sitemap
 * had no <lastmod> while Google still showed old titles for some categories).
 *
 * - Verification::sanitize_google / sanitize_bing: a pasted tag becomes its code, a bare code stays,
 *   anything else is dropped (also the other engine's tag).
 * - TermModified: a name or description change dates the term; a save that changes nothing does
 *   not; an English description change dates the English sitemap only; the sitemap entry carries
 *   <lastmod> for the current language; the backfill dates terms from package results.
 *
 * Writes temporary terms and deletes them. Run it on a scratch copy of the site, never on Local
 * (term IDs on Local must stay in step with the live site):
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php --path=<clone> --user=1 tests/Seo/SearchSignalsTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\Import\Drop;
use Gadgetim\Core\Seo\TermModified;
use Gadgetim\Core\Seo\Verification;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Integration tests (WordPress + database).
 */
final class SearchSignalsTest extends TestCase {

	/** @var int[] */
	private array $terms = [];

	private mixed $results_before = null;

	protected function setUpSuite(): void {
		if ( false === strpos( (string) DB_NAME, 'bundletest' ) ) {
			throw new RuntimeException( 'Run this on the scratch copy (gadgetim_bundletest), not on Local.' );
		}
		$this->results_before = get_option( Drop::RESULTS, null );
	}

	protected function tearDownSuite(): void {
		foreach ( $this->terms as $id ) {
			wp_delete_term( $id, 'product_cat' );
		}
		if ( null === $this->results_before ) {
			delete_option( Drop::RESULTS );
		} else {
			update_option( Drop::RESULTS, $this->results_before, false );
		}
	}

	private function term( string $name ): int {
		$made = wp_insert_term( $name . ' ' . wp_generate_password( 6, false ), 'product_cat', [ 'description' => 'متن اول' ] );
		if ( is_wp_error( $made ) ) {
			throw new RuntimeException( $made->get_error_message() );
		}
		$this->terms[] = (int) $made['term_id'];
		return (int) $made['term_id'];
	}

	public function test_google_codes(): void {
		$code = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-abcde';
		$this->assertSame( $code, Verification::sanitize_google( '<meta name="google-site-verification" content="' . $code . '" />' ), 'a pasted tag becomes its code' );
		$this->assertSame( $code, Verification::sanitize_google( '  ' . $code . ' ' ), 'a bare code stays' );
		$this->assertSame( '', Verification::sanitize_google( '<meta name="msvalidate.01" content="0123456789ABCDEF0123456789ABCDEF" />' ), 'the Bing tag is not a Google code' );
		$this->assertSame( '', Verification::sanitize_google( '<script>alert(1)</script>' ) );
		$this->assertSame( '', Verification::sanitize_google( 'short' ) );
	}

	public function test_bing_codes(): void {
		$this->assertSame( '0123456789ABCDEF0123456789ABCDEF', Verification::sanitize_bing( '<meta name="msvalidate.01" content="0123456789abcdef0123456789abcdef" />' ) );
		$this->assertSame( '0123456789ABCDEF0123456789ABCDEF', Verification::sanitize_bing( '0123456789abcdef0123456789abcdef' ) );
		$this->assertSame( '', Verification::sanitize_bing( 'not-a-code' ) );
	}

	public function test_term_dated_only_when_its_text_changes(): void {
		$id = $this->term( 'آزمون تاریخ' );
		$t1 = (int) get_term_meta( $id, TermModified::META, true );
		$this->assertGreaterThan( 0, $t1, 'a new term is dated' );

		update_term_meta( $id, TermModified::META, 1000 );
		wp_update_term( $id, 'product_cat', [ 'description' => 'متن اول' ] );
		$this->assertSame( 1000, (int) get_term_meta( $id, TermModified::META, true ), 'a save that changes nothing keeps the date' );

		wp_update_term( $id, 'product_cat', [ 'description' => 'متن دوم' ] );
		$this->assertGreaterThan( 1000, (int) get_term_meta( $id, TermModified::META, true ), 'a new description moves the date' );
	}

	public function test_translation_dates_its_own_language(): void {
		$id = $this->term( 'آزمون ترجمه' );
		update_term_meta( $id, TermModified::META, 1000 );
		update_term_meta( $id, '_gtm_desc_en', 'English text' );
		$this->assertGreaterThan( 1000, (int) get_term_meta( $id, TermModified::key( 'en' ), true ), 'the English date is set' );
		$this->assertSame( 1000, (int) get_term_meta( $id, TermModified::META, true ), 'the Persian date stays' );
	}

	public function test_sitemap_entry_gets_lastmod(): void {
		$id = $this->term( 'آزمون نقشه' );
		update_term_meta( $id, TermModified::META, 1796100000 );
		$entry = TermModified::sitemap_entry( [ 'loc' => 'https://example.test/' ], $id, 'product_cat' );
		$this->assertSame( gmdate( DATE_W3C, 1796100000 ), $entry['lastmod'] ?? '', 'lastmod in W3C format' );
		$none = TermModified::sitemap_entry( [ 'loc' => 'https://example.test/' ], $id, 'pa_color' );
		$this->assertFalse( isset( $none['lastmod'] ), 'other taxonomies untouched' );
	}

	public function test_backfill_from_package_results(): void {
		$id = $this->term( 'آزمون پیشینه' );
		delete_term_meta( $id, TermModified::META );
		update_option(
			Drop::RESULTS,
			[
				[
					'package' => 'content-test.zip',
					'time'    => 1795000000,
					'items'   => [
						[
							'id'     => $id,
							'action' => 'term',
						],
					],
				],
			],
			false
		);
		$this->assertGreaterThan( 0, TermModified::backfill() );
		$this->assertSame( 1795000000, (int) get_term_meta( $id, TermModified::META, true ), 'dated from the package' );
		$this->assertSame( 0, TermModified::backfill(), 'a second run changes nothing' );
	}
}

exit( ( new SearchSignalsTest() )->run() );
