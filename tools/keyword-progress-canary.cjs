#!/usr/bin/env node
// Canary test for tools/keyword-progress.cjs: known inputs, known answers. Exits 1 on any mismatch.
//
// Usage: node tools/keyword-progress-canary.cjs [path/to/keyword-progress.cjs] [work-dir]
// Defaults: the tool next to this file, and a fresh folder in the OS temp directory.
// A copy of the tool without the Arabic-yeh normalisation must fail this canary (one FAIL line).
'use strict';
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

const tool = process.argv[2] || path.join(__dirname, 'keyword-progress.cjs');
const workDir = process.argv[3] || fs.mkdtempSync(path.join(os.tmpdir(), 'kp-canary-'));
fs.mkdirSync(workDir, { recursive: true });
const p = (f) => path.join(workDir, f);

fs.writeFileSync(p('map.csv'), [
  'phrase,product_line,intent,class,target_page,target_live,priority,words_on_site,bank_status',
  '"هدفون بلوتوثی","headphone","commercial","head","/product-category/هدفون/","yes","5","yes","tracked"',
  '"شارژر فندکی سامسونگ","car-charger","commercial","model","/product-category/شارژر-فندکی/","yes","3","no","new"',
  '"گرین لاین","greenlion","brand","brand","/برند/green-lion/","yes","4","yes","tracked"',
  '"کادو شب یلدا برای داماد","gift-yalda","commercial","longtail","/هدیه-شب-یلدا/","yes","2","no","new"',
  '',
].join('\n'));

fs.writeFileSync(p('queries.csv'), [
  'query,clicks,impressions,ctr,position',
  '"هدفون‌بلوتوثي",1,10,10%,4.0',
  '"قیمت شارژر فندکی سامسونگ",0,4,0%,20.0',
  '"شارژر",0,2,0%,70.0',
  '"کادوی شب یلدا برای داماد",0,3,0%,80.0',
  '"onesam",0,5,0%,50.0',
  '".",0,1,0%,16.0',
  '"خودشور گرین لاین",0,2,0%,43.0',
  '',
].join('\n'));

fs.writeFileSync(p('pages.csv'), [
  'target_page,clicks,impressions,position,old_filter_clicks,old_filter_impressions,old_filter_position',
  '/product-category/هدفون/,1,10,5.0,0,3,9.0',
  '',
].join('\n'));

execFileSync(process.execPath, [tool, p('map.csv'), p('queries.csv'), p('pages.csv'), p('out.json')], { stdio: 'pipe' });
const out = JSON.parse(fs.readFileSync(p('out.json'), 'utf8'));
const kinds = Object.fromEntries(out.queries.map((q) => [q.query, [q.kind, q.line]]));
const expect = {
  'هدفون‌بلوتوثي': ['exact', 'headphone'],
  'قیمت شارژر فندکی سامسونگ': ['part-of', 'car-charger'],
  'شارژر': ['head', 'charger'],
  'کادوی شب یلدا برای داماد': ['exact', 'gift-yalda'],
  onesam: ['none', ''],
  '.': ['none', ''],
  'خودشور گرین لاین': ['contains', 'greenlion'],
};
let bad = 0;
for (const [q, want] of Object.entries(expect)) {
  const got = kinds[q] || ['missing', ''];
  const ok = got[0] === want[0] && got[1] === want[1];
  if (!ok) bad++;
  console.log(`${ok ? 'OK  ' : 'FAIL'} ${q} -> ${got.join('/')} (want ${want.join('/')})`);
}
const hp = out.lines.find((l) => l.line === 'headphone');
const pageOk = hp && hp.page_impressions === 10 && hp.page_clicks === 1 && hp.page_position === 5 && hp.old_filter_impressions === 3;
if (!pageOk) bad++;
console.log(`${pageOk ? 'OK  ' : 'FAIL'} headphone target page = ${hp ? [hp.page_impressions, hp.page_clicks, hp.page_position, hp.old_filter_impressions].join('/') : 'missing'} (want 10/1/5/3)`);
console.log(bad ? `canary: ${bad} failure(s)` : 'canary: all passed');
process.exit(bad ? 1 : 0);
