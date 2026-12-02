// Read-only health check of the live site for the daily SEO run (ops/SCAN_CHECKLIST.md, phase 1
// steps 1, 4 and the delivery check). One request every 6 seconds; nothing is written to the site.
//
//   node tools/live-check.cjs [outdir]
//
// Prints: where the requests leave from, the theme version, the home page with a browser, Googlebot
// and Facebook user agent (status, title, robots, anti-bot markers), the verification tags on the
// home page, robots.txt, and per sitemap the number of URLs, how many carry <lastmod> and the most
// common dates. With [outdir] every response body is saved there.
// Timing from a machine behind a VPN is not representative; use PageSpeed Insights for speed.
'use strict';
const fs = require('fs');
const path = require('path');

const SITE = 'https://gadgetim.ir';
const out = process.argv[2] || '';
const UA = {
	chrome: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
	googlebot: 'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
	facebook: 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
};
const ANTIBOT = /(cf-chl|challenge-platform|just a moment|checking your browser|لحظه‌ای صبر|لطفا صبر|arvancloud|ddos-guard|captcha|sucuri)/i;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const pick = (html, re) => {
	const m = html.match(re);
	return m ? m[1].trim() : '';
};

async function get(name, url, ua = 'chrome') {
	const t0 = Date.now();
	try {
		const res = await fetch(url, { headers: { 'User-Agent': UA[ua], 'Accept-Language': 'fa-IR,fa;q=0.9' }, redirect: 'manual', signal: AbortSignal.timeout(30000) });
		const body = await res.text();
		if (out) fs.writeFileSync(path.join(out, name + '.txt'), body);
		return { status: res.status, ms: Date.now() - t0, body };
	} catch (e) {
		return { status: 0, ms: Date.now() - t0, body: '', error: String((e && e.cause && e.cause.code) || e) };
	} finally {
		await wait(6000);
	}
}

function sitemapSummary(xml) {
	const urls = (xml.match(/<url>/g) || []).length;
	const dates = (xml.match(/<lastmod>[^<]*<\/lastmod>/g) || []).map((d) => d.replace(/<[^>]*>/g, '').slice(0, 16));
	const count = {};
	for (const d of dates) count[d] = (count[d] || 0) + 1;
	const top = Object.entries(count).sort((a, b) => b[1] - a[1]).slice(0, 3).map(([d, n]) => `${n}× ${d}`).join(', ');
	return `urls=${urls} lastmod=${dates.length}${top ? ' (' + top + ')' : ''}`;
}

(async () => {
	const trace = await get('ip-trace', 'https://www.cloudflare.com/cdn-cgi/trace');
	console.log('exit:', pick(trace.body, /loc=([A-Z]{2})/), pick(trace.body, /colo=([A-Z]{3})/));

	const style = await get('style', SITE + '/wp-content/themes/gadgetim/style.css');
	console.log('theme version:', pick(style.body, /Version:\s*([0-9.]+)/) || `? (${style.status})`);

	for (const ua of ['chrome', 'googlebot', 'facebook']) {
		const r = await get('home-' + ua, SITE + '/', ua);
		const marker = (r.body.match(ANTIBOT) || [])[0] || '';
		console.log(`home ${ua}: ${r.status || r.error} ${r.ms}ms title="${pick(r.body, /<title[^>]*>([^<]*)<\/title>/i)}" robots="${pick(r.body, /<meta[^>]+name=["']robots["'][^>]+content=["']([^"']+)/i)}"${marker ? ' ANTIBOT=' + marker : ''}`);
		if ('chrome' === ua) {
			const g = pick(r.body, /<meta name="google-site-verification" content="([^"]+)"/);
			const b = pick(r.body, /<meta name="msvalidate\.01" content="([^"]+)"/);
			console.log('verification tags:', g ? 'google ✔' : 'google ✘', b ? 'bing ✔' : 'bing ✘');
		}
	}

	const robots = await get('robots', SITE + '/robots.txt');
	console.log(`robots.txt: ${robots.status}, ${robots.body.split('\n').filter((l) => /^(Dis)?allow:/i.test(l)).length} rules, sitemaps: ${(robots.body.match(/^Sitemap:/gim) || []).length}`);

	const index = await get('sitemap-index', SITE + '/wp-sitemap.xml');
	const maps = (index.body.match(/<loc>[^<]*<\/loc>/g) || []).map((l) => l.replace(/<[^>]*>/g, ''));
	for (const map of maps) {
		const r = await get('sm-' + path.basename(map, '.xml'), map);
		console.log(`${path.basename(map)}: ${r.status} ${sitemapSummary(r.body)}`);
	}
})();
