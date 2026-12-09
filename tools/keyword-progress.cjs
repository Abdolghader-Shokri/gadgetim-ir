#!/usr/bin/env node
// Pairs the Search Console queries of one period with the keyword map (ops/keyword-map.csv), so the
// progress of all map phrases can be followed per product line with one fixed method every week.
// Read-only and offline: it reads local CSV files copied from Search Console's own pages and sends nothing.
//
// Usage:
//   node tools/keyword-progress.cjs <keyword-map.csv> <queries.csv> [target-pages.csv] [out.json] [previous.json]
//     queries.csv:      query,clicks,impressions,ctr...,position          (Performance > Queries, one period)
//     target-pages.csv: target_page,clicks,impressions,position,old_filter_clicks,old_filter_impressions,
//                       old_filter_position                              (Performance > Pages, same period)
//     previous.json:    an earlier out.json; adds the change per product line (compare equal-length periods only)
//
// Matching, strongest first (the output names the kind for every query, so every pairing can be checked):
//   exact    the normalized query equals a map phrase;
//   part-of  the query's content words (two or more) all occur in one map phrase; the line with most such phrases wins;
//   contains a map phrase of two words or more lies wholly inside the query (the longest wins);
//   head     the query names a product line by its head noun (category name, Persian or English; list below);
//            product lines win over brand lines, then the longest head wins;
//   none     outside the map (other shops, brands or products the map does not hold yet, other languages).
// Language: fa = Persian or Arabic script, en = Latin letters, other = anything else.
// "Content words" leave out words that say how people search ("خرید", "قیمت", "بهترین" …).
// A query word that ends in the ezafe "ی" ("کادوی") also counts as its stem when only the stem is a map word.
// Search Console hides rare queries, so these counts are a floor, not the whole picture; the target-page
// columns (from the Pages report) are the steadier signal.
// Canary: node tools/keyword-progress-canary.cjs (known inputs and answers; run it before each weekly use).

'use strict';

const fs = require('fs');

const LINE_NAMES = {
  airpods: 'هندزفری و ایرپاد', gift: 'هدیه روز مادر', shaver: 'ماشین اصلاح', powerbank: 'پاوربانک',
  'car-charger': 'شارژر فندکی', massage: 'ماساژور', speaker: 'اسپیکر', headphone: 'هدفون',
  smartwatch: 'ساعت هوشمند', flash: 'فلش مموری', jump: 'جامپ استارتر و جت فن', greenlion: 'برند گرین لاین',
  glasses: 'عینک هوشمند', holder: 'پایه نگهدارنده', charger: 'شارژر و فست شارژ', cable: 'کابل شارژ',
  popcorn: 'پاپ کورن ساز', 'gift-father': 'هدیه روز پدر', 'power-strip': 'محافظ برق و چندراهی',
  band: 'مچ‌بند هوشمند', 'gift-yalda': 'هدیه شب یلدا', home: 'صفحهٔ اول و نام فروشگاه', bidet: 'خودشور شارژی',
  handsfree: 'هندزفری سیمی', axe: 'تبر چندکاره', porodo: 'برند پرودو', lepresso: 'برند لپرسو',
  shovel: 'بیل چندکاره', 'air-pump': 'پمپ باد', anker: 'برند انکر', 'mobile-accessories': 'لوازم جانبی موبایل',
  powerology: 'برند پاورولوژی', 'gift-birthday': 'کادو تولد',
};

// Lines that are a brand or the shop itself; a product line named in the same query wins over them.
const BRAND_LINES = new Set(['greenlion', 'porodo', 'lepresso', 'anker', 'powerology', 'home']);

// Head nouns: the names people give each product line (the site's own category names, and their English
// form for the /en/ pages). Only used when no map phrase matches.
const HEADS = {
  airpods: ['ایرپاد', 'ایر پاد', 'هندزفری بلوتوثی', 'هندزفری بی سیم', 'earbuds', 'earbud', 'airpods'],
  headphone: ['هدفون', 'هدست', 'headphone', 'headphones', 'headset'],
  handsfree: ['هندزفری', 'هندزفری سیمی', 'earphone', 'earphones'],
  speaker: ['اسپیکر', 'باند', 'speaker', 'speakers'],
  smartwatch: ['ساعت هوشمند', 'smartwatch', 'smart watch'],
  band: ['مچ بند', 'مچبند', 'trackfit', 'track fit', 'smart band'],
  glasses: ['عینک هوشمند', 'smart glasses'],
  shaver: ['ماشین اصلاح', 'ریش تراش', 'trimmer', 'shaver'],
  powerbank: ['پاوربانک', 'پاور بانک', 'power bank', 'powerbank'],
  'car-charger': ['شارژر فندکی', 'شارژر ماشین', 'شارژر خودرو', 'car charger'],
  charger: ['شارژر', 'شارژر دیواری', 'آداپتور', 'فست شارژ', 'charger', 'chargers', 'adapter'],
  cable: ['کابل', 'کابل شارژ', 'cable'],
  flash: ['فلش', 'فلش مموری', 'flash drive', 'flash memory'],
  holder: ['پایه نگهدارنده', 'هولدر', 'پایه موبایل', 'holder'],
  massage: ['ماساژور', 'ماساژ', 'massager'],
  jump: ['جامپ استارتر', 'جت فن', 'jump starter', 'jet fan'],
  'air-pump': ['پمپ باد', 'air pump'],
  'power-strip': ['چندراهی', 'محافظ برق', 'power strip'],
  popcorn: ['پاپ کورن', 'پاپکورن', 'popcorn'],
  bidet: ['خودشور', 'bidet'],
  axe: ['تبر'],
  shovel: ['بیل'],
  gift: ['هدیه روز مادر', 'کادو روز مادر', 'روز مادر', 'روز زن'],
  'gift-father': ['هدیه روز پدر', 'کادو روز پدر', 'روز پدر', 'روز مرد'],
  'gift-yalda': ['یلدا'],
  'gift-birthday': ['کادو تولد', 'هدیه تولد'],
  greenlion: ['گرین لاین', 'green lion'],
  porodo: ['پرودو', 'porodo'],
  lepresso: ['لپرسو', 'lepresso'],
  anker: ['انکر', 'anker', 'soundcore', 'ساندکور'],
  powerology: ['پاورولوژی', 'powerology'],
  home: ['گجتیم', 'gadgetim'],
  'mobile-accessories': ['لوازم جانبی موبایل'],
};

// Words that say how people search, not what they search for.
const STOP = new Set(['خرید', 'قیمت', 'بهترین', 'اصل', 'اورجینال', 'برای', 'چیست', 'چند', 'کدام', 'و', 'با', 'از', 'به',
  'در', 'مدل', 'ارزان', 'جدید', 'سایت', 'فروشگاه', 'انواع', 'مشخصات', 'بررسی', 'نقد', 'تهران', 'ایران', 'است', 'چه',
  'چی', 'کجا', 'یا', 'تا', 'هر', 'که', 'این', 'آن', 'the', 'a', 'of', 'for', 'to', 'and', 'price', 'buy', 'best',
  'original', 'iran', 'website', 'is', 'what', 'this']);

function parseCsv(text) {
  const rows = [];
  let row = [];
  let field = '';
  let quoted = false;
  const s = text.replace(/^﻿/, '');
  for (let i = 0; i < s.length; i++) {
    const ch = s[i];
    if (quoted) {
      if (ch === '"' && s[i + 1] === '"') { field += '"'; i++; } else if (ch === '"') { quoted = false; } else { field += ch; }
    } else if (ch === '"') {
      quoted = true;
    } else if (ch === ',') {
      row.push(field); field = '';
    } else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && s[i + 1] === '\n') i++;
      row.push(field); field = '';
      if (row.length > 1 || row[0] !== '') rows.push(row);
      row = [];
    } else {
      field += ch;
    }
  }
  if (field !== '' || row.length) { row.push(field); rows.push(row); }
  const head = rows.shift() || [];
  return rows.map((r) => Object.fromEntries(head.map((h, k) => [h.trim(), (r[k] || '').trim()])));
}

// Same spelling for Persian/Arabic letters and digits, no joiners, marks or punctuation.
function norm(s) {
  return String(s)
    .toLowerCase()
    .replace(/[يى]/g, 'ی')
    .replace(/ك/g, 'ک')
    .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06F0))
    .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660))
    .replace(/[ً-ٰٟـ]/g, '')
    .replace(/[​-‏]/g, ' ')
    .replace(/[-_.,;:!?()«»"'،؛؟/\\]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

const words = (s) => norm(s).split(' ').filter(Boolean);
const num = (v) => (v === '' || v === undefined ? 0 : Number(String(v).replace('%', '')));
const round1 = (x) => (x === null ? null : Math.round(x * 10) / 10);

function script(q) {
  if (/[؀-ۿ]/.test(q)) return 'fa';
  if (/[a-z]/i.test(q)) return 'en';
  return 'other';
}

function main() {
  const [, , mapFile, queriesFile, pagesFile, outFile, prevFile] = process.argv;
  if (!mapFile || !queriesFile) {
    console.error('کاربرد: node tools/keyword-progress.cjs <keyword-map.csv> <queries.csv> [target-pages.csv] [out.json] [previous.json]');
    process.exit(2);
  }
  const map = parseCsv(fs.readFileSync(mapFile, 'utf8')).filter((r) => r.phrase);
  const queries = parseCsv(fs.readFileSync(queriesFile, 'utf8')).filter((r) => r.query);
  const pages = pagesFile ? parseCsv(fs.readFileSync(pagesFile, 'utf8')) : [];
  const prev = prevFile ? JSON.parse(fs.readFileSync(prevFile, 'utf8')) : null;

  const phrases = map.map((r) => ({
    phrase: r.phrase, line: r.product_line || '', target: r.target_page || '', priority: num(r.priority),
    key: norm(r.phrase), toks: words(r.phrase),
  })).filter((p) => p.toks.length);
  const byKey = new Map();
  for (const p of phrases) if (p.line && !byKey.has(p.key)) byKey.set(p.key, p);
  const mapWords = new Set(phrases.flatMap((p) => p.toks));
  const stem = (t) => (t.length >= 4 && t.endsWith('ی') && !mapWords.has(t) && mapWords.has(t.slice(0, -1)) ? t.slice(0, -1) : t);
  const heads = Object.entries(HEADS).flatMap(([line, list]) => list.map((h) => ({ line, toks: words(h) })));

  const matched = queries.map((q) => {
    const toks = words(q.query).map(stem);
    const key = toks.join(' ');
    const tokSet = new Set(toks);
    const content = toks.filter((t) => !STOP.has(t));
    const base = { query: q.query, lang: script(q.query), clicks: num(q.clicks), impressions: num(q.impressions), position: num(q.position) };
    const hit = (kind, line, phrase) => ({ ...base, kind, line, phrase });
    if (!toks.length) return hit('none', '', '');
    if (byKey.has(key)) return hit('exact', byKey.get(key).line, byKey.get(key).phrase);

    if (content.length >= 2) {
      const votes = {};
      for (const p of phrases) {
        if (!p.line) continue;
        const ps = new Set(p.toks);
        if (content.every((t) => ps.has(t))) votes[p.line] = (votes[p.line] || 0) + 1;
      }
      const top = Object.entries(votes).sort((a, b) => b[1] - a[1])[0];
      if (top) return hit('part-of', top[0], `${top[1]} عبارت`);
    }

    let best = null;
    for (const p of phrases) {
      if (!p.line || p.toks.length < 2 || !p.toks.every((t) => tokSet.has(t))) continue;
      if (!best || p.toks.length > best.toks.length || (p.toks.length === best.toks.length && p.priority > best.priority)) best = p;
    }
    if (best) return hit('contains', best.line, best.phrase);

    let head = null;
    for (const h of heads) {
      if (!h.toks.every((t) => tokSet.has(t))) continue;
      const rank = [BRAND_LINES.has(h.line) ? 0 : 1, h.toks.length];
      if (!head || rank[0] > head.rank[0] || (rank[0] === head.rank[0] && rank[1] > head.rank[1])) head = { ...h, rank };
    }
    if (head) return hit('head', head.line, head.toks.join(' '));
    return hit('none', '', '');
  });

  const pageByPath = new Map(pages.map((r) => [r.target_page, r]));
  const lines = {};
  for (const p of phrases) {
    if (!p.line) continue;
    const l = lines[p.line] || (lines[p.line] = { line: p.line, phrases: 0, targets: new Set() });
    l.phrases++;
    if (p.target) l.targets.add(p.target);
  }
  const prevLines = new Map(((prev && prev.lines) || []).map((r) => [r.line, r]));
  const rows = Object.values(lines).map((l) => {
    const qs = matched.filter((m) => m.line === l.line);
    const impr = qs.reduce((a, m) => a + m.impressions, 0);
    let pi = 0, pc = 0, pw = 0, oi = 0, oc = 0, known = 0;
    for (const t of l.targets) {
      const r = pageByPath.get(t);
      if (!r) continue;
      known++;
      pi += num(r.impressions); pc += num(r.clicks); pw += num(r.impressions) * num(r.position);
      oi += num(r.old_filter_impressions); oc += num(r.old_filter_clicks);
    }
    const row = {
      line: l.line, name: LINE_NAMES[l.line] || l.line, phrases: l.phrases,
      phrases_seen: new Set(qs.filter((m) => m.kind === 'exact').map((m) => norm(m.query))).size,
      queries: qs.length, query_impressions: impr, query_clicks: qs.reduce((a, m) => a + m.clicks, 0),
      query_position: impr ? round1(qs.reduce((a, m) => a + m.impressions * m.position, 0) / impr) : null,
      target_pages: l.targets.size, target_pages_in_file: known,
      page_impressions: pi, page_clicks: pc, page_position: pi ? round1(pw / pi) : null,
      old_filter_impressions: oi, old_filter_clicks: oc,
    };
    const p = prevLines.get(l.line);
    if (p) {
      row.change = {
        query_impressions: row.query_impressions - (p.query_impressions || 0),
        page_impressions: row.page_impressions - (p.page_impressions || 0),
        page_clicks: row.page_clicks - (p.page_clicks || 0),
        page_position: row.page_position !== null && p.page_position !== null && p.page_position !== undefined
          ? round1(row.page_position - p.page_position) : null,
      };
    }
    return row;
  }).sort((a, b) => b.page_impressions + b.query_impressions - (a.page_impressions + a.query_impressions) || b.phrases - a.phrases);

  const sum = (list, f) => list.reduce((a, m) => a + f(m), 0);
  const byLang = {};
  for (const m of matched) {
    const g = byLang[m.lang] || (byLang[m.lang] = { queries: 0, impressions: 0, clicks: 0, in_map: 0 });
    g.queries++; g.impressions += m.impressions; g.clicks += m.clicks; if (m.kind !== 'none') g.in_map++;
  }
  const totals = {
    map_phrases: phrases.length,
    queries: queries.length,
    query_impressions: sum(matched, (m) => m.impressions),
    query_clicks: sum(matched, (m) => m.clicks),
    by_kind: matched.reduce((a, m) => { a[m.kind] = (a[m.kind] || 0) + 1; return a; }, {}),
    impressions_by_kind: matched.reduce((a, m) => { a[m.kind] = (a[m.kind] || 0) + m.impressions; return a; }, {}),
    by_language: byLang,
    lines: rows.length,
    lines_with_queries: rows.filter((r) => r.queries > 0).length,
    lines_with_page_impressions: rows.filter((r) => r.page_impressions > 0).length,
    lines_without_any_impression: rows.filter((r) => r.queries === 0 && r.page_impressions === 0).map((r) => r.line),
  };

  const k = totals.by_kind;
  console.log(`عبارت‌های نقشه: ${totals.map_phrases} | پرس‌وجوهای نمایان Search Console: ${totals.queries} (${totals.query_impressions} نمایش، ${totals.query_clicks} کلیک)`);
  console.log(`جفت‌شدن: دقیق ${k.exact || 0}، درون یک عبارت ${k['part-of'] || 0}، شامل عبارت ${k.contains || 0}، با نام دسته ${k.head || 0}، بیرون از نقشه ${k.none || 0}`);
  console.log(`زبان پرس‌وجو: ${Object.entries(byLang).map(([l, g]) => `${l} ${g.queries} (${g.impressions} نمایش، ${g.in_map} جفت‌شده)`).join(' | ')}`);
  console.log(`خط‌های کالا با پرس‌وجو: ${totals.lines_with_queries} از ${totals.lines} | با نمایش صفحهٔ هدف: ${totals.lines_with_page_impressions} | بی هیچ نمایش: ${totals.lines_without_any_impression.length}`);
  console.log('');
  const deltaHead = prev ? ' | تغییر نمایش صفحه | تغییر جایگاه صفحه' : '';
  console.log(`خط کالا | عبارت نقشه | پرس‌وجو | نمایش پرس‌وجو | جایگاه پرس‌وجو | نمایش صفحهٔ هدف | کلیک صفحه | جایگاه صفحه | نمایش نشانی قدیمی${deltaHead}`);
  for (const r of rows) {
    const d = prev ? ` | ${r.change ? r.change.page_impressions : '-'} | ${r.change && r.change.page_position !== null ? r.change.page_position : '-'}` : '';
    console.log([r.name, r.phrases, r.queries, r.query_impressions, r.query_position ?? '-', r.page_impressions,
      r.page_clicks, r.page_position ?? '-', r.old_filter_impressions].join(' | ') + d);
  }
  console.log('');
  console.log('پرس‌وجو | زبان | نوع جفت | خط کالا | عبارت یا نام | نمایش | جایگاه');
  for (const m of matched) {
    console.log([m.query, m.lang, m.kind, m.line ? (LINE_NAMES[m.line] || m.line) : '-', m.phrase || '-', m.impressions, m.position].join(' | '));
  }

  if (outFile) {
    fs.writeFileSync(outFile, JSON.stringify({ totals, lines: rows, queries: matched }, null, 1) + '\n');
    console.log('');
    console.log(`ذخیره شد: ${outFile}`);
  }
}

main();
