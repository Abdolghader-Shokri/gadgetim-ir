<?php
/**
 * <lastmod> of products follows their content, not their saves (2026-12-02: every rate change
 * re-saved all 131 products, and all 131 sitemap entries carried the same minute).
 *
 * - ProductModified: a new product is dated in every language; a save that changes only the price
 *   or the stock keeps the date; a description change dates the default language only; an English
 *   translation dates English only; a new main image dates every language; the sitemap entry gets
 *   <lastmod> from the date of the current language, and none without a date; the backfill dates
 *   products from package results, per language for text edits.
 * - Drop::import_product_text dates the edited language, except for the SEO title and description.
 *
 * Writes temporary products and deletes them. Run it on a scratch copy of the site, never on Local
 * (post IDs on Local must stay in step with the live site):
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php --path=<clone> --user=1 tests/Seo/ProductDatesTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\Import\Drop;
use Gadgetim\Core\Seo\ProductModified;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Integration tests (WordPress + WooCommerce + database).
 */
final class ProductDatesTest extends TestCase {

	/** @var int[] */
	private array $products = [];

	private mixed $results_before = null;

	protected function setUpSuite(): void {
		if ( false === strpos( (string) DB_NAME, 'bundletest' ) ) {
			throw new RuntimeException( 'Run this on the scratch copy (gadgetim_bundletest), not on Local.' );
		}
		$this->results_before = get_option( Drop::RESULTS, null );
	}

	protected function tearDownSuite(): void {
		foreach ( $this->products as $id ) {
			wp_delete_post( $id, true );
		}
		if ( null === $this->results_before ) {
			delete_option( Drop::RESULTS );
		} else {
			update_option( Drop::RESULTS, $this->results_before, false );
		}
	}

	private function product( string $content = 'متن اول کالا' ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'کالای آزمون تاریخ ' . wp_generate_password( 6, false ) );
		$product->set_description( $content );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100000' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 2 );
		$id = (int) $product->save();
		if ( $id <= 0 ) {
			throw new RuntimeException( 'The test product was not saved.' );
		}
		$this->products[] = $id;
		return $id;
	}

	/** Sets the date of every language to $time. */
	private function date_all( int $id, int $time ): void {
		foreach ( Languages::codes() as $lang ) {
			update_post_meta( $id, ProductModified::key( $lang ), $time );
		}
	}

	private function date( int $id, string $lang ): int {
		return (int) get_post_meta( $id, ProductModified::key( $lang ), true );
	}

	public function test_new_product_is_dated_in_every_language(): void {
		$id = $this->product();
		foreach ( Languages::codes() as $lang ) {
			$this->assertGreaterThan( 0, $this->date( $id, $lang ), 'a new product is dated in ' . $lang );
		}
	}

	public function test_price_and_stock_saves_keep_the_date(): void {
		$id = $this->product();
		$this->date_all( $id, 1000 );

		$product = wc_get_product( $id );
		$product->save();
		$this->assertSame( 1000, $this->date( $id, Languages::DEFAULT ), 'a save that changes nothing keeps the date' );

		$product = wc_get_product( $id );
		$product->set_regular_price( '125000' );
		$product->save();
		$this->assertSame( 1000, $this->date( $id, Languages::DEFAULT ), 'a new price keeps the date' );

		wc_update_product_stock( wc_get_product( $id ), 1, 'set' );
		$this->assertSame( 1000, $this->date( $id, Languages::DEFAULT ), 'a new stock keeps the date' );
	}

	public function test_description_dates_the_default_language_only(): void {
		$id = $this->product();
		$this->date_all( $id, 1000 );
		$product = wc_get_product( $id );
		$product->set_description( 'متن دوم کالا' );
		$product->save();
		$this->assertGreaterThan( 1000, $this->date( $id, Languages::DEFAULT ), 'a new description moves the date' );
		foreach ( Languages::secondary_codes() as $lang ) {
			$this->assertSame( 1000, $this->date( $id, $lang ), 'the ' . $lang . ' date stays' );
		}
	}

	public function test_translation_dates_its_own_language(): void {
		$id = $this->product();
		$this->date_all( $id, 1000 );
		update_post_meta( $id, '_gtm_content_en', 'English product text' );
		$this->assertGreaterThan( 1000, $this->date( $id, 'en' ), 'the English date is set' );
		$this->assertSame( 1000, $this->date( $id, Languages::DEFAULT ), 'the Persian date stays' );

		$this->date_all( $id, 1000 );
		update_post_meta( $id, '_gtm_seo_title_en', 'Only the search result shows this' );
		$this->assertSame( 1000, $this->date( $id, 'en' ), 'an SEO title is not page content' );
	}

	public function test_main_image_dates_every_language(): void {
		$id = $this->product();
		$this->date_all( $id, 1000 );
		update_post_meta( $id, '_thumbnail_id', 999999 );
		foreach ( Languages::codes() as $lang ) {
			$this->assertGreaterThan( 1000, $this->date( $id, $lang ), 'a new image dates ' . $lang );
		}
	}

	public function test_meta_language(): void {
		$this->assertSame( Languages::DEFAULT, ProductModified::meta_language( '_gtm_specs' ) );
		$this->assertSame( 'ar', ProductModified::meta_language( '_gtm_subtitle_ar' ) );
		$this->assertSame( 'en', ProductModified::meta_language( '_gtm_status_en', 'published' ) );
		$this->assertFalse( ProductModified::meta_language( '_gtm_status_en', 'draft' ), 'a draft translation is not shown' );
		$this->assertSame( null, ProductModified::meta_language( '_product_image_gallery' ), 'the gallery is every language' );
		foreach ( [ '_price', '_regular_price', '_stock', '_stock_status', '_gtm_views', '_gtm_seo_desc', '_gtm_seo_title_en', '_gtm_modified_en', '_gtm_short_title' ] as $key ) {
			$this->assertFalse( ProductModified::meta_language( $key ), $key . ' is not content' );
		}
	}

	public function test_sitemap_entry(): void {
		$id   = $this->product();
		$post = get_post( $id );
		$this->date_all( $id, 1796100000 );
		ProductModified::flush();
		$entry = ProductModified::sitemap_entry( [ 'loc' => 'https://example.test/', 'lastmod' => 'save time' ], $post, 'product' );
		$this->assertSame( wp_date( DATE_W3C, 1796100000 ), $entry['lastmod'] ?? '', 'lastmod from the content date' );

		delete_post_meta( $id, ProductModified::META );
		ProductModified::flush();
		$entry = ProductModified::sitemap_entry( [ 'loc' => 'https://example.test/', 'lastmod' => 'save time' ], $post, 'product' );
		$this->assertFalse( isset( $entry['lastmod'] ), 'no date recorded: no lastmod' );

		$page  = ProductModified::sitemap_entry( [ 'loc' => 'https://example.test/', 'lastmod' => 'page time' ], $post, 'page' );
		$this->assertSame( 'page time', $page['lastmod'] ?? '', 'other post types untouched' );
	}

	public function test_backfill_from_package_results(): void {
		$whole = $this->product();
		$text  = $this->product();
		foreach ( [ $whole, $text ] as $id ) {
			foreach ( Languages::codes() as $lang ) {
				delete_post_meta( $id, ProductModified::key( $lang ) );
			}
		}
		update_option(
			Drop::RESULTS,
			[
				[
					'package' => 'content-newer.zip',
					'time'    => 1795500000,
					'items'   => [
						[
							'id'     => $text,
							'action' => 'text',
							'field'  => 'specs/en',
						],
					],
				],
				[
					'package' => 'content-older.zip',
					'time'    => 1795000000,
					'items'   => [
						[
							'id'     => $whole,
							'action' => 'product_texts',
						],
						[
							'id'     => $text,
							'action' => 'text',
							'field'  => 'specs/en',
						],
					],
				],
			],
			false
		);
		$this->assertGreaterThan( 0, ProductModified::backfill() );
		foreach ( Languages::codes() as $lang ) {
			$this->assertSame( 1795000000, $this->date( $whole, $lang ), 'a rewritten product is dated in ' . $lang );
		}
		$this->assertSame( 1795500000, $this->date( $text, 'en' ), 'the newer package wins' );
		$this->assertSame( 0, $this->date( $text, Languages::DEFAULT ), 'an English edit does not date Persian' );
		$this->assertSame( 0, ProductModified::backfill(), 'a second run changes nothing' );
	}

	public function test_package_text_edit_dates_its_language(): void {
		$id = $this->product( 'متن آزمون الف برای بسته' );
		$this->date_all( $id, 1000 );
		$result = Drop::import_product_text(
			[
				'id'      => $id,
				'field'   => 'content',
				'lang'    => Languages::DEFAULT,
				'find'    => 'الف',
				'replace' => 'ب',
				'count'   => 1,
			],
			'content-test.zip'
		);
		$this->assertSame( 'text', $result['action'] ?? ( $result['error'] ?? '' ), 'the edit applied' );
		$this->assertGreaterThan( 1000, $this->date( $id, Languages::DEFAULT ), 'a package text edit dates the product' );
		$this->assertSame( 1000, $this->date( $id, 'en' ), 'other languages stay' );

		update_post_meta( $id, '_gtm_seo_desc', 'توضیح جست‌وجوی اول' );
		$this->date_all( $id, 1000 );
		Drop::import_product_text(
			[
				'id'      => $id,
				'field'   => 'seo_desc',
				'lang'    => Languages::DEFAULT,
				'find'    => 'اول',
				'replace' => 'دوم',
				'count'   => 1,
			],
			'content-test.zip'
		);
		$this->assertSame( 1000, $this->date( $id, Languages::DEFAULT ), 'an SEO description edit keeps the date' );
	}
}

exit( ( new ProductDatesTest() )->run() );
