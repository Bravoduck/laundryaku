// Local test gateway. Does not connect to or send data to WhatsApp.
const http = require('node:http');
const fs = require('node:fs/promises');
const path = require('node:path');
const { qrDataUrl } = require('../backend-whatsapp/inbox');
const { createInboxRealtime } = require('../backend-whatsapp/realtime');
const realtime = createInboxRealtime({ token: 'interactions-qa' });
const sent = new Map();
let state = 'connected', pairing = null;
http.createServer(async (req, res) => {
  if (realtime.handle(req, res)) return;
  const url = new URL(req.url, 'http://qa');
  const json = value => { res.setHeader('Content-Type', 'application/json'); res.end(JSON.stringify(value)); };
  if (url.pathname === '/qa/state') { state = url.searchParams.get('state') || 'connected'; pairing = null; realtime.publish('connection'); return json({ state }); }
  if (url.pathname === '/qa/sends') return json([...sent.values()]);
  if (req.headers.authorization !== 'Bearer interactions-qa') { res.statusCode = 401; return json({}); }
  if (url.pathname === '/inbox/status') return json({ state, media_protocol: 1, interaction_protocol: 1, pairing_protocol: 1,
    phone: state === 'connected' ? '6281234500000' : null, qr: state === 'pairing' ? qrDataUrl('isolated-no-live-device') : null, ...pairing });
  if (url.pathname === '/inbox/presence') return json({ state: 'online' });
  if (url.pathname === '/inbox/avatar') {
    res.setHeader('Content-Type', 'image/jpeg'); return res.end(await fs.readFile(path.resolve(__dirname, '../.codex-backups/whatsapp-interactions-20261009/fixtures/avatar.jpg')));
  }
  if (req.method === 'POST') {
    const chunks = []; for await (const chunk of req) chunks.push(chunk);
    const body = JSON.parse(Buffer.concat(chunks).toString() || '{}');
    if (url.pathname === '/inbox/device/pair') {
      state = 'pairing_code'; pairing = { pairing_code: 'AB12CD34', pairing_phone: body.phone, pairing_expires_at: Date.now() + 180000 };
      realtime.publish('connection'); return json({ state, ...pairing });
    }
    if (url.pathname.startsWith('/inbox/device/')) {
      state = url.pathname.endsWith('/logout') ? 'logged_out' : 'pairing'; pairing = null; realtime.publish('connection'); return json({ state });
    }
    if (url.pathname === '/send-message') {
      if (state !== 'connected') { res.statusCode = 503; return json({ status: 'whatsapp_not_connected' }); }
      if (!sent.has(body.client_id)) sent.set(body.client_id, { ...body, message_id: 'QA-SENT-'+sent.size });
      return json({ status: 'sent', message_id: sent.get(body.client_id).message_id });
    }
    if (url.pathname === '/inbox/message-action') return json({ status: 'ok' });
  }
  res.statusCode = 404; json({});
}).listen(3020, '127.0.0.1', () => console.log('Isolated WhatsApp staff gateway: 3020'));
