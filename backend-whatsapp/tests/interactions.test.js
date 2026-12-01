const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const http = require('node:http');
const { randomUUID } = require('node:crypto');
const { proto } = require('@whiskeysockets/baileys');
const { createInteractions, quoteFromMessage } = require('../interactions');
const { createSendOnce } = require('../inbox');

async function fixture(t) {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'laundry-interactions-'));
  let connected = true; let time = 100000;
  const sends = []; const subscriptions = []; const signals = [];
  const sock = { user: { id: '6281234500000:1@s.whatsapp.net' },
    presenceSubscribe: async jid => subscriptions.push(jid), sendPresenceUpdate: async () => {},
    sendMessage: async (jid, content) => { sends.push({ jid, content }); return { key: { id: 'ACTION-SENT' } }; } };
  const make = () => createInteractions({ root, token: 'qa-secret', getSocket: () => sock, connected: () => connected,
    sendOnce: createSendOnce(), publish: type => signals.push(type), now: () => time,
    encode: msg => proto.WebMessageInfo.encode(msg).finish(), decode: bytes => proto.WebMessageInfo.decode(bytes) });
  const interactions = make();
  const server = http.createServer((req, res) => interactions.handle(req, res).then(handled => { if (!handled) { res.statusCode = 404; res.end(); } }));
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const url = `http://127.0.0.1:${server.address().port}`;
  t.after(async () => {
    server.closeAllConnections(); await new Promise(resolve => server.close(resolve));
    assert.ok(path.resolve(root).startsWith(path.resolve(os.tmpdir()) + path.sep));
    await fs.rm(root, { recursive: true, force: true });
  });
  const ref = { provider_id: 'CUSTOMER-1', direction: 'inbound', body: 'Halo Kak' };
  const request = (route, method, body, token = 'qa-secret') => new Promise((resolve, reject) => {
    const req = http.request(url + route, { method, headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' } }, res => {
      let raw = ''; res.on('data', chunk => raw += chunk);
      res.on('end', () => resolve({ status: res.statusCode, json: () => JSON.parse(raw) }));
    });
    req.on('error', reject); req.end(body);
  });
  const post = (data, token = 'qa-secret') => request('/inbox/message-action', 'POST',
    JSON.stringify({ phone: '6281234567890', client_id: randomUUID(), message: ref, ...data }), token);
  const getPresence = () => request('/inbox/presence?phone=6281234567890', 'GET').then(res => res.json());
  return { root, sock, interactions, make, ref, post, getPresence, subscriptions, sends, signals,
    offline: () => { connected = false; }, tick: ms => { time += ms; } };
}

test('reaction and pin authenticate and use actual provider message keys; repeated id sends once', async t => {
  const f = await fixture(t); const client_id = randomUUID();
  assert.equal((await f.post({ action: 'react', emoji: '👍' }, 'wrong')).status, 401);
  assert.equal((await f.post({ action: 'react', emoji: '👍', client_id })).status, 200);
  assert.equal((await f.post({ action: 'react', emoji: '👍', client_id })).status, 200);
  assert.equal(f.sends.length, 1);
  assert.deepEqual(f.sends[0].content.react.key, { id: 'CUSTOMER-1', remoteJid: '6281234567890@s.whatsapp.net', fromMe: false });
  assert.equal((await f.post({ action: 'pin' })).status, 200);
  assert.equal(f.sends[1].content.type, 1); assert.equal(f.sends[1].content.time, 604800);
  assert.equal((await f.post({ action: 'unpin' })).status, 200); assert.equal(f.sends[2].content.type, 2);
});

test('invalid emoji, inbound revocation and unverified cross-contact keys are rejected', async t => {
  const f = await fixture(t);
  assert.equal((await f.post({ action: 'react', emoji: 'invalid' })).status, 422);
  assert.equal((await f.post({ action: 'delete' })).status, 422);
  assert.equal((await f.post({ action: 'pin', message: { ...f.ref, key: { id: f.ref.provider_id, remoteJid: '6289999999999@s.whatsapp.net' } } })).status, 422);
  assert.equal(f.sends.length, 0);
  assert.equal((await f.post({ action: 'react', emoji: '' })).status, 200);
  assert.equal(f.sends[0].content.react.text, '');
});

test('quoted image context and LID keys survive gateway restart', async t => {
  const f = await fixture(t);
  const message = { key: { id: f.ref.provider_id, remoteJid: '1234567890@lid', fromMe: false },
    message: { imageMessage: { caption: 'Bukti pembayaran', mimetype: 'image/jpeg', mediaKey: Buffer.from('image-context') } } };
  await f.interactions.remember('6281234567890', message);
  const recovered = await f.make().quoted('6281234567890', f.ref);
  assert.equal(recovered.key.remoteJid, '1234567890@lid');
  assert.equal(recovered.message.imageMessage.caption, 'Bukti pembayaran');
  assert.deepEqual(Buffer.from(recovered.message.imageMessage.mediaKey), Buffer.from('image-context'));
  assert.equal((await f.post({ action: 'react', emoji: '❤️' })).status, 200);
  assert.equal(f.sends[0].content.react.key.remoteJid, '1234567890@lid');
});

test('presence subscribes without blocking, follows real customer events, expires and clears offline', async t => {
  const f = await fixture(t);
  assert.equal((await f.getPresence()).state, 'unknown');
  await f.interactions.updatePresence(f.sock, { id: '6281234567890@s.whatsapp.net', presences: { '6281234567890@s.whatsapp.net': { lastKnownPresence: 'available' } } });
  assert.equal((await f.getPresence()).state, 'online');
  await f.interactions.updatePresence(f.sock, { id: '6281234567890@s.whatsapp.net', presences: { '6281234567890@s.whatsapp.net': { lastKnownPresence: 'composing' } } });
  assert.equal((await f.getPresence()).state, 'typing');
  assert.equal(f.subscriptions.length, 1);
  f.tick(11000); assert.equal((await f.getPresence()).state, 'unknown');
  assert.ok(f.signals.every(signal => signal === 'presence'));
  f.offline(); assert.equal((await f.getPresence()).state, 'unknown');
});

test('quote extraction recognizes text and media replies without exposing message encryption fields', () => {
  assert.equal(quoteFromMessage({ conversation: 'Hello' }), null);
  const result = quoteFromMessage({ extendedTextMessage: { text: 'Ini yang tadi', contextInfo: { stanzaId: 'FIRST', quotedMessage: { audioMessage: { mediaKey: Buffer.from('private') } } } } });
  assert.deepEqual(result, { provider_id: 'FIRST', body: 'Pesan suara', name: 'Pesan yang dibalas', kind: 'audio' });
});
