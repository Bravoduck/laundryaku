const test = require('node:test');
const assert = require('node:assert/strict');
const http = require('node:http');
const { createHmac } = require('node:crypto');
const { createInboxRealtime, verifyTicket } = require('../realtime');

const token = 'test-realtime-secret';
const origin = 'http://127.0.0.1:8011';
function ticket(overrides = {}) {
  const payload = Buffer.from(JSON.stringify({ aud: 'whatsapp-inbox', sub: 1, origin,
    exp: Math.floor(Date.now() / 1000) + 300, ...overrides })).toString('base64url');
  return `${payload}.${createHmac('sha256', token).update(payload).digest('hex')}`;
}

test('tickets reject tampering, expired claims, wrong origin and wrong audience', () => {
  assert.equal(verifyTicket(ticket(), token, origin).sub, 1);
  assert.equal(verifyTicket(`${ticket()}x`, token, origin), null);
  assert.equal(verifyTicket(ticket(), 'other-secret', origin), null);
  assert.equal(verifyTicket(ticket(), token, 'http://evil.test'), null);
  assert.equal(verifyTicket(ticket({ exp: 1 }), token, origin), null);
  assert.equal(verifyTicket(ticket({ exp: Math.floor(Date.now() / 1000) + 601 }), token, origin), null);
  assert.equal(verifyTicket(ticket({ aud: 'send-message' }), token, origin), null);
  assert.equal(verifyTicket(ticket({ sub: 0 }), token, origin), null);
  assert.equal(verifyTicket(ticket(), token, undefined, Date.now(), '127.0.0.1:8011').sub, 1);
  assert.equal(verifyTicket(ticket(), token, undefined, Date.now(), 'evil.test'), null);
});

test('SSE sends immediate signals with no message data and enforces authentication', async t => {
  const realtime = createInboxRealtime({ token });
  const server = http.createServer((req, res) => {
    if (!realtime.handle(req, res)) { res.writeHead(404); res.end(); }
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const base = `http://127.0.0.1:${server.address().port}`;
  const controller = new AbortController();
  t.after(async () => { controller.abort(); realtime.close(); server.closeAllConnections(); await new Promise(resolve => server.close(resolve)); });
  assert.equal((await fetch(`${base}/inbox/stream?ticket=bad`, { headers: { Origin: origin } })).status, 401);
  assert.equal((await fetch(`${base}/inbox/notify`, { method: 'POST' })).status, 401);
  const response = await fetch(`${base}/inbox/stream?ticket=${ticket()}`, {
    headers: { Origin: origin }, signal: controller.signal,
  });
  assert.equal(response.headers.get('access-control-allow-origin'), origin);
  assert.equal(response.headers.get('content-type'), 'text/event-stream');
  const reader = response.body.getReader();
  assert.match(Buffer.from((await reader.read()).value).toString(), /event: ready/);
  const start = Date.now();
  assert.equal((await fetch(`${base}/inbox/notify`, { method: 'POST', headers: { Authorization: `Bearer ${token}` } })).status, 204);
  const data = Buffer.from((await reader.read()).value).toString();
  assert.match(data, /event: changed/);
  assert.match(data, /"type":"inbox"/);
  assert.ok(Date.now() - start < 500, 'notification is pushed without a polling interval');
  assert.doesNotMatch(data, /body|phone|secret|provider_id/);
  realtime.publish('connection');
  assert.match(Buffer.from((await reader.read()).value).toString(), /"type":"connection"/);
});
