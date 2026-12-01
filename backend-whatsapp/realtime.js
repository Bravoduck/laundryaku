const { createHmac } = require('node:crypto');
const { tokenMatches } = require('./gateway');

// Browser tickets can only subscribe to invalidation signals. They cannot send messages.
function verifyTicket(ticket, token, origin, now = Date.now(), host = null) {
  if (!token || typeof ticket !== 'string' || ticket.length > 2048) return null;
  const [payload, signature, extra] = ticket.split('.');
  if (!payload || !signature || extra) return null;
  const expected = createHmac('sha256', token).update(payload).digest('hex');
  if (!tokenMatches(expected, signature)) return null;
  try {
    const claims = JSON.parse(Buffer.from(payload, 'base64url').toString('utf8'));
    const seconds = Math.floor(now / 1000);
    if (claims.aud !== 'whatsapp-inbox' || !Number.isInteger(claims.sub) || claims.sub < 1
      || !Number.isInteger(claims.exp) || claims.exp <= seconds || claims.exp > seconds + 600
      || !/^https?:\/\//.test(claims.origin)
      || (origin ? claims.origin !== origin : new URL(claims.origin).host !== host)) return null;
    return claims;
  } catch { return null; }
}

function createInboxRealtime({ token, heartbeatMs = 15000, maxClients = 200 } = {}) {
  const clients = new Set();
  let revision = 0;
  function publish(type = 'inbox') {
    const frame = `event: changed\ndata: ${JSON.stringify({ revision: ++revision, type })}\n\n`;
    for (const client of clients) {
      if (!client.res.write(frame)) client.res.destroy();
    }
  }
  function handle(req, res) {
    const url = new URL(req.url, 'http://gateway.local');
    if (url.pathname === '/inbox/notify' && req.method === 'POST') {
      const auth = String(req.headers.authorization || '');
      if (!auth.startsWith('Bearer ') || !tokenMatches(token, auth.slice(7))) {
        res.writeHead(401); res.end(); return true;
      }
      req.resume();
      publish();
      res.writeHead(204); res.end(); return true;
    }
    if (url.pathname !== '/inbox/stream' || req.method !== 'GET') return false;
    const claims = verifyTicket(url.searchParams.get('ticket'), token, req.headers.origin, Date.now(), req.headers.host);
    if (!claims) { res.writeHead(401); res.end(); return true; }
    if (clients.size >= maxClients) { res.writeHead(503); res.end(); return true; }
    res.writeHead(200, {
      'Content-Type': 'text/event-stream', 'Cache-Control': 'no-store',
      'Connection': 'keep-alive', 'X-Accel-Buffering': 'no',
      'Access-Control-Allow-Origin': claims.origin, 'Vary': 'Origin',
    });
    res.flushHeaders();
    res.write('retry: 1000\nevent: ready\ndata: {}\n\n');
    const client = { res };
    clients.add(client);
    const heartbeat = setInterval(() => res.write(': heartbeat\n\n'), heartbeatMs);
    heartbeat.unref();
    const expiry = setTimeout(() => {
      res.write('event: expired\ndata: {}\n\n');
      res.end();
    }, Math.max(1, claims.exp * 1000 - Date.now()));
    expiry.unref();
    res.on('close', () => { clients.delete(client); clearInterval(heartbeat); clearTimeout(expiry); });
    return true;
  }
  return { handle, publish, close() { for (const client of clients) client.res.end(); clients.clear(); } };
}

module.exports = { createInboxRealtime, verifyTicket };
