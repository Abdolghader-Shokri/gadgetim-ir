<?php
/**
 * When the content of a product last changed, per language, and <lastmod> for it in the sitemaps.
 *
 * WordPress dates a product's sitemap entry by post_modified, and WooCommerce moves post_modified
 * on every save, even one that changes nothing ("record this save event"). Every rate change
 * re-saves every product (Pricing\Reprice), so on the live site all 131 product entries carried the
 * same minute (2026-12-02: 14:57:51 for all of them), whatever had really changed. Google uses
 * <lastmod> only while it is consistently accurate, and a date that moves for every product on
 * every rate change teaches it to ignore the dates of this site, including the category and brand
 * dates of Seo\TermModified. The daily-SEO rules of the owner (skill 2.0.0, 2026-12-02) say the
 * same: a price or stock change does not change lastmod.
 *
 * So a product is dated only when what a visitor reads or sees changes:
 * - Persian name, description or short description: compared on every post update;
 * - subtitle, specs, FAQ and guarantee text, per language (Catalog\ProductExtras), and the
 *   English or Arabic name, description and short description (I18n\PostTranslations): WordPress
 *   fires the meta hooks only when a value really changes;
 * - the main image, the gallery and the review count: every language;
 * - a translation that becomes published, and a new product: from that moment.
 * Price, sale price, stock and the view counter are not content here. Package text edits that
 * write the database directly (Import\Drop::import_product_text) date the product themselves.
 *
 * A product never changed since this was installed has no <lastmod>, rather than a made-up one.
 * On the upgrade that installs it, the products the last update packages wrote are dated from
 * those packages.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Seo;

use Gadgetim\Core\Catalog\ProductExtras;
use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\Import\Drop;
use WP_Post;

/**
 * Records content changes of products and dates their sitemap entries.
 */
final class ProductModified {

	/** Unix time of the last content change in the default language. */
	public const META = '_gtm_modified';

	public const POST_TYPE = 'product';

	/** Post fields that hold the default-language texts. */
	private const POST_FIELDS = [ 'post_title', 'post_content', 'post_excerpt' ];

	/** Meta shown in every language: a change dates them all. */
	private const SHARED_META = [ '_thumbnail_id', '_product_image_gallery', '_wc_review_count' ];

	/** Package result actions that wrote a product's content, for the backfill. */
	private const RESULT_ACTIONS = [ 'created', 'product_texts', 'text' ];

	/** @var array<string,array<int,int>> Change times per meta key, loaded once per request. */
	private static array $dates = [];

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'post_updated', [ self::class, 'on_post_updated' ], 10, 3 );
		add_action( 'wp_insert_post', [ self::class, 'on_insert' ], 10, 3 );
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ self::class, 'on_meta' ], 10, 4 );
		}
		add_filter( 'wp_sitemaps_posts_entry', [ self::class, 'sitemap_entry' ], 10, 3 );
		add_action( 'gadgetim_core_upgrade', [ self::class, 'backfill' ], 20, 0 );
	}

	/**
	 * The meta key that holds the change time of a language's content.
	 */
	public static function key( string $lang ): string {
		return Languages::DEFAULT === $lang ? self::META : self::META . '_' . sanitize_key( $lang );
	}

	/**
	 * Dates a product's content now (or at $time): one language, or every language.
	 *
	 * @param int         $post_id Product ID.
	 * @param string|null $lang    Language code; null for every language.
	 * @param int         $time    Unix time; 0 for now.
	 */
	public static function touch( int $post_id, ?string $lang = null, int $time = 0 ): void {
		if ( $post_id <= 0 ) {
			return;
		}
		$time  = $time > 0 ? $time : time();
		$langs = null === $lang ? Languages::codes() : [ $lang ];
		foreach ( $langs as $code ) {
			update_post_meta( $post_id, self::key( (string) $code ), $time );
		}
		self::$dates = [];
	}

	/**
	 * post_updated: dates the default language when its name, description or short description
	 * changed, and every language when the product is published.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $after   Post after the update.
	 * @param WP_Post $before  Post before the update.
	 */
	public static function on_post_updated( $post_id, $after, $before ): void {
		if ( ! $after instanceof WP_Post || ! $before instanceof WP_Post || self::POST_TYPE !== $after->post_type ) {
			return;
		}
		if ( 'publish' === $after->post_status && 'publish' !== $before->post_status ) {
			self::touch( (int) $post_id );
			return;
		}
		foreach ( self::POST_FIELDS as $field ) {
			if ( (string) $after->$field !== (string) $before->$field ) {
				self::touch( (int) $post_id, Languages::DEFAULT );
				return;
			}
		}
	}

	/**
	 * wp_insert_post: a new product is dated in every language.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @param bool    $update  Whether an existing post was updated.
	 */
	public static function on_insert( $post_id, $post, $update ): void {
		if ( $update || ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || 'auto-draft' === $post->post_status ) {
			return;
		}
		self::touch( (int) $post_id );
	}

	/**
	 * added/updated/deleted_post_meta: dates the language whose content meta changed.
	 * WordPress fires these only for a real change; the date keys themselves do not match.
	 *
	 * @param int|int[] $meta_id    Meta ID (IDs for a deletion).
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Meta value.
	 */
	public static function on_meta( $meta_id, $object_id, $meta_key, $meta_value = null ): void {
		if ( ! is_string( $meta_key ) || ! str_starts_with( $meta_key, '_' ) ) {
			return;
		}
		$lang = self::meta_language( $meta_key, $meta_value );
		if ( false === $lang || self::POST_TYPE !== get_post_type( (int) $object_id ) ) {
			return;
		}
		self::touch( (int) $object_id, $lang );
	}

	/**
	 * Which language a meta change dates: a code, null for every language, false for none.
	 *
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @return string|null|false
	 */
	public static function meta_language( string $meta_key, mixed $meta_value = null ): string|null|false {
		if ( in_array( $meta_key, self::SHARED_META, true ) ) {
			return null;
		}
		$extras = implode( '|', array_map( static fn ( string $key ): string => preg_quote( substr( $key, 5 ), '/' ), self::content_extras() ) );
		if ( preg_match( '/^_gtm_(?:' . $extras . ')$/', $meta_key ) ) {
			return Languages::DEFAULT;
		}
		if ( preg_match( '/^_gtm_(?:' . $extras . '|title|content|excerpt)_([a-z]{2})$/', $meta_key, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/^_gtm_status_([a-z]{2})$/', $meta_key, $m ) && 'published' === $meta_value ) {
			return $m[1];
		}
		return false;
	}

	/**
	 * Product extras that are content (not the SEO title and description, which only the
	 * search result shows).
	 *
	 * @return string[]
	 */
	private static function content_extras(): array {
		return [ ProductExtras::META_SUBTITLE, ProductExtras::META_SPECS, ProductExtras::META_FAQ, ProductExtras::META_GUARANTEE ];
	}

	/**
	 * wp_sitemaps_posts_entry: <lastmod> of a product from the change time of the sitemap's
	 * language; none when no change is recorded (the save time is not a change time).
	 *
	 * @param array   $entry     Sitemap entry (loc, lastmod).
	 * @param WP_Post $post      Post.
	 * @param string  $post_type Post type.
	 * @return array
	 */
	public static function sitemap_entry( $entry, $post, $post_type ): array {
		$entry = (array) $entry;
		if ( self::POST_TYPE !== (string) $post_type || ! $post instanceof WP_Post ) {
			return $entry;
		}
		$time = self::dates( self::key( Languages::current() ) )[ (int) $post->ID ] ?? 0;
		if ( $time > 0 ) {
			$entry['lastmod'] = wp_date( DATE_W3C, $time );
		} else {
			unset( $entry['lastmod'] );
		}
		return $entry;
	}

	/**
	 * Forgets the change times read in this request.
	 */
	public static function flush(): void {
		self::$dates = [];
	}

	/**
	 * Change times of all products for one meta key (one query per sitemap request).
	 *
	 * @return array<int,int> Post ID => Unix time.
	 */
	private static function dates( string $key ): array {
		if ( ! isset( self::$dates[ $key ] ) ) {
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one small read per sitemap request.
			$map  = [];
			foreach ( (array) $rows as $row ) {
				$map[ (int) $row->post_id ] = (int) $row->meta_value;
			}
			self::$dates[ $key ] = $map;
		}
		return self::$dates[ $key ];
	}

	/**
	 * gadgetim_core_upgrade: dates the products the last update packages wrote (the time each
	 * package was imported), where no date is recorded yet. Newer packages come first in the
	 * results, so a product written twice gets the later date. Older changes stay undated.
	 *
	 * @return int How many product dates were set.
	 */
	public static function backfill(): int {
		$dated = 0;
		foreach ( (array) get_option( Drop::RESULTS, [] ) as $result ) {
			if ( ! is_array( $result ) ) {
				continue;
			}
			$time = (int) ( $result['time'] ?? 0 );
			foreach ( (array) ( $result['items'] ?? [] ) as $item ) {
				$action = (string) ( $item['action'] ?? '' );
				$id     = (int) ( $item['id'] ?? 0 );
				if ( $time <= 0 || $id <= 0 || ! in_array( $action, self::RESULT_ACTIONS, true ) || self::POST_TYPE !== get_post_type( $id ) ) {
					continue;
				}
				$langs = Languages::codes();
				if ( 'text' === $action ) {
					$field = explode( '/', (string) ( $item['field'] ?? '' ) );
					$langs = isset( $field[1] ) && in_array( $field[1], Languages::codes(), true ) ? [ $field[1] ] : $langs;
				}
				foreach ( $langs as $lang ) {
					if ( (int) get_post_meta( $id, self::key( (string) $lang ), true ) > 0 ) {
						continue;
					}
					update_post_meta( $id, self::key( (string) $lang ), $time );
					++$dated;
				}
			}
		}
		self::$dates = [];
		return $dated;
	}
}
