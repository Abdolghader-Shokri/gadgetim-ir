<?php
/**
 * Search engine ownership files served by WordPress.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Seo;

use Gadgetim\Core\Settings\Settings;

/**
 * The old site proved ownership of https://gadgetim.ir/ in Google Search Console with the file
 * /google12fac158692d4dbf.html in the web root. The move to this site on 2026-11-07 copied only
 * WordPress, so the file has answered 404 since then (found 2026-11-20) and the property loses its
 * verified owner at Google's next check. The plugin now answers that path itself, so the proof
 * cannot be lost again by a move or an upload. Other files can be added with the filter.
 *
 * The owner can also prove ownership with their own Google or Bing account (2026-12-01: three weeks
 * of daily SEO work went without a single Search Console number, and the property above belongs to
 * whoever verified the old site). The SEO tab takes the "HTML tag" code of Google Search Console and
 * of Bing Webmaster Tools; the home page then carries the tag. A whole pasted tag is reduced to its
 * code, and anything that is not a valid code is dropped.
 */
final class Verification {

	/**
	 * Google HTML verification file names without ".html" (google + 16 hex characters).
	 */
	public const GOOGLE_FILES = [ 'google12fac158692d4dbf' ];

	/** Meta tag names and the settings that hold their codes. */
	public const TAGS = [
		'google-site-verification' => 'seo.verify_google',
		'msvalidate.01'            => 'seo.verify_bing',
	];

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'init', [ self::class, 'serve' ], 0 );
		add_action( 'wp_head', [ self::class, 'print_tags' ], 1 );
	}

	/**
	 * Allowed Google file names.
	 *
	 * @return string[]
	 */
	public static function google_files(): array {
		/**
		 * Filters the Google Search Console HTML verification files the site answers.
		 *
		 * @param string[] $files Names like "google12fac158692d4dbf" (without ".html").
		 */
		$files = (array) apply_filters( 'gadgetim_seo_google_verification_files', self::GOOGLE_FILES );
		return array_values( array_filter( array_map( 'strval', $files ), static fn( string $f ): bool => 1 === preg_match( '/^google[0-9a-f]{16}$/', $f ) ) );
	}

	/**
	 * init (priority 0): answers /googleXXXXXXXXXXXXXXXX.html with the line Google expects.
	 */
	public static function serve(): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared, never printed.
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( ! preg_match( '#/(google[0-9a-f]{16})\.html$#', $path, $m ) ) {
			return;
		}
		$home_path = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		if ( $path !== $home_path . '/' . $m[1] . '.html' || ! in_array( $m[1], self::google_files(), true ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo 'google-site-verification: ' . $m[1] . '.html'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed text and a validated name.
		exit;
	}

	/**
	 * wp_head (1): the verification tags the owner pasted on the SEO tab, on the home page of every
	 * language.
	 */
	public static function print_tags(): void {
		if ( ! is_front_page() || ! class_exists( Settings::class ) ) {
			return;
		}
		foreach ( self::TAGS as $name => $path ) {
			$raw  = Settings::get( $path, '' );
			$code = 'msvalidate.01' === $name ? self::sanitize_bing( $raw ) : self::sanitize_google( $raw );
			if ( '' !== $code ) {
				echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $code ) . '" />' . "\n";
			}
		}
	}

	/**
	 * The code of a Google Search Console "HTML tag": the content of a pasted tag, or the code itself.
	 * Google's codes are about 43 characters of letters, digits, "-" and "_"; anything else is dropped.
	 *
	 * @param mixed $value Pasted text.
	 */
	public static function sanitize_google( $value ): string {
		$code = self::code( $value, 'google-site-verification' );
		return 1 === preg_match( '/^[A-Za-z0-9_-]{20,100}$/', $code ) ? $code : '';
	}

	/**
	 * The code of a Bing Webmaster Tools "HTML Meta Tag" (msvalidate.01): 32 hexadecimal characters.
	 *
	 * @param mixed $value Pasted text.
	 */
	public static function sanitize_bing( $value ): string {
		$code = strtoupper( self::code( $value, 'msvalidate.01' ) );
		return 1 === preg_match( '/^[A-F0-9]{32}$/', $code ) ? $code : '';
	}

	/**
	 * The content="…" of a pasted tag with this name, or the trimmed text when no tag was pasted.
	 *
	 * @param mixed  $value Pasted text.
	 * @param string $name  Meta name.
	 */
	private static function code( $value, string $name ): string {
		$text = trim( is_scalar( $value ) ? (string) $value : '' );
		if ( str_contains( $text, '<' ) ) {
			if ( ! str_contains( $text, $name ) || ! preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $text, $m ) ) {
				return '';
			}
			$text = trim( $m[1] );
		}
		return $text;
	}
}
