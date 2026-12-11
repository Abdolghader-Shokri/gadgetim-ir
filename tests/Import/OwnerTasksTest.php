<?php
/**
 * Import\OwnerTasks (2026-12-11): the owner's own tasks carried by a content package. Every entry is
 * guarded: a setting only where it still has the expected value, a category only added, a name only
 * where it is still the expected one, a page text only where it is found the expected number of
 * times, and a package entry about a product, term or page at an ID whose slug differs is refused.
 *
 * Writes settings, categories, a term name and a page: run it on a scratch copy, never on Local.
 *
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php --path=<clone> --user=1 tests/Import/OwnerTasksTest.php
 *
 * @package Gadgetim\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/Pricing/bootstrap.php';

use Gadgetim\Core\I18n\PostTranslations;
use Gadgetim\Core\Import\OwnerTasks;
use Gadgetim\Core\Settings\Settings;
use Gadgetim\Tests\Pricing\TestCase;

/**
 * Integration tests (WordPress + WooCommerce + database of the scratch copy).
 */
final class OwnerTasksTest extends TestCase {

	private const PRODUCT = 840;

	private const PRODUCT_SLUG = 'پایه-نگهدارنده-گوشی-مگسیف-اصل-و-اورج';

	private const PAGE = 850;

	protected function setUpSuite(): void {
		if ( false === strpos( (string) DB_NAME, 'bundletest' ) ) {
			throw new RuntimeException( 'Run this on the scratch copy (gadgetim_bundletest), not on Local.' );
		}
	}

	public function test_scalar_setting_is_guarded(): void {
		$entry = [ 'key' => 'seo.verify_google', 'expect' => '', 'value' => 'Rn7AfQVwmi0BgdR0Mt-3EN3rQkHaPRXiG7_5fgnLBkE' ];
		$this->assertSame( 'setting', OwnerTasks::import_setting( $entry )['action'] ?? '', 'empty, so it is set' );
		$this->assertSame( 'Rn7AfQVwmi0BgdR0Mt-3EN3rQkHaPRXiG7_5fgnLBkE', Settings::get( 'seo.verify_google' ) );
		$this->assertSame( 'setting_same', OwnerTasks::import_setting( $entry )['action'] ?? '', 'a second time changes nothing' );
		$other = [ 'key' => 'seo.verify_google', 'expect' => '', 'value' => 'another-code-0123456789' ];
		$this->assertSame( 'setting_kept', OwnerTasks::import_setting( $other )['action'] ?? '', 'a value set since is kept' );
		$this->assertSame( 'Rn7AfQVwmi0BgdR0Mt-3EN3rQkHaPRXiG7_5fgnLBkE', Settings::get( 'seo.verify_google' ) );
		$this->assertTrue( isset( OwnerTasks::import_setting( [ 'key' => 'contact.phone', 'expect' => '', 'value' => '1' ] )['error'] ), 'not on the allow-list' );
		$this->assertTrue( isset( OwnerTasks::import_setting( [ 'key' => 'contact.instagram', 'value' => 'x' ] )['error'] ), '"expect" is required' );
	}

	public function test_list_line_is_swapped_where_it_is(): void {
		$entry = [
			'key'          => 'trust.badges',
			'replace_item' => [
				'fa' => [ 'پشتیبانی واتساپ و تلگرام', 'پشتیبانی واتساپ' ],
				'en' => [ 'WhatsApp and Telegram support', 'WhatsApp support' ],
				'ar' => [ 'دعم عبر واتساب وتيليجرام', 'دعم عبر واتساب' ],
			],
		];
		$before = Settings::get( 'trust.badges' );
		$this->assertSame( 'setting', OwnerTasks::import_setting( $entry )['action'] ?? '' );
		$after = Settings::get( 'trust.badges' );
		$this->assertSame( 'پشتیبانی واتساپ', $after['fa'][3] );
		$this->assertSame( 'WhatsApp support', $after['en'][3] );
		$this->assertSame( 'دعم عبر واتساب', $after['ar'][3] );
		$this->assertSame( $before['fa'][0], $after['fa'][0], 'the other lines stay' );
		$this->assertSame( 'setting_kept', OwnerTasks::import_setting( $entry )['action'] ?? '', 'the old line is gone, so nothing more' );
	}

	public function test_category_is_only_added(): void {
		$before = wp_get_object_terms( self::PRODUCT, 'product_cat', [ 'fields' => 'ids' ] );
		$wrong  = OwnerTasks::import_product_cats( [ 'id' => self::PRODUCT, 'slug' => 'another-product', 'add' => [ 'پایه-نگهدارنده-گوشی' ] ] );
		$this->assertTrue( isset( $wrong['error'] ), 'a different slug at this ID is refused' );
		$entry = [ 'id' => self::PRODUCT, 'slug' => self::PRODUCT_SLUG, 'add' => [ 'پایه-نگهدارنده-گوشی' ] ];
		$this->assertSame( 'categories', OwnerTasks::import_product_cats( $entry )['action'] ?? '' );
		$after = wp_get_object_terms( self::PRODUCT, 'product_cat', [ 'fields' => 'ids' ] );
		$this->assertSame( count( $before ) + 1, count( $after ), 'one category more' );
		foreach ( $before as $id ) {
			$this->assertContains( $id, $after, 'no category is removed' );
		}
		$this->assertSame( 'categories_same', OwnerTasks::import_product_cats( $entry )['action'] ?? '' );
		$this->assertTrue( isset( OwnerTasks::import_product_cats( [ 'id' => self::PRODUCT, 'slug' => self::PRODUCT_SLUG, 'add' => [ 'no-such-category' ] ] )['error'] ) );
	}

	public function test_term_name_is_guarded(): void {
		$entry = [ 'taxonomy' => 'product_cat', 'id' => 112, 'slug' => 'مسواک-برقی', 'expect' => 'مسواک برقی', 'name' => 'واترجت دندان و مسواک برقی' ];
		$this->assertSame( 'term_name', OwnerTasks::import_term_name( $entry )['action'] ?? '' );
		$term = get_term( 112, 'product_cat' );
		$this->assertSame( 'واترجت دندان و مسواک برقی', $term->name );
		$this->assertSame( 'مسواک-برقی', rawurldecode( $term->slug ), 'the address stays' );
		$this->assertSame( 'term_name_same', OwnerTasks::import_term_name( $entry )['action'] ?? '' );
		$other = [ 'expect' => 'میکروفون', 'name' => 'نام دیگر' ] + $entry;
		$this->assertSame( 'term_name_kept', OwnerTasks::import_term_name( $other )['action'] ?? '', 'a name changed since is kept' );
		$this->assertTrue( isset( OwnerTasks::import_term_name( [ 'slug' => 'another' ] + $entry )['error'] ) );
		$this->assertTrue( isset( OwnerTasks::import_term_name( [ 'taxonomy' => 'category' ] + $entry )['error'] ) );
	}

	public function test_page_text_in_three_languages(): void {
		$rows = [
			'fa' => [ 'مشتری می‌تواند طبق شرایط اعلام‌شده در سایت درخواست بررسی و مرجوعی ثبت کند.', 'مشتری می‌تواند تا ۷ روز کاری پس از تحویل، درخواست بررسی و مرجوعی ثبت کند.' ],
			'en' => [ 'the customer may request a review and return in accordance with the conditions stated on the site.', 'the customer may request a review and return within 7 working days of delivery.' ],
			'ar' => [ 'يمكن للعميل تقديم طلب فحص وإرجاع وفق الشروط المعلنة على الموقع.', 'يمكن للعميل تقديم طلب فحص وإرجاع خلال ٧ أيام عمل من التسليم.' ],
		];
		foreach ( $rows as $lang => [ $find, $repl ] ) {
			$entry = [ 'id' => self::PAGE, 'slug' => 'شرایط-و-قوانین', 'lang' => $lang, 'find' => $find, 'replace' => $repl, 'count' => 1 ];
			$this->assertSame( 'page_text', OwnerTasks::import_page_text( $entry )['action'] ?? '', $lang );
			$now = 'fa' === $lang ? (string) get_post_field( 'post_content', self::PAGE, 'raw' ) : PostTranslations::raw( self::PAGE, 'content', $lang );
			$this->assertStringContains( $repl, $now, $lang . ' holds the new text' );
			$this->assertStringNotContains( $find, $now, $lang . ' no longer holds the old one' );
			$this->assertSame( 'page_text_same', OwnerTasks::import_page_text( $entry )['action'] ?? '', $lang . ' a second time' );
		}
		$this->assertTrue( isset( OwnerTasks::import_page_text( [ 'id' => self::PAGE, 'slug' => 'another', 'lang' => 'fa', 'find' => 'x', 'replace' => 'y' ] )['error'] ) );
		$this->assertTrue( isset( OwnerTasks::import_page_text( [ 'id' => self::PAGE, 'slug' => 'شرایط-و-قوانین', 'lang' => 'fa', 'find' => 'no such text', 'replace' => 'y' ] )['error'] ), 'a text that is not there changes nothing' );
	}

	public function test_plugin_allow_list(): void {
		$this->assertTrue( isset( OwnerTasks::import_plugin( [ 'slug' => 'hello-dolly' ], static fn(): string => '' )['error'] ) );
		$bad = OwnerTasks::import_plugin( [ 'slug' => 'litespeed-cache', 'file' => 'x.zip', 'sha256' => str_repeat( '0', 64 ), 'version' => '7.9.4' ], static fn(): string => 'not a zip' );
		if ( is_dir( WP_PLUGIN_DIR . '/litespeed-cache' ) ) {
			$this->assertSame( 'plugin_present', $bad['action'] ?? '', 'an installed plugin is left as the site has it' );
		} else {
			$this->assertTrue( isset( $bad['error'] ), 'a file whose SHA-256 does not match is refused' );
		}
	}
}

exit( ( new OwnerTasksTest() )->run() );
