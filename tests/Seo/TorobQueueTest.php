<?php
/**
 * Torob's official plugin queues changed products with the address of the request's language; an
 * English or Arabic request queued the English or Arabic page (scratch test 2026-12-02).
 * I18n\TorobUrls puts such rows back to the product's Persian address after Torob's write.
 *
 * - a queued /ar/ and /en/ address becomes the Persian permalink; a Persian row stays as it is;
 * - on a Persian request nothing runs (the shutdown hook returns before any query);
 * - without the Torob plugin nothing runs.
 *
 * Needs the Torob plugin active on the copy (it skips with a note otherwise). Writes rows into
 * Torob's queue table and deletes them. Run it on a scratch copy of the site, never on Local:
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php --path=<clone> --user=1 tests/Seo/TorobQueueTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\I18n\TorobUrls;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Integration tests (WordPress + WooCommerce + the Torob plugin's table).
 */
final class TorobQueueTest extends TestCase {

	/** @var int[] */
	private array $ids = [];

	private string $table = '';

	protected function setUpSuite(): void {
		global $wpdb;
		if ( false === strpos( (string) DB_NAME, 'bundletest' ) ) {
			throw new RuntimeException( 'Run this on the scratch copy (gadgetim_bundletest), not on Local.' );
		}
		$this->table = $wpdb->prefix . TorobUrls::TABLE;
		$this->ids   = array_map( 'intval', get_posts( [ 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 3, 'fields' => 'ids' ] ) );
	}

	protected function tearDownSuite(): void {
		global $wpdb;
		foreach ( $this->ids as $id ) {
			$wpdb->delete( $this->table, [ 'product_id' => $id ] );
		}
		Languages::reset();
	}

	private function url( int $id, string $lang ): string {
		return (string) Languages::with_lang( $lang, static fn (): string => (string) get_permalink( $id ) );
	}

	private function queue( int $id, string $url ): void {
		global $wpdb;
		$wpdb->replace( $this->table, [ 'product_id' => $id, 'date_modified' => current_time( 'mysql', true ), 'page_url' => $url ] );
	}

	private function queued( int $id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT page_url FROM {$this->table} WHERE product_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function test_secondary_language_rows_become_persian(): void {
		if ( ! class_exists( TorobUrls::TOROB_CLASS ) ) {
			$this->out( '  (skipped: the Torob plugin is not active on this copy)' );
			return;
		}
		[ $a, $b, $c ] = $this->ids;
		$this->assertTrue( str_contains( $this->url( $a, 'ar' ), '/ar/' ), 'the Arabic permalink carries /ar/' );
		$this->queue( $a, $this->url( $a, 'ar' ) );
		$this->queue( $b, $this->url( $b, 'en' ) );
		$this->queue( $c, $this->url( $c, Languages::DEFAULT ) );

		$this->assertSame( 2, TorobUrls::fix_queue(), 'two rows corrected' );
		$this->assertSame( $this->url( $a, Languages::DEFAULT ), $this->queued( $a ), 'the Arabic row now has the Persian address' );
		$this->assertSame( $this->url( $b, Languages::DEFAULT ), $this->queued( $b ), 'the English row now has the Persian address' );
		$this->assertSame( $this->url( $c, Languages::DEFAULT ), $this->queued( $c ), 'the Persian row is unchanged' );
		$this->assertSame( 0, TorobUrls::fix_queue(), 'a second pass changes nothing' );
	}

	public function test_persian_request_runs_nothing(): void {
		if ( ! class_exists( TorobUrls::TOROB_CLASS ) ) {
			$this->out( '  (skipped: the Torob plugin is not active on this copy)' );
			return;
		}
		$id = $this->ids[0];
		$this->queue( $id, $this->url( $id, 'en' ) );
		Languages::force( Languages::DEFAULT );
		TorobUrls::on_shutdown();
		Languages::restore();
		$this->assertTrue( str_contains( $this->queued( $id ), '/en/' ), 'on a Persian request the hook does nothing' );

		Languages::force( 'en' );
		TorobUrls::on_shutdown();
		Languages::restore();
		$this->assertSame( $this->url( $id, Languages::DEFAULT ), $this->queued( $id ), 'on an English request the row is corrected' );
	}
}

exit( ( new TorobQueueTest() )->run() );
