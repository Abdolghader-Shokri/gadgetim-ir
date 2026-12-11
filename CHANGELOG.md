# Changelog

Every delivery of the plugin and the theme to the live site is a numbered release (owner, 2026-11-18). Both packages carry the same number:
- Z for fixes only;
- Y for new features or visible changes;
- X for a breaking change.

The release steps are in the README, under "Release". The newest release comes first.

## 1.16.0 — 2026-12-11

The owner's own tasks, done by the update package, and the store's return policy in the markup. It includes everything of 1.15.0, which never reached the live site.

On 2026-12-11 the owner handed over every task and decision that waited for them («هر کاری که لازمه که من انجام بدم و یا تصمیم بگیرم رو خودت … انجامش بده»). Without a login to the dashboard, the update package is the only way to do them, so a content package can now carry them.

**Owner tasks in a content package (new).** `Import\OwnerTasks` reads five new lists of a package manifest. Each entry is guarded, so nothing the shop changed by hand is overwritten:
- `settings[]`: sets a Gadgetim setting of an allow-list only where it still has the expected value, or swaps one line of a per-language list only where that exact line is.
- `product_cats[]`: adds categories to a product, never removes one; the product's slug guards the ID.
- `term_names[]`: renames a product category only where it still has the expected name; its address (slug) stays.
- `page_texts[]`: corrects a page text in Persian, English or Arabic only where the old text is found the expected number of times.
- `plugins[]`: installs a plugin of an allow-list (only LiteSpeed Cache) that the site does not have yet, after a SHA-256 check, switches it on, configures it, and loads the site from the server. On a fatal error it is switched off again. A plugin the site already has is left with its own settings. A package with a plugin is imported only on an administrator's dashboard page load, never from WP-Cron.

The dashboard box «بسته‌های گجتیم» lists every entry, in Persian and Arabic too. `tools/build-content-drop.php` and `tools/build-update-bundle.php` know the new lists.

**LiteSpeed Cache settings (new).** `Support\LiteSpeed` gives the plugin the settings of the guide of 2026-12-06 (D20) through the plugin's own settings API, which also writes its `.htaccess` rules:
- nothing is cached for logged-in users, commenters or the REST API, and there is no separate mobile cache;
- pages are kept 10 hours, the home page and feeds 1 hour, 403 and 404 pages 1 hour, and server errors are never cached;
- the whole cache is emptied after plugin and theme upgrades, and stale pages are never served.

The settings are read back, and what was set is stored in the option `gadgetim_litespeed_setup`.

**Return policy in the markup (new).** What Search Console showed on 2026-12-10: "Missing field hasMerchantReturnPolicy (in offers)" on all 60 merchant listings.
- The site already promises «۷ روز ضمانت بازگشت» in its trust badges and in the setting `trust.return_window`.
- `Seo\JsonLd::return_policy()` takes the number of days from that setting. It gives the OnlineStore the full policy: Iran, a finite window of 7 days, returns by mail, free returns of a defective item, and a link to the terms page. Every offer gets the smaller set Google allows there.
- No fee amount is claimed for a return without a reason, because the shop's return shipping cost is not known.
- Without a number in the setting, no policy is given.

Tested:
- `tests/Seo/ReturnPolicyTest.php` (new: 4 tests, 21 assertions), which caught a day count read from "1000 روز" as 100 before release.
- `tests/Import/OwnerTasksTest.php` (new: 6 tests, 42 assertions), on a scratch copy.
- Also on the scratch copy, all passing: `SaleDatesTest`, `ListPriceSchemaTest`, `ProductIdsTest` and `LegacyUrlsTest`. In all, 30 tests and 183 assertions.
- A second scratch copy at the live version (1.14.1, database of 2026-12-08) took the whole update package. Code 1.14.1 → 1.16.0, then the content package: 3 settings, 1 product category, 3 category names, the terms text in three languages, and LiteSpeed Cache 7.9.4 installed and switched on. The glasses product (#6313) is not in that copy's database, so its entry was refused there.
- HTTP checks before and after on that copy:
  - the verification tag, the Instagram link and `sameAs` are on the home page, and «… و تلگرام» is gone in all three languages;
  - the return policy is on the store and on an offer;
  - the 2027-12-31 date is gone;
  - the new terms sentence is on the page in all three languages;
  - the order-tracking page is no-cache, and the LiteSpeed REST route answers;
  - the old-address 301, robots.txt, the sitemaps and REST are unchanged.
- LiteSpeed's 12 options read back exactly as set, and its `.htaccess` block (`CacheLookup on`) was written.

## 1.15.0 — 2026-12-10

One fix to the product markup, and the two changes that the LiteSpeed Cache guide of 2026-12-06 (D20) promised for the next package.

**Sale dates only as the shop set them.** What Search Console showed on 2026-12-10: all 60 merchant listings carry "Missing field "validFrom" (in "offers")".
- WooCommerce 11.3 writes an end date into every offer: `priceValidUntil`, and `validThrough` on each price specification. Unless a sale is scheduled, that date is a placeholder, 31 December of next year. Today it is 2027-12-31, on products on sale and on products not on sale alike.
- Google's merchant listing guide ("Sale duration") reads these dates as the period of a sale and asks for its start. The shop schedules no sales, so the markup claimed a sale that ends on 2027-12-31, which the page never shows.

`Seo\JsonLd::sale_dates()` now drops the placeholder from the offer and from every price specification. A scheduled sale keeps its real end and gets its real start as `validFrom`, on the offer and on the price specification that carries the sale price. Prices, the ListPrice rule (`list_price_as_shown()`), availability and everything else in the markup stay as they were.

**The order-tracking page is never page-cached (new).** Its form carries a WordPress security code that expires after 12 to 24 hours. A cached copy could answer "form expired". `Support\Cache::keep_forms_uncached()` runs on `template_redirect` and marks a page that holds `[woocommerce_order_tracking]` as not cacheable for every supported page cache: the `DONOTCACHEPAGE` constant, no-cache headers, and LiteSpeed Cache's `litespeed_control_set_nocache`. The Persian, English and Arabic versions are the same page, so all three are covered.

**An update package empties the page cache (new).** After a package is applied, `Import\Bundle::apply()` calls `Support\Cache::purge_all()`. Without it, pages cached before the update kept the old markup for the cache lifetime: up to 10 hours with the guide's settings. Without a page cache plugin this does nothing.

Tested:
- `tests/Seo/SaleDatesTest.php` (new: 6 tests, 26 assertions) and `tests/Pricing/ListPriceSchemaTest.php`.
- On Local, read only: WooCommerce's markup of product #840 after the filters has no `priceValidUntil` and no `validThrough`, and keeps its ListPrice.
- On a scratch copy at the live version (1.14.1, database of 2026-12-08), with the update package applied from the command line: the plugin and the theme went from 1.14.1 to 1.15.0 with no error. 15 HTTP checks before and after:
  - the order-tracking page in all three languages now answers `Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private`; the home page, the shop, a category and "About us" carry no such header, as before;
  - a product on sale (#6503) and one not on sale (#6378) lost the 2027-12-31 dates;
  - with a sale scheduled on the copy from 2026-12-09 to 2026-12-25, #6503 carried `validFrom` and the real end on the offer and on its sale price, and no date on its ListPrice;
  - the old filter address still gives its 301 to `/shop/`; robots.txt, `wp-sitemap.xml`, `/old-urls-sitemap.xml` and REST answer 200; no fatal error anywhere.

## 1.14.1 — 2026-12-08

A fix to the 1.14.0 redirect of the old filter addresses.

**A paged old filter address now lands on the first page of its listing.** The old theme paged the filtered list, for example `/shop/page/7/?dina_brand=…`. Until now the 301 kept the path and dropped only the query string, so it sent the visitor and Google to page 7 of the unfiltered list. What we saw on 2026-12-08:
- 139 of the 954 old addresses in `data/old-urls.txt` end in `/page/2/` to `/page/7/`: 138 under `/shop/` and one under the computer-accessories category.
- On the live site `/shop/page/7/` and that category's `/page/2/` answer 404. So 4 of the listed addresses ended in a 301 and then a 404. The other 135 landed on a page of the unfiltered list, with products other than the ones Google had indexed.
- The Search Console "Not found (404)" report already held 11 old paged addresses. Google crawled them from 2026-11-05 to 11-13, before their 301 went live.

`LegacyUrls::redirect_target()` now also drops a trailing `/page/N/`. So `/shop/page/7/?dina_brand=…` goes to `/shop/`, and `/en/shop/page/2/?dina_brand=…` goes to `/en/shop/`. `Redirects::drop_legacy_params()`, the fallback on `parse_request`, now calls the same function, so both paths send the same target. Every other address, and the sitemap, behave as in 1.14.0.

Tested on a scratch copy at the live version (1.14.0), with the update package applied from the command line: `tests/Catalog/LegacyUrlsTest.php`, which now also checks that no address on the list lands on a paged list, and 28 HTTP checks before and after.

## 1.14.0 — 2026-12-07

One change for the move from the old site, which Search Console shows is stuck.

**Old filter addresses answer at plugin load, and a sitemap lists them (new).** What Search Console showed on 2026-12-07:
- In the 28 days to 2026-12-05, the old theme's filter addresses (`?dina_brand=…`) took 25% of the site's page impressions: 288 of 1,173. The real category pages took 73.
- Google's sample of 1,000 indexed pages holds 660 of them. All were last crawled between 2026-11-05 and 11-12, before their 301 went live on 2026-11-22 (1.3.1).
- In 90 days Google fetched only 294 of these redirects, at 824 ms each on average.

Google's site-move guide says the speed of processing moved URLs depends on the number of URLs and the server speed. It also asks for a sitemap of the old URLs next to the new one.

`Catalog\LegacyUrls` runs first in `Plugin::boot()`, before the modules register and before WooCommerce and the theme load:
- A GET or HEAD request with a parameter of the old theme gets its 301 to the same path without a query string right there. On a scratch copy at the live version, the median answer went from 0.598 s to 0.199 s. HEAD requests got a 200 before and now get the 301 too. `Redirects::drop_legacy_params()` stays as the fallback.
- `/old-urls-sitemap.xml` lists the 954 old addresses Search Console reported, each with `<lastmod>` 2026-11-22, the day its redirect went live. They are kept in `data/old-urls.txt`, which `tools/old-urls-list.php` builds from the Search Console exports. The sitemap is for Search Console only: it is in neither the sitemap index nor robots.txt. robots.txt already lets Google fetch every address on the list.

Admin, AJAX, `wc-ajax`, REST, cron, WP-CLI, XML-RPC and POST requests are untouched, and so is every other page.

Tested on a scratch copy at the live version: `tests/Catalog/LegacyUrlsTest.php`, plus 19 HTTP checks before and after (old addresses, the sitemap, normal pages, robots.txt, `wp-sitemap.xml`, REST, AJAX, `wc-ajax`, cron and POST).

## 1.13.0 — 2026-12-03

Two changes for the searches a small shop of genuine goods can win: exact models.

**Model, MPN and GTIN in the product markup (new).** On 2026-12-03 we measured eight exact-model searches for products the shop sells: «انکر r50i nc», «liberty 4 pro», «bidet pro گرین لاین», «multi shovel گرین لاین», «trackfit pro پرودو», «jbl xtreme 4», «ep-t4511» and «jbl tune 730bt». In all eight, gadgetim's indexed product pages were outside the first 20 results (`ops/BASELINE.md`). The product markup named the brand, but no model, no MPN and no GTIN, while the specification tables hold them.

`Seo\ProductIds` reads them from the table, and `JsonLd::filter_product` adds them:
- `model`: the «مدل» row, without a parenthetical note, and not when it is Persian prose. 79 products get one.
- `mpn`: the maker's code from «کد کالا», such as GNBIDPWTNKBK or EP-T4511XBEGAE, but not the shop's own GTM- codes. Failing that, a «مدل» value that is a code. 53 products get one.
- `gtin`: a barcode with a valid GS1 check digit, outside the restricted ranges, and only when the table holds exactly one. Several tables list 990… numbers, which fall in GS1's coupon range, not product codes, and some list a different barcode per colour. 4 products get one.

A copy gets none, as it already gets no brand. A value WooCommerce already put in the markup stays.

**The old shop address goes to the shop (new).** Google still listed `/فروشگاه/` and `/فروشگاه/page/2/` with the old site's title, and they answered 404. `Catalog\Redirects::old_shop_url` now sends them, and every `/فروشگاه/page/N/`, to the shop page with a 301.

Tested: `tests/Seo/ProductIdsTest.php` on a scratch copy at the live version, plus the product markup and the redirect read over HTTP there.

## 1.12.1 — 2026-12-02

**Torob's plugin gets the Persian product address (fix).** The owner will install Torob's official WooCommerce plugin (`products-extractor-for-woocommerce` 2.4.0) to list the shop on Torob. We first tested it on a scratch copy with WooCommerce 11.3 and outbound HTTP blocked. The source review is in `ops/DECISIONS.md` (C6) and the owner guide. It is compatible.

One conflict with the multilingual URLs was found. The plugin queues a product for its webhook when the price, stock status, name or images change. It takes the address from `$product->get_permalink()` at that moment. During an `/en/` or `/ar/` request, for example an order from the English or Arabic version that takes a product out of stock, that is the English or Arabic page; the scratch test queued «/ar/product/شاحن-سامسونج-45-واط-…». Torob would then send its Persian buyers to the Arabic page.

`I18n\TorobUrls` runs on `shutdown` at priority 1, right after Torob writes its queue at priority 0. It runs only on a secondary-language request and only when Torob's plugin is active. It puts every queued English or Arabic address back to the product's Persian address before Torob sends it, since Torob sends only rows at least five minutes old. Nothing runs on Persian requests or without the plugin.

Tested on the scratch copy with the Torob plugin active:
- `tests/Seo/TorobQueueTest.php`;
- an Arabic and an English stock change now queue the Persian address;
- the earlier tests all still pass.

1.12.0 was never delivered; the live site goes from 1.11.0 to 1.12.1.

## 1.12.0 — 2026-12-02

**Product dates in the sitemap follow the content, not every save (fix).** On the live site all 131 product entries of the product sitemap carried the same minute (2026-12-02 14:57:51). WooCommerce moves `post_modified` on every product save, even one that changes nothing, and every currency-rate change re-saves every product (`Pricing\Reprice`). Google uses `<lastmod>` only while the dates are consistently accurate. A date that moves for all products at once on every rate change teaches it to ignore the dates of this site, including the category and brand dates of 1.11.0. The owner's daily-SEO rules (daily-seo-operations 2.0.0) say the same: a price or stock change does not change `lastmod`.

`Seo\ProductModified` now records when a product's content changes, per language:
- the Persian name, description or short description (compared on every post update);
- the subtitle, specs, FAQ and guarantee text, and the English or Arabic name, description and short description;
- the main image, the gallery and the review count: every language;
- a new product, and a translation that becomes published.

Price, sale price, stock, the view counter, and the SEO title and description are not content here. Package text edits that write the database directly (`Import\Drop::import_product_text`) date the product themselves.

Each language's product sitemap carries `<lastmod>` from that language's date. A product with no recorded change has no `<lastmod>`, rather than the time of its last price save. On the upgrade that installs it, the products the last update packages wrote are dated from those packages.

Tested: `tests/Seo/ProductDatesTest.php` on a scratch copy, plus the product sitemap read over HTTP there before and after a reprice.

## 1.11.0 — 2026-12-02

Two signals for search engines, after the owner asked why the site shows for no relevant search despite daily SEO work (2026-12-01). The causes found are mostly off the site: almost no links from other sites, no listing on Torob, a relaunch three weeks old, and marketplaces at the top of every product search. They are in `ops/DAILY_REPORT_2026-12-02.md`. Two on-site gaps did make that harder to measure and slower to fix:

**Search Console and Bing verification (new).** In three weeks of daily work not one Search Console number reached the SEO runs. The property that exists was verified for the old site with an HTML file, so it belongs to whoever set that up. The SEO tab now has a "Search Console and Bing Webmaster Tools" section with two fields:
- the Google Search Console "HTML tag";
- the Bing Webmaster Tools "HTML Meta Tag".

A pasted tag is reduced to its code, and anything that is not a valid code is not saved. The home page of every language then carries the tag, so the owner can verify a property with their own account in a few minutes and submit the sitemap.

**`<lastmod>` for categories and brands (new).** The category sitemap had 51 URLs and no dates, while products and pages had one. Google still showed the old site's title for some categories («هدفون», «لوازم جانبی کامپیوتر») three weeks after the move, and most of the daily texts go to categories and brands.
- `Seo\TermModified` dates a category or brand when its Persian name or description changes. A fingerprint of the two means a save that changes nothing moves no date.
- English and Arabic names and descriptions get their own date.
- Each language's sitemap carries `<lastmod>` from its own date. A term with no recorded change has none, rather than a made-up one.
- On the upgrade that installs it, the terms the last update packages wrote are dated from those packages.

Tested: `tests/Seo/SearchSignalsTest.php` on a scratch copy, plus the sitemap and the home page read over HTTP there.

## 1.10.1 — 2026-11-30

**Stock set by packages, grouped (fix).** On the live site the list will hold about 127 products: about 92 the 2026-11-27 package set (the owner asked for a stock of 2 everywhere), and about 35 the 2026-11-28 package set again, which also replaced what the shop had changed after the first one. In 1.10.0 they were one list in product order. Now each package is a group, the newest first, with its date and count in the heading. The heading's box ticks every product of that package, so the shop can judge a package as a whole. 1.10.0 was never delivered; the live site goes from 1.9.0 to 1.10.1.

## 1.10.0 — 2026-11-30

Packages never overwrite a stock or a price the shop set (owner, 2026-11-30: «وقتی ادمین خودش موجودی یا قیمت ارزی محصولی رو عوض میکنه، بعد از اینکه بروزرسانی تو رو آپلود میکنم انگار دوباره اطلاعاتش برمیگرده»). The admin may change stock by hand, and a purchase must lower it by itself.

What overwrote the shop's values (reproduced on a scratch copy of the site at 1.9.0, where all five of the shop's changes came back):
- the stock package of 2026-11-28 (in the 1.8.0 update) set every product to 2 again, including stock the admin had changed and stock an order had lowered after the 2026-11-27 package;
- a re-delivered product (`products[]` with a SKU that exists, as in the 1.5.0 update) wrote its price, stock, status and visibility again;
- with the currency pricing plugin active, the dashboard copy (`Pricing\Handover`) filled an emptied currency price again from the old Gadgetim price and switched currency pricing back on.

**Stock packages (fix).** Every `stock[]` entry must now say which stock it expects to find: `"expect": N` (a managed quantity) or `"expect": "unmanaged"`. Only a product that still has that stock changes. Any other product keeps its stock, because the shop set it or an order lowered it, and its line says "unchanged: it keeps the stock the shop or an order gave it". The "all products" line counts them. An entry without `expect` changes nothing. The record in `_gtm_drop_prev_stock` now also holds the quantity the package set (`set`). `tools/build-content-drop.php` refuses a stock row without `expect`.

**Re-delivered products (fix).** `products[]` sets the price, stock, status and visibility only when it creates a product. A product that exists gets its texts, specs, categories, brand and translations, and keeps the rest; its line says "texts updated; the price and stock the shop set were kept". New products from `tools/build-product-drop.php` now start with a counted stock of 2 (or the quantity in the client's text), so orders lower it.

**Currency prices (fix).** `Pricing\Handover::copy()` hands a product over to the currency pricing plugin only when the plugin has no currency setting at all for it. A product the plugin already has (handed over before, saved on the product screen, or set by a package) is never copied again. An emptied currency price stays empty, and currency pricing switched off stays off.

**Stock set by packages (new).** Tools → «موجودی‌هایی که بسته‌های گجتیم گذاشته‌اند» lists every product whose stock a stock package set and that nobody has changed since, with the stock it had just before the package. The shop ticks the products whose earlier stock was right and puts it back (saved through WooCommerce, without stock e-mails). A product changed since the package is not listed, because its newer stock is the right one. The «بسته‌های گجتیم» dashboard box says how many products are on the list and links to it.

**Shipped orders (fix).** An order moved straight from Pending to Shipped lowers the stock, as Processing, On hold and Completed do. WooCommerce's own "stock reduced" flag on the order keeps it to once.

Tested:
- On a scratch copy at 1.9.0 (live state of 2026-11-30), the five shop changes were made: stock 5, stock 0, one order, an emptied currency price and a raised one. The packages the live site received (the 2026-11-28 stock package and a re-delivered product), plus the dashboard currency copy, then overwrote all five. Through the 1.10.0 update package, the same packages left all five as the shop set them.
- `tests/Import/ShopValuesTest.php` on the scratch copy: an entry without `expect`, a kept stock, an expected stock changed, a re-delivered product, an emptied currency price, the list and putting a stock back, and an order moved to Shipped.

## 1.9.0 — 2026-11-29

Product texts can be corrected one sentence at a time, and every buying guide is linked from the home page again.

**Product texts through a package (new).** New manifest list `product_texts[]`, for example `{ "id": 582, "field": "subtitle", "lang": "fa", "find": "Air Touch", "replace": "Auracast" }`. Product pages repeated figures that the makers' official pages contradict, and the only way to change a product text was `products[]`, which rewrites every field.
- Fields: `content`, `excerpt`, `subtitle`, `specs`, `faq`, `seo_title` and `seo_desc`, in `fa`, `en` or `ar`. Persian content and excerpt are the post's own fields; everything else is the product's meta (with `_{lang}` for translations).
- The live text must hold `find` exactly `count` times (default 1), or nothing changes and the dashboard says how many times it was found. A text edited on the site in the meantime is left alone.
- In `specs` and `faq`, which are JSON, the text is counted and replaced inside the values, and the result goes through the same sanitizer as the product editor.
- Only that text is written, with no product save, so price and stock stay exactly as they are. The product's date moves, because its page changed. The search index is rebuilt after a subtitle or specs change.
- The text a product had before is kept in its `_gtm_drop_prev_texts` meta, per `field:lang`.
- `tools/build-content-drop.php` checks that Local already holds the corrected text and adds the product's slug as a guard. `tools/build-update-bundle.php` carries `product_texts` lists.

**Every guide linked from the home page (fix).** The guide cards on the home page and under every guide showed the first 12 guides, oldest first. With 14 guides, the two newest («کلاس کارت حافظه» and «راهنمای خرید فلش مموری») had no card anywhere, so the home page, the strongest page of the site, did not link them.
- The cards now show the newest guides first.
- Every older guide past the cards is linked in a compact row under them («راهنماهای دیگر»).
- Blocks built from a given list, like the guides of a product, are unchanged.

Tested on Local inside a database transaction that was rolled back. 20 checks passed:
- subtitle in Persian and English, content and specs;
- price and stock unchanged, the date moved, the previous text kept, the search index rebuilt;
- a second run, a wrong count, a wrong slug, an unknown field or language, and find equal to replace are all refused with nothing changed.

On Local, the home page and a guide page link every guide: 12 cards plus 2 (home) or 1 (guide) in the compact row.

## 1.8.0 — 2026-11-28

A stock package now checks its own work, and a package can give a product its brand.

**Stock read back (fix).** On the live site the 1.7.0 package set 96 products to 2, but the 35 that had been out of stock kept a stock of 0. All 131 had been saved in the same second, and the dashboard showed no error. Read from outside: the Store API and the product pages show them out of stock, and the stock lookup table says out of stock too. The cause is on the live site and cannot be seen from outside; the live site has a plugin that Local does not have.
- After each save the package reads `_stock` and `_stock_status` straight from the database. It compares them with the quantity it set and with the status WooCommerce derives from that quantity, computed from the stored values so that no filter changes it.
- A product that does not match is not counted as changed. Its line says what the database holds instead. A save that throws names the error, its message and the plugin file it came from.
- When any product fails, one more line lists the plugins hooked into saving or showing stock, by folder (`woocommerce_product_before_set_stock`, `woocommerce_product_set_stock_status`, `woocommerce_product_get_stock_quantity` and the other stock hooks). WordPress, WooCommerce and Gadgetim are left out.
- "Already at this quantity" now needs the stored and the shown stock to agree, so a product that a filter shows differently is tried again, not skipped.
- The "all products" line adds how many could not be changed.

**Brands through a package (new).** New manifest list `brands[]`, for example `{ "id": 613, "brand": "jbl" }`. It gives a product that has no brand the brand with that slug, and changes nothing else: the price, the texts and the product's date stay. Three products had no brand, so the product markup Google reads had none and their brand pages did not list them: JBL Xtreme 4, Soundcore R50i and the Porodo HS30 stand.
- A product that already has another brand keeps it unless the entry says `"replace": true`.
- `tools/build-content-drop.php` adds the product's slug to each entry, and the live site refuses the entry if another product has that ID.
- What the product had is kept in its `_gtm_drop_prev_brand` meta.
- `tools/build-update-bundle.php` carries `brands` lists.

Tested on Local inside a database transaction that was rolled back. 24 checks passed:
- brands: set, unchanged on a second run, refused for a wrong slug, an unknown brand or an unknown product, a brand kept without "replace" and swapped with it, and the price and the date unchanged;
- stock: the plain case; a hook that throws for one product (named with its file); a filter that shows 0, so WooCommerce stores "out of stock" (caught and named); code that puts the old stock back after the save (caught);
- a retry saves only the products left behind.

## 1.7.0 — 2026-11-27

Stock through a package (owner, 2026-11-27: «همه محصولات رو موجودیشون رو به 2 تا تغییر بدی»). A drop package can now change the stock of products and nothing else; until now only the products list could, and it rewrites every field of a product.
- New manifest list `stock[]`:
  - `{ "products": "all", "quantity": N }` sets every product that is not in the trash, of any status. Simple products and variations hold stock; a variable parent, a grouped product or an external product has none of its own and is left alone;
  - `{ "sku": "…", "quantity": N }` or `{ "id": N, "quantity": N }` sets one product.
- Each product gets stock management with the quantity, and WooCommerce derives in stock or out of stock from it. Texts, prices, categories, images and the sale price stay as they are.
- A product that already manages that quantity is not saved again, so its date stays.
- What a product had before (managed or not, the quantity, the status) is kept in its `_gtm_drop_prev_stock` meta, with the package name and the time.
- WooCommerce sends no "low in stock" or "out of stock" e-mail during the change. The shop's low-stock threshold is 2, so a stock of 2 counts as low: one e-mail per product would only fill the shop's inbox. WooCommerce 11.3 checks the threshold only when an order changes stock; the guard covers versions that check on every change.
- The dashboard shows one line for "all products": how many were set, how many of them were out of stock, and how many already had that stock. `gadgetim-drop/log.txt` keeps one line per product with its old stock.
- `tools/build-content-drop.php` copies a `stock` list into the package, and a list may hold stock alone.

Tested on Local inside a database transaction that was rolled back, so the Local stock is unchanged. 24 checks passed:
- 131 products: 105 set to 2, 30 of which had been out of stock, and 26 already at 2 that were not saved again;
- names, texts, prices and categories were unchanged, and no e-mail was sent;
- a second run changed nothing;
- one product by SKU and by ID, and five kinds of wrong entry.

## 1.6.0 — 2026-11-27

Tracking codes on orders (owner, 2026-11-27: the customer picks the shipping method at checkout; once the parcel is sent, the shop opens the order, picks the shipping company and enters the tracking code).
- The order screen has a «ارسال مرسوله» (Shipment) box right under "Order actions":
  - the shipping company: Tipax, Dekapost, Post, or another company with its name. It starts on the method the customer chose at checkout;
  - the tracking code. Persian and Arabic digits become Latin, and spaces and other marks are dropped;
  - two choices, both on by default: "set the status to «ارسال شده» when a new code is saved" (Processing orders only) and "tell the customer".
- Saving a new code:
  - stores it on the order (`_gtm_ship_carrier`, `_gtm_ship_carrier_name`, `_gtm_ship_code`, `_gtm_ship_date`);
  - adds a customer note in the order's language with the company, the code and the company's tracking page. WooCommerce e-mails it ("Customer note") and the account lists it under the order updates. With "tell the customer" unticked, a private note records the code instead;
  - moves a Processing order to «ارسال شده», unless the status was changed to something else in the same save.
- A shipment exists only with a code:
  - saving an order without a code stores nothing, although the box shows the customer's company;
  - saving the same values again does nothing;
  - emptying the code removes the shipment and leaves a private note.
- The customer sees a «مرسولهٔ شما» card in the account's order view and on the order tracking page:
  - the company and the date;
  - the code in Latin digits, with a copy button;
  - a button to the company's tracking page.

  The status timeline's last step reads «مرسوله ارسال شد», with the company and the date, until the order is completed.
- Every later customer e-mail of the order carries the shipment. The customer note that announced it does not repeat it.
- The order list has a «رهگیری» column: the code and the company, or a dash.
- Gadgetim → Settings → Checkout → «رهگیری مرسوله» holds each company's tracking page:
  - Tipax (`https://tipaxco.com/tracking`) and Iran Post (`https://tracking.post.ir/`) are set. Both pages ask for the code themselves, so the card says to paste it;
  - Dekapost's site could not be reached from outside Iran on 2026-11-27, so its field starts empty and its customers get the code only.
- Links in order updates are clickable on the order view and the tracking page.
- Dekapost's English and Arabic checkout titles now use the company's own name: "Dekapost" and «ديكا بوست» (were "Dakapost" and «داكابست»).

Tested on Local with throw-away orders: fake e-mail, every e-mail caught before sending, orders deleted afterwards. 38 checks covered:
- the box, the save and the notes;
- the status change and the e-mails;
- the card, the timeline and the list column;
- an English order, clearing and a bad nonce.

Screenshots were checked for the box, the order list, the settings section, and the card on phone and desktop.

## 1.5.0 — 2026-11-25

A product can be sold as a copy, and its page says so (owner, 2026-11-25: every product the client sends is listed, and what its text says about a copy, a warranty or authenticity is exactly what the buyer must see).
- A product flagged as a copy (`_gtm_authenticity = copy`: the «Not original» box in the Gadgetim product metabox, or `"authenticity": "copy"` in a product package):
  - shows «کالای غیراصل (کپی)» where every other product shows «کالای اصل», and in the mini buy box instead of «ضمانت اصالت کالا»;
  - has a «ضمانت این کالا» card with its own guarantee text (or one sentence that it has no authenticity guarantee) in place of the authenticity card, without the seal, the verification steps and the guarantee page link;
  - answers the store FAQ's "Is this product original?" with that text;
  - never falls back to the store-wide guarantee text, which promises authenticity;
  - names no brand in its product markup (the page still names the brand it copies, next to the label), because Google's merchant listings refuse goods that carry another company's mark.
- While the cart holds a copy, the cart drops «همه کالاها اصل، با ضمانت اصالت کالا» and the authenticity item of the trust line, and the checkout's warranty terms add a line naming the copies: their warranty covers sound condition only, not authenticity.
- Category, brand and tag descriptions that count "original products" leave copies out of the number.
- Product packages carry `"authenticity"` and a per-language `"guarantee"` text (`tools/build-product-drop.php`). A product that turns original again loses the guarantee text it had as a copy.
- The site-wide lines (top bar, footer, shop description) stay as they are, at the owner's choice.

## 1.4.1 — 2026-11-22

The result of an update package can no longer be missed.
- The owner applied the 1.4.0 package the same evening. Live shows the theme installed at 18:37:44 UTC and the content imported at 18:37:48 UTC: the whole update ran in about four seconds. Still, no message was seen. The one-time notices were used up by a page load nobody looked at, most likely the browser preloading the dashboard address while it was typed.
- The dashboard home has a «بسته‌های گجتیم» box at the top. It lists the last five results with Jalali date and time, state (done / done with warnings / not applied) and their lines, whether or not their notice was seen, plus what waits in the drop folder.
- Browser preloads (`Sec-Purpose`/`Purpose` prefetch or prerender, `X-Moz`, `X-Purpose: preview`) neither apply packages nor import content, and do not mark notices seen. Neither does the update's own fatal-error check of the dashboard.
- An info notice says when a package is being applied right now ("refresh in a few seconds") or is waiting.

## 1.4.0 — 2026-11-22

One zip for every update (owner, 2026-11-22: put one file on the host, open the dashboard once, and everything is done).
- `tools/build-update-bundle.php X.Y.Z [drops…]` packs the release zips of the plugin and the theme and the day's drop packages into `gadgetim-update-X.Y.Z-<date>.zip`, with `gadgetim-update.json` listing the SHA-256 and version of every file. It refuses a missing tag, a zip whose header or `.sha256` does not match, and a drop package without a version 1 `manifest.json`, and reads the finished zip back.
- `Import\Bundle` applies it from `wp-content/gadgetim-drop/` on a dashboard page load (GET) of an administrator:
  - every file is checked against its SHA-256 and the plugin and theme against their own Version headers;
  - an older version refuses the whole package, the same version is skipped, a package already applied is not applied twice;
  - a newer plugin or theme is installed with WordPress's own upgraders, as "Replace current with uploaded" does, and the old copy waits in `upgrade-temp-backup/`;
  - the server then loads the home page and the dashboard with WordPress's fatal-error check; on a fatal error both old copies are moved back and the package goes to `failed/`;
  - the drop packages are imported on the next page load, which the browser reaches by itself and which runs the new code; the dashboard notice lists the plugin, the theme and each content package.
- Never from WP-Cron, by a shop manager, during a POST or on the update screens, and never over a plugin or theme folder that is a link (Local's junctions to this repository: PHP's `is_link()` misses them, the real path does not).
- A package that the plugin before 1.4.0 moved into `failed/` ("manifest.json is missing") is taken back once, and that version's red notice is hidden.
- The drop notice lists results oldest first, so an update package comes before the content it brought.

Tested on a copy of the Local site with its own database and real (not linked) plugin and theme folders: the owner's flow through the dashboard (theme 1.3.6 to 1.4.0 and today's content: 3 pages and 11 texts), a newer plugin and theme, a plugin that throws on load (put back automatically, site kept answering), an older package, a damaged one, the same package twice, a package in `failed/`, a blocked self-check (update kept, warning shown) and a linked theme folder (refused).

## 1.3.6 — 2026-11-22

The air-pump category answers «پمپ باد شارژی».
- Its title, description and heading read «پمپ باد شارژی» (`Seo\Meta` TERM_NAMES and HEADING_NAMES): «قیمت و خرید پمپ باد شارژی اصل» and H1 «پمپ باد شارژی». Both products are cordless pumps with an internal battery, and for «پمپ باد شارژی» four of Google's first six results on 2026-11-22 were category pages, so the keyword moved from the buying guide to this category; the guide keeps the comparison phrases («بهترین پمپ باد شارژی»).

1.3.0 to 1.3.5 were built the same day and never uploaded; 1.3.6 contains them all.

## 1.3.5 — 2026-11-22

Persian names for five more brands, and sharp product photos in guides on phones.
- `Seo\Meta::BRAND_LOCAL_NAMES` gives Anker «انکر», JBL «جی بی ال», SanDisk «سن دیسک», Philips «فیلیپس» and ENZO «انزو», spelt as in the keyword bank of 2026-11-22 («انکر» alone is in 114 searched phrases). Their brand pages read «محصولات اصل انکر ANKER: قیمت و خرید» and «محصولات انکر ANKER» instead of the Latin name alone.
- Photos placed in page bodies by URL (the guides' product photos) get their attachment's `wp-image-{id}` class from the file path (`gadgetim_pages_content_image_ids()`), so WordPress adds srcset and sizes. Before, the guides showed the 400 px file at 360 px with no larger source for high-density screens, because the drop importer's wp_kses_post drops srcset.

1.3.0 to 1.3.4 were built the same day and never uploaded; 1.3.5 contains them all.

## 1.3.4 — 2026-11-22

Guides print model numbers as typed and give product photos a caption.
- Page bodies (the guides and other pages) convert digits the way product pages do (`Digits::for_lang()`): a token with Latin letters and a bare number next to a Latin word keep their digits. Before, every digit run became Persian, so the guides' headings, tables and captions read «PDGA۰۵BK» and «Liberty ۴ Pro», which neither reads right nor matches a search for the model. Plain numbers, phone numbers and dates stay Persian.
- Product photos in guides carry the product name as a caption (`.pg__body figcaption`: small, muted, centred under the photo).

1.3.0 to 1.3.3 were built the same day and never uploaded; 1.3.4 contains them all.

## 1.3.3 — 2026-11-22

Brand and category pages list the buying guides that cover their products. A rank check on 2026-11-22 found that the rival pages for «گرین لاین ساخت کجاست» carry a related-articles block and ours had none, and the three guides published that day had links only from the home page, the other guides and the product pages.
- Page 1 of a brand or product-category archive shows «راهنماهای خرید مرتبط» above its description: up to six guides that link at least one of its products, the guide most about the brand or category first (`gadgetim_guides_for_term()`, `templates/archive/guides.php`). Guides are Persian only, so /en/ and /ar/ show nothing; a term no guide covers shows nothing.

1.3.0 to 1.3.2 were built the same day and never uploaded; 1.3.3 contains them all.

## 1.3.2 — 2026-11-22

Brand pages carry the Persian names buyers search. A rank check on 2026-11-22 found the brand pages' heading was the Latin name alone, LePresso's title had no Persian name («محصولات اصل LEPRESSO») and Powerology's used the old site's spelling «پاورلوژی», while buyers search «لپرسو» and «پاورولوژی».
- `Seo\Meta::BRAND_LOCAL_NAMES` gives LePresso «لپرسو» and Powerology «پاورولوژی»; they win over the import aliases in titles and descriptions.
- On Persian brand pages the heading reads «محصولات <Persian name> <brand>» (`Seo\Meta::brand_heading_lead()`), e.g. «محصولات گرین لاین Green Lion»; English and Arabic headings stay the brand name.

1.3.0 and 1.3.1 were built the same day and never uploaded; 1.3.2 contains both.

## 1.3.1 — 2026-11-22

The old theme's filter URLs can now leave Google's index. Its brand filter wrote every combination as a URL (`/shop/?orderby=price-desc&dina_brand=218,298,350…`); a `site:` search on 2026-11-22 showed about 133,000 results for the domain, with these URLs and the old titles among the first. robots.txt kept them out of the crawl because they start with `?orderby=`, so Google could never see that they are gone.
- A request with a parameter of the old theme (`dina_…`) gets a 301 to the same path without a query string (`Catalog\Redirects::drop_legacy_params()`).
- robots.txt allows `/*?dina_brand=` and `/*&dina_brand=`. Each rule is longer than any parameter rule such a URL also matches, so crawlers apply it and see the 301; the new site's own sort and filter URLs stay blocked.

1.3.0 was built the same day and never uploaded; 1.3.1 contains it.

## 1.3.0 — 2026-11-22

Product pages link to the buying guides that feature them. Under the product body, before «we also recommend», a product page now shows the guide cards of every buying guide whose text links to that product («راهنماهایی که این کالا را معرفی کرده‌اند»). The guides get links from the product pages they send buyers to, and a buyer who lands on a product from search finds the guide that compares it. Nothing prints when no guide links to the product, or on /en/ and /ar/ until a guide is translated (`gadgetim_guides_for_product()`, `gadgetim_pdp_guides()`; the guide cards part takes a ready list through `items`).

## 1.2.2 — 2026-11-20

The buying-guide cards show every guide again. They stopped at six, so with the Father's Day and Yalda guides of the same evening (eight guides) the home page left two out, and the last guide in the order was linked from no card at all. The cards now list up to twelve guides (`templates/pages/guides.php`).

1.2.0 and 1.2.1 were built the same evening and never uploaded; 1.2.2 contains both.

## 1.2.1 — 2026-11-20

Fixes from the deep checks of the SEO run of 2026-11-20:
- Product markup keeps a ListPrice only where the page strikes the old price through (from the strike threshold up). A product a few percent off showed one price on the page and an old price in the markup, which Google expects to match (SCH.3-03; `Seo\JsonLd::list_price_as_shown()`, test `tests/Pricing/ListPriceSchemaTest.php`).
- The green WhatsApp and success buttons use a darker green, so white text reaches 4.5:1 (it was 2.5 to 3.7; DES.3-02).
- Buying guides name their author under the title, «نوشتهٔ تیم گجتیم», as their Article markup already did (CNT.2-09).
- The old site's `/order-tracking/` goes to the public order-tracking form instead of the account's order list, which asked guests to log in (TEC.6-03).

1.2.0 was built the same evening and never uploaded; 1.2.1 contains it.

## 1.2.0 — 2026-11-20

The guide pages are marked up as articles (#64). Three of the five page-one results for «راهنمای خرید اسپیکر بلوتوثی» and «شارژر فست چیست» are, and a buying guide is one: the page node of a page with the «Buying guide» template is now an Article with headline, publication and update dates, the shop as author and publisher, and the featured image.

1.1.0 was built the same evening and never uploaded; 1.2.0 contains it.

## 1.1.0 — 2026-11-20

New features for the buying-guide pages of the SEO run of 2026-11-20, and the Search Console proof the move had lost (#63):
- The old site's Google Search Console verification file `/google12fac158692d4dbf.html` answers again. The move on 2026-11-07 copied only WordPress, so it had answered 404 since then; the plugin now serves it itself (`Seo\Verification`).
- Pages get FAQPage data for their own «پرسش‌های متداول» section, like products and category texts (the FAQ page keeps its single FAQPage node).
- A «Buying guide» page template: the usual page body with a guide hero, then cards for the other guides.
- A buying-guides section on the home page, between the featured products and the brands, listing every published guide (Persian home only).

## 1.0.0 — 2026-11-18

First numbered release. The code is the build the owner uploaded on 2026-11-18 (main c1df399). The live site showed that build as plugin 0.1.0 and theme 1.0.0-dev. Only the two version headers and the release tooling changed.

That build brought these pull requests since the previous upload:
- #56: FAQPage data for the FAQ sections of products and category or brand texts, and three category names taken from what buyers search.
- #57: character references such as `&#8211;` keep their digits in page bodies.
- #58: old brand URLs (`/brand/…`, `/en/brand/…`, `/ar/العلامة التجارية/…`) answer with a 301 to the brand archive under the current base.
- #59: big images drawn small on phones keep their smaller srcset candidates.
- #60: a WhatsApp button above the bottom nav on phones.
- #61: a page replaced by a drop package keeps its previous texts (a revision, and `_gtm_drop_prev_translations`), and old brand page numbers land on page one.

Also new: `tools/bump-version.sh` sets the number in both packages.

Deliveries from 2026-11-07 to 11-18 were untagged builds and have no number.
