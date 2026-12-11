<?php
/**
 * Seo\JsonLd return policy (2026-12-11): the number of days comes from the return window the site
 * promises (trust.return_window), the organization gets the full policy and every offer a smaller
 * one; Support\LiteSpeed compares its recommended settings the way the plugin stores them.
 *
 * Pure functions plus a read of the settings, nothing is written: safe on Local.
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php tests/Seo/ReturnPolicyTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\Seo\JsonLd;
use Gadgetim\Core\Support\LiteSpeed;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Return policy markup and LiteSpeed settings comparison.
 */
final class ReturnPolicyTest extends TestCase {

	public function test_days_from_the_promise(): void {
		$this->assertSame( 7, JsonLd::return_days( '۷ روز ضمانت بازگشت کالا' ), 'Persian digits' );
		$this->assertSame( 7, JsonLd::return_days( '7-day return guarantee' ), 'Latin digits' );
		$this->assertSame( 14, JsonLd::return_days( '١٤ يومًا للإرجاع' ), 'Arabic-Indic digits' );
		$this->assertSame( 0, JsonLd::return_days( 'ضمانت بازگشت' ), 'no number, no policy' );
		$this->assertSame( 0, JsonLd::return_days( '' ) );
		$this->assertSame( 0, JsonLd::return_days( '1000 روز' ), 'more than a year is not a return window' );
	}

	public function test_policies(): void {
		$offer = JsonLd::return_policy( false );
		$store = JsonLd::return_policy( true );
		$this->assertNotEmpty( $offer, 'the default promise names 7 days' );
		$this->assertSame( 'MerchantReturnPolicy', $offer['@type'] );
		$this->assertSame( 'IR', $offer['applicableCountry'] );
		$this->assertSame( 'https://schema.org/MerchantReturnFiniteReturnWindow', $offer['returnPolicyCategory'] );
		$this->assertSame( 7, $offer['merchantReturnDays'] );
		$this->assertSame( 'https://schema.org/ReturnByMail', $offer['returnMethod'] );
		$this->assertFalse( isset( $offer['itemDefectReturnFees'] ), 'an offer carries the smaller set' );
		$this->assertSame( 'https://schema.org/FreeReturn', $store['itemDefectReturnFees'], 'a defective item comes back free' );
		$this->assertFalse( isset( $store['returnFees'] ), 'no fee amount is claimed for a return without a reason' );
	}

	public function test_offers_get_the_policy_once(): void {
		$policy = [ '@type' => 'MerchantReturnPolicy', 'merchantReturnDays' => 7 ];
		$offers = [
			[ '@type' => 'Offer', 'price' => '1' ],
			[ '@type' => 'Offer', 'hasMerchantReturnPolicy' => [ 'merchantReturnDays' => 30 ] ],
			'not an offer',
		];
		$out = JsonLd::with_return_policy( $offers, $policy );
		$this->assertSame( $policy, $out[0]['hasMerchantReturnPolicy'] );
		$this->assertSame( 30, $out[1]['hasMerchantReturnPolicy']['merchantReturnDays'], 'an offer that has a policy keeps it' );
		$this->assertSame( 'not an offer', $out[2] );
		$this->assertSame( $offers, JsonLd::with_return_policy( $offers, null ), 'no policy, no change' );
	}

	public function test_litespeed_comparison(): void {
		$stored = [
			'cache'               => 1,
			'cache-priv'          => false,
			'cache-commenter'     => 0,
			'cache-rest'          => '',
			'cache-page_login'    => false,
			'cache-mobile'        => false,
			'cache-ttl_pub'       => '36000',
			'cache-ttl_frontpage' => 3600,
			'cache-ttl_feed'      => 3600,
			'cache-ttl_status'    => [ '404 3600', '403 3600' ],
			'purge-upgrade'       => true,
			'purge-stale'         => false,
		];
		$this->assertSame( [], LiteSpeed::mismatch( static fn( string $id ) => $stored[ $id ] ?? null ), 'stored the way the plugin casts' );
		$defaults = [
			'cache'               => 1,
			'cache-priv'          => true,
			'cache-ttl_pub'       => 604800,
			'cache-ttl_status'    => "404 3600\n500 600",
			'purge-upgrade'       => false,
		];
		$got = LiteSpeed::mismatch( static fn( string $id ) => $defaults[ $id ] ?? $stored[ $id ] ?? null );
		$this->assertSame( [ 'cache-priv', 'cache-ttl_pub', 'cache-ttl_status', 'purge-upgrade' ], array_keys( $got ), 'the plugin defaults differ where the guide changes them' );
	}
}

exit( ( new ReturnPolicyTest() )->run() );
