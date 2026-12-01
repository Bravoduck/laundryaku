// Isolated UI QA only; this server never connects to WhatsApp or sends customer messages.
const http = require('node:http');
const { createInboxRealtime } = require('../backend-whatsapp/realtime');
const realtime = createInboxRealtime({ token: 'inbox-qa' });
let connected = true;
const sent = new Map();
http.createServer(async (req, res) => {
  if (realtime.handle(req, res)) return;
  res.setHeader('Content-Type', 'application/json');
  if (req.url === '/qa/disconnect') connected = false;
  if (req.url === '/qa/connect') connected = true;
  if (req.url === '/qa/sends') return res.end(JSON.stringify([...sent.values()]));
  if (req.url.startsWith('/qa/')) return res.end('{}');
  if (req.headers.authorization !== 'Bearer inbox-qa') { res.statusCode = 401; return res.end('{}'); }
  if (req.url === '/inbox/status') return res.end(JSON.stringify({ state: connected ? 'connected' : 'offline', phone: '6281234500000' }));
  if (req.method === 'POST' && req.url === '/send-message') {
    let raw = '';
    for await (const chunk of req) raw += chunk;
    const body = JSON.parse(raw);
    if (!connected) { res.statusCode = 503; return res.end(JSON.stringify({ status: 'whatsapp_not_connected' })); }
    if (!sent.has(body.client_id)) sent.set(body.client_id, { ...body, message_id: `QA-${sent.size + 1}` });
    return res.end(JSON.stringify({ status: 'sent', message_id: sent.get(body.client_id).message_id }));
  }
  res.statusCode = 404; res.end('{}');
}).listen(3012, '127.0.0.1', () => console.log('Isolated inbox mock ready on 3012'));
