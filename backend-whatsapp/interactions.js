const fs = require('node:fs/promises');
const path = require('node:path');
const { createHash } = require('node:crypto');
const { tokenMatches, resolveVerifiedSender } = require('./gateway');

const PHONE = /^62\d{8,13}$/;
function validReference(ref) {
  return ref && typeof ref.provider_id === 'string' && ref.provider_id.length > 0
    && ref.provider_id.length <= 150 && ['inbound', 'outbound'].includes(ref.direction);
}

function quoteFromMessage(message) {
  const content = message || {};
  const value = content.extendedTextMessage || content.imageMessage || content.videoMessage
    || content.documentMessage || content.audioMessage || content.stickerMessage;
  const ctx = value?.contextInfo;
  if (!ctx?.stanzaId) return null;
  const quoted = ctx.quotedMessage || {};
  return { provider_id: ctx.stanzaId, body: String(quoted.conversation || quoted.extendedTextMessage?.text
    || quoted.imageMessage?.caption || quoted.videoMessage?.caption || quoted.documentMessage?.fileName
    || (quoted.audioMessage ? 'Pesan suara' : quoted.imageMessage ? 'Foto' : quoted.stickerMessage ? 'Stiker' : 'Pesan')).slice(0, 1000),
  name: 'Pesan yang dibalas', kind: quoted.imageMessage ? 'image' : quoted.audioMessage ? 'audio'
    : quoted.videoMessage ? 'video' : quoted.documentMessage ? 'document' : quoted.stickerMessage ? 'sticker' : 'text' };
}

function createInteractions({ root, token, getSocket, connected, sendOnce, publish, encode, decode, now = Date.now }) {
  const directory = path.join(root, '.runtime', 'message-context');
  const presence = new Map();
  const subscriptions = new Map();
  const fileFor = (phone, id) => path.join(directory, `${phone}-${createHash('sha256').update(id).digest('hex')}.bin`);
  async function remember(phone, msg) {
    if (!PHONE.test(phone || '') || !msg?.key?.id || !msg.message) return;
    await fs.mkdir(directory, { recursive: true });
    await fs.writeFile(fileFor(phone, msg.key.id), encode(msg), { mode: 0o600 });
  }
  async function original(phone, ref) {
    if (!PHONE.test(phone || '') || !validReference(ref)) throw new Error('invalid_reference');
    try { return decode(await fs.readFile(fileFor(phone, ref.provider_id))); } catch { return null; }
  }
  async function keyFor(phone, ref) {
    const stored = await original(phone, ref);
    if (stored) return stored.key;
    let key = ref.key;
    if (key?.id !== ref.provider_id) key = null;
    const expected = `${phone}@s.whatsapp.net`;
    if (key?.remoteJid && key.remoteJid !== expected) {
      if (await resolveVerifiedSender(getSocket(), key) !== expected) throw new Error('invalid_reference');
    }
    return { ...(key || {}), remoteJid: key?.remoteJid || expected,
      id: ref.provider_id, fromMe: ref.direction === 'outbound' };
  }
  async function quoted(phone, ref) {
    if (!ref) return undefined;
    return (await original(phone, ref)) || { key: await keyFor(phone, ref),
      message: { conversation: String(ref.body || 'Pesan').slice(0, 1000) } };
  }
  async function updatePresence(sock, event) {
    const jid = await resolveVerifiedSender(sock, { remoteJid: event.id });
    const phone = jid?.split('@')[0];
    if (!PHONE.test(phone || '')) return;
    // Only the other participant's presence belongs in the customer header.
    const own = String(sock.user?.id || '').replace(/:\d+@/, '@');
    const entries = Object.entries(event.presences || {}).filter(([id]) => id.replace(/:\d+@/, '@') !== own);
    const value = entries[0]?.[1];
    if (!value) return;
    const state = ({ available: 'online', composing: 'typing', recording: 'recording', paused: 'online', unavailable: 'offline' })[value.lastKnownPresence] || 'unknown';
    if (presence.size > 1000) presence.delete(presence.keys().next().value);
    presence.set(phone, { state, expires: now() + (state === 'typing' || state === 'recording' ? 10000 : 30000) });
    publish('presence');
  }
  async function handle(req, res) {
    const url = new URL(req.url, 'http://gateway.local');
    if (!['/inbox/presence', '/inbox/message-action'].includes(url.pathname)) return false;
    const json = (code, value) => { res.writeHead(code, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }); res.end(JSON.stringify(value)); };
    if (!tokenMatches(token, String(req.headers.authorization || '').replace(/^Bearer\s+/i, ''))) { json(401, { error: 'unauthorized' }); return true; }
    if (!connected() || !getSocket()) { presence.clear(); subscriptions.clear(); json(503, { state: 'unknown' }); return true; }
    if (req.method === 'GET' && url.pathname === '/inbox/presence') {
      const phone = url.searchParams.get('phone');
      if (!PHONE.test(phone || '')) { json(422, { error: 'invalid_phone' }); return true; }
      const sock = getSocket();
      const key = `${sock.user?.id}:${phone}`;
      if (subscriptions.size > 1000) subscriptions.delete(subscriptions.keys().next().value);
      if ((subscriptions.get(key) || 0) < now()) {
        subscriptions.set(key, now() + 20000);
        // Subscribe asynchronously so the panel is never held up by a privacy-restricted contact.
        Promise.resolve().then(() => sock.presenceSubscribe(`${phone}@s.whatsapp.net`)).catch(() => {});
      }
      const value = presence.get(phone);
      json(200, { state: value?.expires > now() ? value.state : 'unknown' }); return true;
    }
    if (req.method !== 'POST' || url.pathname !== '/inbox/message-action') { json(405, { error: 'method_not_allowed' }); return true; }
    try {
      let raw = ''; for await (const chunk of req) { raw += chunk; if (raw.length > 16000) throw new Error('invalid_payload'); }
      const data = JSON.parse(raw);
      if (!PHONE.test(data.phone || '') || !/^[a-f0-9-]{36}$/i.test(data.client_id || '')
        || !['react', 'pin', 'unpin', 'delete', 'typing', 'paused'].includes(data.action)) throw new Error('invalid_payload');
      if (!['typing', 'paused'].includes(data.action) && !validReference(data.message)) throw new Error('invalid_reference');
      if (data.action === 'react' && (typeof data.emoji !== 'string' || [...data.emoji].length > 16
        || (data.emoji && !/\p{Extended_Pictographic}|\p{Regional_Indicator}|\u20e3/u.test(data.emoji)))) throw new Error('invalid_emoji');
      if (data.action === 'delete' && data.message.direction !== 'outbound') throw new Error('invalid_delete');
      const jid = `${data.phone}@s.whatsapp.net`;
      await sendOnce(data.client_id, data, async () => {
        const sock = getSocket();
        if (['typing', 'paused'].includes(data.action)) return sock.sendPresenceUpdate(data.action === 'typing' ? 'composing' : 'paused', jid);
        const key = await keyFor(data.phone, data.message);
        const content = data.action === 'react' ? { react: { text: data.emoji, key } }
          : data.action === 'delete' ? { delete: key }
          : { pin: key, type: data.action === 'pin' ? 1 : 2, time: 604800 };
        return sock.sendMessage(jid, content);
      });
      json(200, { status: 'ok' });
    } catch (error) { json(/^invalid_/.test(error.message) ? 422 : 503, { error: /^invalid_/.test(error.message) ? error.message : 'action_unconfirmed' }); }
    return true;
  }
  return { handle, remember, quoted, updatePresence, clearPresence() { presence.clear(); subscriptions.clear(); } };
}
module.exports = { createInteractions, quoteFromMessage, validReference };
