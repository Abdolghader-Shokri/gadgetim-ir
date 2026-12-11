# Content ledger — gadgetim.ir

The reference for every daily SEO run (daily-seo-operations skill, started 2026-11-26). It records each keyword
worked, its search intent, the URL that answers it and its status, so no two pages compete for the same query.
Before creating a page, search this file and the site's page list; if a page already answers the intent, improve it.

- Site: https://gadgetim.ir (WordPress + WooCommerce, theme `gadgetim`, plugin `gadgetim-core`). Local copy:
  http://gadgetim.local. Languages: fa (main), en (`/en/`), ar (`/ar/`). Guides are Persian only.
- Delivery: the owner uploads one `gadgetim-update-X.Y.Z-<date>.zip` into `wp-content/gadgetim-drop/`; content
  travels as drop packages inside it (`tools/build-content-drop.php`, `tools/build-product-drop.php`).
- Status values: `new` (prepared on Local, not uploaded), `improve` (an existing URL improved, not uploaded),
  `published` (live), `planned`, `rejected` (with the reason).
- Search volume: no keyword tool is available. Search Console exists since 2026-12-05 (URL-prefix property
  `https://gadgetim.ir/` in the owner's Google account; first numbers in `ops/BASELINE.md`, baseline 3; query lists
  in `ops/gsc/`). Demand signals are Search Console impressions, Google's live autocomplete and the live results
  page; autocomplete is never a volume figure.
- Older keyword history (5,815 autocomplete phrases with intent bands and target pages, rank checks since
  2026-11-16) lives in the SEO engineer state: `~/.seo-engineer/sites/gadgetim.ir/data/keywords/bank.json` and
  `data/ranks/history.json`.

## Pages that answer a query (newest first)

| Keyword (main) | Intent | URL | Type | Date | Status | Notes |
|---|---|---|---|---|---|---|
| پایه نگهدارنده گوشی (+ پایه نگهدارنده تبلت، پایه نگهدارنده گوشی رومیزی، استند موبایل) | transactional, buying advice in the snippets | /product-category/پایه-نگهدارنده-گوشی/ | category text | 2026-11-30 | published (live since the 1.10.1 upload, checked 2026-12-02: text and FAQ) | the text was empty; Porodo PD-HSM20-BK floor stand and HS30 MagLock (in 116) from official pages; no case/ring compatibility (not stated by Porodo); no 360 (Porodo: full axis rotation) |
| مچ بند هوشمند پرودو (+ مچ بند هوشمند، بهترین مچ بند هوشمند ورزشی) | transactional, model-led | /product-category/مچ-بند-هوشمند/ | category text | 2026-11-30 | published (live since the 1.10.1 upload, checked 2026-12-02: text and FAQ) | improved: 11-row TrackFit X vs Pro table, 4 new FAQ; TrackFit X has no screen and a Pogo-pin charger; «ساعت هوشمند» (58) shows the same two bands and is not targeted |
| واترجت دندان (+ مسواک برقی، واترجت دندان چیست، قیمت مناسب، گرین لاین) | mixed: shop categories + «چیست / روش استفاده» clinic articles | /product-category/زیبایی-و-سلامت/لوازم-برقی-شخصی/مسواک-برقی/ | category text | 2026-11-29 | published (live since the 1.9.0 upload, checked 2026-11-30: text and 4 FAQ) | the text was empty; ADA/NHS/Cochrane only: a water flosser does not replace brushing, evidence low to very low, ADA names braces and bridges (not implants), no ADA Seal found for either model; #703's 38 min unverified, left out |
| اینورتر ماشین (+ مبدل برق خودرو، اینورتر ماشین چیست، فندکی، به ۲۲۰) | mostly transactional | /product-category/لوازم-جانبی-خودرو/اینورتر-و-مبدل-برق/ | category text | 2026-11-29 | published (live since the 1.9.0 upload, checked 2026-11-30: text and 4 FAQ) | the text was empty; socket limits only from official manuals (Mazda CX-5 and Nissan Qashqai 120 W, Kia 10/15 A, some Hyundai/Genesis under 180 W), so 200 W is never usable on the socket; GC-200 waveform not declared |
| انکر / هندزفری انکر (+ r50i، r50i nc، r60i nc، لیبرتی ۴ پرو، ساندکور) | transactional + comparison | /برند/anker/ | brand text | 2026-11-28 | published | the text was empty; 4 Soundcore models with official figures. «R50i NC» is officially "P30i/R50i NC" (A3959) and «R50i» is "P20i/R50i/P25i" (A3949). Anker's 18-month warranty covers authorised resellers only; anker.com/verify code check |
| اسپیکر جی بی ال اصل / جی بی ال (+ jbl clip 5، go 5، هدفون جی بی ال) | transactional (brand) | /برند/jbl/ | brand text | 2026-11-28 | published | the text was empty; GO 5, Clip 5, Xtreme 4 and Tune 730BT. JBL is HARMAN (a Samsung subsidiary since 2017); the warranty covers authorised dealers only; country of origin only as JBL India lists it (CN, VN) |
| میکروفون یقه ای (+ بی سیم، برای گوشی، دوتایی) | transactional | /product-category/گجت-های-صوتی-وتصویری/تجهیزات-استودیو/میکروفون/ | category text | 2026-11-28 | published | the text was empty; Porodo 2-user, Porodo MOVO, Green Lion GM-95X |
| شارژر فندکی چند وات خوبه (+ شارژر فندکی فست شارژ) | informational inside a transactional page | /product-category/شارژر-فندکی/ | category text | 2026-11-28 | published | the SERP for «چند وات خوبه» is articles only. The category gets a «چند وات» section from official Samsung and Apple figures and keeps «خرید شارژر فندکی» |
| کلاس کارت حافظه (+ تفاوت کارت حافظه اکستریم با اولترا) | informational / comparison | /کلاس-کارت-حافظه/ | guide (Local #6529, menu_order 11) | 2026-11-27 | published | SD Association classes (C, U, V, A1/A2, SDHC/SDXC), SanDisk Ultra vs Extreme table with official figures, the shop's 6 microSD cards; the shop sells no Endurance card; SanDisk warranty may refuse cards not imported through its channels |
| راهنمای خرید فلش مموری (+ تفاوت usb 2 و 3، فایل بالای ۴ گیگ، فلش ضبط ماشین، اتصال فلش به گوشی) | commercial investigation | /راهنمای-خرید-فلش-مموری/ | guide (Local #6533, menu_order 12) | 2026-11-27 | published | the flash category /product-category/لوازم-جانبی-کامپیوتر/فلش-مموری/ stays the «خرید فلش مموری» page and links here; OTG only as far as a flash buyer needs it |
| رابط OTG (+ تایپ سی، برای آیفون، سامسونگ) | transactional | /product-category/رابط-otg/ | category text | 2026-11-27 | published | the text was empty; the Koranco Lightning adapter's box speed is quoted only as the maker's claim |
| سن دیسک (+ ۶۴ گیگ، ۱۲۸ گیگ، اکستریم پرو) | transactional (brand) | /برند/sandisk/ | brand text | 2026-11-27 | published | the text was empty; the shop sells Extreme, not Extreme PRO |
| کورانکو / Koranco | transactional (brand) | /برند/koranco/ | brand text | 2026-11-27 | published | the text was empty; Google shows no Persian searches for the brand name, the text is for shoppers and links 11 unlinked Koranco products; spelling «کورانکو» as in the product titles |
| تشخیص شارژر اصل سامسونگ | informational | /تشخیص-شارژر-اصل-سامسونگ/ | guide (live #6463; Local #6518) | 2026-11-26 | published | spoke of /تشخیص-لوازم-جانبی-اصل/; Samsung 25 W and 45 W only (EP-T2510, EP-T4511), cable, serial, «ساخت ویتنام» |
| تبدیل سه به دو / تبدیل ۳ به ۲ | transactional | /product-category/تبدیل-3-به-2/ | category text | 2026-11-26 | published | the text was empty; a guide would miss the intent |
| شارژر ۴۵ وات سامسونگ | transactional | /product/شارژر-45-وات-سامسونگ-ep-t4511-با-کابل/ | product (mahsool 22) | 2026-11-26 | published | internal links only; the out-of-stock duplicate #675 gets no contextual links |
| کتری برقی دماسنج دار | transactional | /product/کتری-برقی-کلاسیک-گرین-لاین-green-lion-gl-ek3/ | product | 2026-11-26 | published | internal links only (category «گجت‌های خانگی», Yalda guide); the thermometer only shows the temperature |
| جت فن شارژی چیست | informational | /جت-فن-شارژی-چیست/ | guide (live #6425) | 2026-11-22 | published | |
| پمپ باد شارژی یا فندکی؛ راهنمای خرید پمپ باد | informational / comparison | /راهنمای-خرید-پمپ-باد/ | guide (live #6423) | 2026-11-22 | published | «پمپ باد شارژی» itself is the category /product-category/پمپ-باد/ |
| کادو تولد | commercial (gift ideas) | /کادو-تولد/ | guide (live #6421) | 2026-11-22 | published | |
| هدیه شب یلدا | commercial (gift ideas) | /هدیه-شب-یلدا/ | guide (live #6417) | 2026-11-20 | published | |
| هدیه روز پدر | commercial (gift ideas) | /هدیه-روز-پدر/ | guide (live #6415) | 2026-11-20 | published (improved 2026-11-27) | 2026-11-27: + Porodo PD-HSM20 stand, Green Lion GM-95X and Porodo Movo lavalier mics, Porodo camping chair/table, Green Lion Campflame stove, Jet Lighter X (3 photos, 6 table rows). Source of truth from now on: the Local database. The seat-belt silencers are never suggested (they silence the seat-belt reminder) |
| تشخیص لوازم جانبی اصل | informational | /تشخیص-لوازم-جانبی-اصل/ | guide (live #6413) | 2026-11-20 | published | general hub: power bank, charger, cable, earbuds, flash |
| شارژر فست چیست | informational | /شارژر-فست-چیست/ | guide (live #6411) | 2026-11-20 | published | fast-charging standards; not authenticity |
| راهنمای خرید پاوربانک | commercial investigation | /راهنمای-خرید-پاوربانک/ | guide (live #6409) | 2026-11-20 | published | |
| راهنمای خرید اسپیکر بلوتوثی | commercial investigation | /راهنمای-خرید-اسپیکر-بلوتوثی/ | guide (live #6407) | 2026-11-20 | published | |
| راهنمای خرید هندزفری بلوتوثی | commercial investigation | /راهنمای-خرید-هندزفری-بلوتوثی/ | guide (live #6405) | 2026-11-20 | published | |
| هدیه روز مادر | commercial (gift ideas) | /هدیه-روز-مادر/ | guide (live #6403) | 2026-11-20 | published | |

Brand and category introductions written by the SEO engineer (2026-11-22, live since the 1.4.0 upload): brands
green-lion, porodo, lepresso, powerology; categories پمپ باد، گجت‌های موبایل، لوازم جانبی کامپیوتر، گجت‌های صوتی و
تصویری، کالای دیجیتال و برقی.

Products are listed through the product-listing skill (mahsolat/ → products package); each product page answers its
own model query. Batches: 2026-11-11 to 2026-11-25 (mahsool 2–23).

## Daily runs

Each run lists the keywords chosen (at most five), the decision and the evidence. Newest first.

### 2026-12-11 (fifteenth run, skill 2.0.0: the owner delegated their own tasks; release 1.16.0)

- The owner wrote: «هر کاری که لازمه که من انجام بدم و یا تصمیم بگیرم رو خودت … انجامش بده». Without a dashboard
  or host login (we never type passwords), the update package now carries the owner's dashboard tasks
  (gadgetim-core 1.16.0, `Import\OwnerTasks`). Decisions taken for the owner: `ops/DECISIONS.md`, 2026-12-11 table.
- Keywords and pages worked:

  | Line (map phrases) | Live URL | Action | Result |
  |---|---|---|---|
  | Smart glasses (193) | https://gadgetim.ir/product/عینک-هوشمند-گرین-لاین-green-lion-barcelona-2/ | URL Inspection after yesterday's request | Indexed: crawled 2026-12-10 11:32:48 Tehran, seconds after the request. Package adds the audio-video category (D23). |
  | Headphones (224) | https://gadgetim.ir/product-category/هدفون/ | Request indexing, ~10:12 UTC | Accepted. |
  | Electric toothbrush / water flosser category | https://gadgetim.ir/product-category/زیبایی-و-سلامت/لوازم-برقی-شخصی/مسواک-برقی/ (#112) | Rename in the package | «واترجت دندان و مسواک برقی» (EXP-8). |
  | Car inverter category | https://gadgetim.ir/product-category/لوازم-جانبی-خودرو/اینورتر-و-مبدل-برق/ (#98) | Rename in the package | «اینورتر ماشین و مبدل برق» (EXP-8). |
  | Lavalier microphone category | https://gadgetim.ir/product-category/گجت-های-صوتی-وتصویری/تجهیزات-استودیو/میکروفون/ (#111) | Rename in the package | «میکروفون یقه‌ای» (EXP-8). |
  | Phone holder category | https://gadgetim.ir/product-category/پایه-نگهدارنده-گوشی/ | HS30 #840 added by the package | Category had 1 product (D12). |

- Release 1.16.0 (PR #110, tag v1.16.0 on 3804b26; package `gadgetim-update-1.16.0-2026-12-11.zip`, sha256
  effb7d80…, includes 1.15.0):
  - owner entries: GSC verification tag, Instagram username, Telegram promise removed, two product categories,
    three category names, and the terms return paragraph in fa/en/ar;
  - LiteSpeed Cache 7.9.4 installed and configured as in the 2026-12-06 guide (D20);
  - `MerchantReturnPolicy` from the 7-day promise (EXP-7).
  - Tested on two scratch copies at live 1.14.1: 30 tests / 183 assertions, plus HTTP checks before and after.
    Upload is D25.
- Search Console: 28 days to 2026-12-09 = 75 clicks, 889 impressions, CTR 8.4%, position 18.6. Daily 301 crawls
  on Dec 9 = 9. Security and Manual actions clean.
- Weekly rank checks were done on 12-09 and 12-10; not repeated. No new page or internal link.
- Reports: `ops/DAILY_REPORT_2026-12-11.md`.

### 2026-12-10 (fourteenth run, skill 2.0.0: bottleneck = indexing, plus release 1.15.0 and an exact owner guide)

- The owner asked for every task of theirs "with name, address and how to do it", and for nothing to be left out.
- No keyword was chosen for a new or improved page: still no query with 100 impressions in 28 days, and Search
  Console's performance data did not move past 2026-12-07.
- Keywords worked:

  | Line (map phrases) | Live URL | Action | Result |
  |---|---|---|---|
  | Smart glasses (193) | https://gadgetim.ir/product/عینک-هوشمند-گرین-لاین-green-lion-barcelona-2/ | URL Inspection, then Request indexing at 08:02 UTC | Still "URL is unknown to Google" before the request; "Indexing requested" accepted. The product is out of stock on the live site. |
  | Headphones (224) | https://gadgetim.ir/product-category/هدفون/ | URL Inspection only | Last crawl still 2026-10-24 (old site). Request on 12-11. |
  | 8 exact-model phrases (fixed list rows 9-16) | the product pages in `ops/BASELINE.md` | Weekly rank check, 19 result pages, no 429 | Not in the first 16-46 results, as at baseline. Digikala and Torob are on page one for all 8. |

- Release 1.15.0 (PR #108, tag `v1.15.0` on bb9b058, package `gadgetim-update-1.15.0-2026-12-10.zip`, sha256
  603b781a…): WooCommerce's placeholder sale end date (2027-12-31) leaves the product markup, a scheduled sale gets
  its real start (`validFrom`; Search Console: "Missing field validFrom" on all 60 merchant listings, EXP-6); the
  order-tracking page is never page-cached; a package purges the page cache. Tested on a scratch copy at live 1.14.1.
  Upload is D24.
- Owner guide with direct addresses and steps for every open decision:
  `release/deploy/کارهای-شما-با-نشانی-و-روش-۱۴۰۵-۰۹-۱۹.md`.
- Search Console: Pages report updated to 2026-12-07 (Page with redirect 5,504 → 6,375); daily 301 crawls Dec 1-8:
  15, 12, 13, 13, 8, 12, 19, 23 (`ops/gsc/crawl-301-daily-2026-12-10.csv`); Merchant listings 60 valid.
- No page was created or updated and no internal link was added. Reports: `ops/DAILY_REPORT_2026-12-10.md`.

### 2026-12-09 (thirteenth run, skill 2.0.0: bottleneck = indexing, Google still misses parts of the new site)

- No keyword was chosen for a new or improved page, on purpose: no query reached 100 impressions in 28 days, and
  the bottleneck is indexing, not content.
- 1.14.1 is live since 2026-12-09 09:50:31 UTC (style.css Last-Modified; D22 closed as C11). Paged samples get a
  301 to the listing base. A full sweep of the 954 old addresses gave 301 to 13 live pages, all 200 (one connection
  reset, re-read at 12:40 UTC: 301). Details: `ops/EXPERIMENTS.md` EXP-5.
- New measuring tool: `tools/keyword-progress.cjs` pairs Search Console queries with the whole keyword map
  (33 product lines, 4,625 phrases) and adds the target pages' impressions; canary
  `tools/keyword-progress-canary.cjs`. First run, 28 days 11-10..12-07: 73 visible queries (171 of 808 impressions);
  exact 9, part-of 9, contains 1, head 30, none 24; 17 lines with queries, 29 with target-page impressions, 4 with
  none at all (smart glasses, popcorn maker, multi-tool axe, multi shovel). Table: `ops/KEYWORD_MAP.md`.
- Keywords worked:

  | Line (map phrases) | Live URL | Action | Result |
  |---|---|---|---|
  | Smart glasses (193) | https://gadgetim.ir/product/عینک-هوشمند-گرین-لاین-green-lion-barcelona-2/ | URL Inspection | "URL is unknown to Google", no referring sitemap or page. Live: 200, self canonical, in the product sitemap. Request indexing queued for 12-10; optional category decision D23. |
  | Headphones (224) | https://gadgetim.ir/product-category/هدفون/ | URL Inspection; request indexing three times | Last crawl 2026-10-24 (the old site). Two "Oops! Something went wrong", live test fine, then "Quota Exceeded". Queued for 12-11. |
  | 11 big categories (EXP-1, weekly) | the category URLs in EXP-1 | `site:` check | 10 of 11 show the new title (12-04: 6); only headphones is stale. Shaver and car charger were re-crawled two to three minutes after their requests. |

- Weekly fixed rank list, rows 1–8 of 16: «گجتیم» #1 (gajetim.ir now #2, was #4); PD-HSM20 about #19 (baseline
  about #11); rows 3–8 not in the first 35–46. Google answered 429 on row 8, so rows 9–16 were not measured.
- Speed: midday server build time 0.8–1.0 s (median), against 0.5 s at 07:51 Tehran on 12-06; CrUX phone LCP p75
  2,702 ms. Still no page cache (D20).
- No page was created or updated, no internal link was added, and there is no package today.
- Reports: `ops/DAILY_REPORT_2026-12-09.md` and `ops/WEEKLY_REPORT_2026-12-09.md`.

### 2026-12-08 (twelfth run, skill 2.0.0: bottleneck = still the site move; old-URL sitemap submitted, 1.14.1)

- No keyword was chosen for a new or improved page, on purpose: the bottleneck is still the move from the old site.
  - 1.14.0 is live since 2026-12-07 13:22 UTC (style.css Last-Modified). Checked 2026-12-08: old filter URLs get the
    early 301 for GET and HEAD (`X-Redirect-By: Gadgetim`); `/old-urls-sitemap.xml` answers 200 with 954 URLs.
  - Search Console data still ends before the upload (Performance and Crawl stats to 12-06, Pages to 12-04): old
    `dina_` URLs took 280 of 1,224 page impressions (22.9%) in the 28 days 11-09..12-06; 306 such 301s were crawled
    in 90 days, at 831 ms on average. Details: `ops/EXPERIMENTS.md` EXP-5.
- With the owner's yes, `old-urls-sitemap.xml` was submitted in Search Console (about 19:50 UTC). Google read it at
  once: Success, 954 discovered pages (C10).
- Found and fixed: 139 of the 954 old addresses are paged (138 `/shop/page/2/`..`/page/7/`, one computer-accessories
  `/page/2/`). 1.14.0 sent them to page N of the unfiltered list; on live `/shop/page/7/` and the category's
  `/page/2/` answer 404, so 4 listed addresses ended 301 → 404. Release 1.14.1 (PR #105) folds a trailing `/page/N/`
  into the listing base, which is what the 2026-12-07 table below already assumed (D22).
- Keyword worked: the car charger category, next in the request-indexing queue.

  | Keyword-map phrases targeting it | Main phrases | Live URL | Action | Result |
  |---|---|---|---|---|
  | 235 (188 commercial, 47 buyer research; the words are on the page for 122) | شارژر فندکی، خرید شارژر فندکی، قیمت شارژر فندکی، بهترین شارژر فندکی، شارژر فندکی ماشین، شارژر فندکی فست شارژ، شارژر فندکی تایپ سی، شارژر فندکی انکر، شارژر فندکی سامسونگ، شارژر فندکی شیائومی | https://gadgetim.ir/product-category/شارژر-فندکی/ | URL Inspection: on Google, but last crawled 2026-09-04 (the old site), no user-declared canonical, referring page an old `?dina_brand` URL. Request indexing about 18:50 UTC. | «Indexing requested» (priority crawl queue) |

- Search Console queries, 28 days to 12-06: 67, none with 100 impressions or more, so none was chosen from data. Top
  non-brand: «جت فن دستی چیست» 9 impressions, «گرین لاین» 9, «روز مرد چی بخرم» 8, «شارژر گجت» 7, «اسپیکر گیمینگ» 6.
- Request indexing queue, one URL a day after 11:30 Tehran: headphones (224 phrases) 12-09, speaker (232) 12-10.
- No page was created or updated, and no internal link was added. Package:
  `release/deploy/gadgetim-update-1.14.1-2026-12-08.zip` (plugin and theme 1.14.1, no content drops).
- Report: `ops/DAILY_REPORT_2026-12-08.md`.

### 2026-12-07 (eleventh run, skill 2.0.0: bottleneck = the site move stuck on old filter URLs)

- No keyword was chosen for a new or improved page, on purpose. Phase 1 stopped at indexing and crawl health:
  - The old theme's filter URLs (`?dina_brand=…`, 301 since 2026-11-22) took 288 of 1,173 page impressions (25%) in the
    28 days to 2026-12-05. Real Persian category pages took 73.
  - Google's 1,000-URL indexed sample holds 660 of them, all last crawled 2026-11-05..12, before their 301 went live.
  - Crawl stats show only 294 such 301s in 90 days, at 824 ms on average.
  - Details: `ops/EXPERIMENTS.md` EXP-5, `ops/gsc/pages-by-class-2026-10-22_2026-12-05.csv`,
    `ops/gsc/indexed-sample-last-crawled-2026-12-07.csv`.
- The day's change is code, release 1.14.0 (`Catalog\LegacyUrls`, PR #103):
  - the 301 is sent at plugin load (scratch copy at the live version: median 0.598 s → 0.199 s; HEAD now gets the 301
    too);
  - `/old-urls-sitemap.xml` lists the 954 old addresses with lastmod 2026-11-22, for Search Console only (D21).
- Keyword map against the old addresses. Destination = the path without its query string, `/page/N/` folded into its
  base. Impressions are the 3-month Search Console export (2026-10-22..12-05):

  | Destination page | Old URLs in the sitemap | Impressions on old URLs | Impressions on the clean page | Keyword-map phrases targeting it |
  |---|---|---|---|---|
  | /shop/ | 443 | 274 | 66 | 0 |
  | /product-category/شارژر/ | 334 | 234 | 6 | 149 |
  | /product-category/لوازم-جانبی-موبایل/گجت-های-موبایل/ | 141 | 62 | 9 | 0 |
  | /product-category/لوازم-جانبی-کامپیوتر/ | 13 | 15 | 3 | 0 |
  | /product-category/لوازم-جانبی-کامپیوتر/فلش-مموری/ | 7 | 7 | 7 | 214 |
  | /product-category/گجت-های-صوتی-وتصویری/ | 4 | 4 | 0 | 0 |
  | /product-category/ایرپاد/ | 3 | 5 | 1 | 421 |
  | speaker category | 2 | 3 | 6 | 232 |
  | /product-category/پاور-بانک/ | 2 | 2 | 1 | 240 |
  | /product-category/کابل-شارژ/ | 2 | 2 | 0 | 158 |
  | /product-category/مچ-بند-هوشمند/ | 1 | 4 | 1 | 125 |
  | /product-category/جامپ-استارتر-و-جت-فن/ | 1 | 1 | 0 | 189 |
  | /product-category/گوشی-موبایل/ | 1 | 1 | 1 | 0 |
  | **Total** | **954** | **614** | **101** | **1,728** |

  - 1,728 of the 4,625 keyword-map phrases (37%) target a page whose old filter addresses are in the new sitemap.
  - The charger category is the clearest case: 234 impressions on its old addresses, 6 on the page itself.
- Search Console queries over 3 months: 71, none with 100 impressions or more, so none was chosen from data. The biggest
  non-brand query is «شارژر گجت»: 61 impressions at position 27.9, 0 clicks. Which page it showed was not checked.
- Request indexing: the hair clipper category was accepted at 08:01 UTC (11:31 Tehran). The car charger category got
  «Quota Exceeded» right after. The quota resets at 08:00 UTC, and this account got one request a day.
- No page was created or updated, and no internal link was added. Package:
  `release/deploy/gadgetim-update-1.14.0-2026-12-07.zip` (plugin and theme 1.14.0, no content drops).
- Report: `ops/DAILY_REPORT_2026-12-07.md`.

### 2026-12-06 (tenth run, skill 2.0.0: bottleneck = server response time)

- No keyword was chosen and no page was written or changed, on purpose. Phase 1 stopped at crawl health and speed:
  - Real users on phones (CrUX, whole origin, p75, window to 2026-11-28): LCP 2,720 ms (good is 2,500), TTFB 1,502 ms.
  - Googlebot: median daily average response 564 ms after the move, 530 ms in the last week (Search Console crawl stats).
  - Our own read-only timing of 15 key URLs: median 503 ms of server time per page, no page cache (`x-litespeed-cache` absent).
  - Details: `ops/BASELINE.md` baseline 4, `ops/speed/`, `ops/gsc/crawl-stats-daily-2026-10-22_2026-12-03.csv`.
- The day's lever is an owner action: LiteSpeed Cache with a safe setup (D20, EXP-4, guide
  `release/deploy/راهنمای-کش-صفحه-LiteSpeed-۱۴۰۵-۰۹-۱۵.md`). The local copy was down (MySQL :10091 not listening),
  so no code change was possible today either.
- Keyword map against the target pages: the 14 most-targeted pages hold 3,367 of 4,625 phrases (73%). Their server
  times are in baseline 4. Two seasonal pages carry 269 more: /هدیه-شب-یلدا/ (123, Yalda 2026-12-21) and
  /هدیه-روز-پدر/ (146, Father's Day 2026-12-23). Both were crawled by Google on 2026-12-06 at 03:54 Tehran time and
  are indexed, so they need no indexing request.
- Search Console, all data since 2026-10-22 (the property has nothing earlier): 91 clicks, 1,017 impressions,
  68 queries (`ops/gsc/queries-2026-10-22_2026-12-04.csv`). Seasonal queries appear with few impressions:
  «روز مرد چی بخرم» 8 at 85.4, «کادو شب یلدا برای داماد» 3 at 89.7. Below the 100-impression threshold, so they are
  noted, not chosen.
- Request indexing for the hair clipper category hit «Quota Exceeded» again, on the first request of the day.
- Merchant listings: 35 valid, 0 invalid; both currency fixes passed validation (message dated 2026-12-05).
- No page created or updated, no internal link added, no package.
- Report: `ops/DAILY_REPORT_2026-12-06.md`.

### 2026-12-05 (ninth run continued: Search Console set up, data gate open)

- The owner approved setting up Search Console in their own Google account («بله، راه بینداز») and verified it
  themselves with the HTML file `google5188fd96fd777046.html` (live, 200). URL-prefix property
  `https://gadgetim.ir/`. Decision C9 (was D1). Three sitemaps submitted: `/wp-sitemap.xml` (223 discovered pages),
  `/en/wp-sitemap.xml` (158) and `/ar/wp-sitemap.xml` (209).
- First 28 days (2026-11-05 to 2026-12-02): 66 clicks, 629 impressions, CTR 10.5%, average position 14. The 53
  listed queries hold 24 clicks and 113 impressions; only the brand name has real numbers («گجتیم» 21 clicks of 27
  impressions, position 1.0). No query reaches the skill's 100-impression threshold, so no keyword was chosen from
  the data and none was written onto a page. List: `ops/gsc/queries-28d-2026-11-05_2026-12-02.csv`.
- Index: about 134K indexed and 532K not indexed (418,705 duplicates without a user-selected canonical, 103,215
  crawled but not indexed). In Search Console's 1,000-URL sample of indexed pages, 675 carry parameters, 668 of
  them the old site's brand filter `dina_brand`. Those URLs already 301 to the clean URL, and robots.txt keeps
  them crawlable on purpose so Google sees the 301.
- Crawl: most of the 334K requests in the report came before the move (a peak above 100K a day around
  2026-10-24). Four days read after the move show 78 to 1,546 requests a day. Three of the five stale categories
  (hair clippers, car chargers, headphones) were last crawled before the move.
- Request indexing for the hair clipper category hit «Quota Exceeded» (daily limit). The five categories move to
  the next run, in the order hair clippers, car chargers, headphones, speakers.
- Manual actions and security issues: none. External links known to Google: 0.
- Merchant listings: 34 valid, 2 invalid (the old IRT currency code on two English products crawled 2026-11-11/12;
  the live markup now says IRR). Validation started for both issues.
- No page created or updated, no internal link added, no package.
- Report: `ops/DAILY_REPORT_2026-12-05.md`.

### 2026-12-04 (ninth run, skill 2.0.0: data gate still active, day 22 without Search Console)

- No page created or updated, and no keyword written onto a page: the data gate holds.
- «همه کلیدواژه های مرتبط», seen through the keyword map: the 11 category pages that most phrases point at were
  checked in Google (`site:gadgetim.ir/<category path>`, hl=fa, gl=ir, pws=0, one by one, no CAPTCHA).
  - 6 show today's title: AirPods (421 phrases), power banks (240), massagers (234), smart watches (221),
    flash drives (214), and computer accessories (0 phrases of its own).
  - 5 still show the old site's title: hair clippers (259), car chargers (235), speakers (232),
    headphones (224), and chargers (149). Together that is 1,099 of 4,625 phrases (24%) whose target page Google
    still knows only in the old version.
  - Sitemap dates made no clear difference: 3 of 5 dated categories and 3 of 6 undated ones are fresh.
  - Action for the owner after D1: «Request indexing» for the 5 stale categories. Table in `ops/EXPERIMENTS.md` (EXP-1).
- Off-site: owner-ready kit `release/deploy/کیت-ثبت-بیرون-از-سایت-۱۴۰۵-۰۹-۱۳.md`, with the same name,
  address and phone as the site for Instagram, Balad, Neshan, Torob and Emalls, and a review request message.
- Trust gap found: the site promises «پشتیبانی واتساپ و تلگرام» but links neither Telegram nor Instagram, and
  the store markup has no `sameAs` (D7, D17).
- 1.13.0 verified live (C8); EXP-2 immediate check passed; EXP-3 live from 2026-12-04.
- All 225 old-site URLs (`first-backup/extracted/old-urls.txt`) checked on live: no 404. 107 products 200;
  61 categories 200 (uncategorized 301 → shop); 34 deliberate 410 (28 demo tags, 6 demo posts, from
  `data/redirects.csv`); 12 × 301 and 1 × 302 (checkout → cart) land on 200. No package needed today.
- Report: `ops/DAILY_REPORT_2026-12-04.md`.

### 2026-12-03 (eighth run, skill 2.0.0: data gate still active, day 21 without Search Console)

- No page created or updated, and no keyword written onto a page: the data gate holds.
- The owner asked to take «همه کلیدواژه های مرتبط» into account. The keyword map is `ops/KEYWORD_MAP.md` plus
  `ops/keyword-map.csv`, rebuilt by `tools/keyword-map.cjs`:
  - 4,625 buying-intent phrases from the bank (Google autocomplete, no volumes), in 33 product lines;
  - classes: longtail 1,897, head 1,095, brand 620, model 540, question 473;
  - every phrase but 2 has a target page, and all target pages were in the live sitemaps.
  Use it before choosing any keyword: it tells which page answers a phrase, so no second page is made for it.
- Model phrases: 36 of the 540 name a model the shop sells, and 31 of those 36 belong to products out of stock
  on 2026-12-03 (Soundcore R50i, R50i NC, R60i NC, Liberty 4 Pro, JBL Go 5). See D16 in `ops/DECISIONS.md`.
- Fixed rank list extended with 8 exact-model phrases (`ops/BASELINE.md`, baseline 2). gadgetim.ir was not in the
  first 16–48 results for any of them, though the product pages are indexed.
- Technical: 1.13.0, with model, MPN and GTIN in the product markup from the spec table (EXP-3), and
  `/فروشگاه/` sent to `/shop/` with a 301.
- Report: `ops/DAILY_REPORT_2026-12-03.md`.

### 2026-12-02 (seventh run, skill 2.0.0: data gate active)

- No keyword worked and no page created or updated. Under skill 2.0.0 the data gate is active from day 3
  without Search Console (here: day 20+), so only technical, off-site, fix and decision work was done.
- Fixed phrase list for the substitute rank measurement (Google `hl=fa&gl=ir&pws=0`, desktop, depth ≤ 50,
  weekly): see `ops/BASELINE.md`. Today: «گجتیم» 1; «پایه نگهدارنده موبایل پرودو PD-HSM20» ~11; «پایه نگهدارنده
  گوشی», «مچ بند هوشمند», «اینورتر ماشین», «تشخیص شارژر اصل سامسونگ», «کلاس کارت حافظه», «جت فن شارژی چیست»
  not in the first 44–47.
- Technical: 1.12.0, product `<lastmod>` from content changes (all 131 products had the same minute after each
  rate change).
- Off-site: `ops/OFFSITE.md`; open owner decisions: `ops/DECISIONS.md`.

### 2026-12-02 (sixth run: why the site is not visible)

The owner asked: «من هر روز دارم کار سئو رو انجام میدم و سایت از لحاظ سئو بنظر میاد دیگه مشکلی نداره. پس چرا در هیچ کلیدواژه مرتبطی در گوگل دیده نمیشم.» No keyword was worked and no text was written today, on purpose. The day went to an evidence-based diagnosis (`ops/DAILY_REPORT_2026-12-02.md`) and to the two on-site gaps it found.

Ruled out:
- speed and technical SEO: PageSpeed Insights mobile from Google's servers gave 99/100/100/100, with an LCP of 1.2 s;
- blocking of foreign crawlers: robots, home, category and sitemap all answer 200 from outside Iran;
- indexing: brands, guides, categories and contact are indexed, and 7 of the first 10 categories carry their new titles.

Found:
- almost no outside authority: no linking site, Instagram with 6 followers, no Torob listing;
- marketplaces on top even for exact model numbers;
- no Search Console data in 20 days;
- no `<lastmod>` for categories and brands;
- 1 review in 131 products.

Lesson for every future run: pick winnable queries (exact models, specific questions, results pages where small shops rank) over head terms held by Digikala and Torob, and choose from Search Console data once it arrives.

Delivery: `gadgetim-update-1.11.0-2026-12-02.zip` (sha256 fffbefa1…), code only: Search Console and Bing verification fields, and term `<lastmod>`. The owner plan is `release/deploy/چرا-گجتیم-در-گوگل-دیده-نمی‌شود-۱۴۰۵-۰۹-۱۱.md`: Search Console, Torob with the official WooCommerce plugin, reviews, Emalls and Basalam, Instagram, and links from brand distributors.

### 2026-11-30 (fifth run)

The run started with a bug the owner reported: «وقتی ادمین خودش موجودی یا قیمت ارزی محصولی رو عوض میکنه، بعد از اینکه بروزرسانی تو رو آپلود میکنم انگار دوباره اطلاعاتش برمیگرده». It was fixed in 1.10.0 and 1.10.1; see `ops/DAILY_REPORT_2026-11-30.md`. From now on, no package changes a product's price or stock unless the owner asks, and then only with an `expect` guard.

Inputs:
- Still no Search Console export (need #5).
- Demand comes from the keyword bank (190 phrases with «مچ بند هوشمند», 214 with «پایه نگهدارنده»), Google's live autocomplete (fa/IR) and the live results page (hl=fa, gl=ir), all read today. No search volume is available, and none is estimated.
- Neither keyword had a row here.

| Keyword | Intent (Google, 11-30) | Decision | URL | Status |
|---|---|---|---|---|
| پایه نگهدارنده گوشی (+ پایه نگهدارنده تبلت، پایه نگهدارنده گوشی رومیزی، استند موبایل) | transactional: shop category pages (digikala, technolife, torob, hilatel, snappshop, emalls) whose snippets lead with how to choose (size and weight, sturdy material, angle and height), plus two buying-guide articles | **improve** the category «پایه نگهدارنده گوشی», which had no text: floor or desk, a table of the two Porodo stands, how to choose, FAQ | /product-category/پایه-نگهدارنده-گوشی/ | published |
| مچ بند هوشمند پرودو (+ مچ بند هوشمند، بهترین مچ بند هوشمند ورزشی) | transactional, model-led: product pages of many Porodo TrackFit models (screenless TrackFit PDSB1062, TrackFit Evo, TrackFit Arc) on digikala, snappshop, torob and shops | **improve** the category «مچ‌بند هوشمند» (text since 11-16, client report E0102): a comparison table of the two bands the shop sells, the TrackFit name, four more FAQ | /product-category/مچ-بند-هوشمند/ | published |

Rejected today:
- «تجهیزات استودیو»: autocomplete is music and film studios; the shop has two lavalier mics and one light.
- «تراول ماگ»: the results are Stanley-type travel mugs; the shop has a self-stirring mug and a smart-scale cup.
- «ساعت هوشمند»: the category holds the same two fitness bands as «مچ‌بند هوشمند»; no watch to answer the query.

Also on 11-30:
- Category 61: a new text (566 words, 4 FAQ). Two Porodo stands from the official pages: PD-HSM20-BK floor stand (45 to 165 cm, 5.5 to 12.9 in, "full axis rotation", never "360") and PD-HSM30-BK "HS30 MagLock" (20 N52 magnets, 4500 Gauss, zinc alloy, multi-angle, foldable). Case and ring compatibility is not on Porodo's page, so it is not claimed. HS30 sits in category 116; the owner may also tick 61 for it.
- Category 69: 260 words and 1 FAQ became 607 words and 5 FAQ, with an 11-row table. **TrackFit X (PDMB1062) has no screen** (Porodo: "screen-free", Arabic «بدون شاشة»; the English title's "with Display App" is wrong) and a Pogo-pin charger. TrackFit Pro (PDS18) has an LCD screen. The old text had said both show notifications and both use a magnetic charger; both claims are gone.
- Father's Day guide (Local 6441, live 6415): «۳۶۰ درجه» became Porodo's own wording (twice), plus a link to 61. Mother's Day guide (6427, live 6403): a link to 69.
- Pipeline: official facts (`<scratchpad>/seo1130/facts-research.md`; porodo.net is behind Cloudflare, so the facts come from Google's verbatim snippets of porodo.net URLs; no PDF opened), then written here, then an independent review (1 high, 3 medium, 11 low; all fixed).
- Before replacing, the two guides and term 69 were checked against live: equal.

Delivery: `release/deploy/gadgetim-update-1.10.1-2026-11-30.zip` (sha256 5b9bdb55…). It carries plugin and theme 1.10.1 (the stock and price fix, see `ops/DAILY_REPORT_2026-11-30.md`) and `content-2026-11-30.zip`:
- posts live 6415 and 6403, replaced;
- term 61, filled if empty;
- term 69, replaced.

Tested on a fresh scratch copy at 1.9.0 with the shop's own changes (stock 5, stock 0, an emptied currency price), using a Local-ID variant of the posts:
- 1.9.0 to 1.10.1 took 14.6 s, with no errors;
- content: 4 items, 0 errors;
- the 4 texts equal Local by MD5;
- the 3 shop values were kept, also after a dashboard visit;
- the box said «انجام شد».

### 2026-11-29 (fourth run)

Inputs:
- Still no Search Console export (need #5).
- Intent comes from the live Google results page (hl=fa, gl=ir) and Google's live autocomplete, both read today. No search volume is available, and none is estimated.
- Neither keyword had a row here, so no page of the site competes for them.

| Keyword | Intent (Google, 11-29) | Decision | URL | Status |
|---|---|---|---|---|
| واترجت دندان (+ مسواک برقی، واترجت دندان چیست، واترجت دندان قیمت مناسب، واترجت دندان گرین لاین) | mixed: shop category pages (digikala, technolife, torob) and dental-clinic articles «واترجت دندان چیست؟ مزایا، کاربرد و روش استفاده» | **improve** the category «مسواک برقی», which had no text: direct answer, what a water flosser is and is not (ADA, NHS, Cochrane), criteria, a table of the two products, how to use, FAQ | /product-category/زیبایی-و-سلامت/لوازم-برقی-شخصی/مسواک-برقی/ | published |
| اینورتر ماشین (+ مبدل برق خودرو، اینورتر ماشین چیست، اینورتر ماشین فندکی، اینورتر ماشین به ۲۲۰) | mostly transactional: shop category pages (digikala, torob, emalls and specialist shops), two «اینورتر خودرو چیست» articles and an aparat buying-guide video | **improve** the category «اینورتر و مبدل برق», which had no text: the cigarette socket's own limit from official car manuals, rated vs surge power, safety | /product-category/لوازم-جانبی-خودرو/اینورتر-و-مبدل-برق/ | published |

Also on 11-29:
- Plugin and theme 1.9.0 (PR #86):
  - `product_texts[]`: one exact find/replace per entry, in `content`, `excerpt`, `subtitle`, `specs`, `faq`, `seo_title` or `seo_desc` and in fa, en or ar;
  - the live text must hold `find` exactly `count` times, or nothing changes;
  - price and stock stay, and the previous text is kept in `_gtm_drop_prev_texts`;
  - the guide cards now start with the newest guide, and older guides follow in a «راهنماهای دیگر» row. The home page and every guide link all 14 guides; before, «کلاس کارت حافظه» and «راهنمای خرید فلش مموری» had no card anywhere.
- Builder (`tools/build-content-drop.php`), after the tag:
  - `live_id` on a product_texts row;
  - an empty `replace` deletes the text (for a spec row, empty the value and then the label, and the row is dropped).
- 132 product-text corrections in 18 products (fa 54, en 40, ar 38). The research is in `<scratchpad>/seo1128/facts-research-*.md` and `seo1129/facts-research-cats.md`.
  - Official-source fixes:
    - Clip 5 #582: subtitle «Air Touch» became «Auracast»;
    - GO 5 #534: the «100Hz–19kHz» figure was dropped;
    - Liberty 4 Pro #773: Hi-Res Audio; earbud charge up to 40 min (user guide) or about 1.5 h (UK FAQ); case 2.5 h; 4.6 g; the 62 g total-weight row was removed; IPX5 on the UK page and IP55 in the user guide;
    - Tune 730BT #421: two devices;
    - R50i #738: boosted bass; the case has no water rating;
    - Xtreme 4 #613: PD adapter in some regions only;
    - Porodo 2-user mic #399: 8 h, up to 16 h, 2 h;
    - GM-95X #6479: no «open space»;
    - SanDisk #434: SANDISK App.
  - RTL fixes in 9 products (557, 623, 629, 6355, 6388, 6393, 6479, 6486, 675): 21 traps in 13 texts, now 0. #6355 keeps the printed lid text «Quick+» with an LRM after the plus.
  - Live-only formatting, found by comparing all 131 Persian descriptions live vs Local (129 equal, #377 differs only in `<hr />`):
    - #629: its first paragraph is `<p dir="ltr">`; the attribute is removed;
    - #399 en: the first heading sits in a blockquote; the blockquote is removed.
  - Canonical links: #6388 (live 6380) and #6404 (live 6396) linked short, non-canonical category addresses in fa/en/ar (crawl: «not crawled», 200 with the canonical elsewhere). The 6 hrefs now point to the canonical nested addresses, checked live: 200 and self-canonical.
  - Before packaging, every edit was checked against the live site, read-only:
    - Store API: the 28 fa content/excerpt edits find their text exactly as expected;
    - product pages fa/en/ar compared with a scratch copy at 1.8.0 with Local's pre-edit data: 62 blocks equal, 3 not rendered (the #582 subtitle is too short to show), 2 differing only in that formatting.
- Links:
  - category 73 → the inverter category, with the socket caveat: the GC-200 is rated 200 W, but many cars' cigarette sockets allow less, for example 120 W in the Mazda and Nissan manuals;
  - category 82 → the inverter category;
  - brand 126 green-lion → the inverter category (its GC-200 line; live text equal to Local before the edit);
  - /هدیه-روز-مادر/ (live 6403) → the toothbrush and water flosser category;
  - category 74 زیبایی و سلامت already linked category 112.
- The two category texts:
  - 112 has 764 words, 98 has 797 words; each has 4 FAQ;
  - pipeline: research from official sources (`seo1129/facts-research-cats.md`), a writer, an independent reviewer (5 medium and 16 low problems, 15 fixes), then a final read.
  - 98's opening had said Mazda and Hyundai limit the socket to «under 200 W». It now cites Mazda CX-5's 120 W.
  - 112 dropped two «ask your dentist» lines that had no source. The Cochrane link goes to Cochrane's own Persian page.
  - The Google title of both pages comes from the category name (Seo\Meta «قیمت و خرید %s اصل»), so the main keyword is not in it. The owner was asked to rename them (optional): «واترجت دندان و مسواک برقی», «اینورتر ماشین و مبدل برق», and also «میکروفون یقه‌ای».

Delivery: `release/deploy/gadgetim-update-1.9.0-2026-11-29.zip` (sha256 c9595b55…). It carries:
- plugin and theme 1.9.0;
- `content-2026-11-29.zip`:
  - page live 6403, replaced;
  - terms 73, 82 and brand 126, replaced; 112 and 98, filled if empty;
  - 132 product_texts, 31 of them with a live ID.

Everything is Persian only, except the product texts, which cover fa, en and ar.

Tested on a scratch copy built from that morning's `backups/2026-11-29-pre.sql`, at 1.8.0, plus the two live-only formats:
- 1.8.0 to 1.9.0 took 16 s;
- 138 items, 0 errors;
- 76 of 78 texts equal Local by MD5, and the other 2 (#629 fa, #399 en) render the same;
- the box said «انجام شد».

Report: `ops/DAILY_REPORT_2026-11-29.md`.

Source of truth: the Local database, for every text edited today.

Inputs:
- Still no Search Console export (need #5).
- Demand comes from the keyword bank (114 phrases with «انکر», 46 with JBL/«جی بی ال»), Google's live autocomplete (fa/IR) and the live results page (hl=fa, gl=ir), all read today.
- A `site:gadgetim.ir` sample shows Google has indexed at least: the power-bank, Father's Day and fast-charger guides, the Porodo and Green Lion brand pages, and several en/ar brand pages.

| Keyword | Intent (Google, 11-28) | Decision | URL | Status |
|---|---|---|---|---|
| انکر (+ r50i، r50i nc، r60i nc، لیبرتی ۴ پرو، r50i nc اصل، ساندکور) | transactional + comparison: product pages (digikala, technolife, irananker.com, torob, snappshop), a comparison article «مقایسه انکر R50i با R50i NC», reviews (zoomit, aparat) | **improve** the brand page, which had no text; comparison table of the four models with official figures | /برند/anker/ | published |
| اسپیکر جی بی ال اصل (+ اسپیکر jbl، jbl clip 5، jbl go 5، هدفون جی بی ال) | transactional: shops' brand and category pages (digikala, torob, hilatel, technolife, snappshop, sedastore, tehranspeaker) | **improve** the brand page, which had no text | /برند/jbl/ | published |
| میکروفون یقه ای (+ بی سیم، برای گوشی، دوتایی، گرین لاین، پرودو) | transactional: category pages (sedastore, digikala, torob, technolife, hpkala) and one buying list (noornegar) | **improve** the mic category, which had no text | /product-category/گجت-های-صوتی-وتصویری/تجهیزات-استودیو/میکروفون/ | published |
| شارژر فندکی چند وات خوبه (+ چند وات است، فست شارژ چند وات است) | informational: articles only (kianbattery, unitel, digikala mag, mobo.news, technosun). A category page will not take the head query | **improve** the car-charger category with a «چند وات» section from Samsung's and Apple's official figures; no separate guide, since the shop has only two car chargers | /product-category/شارژر-فندکی/ | published |

Also on 11-28:
- 47 stale stock remarks («فعلاً ناموجود»، «فقط … موجود است») were rewritten in 13 texts: guides 6427, 6429, 6431, 6433, 6435, 6467 and 6468, and terms 72, 73, 126, 132, 138 and 139.
  - After the owner set every product to 2, they were false. On live, JBL Clip 5 was already in stock while the speaker guide said otherwise.
  - From now on, texts do not state stock.
- Bidi fixes: 42 places where a Latin token stood right before a Persian number were rewritten in 15 texts (8 guides, 7 term texts).
  - They were the 13 texts above, plus guides 6441, 6442 and 6466 and terms 108, 110, 60, 63, 74 and 96.
  - The browser showed the number first in those places.
  - `bidi-scan.cjs` now drops every inline tag, so `<strong>` no longer hides a case.
  - After the fix, every page and term text scans clean. 6 cases remain in 3 product texts (Local #6388, #6393, #6486).
- Claims not backed by an official source were corrected (9 edits in 6 guides; the research is in `<scratchpad>/seo1128/facts-research-*.md`):
  - «گواهی Hi-Res Audio Wireless» (Liberty 4 Pro) became «صدای Hi-Res که سازنده اعلام کرده» in 6429, 6437, 6442 and 6466;
  - 6431: the GO 5 «۱۰۰ هرتز» sentence was dropped, and the Xtreme 4 PD adapter is now «فقط در برخی نسخه‌های منطقه‌ای»;
  - 6429: Liberty 4 Pro IPX5 (UK page) vs IP55 (user guide), and R50i NC «۷ ساعت با ANC» attributed to the user guide;
  - 6441: «در فضای باز» dropped from the GM-95X range.
  - The authenticity guide 6437 (live 6413) joined the package for this.
- Brands set for #613 (jbl), #738 (anker) and #840 (porodo), through brands[] (1.8.0).
- Links:
  - /راهنمای-خرید-هندزفری-بلوتوثی/ → /برند/anker/;
  - /راهنمای-خرید-اسپیکر-بلوتوثی/ → /برند/jbl/;
  - category 72 → the mic category.

Delivery: `release/deploy/gadgetim-update-1.8.0-2026-11-28.zip`. It carries:
- plugin and theme 1.8.0 (stock read-back, brands[]);
- `content-2026-11-28.zip`:
  - 11 pages replaced: live 6403, 6405, 6407, 6409, 6411, 6413, 6415, 6417, 6421, 6423 and 6425;
  - 16 term texts: 3 new (111, 117, 129) and 13 replaced (72, 73, 82, 126, 132, 138, 139, 108, 110, 60, 63, 74, 96);
  - 3 brands;
- `stock-2026-11-28.zip`: all products to 2; only those not at 2 are saved.

Everything is Persian only.

Tested on a scratch copy at 1.7.0. The end state equaled Local: pages, terms, stock 131 × 2 and the brands.

Report: `ops/DAILY_REPORT_2026-11-28.md`. Client report #32 (E0209–E0219).

Live: the owner uploaded the package. Read-only checks on 2026-11-29, one request every 5.5 s:
- the theme is 1.8.0;
- Store API: all 131 products in stock with stock 2, and the stock lookup filter shows 0 out of stock. **The retry fixed the 35.**
- #613, #738 and #840 carry jbl, anker and porodo;
- the four new texts are live with FAQ markup (4 each);
- the speaker guide has no stale stock remark and links /برند/jbl/;
- every product is purchasable again («افزودن به سبد خرید»); on 11-28 they showed «تماس بگیرید»;
- all 131 products have post_modified 2026-11-29 17:27 UTC, and on 11-28 it was 17:28. A daily job seems to save every product around 17:27 UTC (20:57 Tehran), probably the currency-price plugin. Watch whether stock survives it.

Source of truth: the Local database, for every text edited today.

Planned for later runs:
- Product-text corrections that need a "replace one sentence of a product text" list. These are mismatches with the makers' official pages:
  - Liberty 4 Pro #773: charge times, weight, Hi-Res Wireless;
  - GO 5 #534: frequency range;
  - Clip 5 #582: subtitle «Air Touch»;
  - Tune 730BT #421: «چند دستگاه»;
  - R50i #738: «BassUp»;
  - Xtreme 4 #613: PD adapter;
  - #434: «Memory Zone».
- «otg چیست» (only with new value).

### 2026-11-27 (second run)

Inputs:
- Still no Search Console export (need #5).
- Demand comes from the project keyword bank, Google's live autocomplete (fa/IR) and the live results page (hl=fa, gl=ir), all read today.
- The bank had almost no memory-card phrases (2 rows), so the autocomplete seeds were read directly.

| Keyword | Intent (Google, 11-27) | Decision | URL | Status |
|---|---|---|---|---|
| کلاس کارت حافظه (+ چیست، کلاس ۱۰، u3 و u1، a1 و a2، sdhc و sdxc، مناسب دوربین ثبت وقایع / گوشی) | informational: explainers and buying guides only (datismart, technosun, digikala, sfiord, pixel.ir) | **new** guide | /کلاس-کارت-حافظه/ | published |
| تفاوت کارت حافظه اکستریم با اولترا | comparison: mixed and dated results, no Persian page with SanDisk's official figures | **section + table** in the same guide (a separate page would cannibalise it) | /کلاس-کارت-حافظه/ | published |
| راهنمای خرید فلش مموری (+ تفاوت usb 2 و 3، انتقال فایل بالای ۴ گیگ، فلش روی ضبط ماشین نمیخونه، فرمت فلش، اتصال فلش به گوشی، تست فلش) | buying guides (zoomit, digikala mag, technolife, mobonews) plus Aparat videos; mostly model lists | **new** guide; the flash category keeps «خرید فلش مموری» and links to it | /راهنمای-خرید-فلش-مموری/ | published |
| رابط OTG (+ تایپ سی، برای آیفون، سامسونگ) | transactional: category and product pages | **improve** the category, which had no text | /product-category/رابط-otg/ | published |

Also on 11-27:
- Brand texts written where there were none: /برند/sandisk/ and /برند/koranco/.
- /هدیه-روز-پدر/ improved with six unlinked products, ahead of Father's Day (2 Dey = 12-23).
- One-sentence links to the new guides were added in:
  - categories 102 فلش مموری, 63 لوازم جانبی کامپیوتر and 68 لوازم جانبی موبایل;
  - /راهنمای-خرید-اسپیکر-بلوتوثی/ and /تشخیص-لوازم-جانبی-اصل/.
- Not linked on purpose: the two seat-belt silencers (they defeat the seat-belt reminder) and the duplicate #675.
- After today, the "no contextual link" list is 9 pages: 6 service pages, the two silencers and #675.

Planned for later runs:
- «شارژر فندکی چند وات خوبه» (buying guide, only 2 car chargers in stock);
- «otg چیست» (the SERP belongs to Digikala, Zoomit and Wikipedia; write it only with new value);
- the old app name «Memory Zone» on the SanDisk Dual Drive Go page (product text).

Delivery: `release/deploy/gadgetim-update-1.7.0-2026-11-27.zip`. It carries the plugin and theme 1.7.0 (stock[]), `content-2026-11-27.zip` and `stock-2026-11-27.zip` (every product to 2):
- 2 new pages;
- 3 pages replaced: live 6415, 6407 and 6413;
- 3 category texts replaced: 102, 63 and 68;
- 3 empty texts filled: category 84 and brands 141 and 131;
- Persian only.

Report: `ops/DAILY_REPORT_2026-11-27.md`.

Live: the owner uploaded the package, and the site imported it on 2026-11-28 at 17:28 UTC. Read-only checks on 2026-11-28, one request every 5.5 s:
- the theme is 1.7.0;
- /کلاس-کارت-حافظه/ and /راهنمای-خرید-فلش-مموری/ both answer 200. Each has one h1, a canonical to itself, Article + FAQPage + BreadcrumbList markup, and is listed in wp-sitemap-posts-page-1.xml;
- /هدیه-روز-پدر/ shows all six new products;
- the OTG, SanDisk and Koranco texts are live with FAQ markup;
- stock: 96 products are at 2, but the 35 that had been out of stock still show 0 and "out of stock". The lookup filter of the Store API agrees. All 131 products were saved at 17:28:37–38 UTC and the dashboard reported no error. The plugin and theme 1.8.0 read every product back, report the plugin in the way, and the 2026-11-28 package tries those 35 again.

Source of truth: the Local database, also for /هدیه-روز-پدر/ and /راهنمای-خرید-اسپیکر-بلوتوثی/ from 11-27. Never republish them from the old `page.cjs` files.

### 2026-11-26 (first daily-seo-operations run)

Inputs:
- No Search Console export (owner need #5 open since 11-12). The last rank check (11-22) found #1 only for «گجتیم».
- Intent therefore comes from the live Google results page (hl=fa, gl=ir), read today, and Google's live autocomplete. No search volume is available, and none is estimated.

| Keyword | Intent (Google, 11-26) | Decision | URL | Status |
|---|---|---|---|---|
| تشخیص شارژر اصل سامسونگ (+ ۴۵ وات، ۲۵ وات، سری، کلگی) | informational: articles and videos only; dedicated 45W articles rank | **new** page. The general guide /تشخیص-لوازم-جانبی-اصل/ keeps its short charger section and links here (hub → spoke). | /تشخیص-شارژر-اصل-سامسونگ/ | published |
| تبدیل سه به دو / تبدیل ۳ به ۲ (+ آمپر بالا، شارژر سامسونگ، برای سرخ کن، تایمر دار) | transactional: category and product pages | **improve** the category, which had no text; a guide would miss the intent | /product-category/تبدیل-3-به-2/ | published |
| شارژر ۴۵ وات سامسونگ (+ مناسب چه گوشی‌هایی است، t4511) | transactional: product pages | **improve** through links to the in-stock product. The two old links to the out-of-stock duplicate #675 now point to it. | /product/شارژر-45-وات-سامسونگ-ep-t4511-با-کابل/ | published |
| کتری برقی دماسنج دار | transactional: product and category pages | **improve** through links: the home gadgets category text (it had none) and the Yalda guide | /product/کتری-برقی-کلاسیک-گرین-لاین-green-lion-gl-ek3/ | published |

Also improved, without a new keyword:
- /هدیه-روز-مادر/: the sleep mask, before Mother's Day on 11-30, and a link to /کادو-تولد/ (it had no contextual link).
- The home gadgets category text: /product-category/گجت-های-خانگی/ (it was empty).
- Categories شارژر, کابل شارژ, گجت‌های موبایل and لوازم جانبی موبایل:
  - each now names the copy charger (mahsool 23) as the one exception to "all original";
  - the two links to #675 now go to mahsool 22;
  - the 45 W cable sentences in شارژر and کابل شارژ now carry Samsung India's exception: Galaxy S25 and later get SFC 2.0 with the bundled 3 A cable.
- Brand samsung: a «محصولات سامسونگ در گجتیم» section with links.
- /شارژر-فست-چیست/: its closing «همهٔ شارژرها و کابل‌های گجتیم اصل‌اند» now names the copy charger as the exception.
- Owner's choice on 2026-11-27 («همین‌طور بماند»): the closing «همهٔ کالاهای گجتیم اصل و اورجینال‌اند» stays as it is in /هدیه-روز-مادر/, /هدیه-شب-یلدا/ and /تشخیص-لوازم-جانبی-اصل/, like the site-wide lines kept on 11-25. Do not raise it again unless the owner asks.

Delivery: `release/deploy/gadgetim-update-1.5.0-2026-11-26.zip`. It carries `content-2026-11-26.zip`:
- 1 new page;
- 4 pages replaced: live 6411, 6413, 6417 and 6403;
- 5 term texts replaced: 66, 67, 96, 68 and brand 140;
- 2 term texts filled: 83 and 90;
- Persian only: no en/ar fields.

Report: `ops/DAILY_REPORT_2026-11-26.md`.

Live: the owner uploaded the package, and the site imported it on 2026-11-26 at 22:15:58 UTC. On 2026-11-27, 19 read-only checks on live all passed:
- the new guide is live #6463 (featured image #6464): 200, datePublished, one h1, canonical, FAQ markup;
- categories 83 and 90 have their texts;
- 66, 67, 96, 68 and brand 140 carry today's changes;
- pages 6411, 6413, 6417 and 6403 carry today's changes;
- the theme is still 1.5.0.

Not done today, for the next runs:
- product titles over 60 characters (289 tags);
- 3 brand gaps in product markup;
- 60 en/ar meta descriptions out of range;
- 22 products without a contextual link (flash, memory cards, OTG, belt silencers and others).

Products can only change through the products package, which overwrites every field and resets stock, so the first two wait for a safe "fields only" import in the plugin.

Source of truth: the Local database. These guides were first published from `page.cjs` files in the scratchpad (seo1120/seo1122). From 11-26 their texts were edited in the database, so never republish them from those old files:
- /شارژر-فست-چیست/
- /تشخیص-لوازم-جانبی-اصل/
- /هدیه-شب-یلدا/
- /هدیه-روز-مادر/
