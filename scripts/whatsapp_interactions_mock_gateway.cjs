// Restricted QA server: no WhatsApp connection, device actions, or customer delivery.
const http = require('node:http');
const fs = require('node:fs/promises');
const path = require('node:path');
const { qrDataUrl } = require('../backend-whatsapp/inbox');
const { createInboxRealtime } = require('../backend-whatsapp/realtime');
const root = path.resolve(__dirname, '../.codex-backups/whatsapp-interactions-20261009/fixtures');
const realtime = createInboxRealtime({ token: 'interactions-qa' });
let state = 'connected';
let presence = 'online';
const actions = [];

const sent = new Map();
http.createServer(async (req, res) => {
  if (realtime.handle(req, res)) return;
  const url = new URL(req.url, 'http://qa');
  const json = value => { res.setHeader('Content-Type', 'application/json'); res.end(JSON.stringify(value)); };
  if (url.pathname === '/qa/actions') return json(actions);
  if (url.pathname === '/qa/presence') { presence = url.searchParams.get('state') || 'unknown'; realtime.publish('presence'); return json({state:presence}); }
  if (url.pathname === '/inbox/presence') return json({state: state === 'connected' ? presence : 'unknown'});
  if (url.pathname === '/qa/sends') return json([...sent.values()]);
  if (url.pathname === '/qa/state') { state = url.searchParams.get('state') || 'connected'; realtime.publish('connection'); return json({ state }); }
  if (req.headers.authorization !== 'Bearer interactions-qa') { res.statusCode = 401; return json({}); }
  if (url.pathname === '/inbox/status') return json({ state, media_protocol: 1, interaction_protocol: 1, phone: '6281234500000', qr: state === 'pairing' ? qrDataUrl('isolated-interactions-qa-no-device') : null });
  if (url.pathname === '/inbox/avatar') {
    if (url.searchParams.get('phone') !== '6281234567890') { res.statusCode = 204; return res.end(); }
    res.setHeader('Content-Type', 'image/jpeg'); return res.end(await fs.readFile(path.join(root, 'avatar.jpg')));
  }
  if (url.pathname.startsWith('/inbox/media/')) {
    const id = url.pathname.slice('/inbox/media/'.length);
    const files = { '11111111-1111-4111-a111-111111111111': 'photo.jpg', '22222222-2222-4222-a222-222222222222': 'voice.ogg',
      '33333333-3333-4333-a333-333333333333': 'video.mp4', '44444444-4444-4444-a444-444444444444': 'nota.pdf' };
    if (!files[id]) { res.statusCode = 404; return res.end(); }
    return res.end(await fs.readFile(path.join(root, files[id])));
  }
  if (req.method === 'POST' && url.pathname === '/inbox/message-action') {
    const chunks = []; for await (const chunk of req) chunks.push(chunk);
    const body = JSON.parse(Buffer.concat(chunks).toString());
    if (state !== 'connected') { res.statusCode=503; return json({status:'whatsapp_not_connected'}); }
    actions.push(body); return json({status:'ok'});
  }
  if (req.method === 'POST' && ['/send-message', '/send-media'].includes(url.pathname)) {
    const chunks=[]; for await (const chunk of req) chunks.push(chunk); const bytes=Buffer.concat(chunks);
    const body = url.pathname === '/send-media' ? JSON.parse(Buffer.from(req.headers['x-media-data'], 'base64').toString()) : JSON.parse(bytes);
    if (state !== 'connected') { res.statusCode = 503; return json({status:'whatsapp_not_connected'}); }
    if (!sent.has(body.client_id)) sent.set(body.client_id, {...body, byteLength:bytes.length,message_id:`QA-MEDIA-${sent.size+1}`});
    return json({ status:'sent', message_id:sent.get(body.client_id).message_id });
  }
  res.statusCode = 404; json({});
}).listen(3016, '127.0.0.1', () => console.log('Isolated media gateway ready: 3016'));
