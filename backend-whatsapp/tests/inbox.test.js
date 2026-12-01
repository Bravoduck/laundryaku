const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { qrDataUrl, describeMessage, createSendOnce, createInboxBridge } = require('../inbox');

test('QR renders locally with a quiet border and without a remote image service', () => {
  const data = qrDataUrl('test-only-pairing-value');
  assert.ok(data.startsWith('data:image/svg+xml;base64,'));
  const svg = Buffer.from(data.split(',')[1], 'base64').toString();
  assert.ok(svg.includes('shape-rendering="crispEdges"'));
  assert.ok(!svg.includes('test-only-pairing-value'));
});

test('concurrent requests with one client id send once and reject changed payload', async () => {
  const sendOnce = createSendOnce();
  let calls = 0;
  const send = async () => { calls++; return { key: { id: 'WA-SENT' } }; };
  const results = await Promise.all([sendOnce('id', { text: 'Halo' }, send), sendOnce('id', { text: 'Halo' }, send)]);
  assert.equal(calls, 1);
  assert.deepEqual(results[0], results[1]);
  await assert.rejects(sendOnce('id', { text: 'Changed' }, send), /client_id_conflict/);
});

test('ambiguous send failure retains its request id to prevent duplicate delivery', async () => {
  const sendOnce = createSendOnce();
  let calls = 0;
  const send = () => { calls++; throw new Error('connection lost'); };
  await assert.rejects(sendOnce('id', { text: 'Halo' }, send));
  await assert.rejects(sendOnce('id', { text: 'Halo' }, send));
  assert.equal(calls, 1);
});

test('failed inbox sync queues messages durably and suppresses bot until synced', async () => {
  const directory = await fs.mkdtemp(path.join(os.tmpdir(), 'laundryaku-inbox-test-'));
  const queuePath = path.join(directory, 'events.json');
  let offline = true;
  const axios = { post: async () => { if (offline) throw new Error('offline'); return { data: { should_reply: true } }; }, get: async () => ({ data: { should_reply: false } }) };
  const bridge = createInboxBridge({ axios, chatbotUrl: 'http://qa/api/chatbot/reply', token: 'test', queuePath });
  try {
    assert.equal((await bridge.event({ type: 'message', provider_id: 'id' })).should_reply, false);
    assert.equal(JSON.parse(await fs.readFile(queuePath, 'utf8')).length, 1);
    assert.equal(await bridge.shouldReply('6281234567890'), false);
    offline = false;
    await bridge.flush();
    assert.equal(JSON.parse(await fs.readFile(queuePath, 'utf8')).length, 0);
  } finally { bridge.close(); await fs.rm(directory, { recursive: true }); }
});

test('media descriptions retain captions and distinguish voice notes from audio files', () => {
  assert.equal(describeMessage({ audioMessage: {} }, '').kind, 'audio');
  assert.equal(describeMessage({ imageMessage: {} }, '').body, 'Foto');
  assert.equal(describeMessage({ imageMessage: {} }, 'Bukti pembayaran').body, 'Bukti pembayaran');
  assert.equal(describeMessage({ audioMessage: { ptt: true } }, '').body, 'Pesan suara');
  assert.equal(describeMessage({ audioMessage: {} }, '').body, 'Audio');
});

test('offline bridge replaces pending media with its ready event instead of losing the attachment', async () => {
  const directory = await fs.mkdtemp(path.join(os.tmpdir(), 'laundryaku-media-bridge-'));
  const queuePath = path.join(directory, 'events.json');
  const received = []; let offline = true;
  const bridge = createInboxBridge({ chatbotUrl: 'http://qa/api/chatbot/reply', token: 'qa', queuePath,
    axios: { post: async (url, event) => { if (offline) throw new Error('offline'); received.push(event); return { data: { should_reply: false } }; } } });
  try {
    await bridge.event({ type:'message', phone:'6281234567890', provider_id:'VOICE', media:{state:'pending'} });
    await bridge.event({ type:'message', phone:'6281234567890', provider_id:'VOICE', media:{state:'ready'} });
    const queue = JSON.parse(await fs.readFile(queuePath,'utf8'));
    assert.equal(queue.length,1); assert.equal(queue[0].media.state,'ready');
    offline = false; await bridge.flush(); assert.equal(received[0].media.state,'ready');
  } finally { bridge.close(); await fs.rm(directory,{recursive:true}); }
});

test('automation guard checks the message and takeover version and suppresses replies on network failure', async () => {
  let received;
  let offline = false;
  const bridge = createInboxBridge({ enabled: true, chatbotUrl: 'http://qa/api/chatbot/reply', token: 'qa',
    axios: { get: async (url, options) => { received = { url, options }; if (offline) throw new Error('offline'); return { data: { should_reply: true } }; } } });
  try {
    assert.equal(await bridge.shouldReply('6281234567890', 42, 7), true);
    assert.deepEqual(received.options.params, { phone: '6281234567890', message_id: 42, automation_version: 7 });
    offline = true;
    assert.equal(await bridge.shouldReply('6281234567890', 42, 7), false);
  } finally { bridge.close(); }
});

test('bot delivery uses the coordinated endpoint and never falls back to another send after timeout', async () => {
  let request;
  let offline = false;
  const bridge = createInboxBridge({ chatbotUrl: 'http://qa/api/chatbot/reply', token: 'qa',
    axios: { post: async (url, payload) => { request = { url, payload }; if (offline) throw new Error('timeout'); return { data: { handled: true, sent: true } }; } } });
  try {
    assert.deepEqual(await bridge.deliver('6281234567890', 'Halo', 12, 3), { handled: true, sent: true });
    assert.equal(request.url, 'http://qa/api/whatsapp/inbox/automation/send');
    assert.deepEqual(request.payload, { phone: '6281234567890', body: 'Halo', message_id: 12, automation_version: 3 });
    offline = true;
    assert.deepEqual(await bridge.deliver('6281234567890', 'Halo', 12, 3), { handled: true, sent: false });
    assert.deepEqual(await bridge.deliver('6281234567890', 'Halo'), { handled: false });
  } finally { bridge.close(); }
});
