const test = require('node:test');
const assert = require('node:assert/strict');
const { EventEmitter } = require('node:events');
const http = require('node:http');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { createDeviceManager } = require('../device');
const { createDeviceStore } = require('../device-store');
const { createDeviceHandler } = require('../device-http');
const reasons = { loggedOut: 401, badSession: 500, multideviceMismatch: 411, connectionReplaced: 440, forbidden: 403, restartRequired: 515 };
const settle = () => new Promise(resolve => setImmediate(resolve));
function fixture(saved = {}) {
  const sockets = [], timers = new Map(), writes = [];
  let sequence = 0, clears = 0;
  const store = { read: async () => saved, hasAuth: async () => false,
    write: async value => { saved = value; writes.push(value); }, clearAuth: async () => { clears++; } };
  const device = createDeviceManager({ store, reasons, encodeQr: qr => `local:${qr}`,
    now: () => 1000, schedule: (fn, delay) => { const id = ++sequence; timers.set(id, { fn, delay }); return id; },
    cancel: id => timers.delete(id), openSocket: async () => {
      const sock = { ev: new EventEmitter(), user: { id: '6281234567890:4@s.whatsapp.net' },
        end() { this.ev.emit('connection.update', { connection: 'close' }); },
        async logout() { this.logouts = (this.logouts || 0) + 1; this.ev.emit('connection.update', { connection: 'close', lastDisconnect: { error: { output: { statusCode: 401 } } } }); },
      };
      sockets.push(sock);
      return { socket: sock, registered: false, saveCreds: async () => {} };
    } });
  return { device, sockets, timers, writes, get clears() { return clears; } };
}
const opened = sock => sock.ev.emit('connection.update', { connection: 'open' });
const closed = (sock, code) => sock.ev.emit('connection.update', { connection: 'close', lastDisconnect: { error: { output: { statusCode: code } } } });

test('phone pairing waits for the socket handshake, reuses code, expires, and never replaces a linked account', async () => {
  const f = fixture();
  const pairing = f.device.run('pair', { phone: '6281234567890' });
  await settle();
  let requests = 0;
  f.sockets[0].requestPairingCode = async phone => { assert.equal(phone, '6281234567890'); requests++; return 'AB12CD34'; };
  assert.equal(requests, 0);
  f.sockets[0].ev.emit('connection.update', { qr: 'handshake' });
  const status = await pairing;
  assert.equal(status.state, 'pairing_code'); assert.equal(status.pairing_code, 'AB12CD34'); assert.equal(status.qr, null);
  await f.device.run('pair', { phone: '6281234567890' }); assert.equal(requests, 1);
  const expiry = [...f.timers.values()].find(timer => timer.delay === 180000);
  assert.ok(expiry); expiry.fn();
  assert.equal(f.device.status().state, 'code_expired'); assert.equal(f.device.status().pairing_code, null);
  assert.equal([...f.timers.values()].some(timer => timer.delay === 2000), false);
  await f.device.run('reconnect'); opened(f.sockets[1]);
  await assert.rejects(f.device.run('pair', { phone: '6281234567890' }), error => error.message === 'pairing_requires_logout');
  assert.equal(f.device.status().state, 'connected');
  await f.device.close();
});

test('phone pairing validates input and rejects stale socket responses', async () => {
  const f = fixture();
  await assert.rejects(f.device.run('pair', { phone: '081234' }), error => error.status === 422);
  assert.equal(f.sockets.length, 0);
  await f.device.run('connect');
  const sock = f.sockets[0]; sock.ev.emit('connection.update', { qr: 'ready' });
  sock.requestPairingCode = async () => { closed(sock, 401); return 'AB12CD34'; };
  await assert.rejects(f.device.run('pair', { phone: '6281234567890' }), error => error.message === 'pairing_unavailable');
  assert.equal(f.device.status().pairing_code, null);
});

test('connect is idempotent, QR remains local, reconnect preserves auth and ignores stale events', async () => {
  const f = fixture();
  await f.device.initialize(); assert.equal(f.sockets.length, 0);
  await f.device.run('connect'); await f.device.run('connect'); assert.equal(f.sockets.length, 1);
  f.sockets[0].ev.emit('connection.update', { qr: 'test-qr' }); assert.equal(f.device.status().qr, 'local:test-qr');
  opened(f.sockets[0]); assert.equal(f.device.connected, true);
  await f.device.run('reconnect'); assert.equal(f.clears, 0); assert.equal(f.sockets.length, 2);
  opened(f.sockets[0]); assert.equal(f.device.status().state, 'connecting');
  opened(f.sockets[1]); assert.equal(f.device.status().phone, '6281234567890');
  await f.device.close();
});
test('network recovery has one bounded backoff timer and keeps saved sessions', async () => {
  const f = fixture(); await f.device.run('connect'); opened(f.sockets[0]);
  closed(f.sockets[0], 408); closed(f.sockets[0], 408);
  opened(f.sockets[0]); assert.equal(f.device.connected, false);
  assert.equal(f.timers.size, 1); assert.equal(f.device.status().retry_at, 3000);
  const timer = [...f.timers.values()][0]; f.timers.clear(); timer.fn(); await settle();
  assert.equal(f.sockets.length, 2); assert.equal(f.clears, 0);
  await f.device.close();
});
test('intentional logout revokes once, clears auth and survives restart without automatic pairing', async () => {
  const f = fixture(); await f.device.run('connect'); opened(f.sockets[0]);
  await f.device.run('logout'); assert.equal(f.sockets[0].logouts, 1);
  assert.equal(f.clears, 1); assert.equal(f.device.status().state, 'logged_out'); assert.equal(f.timers.size, 0);
  const restarted = fixture(f.writes.at(-1)); await restarted.device.initialize(); assert.equal(restarted.sockets.length, 0);
  await restarted.device.run('connect'); assert.equal(restarted.sockets.length, 1); await restarted.device.close();
});
test('remote logout and invalid auth stop recovery and clean auth only when user connects again', async () => {
  for (const reason of [401, 500, 411]) {
    const f = fixture(); await f.device.run('connect'); opened(f.sockets[0]); closed(f.sockets[0], reason); await settle();
    assert.equal(f.timers.size, 0); assert.equal(f.clears, 0);
    await f.device.run('connect'); assert.equal(f.clears, 1); assert.equal(f.sockets.length, 2);
    await f.device.close();
  }
});
test('a replaced or forbidden connection never enters an aggressive reconnect loop', async () => {
  for (const code of [440, 403]) {
    const f = fixture(); await f.device.run('connect'); closed(f.sockets[0], code);
    assert.equal(f.timers.size, 0); assert.ok(['conflict', 'blocked'].includes(f.device.status().state)); await f.device.close();
  }
});
test('failed or offline logout never claims success or deletes an existing session', async () => {
  const f = fixture(); await f.device.run('connect'); opened(f.sockets[0]); closed(f.sockets[0], 408);
  await assert.rejects(f.device.run('logout'), /logout_requires_connection/); assert.equal(f.clears, 0);
  await f.device.run('reconnect'); opened(f.sockets[1]);
  f.sockets[1].logout = async () => { throw new Error('offline'); };
  await assert.rejects(f.device.run('logout'), /logout_failed/); assert.equal(f.clears, 0);
  assert.equal(f.device.status().state, 'reconnecting'); await f.device.close();
});
test('expired QR is removed and requires a fresh user action', async () => {
  const f = fixture(); await f.device.run('connect'); f.sockets[0].ev.emit('connection.update', { qr: 'expiring' });
  const timer = [...f.timers.values()][0]; f.timers.clear(); timer.fn();
  assert.equal(f.device.status().qr, null); assert.equal(f.device.status().state, 'qr_expired'); assert.equal(f.timers.size, 0);
  await f.device.run('connect'); assert.equal(f.sockets.length, 2); await f.device.close();
});
test('concurrent controls are rejected while a socket is being prepared', async () => {
  const f = fixture(); const pending = f.device.run('connect');
  await assert.rejects(f.device.run('logout'), /device_busy/); await pending; await f.device.close();
});
test('device endpoints require authentication, report media capability, POST for changes, and return conflicts', async () => {
  const f = fixture(); const handler = createDeviceHandler({ device: f.device, token: 'test-device-token', mediaProtocol: 1 });
  const server = http.createServer((req, res) => handler(req, res)); await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const base = `http://127.0.0.1:${server.address().port}`;
  try {
    assert.equal((await fetch(`${base}/inbox/device/logout`, { method: 'POST' })).status, 401);
    const headers = { Authorization: 'Bearer test-device-token' };
    assert.equal((await fetch(`${base}/inbox/device/connect`, { headers })).status, 405);
    assert.equal((await fetch(`${base}/inbox/device/connect`, { method: 'POST', headers })).status, 200);
    opened(f.sockets[0]); closed(f.sockets[0], 408);
    assert.equal((await fetch(`${base}/inbox/device/logout`, { method: 'POST', headers,
      body: JSON.stringify({ expected_phone: '6281234567890' }) })).status, 409);
    assert.equal((await fetch(`${base}/inbox/device/logout`, { method: 'POST', headers,
      body: JSON.stringify({ expected_phone: '6281111111111' }) })).status, 409);
    assert.equal((await fetch(`${base}/inbox/status`, { headers })).headers.get('cache-control'), 'no-store');
    assert.equal((await (await fetch(`${base}/inbox/status`, { headers })).json()).media_protocol, 1);
  } finally { await f.device.close(); await new Promise(resolve => server.close(resolve)); }
});
test('durable store serializes writes and auth removal preserves other gateway data', async () => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'laundry-device-'));
  try {
    const store = createDeviceStore(root); await fs.mkdir(path.join(root, 'baileys_auth'));
    await fs.writeFile(path.join(root, 'baileys_auth', 'creds.json'), '{"registered":true}');
    await fs.writeFile(path.join(root, 'keep.txt'), 'preserved'); assert.equal(await store.hasAuth(), true);
    await Promise.all([store.write({ paused: false }), store.write({ paused: true })]);
    assert.equal((await store.read()).paused, true); await store.clearAuth();
    assert.equal(await store.hasAuth(), false); assert.equal(await fs.readFile(path.join(root, 'keep.txt'), 'utf8'), 'preserved');
  } finally { await fs.rm(root, { recursive: true, force: true }); }
});
