<?php
/**
 * When the text of a product category or brand last changed, per language, and <lastmod> for it in
 * the sitemaps.
 *
 * WordPress keeps no modification time for terms, so the category and brand sitemaps had no
 * <lastmod> at all (live, 2026-12-01: 51 category URLs, none with a date), while the product and
 * page sitemaps had one. The category and brand introductions are where most of the daily SEO work
 * goes, and Google still showed the old site's title for some of them three weeks after the move
 * («هدفون – گجتیم | Gadgetim | فروشگاه انواع گجت های خاص و جذاب»): nothing told it which ones
 * had changed. Google uses <lastmod> to decide what to fetch again, but only while the dates are
 * accurate, so a date is written only when the text really changes:
 * - Persian name or description: on every term save, compared with a fingerprint of the two, so a
 *   save that changes nothing (or only the product count) moves no date;
 * - English or Arabic name or description (I18n\TermTranslations meta): WordPress fires the meta
 *   hooks only when the value changes.
 * A term never changed since this was installed has no <lastmod>, rather than a made-up one. On the
 * upgrade that installs it, the terms the last update packages wrote are dated from those packages.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Seo;

use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\Import\Drop;
use WP_Term;

/**
 * Records text changes of categories and brands and dates their sitemap entries.
 */
final class TermModified {

	/** Unix time of the last change of the Persian name or description. */
	public const META = '_gtm_modified';

	/** Fingerprint of the Persian name and description at that time. */
	public const META_HASH = '_gtm_modified_hash';

	/** Taxonomies whose archives are in the sitemaps. */
	public const TAXONOMIES = [ 'product_cat', 'product_brand' ];

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'created_term', [ self::class, 'on_term_saved' ], 10, 3 );
		add_action( 'edited_term', [ self::class, 'on_term_saved' ], 10, 3 );
		foreach ( [ 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ] as $hook ) {
			add_action( $hook, [ self::class, 'on_term_meta' ], 10, 3 );
		}
		add_filter( 'wp_sitemaps_taxonomies_entry', [ self::class, 'sitemap_entry' ], 10, 3 );
		add_action( 'gadgetim_core_upgrade', [ self::class, 'backfill' ], 20, 0 );
	}

	/**
	 * The meta key that holds the change time of a language's texts.
	 */
	public static function key( string $lang ): string {
		return Languages::DEFAULT === $lang ? self::META : self::META . '_' . sanitize_key( $lang );
	}

	/**
	 * Fingerprint of a term's Persian name and description.
	 */
	public static function fingerprint( WP_Term $term ): string {
		return md5( $term->name . "\n" . $term->description );
	}

	/**
	 * created_term / edited_term: dates the Persian texts when the name or description changed.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function on_term_saved( $term_id, $tt_id, $taxonomy ): void {
		if ( ! in_array( (string) $taxonomy, self::TAXONOMIES, true ) ) {
			return;
		}
		$term = get_term( (int) $term_id, (string) $taxonomy );
		if ( ! $term instanceof WP_Term ) {
			return;
		}
		$hash = self::fingerprint( $term );
		if ( (string) get_term_meta( (int) $term_id, self::META_HASH, true ) === $hash ) {
			return;
		}
		update_term_meta( (int) $term_id, self::META_HASH, $hash );
		update_term_meta( (int) $term_id, self::META, time() );
	}

	/**
	 * added/updated/deleted_term_meta: dates a translation when its name or description changed.
	 * WordPress fires these only for a real change; the date keys themselves do not match.
	 *
	 * @param int|int[] $meta_id   Meta ID (IDs for a deletion).
	 * @param int       $object_id Term ID.
	 * @param string    $meta_key  Meta key.
	 */
	public static function on_term_meta( $meta_id, $object_id, $meta_key ): void {
		if ( ! is_string( $meta_key ) || ! preg_match( '/^_gtm_(?:name|desc)_([a-z]{2})$/', $meta_key, $m ) ) {
			return;
		}
		$term = get_term( (int) $object_id );
		if ( ! $term instanceof WP_Term || ! in_array( $term->taxonomy, self::TAXONOMIES, true ) ) {
			return;
		}
		update_term_meta( (int) $object_id, self::key( $m[1] ), time() );
	}

	/**
	 * wp_sitemaps_taxonomies_entry: <lastmod> from the change time of the sitemap's language.
	 *
	 * @param array  $entry    Sitemap entry (loc …).
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @return array
	 */
	public static function sitemap_entry( $entry, $term_id, $taxonomy ): array {
		$entry = (array) $entry;
		if ( ! in_array( (string) $taxonomy, self::TAXONOMIES, true ) ) {
			return $entry;
		}
		$time = (int) get_term_meta( (int) $term_id, self::key( Languages::current() ), true );
		if ( $time > 0 ) {
			$entry['lastmod'] = gmdate( DATE_W3C, $time );
		}
		return $entry;
	}

	/**
	 * gadgetim_core_upgrade: dates the terms the last update packages gave a text (the time each
	 * package was imported), where no date is recorded yet. Older changes stay undated.
	 *
	 * @return int How many terms were dated.
	 */
	public static function backfill(): int {
		$dated = 0;
		foreach ( (array) get_option( Drop::RESULTS, [] ) as $result ) {
			if ( ! is_array( $result ) ) {
				continue;
			}
			$time = (int) ( $result['time'] ?? 0 );
			foreach ( (array) ( $result['items'] ?? [] ) as $item ) {
				if ( 'term' !== ( $item['action'] ?? '' ) || $time <= 0 ) {
					continue;
				}
				$term_id = (int) ( $item['id'] ?? 0 );
				$term    = $term_id > 0 ? get_term( $term_id ) : null;
				if ( ! $term instanceof WP_Term || ! in_array( $term->taxonomy, self::TAXONOMIES, true ) || (int) get_term_meta( $term_id, self::META, true ) > 0 ) {
					continue;
				}
				update_term_meta( $term_id, self::META_HASH, self::fingerprint( $term ) );
				update_term_meta( $term_id, self::META, $time );
				++$dated;
			}
		}
		return $dated;
	}
}
