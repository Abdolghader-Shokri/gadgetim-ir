// Read-only timing of live pages: DNS, TCP, TLS, first byte, total, one fresh connection per request.
// Requests are sequential and at least GAP ms apart (site rule: about 6 s).
// Usage: node ttfb.cjs <urls.txt> <out.json> [rounds]
// urls.txt: one path or full URL per line; "#" lines are skipped.
'use strict';
const fs = require('fs');
const https = require('https');
const { performance } = require('perf_hooks');

const BASE = 'https://gadgetim.ir';
const GAP = 6000;
const [, , listFile, outFile, roundsArg] = process.argv;
const rounds = parseInt(roundsArg || '1', 10);
const items = fs.readFileSync(listFile, 'utf8').split(/\r?\n/).map(s => s.trim()).filter(s => s && !s.startsWith('#'));

function toUrl(p) {
  const u = p.startsWith('http') ? new URL(p) : new URL(BASE + p);
  return u.href; // WHATWG URL percent-encodes the Persian path
}

function timeOne(href) {
  return new Promise(resolve => {
    const t = { start: performance.now() };
    const req = https.request(href, {
      method: 'GET',
      agent: false,
      headers: {
        'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        'Accept': 'text/html,application/xhtml+xml',
        'Accept-Encoding': 'gzip',
      },
      timeout: 30000,
    }, res => {
      t.headers = performance.now();
      let bytes = 0;
      res.on('data', d => { bytes += d.length; });
      res.on('end', () => {
        t.end = performance.now();
        resolve({
          url: href, status: res.statusCode,
          dns: t.lookup ? +(t.lookup - t.start).toFixed(0) : null,
          tcp: t.connect ? +(t.connect - (t.lookup || t.start)).toFixed(0) : null,
          tls: t.secure ? +(t.secure - t.connect).toFixed(0) : null,
          wait: +(t.headers - (t.secure || t.connect || t.start)).toFixed(0),
          ttfb: +(t.headers - t.start).toFixed(0),
          total: +(t.end - t.start).toFixed(0),
          gzBytes: bytes,
          lsc: res.headers['x-litespeed-cache'] || '',
          server: res.headers['server'] || '',
        });
      });
    });
    req.on('socket', s => {
      s.on('lookup', () => { t.lookup = performance.now(); });
      s.on('connect', () => { t.connect = performance.now(); });
      s.on('secureConnect', () => { t.secure = performance.now(); });
    });
    req.on('timeout', () => { req.destroy(new Error('timeout')); });
    req.on('error', e => resolve({ url: href, error: String(e.message || e) }));
    req.end();
  });
}

(async () => {
  const out = [];
  let last = 0;
  for (let r = 0; r < rounds; r++) {
    for (const p of items) {
      const wait = last + GAP - Date.now();
      if (wait > 0) await new Promise(ok => setTimeout(ok, wait));
      last = Date.now();
      const res = await timeOne(toUrl(p));
      res.path = p; res.round = r + 1; res.at = new Date().toISOString();
      out.push(res);
      console.log([res.round, res.status || res.error, 'wait=' + res.wait, 'ttfb=' + res.ttfb, 'total=' + res.total, p].join('\t'));
    }
  }
  fs.writeFileSync(outFile, JSON.stringify(out, null, 1));
})();
