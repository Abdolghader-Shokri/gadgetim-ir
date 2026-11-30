<?php
/**
 * Builds a product package for the site's drop folder (gadgetim-core Import\Drop) from prepared
 * listings: output/<slug>/listing.json + its webp images -> release/deploy/products-<stamp>.zip.
 *
 * A listing names its category with "category" (one name, slug or id) or "categories" (a list,
 * e.g. the client's category plus the more specific one the site already has for that kind of
 * product). Only existing categories are used by the importer.
 *
 * "authenticity": "copy" marks a product the client's text calls a copy («های کپی»), and a
 * "guarantee" text in fa/en/ar replaces the store-wide guarantee on its page (owner, 2026-11-25:
 * what the client's text says about a copy, a warranty or authenticity is what the buyer sees).
 *
 * Usage: php tools/build-product-drop.php <out.zip> <listing-dir> [<listing-dir> ...]
 * Needs the zip extension (Local's PHP has it).
 */

declare( strict_types=1 );

if ( $argc < 3 ) {
	fwrite( STDERR, "usage: php tools/build-product-drop.php <out.zip> <listing-dir> [...]\n" );
	exit( 2 );
}
$out      = $argv[1];
$products = [];
$files    = [];

foreach ( array_slice( $argv, 2 ) as $dir ) {
	$dir = rtrim( str_replace( '\\', '/', $dir ), '/' );
	$l   = json_decode( (string) file_get_contents( $dir . '/listing.json' ), true );
	if ( ! is_array( $l ) || empty( $l['sku'] ) || empty( $l['fa']['title'] ) ) {
		fwrite( STDERR, "bad listing: $dir\n" );
		exit( 1 );
	}
	$text = static function ( array $x ): array {
		$t = [
			'title'     => $x['title'],
			'slug'      => $x['slug'] ?? '',
			'subtitle'  => $x['subtitle'] ?? '',
			'excerpt'   => $x['short'] ?? '',
			'content'   => $x['content'] ?? '',
			'seo_title' => $x['seo_title'] ?? '',
			'seo_desc'  => $x['seo_desc'] ?? '',
			'specs'     => $x['specs'] ?? [],
		];
		// The product's own guarantee text (a copy, or a warranty other than the store's), only when the
		// listing has one: without the key the site keeps what the product already shows.
		if ( isset( $x['guarantee'] ) ) {
			$t['guarantee'] = (string) $x['guarantee'];
		}
		return $t;
	};
	$images = [];
	foreach ( $l['images'] as $im ) {
		$src = $dir . '/' . $im['file'];
		if ( ! is_file( $src ) || 'webp' !== strtolower( pathinfo( $src, PATHINFO_EXTENSION ) ) ) {
			fwrite( STDERR, "missing webp image: $src\n" );
			exit( 1 );
		}
		$files[ 'images/' . $im['file'] ] = $src;
		$images[]                         = [
			'file'        => $im['file'],
			'title'       => $im['title'],
			'caption'     => $im['caption'],
			'alt'         => $im['alt'],
			'description' => $im['attr'] ?? '',
		];
	}
	$translations = [];
	foreach ( [ 'en', 'ar' ] as $lang ) {
		if ( ! empty( $l[ $lang ]['title'] ) ) {
			$translations[ $lang ] = $text( $l[ $lang ] );
		}
	}
	$products[] = [
		'sku'          => $l['sku'],
		'price'        => [
			'currency' => $l['price']['currency'] ?? '',
			'regular'  => $l['price']['base_regular'] ?? ( $l['price']['regular'] ?? '' ),
			'sale'     => $l['price']['base_sale'] ?? ( $l['price']['sale'] ?? '' ),
		],
		'categories'   => array_values( array_unique( array_filter( array_map( 'strval', array_merge( (array) ( $l['categories'] ?? [] ), [ $l['category'] ?? '' ] ) ) ) ) ),
		'brand'        => (string) ( $l['brand'] ?? '' ),
		// "copy" when the client's text says the product is not original (gadgetim-core 1.5.0).
		'authenticity' => 'copy' === ( $l['authenticity'] ?? '' ) ? 'copy' : 'original',
		// A new product starts with a counted stock, so that orders lower it (owner, 2026-11-27: every
		// product to 2; 2026-11-30: a purchase must lower the stock). The live site sets price and
		// stock only when it creates the product; an existing SKU keeps the shop's (gadgetim-core 1.10.0).
		'stock'        => [ 'quantity' => isset( $l['stock_quantity'] ) ? (int) $l['stock_quantity'] : 2 ],
		'images'       => $images,
		'fa'           => $text( $l['fa'] ),
		'translations' => $translations,
	];
}

@unlink( $out );
$zip = new ZipArchive();
if ( true !== $zip->open( $out, ZipArchive::CREATE ) ) {
	fwrite( STDERR, "cannot create $out\n" );
	exit( 1 );
}
$zip->addFromString( 'manifest.json', json_encode( [ 'version' => 1, 'built' => gmdate( 'c' ), 'products' => $products ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
foreach ( $files as $name => $src ) {
	$zip->addFile( $src, $name );
}
$zip->close();
echo count( $products ) . ' product(s), ' . count( $files ) . " image(s) -> $out\n";
