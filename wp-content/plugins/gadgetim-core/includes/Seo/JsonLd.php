<?php
/**
 * JSON-LD: the store (OnlineStore + WebSite) on the home page, a page node on every indexable
 * page, BreadcrumbList on inner pages, and corrections to WooCommerce's product markup.
 *
 * @package Gadgetim\Core
 */

declare( strict_types=1 );

namespace Gadgetim\Core\Seo;

use Gadgetim\Core\Catalog\ProductExtras;
use Gadgetim\Core\I18n\Languages;
use Gadgetim\Core\I18n\PostTranslations;
use Gadgetim\Core\I18n\TermTranslations;
use Gadgetim\Core\Pricing\Calculator;
use Gadgetim\Core\Pricing\Display;
use Gadgetim\Core\Settings\Settings;
use Gadgetim\Core\Support\Phone;
use WC_Product;
use WP_Post;
use WP_Term;

/**
 * Prices in the product markup: schema.org wants an ISO 4217 code, and the store currency
 * "IRT" (Toman) is not one. Amounts are converted to Rial (×10, "IRR") in every offer and
 * price specification. Offers stay removed in contact mode (ContactMode\Enforcement, which
 * runs first).
 */
final class JsonLd {

	/**
	 * Country of the market, per language (coverage: Iran only, owner 2026-11-12).
	 */
	private const COUNTRY = [
		'fa' => 'ایران',
		'en' => 'Iran',
		'ar' => 'إيران',
	];

	/**
	 * Locality and region of the registered address (the eNamad address in the contact settings),
	 * per language; the settings hold the address as one line. Filter: gadgetim_seo_address_parts.
	 */
	private const ADDRESS_PARTS = [
		'fa' => [ 'گله‌دار', 'فارس' ],
		'en' => [ 'Galehdar', 'Fars' ],
		'ar' => [ 'كله دار', 'فارس' ],
	];

	/**
	 * Longest product description Google reads in merchant listings.
	 */
	private const MAX_PRODUCT_DESCRIPTION = 5000;

	/**
	 * Other names the store is known by.
	 */
	private const ALTERNATE_NAMES = [ 'گجتیم', 'Gadgetim', 'GADGETIM' ];

	/** @var array<int,array{0:string,1:string}> Breadcrumbs the theme rendered. */
	private static array $crumbs = [];

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'wp_head', [ self::class, 'print_site' ], 25 );
		add_action( 'wp_head', [ self::class, 'print_page_type' ], 26 );
		add_action( 'wp_head', [ self::class, 'print_section_faq' ], 27 );
		add_filter( 'gadgetim_breadcrumbs', [ self::class, 'capture_crumbs' ], 999, 1 );
		add_action( 'wp_footer', [ self::class, 'print_breadcrumbs' ], 20 );
		add_filter( 'woocommerce_structured_data_product', [ self::class, 'filter_product' ], 30, 2 );
	}

	/**
	 * wp_head (25): OnlineStore + WebSite on the first page of the home page.
	 */
	public static function print_site(): void {
		if ( ! is_front_page() || is_paged() || ! Meta::data()['enabled'] ) {
			return;
		}
		self::print_json( self::site_graph( Languages::current() ) );
	}

	/**
	 * Schema type of a page by its role (the importer's _gtm_page_role); any other indexable page
	 * is a WebPage. The about and contact pages also say the store entity is their subject.
	 */
	private const PAGE_TYPES = [
		'about'   => 'AboutPage',
		'contact' => 'ContactPage',
		'faq'     => 'FAQPage',
	];

	/**
	 * Page types whose subject is the store itself.
	 */
	private const ABOUT_STORE = [ 'AboutPage', 'ContactPage' ];

	/**
	 * wp_head (26): the page node of an indexable page: its type, the website it belongs to, its
	 * own featured image (primaryImageOfPage) and, on the FAQ page, its questions. The theme
	 * reads the questions out of the page content (filter gadgetim_seo_faq_entities); without
	 * them the FAQ page is a plain WebPage, since an FAQPage needs at least one question.
	 */
	public static function print_page_type(): void {
		if ( ! is_page() ) {
			return;
		}
		$data = Meta::data();
		if ( ! $data['enabled'] || $data['noindex'] || '' === $data['canonical'] ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || post_password_required( $post ) ) {
			return;
		}
		$role = (string) get_post_meta( $post->ID, '_gtm_page_role', true );
		$type = self::PAGE_TYPES[ $role ] ?? 'WebPage';
		$root = (string) Languages::with_lang( Languages::DEFAULT, static fn(): string => home_url( '/' ) );
		$page = [
			'@context'   => 'https://schema.org',
			'@type'      => $type,
			'@id'        => $data['canonical'] . '#webpage',
			'url'        => $data['canonical'],
			'name'       => $data['title'],
			'inLanguage' => Languages::hreflang( $data['lang'] ),
			'isPartOf'   => [ '@id' => $root . '#website' ],
		];
		if ( in_array( $type, self::ABOUT_STORE, true ) ) {
			$page['about'] = [ '@id' => $root . '#organization' ];
		}
		if ( '' !== $data['description'] ) {
			$page['description'] = $data['description'];
		}
		$image = self::page_image( $post, $data['lang'] );
		if ( null !== $image ) {
			$page['primaryImageOfPage'] = $image;
		}
		if ( 'FAQPage' === $type ) {
			$questions = array_values( array_filter( (array) apply_filters( 'gadgetim_seo_faq_entities', [], $post ), 'is_array' ) );
			if ( $questions ) {
				$page['mainEntity'] = $questions;
			} else {
				$page['@type'] = 'WebPage';
			}
		}
		if ( self::GUIDE_TEMPLATE === get_page_template_slug( $post ) ) {
			$page = self::guide_article( $page, $post, $root, $data['lang'] );
		}
		self::print_json( $page );
	}

	/**
	 * Page template of the buying-guide pages (theme 1.1.0).
	 */
	private const GUIDE_TEMPLATE = 'page-templates/guide.php';

	/**
	 * A buying guide is an article the shop wrote (SEO run of 2026-11-20: three of the five page-one
	 * rivals of «راهنمای خرید اسپیکر بلوتوثی» and «شارژر فست چیست» mark theirs up as Article). The
	 * page node becomes an Article with its headline, dates, the shop as author and publisher, and
	 * its featured image; the website link, description and canonical stay as they were.
	 *
	 * @param array<string,mixed> $page Page node.
	 * @param WP_Post             $post Page.
	 * @param string              $root Home URL of the default language.
	 * @param string              $lang Current language.
	 * @return array<string,mixed>
	 */
	private static function guide_article( array $page, WP_Post $post, string $root, string $lang ): array {
		$shop = [
			'@type' => 'Organization',
			'@id'   => $root . '#organization',
			'name'  => Settings::get_lang( 'brand.name', $lang, (string) get_bloginfo( 'name' ) ),
			'url'   => $root,
		];
		$page['@type']            = 'Article';
		$page['headline']         = mb_substr( (string) $page['name'], 0, 110 );
		$page['datePublished']    = (string) get_post_time( 'c', true, $post );
		$page['dateModified']     = (string) get_post_modified_time( 'c', true, $post );
		$page['author']           = $shop;
		$page['publisher']        = $shop;
		$page['mainEntityOfPage'] = (string) $page['url'];
		if ( isset( $page['primaryImageOfPage'] ) ) {
			$page['image'] = $page['primaryImageOfPage'];
		}
		return $page;
	}

	/**
	 * wp_head (27): FAQPage for the questions a product text, a category or brand introduction or a
	 * guide page answers in its own FAQ section (CNT.16-02, 2026-11-17: every product text and eleven
	 * category texts carry one, and none was marked up; 2026-11-20: the buying-guide pages carry one
	 * too). Only the first page of an indexable archive, product or page, and only the text shown in
	 * the current language, so the markup matches the page. The FAQ page itself is left to
	 * print_page_type(), which already makes it the FAQPage node.
	 */
	public static function print_section_faq(): void {
		if ( is_paged() ) {
			return;
		}
		$data = Meta::data();
		if ( ! $data['enabled'] || $data['noindex'] || '' === $data['canonical'] ) {
			return;
		}
		$lang = $data['lang'];
		$html = '';
		$item = get_queried_object();
		if ( ( is_singular( 'product' ) || self::is_guide_page( $item ) ) && $item instanceof WP_Post && ! post_password_required( $item ) ) {
			$html = Languages::DEFAULT === $lang ? (string) $item->post_content : PostTranslations::get( $item->ID, 'content', $lang );
		} elseif ( ( is_product_category() || is_tax( \Gadgetim\Core\Catalog\Brands::TAXONOMY ) ) && $item instanceof WP_Term ) {
			$html = Languages::DEFAULT === $lang ? (string) $item->description : TermTranslations::description( $item, $lang );
		}
		$questions = self::section_faq( $html );
		if ( ! $questions ) {
			return;
		}
		self::print_json(
			[
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'@id'        => $data['canonical'] . '#faq',
				'url'        => $data['canonical'],
				'inLanguage' => Languages::hreflang( $lang ),
				'mainEntity' => $questions,
			]
		);
	}

	/**
	 * Whether the queried object is a content page whose own FAQ section should be marked up: any
	 * page except the FAQ page, whose questions already form its FAQPage node (print_page_type()).
	 *
	 * @param mixed $item Queried object.
	 */
	private static function is_guide_page( $item ): bool {
		return is_page() && $item instanceof WP_Post
			&& 'faq' !== (string) get_post_meta( $item->ID, '_gtm_page_role', true );
	}

	/**
	 * Question nodes of the FAQ section of a text: every h3 with the paragraphs or list under it,
	 * after the h2 whose heading names questions (fa «پرسش‌ها / سؤالات / سوالات», en "FAQ /
	 * questions", ar «الأسئلة»), up to the next h2.
	 *
	 * @param string $html Text.
	 * @return array<int,array<string,mixed>>
	 */
	public static function section_faq( string $html ): array {
		if ( '' === $html || ! preg_match( '~<h2[^>]*>(?:(?!</h2>).)*(?:پرسش|سؤال|سوال|FAQ|[Qq]uestions|الأسئلة|أسئلة)(?:(?!</h2>).)*</h2>(.*?)(?=<h2[\s>]|$)~isu', $html, $section ) ) {
			return [];
		}
		$parts = preg_split( '~(<h3[^>]*>.*?</h3>)~isu', $section[1], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$out   = [];
		for ( $i = 0, $n = count( (array) $parts ); $i < $n; $i++ ) {
			if ( ! preg_match( '~^<h3[^>]*>(.*?)</h3>$~isu', trim( $parts[ $i ] ), $q ) ) {
				continue;
			}
			$name   = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $q[1] ) ) );
			$answer = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) ( $parts[ $i + 1 ] ?? '' ) ) ) );
			if ( '' === $name || '' === $answer || str_starts_with( trim( (string) ( $parts[ $i + 1 ] ?? '' ) ), '<h3' ) ) {
				continue;
			}
			$out[] = [
				'@type'          => 'Question',
				'name'           => $name,
				'acceptedAnswer' => [
					'@type' => 'Answer',
					'text'  => $answer,
				],
			];
		}
		return $out;
	}

	/**
	 * The page's own featured image as an ImageObject; null without one, or when its words are
	 * in another language (that page shares the store card of its language instead).
	 *
	 * @return array<string,mixed>|null
	 */
	private static function page_image( WP_Post $post, string $lang ): ?array {
		$id = (int) get_post_thumbnail_id( $post );
		if ( $id <= 0 || ! Meta::image_speaks( $id, $lang ) ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( ! is_array( $src ) || empty( $src[0] ) ) {
			return null;
		}
		$node = [
			'@type'  => 'ImageObject',
			'url'    => Text::encode_url( (string) $src[0] ),
			'width'  => (int) ( $src[1] ?? 0 ),
			'height' => (int) ( $src[2] ?? 0 ),
		];
		$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		if ( '' !== $alt ) {
			$node['caption'] = $alt;
		}
		return $node;
	}

	/**
	 * The @graph of the home page in $lang.
	 *
	 * @return array<string,mixed>
	 */
	public static function site_graph( string $lang ): array {
		$root     = (string) Languages::with_lang( Languages::DEFAULT, static fn(): string => home_url( '/' ) );
		$home     = home_url( '/' );
		$name     = Settings::get_lang( 'brand.name', $lang, (string) get_bloginfo( 'name' ) );
		$icon     = get_theme_file_uri( 'assets/img/icon-512.png' );
		$phone    = Phone::to_e164_iran( (string) Settings::get( 'contact.phone', '' ) );
		$email    = sanitize_email( (string) Settings::get( 'contact.email', '' ) );
		$address  = Settings::get_lang( 'contact.address', $lang, '' );
		$country  = self::COUNTRY[ $lang ] ?? self::COUNTRY['fa'];
		$langs    = array_map( [ Languages::class, 'hreflang' ], Languages::public_codes() );
		$profiles = SettingsTab::profiles();
		foreach ( [ 'instagram' => 'https://www.instagram.com/%s/', 'telegram' => 'https://t.me/%s' ] as $network => $pattern ) {
			$handle = Phone::handle( (string) Settings::get( 'contact.' . $network, '' ) );
			if ( '' !== $handle ) {
				$profiles[] = sprintf( $pattern, rawurlencode( $handle ) );
			}
		}

		$store = [
			'@type'         => 'OnlineStore',
			'@id'           => $root . '#organization',
			'name'          => $name,
			'alternateName' => array_values( array_diff( self::ALTERNATE_NAMES, [ $name ] ) ),
			'url'           => $home,
			'logo'          => [
				'@type'  => 'ImageObject',
				'url'    => $icon,
				'width'  => 512,
				'height' => 512,
			],
			'description'   => Meta::description( $lang ),
			'areaServed'    => [
				'@type'      => 'Country',
				'name'       => $country,
				'identifier' => 'IR',
			],
			'knowsLanguage' => array_values( $langs ),
		];
		$image = Meta::data()['image'];
		if ( is_array( $image ) ) {
			$store['image'] = $image['url'];
		}
		if ( '' !== $email ) {
			$store['email'] = $email;
		}
		if ( '' !== $phone ) {
			$store['telephone']    = $phone;
			$store['contactPoint'] = [
				[
					'@type'             => 'ContactPoint',
					'telephone'         => $phone,
					'contactType'       => 'customer service',
					'areaServed'        => 'IR',
					'availableLanguage' => array_values( $langs ),
				],
			];
		}
		if ( '' !== $address ) {
			/**
			 * Filters the [ locality, region ] of the store address per language.
			 *
			 * @param array<string,array{0:string,1:string}> $parts Parts per language.
			 */
			$parts            = (array) apply_filters( 'gadgetim_seo_address_parts', self::ADDRESS_PARTS );
			$part             = (array) ( $parts[ $lang ] ?? $parts['fa'] ?? [] );
			$store['address'] = array_filter(
				[
					'@type'           => 'PostalAddress',
					'streetAddress'   => $address,
					'addressLocality' => (string) ( $part[0] ?? '' ),
					'addressRegion'   => (string) ( $part[1] ?? '' ),
					'addressCountry'  => 'IR',
				],
				static fn( $value ): bool => '' !== $value
			);
		}
		if ( $profiles ) {
			$store['sameAs'] = array_values( array_unique( $profiles ) );
		}
		$policy = self::return_policy( true );
		if ( null !== $policy ) {
			$store['hasMerchantReturnPolicy'] = $policy;
		}

		$site = [
			'@type'      => 'WebSite',
			'@id'        => $root . '#website',
			'url'        => $home,
			'name'       => $name,
			'alternateName' => array_values( array_diff( self::ALTERNATE_NAMES, [ $name ] ) ),
			'inLanguage' => Languages::hreflang( $lang ),
			'publisher'  => [ '@id' => $root . '#organization' ],
		];

		return [
			'@context' => 'https://schema.org',
			'@graph'   => [ $store, $site ],
		];
	}

	/**
	 * gadgetim_breadcrumbs (999): remembers the trail the theme renders.
	 *
	 * @param mixed $crumbs [ [ label, url ], … ].
	 * @return mixed
	 */
	public static function capture_crumbs( $crumbs ) {
		if ( is_array( $crumbs ) ) {
			self::$crumbs = array_values( $crumbs );
		}
		return $crumbs;
	}

	/**
	 * wp_footer (20): BreadcrumbList for the trail shown on the page (indexable pages only).
	 */
	public static function print_breadcrumbs(): void {
		$data = Meta::data();
		if ( count( self::$crumbs ) < 2 || ! $data['enabled'] || $data['noindex'] ) {
			return;
		}
		$items = [];
		$last  = count( self::$crumbs ) - 1;
		foreach ( self::$crumbs as $i => $crumb ) {
			$label = trim( html_entity_decode( wp_strip_all_tags( (string) ( $crumb[0] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$url   = (string) ( $crumb[1] ?? '' );
			if ( '' === $label ) {
				continue;
			}
			if ( $i === $last && '' !== $data['canonical'] ) {
				$url = $data['canonical'];
			}
			$item = [
				'@type'    => 'ListItem',
				'position' => count( $items ) + 1,
				'name'     => $label,
			];
			if ( '' !== $url ) {
				$item['item'] = Text::encode_url( $url );
			}
			$items[] = $item;
		}
		if ( count( $items ) < 2 ) {
			return;
		}
		self::print_json(
			[
				'@context'        => 'https://schema.org',
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $items,
			]
		);
	}

	/**
	 * woocommerce_structured_data_product (30): Toman → Rial in every offer, and a description
	 * within Google's 5,000-character limit (WooCommerce copies the short description, which on
	 * the imported products often holds the whole article: "Invalid string length" in the Rich
	 * Results Test, 2026-11-12). Sale dates only as the shop set them (sale_dates()).
	 *
	 * @param mixed $markup  Product markup.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public static function filter_product( $markup, $product = null ) {
		if ( ! is_array( $markup ) ) {
			return $markup;
		}
		if ( isset( $markup['description'] ) && is_string( $markup['description'] )
			&& mb_strlen( $markup['description'], 'UTF-8' ) > self::MAX_PRODUCT_DESCRIPTION ) {
			$markup['description'] = Text::shorten( Text::plain( $markup['description'] ), self::MAX_PRODUCT_DESCRIPTION - 10 );
		}
		if ( ! empty( $markup['offers'] ) && is_array( $markup['offers'] ) ) {
			$markup['offers'] = self::to_rial( $markup['offers'] );
			$markup['offers'] = self::list_price_as_shown( $markup['offers'] );
			if ( $product instanceof WC_Product ) {
				$markup['offers'] = self::sale_dates( $markup['offers'], self::sale_start( $product ), self::placeholder_end() );
			}
			$markup['offers'] = self::with_return_policy( $markup['offers'], self::return_policy( false ) );
		}
		// A copy is not the brand's own product: the page names the brand it copies next to its
		// «Not original» label, the data names no brand (Google's merchant listings refuse goods that
		// carry another company's mark, 2026-11-25).
		if ( $product instanceof WC_Product && ! ProductExtras::is_original( $product ) ) {
			unset( $markup['brand'] );
		}
		// Model, MPN and GTIN from the product's own specification table (ProductIds; none for a
		// copy). A value WooCommerce already put in the markup stays.
		if ( $product instanceof WC_Product ) {
			foreach ( ProductIds::for_product( $product ) as $key => $value ) {
				if ( empty( $markup[ $key ] ) ) {
					$markup[ $key ] = $value;
				}
			}
		}
		return $markup;
	}

	/**
	 * Keeps a ListPrice only where the page shows the old price struck through: from the strike
	 * threshold up (Pricing\Display::thresholds(), design §5.5). Below it the page prints one price,
	 * so a ListPrice would claim a discount the shopper never sees, and Google expects the markup to
	 * match the page (deep check SCH.3-03, 2026-11-20: Sonify, 6% off, showed one price and carried
	 * ListPrice 130,350,000 IRR).
	 *
	 * @param array<mixed> $offers Offers of WooCommerce's product markup.
	 * @return array<mixed>
	 */
	public static function list_price_as_shown( array $offers ): array {
		$strike  = (int) ( Display::thresholds()['strike'] ?? 10 );
		$is_list = static fn( $spec ): bool => is_array( $spec ) && false !== stripos( (string) ( $spec['priceType'] ?? '' ), 'ListPrice' );
		foreach ( $offers as $i => $offer ) {
			if ( ! is_array( $offer ) || empty( $offer['priceSpecification'] ) || ! is_array( $offer['priceSpecification'] ) ) {
				continue;
			}
			$now  = isset( $offer['price'] ) && is_numeric( $offer['price'] ) ? (float) $offer['price'] : null;
			$list = null;
			foreach ( $offer['priceSpecification'] as $spec ) {
				if ( ! is_array( $spec ) || ! is_numeric( $spec['price'] ?? null ) ) {
					continue;
				}
				if ( $is_list( $spec ) ) {
					$list = (float) $spec['price'];
				} elseif ( null === $now ) {
					$now = (float) $spec['price'];
				}
			}
			if ( null === $list || null === $now || Calculator::percent_off( $list, $now ) >= $strike ) {
				continue;
			}
			$offers[ $i ]['priceSpecification'] = array_values(
				array_filter( $offer['priceSpecification'], static fn( $spec ): bool => ! $is_list( $spec ) )
			);
		}
		return $offers;
	}

	/**
	 * Sale dates as the shop set them (2026-12-10). WooCommerce writes an end date into every offer
	 * (priceValidUntil, and validThrough on each price specification). Unless the shop scheduled
	 * the sale, that date is a placeholder, 31 December of next year (WC_Structured_Data). Google
	 * reads it as the end of a sale whose start is missing: Search Console listed "Missing field
	 * validFrom (in offers)" for all 60 merchant listings on 2026-12-10.
	 *
	 * Placeholders go, so an offer with no schedule names no sale period. A real end stays, and a
	 * scheduled sale gets its real start as validFrom on the offer and on the price specification
	 * that carries the sale price (Google's merchant listing guide, "Sale duration").
	 *
	 * @param array<mixed> $offers      Offers of WooCommerce's product markup.
	 * @param string       $start       Start of the shop's scheduled sale (ISO 8601), or ''.
	 * @param string       $placeholder WooCommerce's placeholder end date (placeholder_end()).
	 * @return array<mixed>
	 */
	public static function sale_dates( array $offers, string $start, string $placeholder ): array {
		foreach ( $offers as $i => $offer ) {
			if ( ! is_array( $offer ) ) {
				continue;
			}
			if ( '' !== $placeholder && $placeholder === ( $offer['priceValidUntil'] ?? null ) ) {
				unset( $offer['priceValidUntil'] );
			}
			$has_end = isset( $offer['priceValidUntil'] );
			if ( ! empty( $offer['priceSpecification'] ) && is_array( $offer['priceSpecification'] ) ) {
				foreach ( $offer['priceSpecification'] as $j => $spec ) {
					if ( ! is_array( $spec ) ) {
						continue;
					}
					if ( '' !== $placeholder && $placeholder === ( $spec['validThrough'] ?? null ) ) {
						unset( $spec['validThrough'] );
					}
					$type    = (string) ( $spec['priceType'] ?? '' );
					$is_list = false !== stripos( $type, 'ListPrice' ) || false !== stripos( $type, 'StrikethroughPrice' );
					if ( '' !== $start && ! $is_list && isset( $spec['validThrough'] ) ) {
						$spec['validFrom'] = $start;
					}
					$offer['priceSpecification'][ $j ] = $spec;
				}
			}
			if ( '' !== $start && $has_end ) {
				$offer['validFrom'] = $start;
			}
			$offers[ $i ] = $offer;
		}
		return $offers;
	}

	/**
	 * The store's return policy (2026-12-11), from the return window the site promises in its trust
	 * badges and policy texts (setting trust.return_window, «۷ روز ضمانت بازگشت کالا») and the terms
	 * page, which since then states it: returns within the window by mail, free for a defective or
	 * wrong item, and the buyer's right to withdraw without a reason under article 37 of Iran's
	 * Electronic Commerce Law (at least 7 working days; the buyer pays only the return shipping).
	 * Search Console listed "Missing field hasMerchantReturnPolicy" for all 60 merchant listings.
	 *
	 * Google recommends the policy on the organization, with the full set of properties, and allows a
	 * smaller one on each offer; both are given. Null when the setting names no number of days.
	 *
	 * @param bool $full The organization's policy (true) or an offer's (false).
	 * @return array<string,mixed>|null
	 */
	public static function return_policy( bool $full ): ?array {
		$days = self::return_days( Settings::get_lang( 'trust.return_window', 'fa' ) );
		if ( $days <= 0 ) {
			return null;
		}
		$policy = [
			'@type'                => 'MerchantReturnPolicy',
			'applicableCountry'    => 'IR',
			'returnPolicyCountry'  => 'IR',
			'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
			'merchantReturnDays'   => $days,
			'returnMethod'         => 'https://schema.org/ReturnByMail',
		];
		if ( $full ) {
			$policy['itemDefectReturnFees'] = 'https://schema.org/FreeReturn';
			$terms                          = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;
			if ( $terms > 0 && 'publish' === get_post_status( $terms ) ) {
				$policy['merchantReturnLink'] = (string) get_permalink( $terms );
			}
		}
		return $policy;
	}

	/**
	 * Number of days in a return-window text («۷ روز ضمانت بازگشت کالا», "7-day returns"), 0 when none.
	 */
	public static function return_days( string $text ): int {
		$latin = strtr( $text, array_combine( [ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ], [ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ] ) );
		return 1 === preg_match( '/(?<!\d)(\d{1,3})(?!\d)/', $latin, $m ) && (int) $m[1] > 0 && (int) $m[1] <= 365 ? (int) $m[1] : 0;
	}

	/**
	 * Puts the return policy on every offer that has none.
	 *
	 * @param array<mixed>              $offers Offers of WooCommerce's product markup.
	 * @param array<string,mixed>|null $policy An offer's return policy, or null.
	 * @return array<mixed>
	 */
	public static function with_return_policy( array $offers, ?array $policy ): array {
		if ( null === $policy ) {
			return $offers;
		}
		foreach ( $offers as $i => $offer ) {
			if ( is_array( $offer ) && ! isset( $offer['hasMerchantReturnPolicy'] ) ) {
				$offers[ $i ]['hasMerchantReturnPolicy'] = $policy;
			}
		}
		return $offers;
	}

	/**
	 * Start of the shop's own sale schedule for a product (ISO 8601), or '' when the product is not
	 * on sale, the sale has no end date, or no start was set.
	 */
	public static function sale_start( WC_Product $product ): string {
		if ( ! $product->is_on_sale() || ! $product->get_date_on_sale_to() ) {
			return '';
		}
		$from = $product->get_date_on_sale_from();
		return $from ? $from->format( DATE_ATOM ) : '';
	}

	/**
	 * The end date WooCommerce writes when the shop set none: 31 December of next year, the same
	 * expression as WC_Structured_Data::generate_product_data() (WooCommerce 11.3).
	 */
	public static function placeholder_end(): string {
		return gmdate( 'Y-12-31', time() + YEAR_IN_SECONDS );
	}

	/**
	 * Walks offers / price specifications and converts IRT amounts to IRR.
	 *
	 * @param array<mixed> $node Markup node.
	 * @return array<mixed>
	 */
	public static function to_rial( array $node ): array {
		$is_irt = isset( $node['priceCurrency'] ) && 'IRT' === strtoupper( (string) $node['priceCurrency'] );
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$node[ $key ] = self::to_rial( $value );
			} elseif ( $is_irt && in_array( $key, [ 'price', 'lowPrice', 'highPrice', 'minPrice', 'maxPrice' ], true ) && is_numeric( $value ) ) {
				$node[ $key ] = wc_format_decimal( (string) ( (float) $value * 10 ), wc_get_price_decimals() );
			}
		}
		if ( $is_irt ) {
			$node['priceCurrency'] = 'IRR';
		}
		return $node;
	}

	/**
	 * Prints one JSON-LD block.
	 *
	 * @param array<string,mixed> $data Data.
	 */
	private static function print_json( array $data ): void {
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( false !== $json ) {
			echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with the HEX flags.
		}
	}
}
