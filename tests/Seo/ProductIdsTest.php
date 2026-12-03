<?php
/**
 * Model, MPN and GTIN in the product markup, from the specification table (2026-12-03), and the
 * old site's shop address redirected to the shop page.
 *
 * - ProductIds::from_rows: a model row gives model (and MPN when it is a code), the maker's code
 *   row gives MPN (not the shop's own GTM- codes), Persian prose and parenthetical notes are not a
 *   model, a barcode is used only with a valid check digit, outside the restricted ranges, and only
 *   when it is the table's single barcode;
 * - JsonLd::filter_product adds them for a genuine product and nothing for a copy;
 * - Redirects::old_shop_url maps /فروشگاه/ and its pages to the shop page and nothing else.
 *
 * Writes a temporary product and deletes it. Run it on a scratch copy of the site, never on Local:
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php --path=<clone> --user=1 tests/Seo/ProductIdsTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\Catalog\ProductExtras;
use Gadgetim\Core\Catalog\Redirects;
use Gadgetim\Core\Seo\JsonLd;
use Gadgetim\Core\Seo\ProductIds;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Unit and integration tests (WordPress + WooCommerce).
 */
final class ProductIdsTest extends TestCase {

	/** @var int[] */
	private array $products = [];

	protected function setUpSuite(): void {
		if ( false === strpos( (string) DB_NAME, 'bundletest' ) ) {
			throw new RuntimeException( 'Run this on the scratch copy (gadgetim_bundletest), not on Local.' );
		}
	}

	protected function tearDownSuite(): void {
		foreach ( $this->products as $id ) {
			wp_delete_post( $id, true );
		}
	}

	/** A valid GTIN-13 for a 12-digit body. */
	private function with_check_digit( string $body ): string {
		for ( $d = 0; $d <= 9; $d++ ) {
			if ( ProductIds::valid_check_digit( $body . $d ) ) {
				return $body . $d;
			}
		}
		throw new RuntimeException( 'no check digit' );
	}

	public function test_check_digit_and_restricted_ranges(): void {
		$this->assertTrue( ProductIds::valid_check_digit( '4006381333931' ), 'a known valid EAN-13' );
		$this->assertFalse( ProductIds::valid_check_digit( '4006381333932' ), 'a wrong check digit' );
		$this->assertSame( [ '4006381333931' ], ProductIds::gtins( 'EAN: 4006381333931' ) );
		$this->assertSame( [], ProductIds::gtins( 'GTIN: ' . $this->with_check_digit( '990490717710' ) ), 'a 990 number is a coupon range, not a product' );
		$this->assertSame( [], ProductIds::gtins( 'GTIN: ' . $this->with_check_digit( '201234567890' ) ), 'an in-store 2xx number' );
		$this->assertSame( [], ProductIds::gtins( 'GTIN: 0' . $this->with_check_digit( '99047813887' ) ), 'a UPC 99 coupon written as 13 digits' );
		$this->assertSame( [ '4006381333931' ], ProductIds::gtins( 'بارکد: ۴۰۰۶۳۸۱۳۳۳۹۳۱' ), 'Persian digits are read' );
	}

	public function test_codes(): void {
		foreach ( [ 'GL-TWS86', 'GC-200', 'K163', 'PDSTF7', 'PDWMDMIC', 'EP-T4511XBEGAE' ] as $code ) {
			$this->assertTrue( ProductIds::is_code( $code ), $code . ' is a code' );
		}
		foreach ( [ 'VIBRA', 'TUNE 730BT', 'Sonify', 'R50i NC', 'Ultra', 'ab-12' ] as $name ) {
			$this->assertFalse( ProductIds::is_code( $name ), $name . ' is not a code' );
		}
	}

	public function test_from_rows(): void {
		$one = $this->with_check_digit( '693510019551' );
		$ids = ProductIds::from_rows( [ [ 'برند', 'Green Lion' ], [ 'مدل', 'GL-TWS86' ], [ 'شناسه GTIN', $one ] ] );
		$this->assertSame( 'GL-TWS86', $ids['model'] ?? '' );
		$this->assertSame( 'GL-TWS86', $ids['mpn'] ?? '', 'a code-like model is also the MPN' );
		$this->assertSame( $one, $ids['gtin'] ?? '' );

		$ids = ProductIds::from_rows( [ [ 'مدل', 'TUNE 730BT' ], [ 'کد کالا', 'jblt730btblk' ] ] );
		$this->assertSame( 'TUNE 730BT', $ids['model'] ?? '' );
		$this->assertFalse( isset( $ids['mpn'] ), 'a lower-case code is not trusted' );

		$ids = ProductIds::from_rows( [ [ 'مدل', 'Sonify' ], [ 'کد کالا', 'PDSTBTSH9BK' ] ] );
		$this->assertSame( 'PDSTBTSH9BK', $ids['mpn'] ?? '', "the maker's code wins" );

		$ids = ProductIds::from_rows( [ [ 'مدل', 'EP-T4511' ], [ 'کد کالا', 'GTM-EPT4511-COPY' ] ] );
		$this->assertSame( 'EP-T4511', $ids['mpn'] ?? '', "the shop's own GTM- code is not an MPN" );

		$ids = ProductIds::from_rows( [ [ 'مدل', 'USB-A به USB-C' ], [ 'EAN نسخه مشکی', $one ], [ 'EAN نسخه سفید', $this->with_check_digit( '693510018818' ) ] ] );
		$this->assertSame( [], $ids, 'Persian prose is no model, and two barcodes cannot say which one the page is' );

		$ids = ProductIds::from_rows( [ [ 'مدل', 'PD-CBL0012 (کد نسخه مشکی: PD-CBL0012-BK)' ] ] );
		$this->assertSame( 'PD-CBL0012', $ids['model'] ?? '', 'the parenthetical note is dropped' );
	}

	public function test_markup_genuine_and_copy(): void {
		$product = new WC_Product_Simple();
		$product->set_name( 'کالای آزمون شناسه ' . wp_generate_password( 6, false ) );
		$product->set_status( 'publish' );
		$product->set_regular_price( '100000' );
		$id               = (int) $product->save();
		$this->products[] = $id;
		update_post_meta( $id, ProductExtras::META_SPECS, wp_slash( (string) wp_json_encode( [ [ 'مدل', 'GC-200' ], [ 'کد کالا', 'GNGC200BK' ] ], JSON_UNESCAPED_UNICODE ) ) );

		$markup = JsonLd::filter_product( [ '@type' => 'Product', 'name' => 'x', 'brand' => [ '@type' => 'Brand', 'name' => 'Green Lion' ] ], wc_get_product( $id ) );
		$this->assertSame( 'GC-200', $markup['model'] ?? '' );
		$this->assertSame( 'GNGC200BK', $markup['mpn'] ?? '' );

		$kept = JsonLd::filter_product( [ '@type' => 'Product', 'mpn' => 'FROM-WOO' ], wc_get_product( $id ) );
		$this->assertSame( 'FROM-WOO', $kept['mpn'] ?? '', "WooCommerce's own value stays" );

		update_post_meta( $id, ProductExtras::META_AUTHENTICITY, ProductExtras::COPY );
		$copy = JsonLd::filter_product( [ '@type' => 'Product', 'brand' => [ '@type' => 'Brand', 'name' => 'Green Lion' ] ], wc_get_product( $id ) );
		$this->assertFalse( isset( $copy['mpn'] ) || isset( $copy['model'] ) || isset( $copy['brand'] ), 'a copy carries no brand and no identifiers' );
	}

	public function test_old_shop_redirect(): void {
		$shop = (string) get_permalink( wc_get_page_id( 'shop' ) );
		$this->assertTrue( '' !== $shop, 'the shop page exists' );
		$this->assertSame( $shop, Redirects::old_shop_url( '/فروشگاه/' ) );
		$this->assertSame( $shop, Redirects::old_shop_url( '/فروشگاه/page/3/' ) );
		$this->assertSame( $shop, Redirects::old_shop_url( '/%D9%81%D8%B1%D9%88%D8%B4%DA%AF%D8%A7%D9%87/page/2' ), 'an encoded address' );
		$this->assertSame( '', Redirects::old_shop_url( '/فروشگاه-ها/' ) );
		$this->assertSame( '', Redirects::old_shop_url( '/shop/' ) );
	}
}

exit( ( new ProductIdsTest() )->run() );
