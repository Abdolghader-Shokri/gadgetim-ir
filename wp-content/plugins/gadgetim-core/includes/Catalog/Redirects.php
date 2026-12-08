<?php
/**
 * Serves the old-site redirects stored in the gadgetim_redirects option (written by the importer,
 * Import\Redirects::apply(), from data/redirects.csv): removed blog posts, dropped tags, renamed
 * brands and old pages answer with a 301 to their new home instead of a 404.
 *
 * Old brand archives are mapped on their own, rule or not. The base moved from /brand/ to
 * Brands::base(), and the importer only wrote rows for renamed slugs, with targets still under
 * /brand/. So the old site's six /brand/ links were 404s (found 2026-11-17). So were the English and
 * Arabic brand links this site printed from 2026-11-07 to 11-12, before the base was pinned.
 *
 * Only requests WordPress could not resolve are looked up, so a rule can never shadow a live page,
 * and the (non-autoloaded) option is read on 404s only.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Catalog;

use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\Support\Context;
use Gadgetim\Core\Support\Normalize;
use Gadgetim\Core\Support\Options;
use WP_Term;

/**
 * 404 → 301 for known old URLs.
 */
final class Redirects {

	/**
	 * Brand archive bases this site no longer serves: the old site's, and the per-language ones
	 * WooCommerce printed before Brands pinned a single base («العلامة التجارية» with a %20 space).
	 */
	private const OLD_BRAND_BASES = [ 'brand', 'العلامة التجارية', 'العلامة-التجارية' ];

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', [ self::class, 'maybe_redirect' ], 0 );
		add_action( 'parse_request', [ self::class, 'drop_legacy_params' ], 5 );
	}

	/**
	 * Query parameters of the old site's theme (before the move of 2026-11-07). Its brand filter wrote
	 * every combination as a URL (/shop/?orderby=price-desc&dina_brand=218,298,350…), Google indexed
	 * thousands of them with the old titles (a site: search of 2026-11-22 showed about 133,000
	 * results, the filter URLs among the first), and robots.txt kept them out of the crawl because
	 * they start with ?orderby=, so they could never leave the index. A request that carries one now
	 * gets a 301 to the same path without a query string, and Seo\Robots lets these URLs be crawled
	 * so the redirect is seen. The new theme never writes these parameters.
	 */
	public const LEGACY_PARAM_PREFIXES = [ 'dina_' ];

	/**
	 * parse_request (5): 301 for a GET request that carries a parameter of the old theme.
	 *
	 * Since 1.14.0 LegacyUrls::handle_early() sends the same 301 at plugin load, before WooCommerce and
	 * the theme load; this hook stays as the fallback for a request that check does not see.
	 */
	public static function drop_legacy_params(): void {
		if ( 'cli' === PHP_SAPI || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( class_exists( Context::class ) && Context::is_rest_request() ) ) {
			return;
		}
		if ( 'GET' !== strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) : 'GET' ) ) {
			return;
		}
		$legacy = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the parameter names are read.
		foreach ( array_keys( $_GET ) as $key ) {
			foreach ( self::LEGACY_PARAM_PREFIXES as $prefix ) {
				if ( str_starts_with( (string) $key, $prefix ) ) {
					$legacy = true;
					break 2;
				}
			}
		}
		if ( ! $legacy ) {
			return;
		}
		// The raw request path keeps a language prefix (/en/…). The target is the early check's: the site's
		// host, no query string, no trailing /page/N/ (LegacyUrls::redirect_target(), 1.14.1); wp_safe_redirect()
		// only allows the site's host.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( wp_safe_redirect( LegacyUrls::redirect_target( '' !== $path ? $path : '/', (string) get_option( 'home' ) ), 301, 'Gadgetim' ) ) {
			exit;
		}
	}

	/**
	 * template_redirect (0): redirect a 404 whose path is a known old URL.
	 */
	public static function maybe_redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only used as a lookup key after Normalize::path().
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path   = Normalize::path( $uri );
		$rules  = Options::redirects();
		$rule   = $rules[ $path ] ?? $rules[ trailingslashit( $path ) ] ?? $rules[ untrailingslashit( $path ) ] ?? null;
		$rule   = is_array( $rule ) ? $rule : null;
		$status = (int) ( $rule[1] ?? 301 );

		// An explicit 410 stays gone; any other path under an old brand base goes to the live term.
		if ( 410 !== $status ) {
			$brand = self::old_brand_url( $path, (string) ( $rule[0] ?? '' ) );
			if ( '' !== $brand ) {
				self::go( $brand, 301 );
				return;
			}
		}
		if ( '/order-tracking/' === trailingslashit( $path ) ) {
			$tracking = self::tracking_page_url();
			if ( '' !== $tracking ) {
				self::go( $tracking, 301 );
				return;
			}
		}
		if ( null === $rule ) {
			$shop = self::old_shop_url( $path );
			if ( '' !== $shop ) {
				self::go( $shop, 301 );
			}
			return;
		}
		if ( 410 === $status ) {
			status_header( 410 );
			return;
		}
		$to = (string) ( $rule[0] ?? '' );
		if ( '' === $to || '/' !== $to[0] ) {
			return;
		}
		self::go( home_url( $to ), in_array( $status, [ 301, 302, 307, 308 ], true ) ? $status : 301 );
	}

	/**
	 * The shop page for the old site's shop address and its pages (/فروشگاه/, /فروشگاه/page/2/),
	 * or ''. Google still listed them with the old title on 2026-12-03 while they answered 404; a
	 * 301 to /shop/ carries whatever they earned instead of dropping it.
	 *
	 * @param string $path Request path.
	 */
	public static function old_shop_url( string $path ): string {
		if ( ! preg_match( '#^/فروشگاه/(?:page/\d+/)?$#u', Normalize::path( $path ) ) ) {
			return '';
		}
		$id  = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		$url = $id > 0 ? get_permalink( $id ) : false;
		return is_string( $url ) ? $url : '';
	}

	/**
	 * The public order-tracking form (the page that holds [woocommerce_order_tracking], found by the
	 * theme's gadgetim_order_tracking_page_id()), or ''. The old site's /order-tracking/ was stored
	 * as a redirect to the account's order list, which asks guests to log in and is noindex; the form
	 * answers the same question without an account (deep check TEC.6-03, 2026-11-20).
	 */
	private static function tracking_page_url(): string {
		$id  = function_exists( 'gadgetim_order_tracking_page_id' ) ? (int) gadgetim_order_tracking_page_id() : 0;
		$url = $id > 0 ? get_permalink( $id ) : false;
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Archive URL of the brand that an old brand path names, or ''. A stored rule (a brand the
	 * importer renamed) still picks the slug, though its target has the old base too. A rule that
	 * points anywhere else wins. The link comes from the live term, so it has the current base and,
	 * through the I18n link filters, the language of the request.
	 *
	 * An old page number is dropped: page 2 of a brand with five products is a 404 here, so every old
	 * page lands on the first one. A brand without products lands on its archive too, which says so
	 * and links on (it is noindex, so it passes nothing in search; better for a visitor than a 404).
	 * A target equal to the request (a base set back to "brand" under Settings → Permalinks) is
	 * skipped, never redirected to itself.
	 *
	 * @param string $path    Normalised request path.
	 * @param string $rule_to Target of the stored rule for the path, '' when none.
	 */
	private static function old_brand_url( string $path, string $rule_to ): string {
		$parts = self::old_brand_parts( $path );
		if ( null === $parts ) {
			return '';
		}
		$slug = $parts[0];
		if ( '' !== $rule_to ) {
			$renamed = self::old_brand_parts( Normalize::path( $rule_to ) );
			if ( null === $renamed ) {
				return '';
			}
			$slug = $renamed[0];
		}
		$term = get_term_by( 'slug', $slug, Brands::TAXONOMY );
		if ( ! $term instanceof WP_Term ) {
			return '';
		}
		$link = get_term_link( $term );
		if ( ! is_string( $link ) || '' === $link ) {
			return '';
		}
		if ( Normalize::path( (string) wp_parse_url( $link, PHP_URL_PATH ) ) === Normalize::path( $path ) ) {
			return '';
		}
		return $link;
	}

	/**
	 * [ slug, page ] of a path under an old brand base, language prefix allowed
	 * ('/en/brand/anker/page/2/' → [ 'anker', 2 ]), or null.
	 *
	 * @return array{0:string,1:int}|null
	 */
	private static function old_brand_parts( string $path ): ?array {
		$segments = explode( '/', trim( $path, '/' ) );
		if ( count( $segments ) > 2 && null !== Languages::from_prefix( $segments[0] ) ) {
			array_shift( $segments );
		}
		$count = count( $segments );
		if ( 2 !== $count && 4 !== $count ) {
			return null;
		}
		if ( '' === $segments[1] || ! in_array( $segments[0], self::old_brand_bases(), true ) ) {
			return null;
		}
		if ( 4 === $count && ( 'page' !== $segments[2] || ! ctype_digit( $segments[3] ) ) ) {
			return null;
		}
		return [ $segments[1], 4 === $count ? (int) $segments[3] : 1 ];
	}

	/**
	 * OLD_BRAND_BASES as Normalize::path() leaves them: decoded, with Persian letters («العلامه التجاریه»).
	 *
	 * @return string[]
	 */
	private static function old_brand_bases(): array {
		static $bases = null;
		$bases ??= array_map( static fn( string $base ): string => trim( Normalize::path( '/' . $base . '/' ), '/' ), self::OLD_BRAND_BASES );
		return $bases;
	}

	/**
	 * Redirects with the request's query string re-attached; returns only when the redirect was refused.
	 */
	private static function go( string $url, int $status ): void {
		$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- re-attached verbatim and sanitised by wp_safe_redirect().
		if ( wp_safe_redirect( $url . ( '' !== $query ? '?' . $query : '' ), $status, 'Gadgetim' ) ) {
			exit;
		}
	}
}
