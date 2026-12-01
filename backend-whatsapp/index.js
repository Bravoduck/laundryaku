const {
  default: makeWASocket,
  useMultiFileAuthState,
  DisconnectReason,
  generateWAMessageFromContent,
  proto,
  fetchLatestWaWebVersion,
  Browsers,
  downloadMediaMessage,
} = require('@whiskeysockets/baileys');
const http = require('http');
const path = require('node:path');
const { tokenMatches, resolveVerifiedSender, createMessageDispatcher, selectChatbotEndpoint } = require('./gateway');
const { qrDataUrl, describeMessage, createInboxBridge, createSendOnce } = require('./inbox');
const { createInboxRealtime } = require('./realtime');
const { createDeviceManager } = require('./device');
const { createDeviceStore } = require('./device-store');
const { createDeviceHandler } = require('./device-http');
const { createMediaGateway, mediaDescriptor } = require('./media');
const { createInteractions, quoteFromMessage } = require('./interactions');
const ffmpegBinary = require('ffmpeg-static');
// Baileys also invokes ffmpeg when generating video thumbnails.
process.env.PATH = `${path.dirname(ffmpegBinary)}${path.delimiter}${process.env.PATH || ''}`;
const pino = require('pino');
const axios = require('axios');
require('dotenv').config({ path: path.join(__dirname, '.env'), quiet: true });

const LARAVEL_PANEL_CHATBOT_URL = process.env.LARAVEL_CHATBOT_URL || 'http://127.0.0.1:8000/api/chatbot/reply';
let LARAVEL_CHATBOT_URL = LARAVEL_PANEL_CHATBOT_URL;
const BRIDGE_API_TOKEN = process.env.LAUNDRYAKU_BRIDGE_TOKEN || '';
const REQUEST_TIMEOUT = Number(process.env.LARAVEL_BOT_TIMEOUT || 30000);
const OUTBOUND_PORT = Number(process.env.OUTBOUND_PORT || 3001);
const OUTBOUND_API_TOKEN = process.env.OUTBOUND_API_TOKEN || '';
const realtime = createInboxRealtime({ token: OUTBOUND_API_TOKEN });
const inbox = createInboxBridge({ axios, chatbotUrl: LARAVEL_PANEL_CHATBOT_URL, token: BRIDGE_API_TOKEN,
  enabled: process.env.WHATSAPP_INBOX_ENABLED !== 'false', onRelayed: () => realtime.publish('inbox') });
const sendOnce = createSendOnce();
let outboundServerStarted = false;
const device = createDeviceManager({ openSocket, store: createDeviceStore(__dirname),
  reasons: DisconnectReason, encodeQr: qrDataUrl, publish: type => realtime.publish(type) });
const handleDevice = createDeviceHandler({ device, token: OUTBOUND_API_TOKEN, mediaProtocol: 1, interactionProtocol: 1 });
const interactions = createInteractions({ root: __dirname, token: OUTBOUND_API_TOKEN, getSocket: () => device.socket,
  connected: () => device.connected, sendOnce, publish: type => realtime.publish(type),
  encode: msg => proto.WebMessageInfo.encode(msg).finish(), decode: value => proto.WebMessageInfo.decode(value) });
const media = createMediaGateway({ root: __dirname, token: OUTBOUND_API_TOKEN, getSocket: () => device.socket,
  connected: () => device.connected, download: downloadMediaMessage, axios, sendOnce, ffmpeg: ffmpegBinary,
  encode: msg => proto.WebMessageInfo.encode(msg).finish(), decode: value => proto.WebMessageInfo.decode(value),
  onMedia: event => inbox.event(event), quoted: interactions.quoted, remember: interactions.remember });

function sendJson(res, statusCode, payload) {
  res.writeHead(statusCode, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify(payload));
}

function extractToken(req) {
  const authHeader = req.headers.authorization || '';

  if (authHeader.toLowerCase().startsWith('bearer ')) {
    return authHeader.slice(7).trim();
  }

  return req.headers['x-api-token'] || '';
}

function normalizeWhatsAppJid(number) {
  if (String(number || '').includes('@') && !String(number).endsWith('@s.whatsapp.net')) return '';
  const raw = String(number || '').replace(/@.+$/, '');
  let digits = raw.replace(/\D+/g, '');

  if (digits.startsWith('0')) {
    digits = `62${digits.slice(1)}`;
  } else if (digits.startsWith('8')) {
    digits = `62${digits}`;
  }

  if (!/^62\d{8,13}$/.test(digits)) {
    return '';
  }

  return `${digits}@s.whatsapp.net`;
}

function unwrapMessage(message) {
  let current = message;

  for (let i = 0; i < 5; i += 1) {
    const nested =
      current?.ephemeralMessage?.message ||
      current?.viewOnceMessage?.message ||
      current?.viewOnceMessageV2?.message ||
      current?.viewOnceMessageV2Extension?.message ||
      current?.documentWithCaptionMessage?.message;

    if (!nested) {
      break;
    }

    current = nested;
  }

  return current || {};
}

function normalizeSelectedOrderText(value) {
  const selected = String(value || '').trim();
  const prefix = 'ORDER_SELECT:';

  if (selected.toUpperCase().startsWith(prefix)) {
    return selected.slice(prefix.length).trim();
  }

  return selected;
}

function extractOrderNumberFromText(value) {
  const match = String(value || '').match(/\bORD-(?:\d{14}-[A-Z0-9]{4}|[A-Z0-9]{6})\b/i);

  return match ? match[0].toUpperCase() : '';
}

function readInteractiveResponseId(message) {
  const buttonId =
    message.buttonsResponseMessage?.selectedButtonId ||
    message.templateButtonReplyMessage?.selectedId;

  if (buttonId) {
    return buttonId;
  }

  const rowId = message.listResponseMessage?.singleSelectReply?.selectedRowId;

  if (rowId) {
    return rowId;
  }

  const paramsJson = message.interactiveResponseMessage?.nativeFlowResponseMessage?.paramsJson;

  if (paramsJson) {
    try {
      const params = JSON.parse(paramsJson);

      return (
        params.id ||
        params.selectedId ||
        params.selectedRowId ||
        params.button_id ||
        params.buttonId ||
        params.row_id ||
        params.rowId ||
        params.payload ||
        ''
      );
    } catch (error) {
      console.error('Gagal membaca interactive response WhatsApp:', error.message);
    }
  }

  return extractOrderNumberFromText(message.interactiveResponseMessage?.body?.text || '');
}

function extractIncomingText(rawMessage) {
  const message = unwrapMessage(rawMessage);
  const interactiveId = readInteractiveResponseId(message);

  if (interactiveId) {
    return normalizeSelectedOrderText(interactiveId);
  }

  return normalizeSelectedOrderText(
    message.conversation ||
    message.extendedTextMessage?.text ||
    message.imageMessage?.caption ||
    '',
  );
}

async function relayMessageContent(sock, to, content) {
  const message = generateWAMessageFromContent(to, content, {
    userJid: sock.user?.id,
  });

  await sock.relayMessage(to, message.message, { messageId: message.key.id });
}

function buildOrderButtonText(item) {
  const orderNumber = item.value || item.title || 'Order';

  return `Cek ${orderNumber}`.slice(0, 20);
}

function buildInteractiveBodyText(interactive) {
  const body = interactive.body || 'Pilih Order ID yang ingin dicek.';
  const ids = interactive.items
    .map((item) => item.value || item.title)
    .filter(Boolean);

  if (ids.length === 0) {
    return body;
  }

  return [
    body,
    '',
    `Jika tombol tidak merespons, ketik manual: ${ids.join(', ')}`,
  ].join('\n');
}

function buildInteractiveMessageContent(interactive, nativeButtons) {
  return {
    viewOnceMessage: {
      message: {
        messageContextInfo: {
          deviceListMetadata: {},
          deviceListMetadataVersion: 2,
        },
        interactiveMessage: proto.Message.InteractiveMessage.create({
          header: {
            title: interactive.title || 'Pilih Order',
            hasMediaAttachment: false,
          },
          body: {
            text: buildInteractiveBodyText(interactive),
          },
          footer: {
            text: 'Laundryaku',
          },
          nativeFlowMessage: {
            buttons: nativeButtons,
            messageVersion: 1,
          },
        }),
      },
    },
  };
}

async function sendOrderSelectionButtons(sock, to, interactive) {
  const items = interactive.items.slice(0, 3);
  const nativeButtons = items.map((item) => ({
    name: 'quick_reply',
    buttonParamsJson: JSON.stringify({
      display_text: buildOrderButtonText(item),
      id: item.id,
    }),
  }));

  await relayMessageContent(sock, to, buildInteractiveMessageContent(interactive, nativeButtons));
}

async function sendOrderSelectionList(sock, to, interactive) {
  const nativeButtons = [
    {
      name: 'single_select',
      buttonParamsJson: JSON.stringify({
        title: 'Pilih Order',
        sections: [
          {
            title: 'Order ditemukan',
            rows: interactive.items.map((item) => ({
              id: item.id,
              title: item.title || item.value || 'Order',
              description: item.description || item.value || '',
            })),
          },
        ],
      }),
    },
  ];

  await relayMessageContent(sock, to, buildInteractiveMessageContent(interactive, nativeButtons));
}

async function sendLegacyOrderSelection(sock, to, interactive) {
  if (interactive.items.length <= 3) {
    await relayMessageContent(sock, to, {
      buttonsMessage: {
        contentText: interactive.body || 'Pilih Order ID yang ingin dicek.',
        footerText: 'Laundryaku',
        buttons: interactive.items.slice(0, 3).map((item, index) => ({
          buttonId: item.id,
          buttonText: { displayText: buildOrderButtonText(item) },
          type: 1,
          index,
        })),
        headerType: 1,
      },
    });

    return;
  }

  await relayMessageContent(sock, to, {
    listMessage: {
      title: interactive.title || 'Pilih Order',
      description: interactive.body || 'Pilih Order ID yang ingin dicek.',
      buttonText: 'Pilih Order',
      footerText: 'Laundryaku',
      listType: 1,
      sections: [
        {
          title: 'Order ditemukan',
          rows: interactive.items.map((item) => ({
            rowId: item.id,
            title: item.title || item.value || 'Order',
            description: item.description || item.value || '',
          })),
        },
      ],
    },
  });
}

async function sendChatbotResponse(sock, to, payload) {
  const reply = payload?.answer || 'Maaf, saya belum bisa memproses pertanyaan Anda.';
  const interactive = payload?.interactive;
  const interactiveItems = Array.isArray(interactive?.items) ? interactive.items : [];
  const delivery = await inbox.deliver(payload.inboxPhone, reply, payload.guardMessageId, payload.guardAutomationVersion);
  if (delivery.handled && !delivery.sent) return;

  if (interactive?.type === 'order_selection' && interactiveItems.length > 0) {
    if (!delivery.handled) {
      const sent = await sock.sendMessage(to, { text: reply });
      await inbox.outgoing(payload.inboxPhone, reply, sent);
    }
    if (payload.inboxPhone && !(await inbox.shouldReply(payload.inboxPhone, payload.guardMessageId, payload.guardAutomationVersion))) return;

    try {
      if (interactiveItems.length <= 3) {
        await sendOrderSelectionButtons(sock, to, { ...interactive, items: interactiveItems });
      } else {
        await sendOrderSelectionList(sock, to, { ...interactive, items: interactiveItems });
      }

      return;
    } catch (error) {
      console.error('Gagal mengirim pilihan order native-flow, mencoba format legacy:', error.message);
    }

    try {
      await sendLegacyOrderSelection(sock, to, { ...interactive, items: interactiveItems });

      return;
    } catch (error) {
      console.error('Gagal mengirim pilihan order interaktif, fallback ke teks:', error.message);
    }

    return;
  }

  if (!delivery.handled) {
    const sent = await sock.sendMessage(to, { text: reply });
    await inbox.outgoing(payload.inboxPhone, reply, sent);
  }
}

function readJsonBody(req) {
  return new Promise((resolve, reject) => {
    let body = '';

    req.on('data', (chunk) => {
      body += chunk;

      if (body.length > 1024 * 1024) {
        req.destroy();
        reject(new Error('Request body terlalu besar'));
      }
    });

    req.on('end', () => {
      try {
        resolve(body ? JSON.parse(body) : {});
      } catch (error) {
        reject(new Error('Body JSON tidak valid'));
      }
    });

    req.on('error', reject);
  });
}

function startOutboundServer() {
  if (outboundServerStarted) {
    return;
  }

  outboundServerStarted = true;

  const server = http.createServer({ maxHeaderSize: 65536 }, async (req, res) => {
    if (realtime.handle(req, res)) return;
    if (await handleDevice(req, res)) return;
    if (await interactions.handle(req, res)) return;
    if (await media.handle(req, res)) return;
    if (req.method !== 'POST' || req.url !== '/send-message') {
      sendJson(res, 404, { status: 'not_found' });
      return;
    }

    if (!tokenMatches(OUTBOUND_API_TOKEN, extractToken(req))) {
      sendJson(res, 401, { status: 'unauthorized' });
      return;
    }

    if (!device.socket || !device.connected) {
      sendJson(res, 503, { status: 'whatsapp_not_connected' });
      return;
    }

    try {
      const body = await readJsonBody(req);
      const jid = normalizeWhatsAppJid(body.number);
      const text = String(body.text || '').trim();

      if (!jid || !text) {
        sendJson(res, 422, { status: 'invalid_payload' });
        return;
      }

      const clientId = body.client_id;
      if (clientId && !/^[a-f0-9-]{36}$/i.test(clientId)) {
        sendJson(res, 422, { status: 'invalid_client_id' });
        return;
      }
      const quoted = await interactions.quoted(jid.split('@')[0], body.quoted);
      const sent = await sendOnce(clientId, { jid, text, quoted: body.quoted, forwarded: !!body.is_forwarded },
        () => device.socket.sendMessage(jid, { text, ...(body.is_forwarded ? { contextInfo: { isForwarded: true, forwardingScore: 1 } } : {}) }, { quoted }));
      await interactions.remember(jid.split('@')[0], sent);
      if (!body.inbox_message_id) await inbox.outgoing(jid, text, sent, 'system');
      console.log(`Outbound WhatsApp terkirim ke ${jid}`);
      sendJson(res, 200, { status: 'sent', message_id: sent?.key?.id || null, key: sent?.key || null });
    } catch (error) {
      console.error('Gagal mengirim outbound WhatsApp:', error.message);
      sendJson(res, 500, { status: 'send_failed', message: error.message });
    }
  });

  server.on('error', error => {
    console.error('WhatsApp gateway cannot listen:', error.code);
    process.exit(error.code === 'EADDRINUSE' ? 98 : 1);
  });

  server.listen(OUTBOUND_PORT, process.env.OUTBOUND_HOST || '127.0.0.1', () => {
    console.log(`Endpoint outbound WhatsApp aktif di http://127.0.0.1:${OUTBOUND_PORT}/send-message`);
  });
}

async function openSocket() {
  const { state, saveCreds } = await useMultiFileAuthState(path.join(__dirname, 'baileys_auth'));
  const { version, isLatest } = await fetchLatestWaWebVersion({ signal: AbortSignal.timeout(5000) }).catch(() => ({
    version: [2, 3000, 1046964124],
    isLatest: true,
  }));

  console.log(`Menggunakan WA Web version: ${version.join('.')} (Latest: ${isLatest})`);

  const sock = makeWASocket({
    auth: state,
    logger: pino({ level: 'silent' }),
    version,
    browser: Browsers.macOS('Chrome'),
    syncFullHistory: false,
    connectTimeoutMs: 20000,
    qrTimeout: 60000,
  });
  return { socket: sock, saveCreds, registered: state.creds.registered === true,
    phone: state.creds.registered ? String(state.creds.me?.id || '').split(':')[0].split('@')[0] : null,
    attach: attachMessages };
}

function attachMessages(sock, active) {
  sock.ev.on('connection.update', update => {
    if (update.connection === 'close' && active()) interactions.clearPresence();
    if (update.connection === 'open' && active()) media.recover().catch(() => console.error('Pemulihan lampiran inbox tertunda.'));
  });
  const dispatch = createMessageDispatcher(async (msg, incoming) => {
    const { text, sender, phone, shouldReply, messageId, automationVersion, replyOverride, resumeNotice } = incoming;
    if (!active() || !shouldReply || !text) return;
    const from = msg.key.remoteJid;
    try {
      const response = replyOverride ? { data: { answer: replyOverride } } : await axios.post(
        LARAVEL_CHATBOT_URL,
        { message: text.slice(0, 2000), sender, channel: 'whatsapp' },
        { timeout: REQUEST_TIMEOUT, headers: { Authorization: `Bearer ${BRIDGE_API_TOKEN}` } },
      );
      if (!active() || (phone && !(await inbox.shouldReply(phone, messageId, automationVersion)))) return;
      const data = { ...response.data, inboxPhone: phone, guardMessageId: messageId, guardAutomationVersion: automationVersion };
      if (resumeNotice) data.answer = `${resumeNotice}\n\n${data.answer || data.reply || ''}`;
      await sendChatbotResponse(sock, from, data);
    } catch (error) {
      console.error('Gagal mengambil balasan chatbot:', error.message);
      if (!active() || (phone && !(await inbox.shouldReply(phone, messageId, automationVersion)))) return;
      const reply = 'Maaf, informasi chatbot sementara tidak dapat diperiksa. Silakan coba lagi atau hubungi kasir.';
      await sendChatbotResponse(sock, from, { answer: reply, inboxPhone: phone,
        guardMessageId: messageId, guardAutomationVersion: automationVersion });
    }
  }, { prepare: async (msg, type) => {
    if (!active()) return { shouldReply: false };
    const content = unwrapMessage(msg.message);
    if (content.reactionMessage || content.protocolMessage || content.pinInChatMessage) return { shouldReply: false };
    const from = msg.key.remoteJid;
    const text = extractIncomingText(msg.message);
    const sender = await resolveVerifiedSender(sock, msg.key);
    const phone = sender?.replace(/@.+$/, '');
    if (phone && /^62\d{8,13}$/.test(phone)) {
      const described = describeMessage(unwrapMessage(msg.message), text);
      const descriptor = mediaDescriptor(unwrapMessage(msg.message), `${phone}:${msg.key.id}`);
      const event = { type: 'message', phone, provider_id: msg.key.id,
        provider_key: msg.key, quoted: quoteFromMessage(unwrapMessage(msg.message)),
        is_forwarded: !!Object.values(unwrapMessage(msg.message)).find(value => value?.contextInfo?.isForwarded),
        name: String(msg.pushName || '').slice(0, 255), direction: 'inbound', source: 'customer',
        ...described, body: described.body.slice(0, 10000), timestamp: Number(msg.messageTimestamp) || Math.floor(Date.now() / 1000),
        ...(descriptor ? { media: descriptor } : {}) };
      // The inbox must not lose a customer message just because the optional
      // quote cache or the media spool cannot be written.
      try { await interactions.remember(phone, msg); }
      catch (error) { console.error('Konteks pesan WhatsApp tidak tersimpan:', error.message); }
      if (descriptor) {
        try { await media.enqueue(msg, event); }
        catch (error) {
          console.error('Lampiran WhatsApp tidak dapat diantrekan:', error.message);
          event.media = { ...descriptor, state: 'unavailable', error: 'Lampiran belum dapat diunduh. Periksa perangkat outlet.' };
        }
      }
      const receipt = await inbox.event(event);
      if (descriptor && event.media.state === 'pending') media.processJob(descriptor.id)
        .catch(() => console.error('Lampiran inbox belum dapat disinkronkan.'));
      // Missed messages need to be shown in the inbox, but an old offline
      // delivery must not trigger a stale automated reply hours later.
      const recent = type === 'notify' || Math.floor(Date.now() / 1000) - event.timestamp <= 300;
      return { text, sender, phone, shouldReply: recent && receipt.should_reply === true,
        messageId: receipt.message_id, automationVersion: receipt.automation_version,
        replyOverride: receipt.reply_override, resumeNotice: receipt.resume_notice };
    }
    return { text, sender, phone, shouldReply: true };
  } });
  sock.ev.on('messages.upsert', async (event) => {
    if (!active()) return;
    // History/append batches must not turn old chat actions into new activity.
    for (const msg of event.type === 'notify' ? event.messages || [] : []) {
      const content = unwrapMessage(msg.message);
      const sender = await resolveVerifiedSender(sock, msg.key);
      const phone = sender?.split('@')[0];
      if (!/^62\d{8,13}$/.test(phone || '')) continue;
      if (msg.key.fromMe) await interactions.remember(phone, msg);
      if (content.pinInChatMessage?.key?.id) {
        await inbox.event({ type: 'pin', phone, provider_id: content.pinInChatMessage.key.id,
          pinned: content.pinInChatMessage.type === 1, timestamp: Number(msg.messageTimestamp) || Math.floor(Date.now() / 1000) });
      }
      if (content.protocolMessage?.type === 0 && content.protocolMessage.key?.id) {
        await inbox.event({ type: 'delete', phone, provider_id: content.protocolMessage.key.id });
      }
    }
    const results = await dispatch(event);
    for (const result of results) {
      if (result.status === 'rejected') console.error('Pesan tidak dapat diproses:', result.reason?.message);
    }
  });
  sock.ev.on('messages.update', async (updates) => {
    if (!active()) return;
    for (const { key, update } of updates) {
      if (update.message === null && key.id) {
        const sender = await resolveVerifiedSender(sock, key);
        if (/^62\d{8,13}$/.test(sender?.split('@')[0] || '')) await inbox.event({ type: 'delete', phone: sender.split('@')[0], provider_id: key.id });
      }
      const status = ({ 2: 'sent', 3: 'delivered', 4: 'read', 5: 'read' })[update.status];
      if (!key.fromMe || !status || !key.id) continue;
      const sender = await resolveVerifiedSender(sock, key);
      const phone = sender?.replace(/@.+$/, '');
      if (phone && /^62\d{8,13}$/.test(phone)) {
        await inbox.event({ type: 'receipt', phone, provider_id: key.id, status });
      }
    }
  });
  sock.ev.on('presence.update', event => {
    if (active()) interactions.updatePresence(sock, event).catch(() => {});
  });
  sock.ev.on('messages.reaction', async updates => {
    if (!active()) return;
    for (const { key, reaction } of updates) {
      const sender = await resolveVerifiedSender(sock, key);
      const phone = sender?.split('@')[0];
      if (/^62\d{8,13}$/.test(phone || '') && key.id) {
        await inbox.event({ type: 'reaction', phone, provider_id: key.id,
          actor: reaction.key?.fromMe ? 'outlet' : 'customer', emoji: String(reaction.text || ''),
          reaction_at: Number(reaction.senderTimestampMs) || Date.now() });
      }
    }
  });
}

if (require.main === module) {
  if (!BRIDGE_API_TOKEN || !OUTBOUND_API_TOKEN) {
    console.error('Konfigurasi token bridge dan outbound diperlukan sebelum bot dijalankan.');
    process.exitCode = 78;
  } else {
    (async () => {
      startOutboundServer();
      const workerUrl = process.env.LARAVEL_CHATBOT_WORKER_URL;
      LARAVEL_CHATBOT_URL = await selectChatbotEndpoint(LARAVEL_PANEL_CHATBOT_URL, workerUrl,
        url => axios.get(url, { timeout: 1500 }));
      if (workerUrl) {
        if (LARAVEL_CHATBOT_URL === workerUrl) {
          console.log('Proses chatbot terpisah aktif; pencatatan inbox tetap melalui server panel.');
        } else {
          console.log('Proses chatbot terpisah belum aktif; menggunakan server Laravel utama.');
        }
      }
      await device.initialize().catch(() => console.error('Device recovery will retry automatically.'));
    })().catch((error) => { console.error('Bot gagal dimulai:', error.message); process.exitCode = 1; });
  }
}
