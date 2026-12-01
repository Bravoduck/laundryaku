// Optional panel inbox integration. Removing this module and the index.js hooks restores the bot.
const fs = require('node:fs/promises');
const path = require('node:path');
const QRCode = require('qrcode-terminal/vendor/QRCode');
const QRErrorCorrectLevel = require('qrcode-terminal/vendor/QRCode/QRErrorCorrectLevel');

function qrDataUrl(value) {
  const qr = new QRCode(-1, QRErrorCorrectLevel.M);
  qr.addData(value);
  qr.make();
  const size = qr.getModuleCount();
  const cells = [];
  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      if (qr.isDark(y, x)) cells.push(`M${x + 4} ${y + 4}h1v1h-1z`);
    }
  }
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size + 8} ${size + 8}" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="white"/><path d="${cells.join('')}" fill="black"/></svg>`;
  return `data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}`;
}

function describeMessage(message, text) {
  if (message.imageMessage) return { kind: 'image', body: text || 'Foto' };
  if (message.audioMessage) return { kind: 'audio', body: message.audioMessage.ptt ? 'Pesan suara' : 'Audio' };
  if (message.videoMessage) return { kind: 'video', body: message.videoMessage.caption || 'Video' };
  if (message.documentMessage) return { kind: 'document', body: `Dokumen: ${message.documentMessage.fileName || 'Lampiran pelanggan'}` };
  if (message.stickerMessage) return { kind: 'sticker', body: 'Stiker diterima.' };
  return text ? { kind: 'text', body: text } : { kind: 'other', body: 'Pesan ini belum dapat ditampilkan. Periksa WhatsApp pada perangkat outlet.' };
}

function createInboxBridge({ axios, chatbotUrl, token, enabled = true, queuePath = path.join(__dirname, 'inbox-events.json'), onRelayed = null }) {
  const base = chatbotUrl.replace(/\/chatbot\/reply\/?$/, '/whatsapp/inbox');
  const headers = { Authorization: `Bearer ${token}` };
  let queued = [];
  let running = false;
  let writes = Promise.resolve();
  const ready = enabled ? fs.readFile(queuePath, 'utf8').then(raw => { queued = JSON.parse(raw); }).catch(() => {}) : Promise.resolve();
  function persist() {
    const snapshot = JSON.stringify(queued);
    writes = writes.catch(() => {}).then(async () => {
      await fs.writeFile(`${queuePath}.tmp`, snapshot, { mode: 0o600 });
      await fs.rename(`${queuePath}.tmp`, queuePath);
    });
    return writes;
  }
  async function event(payload) {
    if (!enabled) return { enabled: false, should_reply: true };
    await ready;
    try {
      const data = (await axios.post(`${base}/events`, payload, { headers, timeout: 6000 })).data;
      if (onRelayed) { try { onRelayed(payload); } catch {} }
      return data;
    } catch (error) {
      if (error.response?.status === 404) return { enabled: false, should_reply: true };
      const index = queued.findIndex(item => item.provider_id === payload.provider_id && item.phone === payload.phone
        && item.type === payload.type && item.status === payload.status && item.actor === payload.actor);
      if (index < 0) {
        queued.push(payload);
        await persist();
      } else if (payload.media && queued[index].media?.state !== 'ready') {
        queued[index] = payload;
        await persist();
      } else if ((payload.type === 'reaction' && payload.reaction_at >= queued[index].reaction_at) || payload.type === 'pin') {
        queued[index] = payload;
        await persist();
      }
      console.error('Pesan inbox menunggu sinkronisasi.');
      return { should_reply: false, queued: true };
    }
  }
  async function flush() {
    await ready;
    if (running || !enabled) return;
    running = true;
    try {
      while (queued.length) {
        const item = queued[0];
        try {
          await axios.post(`${base}/events`, item, { headers, timeout: 6000 });
          if (onRelayed) { try { onRelayed(item); } catch {} }
        } catch (error) {
          if (![400, 422].includes(error.response?.status)) break;
          console.error('Event inbox tidak valid, dilewati:', item.provider_id);
        }
        queued.shift();
        await persist();
      }
    } finally { running = false; }
  }
  const timer = setInterval(() => flush().catch(error => console.error('Sinkronisasi inbox:', error.message)), 10000);
  timer.unref();
  return {
    event,
    async shouldReply(phone, messageId = null, version = null) {
      if (!enabled) return true;
      const params = { phone };
      if (messageId != null) params.message_id = messageId;
      if (version != null) params.automation_version = version;
      try { return (await axios.get(`${base}/automation`, { headers, params, timeout: 3000 })).data.should_reply === true; }
      catch (error) { return error.response?.status === 404; }
    },
    async outgoing(phone, text, sent, source = 'bot') {
      if (!phone || !sent?.key?.id) return;
      await event({ type: 'message', phone: phone.replace(/@.+$/, ''), provider_id: sent.key.id,
        direction: 'outbound', source, body: text.slice(0, 10000), kind: 'text', timestamp: Math.floor(Date.now() / 1000) });
    },
    async deliver(phone, body, messageId, version) {
      if (!enabled || !phone || messageId == null || version == null) return { handled: false };
      try {
        return (await axios.post(`${base}/automation/send`,
          { phone, body: body.slice(0, 10000), message_id: messageId, automation_version: version },
          { headers, timeout: 15000 })).data;
      } catch {
        // An ambiguous delivery must not fall back to a second direct WhatsApp send.
        return { handled: true, sent: false };
      }
    },
    close() { clearInterval(timer); },
    flush,
  };
}

// Keep the same client request id across timeouts. Concurrent requests share one send.
function createSendOnce({ ttlMs = 24 * 60 * 60 * 1000, maxEntries = 20000 } = {}) {
  const sends = new Map();
  return async (id, payload, send) => {
    if (!id) return send();
    const fingerprint = JSON.stringify(payload);
    const now = Date.now();
    for (const [key, entry] of sends) {
      if (now - entry.time > ttlMs) sends.delete(key);
    }
    if (sends.has(id)) {
      const entry = sends.get(id);
      if (entry.fingerprint !== fingerprint) throw new Error('client_id_conflict');
      return entry.promise;
    }
    if (sends.size >= maxEntries) throw new Error('send_cache_full');
    const promise = Promise.resolve().then(send);
    sends.set(id, { time: now, fingerprint, promise });
    try { return await promise; }
    catch (error) { throw error; } // Preserve ambiguous failures; never send twice after a timeout.
  };
}

module.exports = { qrDataUrl, describeMessage, createInboxBridge, createSendOnce };
