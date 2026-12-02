<?php
/**
 * Keeps the product addresses that Torob's official plugin queues on the Persian pages.
 *
 * Torob's plugin (products-extractor-for-woocommerce, 2.4.0) tells Torob which product changed:
 * when a price, stock status, name or image changes, it queues the product with the address
 * `$product->get_permalink()` gives at that moment, writes the queue on `shutdown` at priority 0
 * (QueueServices::flush_queued_products) and sends rows at least five minutes old. During an
 * /en/ or /ar/ request (an order from the English or Arabic version that takes a product out of
 * stock) that address is the English or Arabic page; on a scratch copy on 2026-12-02 the Arabic
 * request queued «/ar/product/شاحن-سامسونج-45-واط-…» for the Persian product. Torob would then
 * send its Persian buyers to the Arabic page.
 *
 * So right after that write, on a request in a secondary language, every queued address of a
 * secondary language is put back to the product's Persian address. Persian requests, and sites
 * without the Torob plugin, run nothing. The queue table has one row per product (at most the
 * number of products), so the check is one small query.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\I18n;

/**
 * Corrects language-prefixed product addresses in the Torob webhook queue.
 */
final class TorobUrls {

	/** Torob's queue table, without the table prefix. */
	public const TABLE = 'torob_pending_product_page_webhook_calls';

	/** A class of Torob's plugin that exists while the plugin is active. */
	public const TOROB_CLASS = 'Torob\ProductWebhook\WebhookQueueRepository';

	/**
	 * Hooks: right after Torob's own queue write.
	 */
	public static function register(): void {
		add_action( 'shutdown', [ self::class, 'on_shutdown' ], 1 );
	}

	/**
	 * shutdown (1): only on a secondary-language request and only when Torob's plugin is active.
	 */
	public static function on_shutdown(): void {
		if ( Languages::is_default() || ! class_exists( self::TOROB_CLASS ) ) {
			return;
		}
		self::fix_queue();
	}

	/**
	 * Puts queued addresses of a secondary language back to the product's Persian address.
	 *
	 * @return int How many rows were corrected.
	 */
	public static function fix_queue(): int {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$where = [];
		foreach ( Languages::secondary_codes() as $code ) {
			$prefix = Languages::prefix( $code );
			if ( '' !== $prefix ) {
				$where[] = $wpdb->prepare( 'page_url LIKE %s', '%/' . $wpdb->esc_like( $prefix ) . '/%' );
			}
		}
		if ( ! $where ) {
			return 0;
		}

		$suppress = $wpdb->suppress_errors( true );
		$rows     = $wpdb->get_results( "SELECT product_id, page_url FROM {$table} WHERE " . implode( ' OR ', $where ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- another plugin's table; the conditions are prepared above.
		$wpdb->suppress_errors( $suppress );

		$fixed = 0;
		foreach ( (array) $rows as $row ) {
			$id  = (int) $row->product_id;
			$url = (string) Languages::with_lang( Languages::DEFAULT, static fn (): string => (string) get_permalink( $id ) );
			if ( '' === $url || $url === (string) $row->page_url ) {
				continue;
			}
			if ( false !== $wpdb->update( $table, [ 'page_url' => $url ], [ 'product_id' => $id ], [ '%s' ], [ '%d' ] ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another plugin's table.
				++$fixed;
			}
		}
		return $fixed;
	}
}
