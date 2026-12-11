<?php
/**
 * Builds a content package for the site's drop folder (gadgetim-core Import\Drop, posts[] and
 * terms[]) from the Local site: pages written or rewritten here, and the introduction texts of
 * product categories and brands, in every language. The live database is a different one, so
 * this is how content reaches the live site (SEO engineer, 2026-11-16).
 *
 * Runs inside WordPress:
 *   "$PHP" -c "$INI" -d display_startup_errors=0 tools/wp-bootstrap.php tools/build-content-drop.php <out.zip> <list.json>
 *
 * list.json:
 *   {
 *     "posts": [ { "id": 7012 }, { "id": 851, "live_id": 851, "replace": true } ],
 *     "terms": [ { "taxonomy": "product_cat", "id": 45, "live_id": 45, "replace": true } ]
 *   }
 * - posts: Local page IDs. Without "live_id" the page is new on the live site and is created only
 *   where no page answers yet. With "live_id" (the ID the live site has at that address) and
 *   "replace", the live page's texts are replaced; WordPress keeps the old ones as a revision.
 *   The featured image travels with a page that is new or that the live site shows without one.
 * - terms: Local term IDs. "replace" swaps a text the live term already has (the old one is kept
 *   in its meta); without it only an empty text is filled. "live_id" guards the address.
 * - "translations": false on a row ships the Persian texts only. The live site writes every en/ar
 *   field a package carries, so a row whose translations were not worked on leaves them out
 *   (SEO run, 2026-11-26: Local holds en/ar category texts that were never checked against live).
 * - stock: copied into the package as it is, for example [ { "products": "all", "quantity": 2,
 *   "expect": "unmanaged" } ] (owner, 2026-11-27: every product to a stock of 2), or { "sku": "…",
 *   "quantity": N, "expect": M } for one product. "expect" is required: the live site changes only
 *   a product that still has that stock (a quantity, or "unmanaged"), so a stock the shop set or
 *   an order lowered is never overwritten (owner, 2026-11-30; gadgetim-core 1.10.0 refuses a row
 *   without it). Only the stock changes: texts, prices and categories stay. A list may hold stock
 *   alone. The shop owns stock: ship a row only when the owner asks for one.
 * - brands: Local product IDs and the brand each gets, for example [ { "id": 613, "brand": "jbl" } ]
 *   (SEO run, 2026-11-28). The product's slug travels with the entry as a guard, so the live site
 *   refuses a different product at that ID; "replace": true swaps a brand the product has.
 * - product_texts: exact corrections of product texts, already made on Local, for example
 *   [ { "id": 582, "field": "subtitle", "lang": "fa", "find": "Air Touch", "replace": "Auracast" } ]
 *   (SEO run, 2026-11-29). Fields: content, excerpt, subtitle, specs, faq, seo_title, seo_desc;
 *   lang fa, en or ar; "count" (default 1) is how often "find" must occur in the live text. The
 *   builder checks that Local already holds the corrected text ("replace", at least "count" times,
 *   and no "find" left) and adds the product's slug as a guard. "live_id" is the product's ID on the live site
 *   when a package made it there with another ID than on Local. An empty "replace" deletes the text: for a
 *   spec row, empty its value and then its label, and the live site drops the row.
 */

declare( strict_types=1 );

use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\I18n\PostTranslations;
use Gadgetim\Core\I18n\TermTranslations;
use Gadgetim\Core\Seo\Meta;

$args = array_values( array_slice( $argv ?? [], 1 ) );
if ( 2 !== count( $args ) ) {
	fwrite( STDERR, "usage: tools/wp-bootstrap.php tools/build-content-drop.php <out.zip> <list.json>\n" );
	exit( 1 );
}
[ $out, $list ] = $args;
$want = json_decode( (string) file_get_contents( $list ), true );
$owner_keys = [ 'settings', 'product_cats', 'term_names', 'page_texts', 'plugins' ];
$has_owner  = is_array( $want ) && (bool) array_filter( array_map( static fn( string $k ): bool => ! empty( $want[ $k ] ), $owner_keys ) );
if ( ! is_array( $want ) || ( empty( $want['posts'] ) && empty( $want['terms'] ) && empty( $want['stock'] ) && empty( $want['brands'] ) && empty( $want['product_texts'] ) && ! $has_owner ) ) {
	fwrite( STDERR, "bad list: $list\n" );
	exit( 1 );
}

$langs    = Languages::secondary_codes();
$posts    = [];
$terms    = [];
$files    = [];
$problems = [];

foreach ( (array) ( $want['posts'] ?? [] ) as $n => $row ) {
	$id   = (int) ( $row['id'] ?? 0 );
	$post = $id > 0 ? get_post( $id ) : null;
	if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || 'publish' !== $post->post_status ) {
		$problems[] = "posts[$n]: #$id is not a published page";
		continue;
	}
	$live = (int) ( $row['live_id'] ?? 0 );
	if ( ! empty( $row['replace'] ) && $live <= 0 ) {
		$problems[] = "posts[$n]: \"replace\" needs the live_id of the page on the live site";
		continue;
	}
	$entry = [
		'path' => rawurldecode( get_page_uri( $post ) ),
		'fa'   => [
			'title'     => $post->post_title,
			'content'   => $post->post_content,
			'excerpt'   => $post->post_excerpt,
			'seo_title' => (string) get_post_meta( $id, '_gtm_seo_title', true ),
			'seo_desc'  => (string) get_post_meta( $id, '_gtm_seo_desc', true ),
		],
	];
	if ( $live > 0 ) {
		$entry['id'] = $live;
	}
	if ( ! empty( $row['replace'] ) ) {
		$entry['replace'] = true;
	}
	$template = (string) get_post_meta( $id, '_wp_page_template', true );
	if ( '' !== $template ) {
		$entry['template'] = $template;
	}
	if ( $post->menu_order ) {
		$entry['menu_order'] = (int) $post->menu_order;
	}
	foreach ( false === ( $row['translations'] ?? true ) ? [] : $langs as $lang ) {
		$t = PostTranslations::all( $id, $lang );
		if ( '' === ( $t['title'] ?? '' ) ) {
			continue;
		}
		$entry['translations'][ $lang ] = array_filter(
			[
				'title'     => $t['title'] ?? '',
				'content'   => $t['content'] ?? '',
				'excerpt'   => $t['excerpt'] ?? '',
				'seo_title' => $t['seo_title'] ?? '',
				'seo_desc'  => $t['seo_desc'] ?? '',
				'slug'      => rawurldecode( (string) ( $t['slug'] ?? '' ) ),
			],
			static fn( $v ): bool => '' !== (string) $v
		);
	}
	$thumb = (int) get_post_thumbnail_id( $id );
	$file  = $thumb ? (string) get_attached_file( $thumb ) : '';
	if ( '' !== $file && is_file( $file ) ) {
		$name = basename( $file );
		if ( isset( $files[ 'images/' . $name ] ) ) {
			$problems[] = "posts[$n]: two pages use the image file name $name";
			continue;
		}
		$files[ 'images/' . $name ] = $file;
		$entry['image']             = [
			'file'        => $name,
			'title'       => get_the_title( $thumb ),
			'alt'         => (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ),
			'caption'     => (string) wp_get_attachment_caption( $thumb ),
			'description' => (string) get_post_field( 'post_content', $thumb, 'raw' ),
			'text_lang'   => (string) get_post_meta( $thumb, Meta::META_TEXT_LANG, true ),
		];
	}
	$posts[] = $entry;
}

foreach ( (array) ( $want['terms'] ?? [] ) as $n => $row ) {
	$taxonomy = (string) ( $row['taxonomy'] ?? 'product_cat' );
	$term     = get_term( (int) ( $row['id'] ?? 0 ), $taxonomy );
	if ( ! $term instanceof WP_Term ) {
		$problems[] = "terms[$n]: no $taxonomy term #" . (int) ( $row['id'] ?? 0 );
		continue;
	}
	if ( '' === trim( (string) $term->description ) ) {
		$problems[] = "terms[$n]: {$term->name} has no text on this site";
		continue;
	}
	$entry = [
		'taxonomy' => $taxonomy,
		'slug'     => rawurldecode( $term->slug ),
		'fa'       => [ 'desc' => $term->description ],
	];
	if ( ! empty( $row['live_id'] ) ) {
		$entry['id'] = (int) $row['live_id'];
	}
	if ( ! empty( $row['replace'] ) ) {
		$entry['replace'] = true;
	}
	foreach ( false === ( $row['translations'] ?? true ) ? [] : $langs as $lang ) {
		$t = TermTranslations::all( (int) $term->term_id, $lang );
		$t = array_filter(
			[
				'name'   => $t['name'] ?? '',
				'desc'   => $t['desc'] ?? '',
				'status' => $t['status'] ?? '',
			],
			static fn( $v ): bool => '' !== (string) $v
		);
		if ( $t ) {
			$entry['translations'][ $lang ] = $t;
		}
	}
	$terms[] = $entry;
}

$stock = [];
foreach ( (array) ( $want['stock'] ?? [] ) as $n => $row ) {
	$qty    = is_array( $row ) ? ( $row['quantity'] ?? null ) : null;
	$target = is_array( $row ) && ( 'all' === ( $row['products'] ?? '' ) || '' !== (string) ( $row['sku'] ?? '' ) || (int) ( $row['id'] ?? 0 ) > 0 );
	$expect = is_array( $row ) ? ( $row['expect'] ?? null ) : null;
	$known  = 'unmanaged' === $expect || ( is_int( $expect ) && $expect >= 0 );
	if ( ! is_int( $qty ) || $qty < 0 || ! $target ) {
		$problems[] = "stock[$n]: needs a whole quantity of 0 or more, and \"products\": \"all\", a sku or an id";
		continue;
	}
	if ( ! $known ) {
		$problems[] = "stock[$n]: needs \"expect\", the stock the product has now on the live site (a whole quantity, or \"unmanaged\"); the live site never overwrites a stock the shop set";
		continue;
	}
	$stock[] = $row;
}

$brands = [];
foreach ( (array) ( $want['brands'] ?? [] ) as $n => $row ) {
	$id      = is_array( $row ) ? (int) ( $row['id'] ?? 0 ) : 0;
	$product = $id > 0 ? wc_get_product( $id ) : null;
	$slug    = is_array( $row ) ? sanitize_title( (string) ( $row['brand'] ?? '' ) ) : '';
	$term    = '' !== $slug ? get_term_by( 'slug', $slug, Gadgetim\Core\Catalog\Brands::TAXONOMY ) : null;
	if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() ) {
		$problems[] = "brands[$n]: #$id is not a published product";
		continue;
	}
	if ( ! $term instanceof WP_Term ) {
		$problems[] = "brands[$n]: no brand with the slug \"$slug\"";
		continue;
	}
	$entry = [
		'id'    => $id,
		'slug'  => rawurldecode( (string) $product->get_slug( 'edit' ) ),
		'brand' => (string) $term->slug,
	];
	if ( ! empty( $row['replace'] ) ) {
		$entry['replace'] = true;
	}
	$brands[] = $entry;
}

$texts  = [];
$fields = Gadgetim\Core\Import\Drop::TEXT_FIELDS;
foreach ( (array) ( $want['product_texts'] ?? [] ) as $n => $row ) {
	$id      = is_array( $row ) ? (int) ( $row['id'] ?? 0 ) : 0;
	$product = $id > 0 ? wc_get_product( $id ) : null;
	$field   = is_array( $row ) ? (string) ( $row['field'] ?? '' ) : '';
	$lang    = is_array( $row ) ? (string) ( $row['lang'] ?? 'fa' ) : '';
	$find    = is_array( $row ) ? (string) ( $row['find'] ?? '' ) : '';
	$repl    = is_array( $row ) ? (string) ( $row['replace'] ?? '' ) : '';
	$count   = is_array( $row ) ? max( 1, (int) ( $row['count'] ?? 1 ) ) : 1;
	if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() ) {
		$problems[] = "product_texts[$n]: #$id is not a published product";
		continue;
	}
	if ( ! isset( $fields[ $field ] ) || ! in_array( $lang, Languages::codes(), true ) || '' === $find || $find === $repl ) {
		$problems[] = "product_texts[$n]: needs a known field and language, and different find and replace texts";
		continue;
	}
	$spec = $fields[ $field ];
	$now  = 'fa' === $lang && '' !== $spec['post']
		? (string) get_post_field( $spec['post'], $id, 'raw' )
		: (string) get_post_meta( $id, 'fa' === $lang ? $spec['meta'] : $spec['meta'] . '_' . $lang, true );
	if ( $spec['json'] ) {
		// Specs and FAQ are JSON: the live site counts inside their text values, so check those.
		$values = [];
		$data   = json_decode( $now, true );
		if ( is_array( $data ) ) {
			array_walk_recursive(
				$data,
				static function ( $v ) use ( &$values ): void {
					if ( is_string( $v ) ) {
						$values[] = $v;
					}
				}
			);
		}
		$now = implode( "\n", $values );
	}
	// An empty "replace" deletes the text (the live site accepts it; a spec row whose label and value are both
	// emptied is dropped), so only "no find left" can be checked for it.
	if ( ( '' !== $repl && substr_count( $now, $repl ) < $count ) || ( ! str_contains( $repl, $find ) && str_contains( $now, $find ) ) ) {
		$problems[] = "product_texts[$n]: #$id $field/$lang on Local does not hold the corrected text yet";
		continue;
	}
	$texts[] = [
		// The live ID when a product made by a package has another ID there (the slug guard stays).
		'id'      => (int) ( $row['live_id'] ?? $id ),
		'slug'    => rawurldecode( (string) $product->get_slug( 'edit' ) ),
		'field'   => $field,
		'lang'    => $lang,
		'find'    => $find,
		'replace' => $repl,
		'count'   => $count,
	];
}

// The owner's own tasks (gadgetim-core Import\OwnerTasks, 2026-12-11). The IDs and guards are the live
// site's: these entries name things that may not exist on Local, so they are checked for shape only,
// and the live site checks every guard before it changes anything.
$owner = [];
foreach ( (array) ( $want['settings'] ?? [] ) as $n => $row ) {
	$key = is_array( $row ) ? (string) ( $row['key'] ?? '' ) : '';
	$ok  = in_array( $key, Gadgetim\Core\Import\OwnerTasks::SETTINGS, true )
		&& ( is_array( $row['replace_item'] ?? null ) || ( array_key_exists( 'expect', $row ) && array_key_exists( 'value', $row ) ) );
	if ( ! $ok ) {
		$problems[] = "settings[$n]: needs an allowed \"key\", and \"expect\" with \"value\", or \"replace_item\"";
		continue;
	}
	$owner['settings'][] = $row;
}
foreach ( (array) ( $want['product_cats'] ?? [] ) as $n => $row ) {
	if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) <= 0 || '' === (string) ( $row['slug'] ?? '' ) || empty( $row['add'] ) ) {
		$problems[] = "product_cats[$n]: needs the live \"id\", the product's \"slug\" as a guard, and \"add\"";
		continue;
	}
	$owner['product_cats'][] = $row;
}
foreach ( (array) ( $want['term_names'] ?? [] ) as $n => $row ) {
	if ( ! is_array( $row ) || ! in_array( (string) ( $row['taxonomy'] ?? '' ), Gadgetim\Core\Import\OwnerTasks::TAXONOMIES, true ) || (int) ( $row['id'] ?? 0 ) <= 0 || '' === (string) ( $row['slug'] ?? '' ) || ! array_key_exists( 'expect', $row ) || '' === trim( (string) ( $row['name'] ?? '' ) ) ) {
		$problems[] = "term_names[$n]: needs \"taxonomy\", the live \"id\", \"slug\", \"expect\" and \"name\"";
		continue;
	}
	$owner['term_names'][] = $row;
}
foreach ( (array) ( $want['page_texts'] ?? [] ) as $n => $row ) {
	if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) <= 0 || '' === (string) ( $row['slug'] ?? '' ) || ! in_array( (string) ( $row['lang'] ?? '' ), [ 'fa', 'en', 'ar' ], true ) || '' === (string) ( $row['find'] ?? '' ) || ( $row['find'] ?? '' ) === ( $row['replace'] ?? '' ) ) {
		$problems[] = "page_texts[$n]: needs the live \"id\", \"slug\", \"lang\", and different \"find\" and \"replace\"";
		continue;
	}
	$owner['page_texts'][] = $row;
}
foreach ( (array) ( $want['plugins'] ?? [] ) as $n => $row ) {
	$slug = is_array( $row ) ? (string) ( $row['slug'] ?? '' ) : '';
	$src  = is_array( $row ) ? (string) ( $row['file'] ?? '' ) : '';
	if ( ! isset( Gadgetim\Core\Import\OwnerTasks::PLUGINS[ $slug ] ) || ! is_file( $src ) || '' === (string) ( $row['version'] ?? '' ) ) {
		$problems[] = "plugins[$n]: needs an allowed \"slug\", the local zip in \"file\" and its \"version\"";
		continue;
	}
	$name                 = 'plugins/' . basename( $src );
	$files[ $name ]       = $src;
	$owner['plugins'][] = [
		'slug'    => $slug,
		'file'    => $name,
		'sha256'  => hash_file( 'sha256', $src ),
		'version' => (string) $row['version'],
	];
}

if ( $problems ) {
	fwrite( STDERR, implode( "\n", $problems ) . "\n" );
	exit( 1 );
}

@unlink( $out ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may not exist.
$zip = new ZipArchive();
if ( true !== $zip->open( $out, ZipArchive::CREATE ) ) {
	fwrite( STDERR, "cannot create $out\n" );
	exit( 1 );
}
$manifest = array_filter(
	[
		'version' => 1,
		'built'   => gmdate( 'c' ),
		'posts'   => $posts,
		'terms'   => $terms,
		'stock'   => $stock,
		'brands'  => $brands,
		'product_texts' => $texts,
	] + $owner
);
$zip->addFromString( 'manifest.json', (string) wp_json_encode( $manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
foreach ( $files as $name => $src ) {
	$zip->addFile( $src, $name );
}
$zip->close();
printf( "%s: %d page(s), %d term text(s), %d file(s), %d stock entr(ies), %d brand(s), %d product text(s)\n", $out, count( $posts ), count( $terms ), count( $files ), count( $stock ), count( $brands ), count( $texts ) );
foreach ( $owner as $key => $rows ) {
	printf( "  %s: %d\n", $key, count( $rows ) );
}
