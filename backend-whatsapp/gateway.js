const { timingSafeEqual } = require('node:crypto');

function tokenMatches(expected, actual) {
  if (!expected || !actual) return false;
  const left = Buffer.from(expected);
  const right = Buffer.from(actual);
  return left.length === right.length && timingSafeEqual(left, right);
}

async function selectChatbotEndpoint(primaryUrl, workerUrl, probe) {
  if (!workerUrl) return primaryUrl;
  try {
    await probe(workerUrl.replace(/\/api\/chatbot\/reply\/?$/, '/up'));
    return workerUrl;
  } catch {
    return primaryUrl;
  }
}

function phoneFromJid(jid) {
  const match = String(jid || '').match(/^(\d+)(?::\d+)?@(s\.whatsapp\.net|c\.us|hosted)$/);
  if (!match || !/^\d{10,15}$/.test(match[1])) return null;
  return `${match[1]}@s.whatsapp.net`;
}

async function resolveVerifiedSender(sock, key) {
  const direct = phoneFromJid(key.remoteJid);
  if (direct) return direct;
  if (!/@(?:lid|hosted\.lid)$/.test(String(key.remoteJid || ''))) return null;
  const alternate = phoneFromJid(key.remoteJidAlt);
  if (alternate) return alternate;
  try {
    const mapped = await sock.signalRepository?.lidMapping?.getPNForLID(key.remoteJid);
    return phoneFromJid(mapped);
  } catch {
    return null;
  }
}

function isCustomerMessage(msg, type) {
  const jid = String(msg?.key?.remoteJid || '');
  if (!['notify', 'append'].includes(type) || !msg?.message || !msg?.key?.id || msg.key.fromMe
    || !/@(s\.whatsapp\.net|c\.us|hosted|lid|hosted\.lid)$/.test(jid)) return false;
  // WhatsApp delivers missed messages as "append" after a reconnect. Import recent ones
  // into the inbox, but never replay an old history sync as new customer activity.
  if (type === 'append') {
    const seconds = Number(msg.messageTimestamp);
    const age = Math.floor(Date.now() / 1000) - seconds;
    return Number.isFinite(seconds) && seconds > 0 && age >= -300 && age <= 24 * 60 * 60;
  }
  return true;
}

// Claim messages before queuing so concurrent upserts cannot produce double replies.
function createMessageDispatcher(handler, { ttlMs = 15 * 60 * 1000, maxSeen = 6000, prepare = null } = {}) {
  const seen = new Map();
  const queues = new Map();
  const preparations = new Map();
  return async function dispatch(event) {
    const pending = [];
    for (const msg of event.messages || []) {
      if (!isCustomerMessage(msg, event.type)) continue;
      const now = Date.now();
      for (const [key, timestamp] of seen) {
        if (now - timestamp > ttlMs) seen.delete(key);
        else break;
      }
      const jid = msg.key.remoteJid;
      const id = `${jid}:${msg.key.id}`;
      if (seen.has(id)) continue;
      seen.set(id, now);
      if (seen.size > maxSeen) seen.delete(seen.keys().next().value);
      // Persist incoming messages in order without waiting for earlier chatbot responses.
      const prepared = prepare
        ? (preparations.get(jid) || Promise.resolve()).then(() => prepare(msg, event.type))
          .then(value => ({ value }), error => ({ error }))
        : Promise.resolve({ value: undefined });
      preparations.set(jid, prepared);
      prepared.finally(() => { if (preparations.get(jid) === prepared) preparations.delete(jid); });
      const task = (queues.get(jid) || Promise.resolve()).catch(() => {}).then(async () => {
        const result = await prepared;
        if (result.error) throw result.error;
        return handler(msg, result.value);
      });
      queues.set(jid, task);
      pending.push(task.catch((error) => { seen.delete(id); throw error; }).finally(() => {
        if (queues.get(jid) === task) queues.delete(jid);
      }));
    }
    return Promise.allSettled(pending);
  };
}

module.exports = { tokenMatches, phoneFromJid, resolveVerifiedSender, isCustomerMessage, createMessageDispatcher, selectChatbotEndpoint };
