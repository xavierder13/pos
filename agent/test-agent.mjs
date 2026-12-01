// node test-agent.mjs — starts the agent against a fake network printer and checks what it sends.
import net from 'node:net';
import assert from 'node:assert/strict';

const received = [];
const fake = net.createServer((s) => { const chunks = []; s.on('data', (c) => chunks.push(c)); s.on('end', () => received.push(Buffer.concat(chunks))); });
await new Promise((r) => fake.listen(0, '127.0.0.1', r));
process.env.PRINTER = `127.0.0.1:${fake.address().port}`;
process.env.ORIGINS = 'http://pos.test';
const { server, encode } = await import('./print-agent.mjs');
await new Promise((r) => server.listen(0, '127.0.0.1', r));
const base = `http://127.0.0.1:${server.address().port}`;

const status = await (await fetch(`${base}/status`)).json();
assert.equal(status.ok, true);

const res = await fetch(`${base}/print`, { method: 'POST', headers: { 'Content-Type': 'application/json', Origin: 'http://pos.test' },
  body: JSON.stringify({ text: '**SUKI CORNER\nTotal ₱120.00', drawer: true }) });
assert.equal(res.status, 200);
assert.equal(res.headers.get('access-control-allow-origin'), 'http://pos.test');
await new Promise((r) => setTimeout(r, 200));
const bytes = received.at(-1);
assert.deepEqual([...bytes.subarray(0, 2)], [0x1b, 0x40], 'starts with ESC @');
assert.ok(bytes.includes(Buffer.from('Total P120.00')), 'peso sign replaced');
assert.ok(bytes.includes(Buffer.from([0x1b, 0x45, 0x01])), 'bold heading');
assert.ok(bytes.includes(Buffer.from([0x1d, 0x56, 0x42, 0x03])), 'cut');
assert.deepEqual([...bytes.subarray(-5)], [0x1b, 0x70, 0x00, 0x19, 0xfa], 'drawer kick last');

const denied = await fetch(`${base}/print`, { method: 'POST', headers: { Origin: 'http://evil.test' }, body: '{"text":"x"}' });
assert.equal(denied.status, 403);
assert.equal((await fetch(`${base}/print`, { method: 'POST', body: '{}' })).status, 422);
assert.equal(encode('a', { cut: false }).length, 4);

console.log('print agent: all checks passed');
server.close(); fake.close();
