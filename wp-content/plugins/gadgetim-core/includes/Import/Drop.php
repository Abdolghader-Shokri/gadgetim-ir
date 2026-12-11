<?php
/**
 * Packages dropped on the host (client, 2026-11-11): the shop owner uploads a zip built by
 * tools/build-product-drop.php, tools/build-page-drop.php or tools/build-media-drop.php into
 * wp-content/gadgetim-drop/ with the host's file manager, and the content appears on the site by
 * itself.
 *
 * A package holds manifest.json (version 1) with one or more of these lists, and the files they name:
 * - products[]: each product is matched by SKU. A new SKU creates a published simple product with
 *   its price and stock. A known one gets its texts, specs, categories, brand and translations
 *   (images only when it has none), but keeps the price, stock, status and visibility the shop
 *   gave it (owner, 2026-11-30: stock and currency prices the admin had changed came back after
 *   an update; the dashboard and the orders own them once a product exists).
 *   "authenticity": "copy" marks a product the shop sells as a non-original copy, and a "guarantee"
 *   text (Persian and per translation) replaces the store-wide guarantee on its page (owner,
 *   2026-11-25: what the client's text says about a copy or a warranty is what the buyer sees).
 * - pages[]: a branded featured image for an existing published page, found by its path; the
 *   expected ID guards against a different page at that address. A page that already has a
 *   featured image keeps it unless the entry says "replace" (image program, 2026-11-14: the site
 *   database cannot be shipped, so the images travel this way).
 * - media[]: files of existing media-library images that are missing from the uploads folder, put
 *   back under the names the library already has. The move to the live host lost every upload
 *   with a Persian file name (2026-11-14: 25 product photos answered 404). Only files that the
 *   image's own record names can be written, a file that is there is never replaced, and no
 *   database row changes.
 * - posts[]: a page created at its path, or the texts of an existing page replaced (SEO engineer,
 *   2026-11-16: new guides and rewritten pages cannot travel in a database copy). A new page is
 *   made only where no page answers yet; an existing one changes only when the entry names its
 *   ID and says "replace". The replaced texts are kept: the Persian ones as a revision saved just
 *   before the update (WordPress itself saves a page only as it is after an update, so an imported
 *   page that never had a revision kept no copy), the en/ar ones in the page's
 *   _gtm_drop_prev_translations meta (JSON, lang => fields).
 * - terms[]: the introduction text of an existing product category or brand, in every language.
 *   A term that already has a text keeps it unless the entry says "replace"; the replaced text
 *   is kept in the term's _gtm_drop_prev_desc meta.
 * - stock[]: the stock of every product ("products": "all"), or of one product by "sku" or "id"
 *   (owner, 2026-11-27: every product to a stock of 2), but only where the product still has the
 *   stock the entry expects to find ("expect": a quantity, or "unmanaged"). A product with any
 *   other stock keeps it: the shop set it or an order lowered it (owner, 2026-11-30: two stock
 *   packages had put back stock the admin had changed). An entry without "expect" changes
 *   nothing. Only the stock changes: stock management turns on with the given quantity, and
 *   WooCommerce derives in stock or out of stock from it. What a product had before is kept in
 *   its _gtm_drop_prev_stock meta (JSON), which the Tools tab lists so that it can be put back
 *   (Admin\PackageStock). Each product is read back from the database after the save, and a
 *   product whose stock other code changed back is reported with the plugins hooked into stock
 *   (live site, 2026-11-28).
 * - brands[]: the brand of one product, by "id" or "sku" and the brand's slug (SEO run,
 *   2026-11-28: three products had no brand, so their pages had none in the product markup and
 *   their brand pages did not list them). Only the brand changes. A product that has another
 *   brand keeps it unless the entry says "replace"; "slug" guards against a different product
 *   at that ID. What it had is kept in its _gtm_drop_prev_brand meta (JSON).
 * - product_texts[]: one exact correction in one text of one product: "field" (content, excerpt,
 *   subtitle, specs, faq, seo_title, seo_desc), "lang" (fa, en, ar), "find", "replace" and "count"
 *   (SEO run, 2026-11-29: product pages repeated figures the makers' official pages contradict,
 *   and products[] rewrites every field). The live text must hold "find" exactly "count" times, or
 *   nothing changes. Only that text is written: no product save, so price and stock stay as they
 *   are. The text it had is kept in the product's _gtm_drop_prev_texts meta (JSON, "field:lang").
 *
 * The scan runs on the next dashboard page load of a shop manager and hourly through WP-Cron. A
 * processed package moves to done/ (or failed/ when nothing could be imported), a line per item
 * goes to log.txt, and the dashboard shows a notice with links.
 *
 * An update package (a zip with gadgetim-update.json, owner 2026-11-22: one zip for every update)
 * carries the plugin, the theme and drop packages together. Bundle applies it first, on a
 * dashboard page load of an administrator only; this scan leaves it alone.
 *
 * Without PHP's zip extension an extracted package folder (gadgetim-drop/<name>/manifest.json)
 * is read the same way.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Import;

use Gadgetim\Core\Catalog\Brands;
use Gadgetim\Core\Catalog\ProductExtras;
use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\I18n\PostTranslations;
use Gadgetim\Core\I18n\Slugs;
use Gadgetim\Core\I18n\TermTranslations;
use Gadgetim\Core\Pricing\Handover;
use Gadgetim\Core\Seo\Meta;
use Gadgetim\Core\Seo\ProductModified;
use Gadgetim\Core\Support\Cache;
use Gadgetim\Core\Support\Digits;
use Gadgetim\Core\Support\Jalali;
use WC_Product;
use WC_Product_Simple;
use WP_Post;
use WP_Term;
use ZipArchive;

/**
 * Scanner and importer for dropped product, page-image and media packages.
 */
final class Drop {

	public const DIR = 'gadgetim-drop';

	public const VERSION = 1;

	public const CRON = 'gadgetim_drop_scan';

	public const LOCK = 'gadgetim_drop_lock';

	public const RESULTS = 'gadgetim_drop_results';

	public const META_PACKAGE = '_gtm_drop_package';

	/** en/ar texts a replaced page had before the package (JSON, lang => fields). */
	public const META_PREV_TRANSLATIONS = '_gtm_drop_prev_translations';

	/** Stock a product had before a stock[] entry changed it (JSON: manage, quantity, status, package, time). */
	public const META_PREV_STOCK = '_gtm_drop_prev_stock';

	/** Brands a product had before a brands[] entry changed them (JSON: brands, package, time). */
	public const META_PREV_BRAND = '_gtm_drop_prev_brand';

	/** Texts a product had before product_texts[] entries changed them (JSON: "field:lang" => text). */
	public const META_PREV_TEXTS = '_gtm_drop_prev_texts';

	/** product_texts[] fields: the post field (Persian) or the meta key, and whether it holds JSON. */
	public const TEXT_FIELDS = [
		'content'   => [ 'post' => 'post_content', 'meta' => '_gtm_content', 'json' => false ],
		'excerpt'   => [ 'post' => 'post_excerpt', 'meta' => '_gtm_excerpt', 'json' => false ],
		'subtitle'  => [ 'post' => '', 'meta' => ProductExtras::META_SUBTITLE, 'json' => false ],
		'specs'     => [ 'post' => '', 'meta' => ProductExtras::META_SPECS, 'json' => true ],
		'faq'       => [ 'post' => '', 'meta' => ProductExtras::META_FAQ, 'json' => true ],
		'seo_title' => [ 'post' => '', 'meta' => ProductExtras::META_SEO_TITLE, 'json' => false ],
		'seo_desc'  => [ 'post' => '', 'meta' => ProductExtras::META_SEO_DESC, 'json' => false ],
	];

	public const IMAGE_TYPES = [ 'webp', 'jpg', 'jpeg', 'png' ];

	/** The open package of the current import. */
	private static ?ZipArchive $zip = null;

	public const TRANSLATED = [ 'title', 'excerpt', 'content', 'subtitle', 'seo_title', 'seo_desc' ];

	/**
	 * Attaches the hooks (Import module).
	 */
	public static function register(): void {
		add_action( 'admin_init', [ self::class, 'maybe_scan' ], 40 );
		add_action( self::CRON, [ self::class, 'scan' ] );
		add_action( 'init', [ self::class, 'schedule' ], 20 );
		add_action( 'admin_notices', [ self::class, 'notice' ] );
		add_action( 'wp_dashboard_setup', [ self::class, 'dashboard_widget' ] );
	}

	/**
	 * Whether the browser is only preloading this page (Chrome and Edge prerender a dashboard
	 * address while it is typed, Firefox and Safari prefetch). Owner, 2026-11-22: the 1.4.0 update
	 * package was applied and its content imported in about four seconds, yet no message was seen:
	 * a load the owner never looked at had used up the one-time notices. Such a load changes nothing
	 * now and leaves the notices for the real visit.
	 */
	public static function speculative(): bool {
		foreach ( [ 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ' ] as $header ) {
			$value = isset( $_SERVER[ $header ] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) ) : '';
			if ( '' !== $value && ( str_contains( $value, 'prefetch' ) || str_contains( $value, 'prerender' ) || str_contains( $value, 'preview' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * init: hourly WP-Cron scan.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/**
	 * The drop folder (created with a deny-all .htaccess and an index.php on first use).
	 */
	public static function dir(): string {
		$dir = trailingslashit( WP_CONTENT_DIR ) . self::DIR;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( is_dir( $dir ) && ! is_file( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- best effort.
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- best effort.
		}
		return $dir;
	}

	/**
	 * admin_init: applies a waiting update package (Bundle, which may send the browser to the same
	 * page and stop here), then scans for a shop manager on a normal dashboard page.
	 */
	public static function maybe_scan(): void {
		if ( wp_doing_ajax() || self::speculative() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		Bundle::maybe_apply();
		self::scan();
	}

	/**
	 * Imports every waiting package.
	 *
	 * @return array<int,array> Results of this run.
	 */
	public static function scan(): array {
		if ( ! function_exists( 'wc_get_product_id_by_sku' ) ) {
			return [];
		}
		$dir      = self::dir();
		$packages = array_merge( glob( $dir . '/*.zip' ) ?: [], glob( $dir . '/*/manifest.json' ) ?: [] );
		// Update packages wait for an administrator's dashboard page load (Bundle).
		$packages = array_values( array_filter( $packages, static fn( string $p ): bool => ! Bundle::is_bundle( $p ) ) );
		// A package that installs a plugin waits for an administrator's dashboard page load.
		if ( wp_doing_cron() || ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			$packages = array_values( array_filter( $packages, static fn( string $p ): bool => ! OwnerTasks::needs_admin( self::manifest_of( $p ) ) ) );
		}
		if ( ! $packages || get_transient( self::LOCK ) ) {
			return [];
		}
		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed on every host.
		}

		$run = [];
		foreach ( $packages as $path ) {
			$run[] = self::import_package( $path );
		}
		delete_transient( self::LOCK );

		foreach ( array_reverse( $run ) as $result ) {
			self::remember( $result );
		}
		return $run;
	}

	/**
	 * Keeps a package result for the dashboard notice (newest first, 20 kept).
	 */
	public static function remember( array $result ): void {
		$all = array_merge( [ $result ], (array) get_option( self::RESULTS, [] ) );
		update_option( self::RESULTS, array_slice( $all, 0, 20 ), false );
	}

	/**
	 * The manifest of a waiting package (zip or extracted folder), or [] when unreadable.
	 */
	public static function manifest_of( string $path ): array {
		if ( str_ends_with( strtolower( $path ), '.zip' ) ) {
			$zip = new ZipArchive();
			if ( true !== $zip->open( $path ) ) {
				return [];
			}
			$json = (string) $zip->getFromName( 'manifest.json' );
			$zip->close();
		} else {
			$json = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		}
		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Imports one package (zip file or extracted folder) and moves it aside.
	 */
	public static function import_package( string $path ): array {
		$is_zip = str_ends_with( strtolower( $path ), '.zip' );
		$name   = $is_zip ? basename( $path ) : basename( dirname( $path ) );
		$result = [
			'package' => $name,
			'time'    => time(),
			'items'   => [],
			'errors'  => [],
			'seen'    => false,
		];

		$read     = self::reader( $path, $is_zip, $result['errors'] );
		$data     = $read ? json_decode( (string) $read( 'manifest.json' ), true ) : null;
		$products = is_array( $data ) && is_array( $data['products'] ?? null ) ? $data['products'] : [];
		$pages    = is_array( $data ) && is_array( $data['pages'] ?? null ) ? $data['pages'] : [];
		$media    = is_array( $data ) && is_array( $data['media'] ?? null ) ? $data['media'] : [];
		$posts    = is_array( $data ) && is_array( $data['posts'] ?? null ) ? $data['posts'] : [];
		$terms    = is_array( $data ) && is_array( $data['terms'] ?? null ) ? $data['terms'] : [];
		$stock    = is_array( $data ) && is_array( $data['stock'] ?? null ) ? $data['stock'] : [];
		$brands   = is_array( $data ) && is_array( $data['brands'] ?? null ) ? $data['brands'] : [];
		$texts    = is_array( $data ) && is_array( $data['product_texts'] ?? null ) ? $data['product_texts'] : [];
		$owner    = [];
		foreach ( [ 'settings', 'product_cats', 'term_names', 'page_texts', 'plugins' ] as $key ) {
			$owner[ $key ] = is_array( $data ) && is_array( $data[ $key ] ?? null ) ? $data[ $key ] : [];
		}
		if ( ! is_array( $data ) || (int) ( $data['version'] ?? 0 ) !== self::VERSION || ( ! $products && ! $pages && ! $media && ! $posts && ! $terms && ! $stock && ! $brands && ! $texts && ! array_filter( $owner ) ) ) {
			if ( $read ) {
				$result['errors'][] = __( 'manifest.json is missing or not a version 1 package.', 'gadgetim-core' );
			}
		} else {
			foreach ( $products as $p ) {
				$item = is_array( $p ) ? self::import_product( $p, $read, $name ) : [ 'error' => 'invalid entry' ];
				self::collect( $result, $item, is_array( $p ) ? (string) ( $p['sku'] ?? '' ) : '' );
			}
			foreach ( $pages as $p ) {
				$item = is_array( $p ) ? self::import_page( $p, $read, $name ) : [ 'error' => 'invalid entry' ];
				self::collect( $result, $item, is_array( $p ) ? rawurldecode( (string) ( $p['path'] ?? '' ) ) : '' );
			}
			foreach ( $media as $m ) {
				$item = is_array( $m ) ? self::restore_media( $m, $read ) : [ 'error' => 'invalid entry' ];
				self::collect( $result, $item, is_array( $m ) ? (string) ( $m['file'] ?? '' ) : '' );
			}
			// Pages before terms: a category text may link to a guide that arrives in the same package.
			foreach ( $posts as $p ) {
				$item = is_array( $p ) ? self::import_post( $p, $read, $name ) : [ 'error' => 'invalid entry' ];
				self::collect( $result, $item, is_array( $p ) ? rawurldecode( (string) ( $p['path'] ?? '' ) ) : '' );
			}
			foreach ( $terms as $t ) {
				$item = is_array( $t ) ? self::import_term( $t, $name ) : [ 'error' => 'invalid entry' ];
				self::collect( $result, $item, is_array( $t ) ? rawurldecode( (string) ( $t['slug'] ?? '' ) ) : '' );
			}
			$brand_changed = false;
			foreach ( $brands as $b ) {
				$item          = is_array( $b ) ? self::import_brand( $b, $name ) : [ 'error' => 'invalid entry' ];
				$brand_changed = $brand_changed || 'brand' === ( $item['action'] ?? '' );
				self::collect( $result, $item, '' );
			}
			$text_changed = false;
			foreach ( $texts as $t ) {
				$item         = is_array( $t ) ? self::import_product_text( $t, $name ) : [ 'error' => 'invalid entry' ];
				$text_changed = $text_changed || 'text' === ( $item['action'] ?? '' );
				self::collect( $result, $item, '' );
			}
			if ( $brand_changed || $text_changed ) {
				Cache::purge_all();
			}
			// The owner's own tasks (OwnerTasks): settings, categories, names, page texts, plugins.
			$owner_changed = false;
			foreach ( $owner['settings'] as $s ) {
				$item          = is_array( $s ) ? OwnerTasks::import_setting( $s ) : [ 'error' => 'invalid entry' ];
				$owner_changed = $owner_changed || 'setting' === ( $item['action'] ?? '' );
				self::collect( $result, $item, '' );
			}
			foreach ( $owner['product_cats'] as $c ) {
				self::collect( $result, is_array( $c ) ? OwnerTasks::import_product_cats( $c ) : [ 'error' => 'invalid entry' ], '' );
			}
			foreach ( $owner['term_names'] as $t ) {
				self::collect( $result, is_array( $t ) ? OwnerTasks::import_term_name( $t ) : [ 'error' => 'invalid entry' ], '' );
			}
			foreach ( $owner['page_texts'] as $t ) {
				self::collect( $result, is_array( $t ) ? OwnerTasks::import_page_text( $t ) : [ 'error' => 'invalid entry' ], '' );
			}
			if ( $owner_changed ) {
				Cache::purge_all();
			}
			// Plugins last: everything above is in place before a page cache starts.
			foreach ( $owner['plugins'] as $p ) {
				self::collect( $result, is_array( $p ) && $read ? OwnerTasks::import_plugin( $p, $read ) : [ 'error' => 'invalid entry' ], '' );
			}
			// Stock last: it also covers the products this package created.
			foreach ( $stock as $s ) {
				foreach ( is_array( $s ) ? self::import_stock( $s, $name ) : [ [ 'error' => 'invalid entry' ] ] as $item ) {
					self::collect( $result, $item, '' );
				}
			}
		}

		if ( self::$zip instanceof ZipArchive ) {
			self::$zip->close(); // Windows cannot move an open file.
			self::$zip = null;
		}
		self::archive( $path, $is_zip, $result['items'] ? 'done' : 'failed' );
		self::log( $result );
		// The per-product lines of a stock change live in log.txt only, not in the results option.
		foreach ( $result['items'] as $k => $i ) {
			unset( $result['items'][ $k ]['details'] );
		}
		return $result;
	}

	/**
	 * Adds one entry's outcome to the package result.
	 *
	 * @param array  $result Package result.
	 * @param array  $item   Outcome, or [ 'error' => … ].
	 * @param string $label  SKU or page path, put in front of an error.
	 */
	private static function collect( array &$result, array $item, string $label ): void {
		if ( isset( $item['error'] ) ) {
			$result['errors'][] = ( '' !== $label ? $label . ': ' : '' ) . $item['error'];
			return;
		}
		$result['items'][] = $item;
	}

	/**
	 * A reader for files inside the package, or null (error recorded).
	 *
	 * @param string[] $errors Error list.
	 */
	private static function reader( string $path, bool $is_zip, array &$errors ): ?callable {
		if ( ! $is_zip ) {
			$base = dirname( $path );
			return static function ( string $file ) use ( $base ): ?string {
				$full = $base . '/' . $file;
				if ( str_contains( $file, '..' ) || ! is_file( $full ) ) {
					return null;
				}
				$bytes = file_get_contents( $full ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
				return false === $bytes ? null : $bytes;
			};
		}
		if ( ! class_exists( ZipArchive::class ) ) {
			$errors[] = __( 'PHP zip support is not available on this server: extract the zip into its own folder inside gadgetim-drop instead.', 'gadgetim-core' );
			return null;
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			$errors[] = __( 'The zip file could not be opened.', 'gadgetim-core' );
			return null;
		}
		self::$zip = $zip;
		return static function ( string $file ) use ( $zip ): ?string {
			$bytes = $zip->getFromName( $file );
			return false === $bytes ? null : $bytes;
		};
	}

	/**
	 * Creates or updates one product.
	 *
	 * @param array    $p       Manifest entry.
	 * @param callable $read    Package reader.
	 * @param string   $package Package name.
	 */
	public static function import_product( array $p, callable $read, string $package ): array {
		$sku = sanitize_text_field( (string) ( $p['sku'] ?? '' ) );
		$fa  = is_array( $p['fa'] ?? null ) ? $p['fa'] : [];
		if ( '' === $sku || empty( $fa['title'] ) ) {
			return [ 'error' => __( 'a product needs a SKU and a Persian title.', 'gadgetim-core' ) ];
		}

		$id      = (int) wc_get_product_id_by_sku( $sku );
		$product = $id ? wc_get_product( $id ) : new WC_Product_Simple();
		if ( ! $product instanceof WC_Product ) {
			return [ 'error' => __( 'the existing product with this SKU could not be loaded.', 'gadgetim-core' ) ];
		}
		$created = 0 === $id;

		$product->set_name( sanitize_text_field( (string) $fa['title'] ) );
		if ( $created ) {
			if ( ! empty( $fa['slug'] ) ) {
				$product->set_slug( sanitize_title( (string) $fa['slug'] ) );
			}
			// A product that exists keeps the status and visibility the shop gave it.
			$product->set_status( 'publish' );
			$product->set_catalog_visibility( 'visible' );
		}
		$product->set_sku( $sku );
		$product->set_description( wp_kses_post( (string) ( $fa['content'] ?? '' ) ) );
		$product->set_short_description( wp_kses_post( (string) ( $fa['excerpt'] ?? '' ) ) );

		$cats = self::category_ids( (array) ( $p['categories'] ?? [] ) );
		if ( $cats ) {
			$product->set_category_ids( $cats );
		}
		// Price and stock only for a new product. Once it exists, the dashboard (stock, currency
		// price) and the orders (stock) own them: a package that wrote them again put back what
		// the admin had changed (owner, 2026-11-30).
		if ( $created ) {
			self::apply_stock( $product, (array) ( $p['stock'] ?? [] ) );
			self::apply_price( $product, (array) ( $p['price'] ?? [] ) );
		}

		foreach ( [
			'subtitle'  => ProductExtras::META_SUBTITLE,
			'seo_title' => ProductExtras::META_SEO_TITLE,
			'seo_desc'  => ProductExtras::META_SEO_DESC,
		] as $field => $key ) {
			if ( isset( $fa[ $field ] ) ) {
				$product->update_meta_data( $key, sanitize_text_field( (string) $fa[ $field ] ) );
			}
		}
		if ( isset( $fa['specs'] ) ) {
			$product->update_meta_data( ProductExtras::META_SPECS, ProductExtras::sanitize_specs( wp_json_encode( $fa['specs'] ) ) );
		}
		// What the client's text says about a copy or a warranty is what the buyer sees (owner,
		// 2026-11-25). No flag means original. The product's own guarantee text replaces the store-wide
		// one; the text a copy had goes when the product turns original.
		$was_copy  = ! $created && ProductExtras::COPY === $product->get_meta( ProductExtras::META_AUTHENTICITY );
		$is_copy   = ProductExtras::COPY === ( $p['authenticity'] ?? '' );
		$guarantee = array_key_exists( 'guarantee', $fa ) ? ProductExtras::sanitize_guarantee( $fa['guarantee'] ) : null;
		if ( $is_copy ) {
			$product->update_meta_data( ProductExtras::META_AUTHENTICITY, ProductExtras::COPY );
		} else {
			$product->delete_meta_data( ProductExtras::META_AUTHENTICITY );
		}
		if ( null !== $guarantee && '' !== $guarantee ) {
			$product->update_meta_data( ProductExtras::META_GUARANTEE, $guarantee );
		} elseif ( '' === $guarantee || ( $was_copy && ! $is_copy ) ) {
			$product->delete_meta_data( ProductExtras::META_GUARANTEE );
		}
		$product->update_meta_data( self::META_PACKAGE, $package );

		$id = (int) $product->save();
		if ( $id <= 0 ) {
			return [ 'error' => __( 'WooCommerce did not save the product.', 'gadgetim-core' ) ];
		}

		if ( ! empty( $p['brand'] ) ) {
			$brand = self::term_id( (string) $p['brand'], Brands::TAXONOMY );
			if ( $brand ) {
				wp_set_object_terms( $id, [ $brand ], Brands::TAXONOMY, false );
			}
		}

		$images = [];
		if ( $created || ! $product->get_image_id() ) {
			foreach ( (array) ( $p['images'] ?? [] ) as $image ) {
				$aid = is_array( $image ) ? self::import_image( $image, $read, $id ) : 0;
				if ( $aid > 0 ) {
					$images[] = $aid;
				}
			}
			if ( $images ) {
				$product = wc_get_product( $id );
				$product->set_image_id( array_shift( $images ) );
				$product->set_gallery_image_ids( $images );
				$product->save();
			}
		}

		if ( $was_copy && ! $is_copy ) {
			foreach ( Languages::secondary_codes() as $lang ) {
				delete_post_meta( $id, ProductExtras::META_GUARANTEE . '_' . $lang );
			}
		}
		self::apply_translations( $id, (array) ( $p['translations'] ?? [] ) );
		clean_post_cache( $id );

		return [
			'id'     => $id,
			'sku'    => $sku,
			'title'  => (string) $fa['title'],
			'action' => $created ? 'created' : 'product_texts',
			'url'    => (string) get_permalink( $id ),
		];
	}

	/**
	 * Gives an existing page its featured image.
	 *
	 * @param array    $p       Manifest entry: path, id (expected), image { file, title, alt,
	 *                          caption, description, text_lang }, replace.
	 * @param callable $read    Package reader.
	 * @param string   $package Package name.
	 */
	public static function import_page( array $p, callable $read, string $package ): array {
		$page = self::find_page( (string) ( $p['path'] ?? '' ) );
		if ( ! $page ) {
			return [ 'error' => __( 'the page was not found on this site.', 'gadgetim-core' ) ];
		}
		$expected = (int) ( $p['id'] ?? 0 );
		if ( $expected > 0 && $expected !== (int) $page->ID ) {
			return [ 'error' => __( 'the page at this address has a different ID than expected.', 'gadgetim-core' ) ];
		}
		$image = is_array( $p['image'] ?? null ) ? $p['image'] : [];
		if ( empty( $image['file'] ) ) {
			return [ 'error' => __( 'a page entry needs an image file.', 'gadgetim-core' ) ];
		}

		$item = [
			'id'     => (int) $page->ID,
			'sku'    => '',
			'title'  => (string) $page->post_title,
			'action' => 'kept',
			'url'    => (string) get_permalink( $page ),
		];
		if ( has_post_thumbnail( $page ) && empty( $p['replace'] ) ) {
			return $item;
		}

		$aid = self::import_image( $image, $read, (int) $page->ID );
		if ( $aid <= 0 ) {
			return [ 'error' => __( 'the image could not be added to the media library.', 'gadgetim-core' ) ];
		}
		$lang = sanitize_key( (string) ( $image['text_lang'] ?? '' ) );
		if ( '' !== $lang ) {
			update_post_meta( $aid, Meta::META_TEXT_LANG, $lang );
		}
		update_post_meta( $aid, self::META_PACKAGE, $package );
		set_post_thumbnail( $page, $aid );
		clean_post_cache( (int) $page->ID );

		$item['action'] = 'image';
		return $item;
	}

	/**
	 * Creates a page at its path, or replaces the texts of an existing one.
	 *
	 * @param array    $p       Manifest entry: path (after the domain, Persian as written), id (the
	 *                          ID this site has at that path, only for an existing page), fa { title,
	 *                          content, excerpt, seo_title, seo_desc }, translations (lang => fields,
	 *                          as for products), template, menu_order, image (as for pages[]),
	 *                          replace.
	 * @param callable $read    Package reader.
	 * @param string   $package Package name.
	 */
	public static function import_post( array $p, callable $read, string $package ): array {
		$path = trim( rawurldecode( (string) ( $p['path'] ?? '' ) ), '/' );
		$fa   = is_array( $p['fa'] ?? null ) ? $p['fa'] : [];
		if ( '' === $path || empty( $fa['title'] ) || empty( $fa['content'] ) ) {
			return [ 'error' => __( 'a page needs an address, a Persian title and a text.', 'gadgetim-core' ) ];
		}
		$expected = (int) ( $p['id'] ?? 0 );
		$found    = get_page_by_path( $path, OBJECT, 'page' );
		$found    = $found instanceof WP_Post && 'trash' !== $found->post_status ? $found : null;
		$fields   = [
			'post_title'   => sanitize_text_field( (string) $fa['title'] ),
			'post_content' => wp_kses_post( (string) $fa['content'] ),
			'post_excerpt' => wp_kses_post( (string) ( $fa['excerpt'] ?? '' ) ),
		];

		if ( $found ) {
			// Never write over a page the package does not know by its ID.
			if ( $expected <= 0 || $expected !== (int) $found->ID ) {
				return [ 'error' => __( 'another page already answers at this address: nothing was changed.', 'gadgetim-core' ) ];
			}
			if ( empty( $p['replace'] ) ) {
				return self::page_result( $found, 'kept_text' );
			}
			// Keep what is replaced: the Persian texts as a revision of the page as it is now (WordPress
			// saves one only after an update), the en/ar ones in META_PREV_TRANSLATIONS.
			wp_save_post_revision( (int) $found->ID );
			self::keep_previous_translations( (int) $found->ID, array_keys( (array) ( $p['translations'] ?? [] ) ) );
			$id     = wp_update_post( wp_slash( [ 'ID' => (int) $found->ID ] + $fields ), true );
			$action = 'updated';
		} else {
			if ( $expected > 0 ) {
				return [ 'error' => __( 'the page was not found on this site.', 'gadgetim-core' ) ];
			}
			$parent = 0;
			$slash  = strrpos( $path, '/' );
			if ( false !== $slash ) {
				$up = self::find_page( substr( $path, 0, $slash ) );
				if ( ! $up ) {
					return [ 'error' => __( 'the parent page of this address was not found.', 'gadgetim-core' ) ];
				}
				$parent = (int) $up->ID;
			}
			$id     = wp_insert_post(
				wp_slash(
					[
						'post_type'   => 'page',
						'post_status' => 'publish',
						'post_name'   => sanitize_title( false === $slash ? $path : substr( $path, $slash + 1 ) ),
						'post_parent' => $parent,
						'menu_order'  => (int) ( $p['menu_order'] ?? 0 ),
						'post_author' => self::author(),
					] + $fields
				),
				true
			);
			$action = 'created';
		}
		if ( is_wp_error( $id ) || (int) $id <= 0 ) {
			return [ 'error' => __( 'WordPress did not save the page.', 'gadgetim-core' ) ];
		}
		$id = (int) $id;

		foreach ( [
			'seo_title' => ProductExtras::META_SEO_TITLE,
			'seo_desc'  => ProductExtras::META_SEO_DESC,
		] as $field => $key ) {
			if ( isset( $fa[ $field ] ) ) {
				update_post_meta( $id, $key, wp_slash( sanitize_text_field( (string) $fa[ $field ] ) ) );
			}
		}
		$template = sanitize_text_field( (string) ( $p['template'] ?? '' ) );
		if ( '' !== $template && ( 'default' === $template || isset( wp_get_theme()->get_page_templates()[ $template ] ) ) ) {
			update_post_meta( $id, '_wp_page_template', $template );
		}
		self::apply_translations( $id, (array) ( $p['translations'] ?? [] ), 'page' );
		update_post_meta( $id, self::META_PACKAGE, $package );

		$image = is_array( $p['image'] ?? null ) ? $p['image'] : [];
		if ( ! empty( $image['file'] ) && ( 'created' === $action || ! has_post_thumbnail( $id ) ) ) {
			$aid = self::import_image( $image, $read, $id );
			if ( $aid > 0 ) {
				$lang = sanitize_key( (string) ( $image['text_lang'] ?? '' ) );
				if ( '' !== $lang ) {
					update_post_meta( $aid, Meta::META_TEXT_LANG, $lang );
				}
				update_post_meta( $aid, self::META_PACKAGE, $package );
				set_post_thumbnail( $id, $aid );
			}
		}
		clean_post_cache( $id );
		return self::page_result( get_post( $id ), $action );
	}

	/**
	 * Gives an existing product category or brand its introduction text, in every language.
	 *
	 * @param array  $t       Manifest entry: taxonomy (product_cat or the brand taxonomy), slug, id
	 *                        (expected), fa { desc }, translations { lang: { desc, name, status } },
	 *                        replace.
	 * @param string $package Package name.
	 */
	public static function import_term( array $t, string $package ): array {
		$taxonomy = sanitize_key( (string) ( $t['taxonomy'] ?? 'product_cat' ) );
		if ( ! in_array( $taxonomy, [ 'product_cat', Brands::TAXONOMY ], true ) || ! taxonomy_exists( $taxonomy ) ) {
			return [ 'error' => __( 'only product categories and brands can get a text.', 'gadgetim-core' ) ];
		}
		$slug = sanitize_title( rawurldecode( (string) ( $t['slug'] ?? '' ) ) );
		$term = '' !== $slug ? get_term_by( 'slug', $slug, $taxonomy ) : false;
		if ( ! $term instanceof WP_Term ) {
			return [ 'error' => __( 'the category was not found on this site.', 'gadgetim-core' ) ];
		}
		$expected = (int) ( $t['id'] ?? 0 );
		if ( $expected > 0 && $expected !== (int) $term->term_id ) {
			return [ 'error' => __( 'the category at this address has a different ID than expected.', 'gadgetim-core' ) ];
		}
		$fa  = is_array( $t['fa'] ?? null ) ? $t['fa'] : [];
		$new = trim( wp_kses_post( (string) ( $fa['desc'] ?? '' ) ) );
		if ( '' === $new ) {
			return [ 'error' => __( 'a category entry needs a Persian text.', 'gadgetim-core' ) ];
		}
		$link = get_term_link( $term );
		$item = [
			'id'     => (int) $term->term_id,
			'sku'    => '',
			'title'  => (string) $term->name,
			'action' => 'term',
			'url'    => is_wp_error( $link ) ? '' : (string) $link,
		];
		$old = trim( (string) $term->description );
		if ( '' !== $old && empty( $t['replace'] ) ) {
			$item['action'] = 'term_kept';
			return $item;
		}
		if ( '' !== $old && $old !== $new ) {
			update_term_meta( (int) $term->term_id, '_gtm_drop_prev_desc', wp_slash( $old ) );
		}
		// WordPress runs every term description through wp_filter_kses, which keeps links and bold
		// text but drops headings, paragraphs, lists and tables (Local, 2026-11-16: a 6,730-character
		// introduction came out as one block of plain text). The text is already wp_kses_post'ed
		// above, the same filter the archive template applies when it prints it.
		$kses  = has_filter( 'pre_term_description', 'wp_filter_kses' );
		if ( false !== $kses ) {
			remove_filter( 'pre_term_description', 'wp_filter_kses', (int) $kses );
		}
		$saved = wp_update_term( (int) $term->term_id, $taxonomy, [ 'description' => wp_slash( $new ) ] );
		if ( false !== $kses ) {
			add_filter( 'pre_term_description', 'wp_filter_kses', (int) $kses );
		}
		if ( is_wp_error( $saved ) ) {
			return [ 'error' => $saved->get_error_message() ];
		}
		foreach ( (array) ( $t['translations'] ?? [] ) as $lang => $tr ) {
			$lang = sanitize_key( (string) $lang );
			if ( ! is_array( $tr ) ) {
				continue;
			}
			foreach ( [ 'name', 'desc' ] as $field ) {
				if ( isset( $tr[ $field ] ) && '' !== trim( (string) $tr[ $field ] ) ) {
					TermTranslations::set( (int) $term->term_id, $field, $lang, (string) $tr[ $field ] );
				}
			}
			if ( 'published' === ( $tr['status'] ?? '' ) ) {
				TermTranslations::set( (int) $term->term_id, 'status', $lang, 'published' );
			}
		}
		update_term_meta( (int) $term->term_id, self::META_PACKAGE, $package );
		clean_term_cache( (int) $term->term_id, $taxonomy );
		return $item;
	}

	/**
	 * Corrects one text of one product (a product_texts[] entry): every occurrence of "find" becomes
	 * "replace", but only when the text holds "find" exactly "count" times (default 1), so a text
	 * edited on the site in the meantime is left alone. The text is written on its own (post field
	 * or meta), without a product save: price, stock and the other fields stay as they are.
	 *
	 * @param array  $t       Manifest entry: "id" or "sku", optional "slug" guard, "field", "lang",
	 *                        "find", "replace", optional "count".
	 * @param string $package Package name.
	 * @return array Result item, or [ 'error' => … ].
	 */
	public static function import_product_text( array $t, string $package ): array {
		$sku   = sanitize_text_field( (string) ( $t['sku'] ?? '' ) );
		$id    = '' !== $sku ? (int) wc_get_product_id_by_sku( $sku ) : (int) ( $t['id'] ?? 0 );
		$name  = '' !== $sku ? $sku : '#' . (int) ( $t['id'] ?? 0 );
		$field = (string) ( $t['field'] ?? '' );
		$lang  = (string) ( $t['lang'] ?? Languages::DEFAULT );
		$find  = (string) ( $t['find'] ?? '' );
		$repl  = (string) ( $t['replace'] ?? '' );
		$count = max( 1, (int) ( $t['count'] ?? 1 ) );
		if ( ! isset( self::TEXT_FIELDS[ $field ] ) || ! in_array( $lang, Languages::codes(), true ) || '' === $find || $find === $repl ) {
			return [ 'error' => $name . ': ' . __( 'a product text entry needs a known field and language, and different find and replace texts.', 'gadgetim-core' ) ];
		}
		$product = $id > 0 ? wc_get_product( $id ) : null;
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return [ 'error' => $name . ': ' . __( 'no product has this ID or SKU on this site.', 'gadgetim-core' ) ];
		}
		$guard = (string) ( $t['slug'] ?? '' );
		if ( '' !== $guard && rawurldecode( $guard ) !== rawurldecode( (string) $product->get_slug( 'edit' ) ) ) {
			return [ 'error' => $name . ': ' . __( 'the product at this ID on this site is a different one; nothing was changed.', 'gadgetim-core' ) ];
		}

		global $wpdb;
		$spec   = self::TEXT_FIELDS[ $field ];
		$native = Languages::DEFAULT === $lang && '' !== $spec['post'];
		$key    = Languages::DEFAULT === $lang ? $spec['meta'] : $spec['meta'] . '_' . $lang;
		$old    = $native
			? (string) $wpdb->get_var( $wpdb->prepare( "SELECT {$spec['post']} FROM {$wpdb->posts} WHERE ID = %d", $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the column name comes from TEXT_FIELDS.
			: (string) get_post_meta( $id, $key, true );
		// Specs and FAQ are JSON: count and replace inside their text values, so quoting never matters.
		$data = $spec['json'] ? json_decode( $old, true ) : null;
		if ( $spec['json'] && ! is_array( $data ) ) {
			return [ 'error' => $name . ': ' . sprintf( /* translators: %s: field and language */ __( '%s is empty or unreadable on this site; nothing was changed.', 'gadgetim-core' ), $field . '/' . $lang ) ];
		}
		$found = 0;
		if ( is_array( $data ) ) {
			array_walk_recursive(
				$data,
				static function ( $v ) use ( $find, &$found ): void {
					$found += is_string( $v ) ? substr_count( $v, $find ) : 0;
				}
			);
		} else {
			$found = substr_count( $old, $find );
		}
		if ( $found !== $count ) {
			return [
				'error' => $name . ': ' . sprintf(
					/* translators: 1: field and language, 2: how many times the text was found, 3: how many times it was expected */
					__( '%1$s holds the text to replace %2$d times, not %3$d; nothing was changed.', 'gadgetim-core' ),
					$field . '/' . $lang,
					$found,
					$count
				),
			];
		}
		if ( is_array( $data ) ) {
			array_walk_recursive(
				$data,
				static function ( &$v ) use ( $find, $repl ): void {
					$v = is_string( $v ) ? str_replace( $find, $repl, $v ) : $v;
				}
			);
			$new = 'faq' === $field ? ProductExtras::sanitize_faq( $data ) : ProductExtras::sanitize_specs( $data );
		} else {
			$new = str_replace( $find, $repl, $old );
		}

		$prev = json_decode( (string) get_post_meta( $id, self::META_PREV_TEXTS, true ), true );
		$prev = is_array( $prev ) ? $prev : [];
		$slot = $field . ':' . $lang;
		if ( ! isset( $prev[ $slot ] ) ) {
			$prev[ $slot ] = $old;
		}
		$prev['_package'] = $package;
		$prev['_time']    = time();
		update_post_meta( $id, self::META_PREV_TEXTS, wp_slash( (string) wp_json_encode( $prev, JSON_UNESCAPED_UNICODE ) ) );

		if ( $native ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one column, no product save (price and stock stay).
				$wpdb->posts,
				[
					$spec['post']       => $new,
					'post_modified'     => current_time( 'mysql' ),
					'post_modified_gmt' => current_time( 'mysql', true ),
				],
				[ 'ID' => $id ]
			);
		} else {
			update_post_meta( $id, $key, wp_slash( $new ) );
			$wpdb->update( $wpdb->posts, [ 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ) ], [ 'ID' => $id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the page changed, so its date does.
		}
		// The sitemap date follows what the page shows; the SEO title and description only show in results.
		if ( ! in_array( $field, [ 'seo_title', 'seo_desc' ], true ) ) {
			ProductModified::touch( $id, $lang );
		}
		clean_post_cache( $id );
		wc_delete_product_transients( $id );
		if ( in_array( $field, [ 'subtitle', 'specs' ], true ) && is_callable( [ \Gadgetim\Core\I18n\Search::class, 'index_post' ] ) ) {
			\Gadgetim\Core\I18n\Search::index_post( $id );
		}
		return [
			'id'      => $id,
			'sku'     => (string) $product->get_sku(),
			'title'   => (string) $product->get_name(),
			'action'  => 'text',
			'url'     => (string) get_permalink( $id ),
			'field'   => $field . '/' . $lang,
			'details' => [ sprintf( '#%d %s/%s x%d: %s -> %s', $id, $field, $lang, $count, mb_substr( $find, 0, 80 ), mb_substr( $repl, 0, 80 ) ) ],
		];
	}

	/**
	 * Gives one product a brand (a brands[] entry).
	 *
	 * @param array  $b       Manifest entry: "id" or "sku", "brand" (slug), optional "slug" (the
	 *                        product's own slug, a guard) and "replace".
	 * @param string $package Package name.
	 * @return array Result item, or [ 'error' => … ].
	 */
	public static function import_brand( array $b, string $package ): array {
		$slug = sanitize_title( (string) ( $b['brand'] ?? '' ) );
		$sku  = sanitize_text_field( (string) ( $b['sku'] ?? '' ) );
		$id   = '' !== $sku ? (int) wc_get_product_id_by_sku( $sku ) : (int) ( $b['id'] ?? 0 );
		$name = '' !== $sku ? $sku : '#' . (int) ( $b['id'] ?? 0 );
		if ( '' === $slug ) {
			return [ 'error' => $name . ': ' . __( 'a brand entry needs the slug of the brand in "brand".', 'gadgetim-core' ) ];
		}
		$product = $id > 0 ? wc_get_product( $id ) : null;
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return [ 'error' => $name . ': ' . __( 'no product has this ID or SKU on this site.', 'gadgetim-core' ) ];
		}
		$guard = (string) ( $b['slug'] ?? '' );
		if ( '' !== $guard && rawurldecode( $guard ) !== rawurldecode( (string) $product->get_slug( 'edit' ) ) ) {
			return [ 'error' => $name . ': ' . __( 'the product at this ID on this site is a different one; nothing was changed.', 'gadgetim-core' ) ];
		}
		$term = get_term_by( 'slug', $slug, Brands::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			/* translators: %s: brand slug */
			return [ 'error' => $name . ': ' . sprintf( __( 'no brand "%s" on this site.', 'gadgetim-core' ), $slug ) ];
		}
		$current = wp_get_object_terms( $id, Brands::TAXONOMY, [ 'fields' => 'slugs' ] );
		$current = is_array( $current ) ? array_values( array_map( 'strval', $current ) ) : [];
		$item    = [
			'id'     => $id,
			'sku'    => (string) $product->get_sku(),
			'title'  => (string) $product->get_name(),
			'action' => 'brand',
			'url'    => (string) get_permalink( $id ),
			'brand'  => (string) $term->name,
		];
		if ( [ (string) $term->slug ] === $current ) {
			return [ 'action' => 'brand_same' ] + $item;
		}
		if ( $current && empty( $b['replace'] ) ) {
			/* translators: %s: the brand or brands the product has */
			return [ 'error' => $name . ': ' . sprintf( __( 'the product already has the brand %s and the entry does not say "replace".', 'gadgetim-core' ), implode( ', ', $current ) ) ];
		}
		update_post_meta( $id, self::META_PREV_BRAND, (string) wp_json_encode( [ 'brands' => $current, 'package' => $package, 'time' => time() ] ) );
		$set = wp_set_object_terms( $id, [ (int) $term->term_id ], Brands::TAXONOMY, false );
		if ( is_wp_error( $set ) ) {
			return [ 'error' => $name . ': ' . $set->get_error_message() ];
		}
		clean_post_cache( $id );
		wc_delete_product_transients( $id );
		$item['details'] = [ sprintf( '#%d %s -> %s', $id, $current ? implode( ',', $current ) : '(none)', (string) $term->slug ) ];
		return $item;
	}

	/**
	 * Sets the stock of every product, or of one product (a stock[] entry), where it still has the
	 * stock the entry expects.
	 *
	 * Simple products and variations hold stock; a variable parent, a grouped or an external
	 * product has none of its own and is left alone. A product that already manages this quantity
	 * is not saved again, so its date stays as it is. A product whose stock is not the expected one
	 * keeps it: the shop changed it, or an order lowered it, after the package was made.
	 *
	 * @param array  $s       Manifest entry: quantity, "expect" (a quantity, or "unmanaged"), and
	 *                        "products": "all", or "sku", or "id".
	 * @param string $package Package name.
	 * @return array<int,array> Result items, errors as [ 'error' => … ].
	 */
	public static function import_stock( array $s, string $package ): array {
		$qty = $s['quantity'] ?? null;
		if ( is_string( $qty ) && ctype_digit( $qty ) ) {
			$qty = (int) $qty;
		}
		if ( ! is_int( $qty ) || $qty < 0 ) {
			return [ [ 'error' => __( 'a stock entry needs a whole quantity of 0 or more.', 'gadgetim-core' ) ] ];
		}
		$expect = self::stock_expectation( $s['expect'] ?? null );
		if ( null === $expect ) {
			return [ [ 'error' => __( 'a stock entry must say which stock it expects to find ("expect": a quantity, or "unmanaged"), so that a stock the shop set is never overwritten; nothing was changed.', 'gadgetim-core' ) ] ];
		}

		$all = 'all' === ( $s['products'] ?? '' );
		$sku = sanitize_text_field( (string) ( $s['sku'] ?? '' ) );
		if ( $all ) {
			$ids = get_posts(
				[
					'post_type'          => [ 'product', 'product_variation' ],
					'post_status'        => [ 'publish', 'private', 'draft', 'pending', 'future' ],
					'fields'             => 'ids',
					'posts_per_page'     => -1,
					'orderby'            => 'ID',
					'order'              => 'ASC',
					'no_found_rows'      => true,
					'suppress_filters'   => true,
					// Every product, whatever the request's language (I18n\Visibility).
					'gadgetim_skip_gate' => true,
				]
			);
		} elseif ( '' !== $sku ) {
			$ids = array_filter( [ (int) wc_get_product_id_by_sku( $sku ) ] );
			if ( ! $ids ) {
				return [ [ 'error' => $sku . ': ' . __( 'no product has this SKU on this site.', 'gadgetim-core' ) ] ];
			}
		} elseif ( (int) ( $s['id'] ?? 0 ) > 0 ) {
			$ids = [ (int) $s['id'] ];
		} else {
			return [ [ 'error' => __( 'a stock entry needs "products": "all", a "sku" or an "id".', 'gadgetim-core' ) ] ];
		}

		$items   = [];
		$details = [];
		$changed = 0;
		$same    = 0;
		$kept    = 0;
		$was_out = 0;
		$failed  = 0;
		self::quiet_stock_mail( true );
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$product = wc_get_product( $id );
			$label   = '' !== $sku ? $sku : '#' . $id;
			if ( ! $product instanceof WC_Product || ! $product->is_type( [ 'simple', 'variation' ] ) ) {
				if ( ! $all ) {
					$items[] = [ 'error' => $label . ': ' . __( 'no product with a stock of its own has this ID.', 'gadgetim-core' ) ];
				}
				continue;
			}
			// What is stored ("edit") and what the site shows ("view") can differ when other code
			// filters the stock; a product counts as done only when both say this quantity.
			$before   = [
				'manage'   => $product->get_manage_stock( 'edit' ),
				'quantity' => $product->get_stock_quantity( 'edit' ),
				'status'   => $product->get_stock_status( 'edit' ),
			];
			$shown    = [
				'quantity' => $product->get_stock_quantity(),
				'status'   => $product->get_stock_status(),
			];
			$expected = self::expected_stock_status( $product, $qty );
			if ( true === $before['manage'] && $qty === $before['quantity'] && $expected === $before['status'] && $qty === $shown['quantity'] ) {
				++$same;
				if ( ! $all ) {
					$items[] = self::stock_item( $product, 'stock_same', $qty );
				}
				continue;
			}
			if ( ! self::stock_matches( $before, $expect ) ) {
				// Not the stock the package was made for: the shop or an order changed it. It stays.
				++$kept;
				$line      = sprintf( '#%d kept %s %s', $id, self::stock_words( $before ), (string) $before['status'] );
				$details[] = $line;
				if ( ! $all ) {
					$items[] = self::stock_item( $product, 'stock_kept', $qty ) + [ 'details' => [ $line ] ];
				}
				continue;
			}
			if ( $shown['quantity'] !== $before['quantity'] || $shown['status'] !== $before['status'] ) {
				$before['shown'] = $shown;
			}
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $qty );
			$product->update_meta_data( self::META_PREV_STOCK, (string) wp_json_encode( $before + [ 'set' => $qty, 'package' => $package, 'time' => time() ] ) );
			$thrown = null;
			try {
				$saved = (int) $product->save();
			} catch ( \Throwable $e ) {
				$saved  = 0;
				$thrown = $e;
			}
			if ( $saved <= 0 ) {
				++$failed;
				$items[] = [ 'error' => $label . ': ' . __( 'WooCommerce did not save the stock.', 'gadgetim-core' ) . self::throwable_note( $thrown ) ];
				continue;
			}
			// Read it back from the database. On the live site (2026-11-28) 35 products that had
			// been out of stock were saved in the same second as the others, yet still showed a
			// stock of 0 afterwards; the package had reported nothing.
			$stored = self::stored_stock( $id );
			if ( $qty !== $stored['quantity'] || $expected !== $stored['status'] ) {
				++$failed;
				$names   = function_exists( 'wc_get_product_stock_status_options' ) ? wc_get_product_stock_status_options() : [];
				$items[] = [
					'error' => $label . ': ' . sprintf(
						/* translators: 1: requested stock quantity, 2: stock status WooCommerce should store, 3: stored quantity, 4: stored stock status */
						__( 'saved, but the database holds %3$s (%4$s) instead of %1$d (%2$s): code on this site changes the stock as it is saved.', 'gadgetim-core' ),
						$qty,
						(string) ( $names[ $expected ] ?? $expected ),
						null === $stored['quantity'] ? '-' : (string) $stored['quantity'],
						(string) ( $names[ $stored['status'] ] ?? $stored['status'] )
					),
				];
				continue;
			}
			++$changed;
			if ( 'outofstock' === $before['status'] ) {
				++$was_out;
			}
			$line      = sprintf( '#%d %s %s -> %d', $id, self::stock_words( $before ), $before['status'], $qty );
			$details[] = $line;
			if ( ! $all ) {
				$items[] = self::stock_item( $product, 'stock', $qty ) + [ 'details' => [ $line ] ];
			}
		}
		self::quiet_stock_mail( false );
		if ( $changed > 0 ) {
			Cache::purge_all();
		}
		if ( $failed > 0 ) {
			// Name the code that runs when a product's stock is saved or read, so the next look
			// at the site starts from the plugin that is in the way rather than from a guess.
			$items[] = [ 'error' => __( 'Code on this site that runs when stock is saved or shown:', 'gadgetim-core' ) . ' ' . self::stock_hook_owners() ];
		}

		if ( $all ) {
			$items[] = [
				'id'       => 0,
				'sku'      => '',
				'title'    => __( 'All products', 'gadgetim-core' ),
				'action'   => 'stock_all',
				'url'      => admin_url( 'edit.php?post_type=product' ),
				'quantity' => $qty,
				'changed'  => $changed,
				'same'     => $same,
				'kept'     => $kept,
				'was_out'  => $was_out,
				'failed'   => $failed,
				'details'  => $details,
			];
		}
		return $items;
	}

	/**
	 * The stock a stock[] entry expects to find: a managed quantity, or no stock management.
	 *
	 * @param mixed $expect "expect" of the entry: a whole number of 0 or more, or "unmanaged".
	 * @return array{manage:bool,quantity:?int}|null Null when missing or not understood.
	 */
	public static function stock_expectation( mixed $expect ): ?array {
		if ( is_string( $expect ) && 'unmanaged' === strtolower( trim( $expect ) ) ) {
			return [
				'manage'   => false,
				'quantity' => null,
			];
		}
		if ( is_string( $expect ) && ctype_digit( $expect ) ) {
			$expect = (int) $expect;
		}
		if ( is_int( $expect ) && $expect >= 0 ) {
			return [
				'manage'   => true,
				'quantity' => $expect,
			];
		}
		return null;
	}

	/**
	 * Whether a product's stored stock is the one a stock[] entry expects.
	 *
	 * @param array $before { manage, quantity, status } as stored.
	 * @param array $expect From stock_expectation().
	 */
	public static function stock_matches( array $before, array $expect ): bool {
		if ( ! $expect['manage'] ) {
			return true !== $before['manage'];
		}
		return true === $before['manage'] && null !== $before['quantity'] && (int) $before['quantity'] === $expect['quantity'];
	}

	/**
	 * A stored stock in the log's words: the quantity, or "unmanaged".
	 *
	 * @param array $before { manage, quantity }.
	 */
	private static function stock_words( array $before ): string {
		return true === $before['manage'] ? (string) (int) $before['quantity'] : 'unmanaged';
	}

	/**
	 * The result line of one product whose stock a package set.
	 */
	private static function stock_item( WC_Product $product, string $action, int $qty ): array {
		$parent = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : 0;
		return [
			'id'       => (int) $product->get_id(),
			'sku'      => (string) $product->get_sku(),
			'title'    => (string) $product->get_name(),
			'action'   => $action,
			'url'      => (string) get_permalink( $parent > 0 ? $parent : (int) $product->get_id() ),
			'quantity' => $qty,
		];
	}

	/**
	 * The stock status WooCommerce derives from a managed quantity (WC_Product::validate_props()),
	 * computed from the stored values so that no filter changes it.
	 */
	private static function expected_stock_status( WC_Product $product, int $qty ): string {
		if ( $qty > absint( get_option( 'woocommerce_notify_no_stock_amount', 0 ) ) ) {
			return 'instock';
		}
		return 'no' !== $product->get_backorders( 'edit' ) ? 'onbackorder' : 'outofstock';
	}

	/**
	 * The stock a product has in the database right now, past every cache and filter.
	 *
	 * @return array{quantity:?int,status:string}
	 */
	private static function stored_stock( int $id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ( '_stock', '_stock_status' ) ORDER BY meta_id ASC", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the point is to bypass caches.
		$meta = [];
		foreach ( (array) $rows as $row ) {
			$meta[ $row['meta_key'] ] ??= (string) $row['meta_value'];
		}
		$quantity = $meta['_stock'] ?? '';
		return [
			'quantity' => is_numeric( $quantity ) ? (int) wc_stock_amount( $quantity ) : null,
			'status'   => (string) ( $meta['_stock_status'] ?? '' ),
		];
	}

	/**
	 * " (Class: message, in plugin x/file.php:12)" for an error a save threw, or "".
	 */
	private static function throwable_note( ?\Throwable $e ): string {
		if ( ! $e instanceof \Throwable ) {
			return '';
		}
		$message = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $e->getMessage() ) ) ?? '' );
		$owner   = self::code_owner( $e->getFile() );
		$where   = str_starts_with( $owner, 'other:' ) || str_starts_with( $owner, 'mu-plugins/' ) ? $owner : $owner . '/' . basename( $e->getFile() );
		return sprintf( ' (%s: %s, %s:%d)', get_class( $e ), mb_substr( $message, 0, 200 ), $where, $e->getLine() );
	}

	/**
	 * For each hook that runs while a product's stock is saved or read, the plugins (or theme)
	 * whose callbacks are attached, WordPress, WooCommerce and this plugin left out. One line.
	 */
	private static function stock_hook_owners(): string {
		global $wp_filter;
		$hooks = [
			'woocommerce_before_product_object_save',
			'woocommerce_product_before_set_stock',
			'woocommerce_product_set_stock',
			'woocommerce_product_set_stock_status',
			'woocommerce_product_object_updated_props',
			'woocommerce_update_product',
			'woocommerce_after_product_object_save',
			'woocommerce_product_get_stock_quantity',
			'woocommerce_product_get_stock_status',
			'woocommerce_product_get_manage_stock',
			'woocommerce_product_is_in_stock',
			'update_post_metadata',
			'updated_post_meta',
		];
		$skip  = [ 'wordpress', 'woocommerce', 'gadgetim-core', 'theme:gadgetim' ];
		$parts = [];
		foreach ( $hooks as $hook ) {
			if ( ! isset( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
				continue;
			}
			$owners = [];
			foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$owner = self::callback_owner( $callback['function'] ?? null );
					if ( ! in_array( $owner, $skip, true ) ) {
						$owners[ $owner ] = true;
					}
				}
			}
			if ( $owners ) {
				$parts[] = $hook . ': ' . implode( ', ', array_keys( $owners ) );
			}
		}
		return $parts ? implode( '; ', $parts ) : __( 'none besides WordPress, WooCommerce and Gadgetim.', 'gadgetim-core' );
	}

	/**
	 * Which plugin, theme or part of WordPress a hook callback's code lives in.
	 *
	 * @param mixed $callback Callback as stored in WP_Hook.
	 */
	private static function callback_owner( mixed $callback ): string {
		try {
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new \ReflectionMethod( is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0], (string) $callback[1] );
			} elseif ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
				$ref = new \ReflectionMethod( $callback );
			} elseif ( $callback instanceof \Closure || ( is_string( $callback ) && function_exists( $callback ) ) ) {
				$ref = new \ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$ref = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				return 'unknown';
			}
		} catch ( \ReflectionException $e ) {
			return 'unknown';
		}
		$file = $ref->getFileName();
		return is_string( $file ) ? self::code_owner( $file ) : 'php';
	}

	/**
	 * "plugin-folder", "mu-plugins/file.php", "theme:folder", "wordpress" or "other:folder/file.php"
	 * for a PHP file.
	 */
	private static function code_owner( string $file ): string {
		$file = wp_normalize_path( $file );
		// This plugin and the active theme by their real folders too: on a copy where they are
		// linked in from elsewhere, PHP reports the target path.
		$own   = wp_normalize_path( dirname( __DIR__, 2 ) ) . '/';
		$theme = realpath( get_template_directory() );
		if ( str_starts_with( $file, $own ) ) {
			return 'gadgetim-core';
		}
		if ( is_string( $theme ) && str_starts_with( $file, wp_normalize_path( $theme ) . '/' ) ) {
			return 'theme:' . get_template();
		}
		foreach (
			[
				wp_normalize_path( WP_PLUGIN_DIR ) . '/'   => '',
				wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' => 'mu-plugins/',
				wp_normalize_path( get_theme_root() ) . '/' => 'theme:',
			] as $root => $prefix
		) {
			if ( str_starts_with( $file, $root ) ) {
				$rest = substr( $file, strlen( $root ) );
				return $prefix . ( 'mu-plugins/' === $prefix ? $rest : strtok( $rest, '/' ) );
			}
		}
		$abs = wp_normalize_path( ABSPATH );
		if ( str_starts_with( $file, $abs . 'wp-includes/' ) || str_starts_with( $file, $abs . 'wp-admin/' ) ) {
			return 'wordpress';
		}
		return 'other:' . basename( dirname( $file ) ) . '/' . basename( $file );
	}

	/** Hooks the stock-change check was taken off while a package sets stock (hook => priority). */
	private static array $stock_hooks = [];

	/**
	 * While a package sets stock (or the Tools tab puts an earlier stock back, Admin\PackageStock),
	 * WooCommerce sends no "low in stock" or "out of stock" e-mail. The
	 * shop's low-stock threshold is 2 (2026-11-27), so a stock of 2 is "low": a package is not a
	 * sale, and one e-mail per product would only fill the shop's inbox. WooCommerce 11.3 checks
	 * the threshold only for stock that orders change; other versions check it on every change.
	 */
	public static function quiet_stock_mail( bool $quiet ): void {
		if ( $quiet ) {
			add_filter( 'woocommerce_should_send_low_stock_notification', [ self::class, 'no_stock_mail' ], PHP_INT_MAX );
			add_filter( 'woocommerce_should_send_no_stock_notification', [ self::class, 'no_stock_mail' ], PHP_INT_MAX );
			foreach ( [ 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock' ] as $hook ) {
				$priority = has_action( $hook, 'wc_trigger_stock_change_actions' );
				if ( false !== $priority ) {
					remove_action( $hook, 'wc_trigger_stock_change_actions', (int) $priority );
					self::$stock_hooks[ $hook ] = (int) $priority;
				}
			}
			return;
		}
		remove_filter( 'woocommerce_should_send_low_stock_notification', [ self::class, 'no_stock_mail' ], PHP_INT_MAX );
		remove_filter( 'woocommerce_should_send_no_stock_notification', [ self::class, 'no_stock_mail' ], PHP_INT_MAX );
		foreach ( self::$stock_hooks as $hook => $priority ) {
			add_action( $hook, 'wc_trigger_stock_change_actions', $priority );
		}
		self::$stock_hooks = [];
	}

	/**
	 * Filter callback while a package sets stock: no stock e-mail.
	 */
	public static function no_stock_mail(): bool {
		return false;
	}

	/**
	 * The result line of a page.
	 */
	private static function page_result( ?WP_Post $page, string $action ): array {
		if ( ! $page instanceof WP_Post ) {
			return [ 'error' => __( 'WordPress did not save the page.', 'gadgetim-core' ) ];
		}
		return [
			'id'     => (int) $page->ID,
			'sku'    => '',
			'title'  => (string) $page->post_title,
			'action' => $action,
			'url'    => (string) get_permalink( $page ),
		];
	}

	/**
	 * Author of a new page: the user running the import, else the first administrator.
	 */
	private static function author(): int {
		$user = get_current_user_id();
		if ( $user > 0 ) {
			return $user;
		}
		$admins = get_users(
			[
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			]
		);
		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * A published page by its path (Persian slugs as written or percent-encoded), or null.
	 */
	private static function find_page( string $path ): ?WP_Post {
		$path = trim( rawurldecode( $path ), '/' );
		if ( '' === $path ) {
			return null;
		}
		$page = get_page_by_path( $path, OBJECT, 'page' );
		return $page instanceof WP_Post && 'publish' === $page->post_status ? $page : null;
	}

	/**
	 * Puts back the missing files of one media-library image.
	 *
	 * @param array    $m    Manifest entry: id (expected), file (uploads-relative path as the
	 *                       library stores it), files[] { path (uploads-relative), zip (entry in
	 *                       the package), sha1 }.
	 * @param callable $read Package reader.
	 */
	public static function restore_media( array $m, callable $read ): array {
		$file = ltrim( str_replace( '\\', '/', (string) ( $m['file'] ?? '' ) ), '/' );
		$aid  = '' !== $file ? self::find_attachment( (int) ( $m['id'] ?? 0 ), $file ) : 0;
		if ( $aid <= 0 ) {
			return [ 'error' => __( 'the image was not found in the media library.', 'gadgetim-core' ) ];
		}
		if ( (string) get_post_meta( $aid, '_wp_attached_file', true ) !== $file ) {
			return [ 'error' => __( 'the image in the media library has a different file name.', 'gadgetim-core' ) ];
		}
		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return [ 'error' => (string) $uploads['error'] ];
		}

		$own      = self::attachment_files( $aid, $file );
		$restored = 0;
		foreach ( (array) ( $m['files'] ?? [] ) as $f ) {
			$path = is_array( $f ) ? ltrim( str_replace( '\\', '/', (string) ( $f['path'] ?? '' ) ), '/' ) : '';
			if ( ! isset( $own[ $path ] ) ) {
				continue; // Not a file of this image: never written.
			}
			$target = trailingslashit( $uploads['basedir'] ) . $path;
			if ( file_exists( $target ) ) {
				continue;
			}
			$bytes = $read( (string) ( $f['zip'] ?? '' ) );
			if ( null === $bytes || ( isset( $f['sha1'] ) && sha1( $bytes ) !== (string) $f['sha1'] )
				|| false === @getimagesizefromstring( $bytes ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- damaged bytes are reported below.
				/* translators: %s: file name */
				return [ 'error' => sprintf( __( 'the copy of %s in the package is damaged.', 'gadgetim-core' ), wp_basename( $path ) ) ];
			}
			if ( ! wp_mkdir_p( dirname( $target ) )
				|| false === @file_put_contents( $target, $bytes ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- result checked.
				/* translators: %s: file name */
				return [ 'error' => sprintf( __( '%s could not be written to the uploads folder.', 'gadgetim-core' ), wp_basename( $path ) ) ];
			}
			@chmod( $target, fileperms( dirname( $target ) ) & 0000666 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- the mode WordPress gives uploads.
			++$restored;
		}

		$owner = get_post( (int) wp_get_post_parent_id( $aid ) );
		$shown = $owner instanceof WP_Post && 'publish' === $owner->post_status;
		return [
			'id'     => $aid,
			'sku'    => '',
			'title'  => $shown ? get_the_title( $owner ) : get_the_title( $aid ),
			'action' => $restored > 0 ? 'restored' : 'present',
			'url'    => $shown ? (string) get_permalink( $owner ) : (string) wp_get_attachment_url( $aid ),
			'files'  => $restored,
		];
	}

	/**
	 * The image whose stored file is $file: the expected ID when it matches, else the one this
	 * site has for that path; 0 when there is none.
	 */
	private static function find_attachment( int $expected, string $file ): int {
		if ( $expected > 0 && 'attachment' === get_post_type( $expected )
			&& (string) get_post_meta( $expected, '_wp_attached_file', true ) === $file ) {
			return $expected;
		}
		return (int) attachment_url_to_postid( trailingslashit( wp_get_upload_dir()['baseurl'] ) . $file );
	}

	/**
	 * Uploads-relative paths of an image's own files (the map's keys): the stored file, its
	 * sizes and the original of a scaled image.
	 *
	 * @return array<string,true>
	 */
	private static function attachment_files( int $aid, string $file ): array {
		$dir   = dirname( $file );
		$dir   = '.' === $dir ? '' : $dir . '/';
		$names = [ wp_basename( $file ) ];
		$meta  = wp_get_attachment_metadata( $aid );
		if ( is_array( $meta ) ) {
			foreach ( (array) ( $meta['sizes'] ?? [] ) as $size ) {
				if ( is_array( $size ) && ! empty( $size['file'] ) ) {
					$names[] = wp_basename( (string) $size['file'] );
				}
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$names[] = wp_basename( (string) $meta['original_image'] );
			}
		}
		$own = [];
		foreach ( $names as $name ) {
			$ext = strtolower( (string) substr( (string) strrchr( $name, '.' ), 1 ) );
			if ( in_array( $ext, self::IMAGE_TYPES, true ) ) {
				$own[ $dir . $name ] = true;
			}
		}
		return $own;
	}

	/**
	 * Category ids from ids, slugs or names (existing terms only).
	 *
	 * @param array $refs References.
	 * @return int[]
	 */
	private static function category_ids( array $refs ): array {
		$ids = [];
		foreach ( $refs as $ref ) {
			$tid = self::term_id( (string) $ref, 'product_cat' );
			if ( $tid ) {
				$ids[] = $tid;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Existing term id from an id, slug or name; 0 when there is none.
	 */
	private static function term_id( string $ref, string $taxonomy ): int {
		$ref = trim( $ref );
		if ( '' === $ref || ! taxonomy_exists( $taxonomy ) ) {
			return 0;
		}
		foreach ( ctype_digit( $ref ) ? [ 'id' ] : [ 'slug', 'name' ] as $by ) {
			$term = get_term_by( $by, 'slug' === $by ? sanitize_title( $ref ) : ( 'id' === $by ? (int) $ref : $ref ), $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				return (int) $term->term_id;
			}
		}
		return 0;
	}

	/**
	 * Stock: a quantity turns on stock management; otherwise in stock without a count.
	 *
	 * @param array $stock { quantity?: int, status?: instock|outofstock }.
	 */
	private static function apply_stock( WC_Product $product, array $stock ): void {
		if ( isset( $stock['quantity'] ) && is_numeric( $stock['quantity'] ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) $stock['quantity'] );
			$product->set_backorders( 'no' );
			return;
		}
		$product->set_manage_stock( false );
		$product->set_stock_status( 'outofstock' === ( $stock['status'] ?? '' ) ? 'outofstock' : 'instock' );
	}

	/**
	 * Price: a currency base (materialised into Toman by the Pricing module on save) or Toman.
	 *
	 * @param array $price { currency, regular, sale? }.
	 */
	private static function apply_price( WC_Product $product, array $price ): void {
		$num      = static fn( $v ): string => is_numeric( $v ) ? (string) ( 0 + $v ) : '';
		$regular  = $num( $price['regular'] ?? '' );
		$sale     = $num( $price['sale'] ?? '' );
		$currency = strtoupper( sanitize_key( (string) ( $price['currency'] ?? '' ) ) );
		if ( '' === $regular ) {
			return;
		}
		if ( '' !== $sale && (float) $sale >= (float) $regular ) {
			$sale = '';
		}
		if ( '' === $currency || in_array( $currency, [ 'IRT', 'TOMAN' ], true ) ) {
			$product->delete_meta_data( '_gtm_price_currency' );
			$product->set_regular_price( $regular );
			$product->set_sale_price( $sale );
			return;
		}
		$product->update_meta_data( '_gtm_price_currency', $currency );
		$product->update_meta_data( '_gtm_base_regular_price', $regular );
		$product->update_meta_data( '_gtm_base_sale_price', $sale );

		// With the currency pricing plugin active, its fields carry the price (Pricing\Handover).
		if ( Handover::active() && Handover::apply_to_product( $product, $currency, $regular, $sale ) ) {
			if ( class_exists( 'CRS_Product_Pricing' ) && method_exists( \CRS_Product_Pricing::instance(), 'apply_stored_prices' ) ) {
				\CRS_Product_Pricing::instance()->apply_stored_prices( $product );
			}
		}
	}

	/**
	 * Copies one image from the package into the media library.
	 *
	 * @param array    $image   { file, title, caption, alt, description }.
	 * @param callable $read    Package reader.
	 * @param int      $post_id Product.
	 */
	private static function import_image( array $image, callable $read, int $post_id ): int {
		$file = basename( (string) ( $image['file'] ?? '' ) );
		$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( '' === $file || ! in_array( $ext, self::IMAGE_TYPES, true ) ) {
			return 0;
		}
		$bytes = $read( 'images/' . $file );
		if ( null === $bytes || '' === $bytes ) {
			return 0;
		}
		$upload = wp_upload_bits( sanitize_file_name( $file ), null, $bytes );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}
		$type = wp_check_filetype( $upload['file'] );
		$aid  = wp_insert_attachment(
			[
				'post_title'     => sanitize_text_field( (string) ( $image['title'] ?? '' ) ),
				'post_excerpt'   => sanitize_text_field( (string) ( $image['caption'] ?? '' ) ),
				'post_content'   => sanitize_text_field( (string) ( $image['description'] ?? '' ) ),
				'post_mime_type' => (string) ( $type['type'] ?? 'image/webp' ),
				'post_status'    => 'inherit',
			],
			$upload['file'],
			$post_id,
			true
		);
		if ( is_wp_error( $aid ) || ! $aid ) {
			return 0;
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		wp_update_attachment_metadata( (int) $aid, wp_generate_attachment_metadata( (int) $aid, $upload['file'] ) );
		update_post_meta( (int) $aid, '_wp_attachment_image_alt', sanitize_text_field( (string) ( $image['alt'] ?? '' ) ) );
		return (int) $aid;
	}

	/**
	 * Copies the en/ar texts of a page about to be replaced into META_PREV_TRANSLATIONS, the way a
	 * replaced term text goes to _gtm_drop_prev_desc (revisions hold only the Persian texts).
	 *
	 * @param string[] $langs Languages the package writes.
	 */
	private static function keep_previous_translations( int $id, array $langs ): void {
		$prev = [];
		foreach ( $langs as $lang ) {
			$lang = sanitize_key( (string) $lang );
			foreach ( self::TRANSLATED as $field ) {
				$value = PostTranslations::raw( $id, $field, $lang );
				if ( '' !== $value ) {
					$prev[ $lang ][ $field ] = $value;
				}
			}
		}
		if ( $prev ) {
			update_post_meta( $id, self::META_PREV_TRANSLATIONS, wp_slash( (string) wp_json_encode( $prev, JSON_UNESCAPED_UNICODE ) ) );
		}
	}

	/**
	 * en/ar texts, slugs and specs; a language with a title is published.
	 *
	 * @param array  $translations lang => fields.
	 * @param string $type         Post type, for slug conflicts (specs are product only).
	 */
	private static function apply_translations( int $id, array $translations, string $type = 'product' ): void {
		foreach ( $translations as $lang => $t ) {
			$lang = sanitize_key( (string) $lang );
			if ( ! is_array( $t ) || empty( $t['title'] ) ) {
				continue;
			}
			foreach ( self::TRANSLATED as $field ) {
				if ( isset( $t[ $field ] ) ) {
					PostTranslations::set( $id, $field, $lang, (string) $t[ $field ] );
				}
			}
			if ( ! empty( $t['slug'] ) ) {
				$slug = Slugs::validate( (string) $t['slug'], $lang, $type, $id );
				if ( '' !== $slug ) {
					PostTranslations::set( $id, 'slug', $lang, $slug );
				}
			}
			if ( 'product' === $type && isset( $t['specs'] ) ) {
				// update_post_meta() unslashes its value: unprotected, a quote inside a row (\") broke
				// the JSON and the whole English table of a product was saved empty (2026-11-15).
				update_post_meta( $id, ProductExtras::META_SPECS . '_' . $lang, wp_slash( ProductExtras::sanitize_specs( wp_json_encode( $t['specs'] ) ) ) );
			}
			if ( 'product' === $type && isset( $t['guarantee'] ) ) {
				$guarantee = ProductExtras::sanitize_guarantee( $t['guarantee'] );
				if ( '' !== $guarantee ) {
					update_post_meta( $id, ProductExtras::META_GUARANTEE . '_' . $lang, wp_slash( $guarantee ) );
				} else {
					delete_post_meta( $id, ProductExtras::META_GUARANTEE . '_' . $lang );
				}
			}
			PostTranslations::set( $id, 'status', $lang, 'published' );
		}
	}

	/**
	 * Moves a processed package into done/ or failed/ (never imported twice).
	 *
	 * @return string Where it went ('' when it could not be moved and was deleted).
	 */
	public static function archive( string $path, bool $is_zip, string $to ): string {
		$dir = self::dir() . '/' . $to;
		wp_mkdir_p( $dir );
		$src  = $is_zip ? $path : dirname( $path );
		$dest = $dir . '/' . gmdate( 'Ymd-His' ) . '-' . basename( $src );
		if ( @rename( $src, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- result checked.
			return $dest;
		}
		if ( $is_zip ) {
			@unlink( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- never import twice.
		}
		return '';
	}

	/**
	 * Appends the run to gadgetim-drop/log.txt.
	 */
	public static function log( array $result ): void {
		$lines = [ gmdate( 'c' ) . ' ' . $result['package'] ];
		foreach ( $result['items'] as $i ) {
			if ( 'update' === ( $result['kind'] ?? '' ) ) {
				$lines[] = '  ' . $i['action'] . ' ' . $i['title']
					. ( isset( $i['to'] ) ? ' ' . $i['from'] . ' -> ' . $i['to'] : '' );
				continue;
			}
			$sku     = (string) ( $i['sku'] ?? '' );
			$lines[] = '  ' . $i['action'] . ' #' . $i['id'] . ( '' !== $sku ? ' ' . $sku : '' )
				. ( isset( $i['files'] ) ? ' files=' . (int) $i['files'] : '' )
				. ( isset( $i['quantity'] ) ? ' quantity=' . (int) $i['quantity'] : '' )
				. ( isset( $i['changed'] ) ? ' changed=' . (int) $i['changed'] . ' same=' . (int) ( $i['same'] ?? 0 ) . ' kept=' . (int) ( $i['kept'] ?? 0 ) . ' was_out=' . (int) ( $i['was_out'] ?? 0 ) . ' failed=' . (int) ( $i['failed'] ?? 0 ) : '' )
				. ( isset( $i['brand'] ) ? ' brand=' . $i['brand'] : '' )
				. ( isset( $i['field'] ) ? ' field=' . $i['field'] : '' )
				. ' ' . $i['url'];
			foreach ( (array) ( $i['details'] ?? [] ) as $detail ) {
				$lines[] = '    ' . $detail;
			}
		}
		foreach ( $result['errors'] as $e ) {
			$lines[] = '  ERROR ' . $e;
		}
		@file_put_contents( self::dir() . '/log.txt', implode( "\n", $lines ) . "\n", FILE_APPEND ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- best effort log.
	}

	/**
	 * What happened to an item, for the notice.
	 *
	 * @param array $i Result item.
	 */
	private static function action_label( array $i ): string {
		$action = (string) ( $i['action'] ?? '' );
		if ( str_starts_with( $action, 'stock' ) ) {
			$label = match ( $action ) {
				/* translators: %d: stock quantity */
				'stock'      => sprintf( __( 'stock set to %d', 'gadgetim-core' ), (int) ( $i['quantity'] ?? 0 ) ),
				/* translators: %d: stock quantity */
				'stock_same' => sprintf( __( 'unchanged: the stock was already %d', 'gadgetim-core' ), (int) ( $i['quantity'] ?? 0 ) ),
				'stock_kept' => __( 'unchanged: it keeps the stock the shop or an order gave it', 'gadgetim-core' ),
				/* translators: 1: stock quantity, 2: number of products changed, 3: how many of them were out of stock, 4: products that already had this stock */
				default      => (int) ( $i['failed'] ?? 0 ) > 0
					/* translators: 1: stock quantity, 2: number of products changed, 3: how many of them were out of stock, 4: products that already had this stock, 5: products whose stock could not be set */
					? sprintf( __( 'stock set to %1$d for %2$d products, %3$d of which were out of stock; %4$d already had this stock; %5$d could not be changed (reasons below)', 'gadgetim-core' ), (int) ( $i['quantity'] ?? 0 ), (int) ( $i['changed'] ?? 0 ), (int) ( $i['was_out'] ?? 0 ), (int) ( $i['same'] ?? 0 ), (int) $i['failed'] )
					: sprintf( __( 'stock set to %1$d for %2$d products, %3$d of which were out of stock; %4$d already had this stock', 'gadgetim-core' ), (int) ( $i['quantity'] ?? 0 ), (int) ( $i['changed'] ?? 0 ), (int) ( $i['was_out'] ?? 0 ), (int) ( $i['same'] ?? 0 ) ),
			};
			if ( 'stock_all' === $action && (int) ( $i['kept'] ?? 0 ) > 0 ) {
				/* translators: %d: number of products */
				$label .= sprintf( __( '; %d kept the stock the shop or an order gave them', 'gadgetim-core' ), (int) $i['kept'] );
			}
			return str_starts_with( get_user_locale(), 'fa' ) ? Digits::for_lang( $label, 'fa', false ) : $label;
		}
		return match ( $action ) {
			'created'       => __( 'added', 'gadgetim-core' ),
			'product_texts' => __( 'texts updated; the price and stock the shop set were kept', 'gadgetim-core' ),
			'image'         => __( 'featured image added', 'gadgetim-core' ),
			'kept'          => __( 'kept: the page already has a featured image', 'gadgetim-core' ),
			/* translators: %d: number of files */
			'restored'      => sprintf( __( 'image files put back: %d', 'gadgetim-core' ), (int) ( $i['files'] ?? 0 ) ),
			'present'       => __( 'nothing to put back: the files are in place', 'gadgetim-core' ),
			'kept_text'     => __( 'kept: the page exists and the package does not replace it', 'gadgetim-core' ),
			'term'          => __( 'introduction text added', 'gadgetim-core' ),
			/* translators: %s: brand name */
			'brand'         => sprintf( __( 'brand set to %s', 'gadgetim-core' ), (string) ( $i['brand'] ?? '' ) ),
			/* translators: %s: field and language, e.g. specs/fa */
			'text'          => sprintf( __( 'text corrected: %s', 'gadgetim-core' ), (string) ( $i['field'] ?? '' ) ),
			/* translators: %s: brand name */
			'brand_same'    => sprintf( __( 'unchanged: the brand was already %s', 'gadgetim-core' ), (string) ( $i['brand'] ?? '' ) ),
			'term_kept'     => __( 'kept: the category already has a text', 'gadgetim-core' ),
			/* translators: 1: old version, 2: new version */
			'code_updated'  => sprintf( __( 'updated from %1$s to %2$s', 'gadgetim-core' ), (string) ( $i['from'] ?? '' ), (string) ( $i['to'] ?? '' ) ),
			/* translators: %s: version number */
			'code_same'     => sprintf( __( 'already version %s', 'gadgetim-core' ), (string) ( $i['to'] ?? '' ) ),
			'queued'        => __( 'content package: imported right after this', 'gadgetim-core' ),
			'setting'          => __( 'setting changed', 'gadgetim-core' ),
			'setting_same'     => __( 'unchanged: the setting already had this value', 'gadgetim-core' ),
			'setting_kept'     => __( 'kept: the setting was changed on the site, so the package left it', 'gadgetim-core' ),
			/* translators: %s: category names */
			'categories'       => sprintf( __( 'category added: %s', 'gadgetim-core' ), (string) ( $i['category'] ?? '' ) ),
			'categories_same'  => __( 'unchanged: the product already has these categories', 'gadgetim-core' ),
			/* translators: %s: the old name */
			'term_name'        => sprintf( __( 'renamed; the old name was %s', 'gadgetim-core' ), (string) ( $i['from'] ?? '' ) ),
			'term_name_same'   => __( 'unchanged: the category already has this name', 'gadgetim-core' ),
			'term_name_kept'   => __( 'kept: the category was renamed on the site, so the package left it', 'gadgetim-core' ),
			/* translators: %s: field and language, e.g. specs/fa */
			'page_text'        => sprintf( __( 'text corrected: %s', 'gadgetim-core' ), (string) ( $i['field'] ?? '' ) ),
			'page_text_same'   => __( 'unchanged: the page already has this text', 'gadgetim-core' ),
			/* translators: %s: version number */
			'plugin_installed' => sprintf( __( 'installed and switched on (version %s) with the recommended settings', 'gadgetim-core' ), (string) ( $i['version'] ?? '' ) ),
			'plugin_present'   => __( 'kept: the plugin is already installed, with the settings of the site', 'gadgetim-core' ),
			default         => __( 'updated', 'gadgetim-core' ),
		};
	}

	/**
	 * admin_notices: results not shown yet (oldest first, so an update package comes before the
	 * content it brought), with links to the products and pages.
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$waiting = self::waiting();
		if ( $waiting ) {
			echo '<div class="notice notice-info"><p>' . esc_html( self::waiting_text( $waiting ) ) . '</p></div>';
		}

		$all     = (array) get_option( self::RESULTS, [] );
		$changed = false;
		foreach ( array_reverse( $all, true ) as $k => $r ) {
			if ( ! is_array( $r ) || ! empty( $r['seen'] ) ) {
				continue;
			}
			echo '<div class="notice ' . esc_attr( 'notice-' . self::state( $r ) ) . ' is-dismissible"><p><strong>';
			echo esc_html( self::heading( $r ) );
			echo '</strong></p>';
			self::result_list( $r, PHP_INT_MAX );
			echo '</div>';
			$all[ $k ]['seen'] = true;
			$changed           = true;
		}
		// A preloaded page, or the dashboard an update package loads to check itself, is never looked
		// at: the notices wait for the real visit.
		if ( $changed && ! self::speculative() && ! isset( $_GET['wp_scrape_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only tells the update's own check apart.
			update_option( self::RESULTS, $all, false );
		}
	}

	/**
	 * wp_dashboard_setup: the «Gadgetim packages» box on the dashboard home, at the top. It keeps
	 * the last results whether or not their one-time notice was seen.
	 */
	public static function dashboard_widget(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'gadgetim_drop', __( 'Gadgetim packages', 'gadgetim-core' ), [ self::class, 'render_widget' ], null, null, 'normal', 'high' );
	}

	/**
	 * The dashboard box: what waits in the drop folder, then the last five results, newest first.
	 */
	public static function render_widget(): void {
		$waiting = self::waiting();
		if ( $waiting ) {
			echo '<p><strong>' . esc_html( self::waiting_text( $waiting ) ) . '</strong></p>';
		}
		$all = array_slice( array_values( array_filter( (array) get_option( self::RESULTS, [] ), 'is_array' ) ), 0, 5 );
		if ( ! $all ) {
			echo '<p>' . esc_html__( 'No package has been processed yet. Put an update package into wp-content/gadgetim-drop/ and open the dashboard.', 'gadgetim-core' ) . '</p>';
			return;
		}
		$colors = [
			'success' => '#00a32a',
			'warning' => '#dba617',
			'error'   => '#d63638',
		];
		echo '<ul style="margin:0">';
		foreach ( $all as $r ) {
			$state = self::state( $r );
			echo '<li style="margin:0 0 14px;padding:0 0 10px;border-bottom:1px solid #f0f0f1">';
			echo '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;margin-inline-end:6px;background:' . esc_attr( $colors[ $state ] ) . '"></span>';
			echo '<strong>' . esc_html( self::heading( $r ) ) . '</strong>';
			echo '<br><span style="color:#646970">' . esc_html( self::when( (int) ( $r['time'] ?? 0 ) ) ) . ' — ' . esc_html( self::state_label( $state ) ) . '</span>';
			self::result_list( $r, 4 );
			echo '</li>';
		}
		echo '</ul>';
		self::package_stock_line();
		echo '<p style="color:#646970;margin-bottom:0">' . esc_html__( 'Every line is also kept in wp-content/gadgetim-drop/log.txt.', 'gadgetim-core' ) . '</p>';
	}

	/**
	 * In the dashboard box: how many products still have a stock a package set, with a link to the
	 * Tools list where their earlier stock can be put back (administrators only, like the Tools tab).
	 */
	private static function package_stock_line(): void {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( Admin\PackageStock::class ) ) {
			return;
		}
		$count = count( Admin\PackageStock::rows() );
		if ( $count <= 0 ) {
			return;
		}
		/* translators: %d: number of products */
		$text = sprintf( _n( '%d product still has the stock a Gadgetim stock package set.', '%d products still have the stock a Gadgetim stock package set.', $count, 'gadgetim-core' ), $count );
		if ( str_starts_with( get_user_locale(), 'fa' ) ) {
			$text = Digits::for_lang( $text, 'fa', false );
		}
		echo '<p style="margin:0 0 10px;padding:8px 10px;background:#fcf9e8;border-inline-start:3px solid #dba617">' . esc_html( $text ) . ' ';
		echo '<a href="' . esc_url( Admin\PackageStock::url() ) . '">' . esc_html__( 'See the stock each one had before, and put it back', 'gadgetim-core' ) . '</a></p>';
	}

	/**
	 * success, warning (done with errors) or error (nothing done).
	 */
	private static function state( array $r ): string {
		return empty( $r['errors'] ) ? 'success' : ( empty( $r['items'] ) ? 'error' : 'warning' );
	}

	/**
	 * The state in words.
	 */
	private static function state_label( string $state ): string {
		return match ( $state ) {
			'success' => __( 'done', 'gadgetim-core' ),
			'warning' => __( 'done, with the warnings below', 'gadgetim-core' ),
			default   => __( 'not applied', 'gadgetim-core' ),
		};
	}

	/**
	 * First line of a result.
	 */
	private static function heading( array $r ): string {
		return 'update' === ( $r['kind'] ?? '' )
			/* translators: %s: update package file name */
			? sprintf( __( 'Update package %s was applied:', 'gadgetim-core' ), (string) ( $r['package'] ?? '' ) )
			/* translators: %s: package file name */
			: sprintf( __( 'Package %s was imported:', 'gadgetim-core' ), (string) ( $r['package'] ?? '' ) );
	}

	/**
	 * The item lines of a result (the first $show, the rest folded) and all its errors.
	 */
	private static function result_list( array $r, int $show ): void {
		$lines = [];
		foreach ( (array) ( $r['items'] ?? [] ) as $i ) {
			$i     = (array) $i;
			$title = esc_html( (string) ( $i['title'] ?? '' ) );
			if ( '' !== (string) ( $i['url'] ?? '' ) ) {
				$title = '<a href="' . esc_url( (string) $i['url'] ) . '" target="_blank">' . $title . '</a>';
			}
			$lines[] = '<li>' . $title . ' (' . esc_html( self::action_label( $i ) ) . ')</li>';
		}
		$ul = '<ul style="list-style:disc;padding-inline-start:20px;margin:6px 0 0">';
		echo $ul . implode( '', array_slice( $lines, 0, $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		foreach ( (array) ( $r['errors'] ?? [] ) as $e ) {
			echo '<li style="color:#b32d2e">' . esc_html( (string) $e ) . '</li>';
		}
		echo '</ul>';
		if ( count( $lines ) > $show ) {
			/* translators: %d: number of further lines */
			$more = sprintf( __( '%d more', 'gadgetim-core' ), count( $lines ) - $show );
			if ( str_starts_with( get_user_locale(), 'fa' ) && class_exists( Digits::class ) ) {
				$more = Digits::for_lang( $more, 'fa', false );
			}
			echo '<details style="margin-top:4px"><summary style="cursor:pointer">' . esc_html( $more ) . '</summary>';
			echo $ul . implode( '', array_slice( $lines, $show ) ) . '</ul></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
	}

	/**
	 * Date and time of a result: Jalali for a Persian dashboard, the site's format otherwise.
	 */
	private static function when( int $time ): string {
		if ( $time <= 0 ) {
			return '';
		}
		if ( str_starts_with( get_user_locale(), 'fa' ) && class_exists( Jalali::class ) ) {
			return Jalali::format( $time, 'j F Y، H:i', 'fa' );
		}
		return (string) wp_date( 'Y-m-d H:i', $time );
	}

	/**
	 * Packages waiting in the drop folder (zip names and extracted folders).
	 *
	 * @return string[]
	 */
	private static function waiting(): array {
		$dir = self::dir();
		return array_map(
			'basename',
			array_merge( glob( $dir . '/*.zip' ) ?: [], array_map( 'dirname', glob( $dir . '/*/manifest.json' ) ?: [] ) )
		);
	}

	/**
	 * What the waiting packages are doing, for the notice and the dashboard box.
	 *
	 * @param string[] $waiting Package names.
	 */
	private static function waiting_text( array $waiting ): string {
		$names = implode( '، ', $waiting );
		if ( get_transient( self::LOCK ) ) {
			/* translators: %s: package file names */
			return sprintf( __( 'Being applied right now: %s. Refresh this page in a few seconds.', 'gadgetim-core' ), $names );
		}
		/* translators: %s: package file names */
		return sprintf( __( 'Waiting in the drop folder: %s. An update package is applied when an administrator opens the dashboard; content packages also within the hour.', 'gadgetim-core' ), $names );
	}
}
