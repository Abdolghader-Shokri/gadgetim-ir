#!/usr/bin/env node
// Keyword map of gadgetim.ir: every buying-intent phrase of the keyword bank, with its product line,
// class and target page, checked against the live sitemaps. Read-only; writes three files.
//
// The bank (~/.seo-engineer/sites/gadgetim.ir/data/keywords/bank.json) holds Google autocomplete
// phrases, i.e. what people type, without search volume. Only intents commercial, buyer_research and
// brand are kept; job, DIY and out-of-market phrases are already excluded by the bank.
//
// Classes (first match wins):
//   model    - a Latin model code with letters and digits («tune 730 bt», «r50i nc»);
//   brand    - a brand name without a model;
//   question - «بهترین», «چیست», «تفاوت», «مقایسه» and the like;
//   head     - up to three words;
//   longtail - the rest.
//
// words_on_site is the bank's own check (on_site.present: the phrase's main words appear together on
// at least one page); its date is the bank's last on-site run, printed below.
//
// Usage:
//   node tools/keyword-map.cjs <bank.json> <out.csv> <out-summary.json> <out-table.md> <sitemap>...
// A sitemap is a saved sitemap XML file (the page, product, category and brand sitemaps of the live
// site, e.g. saved by hand or by tools/live-check.cjs). The CSV starts with a BOM so that Excel reads
// it as UTF-8.
'use strict';
const fs = require('fs');

const [bankPath, outCsv, outJson, outTable, ...sitemaps] = process.argv.slice(2);
if (!bankPath || !outCsv || !outJson || !outTable || sitemaps.length === 0) {
	console.error('usage: node tools/keyword-map.cjs <bank.json> <out.csv> <out-summary.json> <out-table.md> <sitemap>...');
	process.exit(2);
}

const bank = JSON.parse(fs.readFileSync(bankPath, 'utf8')).keywords;
const RELEVANT = ['commercial', 'buyer_research', 'brand'];

// Pages that exist on the live site, by decoded path.
const live = new Set();
for (const file of sitemaps) {
	const xml = fs.readFileSync(file, 'utf8');
	for (const m of xml.matchAll(/<loc>([^<]+)<\/loc>/g)) {
		const pathname = new URL(m[1].trim()).pathname;
		try {
			live.add(decodeURIComponent(pathname));
		} catch (e) {
			live.add(pathname);
		}
	}
}

const BRANDS = /(پرودو|porodo|گرین\s?لاین|گرین\s?لاين|green\s?lion|انکر|anker|ساندکور|soundcore|جی\s?بی\s?ال|jbl|سامسونگ|samsung|شیائومی|شیامی|xiaomi|لپرسو|lepresso|کرانکو|koranco|وان\s?سم|onesam|سن\s?دیسک|سندیسک|sandisk|پاورولوژی|powerology|فیلیپس|philips|اپل|apple|دپک|depak)/i;
const MODEL = /([a-z]+[\s-]?\d+[a-z0-9-]*|\d+[a-z]+[a-z0-9-]*)/i;
const QUESTION = /(چیست|چیه|چی\s?هست|چطور|چگونه|کدام|کدوم|بهترین|تفاوت|فرق|چند\s|چندتا|چرا|آیا|راهنمای|مقایسه|خوبه|بهتره|بخریم|انتخاب|نحوه|روش|طرز)/;

function classify(phrase) {
	if (MODEL.test(phrase) && !/^\d+\s/.test(phrase)) {
		return 'model';
	}
	if (BRANDS.test(phrase)) {
		return 'brand';
	}
	if (QUESTION.test(phrase)) {
		return 'question';
	}
	return phrase.trim().split(/\s+/).length <= 3 ? 'head' : 'longtail';
}

const rows = [];
const onSiteDates = {};
for (const k of Object.values(bank)) {
	if (!RELEVANT.includes(k.intent)) {
		continue;
	}
	const target = k.target_page || '';
	if (k.on_site && k.on_site.as_of) {
		onSiteDates[k.on_site.as_of] = (onSiteDates[k.on_site.as_of] || 0) + 1;
	}
	rows.push({
		phrase: k.phrase,
		service: k.service || '',
		intent: k.intent,
		cls: classify(k.phrase),
		target,
		target_live: target ? (live.has(target) || live.has(target.replace(/\/$/, '')) ? 'yes' : 'no') : '',
		priority: k.priority || 0,
		on_site: k.on_site && k.on_site.present ? 'yes' : 'no',
		status: k.status || '',
	});
}
rows.sort((a, b) => (a.service < b.service ? -1 : a.service > b.service ? 1 : b.priority - a.priority));

const esc = (v) => '"' + String(v).replace(/"/g, '""') + '"';
const header = ['phrase', 'product_line', 'intent', 'class', 'target_page', 'target_live', 'priority', 'words_on_site', 'bank_status'];
const csv = '﻿' + header.join(',') + '\n' + rows.map((r) => [r.phrase, r.service, r.intent, r.cls, r.target, r.target_live, r.priority, r.on_site, r.status].map(esc).join(',')).join('\n') + '\n';
fs.writeFileSync(outCsv, csv);

const by = {};
for (const r of rows) {
	const s = (by[r.service] = by[r.service] || { service: r.service, target: r.target, target_live: r.target_live, total: 0, on_site: 0, cls: {}, top: {} });
	s.total++;
	if (r.on_site === 'yes') {
		s.on_site++;
	}
	s.cls[r.cls] = (s.cls[r.cls] || 0) + 1;
	(s.top[r.cls] = s.top[r.cls] || []).push(r);
}
const summary = Object.values(by).sort((a, b) => b.total - a.total).map((s) => {
	const top = {};
	for (const [c, list] of Object.entries(s.top)) {
		top[c] = list.sort((a, b) => b.priority - a.priority).slice(0, 6).map((r) => r.phrase);
	}
	return { service: s.service, target: s.target, target_live: s.target_live, total: s.total, on_site: s.on_site, cls: s.cls, top };
});
const totals = rows.reduce((m, r) => ((m[r.cls] = (m[r.cls] || 0) + 1), m), {});
fs.writeFileSync(outJson, JSON.stringify({ rows: rows.length, live_pages: live.size, totals, on_site_as_of: onSiteDates, summary }, null, 1) + '\n');

// Per product line, as a Persian markdown table.
const fa = (n) => String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
const NAMES = {
	airpods: 'هندزفری و ایرپاد', gift: 'هدیه روز مادر', shaver: 'ماشین اصلاح', powerbank: 'پاوربانک', 'car-charger': 'شارژر فندکی',
	massage: 'ماساژور', speaker: 'اسپیکر', headphone: 'هدفون', smartwatch: 'ساعت هوشمند', flash: 'فلش مموری', jump: 'جامپ استارتر و جت فن',
	greenlion: 'برند گرین لاین', glasses: 'عینک هوشمند', holder: 'پایه نگهدارنده', charger: 'شارژر و فست شارژ', cable: 'کابل شارژ', popcorn: 'پاپ کورن ساز',
	'gift-father': 'هدیه روز پدر', 'power-strip': 'محافظ برق و چندراهی', band: 'مچ‌بند هوشمند', 'gift-yalda': 'هدیه شب یلدا', home: 'صفحهٔ اول', bidet: 'خودشور شارژی',
	handsfree: 'هندزفری سیمی', axe: 'تبر چندکاره', porodo: 'برند پرودو', lepresso: 'برند لپرسو', shovel: 'بیل چندکاره', 'air-pump': 'پمپ باد', anker: 'برند انکر',
	'mobile-accessories': 'لوازم جانبی موبایل', powerology: 'برند پاورولوژی', 'gift-birthday': 'کادو تولد',
};
const lines = [
	'| خط کالا | عبارت | مدل دقیق | برند | پرسش | عام کوتاه | بلندتر | واژه‌ها در سایت | صفحهٔ هدف | نمونهٔ پرسش |',
	'|---|---|---|---|---|---|---|---|---|---|',
];
for (const x of summary.filter((s) => s.service)) {
	const c = x.cls;
	const q = (x.top.question || [])[0] || '—';
	lines.push(`| ${NAMES[x.service] || x.service} | ${fa(x.total)} | ${fa(c.model || 0)} | ${fa(c.brand || 0)} | ${fa(c.question || 0)} | ${fa(c.head || 0)} | ${fa(c.longtail || 0)} | ${fa(Math.round((100 * x.on_site) / x.total))}٪ | \`${x.target}\` | ${q} |`);
}
fs.writeFileSync(outTable, lines.join('\n') + '\n');

console.log('rows', rows.length, 'live pages', live.size, 'classes', JSON.stringify(totals));
console.log('words_on_site dates', JSON.stringify(onSiteDates));
const notLive = summary.filter((s) => s.service && s.target_live !== 'yes');
console.log('targets not live:', notLive.map((s) => s.service + ' ' + s.target).join(' | ') || 'none');
const noLine = rows.filter((r) => !r.service);
console.log('phrases without a product line:', noLine.length, noLine.map((r) => r.phrase).join(' | '));
