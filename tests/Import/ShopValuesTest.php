<?php
/**
 * Packages never overwrite what the shop owns (owner, 2026-11-30: stock and currency prices the
 * admin had changed came back after an update, and a purchase must lower the stock by itself).
 *
 * - stock[]: an entry without "expect" changes nothing; a product whose stock is not the expected
 *   one keeps it; the expected one is changed, and its earlier stock is recorded with "set".
 * - products[]: a SKU that exists keeps its price, stock and status; only its texts change.
 * - Pricing\Handover: a product the currency plugin has any setting for is never filled again
 *   from the old Gadgetim price (an emptied currency price stays empty).
 * - Admin\PackageStock: lists only products still at the stock a package set, and puts the
 *   earlier stock back.
 * - An order moved straight to Shipped lowers the stock, once.
 *
 * Writes temporary products and orders and deletes them afterwards. Run it on a scratch copy of
 * the site (the update-package test clone), not on a database that is shipped anywhere:
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php --path=<clone> --user=1 tests/Import/ShopValuesTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\Import\Admin\PackageStock;
use Gadgetim\Core\Import\Drop;
use Gadgetim\Core\Pricing\Handover;
use Gadgetim\Core\Pricing\Meta;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Integration tests (WooCommerce + database).
 */
final class ShopValuesTest extends TestCase {

	/** @var int[] */
	private array $products = [];

	/** @var int[] */
	private array $orders = [];

	protected function setUpSuite(): void {
		if ( ! function_exists( 'wc_get_product' ) ) {
			throw new RuntimeException( 'WooCommerce is not loaded.' );
		}
		if ( 'yes' !== get_option( 'woocommerce_manage_stock' ) ) {
			throw new RuntimeException( 'WooCommerce stock management is off on this site.' );
		}
		// The test orders must never e-mail anybody.
		add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
	}

	protected function tearDownSuite(): void {
		foreach ( $this->orders as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		foreach ( $this->products as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
		}
	}

	/**
	 * A simple product with a managed stock, or unmanaged when $qty is null.
	 */
	private function product( string $name, ?int $qty, string $status = 'instock' ): WC_Product_Simple {
		$p = new WC_Product_Simple();
		$p->set_name( $name );
		$p->set_sku( 'GTM-TEST-' . strtoupper( wp_generate_password( 8, false ) ) );
		$p->set_status( 'publish' );
		$p->set_regular_price( '1000000' );
		if ( null === $qty ) {
			$p->set_manage_stock( false );
			$p->set_stock_status( $status );
		} else {
			$p->set_manage_stock( true );
			$p->set_stock_quantity( $qty );
		}
		$this->products[] = (int) $p->save();
		return $p;
	}

	/**
	 * Stored stock, past every cache.
	 *
	 * @return array{manage:string,stock:string,status:string}
	 */
	private function stored( int $id ): array {
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		return [
			'manage' => (string) get_post_meta( $id, '_manage_stock', true ),
			'stock'  => (string) get_post_meta( $id, '_stock', true ),
			'status' => (string) get_post_meta( $id, '_stock_status', true ),
		];
	}

	public function test_stock_entry_without_expect_changes_nothing(): void {
		$p     = $this->product( 'stock no expect', 5 );
		$items = Drop::import_stock(
			[
				'id'       => $p->get_id(),
				'quantity' => 2,
			],
			'test.zip'
		);
		$this->assertCount( 1, $items );
		$this->assertTrue( isset( $items[0]['error'] ), 'an entry without expect is refused' );
		$this->assertSame( '5', $this->stored( $p->get_id() )['stock'] );
	}

	public function test_stock_entry_keeps_a_stock_the_shop_changed(): void {
		$p     = $this->product( 'stock changed by shop', 5 );
		$items = Drop::import_stock(
			[
				'id'       => $p->get_id(),
				'quantity' => 2,
				'expect'   => 'unmanaged',
			],
			'test.zip'
		);
		$this->assertSame( 'stock_kept', $items[0]['action'] ?? '' );
		$this->assertSame( '5', $this->stored( $p->get_id() )['stock'] );
		$this->assertSame( '', (string) get_post_meta( $p->get_id(), Drop::META_PREV_STOCK, true ), 'nothing recorded for a kept product' );

		$items = Drop::import_stock(
			[
				'id'       => $p->get_id(),
				'quantity' => 2,
				'expect'   => 3,
			],
			'test.zip'
		);
		$this->assertSame( 'stock_kept', $items[0]['action'] ?? '', 'a different expected quantity keeps it too' );
		$this->assertSame( '5', $this->stored( $p->get_id() )['stock'] );
	}

	public function test_stock_entry_changes_the_expected_stock(): void {
		$p     = $this->product( 'stock as expected', null, 'outofstock' );
		$items = Drop::import_stock(
			[
				'id'       => $p->get_id(),
				'quantity' => 2,
				'expect'   => 'unmanaged',
			],
			'test.zip'
		);
		$this->assertSame( 'stock', $items[0]['action'] ?? '' );
		$this->assertSame(
			[
				'manage' => 'yes',
				'stock'  => '2',
				'status' => 'instock',
			],
			$this->stored( $p->get_id() )
		);
		$prev = json_decode( (string) get_post_meta( $p->get_id(), Drop::META_PREV_STOCK, true ), true );
		$this->assertSame( 2, $prev['set'] ?? null, 'the quantity the package set is recorded' );
		$this->assertSame( 'outofstock', $prev['status'] ?? null );
	}

	public function test_existing_product_keeps_price_stock_and_status(): void {
		$sku   = 'GTM-TEST-' . strtoupper( wp_generate_password( 8, false ) );
		$entry = [
			'sku'   => $sku,
			'price' => [
				'currency' => 'IRT',
				'regular'  => '1500000',
			],
			'stock' => [ 'quantity' => 2 ],
			'fa'    => [
				'title'   => 'کالای آزمایشی',
				'content' => '<p>متن اول</p>',
			],
		];
		$none  = static fn( string $file ): ?string => null;
		$first = Drop::import_product( $entry, $none, 'test.zip' );
		$this->assertSame( 'created', $first['action'] ?? '' );
		$id               = (int) $first['id'];
		$this->products[] = $id;
		$this->assertSame( '2', $this->stored( $id )['stock'] );

		// The shop changes the stock, the price and the status in the dashboard.
		$p = wc_get_product( $id );
		$p->set_stock_quantity( 7 );
		$p->set_regular_price( '1800000' );
		$p->set_status( 'draft' );
		$p->save();

		$entry['price']['regular'] = '1200000';
		$entry['fa']['content']    = '<p>متن دوم</p>';
		$again                     = Drop::import_product( $entry, $none, 'test.zip' );
		$this->assertSame( 'product_texts', $again['action'] ?? '' );

		clean_post_cache( $id );
		$p = wc_get_product( $id );
		$this->assertSame( '7', $this->stored( $id )['stock'], 'stock kept' );
		$this->assertSame( '1800000', (string) $p->get_regular_price( 'edit' ), 'price kept' );
		$this->assertSame( 'draft', $p->get_status( 'edit' ), 'status kept' );
		$this->assertStringContains( 'متن دوم', $p->get_description( 'edit' ), 'texts still update' );
	}

	public function test_handover_never_refills_a_currency_price_the_plugin_has(): void {
		if ( ! Handover::active() ) {
			$this->assertTrue( true );
			return;
		}
		$emptied = $this->product( 'currency emptied by shop', 2 );
		$fresh   = $this->product( 'currency never handed over', 2 );
		foreach ( [ $emptied, $fresh ] as $p ) {
			update_post_meta( $p->get_id(), Meta::CURRENCY, 'AED' );
			update_post_meta( $p->get_id(), Meta::BASE_REGULAR, '100' );
		}
		// The shop switched currency pricing off and emptied the currency price on the product screen.
		update_post_meta( $emptied->get_id(), Handover::META['enabled'], 'no' );
		update_post_meta( $emptied->get_id(), Handover::META['regular'], '' );

		$result = Handover::copy();
		wp_cache_delete( $emptied->get_id(), 'post_meta' );
		wp_cache_delete( $fresh->get_id(), 'post_meta' );
		$this->assertSame( '', (string) get_post_meta( $emptied->get_id(), Handover::META['regular'], true ), 'an emptied currency price stays empty' );
		$this->assertSame( 'no', (string) get_post_meta( $emptied->get_id(), Handover::META['enabled'], true ), 'currency pricing stays off' );
		$copied  = '100' === (string) get_post_meta( $fresh->get_id(), Handover::META['regular'], true );
		$waiting = ( $result['waiting']['AED'] ?? 0 ) > 0;
		$this->assertTrue( $copied || $waiting, 'a product the plugin never had is still handed over (or waits for its rate)' );
	}

	public function test_package_stock_lists_and_puts_back(): void {
		$still   = $this->product( 'set by package, untouched', 2 );
		$changed = $this->product( 'set by package, changed since', 5 );
		foreach ( [ $still, $changed ] as $p ) {
			// A record as the 2026-11-28 package wrote it (no "set": the legacy quantity is 2).
			update_post_meta(
				$p->get_id(),
				Drop::META_PREV_STOCK,
				(string) wp_json_encode(
					[
						'manage'   => false,
						'quantity' => null,
						'status'   => 'outofstock',
						'package'  => 'stock-2026-11-28.zip',
						'time'     => time() - DAY_IN_SECONDS,
					]
				)
			);
		}
		$rows = PackageStock::rows();
		$this->assertTrue( isset( $rows[ $still->get_id() ] ), 'a product still at the package stock is listed' );
		$this->assertFalse( isset( $rows[ $changed->get_id() ] ), 'a product changed since is not listed' );

		$groups = PackageStock::groups(
			[
				[ 'id' => 1, 'package' => 'stock-a.zip', 'time' => 100 ],
				[ 'id' => 2, 'package' => 'stock-b.zip', 'time' => 200 ],
				[ 'id' => 3, 'package' => 'stock-a.zip', 'time' => 100 ],
			]
		);
		$this->assertSame( [ 'stock-b.zip', 'stock-a.zip' ], array_column( $groups, 'package' ), 'one group per package, the newest first' );
		$this->assertCount( 2, $groups[1]['rows'] );

		$result = PackageStock::restore( [ $still->get_id(), $changed->get_id() ] );
		$this->assertCount( 1, $result['done'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertSame( 'no', $this->stored( $still->get_id() )['manage'] );
		$this->assertSame( 'outofstock', $this->stored( $still->get_id() )['status'] );
		$this->assertSame( '5', $this->stored( $changed->get_id() )['stock'], 'the changed product keeps its stock' );
		$prev = json_decode( (string) get_post_meta( $still->get_id(), Drop::META_PREV_STOCK, true ), true );
		$this->assertTrue( ! empty( $prev['restored'] ), 'the record is marked as put back' );
		$this->assertFalse( isset( PackageStock::rows()[ $still->get_id() ] ), 'and is no longer listed' );
	}

	public function test_order_moved_to_shipped_lowers_stock_once(): void {
		$p     = $this->product( 'bought', 2 );
		$order = wc_create_order();
		$order->add_product( wc_get_product( $p->get_id() ), 1 );
		$order->calculate_totals();
		$order->save();
		$this->orders[] = (int) $order->get_id();

		$order->update_status( 'shipped' );
		$this->assertSame( '1', $this->stored( $p->get_id() )['stock'], 'Shipped from Pending lowers the stock' );

		$order = wc_get_order( $order->get_id() );
		$order->update_status( 'completed' );
		$this->assertSame( '1', $this->stored( $p->get_id() )['stock'], 'only once' );
	}
}

exit( ( new ShopValuesTest() )->run() );
