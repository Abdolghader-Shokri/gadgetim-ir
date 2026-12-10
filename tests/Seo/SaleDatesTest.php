<?php
/**
 * Seo\JsonLd::sale_dates(): offers name a sale period only as the shop set it. WooCommerce's
 * placeholder end date (31 December of next year) goes; a scheduled sale keeps its end and gets
 * its start as validFrom (Search Console, 2026-12-10: "Missing field validFrom (in offers)" on all
 * 60 merchant listings).
 *
 * Pure function, nothing is written: safe on Local.
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php tests/Seo/SaleDatesTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\Seo\JsonLd;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Offers shaped as WooCommerce 11.3 builds them (WC_Structured_Data::generate_product_data()).
 */
final class SaleDatesTest extends TestCase {

	private const PLACEHOLDER = '2027-12-31';

	private const START = '2026-12-10T00:00:00+03:30';

	/**
	 * A simple product on sale: the sale price first, then the regular price as ListPrice.
	 */
	private function simple_on_sale( string $sale_end ): array {
		return [
			[
				'@type'              => 'Offer',
				'priceSpecification' => [
					[
						'@type'         => 'UnitPriceSpecification',
						'price'         => '900000',
						'priceCurrency' => 'IRR',
						'validThrough'  => $sale_end,
					],
					[
						'@type'         => 'UnitPriceSpecification',
						'price'         => '1000000',
						'priceCurrency' => 'IRR',
						'validThrough'  => self::PLACEHOLDER,
						'priceType'     => 'https://schema.org/ListPrice',
					],
				],
				'priceValidUntil'    => $sale_end,
				'availability'       => 'https://schema.org/InStock',
			],
		];
	}

	public function test_placeholder_end_is_removed_everywhere(): void {
		$out   = JsonLd::sale_dates( $this->simple_on_sale( self::PLACEHOLDER ), '', self::PLACEHOLDER );
		$offer = $out[0];
		$this->assertFalse( isset( $offer['priceValidUntil'] ), 'no placeholder end on the offer' );
		$this->assertFalse( isset( $offer['validFrom'] ), 'no start without a schedule' );
		foreach ( $offer['priceSpecification'] as $spec ) {
			$this->assertFalse( isset( $spec['validThrough'] ), 'no placeholder end on a price specification' );
			$this->assertFalse( isset( $spec['validFrom'] ), 'no start on a price specification' );
		}
		$this->assertSame( '900000', $offer['priceSpecification'][0]['price'], 'prices are untouched' );
		$this->assertSame( 'https://schema.org/InStock', $offer['availability'], 'other fields are untouched' );
	}

	public function test_scheduled_sale_keeps_its_end_and_gets_its_start(): void {
		$out   = JsonLd::sale_dates( $this->simple_on_sale( '2026-12-20' ), self::START, self::PLACEHOLDER );
		$offer = $out[0];
		$this->assertSame( '2026-12-20', $offer['priceValidUntil'], 'the real end stays' );
		$this->assertSame( self::START, $offer['validFrom'], 'the offer gets the real start' );
		$sale = $offer['priceSpecification'][0];
		$list = $offer['priceSpecification'][1];
		$this->assertSame( '2026-12-20', $sale['validThrough'], 'the sale price keeps its end' );
		$this->assertSame( self::START, $sale['validFrom'], 'the sale price gets the start' );
		$this->assertFalse( isset( $list['validThrough'] ), 'the list price loses the placeholder' );
		$this->assertFalse( isset( $list['validFrom'] ), 'the list price gets no start' );
	}

	public function test_real_end_without_start_adds_nothing(): void {
		$out   = JsonLd::sale_dates( $this->simple_on_sale( '2026-12-20' ), '', self::PLACEHOLDER );
		$offer = $out[0];
		$this->assertSame( '2026-12-20', $offer['priceValidUntil'] );
		$this->assertSame( '2026-12-20', $offer['priceSpecification'][0]['validThrough'] );
		$this->assertFalse( isset( $offer['validFrom'] ), 'no start is invented' );
		$this->assertFalse( isset( $offer['priceSpecification'][0]['validFrom'] ) );
	}

	public function test_variable_product_range(): void {
		$offers = [
			[
				'@type'              => 'AggregateOffer',
				'lowPrice'           => '500000',
				'highPrice'          => '700000',
				'offerCount'         => 2,
				'priceSpecification' => [
					[
						'@type'         => 'UnitPriceSpecification',
						'priceType'     => 'https://schema.org/SalePrice',
						'price'         => '450000',
						'priceCurrency' => 'IRR',
						'validThrough'  => self::PLACEHOLDER,
					],
				],
				'priceValidUntil'    => self::PLACEHOLDER,
			],
		];
		$out = JsonLd::sale_dates( $offers, '', self::PLACEHOLDER );
		$this->assertFalse( isset( $out[0]['priceValidUntil'] ) );
		$this->assertFalse( isset( $out[0]['priceSpecification'][0]['validThrough'] ) );
		$this->assertSame( '450000', $out[0]['priceSpecification'][0]['price'] );
		$this->assertSame( 2, $out[0]['offerCount'] );
	}

	public function test_offers_without_dates_and_odd_shapes_are_untouched(): void {
		$plain = [
			[
				'@type'         => 'Offer',
				'price'         => '500000',
				'priceCurrency' => 'IRR',
			],
			'not an offer',
			[
				'@type'              => 'Offer',
				'priceSpecification' => [ 'not a specification' ],
			],
		];
		$this->assertSame( $plain, JsonLd::sale_dates( $plain, self::START, self::PLACEHOLDER ) );
		$this->assertSame( [], JsonLd::sale_dates( [], '', self::PLACEHOLDER ) );
	}

	public function test_placeholder_matches_woocommerce(): void {
		$end = JsonLd::placeholder_end();
		$this->assertTrue( 1 === preg_match( '/^\d{4}-12-31$/', $end ), 'Y-12-31' );
		$this->assertSame( gmdate( 'Y-12-31', time() + YEAR_IN_SECONDS ), $end, 'same expression as WooCommerce' );
	}
}

exit( ( new SaleDatesTest() )->run() );
