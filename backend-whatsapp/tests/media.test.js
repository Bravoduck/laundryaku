const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const http = require('node:http');
const { Readable } = require('node:stream');
const { randomUUID } = require('node:crypto');
const { mediaDescriptor, createMediaGateway, writeLimited } = require('../media');
const { createSendOnce } = require('../inbox');

function wav() {
  const pcm = Buffer.alloc(48000 * 2);
  for (let i = 0; i < 48000; i++) pcm.writeInt16LE(Math.round(Math.sin(i / 48000 * 440 * 2 * Math.PI) * 1000), i * 2);
  const h = Buffer.alloc(44); h.write('RIFF'); h.writeUInt32LE(36 + pcm.length, 4); h.write('WAVEfmt ', 8);
  h.writeUInt32LE(16, 16); h.writeUInt16LE(1, 20); h.writeUInt16LE(1, 22); h.writeUInt32LE(48000, 24);
  h.writeUInt32LE(96000, 28); h.writeUInt16LE(2, 32); h.writeUInt16LE(16, 34); h.write('data', 36); h.writeUInt32LE(pcm.length, 40);
  return Buffer.concat([h, pcm]);
}

test('inbound capture stores original bytes and survives restart without downloading again', async () => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'laundryaku-media-'));
  let calls = 0;
  const original = Buffer.from('unmodified-media-data');
  const descriptor = mediaDescriptor({ imageMessage: { mimetype: 'image/jpeg' } }, 'phone:provider-id');
  const options = { root, getSocket: () => ({ updateMediaMessage() {} }), download: async () => { calls++; return Readable.from([original]); } };
  try {
    const media = await createMediaGateway(options).capture({}, descriptor);
    assert.equal(media.state, 'ready');
    assert.deepEqual(await fs.readFile(path.join(root, '.runtime/media', `${media.id}.bin`)), original);
    assert.equal((await createMediaGateway(options).capture({}, descriptor)).state, 'ready');
    assert.equal(calls, 1);
  } finally { await fs.rm(root, { recursive: true }); }
});

test('oversized inbound stream leaves no partial file or misleading ready state', async () => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'laundryaku-size-'));
  const file = path.join(root, 'file');
  try {
    await assert.rejects(writeLimited(Readable.from([Buffer.alloc(11)]), file, 10), /media_too_large/);
    await assert.rejects(fs.stat(file), /ENOENT/);
  } finally { await fs.rm(root, { recursive: true }); }
});

test('pending media jobs recover after restart and publish ready metadata exactly once', async () => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'laundryaku-media-job-'));
  const published = [];
  const options = { root, getSocket: () => ({ updateMediaMessage() {} }), connected: () => true,
    download: async () => Readable.from([Buffer.from('voice-data')]),
    encode: msg => Buffer.from(JSON.stringify(msg)), decode: data => JSON.parse(data.toString()),
    onMedia: async event => published.push(event) };
  const descriptor = mediaDescriptor({ audioMessage: { ptt: true } }, 'phone:VOICE');
  try {
    await createMediaGateway(options).enqueue({ key: { id: 'VOICE' } }, { provider_id: 'VOICE', media: descriptor });
    await createMediaGateway(options).recover();
    await createMediaGateway(options).recover();
    assert.equal(published.length, 1); assert.equal(published[0].media.state, 'ready');
    assert.ok(!(await fs.readdir(path.join(root, '.runtime/media'))).some(f => f.endsWith('.job.json')));
  } finally { await fs.rm(root, { recursive: true }); }
});

test('media endpoint authenticates, preserves HD bytes, sends once, converts voice to Opus and rejects paths', async () => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'laundryaku-http-media-'));
  const sent = [];
  const sock = { user: { id: 'outlet' }, updateMediaMessage() {},
    profilePictureUrl: async (jid, type) => { assert.equal(type, 'image'); return 'https://pps.whatsapp.net/avatar'; },
    async sendMessage(jid, content) {
      const kind = ['image', 'video', 'audio', 'document'].find(k => content[k]);
      sent.push({ jid, content, bytes: await fs.readFile(content[kind].url) });
      return { key: { id: `MEDIA-${sent.length}` } };
    } };
  const media = createMediaGateway({ root, token: 'qa', getSocket: () => sock, connected: () => true,
    download: async () => Readable.from([]), sendOnce: createSendOnce(), ffmpeg: require('ffmpeg-static'),
    axios: { get: async () => ({ data: Buffer.from('avatar-original') }) } });
  const server = http.createServer((req, res) => media.handle(req, res).then(handled => { if (!handled) { res.writeHead(404); res.end(); } }).catch(e => { res.writeHead(500); res.end(e.message); }));
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const base = `http://127.0.0.1:${server.address().port}`;
  const payload = (kind, mime, bytes, voice = false) => ({ number: '6281234567890', client_id: randomUUID(), caption: 'Bukti',
    media: { id: randomUUID(), kind, mime, name: 'lampiran.bin', size: bytes.length, voice } });
  const send = (data, bytes, token = 'qa') => fetch(`${base}/send-media`, { method: 'POST',
    headers: { Authorization: `Bearer ${token}`, 'X-Media-Data': Buffer.from(JSON.stringify(data)).toString('base64') }, body: bytes });
  try {
    const image = Buffer.from('photo-at-full-resolution');
    const data = payload('image', 'image/jpeg', image);
    assert.equal((await send(data, image, 'wrong')).status, 401);
    assert.equal((await send(data, image)).status, 200);
    assert.equal((await send(data, image)).status, 200);
    assert.equal(sent.length, 1); assert.deepEqual(sent[0].bytes, image);
    const movie = Buffer.from('original-hd-movie');
    assert.equal((await send(payload('video', 'video/mp4', movie), movie)).status, 200);
    assert.deepEqual(sent[1].bytes, movie);
    const audio = wav();
    assert.equal((await send(payload('audio', 'audio/wav', audio, true), audio)).status, 200);
    assert.equal(sent[2].content.ptt, true);
    assert.equal(sent[2].content.mimetype, 'audio/ogg; codecs=opus');
    assert.equal(sent[2].bytes.subarray(0, 4).toString(), 'OggS');
    assert.ok(sent[2].bytes.includes(Buffer.from('OpusHead')));
    assert.equal((await fetch(`${base}/inbox/media/../../secret`, { headers: { Authorization: 'Bearer qa' } })).status, 404);
    assert.equal((await fetch(`${base}/inbox/media/not-a-uuid`, { headers: { Authorization: 'Bearer qa' } })).status, 422);
    assert.equal((await fetch(`${base}/inbox/avatar?phone=6281234567890`, { headers: { Authorization: 'Bearer qa' } })).status, 202);
    assert.equal((await fetch(`${base}/inbox/avatar?phone=6281234567890`, { headers: { Authorization: 'Bearer qa' } })).status, 200);
    assert.equal((await fs.readdir(path.join(root, '.runtime/media'))).length, 0);
  } finally { await new Promise(resolve => server.close(resolve)); await fs.rm(root, { recursive: true }); }
});
