const { tokenMatches } = require('./gateway');
function createDeviceHandler({ device, token, mediaProtocol = 0, interactionProtocol = 0 }) {
  return async (req, res) => {
    if (!['/inbox/status', '/inbox/device/connect', '/inbox/device/reconnect', '/inbox/device/logout', '/inbox/device/pair'].includes(req.url)) return false;
    const send = (code, body) => { res.writeHead(code, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' }); res.end(JSON.stringify(body)); };
    if (!tokenMatches(token, String(req.headers.authorization || '').replace(/^Bearer\s+/i, ''))) { send(401, { error: 'unauthorized' }); return true; }
    const status = req.url === '/inbox/status';
    if (req.method !== (status ? 'GET' : 'POST')) { send(405, { error: 'method_not_allowed' }); return true; }
    if (status) send(200, { ...device.status(), media_protocol: mediaProtocol, interaction_protocol: interactionProtocol, pairing_protocol: 1 });
    else {
      try {
        const action = req.url.split('/').pop();
        const options = {};
        if (action === 'logout' || action === 'pair') {
          let raw = '';
          for await (const chunk of req) { raw += chunk; if (raw.length > 1024) throw Object.assign(new Error('invalid_payload'), { status: 422 }); }
          let body;
          try { body = JSON.parse(raw); } catch { throw Object.assign(new Error('invalid_payload'), { status: 422 }); }
          if (action === 'pair') {
            if (typeof body?.phone !== 'string' || !/^[1-9]\d{8,14}$/.test(body.phone)) throw Object.assign(new Error('invalid_phone'), { status: 422 });
            options.phone = body.phone;
          } else if (!body || !('expected_phone' in body) || !(body.expected_phone === null || typeof body.expected_phone === 'string')) {
            throw Object.assign(new Error('invalid_payload'), { status: 422 });
          } else {
            options.expectedPhone = body.expected_phone;
          }
        }
        send(200, await device.run(action, options));
      }
      catch (error) { send(error.status || 503, { error: error.status ? error.message : 'device_unavailable' }); }
    }
    return true;
  };
}
module.exports = { createDeviceHandler };
