const fs = require('node:fs/promises');
const { createReadStream } = require('node:fs');
const path = require('node:path');
const { randomUUID, createHash } = require('node:crypto');
const { spawn } = require('node:child_process');
const { tokenMatches } = require('./gateway');
const MAX_BYTES = 64 * 1024 * 1024;
const UUID = /^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i;

function mediaDescriptor(message, providerId) {
  const kind = ['image', 'video', 'audio', 'document', 'sticker'].find(key => message?.[`${key}Message`]);
  if (!kind) return null;
  const value = message[`${kind}Message`];
  const mime = String(value.mimetype || ({ image: 'image/jpeg', video: 'video/mp4', audio: 'audio/ogg',
    document: 'application/octet-stream', sticker: 'image/webp' })[kind]).split(';')[0].trim();
  const extensions = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'video/mp4': 'mp4',
    'video/quicktime': 'mov', 'audio/ogg': 'ogg', 'audio/mpeg': 'mp3', 'application/pdf': 'pdf' };
  const hash = createHash('sha256').update(providerId).digest('hex');
  const id = `${hash.slice(0, 8)}-${hash.slice(8, 12)}-4${hash.slice(13, 16)}-a${hash.slice(17, 20)}-${hash.slice(20, 32)}`;
  const name = String(value.fileName || `${kind}-${hash.slice(0, 8)}.${extensions[mime] || 'bin'}`)
    .replace(/[\x00-\x1f\x7f/\\]/g, '_').slice(0, 200);
  return { id, kind, mime, name, size: Math.min(MAX_BYTES, Number(value.fileLength) || 0),
    voice: value.ptt === true, gif: value.gifPlayback === true || mime === 'image/gif', animated: value.isAnimated === true,
    duration: Math.min(86400, Number(value.seconds) || 0), state: 'pending',
    waveform: Array.from(value.waveform || []).slice(0, 64).map(n => Math.min(100, Math.round(n / 255 * 100))) };
}

async function writeLimited(stream, file, maximum = MAX_BYTES) {
  let size = 0;
  const handle = await fs.open(file, 'wx', 0o600);
  try {
    for await (const chunk of stream) {
      size += chunk.length;
      if (size > maximum) throw new Error('media_too_large');
      await handle.writeFile(chunk);
    }
    if (!size) throw new Error('empty_media');
    return size;
  } catch (error) {
    await fs.unlink(file).catch(() => {});
    throw error;
  } finally { await handle.close(); }
}

function convertVoice(input, output, ffmpeg) {
  return new Promise((resolve, reject) => {
    const child = spawn(ffmpeg, ['-hide_banner', '-loglevel', 'error', '-y', '-i', input,
      '-vn', '-c:a', 'libopus', '-b:a', '48k', '-ar', '48000', '-ac', '1', '-f', 'ogg', output],
      { windowsHide: true, stdio: 'ignore' });
    const timeout = setTimeout(() => { child.kill(); reject(new Error('voice_conversion_timeout')); }, 60000);
    child.on('error', error => { clearTimeout(timeout); reject(error); });
    child.on('exit', code => { clearTimeout(timeout); code === 0 ? resolve() : reject(new Error('invalid_voice')); });
  });
}

// Private spool survives gateway restarts. File IDs, never user paths, address downloads.
function createMediaGateway({ root, token, getSocket, connected, download, axios, sendOnce, ffmpeg, encode, decode, onMedia, quoted, remember }) {
  const directory = path.join(root, '.runtime', 'media');
  const ready = fs.mkdir(directory, { recursive: true });
  const avatars = new Map();
  const tasks = new Map();
  let recovering = false;
  const json = (res, code, value) => { res.writeHead(code, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(value)); };
  async function capture(msg, descriptor) {
    if (tasks.has(descriptor.id)) return tasks.get(descriptor.id);
    const task = (async () => {
      await ready;
      const file = path.join(directory, `${descriptor.id}.bin`);
      try {
        const previous = JSON.parse(await fs.readFile(`${file}.json`, 'utf8'));
        if ((await fs.stat(file)).size === previous.size) return previous;
      } catch { }
      const temporary = `${file}.${randomUUID()}.part`;
      try {
        const sock = getSocket();
        const stream = await download(msg, 'stream', { options: { signal: AbortSignal.timeout(120000) } },
          { logger: { warn() {}, debug() {}, info() {}, error() {} }, reuploadRequest: sock.updateMediaMessage.bind(sock) });
        const size = await writeLimited(stream, temporary);
        await fs.rename(temporary, file);
        const media = { ...descriptor, size, state: 'ready' };
        await fs.writeFile(`${file}.json`, JSON.stringify(media), { mode: 0o600 });
        return media;
      } catch {
        await fs.unlink(temporary).catch(() => {});
        return { ...descriptor, state: 'unavailable', error: 'Lampiran belum dapat diunduh. Periksa perangkat outlet.' };
      }
    })();
    tasks.set(descriptor.id, task);
    try { return await task; } finally { tasks.delete(descriptor.id); }
  }
  async function handle(req, res) {
    const url = new URL(req.url, 'http://gateway.local');
    if (!['/send-media', '/inbox/avatar'].includes(url.pathname) && !url.pathname.startsWith('/inbox/media/')) return false;
    if (!tokenMatches(token, String(req.headers.authorization || '').replace(/^Bearer /i, ''))) {
      json(res, 401, { status: 'unauthorized' }); return true;
    }
    await ready;
    if (req.method === 'GET' && url.pathname.startsWith('/inbox/media/')) {
      const id = url.pathname.slice('/inbox/media/'.length);
      if (!UUID.test(id)) { json(res, 422, { status: 'invalid_media_id' }); return true; }
      const file = path.join(directory, `${id}.bin`);
      try {
        const stat = await fs.stat(file);
        res.writeHead(200, { 'Content-Type': 'application/octet-stream', 'Content-Length': stat.size,
          'Cache-Control': 'no-store', 'X-Content-Type-Options': 'nosniff' });
        const stream = createReadStream(file);
        stream.on('error', () => res.destroy()); res.on('close', () => stream.destroy()); stream.pipe(res);
      } catch { json(res, 404, { status: 'media_not_found' }); }
      return true;
    }
    if (req.method === 'GET' && url.pathname === '/inbox/avatar') {
      const phone = url.searchParams.get('phone');
      if (!/^62\d{8,13}$/.test(phone || '')) { json(res, 422, { status: 'invalid_phone' }); return true; }
      const sock = getSocket();
      if (!sock || !connected()) { json(res, 503, { status: 'whatsapp_not_connected' }); return true; }
      if (avatars.size > 500) avatars.delete(avatars.keys().next().value);
      const key = `${sock.user?.id}:${phone}`;
      const cached = avatars.get(key);
      let entry = cached?.expires > Date.now() ? cached : null;
      if (!entry) {
        entry = { image: null, done: false, expires: Date.now() + 30 * 60 * 1000 };
        avatars.set(key, entry);
        entry.promise = (async () => {
          try {
            const image = await sock.profilePictureUrl(`${phone}@s.whatsapp.net`, 'image', 5000);
            const remote = new URL(image);
            if (remote.protocol !== 'https:' || !/(^|\.)(whatsapp\.net|fbcdn\.net)$/.test(remote.hostname)) return null;
            const result = await axios.get(image, { responseType: 'arraybuffer', timeout: 5000,
              maxContentLength: 5 * 1024 * 1024, maxRedirects: 0 });
            return Buffer.from(result.data);
          } catch { return null; }
        })();
        entry.promise.then(image => { entry.image = image; entry.done = true; if (!image) entry.expires = Date.now() + 5 * 60 * 1000; });
      }
      // Return immediately while WhatsApp retrieves the photo; do not occupy a PHP worker.
      if (!entry.done) { res.writeHead(202, { 'Retry-After': '1' }); res.end(); return true; }
      const image = entry.image;
      res.writeHead(image ? 200 : 204, image ? { 'Content-Type': 'image/jpeg', 'Cache-Control': 'private, max-age=1800' } : {});
      res.end(image || undefined); return true;
    }
    if (req.method !== 'POST' || url.pathname !== '/send-media') { json(res, 405, { status: 'method_not_allowed' }); return true; }
    if (!connected() || !getSocket()) { json(res, 503, { status: 'whatsapp_not_connected' }); return true; }
    let payload;
    try {
      payload = JSON.parse(Buffer.from(String(req.headers['x-media-data'] || ''), 'base64').toString());
      const m = payload.media;
      if (!/^62\d{8,13}$/.test(payload.number) || !UUID.test(payload.client_id || '') || !UUID.test(m?.id || '')
        || !['image', 'video', 'audio', 'document', 'sticker'].includes(m.kind) || !/^[a-z0-9.+-]+\/[a-z0-9.+-]+$/i.test(m.mime || '')
        || typeof m.name !== 'string' || m.name.length > 200 || /[\x00-\x1f\x7f/\\]/.test(m.name)
        || (m.voice === true && m.kind !== 'audio') || Array.from(String(payload.caption || '')).length > 4000) throw new Error('invalid_payload');
    } catch { json(res, 422, { status: 'invalid_payload' }); return true; }
    const input = path.join(directory, `${randomUUID()}.upload`);
    const output = `${input}.ogg`;
    let sending = false;
    try {
      const size = await writeLimited(req, input);
      const m = payload.media;
      if (size !== m.size) throw new Error('media_size_mismatch');
      const hash = createHash('sha256').update(await fs.readFile(input)).digest('hex');
      const jid = `${payload.number}@s.whatsapp.net`;
      const caption = String(payload.caption || '');
      const quote = quoted ? await quoted(payload.number, payload.quoted) : undefined;
      const sent = await sendOnce(payload.client_id, { jid, caption, hash, kind: m.kind, voice: !!m.voice, mime: m.mime, name: m.name,
        quoted: payload.quoted, forwarded: !!payload.is_forwarded }, async () => {
        let file = input; let mime = m.mime;
        if (m.voice) {
          if (m.mime !== 'audio/ogg') { await convertVoice(input, output, ffmpeg); file = output; }
          mime = 'audio/ogg; codecs=opus';
        }
        const content = { [m.kind]: { url: file }, mimetype: mime };
        if (payload.is_forwarded) content.contextInfo = { isForwarded: true, forwardingScore: 1 };
        if (m.kind === 'audio') content.ptt = !!m.voice;
        if (m.kind === 'video' && m.gif === true) content.gifPlayback = true;
        if (m.kind === 'audio' && m.duration > 0 && m.duration <= 86400) content.seconds = Math.ceil(m.duration);
        else content.caption = caption;
        if (m.kind === 'document') content.fileName = m.name;
        sending = true;
        try { return await getSocket().sendMessage(jid, content, { mediaUploadTimeoutMs: 120000, quoted: quote }); }
        catch (error) { error.deliveryUncertain = true; throw error; }
      });
      if (remember) await remember(payload.number, sent);
      json(res, 200, { status: 'sent', message_id: sent?.key?.id || null, key: sent?.key || null });
    } catch (error) {
      const uncertain = sending || error.deliveryUncertain;
      json(res, uncertain ? 500 : 422, { status: uncertain ? 'send_failed' : 'invalid_media',
        message: uncertain ? 'Media delivery could not be confirmed.' : 'Berkas tidak dapat diproses.' });
    } finally { await fs.unlink(input).catch(() => {}); await fs.unlink(output).catch(() => {}); }
    return true;
  }
  async function enqueue(msg, event) {
    await ready;
    const file = path.join(directory, `${event.media.id}.job.json`);
    const temporary = `${file}.${randomUUID()}.part`;
    await fs.writeFile(temporary, JSON.stringify({ event, message: Buffer.from(encode(msg)).toString('base64') }), { mode: 0o600 });
    await fs.rename(temporary, file);
  }
  async function processJob(id) {
    if (!UUID.test(id)) return;
    const file = path.join(directory, `${id}.job.json`);
    const job = JSON.parse(await fs.readFile(file, 'utf8'));
    const result = await capture(decode(Buffer.from(job.message, 'base64')), job.event.media);
    await onMedia({ ...job.event, media: result });
    if (result.state === 'ready') await fs.unlink(file).catch(() => {});
  }
  async function recover() {
    if (recovering || !decode || !connected()) return;
    recovering = true;
    try {
      await ready;
      for (const file of await fs.readdir(directory)) {
        if (!file.endsWith('.job.json') || !connected()) continue;
        await processJob(file.slice(0, -'.job.json'.length)).catch(() => {});
      }
    } finally { recovering = false; }
  }
  return { handle, capture, enqueue, processJob, recover,
    invalidateAvatar(phone) { for (const key of avatars.keys()) if (key.endsWith(`:${phone}`)) avatars.delete(key); } };
}
module.exports = { mediaDescriptor, writeLimited, convertVoice, createMediaGateway, MAX_BYTES };
