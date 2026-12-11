<?php
/**
 * LiteSpeed Cache with the settings of the owner guide of 2026-12-06 (D20).
 *
 * The owner asked on 2026-12-11 for every task of theirs to be done for them («هر کاری که لازمه که من
 * انجام بدم … خودت … انجامش بده»). The page cache was the most important one. A package installs the
 * official plugin (Import\OwnerTasks), and this class gives it the settings the guide lists:
 * - nothing cached for logged-in users, commenters or the REST API, no separate mobile cache;
 * - pages kept 10 hours (the forms' security codes stay valid), the home page and feeds 1 hour;
 * - 403 and 404 pages 1 hour, server errors never cached;
 * - the whole cache emptied after plugin and theme upgrades, no stale pages served.
 * Everything else keeps the plugin's defaults: optimisation, CDN, crawler and guest mode stay off.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Support;

/**
 * Settings of the LiteSpeed Cache plugin (LiteSpeed\Conf).
 */
final class LiteSpeed {

	/** Main file of the plugin. */
	public const PLUGIN = 'litespeed-cache/litespeed-cache.php';

	/** What was set and when (option). */
	public const DONE = 'gadgetim_litespeed_setup';

	/**
	 * Option IDs of LiteSpeed\Base (7.9.4) and their values.
	 */
	public const RECOMMENDED = [
		'cache'               => 1,
		'cache-priv'          => false,
		'cache-commenter'     => false,
		'cache-rest'          => false,
		'cache-page_login'    => false,
		'cache-mobile'        => false,
		'cache-ttl_pub'       => 36000,
		'cache-ttl_frontpage' => 3600,
		'cache-ttl_feed'      => 3600,
		'cache-ttl_status'    => [ '403 3600', '404 3600' ],
		'purge-upgrade'       => true,
		'purge-stale'         => false,
	];

	/**
	 * Whether the plugin is loaded in this request.
	 */
	public static function is_loaded(): bool {
		return defined( 'LSCWP_V' ) && class_exists( '\LiteSpeed\Conf' );
	}

	/**
	 * Gives the plugin the recommended settings through its own API (the one its settings screen and
	 * WP-CLI use, so its .htaccess rules follow) and reads them back.
	 *
	 * @return array{version:string,time:int,mismatch:array<string,mixed>}|array{error:string}
	 */
	public static function configure(): array {
		if ( ! self::is_loaded() ) {
			return [ 'error' => 'LiteSpeed Cache is not loaded' ];
		}
		$conf = \LiteSpeed\Conf::cls();
		$conf->update_confs( self::RECOMMENDED );
		$mismatch = self::mismatch( static fn( string $id ) => $conf->conf( $id ) );
		$done     = [
			'version'  => (string) LSCWP_V,
			'time'     => time(),
			'mismatch' => $mismatch,
		];
		update_option( self::DONE, $done, false );
		return $done;
	}

	/**
	 * The recommended settings that read back differently: id => value found.
	 *
	 * @param callable $read Reads one option by ID.
	 * @return array<string,mixed>
	 */
	public static function mismatch( callable $read ): array {
		$out = [];
		foreach ( self::RECOMMENDED as $id => $want ) {
			$got = $read( $id );
			if ( ! self::same( $want, $got ) ) {
				$out[ $id ] = $got;
			}
		}
		return $out;
	}

	/**
	 * Compares a recommended value with a stored one the way the plugin casts them: lists by their
	 * non-empty lines, numbers as integers, switches as booleans.
	 */
	public static function same( mixed $want, mixed $got ): bool {
		if ( is_array( $want ) ) {
			$lines = is_array( $got ) ? $got : preg_split( '/\R/', (string) $got );
			$lines = array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $lines ) ), 'strlen' ) );
			sort( $lines );
			$expect = $want;
			sort( $expect );
			return $lines === $expect;
		}
		if ( is_bool( $want ) ) {
			return (bool) $got === $want;
		}
		return is_numeric( $got ) && (int) $got === (int) $want;
	}
}
