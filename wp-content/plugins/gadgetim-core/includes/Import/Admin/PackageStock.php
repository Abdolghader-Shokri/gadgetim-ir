<?php
/**
 * Tools → "Stock set by Gadgetim packages" (owner, 2026-11-30: stock the admin had changed came
 * back after an update). Two stock packages (2026-11-27 and 2026-11-28) set every product to a
 * stock of 2; the second one also replaced what the shop had set, or an order had lowered, after
 * the first. Every product a stock package changed keeps what it had just before in its
 * _gtm_drop_prev_stock meta (Drop::import_stock), so the shop can see it and put it back.
 *
 * Listed: products whose stock is still the quantity the package set. A product whose stock
 * changed again since (the shop, an order) is left out, because that newer stock is the right
 * one. Putting a stock back saves the product through WooCommerce, without stock e-mails, and
 * marks the record as put back (it stays in the meta, with the time).
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Import\Admin;

use Gadgetim\Core\Import\Drop;
use Gadgetim\Core\Settings\Admin\SettingsPage;
use Gadgetim\Core\Settings\Admin\Tools;
use Gadgetim\Core\Settings\Capabilities;
use Gadgetim\Core\Support\Cache;
use Gadgetim\Core\Support\Digits;
use Gadgetim\Core\Support\Jalali;
use WC_Product;

/**
 * The list of package-set stock and the tool that puts the earlier stock back.
 */
final class PackageStock {

	public const TOOL = 'package-stock';

	public const FIELD = 'gtm_package_stock';

	/** Stock packages before 1.10.0 did not record the quantity they set; both set 2. */
	private const LEGACY_SET = 2;

	/**
	 * Hooks (Import module, dashboard only).
	 */
	public static function register(): void {
		add_action( 'admin_init', [ self::class, 'register_tool' ], 20 );
	}

	/**
	 * admin_init: the Tools entry.
	 */
	public static function register_tool(): void {
		if ( ! class_exists( Tools::class ) ) {
			return;
		}
		Tools::add(
			self::TOOL,
			__( 'Stock set by Gadgetim packages', 'gadgetim-core' ),
			[ self::class, 'run_tool' ],
			Capabilities::SHOP,
			[
				'description' => __( 'Products whose stock a Gadgetim stock package set and nobody has changed since, with the stock each one had just before the package. Tick the products whose earlier stock was right and put it back. From version 1.10.0 on, packages never change a price or a stock the shop set.', 'gadgetim-core' ),
				'button'      => __( 'Put back the ticked stock', 'gadgetim-core' ),
				'order'       => 35,
				'render'      => [ self::class, 'render_tool' ],
			]
		);
	}

	/**
	 * The tool's page address.
	 */
	public static function url(): string {
		return SettingsPage::url( Tools::TAB ) . '#gtm-tool-' . self::TOOL;
	}

	/**
	 * Products a stock package changed whose stock is still what the package set, by ID.
	 *
	 * @return array<int,array{id:int,title:string,before:array,now:array,set:int,package:string,time:int}>
	 */
	public static function rows(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a short admin list, read fresh on purpose.
		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, prev.meta_value AS prev, ms.meta_value AS manage, st.meta_value AS stock, ss.meta_value AS status
				 FROM {$wpdb->posts} p
				 JOIN {$wpdb->postmeta} prev ON prev.post_id = p.ID AND prev.meta_key = %s
				 LEFT JOIN {$wpdb->postmeta} ms ON ms.post_id = p.ID AND ms.meta_key = '_manage_stock'
				 LEFT JOIN {$wpdb->postmeta} st ON st.post_id = p.ID AND st.meta_key = '_stock'
				 LEFT JOIN {$wpdb->postmeta} ss ON ss.post_id = p.ID AND ss.meta_key = '_stock_status'
				 WHERE p.post_type IN ( 'product', 'product_variation' ) AND p.post_status <> 'trash'
				 ORDER BY p.ID ASC",
				Drop::META_PREV_STOCK
			)
		);
		$rows = [];
		foreach ( (array) $found as $r ) {
			$id   = (int) $r->ID;
			$prev = json_decode( (string) $r->prev, true );
			if ( isset( $rows[ $id ] ) || ! is_array( $prev ) || ! empty( $prev['restored'] ) ) {
				continue;
			}
			$set = isset( $prev['set'] ) ? (int) $prev['set'] : self::LEGACY_SET;
			if ( 'yes' !== (string) $r->manage || ! is_numeric( $r->stock ) || (int) $r->stock !== $set ) {
				continue; // Changed again since the package: the shop or an order set it, and that stays.
			}
			$rows[ $id ] = [
				'id'      => $id,
				'title'   => (string) $r->post_title,
				'before'  => [
					'manage'   => true === ( $prev['manage'] ?? null ),
					'quantity' => isset( $prev['quantity'] ) && is_numeric( $prev['quantity'] ) ? (int) $prev['quantity'] : null,
					'status'   => (string) ( $prev['status'] ?? '' ),
				],
				'now'     => [
					'manage'   => true,
					'quantity' => (int) $r->stock,
					'status'   => (string) $r->status,
				],
				'set'     => $set,
				'package' => (string) ( $prev['package'] ?? '' ),
				'time'    => (int) ( $prev['time'] ?? 0 ),
			];
		}
		return $rows;
	}

	/**
	 * The listed products grouped by the package that set their stock, the newest package first. On
	 * the live site most products were set by the 2026-11-27 package (the owner asked for a stock
	 * of 2 everywhere) and about a third again by the 2026-11-28 one, which also replaced changes
	 * the shop had made in between; a group per package lets the shop judge each one as a whole.
	 *
	 * @param array<int,array> $rows From rows().
	 * @return array<int,array{package:string,time:int,rows:array<int,array>}>
	 */
	public static function groups( array $rows ): array {
		$groups = [];
		foreach ( $rows as $row ) {
			$key = '' !== $row['package'] ? $row['package'] : '-';
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = [
					'package' => $key,
					'time'    => 0,
					'rows'    => [],
				];
			}
			$groups[ $key ]['time']   = max( $groups[ $key ]['time'], (int) $row['time'] );
			$groups[ $key ]['rows'][] = $row;
		}
		usort( $groups, static fn( array $a, array $b ): int => $b['time'] <=> $a['time'] );
		return $groups;
	}

	/**
	 * Custom tool UI: the list with a box per product, a group per package, inside the
	 * nonce-protected admin-post form.
	 *
	 * @param array $tool Tool definition.
	 */
	public static function render_tool( array $tool ): void {
		$groups = self::groups( self::rows() );
		if ( ! $groups ) {
			echo '<p class="description">' . esc_html__( 'No product has a stock that a Gadgetim package set and that nobody has changed since. Nothing to put back.', 'gadgetim-core' ) . '</p>';
			return;
		}
		$fa = str_starts_with( get_user_locale(), 'fa' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gtm-tool__form gtm-tool__form--stacked">
			<input type="hidden" name="action" value="<?php echo esc_attr( Tools::ACTION ); ?>">
			<input type="hidden" name="tool" value="<?php echo esc_attr( $tool['id'] ); ?>">
			<?php wp_nonce_field( Tools::ACTION . '_' . $tool['id'] ); ?>
			<p class="description"><?php esc_html_e( 'Each stock package is a group, the newest first. The box in a group\'s heading ticks every product of that package.', 'gadgetim-core' ); ?></p>
			<div style="max-height:480px;overflow:auto;margin-bottom:8px">
				<table class="widefat">
					<thead>
						<tr>
							<td class="check-column"><input type="checkbox" onclick="for (const b of this.closest('table').querySelectorAll('tbody input[type=checkbox]')) { b.checked = this.checked; }" aria-label="<?php esc_attr_e( 'Tick all', 'gadgetim-core' ); ?>"></td>
							<th><?php esc_html_e( 'Product', 'gadgetim-core' ); ?></th>
							<th><?php esc_html_e( 'Stock before the package', 'gadgetim-core' ); ?></th>
							<th><?php esc_html_e( 'Stock now', 'gadgetim-core' ); ?></th>
						</tr>
					</thead>
					<?php foreach ( $groups as $group ) : ?>
						<?php
						/* translators: 1: date and time the package was applied, 2: number of products */
						$heading = sprintf( __( 'Stock package of %1$s: %2$d products', 'gadgetim-core' ), self::when( $group['time'] ), count( $group['rows'] ) );
						?>
						<tbody>
							<tr style="background:#f6f7f7">
								<td class="check-column"><input type="checkbox" onclick="for (const b of this.closest('tbody').querySelectorAll('input[name]')) { b.checked = this.checked; }" aria-label="<?php echo esc_attr( $heading ); ?>"></td>
								<th colspan="3"><strong><?php echo esc_html( $fa ? Digits::for_lang( $heading, 'fa', false ) : $heading ); ?></strong></th>
							</tr>
							<?php foreach ( $group['rows'] as $row ) : ?>
								<tr>
									<th scope="row" class="check-column"><input type="checkbox" name="<?php echo esc_attr( self::FIELD ); ?>[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>"></th>
									<td><a href="<?php echo esc_url( (string) get_edit_post_link( $row['id'] ) ); ?>"><?php echo esc_html( $row['title'] ); ?></a></td>
									<td><?php echo esc_html( self::stock_text( $row['before'] ) ); ?></td>
									<td><?php echo esc_html( self::stock_text( $row['now'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					<?php endforeach; ?>
				</table>
			</div>
			<p>
				<button type="submit" class="button button-secondary"><?php echo esc_html( $tool['button'] ); ?></button>
			</p>
		</form>
		<?php
	}

	/**
	 * Tool callable (Tools::handle verified the nonce and the capabilities): puts the earlier stock
	 * of the ticked products back.
	 *
	 * @param array $tool Tool definition.
	 * @return array{type:string,message:string}
	 */
	public static function run_tool( array $tool ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Tools::handle() ran check_admin_referer() for this tool.
		$ticked = isset( $_POST[ self::FIELD ] ) ? array_map( 'absint', (array) wp_unslash( $_POST[ self::FIELD ] ) ) : [];
		$ticked = array_values( array_unique( array_filter( $ticked ) ) );
		if ( ! $ticked ) {
			return [
				'type'    => 'warning',
				'message' => __( 'No product was ticked, so no stock changed.', 'gadgetim-core' ),
			];
		}
		$result = self::restore( $ticked );
		$names  = implode( '، ', array_map( 'esc_html', array_slice( $result['done'], 0, 30 ) ) );
		if ( count( $result['done'] ) > 30 ) {
			$names .= '، …';
		}
		$message = $result['done']
			/* translators: 1: number of products, 2: product names */
			? sprintf( __( 'The earlier stock was put back for %1$d products: %2$s.', 'gadgetim-core' ), count( $result['done'] ), $names )
			: __( 'No stock was put back.', 'gadgetim-core' );
		if ( $result['skipped'] > 0 ) {
			/* translators: %d: number of products */
			$message .= ' ' . sprintf( __( '%d ticked products were left as they are: their stock changed again since the list was shown, or they could not be saved.', 'gadgetim-core' ), $result['skipped'] );
		}
		if ( str_starts_with( get_user_locale(), 'fa' ) ) {
			$message = Digits::for_lang( $message, 'fa', false );
		}
		return [
			'type'    => $result['skipped'] > 0 ? 'warning' : 'success',
			'message' => $message,
		];
	}

	/**
	 * Puts back the stock a product had before a stock package, for each of $ids that is still on
	 * the list.
	 *
	 * @param int[] $ids Product IDs.
	 * @return array{done:string[],skipped:int}
	 */
	public static function restore( array $ids ): array {
		$rows    = self::rows();
		$done    = [];
		$skipped = 0;
		Drop::quiet_stock_mail( true );
		foreach ( $ids as $id ) {
			$row     = $rows[ (int) $id ] ?? null;
			$product = null !== $row ? wc_get_product( (int) $id ) : null;
			if ( null === $row || ! $product instanceof WC_Product ) {
				++$skipped;
				continue;
			}
			$before = $row['before'];
			$product->set_manage_stock( $before['manage'] );
			if ( $before['manage'] ) {
				$product->set_stock_quantity( (int) $before['quantity'] );
			} else {
				$product->set_stock_status( '' !== $before['status'] ? $before['status'] : 'instock' );
			}
			try {
				$saved = (int) $product->save();
			} catch ( \Throwable $e ) {
				$saved = 0;
			}
			if ( $saved <= 0 ) {
				++$skipped;
				continue;
			}
			$prev = json_decode( (string) get_post_meta( (int) $id, Drop::META_PREV_STOCK, true ), true );
			if ( is_array( $prev ) ) {
				$prev['restored'] = time();
				update_post_meta( (int) $id, Drop::META_PREV_STOCK, (string) wp_json_encode( $prev ) );
			}
			$done[] = $row['title'];
		}
		Drop::quiet_stock_mail( false );
		if ( $done ) {
			Cache::purge_all();
		}
		return [
			'done'    => $done,
			'skipped' => $skipped,
		];
	}

	/**
	 * A stock in words: "2 (In stock)", or "Out of stock, no count".
	 *
	 * @param array $stock { manage, quantity, status }.
	 */
	private static function stock_text( array $stock ): string {
		$names  = function_exists( 'wc_get_product_stock_status_options' ) ? wc_get_product_stock_status_options() : [];
		$status = (string) ( $names[ $stock['status'] ] ?? $stock['status'] );
		$text   = $stock['manage'] && null !== $stock['quantity']
			? sprintf( '%d (%s)', (int) $stock['quantity'], $status )
			/* translators: %s: stock status, e.g. In stock */
			: sprintf( __( '%s, no count', 'gadgetim-core' ), '' !== $status ? $status : __( 'In stock', 'gadgetim-core' ) );
		return str_starts_with( get_user_locale(), 'fa' ) ? Digits::for_lang( $text, 'fa', false ) : $text;
	}

	/**
	 * Date of a package: Jalali for a Persian dashboard.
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
}
