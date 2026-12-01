#!/usr/bin/env node
// POS print agent — runs on the till's computer, next to the browser (pos-domain → areas/offline-devices.md).
// The register (a web page) can't talk to a receipt printer or cash drawer itself, so it sends plain receipt
// text here; this agent wraps it in ESC/POS commands and writes them to the printer.
//
//   PRINTER=192.168.1.50:9100 node print-agent.mjs      network printer (raw TCP, port 9100)
//   PRINTER=/dev/usb/lp0 node print-agent.mjs           USB printer device (Linux); on Windows share it and use \\\\host\\name
//   PRINTER=stdout node print-agent.mjs                 test: bytes go to the console
// Optional: PORT (9120), ORIGINS (comma-separated web origins allowed to print; default http://localhost:5210),
// CODEPAGE_PESO (text to print for ₱, default "P").
//
// HTTP API (127.0.0.1 only):
//   GET  /status                       → { ok, printer, version }
//   POST /print  { text, cut?, drawer? } → prints the text (lines of the paper width), cuts, opens the drawer
//   POST /drawer                       → opens the cash drawer (pin 2)
// No dependencies: Node 18+.

import http from 'node:http';
import net from 'node:net';
import fs from 'node:fs';

const VERSION = '1.0.0';
const PORT = Number(process.env.PORT || 9120);
const PRINTER = process.env.PRINTER || 'stdout';
const ORIGINS = (process.env.ORIGINS || 'http://localhost:5210').split(',').map((s) => s.trim()).filter(Boolean);
const PESO = process.env.CODEPAGE_PESO || 'P';

const ESC = 0x1b;
const GS = 0x1d;
const INIT = Buffer.from([ESC, 0x40]);                         // ESC @  reset
const CUT = Buffer.from([GS, 0x56, 0x42, 0x03]);              // GS V B 3  feed 3 lines, partial cut
const DRAWER = Buffer.from([ESC, 0x70, 0x00, 0x19, 0xfa]);    // ESC p 0 25 250  kick pin 2
const BOLD_ON = Buffer.from([ESC, 0x45, 0x01]);
const BOLD_OFF = Buffer.from([ESC, 0x45, 0x00]);

// receipt text → bytes the printer understands (ASCII; ₱ and other non-ASCII replaced). A line starting with
// "**" prints bold (the register marks the total and headings that way).
export const encode = (text, { cut = true, drawer = false } = {}) => {
  const lines = String(text ?? '').replace(/\r/g, '').split('\n');
  const parts = [INIT];
  for (const raw of lines) {
    const bold = raw.startsWith('**');
    const line = (bold ? raw.slice(2) : raw).replace(/₱/g, PESO).normalize('NFKD').replace(/[^\x20-\x7e]/g, '');
    if (bold) parts.push(BOLD_ON);
    parts.push(Buffer.from(`${line}\n`, 'ascii'));
    if (bold) parts.push(BOLD_OFF);
  }
  if (cut) parts.push(CUT);
  if (drawer) parts.push(DRAWER);
  return Buffer.concat(parts);
};

const send = (bytes) => new Promise((resolve, reject) => {
  if (PRINTER === 'stdout') {
    process.stdout.write(bytes);
    resolve();
  } else if (/^[\w.-]+:\d+$/.test(PRINTER)) {
    const [host, port] = PRINTER.split(':');
    const socket = net.createConnection({ host, port: Number(port), timeout: 5000 }, () => socket.end(bytes));
    socket.on('close', (hadError) => (hadError ? null : resolve()));
    socket.on('timeout', () => { socket.destroy(); reject(new Error(`Printer ${PRINTER} did not answer`)); });
    socket.on('error', reject);
  } else {
    fs.writeFile(PRINTER, bytes, (err) => (err ? reject(err) : resolve()));
  }
});

const readJson = (req) => new Promise((resolve, reject) => {
  let body = '';
  req.on('data', (c) => { body += c; if (body.length > 1_000_000) req.destroy(); });
  req.on('end', () => { try { resolve(body ? JSON.parse(body) : {}); } catch { reject(new Error('Bad JSON')); } });
});

export const server = http.createServer(async (req, res) => {
  const origin = req.headers.origin;
  const allowed = origin && ORIGINS.includes(origin);
  const headers = { 'Content-Type': 'application/json' };
  if (allowed) {
    Object.assign(headers, {
      'Access-Control-Allow-Origin': origin, 'Vary': 'Origin',
      'Access-Control-Allow-Methods': 'GET, POST, OPTIONS', 'Access-Control-Allow-Headers': 'Content-Type',
      'Access-Control-Allow-Private-Network': 'true',   // Chrome: a public page asking a local service
    });
  }
  const reply = (status, data) => { res.writeHead(status, headers); res.end(JSON.stringify(data)); };

  if (origin && !allowed) return reply(403, { message: `Origin ${origin} may not print (set ORIGINS).` });
  if (req.method === 'OPTIONS') return reply(204, {});
  try {
    if (req.method === 'GET' && req.url === '/status') return reply(200, { ok: true, printer: PRINTER, version: VERSION });
    if (req.method === 'POST' && req.url === '/print') {
      const { text, cut = true, drawer = false } = await readJson(req);
      if (typeof text !== 'string' || !text.trim()) return reply(422, { message: 'Nothing to print.' });
      await send(encode(text, { cut, drawer }));
      return reply(200, { ok: true });
    }
    if (req.method === 'POST' && req.url === '/drawer') {
      await send(Buffer.concat([INIT, DRAWER]));
      return reply(200, { ok: true });
    }
    return reply(404, { message: 'Not found.' });
  } catch (error) {
    return reply(502, { message: error.message });
  }
});

if (process.argv[1] && import.meta.url.endsWith(process.argv[1].split('/').pop())) {
  server.listen(PORT, '127.0.0.1', () => console.error(`POS print agent ${VERSION} on http://127.0.0.1:${PORT} → ${PRINTER} (origins: ${ORIGINS.join(', ')})`));
}
