<?php
/**
 * Product identifiers for the structured data: model, manufacturer part number and GTIN, read from
 * the product's own specification table.
 *
 * Exact-model searches are where a small shop of genuine goods can be found
 * (2026-12-03: «انکر r50i nc», «jbl tune 730bt», «ep-t4511» and five more all list Digikala,
 * Torob and many shops, with gadgetim's indexed product pages outside the first 20). Google ties a
 * page to a product through its identifiers. The product markup carried a brand, but no model, no
 * MPN and no GTIN, while the specification tables hold them: 76 «مدل» rows, 22 «کد کالا» rows with
 * the maker's own code (GNBIDPWTNKBK, PDSTBTSH9BK, EP-T4511XBEGAE) and barcodes on about 20
 * products. Only values that are safe to state are used:
 * - model: the «مدل» value, without a parenthetical note, and not when it is Persian prose;
 * - mpn: the «کد کالا» code (not the shop's own GTM- codes), else a «مدل» value that is a code
 *   (capitals and digits, with a digit or at least eight characters);
 * - gtin: a barcode from a GTIN/EAN/UPC/بارکد row with a valid GS1 check digit, outside the
 *   restricted ranges (in-store and coupon numbers, which some boxes carry), and only when the table
 *   has exactly one such barcode (two colours with two barcodes cannot say which one the page is).
 * A copy («های کپی») gets none: it is not the brand's product.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Seo;

use Gadgetim\Core\Catalog\ProductExtras;
use WC_Product;

/**
 * Reads model, MPN and GTIN from a product's specification table.
 */
final class ProductIds {

	/** Labels of the model row. */
	private const MODEL_LABELS = [ 'مدل', 'مدل محصول', 'شماره مدل', 'کد مدل', 'model' ];

	/** Label of the maker's product code row. */
	private const CODE_LABELS = [ 'کد کالا', 'کد محصول', 'part number', 'mpn' ];

	/**
	 * Identifiers of a product: [ 'model' => …, 'mpn' => …, 'gtin' => … ], only those found.
	 *
	 * @return array<string,string>
	 */
	public static function for_product( WC_Product $product ): array {
		if ( ! ProductExtras::is_original( $product ) ) {
			return [];
		}
		$id   = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
		$rows = json_decode( (string) get_post_meta( $id, ProductExtras::META_SPECS, true ), true );
		return is_array( $rows ) ? self::from_rows( $rows ) : [];
	}

	/**
	 * Identifiers from specification rows ([ label, value ] pairs or { label, value } objects).
	 *
	 * @param array<mixed> $rows Rows.
	 * @return array<string,string>
	 */
	public static function from_rows( array $rows ): array {
		$model = '';
		$code  = '';
		$gtins = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = trim( (string) ( $row[0] ?? $row['label'] ?? '' ) );
			$value = trim( (string) ( $row[1] ?? $row['value'] ?? '' ) );
			if ( '' === $label || '' === $value ) {
				continue;
			}
			$key = mb_strtolower( $label );
			if ( '' === $model && in_array( $key, self::MODEL_LABELS, true ) ) {
				$model = self::clean_model( $value );
			} elseif ( '' === $code && in_array( $key, self::CODE_LABELS, true ) ) {
				$code = self::is_code( $value ) && ! str_starts_with( strtoupper( $value ), 'GTM-' ) ? strtoupper( $value ) : '';
			}
			if ( preg_match( '/gtin|ean|upc|بارکد|barcode/iu', $label ) ) {
				foreach ( self::gtins( $value ) as $gtin ) {
					$gtins[ $gtin ] = true;
				}
			}
		}
		$out = [];
		if ( '' !== $model ) {
			$out['model'] = $model;
		}
		$mpn = '' !== $code ? $code : ( self::is_code( $model ) ? strtoupper( $model ) : '' );
		if ( '' !== $mpn ) {
			$out['mpn'] = $mpn;
		}
		if ( 1 === count( $gtins ) ) {
			$out['gtin'] = (string) array_key_first( $gtins );
		}
		return $out;
	}

	/**
	 * The model text without a parenthetical note; '' for Persian prose or an overlong value.
	 */
	public static function clean_model( string $value ): string {
		$value = trim( (string) preg_replace( '/\s*[(（].*$/su', '', $value ) );
		if ( '' === $value || mb_strlen( $value ) > 60 || preg_match( '/[\x{0600}-\x{06FF}]/u', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Whether a value is a product code: capitals, digits and inner hyphens or dots, 4–32
	 * characters, with a digit or at least eight characters (so a name like VIBRA is not a code).
	 */
	public static function is_code( string $value ): bool {
		$value = trim( $value );
		if ( ! preg_match( '/^[A-Z0-9]+(?:[-.][A-Z0-9]+)*$/', $value ) || strlen( $value ) < 4 || strlen( $value ) > 32 || ! preg_match( '/[A-Z]/', $value ) ) {
			return false;
		}
		return (bool) preg_match( '/\d/', $value ) || strlen( str_replace( [ '-', '.' ], '', $value ) ) >= 8;
	}

	/**
	 * Valid GTINs in a text, as 13 or 14 digits.
	 *
	 * @return string[]
	 */
	public static function gtins( string $text ): array {
		$found = [];
		$text  = strtr( $text, [ '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ] );
		foreach ( preg_match_all( '/(?<!\d)(\d{8}|\d{12}|\d{13}|\d{14})(?!\d)/', $text, $m ) ? $m[1] : [] as $digits ) {
			$gtin = strlen( $digits ) < 13 ? str_pad( $digits, 13, '0', STR_PAD_LEFT ) : $digits;
			if ( self::valid_check_digit( $gtin ) && ! self::restricted( $gtin ) ) {
				$found[] = $gtin;
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * GS1 check digit (mod 10, weights 3 and 1 from the right).
	 */
	public static function valid_check_digit( string $gtin ): bool {
		$digits = array_map( 'intval', str_split( $gtin ) );
		$check  = array_pop( $digits );
		$sum    = 0;
		foreach ( array_reverse( $digits ) as $i => $d ) {
			$sum += 0 === $i % 2 ? $d * 3 : $d;
		}
		return ( 10 - $sum % 10 ) % 10 === $check;
	}

	/**
	 * Numbers that are not a product's global identity: in-store (02x, 04x, 2xx), coupons and
	 * refunds (05x, 098–099 as UPC, 98x–99x), all zeros.
	 */
	public static function restricted( string $gtin ): bool {
		$g13 = strlen( $gtin ) === 14 ? substr( $gtin, 1 ) : $gtin;
		if ( '' === trim( $g13, '0' ) ) {
			return true;
		}
		$p2 = (int) substr( $g13, 0, 2 );
		$p3 = (int) substr( $g13, 0, 3 );
		return in_array( $p2, [ 2, 4, 5 ], true ) || ( $p3 >= 97 && $p3 <= 99 ) || ( $p2 >= 20 && $p2 <= 29 ) || $p2 >= 98;
	}
}
