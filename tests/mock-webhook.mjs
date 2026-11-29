#!/usr/bin/env node
/**
 * Tiny webhook receiver used in smoke tests.
 * Validates HMAC-SHA256 (query ts/sig and/or X-FTSW-* headers) and records posts.
 *
 *   SECRET=test-secret PORT=8787 node tests/mock-webhook.mjs
 *   Recorded requests: GET /_requests
 */
import http from 'node:http';
import crypto from 'node:crypto';
import { URL } from 'node:url';

const PORT = Number(process.env.PORT || 8787);
const SECRET = process.env.SECRET || 'test-secret-value';
const requests = [];

function signature(timestamp, body, secret) {
  const digest = crypto.createHmac('sha256', secret).update(`${timestamp}.${body}`).digest('hex');
  return `sha256=${digest}`;
}

function timingSafeEqualStr(a, b) {
  const ab = Buffer.from(String(a));
  const bb = Buffer.from(String(b));
  if (ab.length !== bb.length) return false;
  return crypto.timingSafeEqual(ab, bb);
}

const server = http.createServer((req, res) => {
  const url = new URL(req.url, `http://127.0.0.1:${PORT}`);

  if (req.method === 'GET' && url.pathname === '/health') {
    res.writeHead(200, { 'content-type': 'application/json' });
    res.end(JSON.stringify({ ok: true }));
    return;
  }

  if (req.method === 'GET' && url.pathname === '/_requests') {
    res.writeHead(200, { 'content-type': 'application/json' });
    res.end(JSON.stringify({ count: requests.length, requests }));
    return;
  }

  if (req.method === 'POST' && (url.pathname === '/' || url.pathname === '/hook')) {
    const chunks = [];
    req.on('data', (c) => chunks.push(c));
    req.on('end', () => {
      const body = Buffer.concat(chunks).toString('utf8');
      const ts = url.searchParams.get('ts') || req.headers['x-ftsw-timestamp'] || '';
      const sig = url.searchParams.get('sig') || req.headers['x-ftsw-signature'] || '';
      const expected = signature(ts, body, SECRET);
      const valid = ts && sig && timingSafeEqualStr(sig, expected);

      let payload = null;
      try {
        payload = JSON.parse(body);
      } catch {
        payload = null;
      }

      const record = {
        at: new Date().toISOString(),
        valid,
        ts,
        hash: payload && payload.hash,
        source: payload && payload.source,
        status: valid ? 200 : 401,
      };
      requests.push(record);

      res.writeHead(valid ? 200 : 401, { 'content-type': 'application/json' });
      res.end(JSON.stringify(valid ? { ok: true, hash: record.hash } : { ok: false, error: 'Invalid signature.' }));
    });
    return;
  }

  res.writeHead(404, { 'content-type': 'application/json' });
  res.end(JSON.stringify({ ok: false, error: 'not found' }));
});

server.listen(PORT, '127.0.0.1', () => {
  process.stderr.write(`mock-webhook listening on http://127.0.0.1:${PORT} secret=${SECRET}\n`);
});
