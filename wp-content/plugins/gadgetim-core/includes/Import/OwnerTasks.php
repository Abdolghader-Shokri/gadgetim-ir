<?php
/**
 * Package entries for the owner's own tasks.
 *
 * The owner wrote on 2026-12-11: «هر کاری که لازمه که من انجام بدم و یا تصمیم بگیرم رو خودت … انجامش
 * بده». Without a login to the dashboard, the update package is the only way to do them, so a content
 * package (Drop) can now carry these entries. Each one is guarded, so nothing the shop changed by hand
 * is overwritten:
 * - settings[]: { key, expect, value } sets one Gadgetim setting that still has the expected value;
 *   { key, replace_item: { lang: [ old, new ] } } swaps one line of a per-language list where it is.
 * - product_cats[]: { id, slug, add: [ category slugs ] } adds categories to a product, never removes.
 * - term_names[]: { taxonomy, id, slug, expect, name } renames a product category that still has the
 *   expected name; its address (slug) stays.
 * - page_texts[]: { id, slug, lang, find, replace, count } corrects a page text, like product_texts.
 * - plugins[]: { slug, file, sha256, version } installs and activates a plugin of the allow-list that
 *   the site does not have yet, checks that the site still loads, and configures it (LiteSpeed Cache:
 *   Support\LiteSpeed). Only on an administrator's dashboard page load, never from WP-Cron.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Import;

use Automatic_Upgrader_Skin;
use Gadgetim\Core\I18n\PostTranslations;
use Gadgetim\Core\Settings\Admin\SettingsPage;
use Gadgetim\Core\Settings\Settings;
use Gadgetim\Core\Support\Cache;
use Gadgetim\Core\Support\LiteSpeed;
use Plugin_Upgrader;
use WC_Product;
use WP_Post;
use WP_Term;

/**
 * Imports of the settings[], product_cats[], term_names[], page_texts[] and plugins[] entries.
 */
final class OwnerTasks {

	/** Settings a package may change. */
	public const SETTINGS = [ 'seo.verify_google', 'seo.verify_bing', 'contact.instagram', 'contact.telegram', 'trust.badges', 'seo.same_as' ];

	/** Plugins a package may install: slug => main file. */
	public const PLUGINS = [ 'litespeed-cache' => LiteSpeed::PLUGIN ];

	/** Taxonomies whose terms a package may rename. */
	public const TAXONOMIES = [ 'product_cat' ];

	/**
	 * One settings[] entry.
	 *
	 * @param array $s Manifest entry.
	 * @return array Result item, or [ 'error' => … ].
	 */
	public static function import_setting( array $s ): array {
		$key = (string) ( $s['key'] ?? '' );
		if ( ! in_array( $key, self::SETTINGS, true ) ) {
			/* translators: %s: setting key */
			return [ 'error' => sprintf( __( 'a package may not change the setting "%s".', 'gadgetim-core' ), $key ) ];
		}
		$item = [
			'id'     => 0,
			'sku'    => '',
			'title'  => self::setting_title( $key ),
			'url'    => SettingsPage::url( str_starts_with( $key, 'seo.' ) ? 'seo' : ( str_starts_with( $key, 'trust.' ) ? 'trust' : 'brand' ) ),
			'action' => 'setting',
		];
		$now = Settings::get( $key );

		if ( is_array( $s['replace_item'] ?? null ) ) {
			$value   = is_array( $now ) ? $now : [];
			$changed = [];
			foreach ( (array) $s['replace_item'] as $lang => $pair ) {
				if ( ! is_array( $pair ) || 2 !== count( $pair ) || ! is_array( $value[ $lang ] ?? null ) ) {
					continue;
				}
				[ $old, $new ] = array_map( 'strval', array_values( $pair ) );
				$at            = array_search( $old, array_map( 'strval', $value[ $lang ] ), true );
				if ( false !== $at ) {
					$value[ $lang ][ $at ] = $new;
					$changed[]             = $lang . ': ' . $old . ' -> ' . $new;
				}
			}
			if ( ! $changed ) {
				return [ 'action' => 'setting_kept' ] + $item;
			}
			Settings::set( $key, $value );
			return [ 'details' => $changed ] + $item;
		}

		if ( ! array_key_exists( 'expect', $s ) || ! array_key_exists( 'value', $s ) ) {
			return [ 'error' => $key . ': ' . __( 'a setting entry needs "expect" and "value".', 'gadgetim-core' ) ];
		}
		$value = (string) $s['value'];
		if ( (string) ( is_scalar( $now ) ? $now : '' ) === $value ) {
			return [ 'action' => 'setting_same' ] + $item;
		}
		if ( ! is_scalar( $now ?? '' ) || (string) ( $now ?? '' ) !== (string) $s['expect'] ) {
			return [ 'action' => 'setting_kept' ] + $item;
		}
		Settings::set( $key, $value );
		$stored = Settings::get( $key );
		if ( '' !== $value && '' === (string) ( is_scalar( $stored ) ? $stored : '' ) ) {
			return [ 'error' => $key . ': ' . __( 'the value was not accepted by the setting.', 'gadgetim-core' ) ];
		}
		return [ 'details' => [ $key . ' = ' . $value ] ] + $item;
	}

	/**
	 * One product_cats[] entry.
	 *
	 * @param array $c Manifest entry.
	 * @return array Result item, or [ 'error' => … ].
	 */
	public static function import_product_cats( array $c ): array {
		$id      = (int) ( $c['id'] ?? 0 );
		$name    = '#' . $id;
		$product = $id > 0 ? wc_get_product( $id ) : null;
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return [ 'error' => $name . ': ' . __( 'no product has this ID or SKU on this site.', 'gadgetim-core' ) ];
		}
		$guard = (string) ( $c['slug'] ?? '' );
		if ( '' === $guard || rawurldecode( $guard ) !== rawurldecode( (string) $product->get_slug( 'edit' ) ) ) {
			return [ 'error' => $name . ': ' . __( 'the product at this ID on this site is a different one; nothing was changed.', 'gadgetim-core' ) ];
		}
		$current = wp_get_object_terms( $id, 'product_cat', [ 'fields' => 'ids' ] );
		$current = is_array( $current ) ? array_map( 'intval', $current ) : [];
		$add     = [];
		$names   = [];
		foreach ( (array) ( $c['add'] ?? [] ) as $slug ) {
			$term = get_term_by( 'slug', sanitize_title( rawurldecode( (string) $slug ) ), 'product_cat' );
			if ( ! $term instanceof WP_Term ) {
				/* translators: %s: category slug */
				return [ 'error' => $name . ': ' . sprintf( __( 'no product category "%s" on this site; nothing was changed.', 'gadgetim-core' ), rawurldecode( (string) $slug ) ) ];
			}
			$names[] = (string) $term->name;
			if ( ! in_array( (int) $term->term_id, $current, true ) ) {
				$add[] = (int) $term->term_id;
			}
		}
		$item = [
			'id'       => $id,
			'sku'      => (string) $product->get_sku(),
			'title'    => (string) $product->get_name(),
			'action'   => 'categories',
			'url'      => (string) get_permalink( $id ),
			'category' => implode( '، ', $names ),
		];
		if ( ! $add ) {
			return [ 'action' => 'categories_same' ] + $item;
		}
		$set = wp_set_object_terms( $id, array_merge( $current, $add ), 'product_cat', false );
		if ( is_wp_error( $set ) ) {
			return [ 'error' => $name . ': ' . $set->get_error_message() ];
		}
		clean_post_cache( $id );
		wc_delete_product_transients( $id );
		Cache::purge_post( $id );
		$item['details'] = [ sprintf( '#%d + %s', $id, implode( ',', $add ) ) ];
		return $item;
	}

	/**
	 * One term_names[] entry.
	 *
	 * @param array $t Manifest entry.
	 * @return array Result item, or [ 'error' => … ].
	 */
	public static function import_term_name( array $t ): array {
		$taxonomy = (string) ( $t['taxonomy'] ?? '' );
		$id       = (int) ( $t['id'] ?? 0 );
		$new      = trim( (string) ( $t['name'] ?? '' ) );
		$label    = $taxonomy . ' #' . $id;
		if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) || '' === $new || ! array_key_exists( 'expect', $t ) ) {
			return [ 'error' => $label . ': ' . __( 'a term entry needs a known taxonomy, "expect" and a new name.', 'gadgetim-core' ) ];
		}
		$term = get_term( $id, $taxonomy );
		if ( ! $term instanceof WP_Term || rawurldecode( (string) ( $t['slug'] ?? '' ) ) !== rawurldecode( (string) $term->slug ) ) {
			return [ 'error' => $label . ': ' . __( 'the term at this ID on this site is a different one; nothing was changed.', 'gadgetim-core' ) ];
		}
		$item = [
			'id'     => 0,
			'sku'    => '',
			'title'  => $new,
			'action' => 'term_name',
			'url'    => (string) get_term_link( $term ),
			'from'   => (string) $term->name,
		];
		if ( $new === $term->name ) {
			return [ 'action' => 'term_name_same' ] + $item;
		}
		if ( (string) $t['expect'] !== $term->name ) {
			return [ 'action' => 'term_name_kept', 'title' => (string) $term->name ] + $item;
		}
		$ok = wp_update_term(
			$id,
			$taxonomy,
			[
				'name' => $new,
				'slug' => $term->slug,
			]
		);
		if ( is_wp_error( $ok ) ) {
			return [ 'error' => $label . ': ' . $ok->get_error_message() ];
		}
		Cache::purge_term( $id, $taxonomy );
		$item['details'] = [ $label . ': ' . $term->name . ' -> ' . $new ];
		return $item;
	}

	/**
	 * One page_texts[] entry.
	 *
	 * @param array $t Manifest entry.
	 * @return array Result item, or [ 'error' => … ].
	 */
	public static function import_page_text( array $t ): array {
		$id    = (int) ( $t['id'] ?? 0 );
		$lang  = (string) ( $t['lang'] ?? 'fa' );
		$find  = (string) ( $t['find'] ?? '' );
		$repl  = (string) ( $t['replace'] ?? '' );
		$count = max( 1, (int) ( $t['count'] ?? 1 ) );
		$label = '#' . $id . ' ' . $lang;
		$page  = $id > 0 ? get_post( $id ) : null;
		if ( ! $page instanceof WP_Post || 'page' !== $page->post_type ) {
			return [ 'error' => $label . ': ' . __( 'no page has this ID on this site.', 'gadgetim-core' ) ];
		}
		if ( rawurldecode( (string) ( $t['slug'] ?? '' ) ) !== rawurldecode( (string) $page->post_name ) ) {
			return [ 'error' => $label . ': ' . __( 'the page at this ID on this site is a different one; nothing was changed.', 'gadgetim-core' ) ];
		}
		if ( ! in_array( $lang, [ 'fa', 'en', 'ar' ], true ) || '' === $find || $find === $repl ) {
			return [ 'error' => $label . ': ' . __( 'a page text entry needs a language and different find and replace texts.', 'gadgetim-core' ) ];
		}
		$now  = 'fa' === $lang ? (string) $page->post_content : PostTranslations::raw( $id, 'content', $lang );
		$item = [
			'id'     => $id,
			'sku'    => '',
			'title'  => (string) $page->post_title,
			'action' => 'page_text',
			'url'    => (string) get_permalink( $id ),
			'field'  => 'content/' . $lang,
		];
		$found = substr_count( $now, $find );
		if ( 0 === $found && '' !== $repl && substr_count( $now, $repl ) >= $count ) {
			return [ 'action' => 'page_text_same' ] + $item;
		}
		if ( $found !== $count ) {
			/* translators: 1: expected count, 2: count found */
			return [ 'error' => $label . ': ' . sprintf( __( 'the text to correct was expected %1$d times and found %2$d times; nothing was changed.', 'gadgetim-core' ), $count, $found ) ];
		}
		$new = str_replace( $find, $repl, $now );
		if ( 'fa' === $lang ) {
			$ok = wp_update_post(
				[
					'ID'           => $id,
					'post_content' => wp_slash( $new ),
				],
				true
			);
			if ( is_wp_error( $ok ) ) {
				return [ 'error' => $label . ': ' . $ok->get_error_message() ];
			}
		} else {
			PostTranslations::set( $id, 'content', $lang, $new );
			if ( PostTranslations::raw( $id, 'content', $lang ) !== $new ) {
				return [ 'error' => $label . ': ' . __( 'the translation could not be saved.', 'gadgetim-core' ) ];
			}
		}
		clean_post_cache( $id );
		Cache::purge_post( $id );
		$item['details'] = [ $label . ': ' . mb_substr( $find, 0, 60 ) . ' -> ' . mb_substr( $repl, 0, 60 ) ];
		return $item;
	}

	/**
	 * One plugins[] entry. Caller makes sure this runs on an administrator's dashboard page load.
	 *
	 * @param array    $p    Manifest entry.
	 * @param callable $read Reads a file of the package.
	 * @return array Result item, or [ 'error' => … ].
	 */
	public static function import_plugin( array $p, callable $read ): array {
		$slug = (string) ( $p['slug'] ?? '' );
		$main = self::PLUGINS[ $slug ] ?? '';
		if ( '' === $main ) {
			/* translators: %s: plugin slug */
			return [ 'error' => sprintf( __( 'a package may not install the plugin "%s".', 'gadgetim-core' ), $slug ) ];
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$item = [
			'id'      => 0,
			'sku'     => '',
			'title'   => 'LiteSpeed Cache',
			'action'  => 'plugin_installed',
			'url'     => admin_url( 'admin.php?page=litespeed-cache' ),
			'version' => (string) ( $p['version'] ?? '' ),
		];
		if ( is_dir( WP_PLUGIN_DIR . '/' . $slug ) ) {
			// The shop installed it already: its settings are the shop's.
			return [ 'action' => 'plugin_present' ] + $item;
		}
		$bytes = (string) $read( (string) ( $p['file'] ?? '' ) );
		if ( '' === $bytes || ! hash_equals( strtolower( (string) ( $p['sha256'] ?? '' ) ), hash( 'sha256', $bytes ) ) ) {
			return [ 'error' => $slug . ': ' . __( 'the plugin file is missing from the package or its SHA-256 does not match; nothing was installed.', 'gadgetim-core' ) ];
		}
		$tmp = wp_tempnam( $slug . '.zip' );
		file_put_contents( $tmp, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temp file for the upgrader.
		wp_raise_memory_limit( 'admin' );
		$skin = new Automatic_Upgrader_Skin();
		$up   = new Plugin_Upgrader( $skin );
		$ok   = $up->install( $tmp );
		wp_delete_file( $tmp );
		if ( true !== $ok ) {
			$msg = $ok instanceof \WP_Error ? $ok->get_error_message() : implode( ' ', array_slice( array_map( 'wp_strip_all_tags', (array) $skin->get_upgrade_messages() ), -2 ) );
			return [ 'error' => $slug . ': ' . __( 'installing the plugin failed:', 'gadgetim-core' ) . ' ' . $msg ];
		}
		wp_clean_plugins_cache();
		$on = activate_plugin( $main );
		if ( is_wp_error( $on ) ) {
			return [ 'error' => $slug . ': ' . __( 'the plugin was installed but could not be switched on:', 'gadgetim-core' ) . ' ' . $on->get_error_message() ];
		}

		$details = [];
		if ( LiteSpeed::PLUGIN === $main ) {
			$set = LiteSpeed::configure();
			if ( isset( $set['error'] ) ) {
				$details[] = 'settings: ' . $set['error'];
			} else {
				$details[] = 'settings: ' . ( $set['mismatch'] ? 'differ ' . (string) wp_json_encode( $set['mismatch'] ) : 'as recommended' );
			}
		}

		$check = Bundle::health();
		if ( 'fatal' === $check['state'] ) {
			deactivate_plugins( $main, true );
			/* translators: %s: PHP error message */
			return [ 'error' => $slug . ': ' . sprintf( __( 'the site stopped with an error after the plugin was switched on, so it was switched off again: %s', 'gadgetim-core' ), $check['message'] ) ];
		}
		if ( 'unknown' === $check['state'] ) {
			$details[] = 'health: ' . $check['message'];
		}
		Cache::purge_all();
		$item['details'] = $details;
		return $item;
	}

	/**
	 * Whether a package manifest holds entries that need an administrator's page load.
	 */
	public static function needs_admin( array $manifest ): bool {
		return ! empty( $manifest['plugins'] );
	}

	/**
	 * Readable name of a setting.
	 */
	private static function setting_title( string $key ): string {
		return match ( $key ) {
			'seo.verify_google' => __( 'Google Search Console verification tag', 'gadgetim-core' ),
			'seo.verify_bing'   => __( 'Bing Webmaster Tools verification tag', 'gadgetim-core' ),
			'contact.instagram' => __( 'Instagram username', 'gadgetim-core' ),
			'contact.telegram'  => __( 'Telegram username', 'gadgetim-core' ),
			'trust.badges'      => __( 'Trust badges', 'gadgetim-core' ),
			'seo.same_as'       => __( 'Official profile addresses', 'gadgetim-core' ),
			default             => $key,
		};
	}
}
