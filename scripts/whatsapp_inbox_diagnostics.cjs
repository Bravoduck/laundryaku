// Read-only diagnostics: never print tokens, QR contents, credentials, or customer messages.
const fs = require('node:fs');
const path = require('node:path');
const { createHmac } = require('node:crypto');
const dotenv = require('../backend-whatsapp/node_modules/dotenv');
const root = path.resolve(__dirname, '..');
const laravel = dotenv.parse(fs.readFileSync(path.join(root, 'backend-laravel/.env')));
const gateway = dotenv.parse(fs.readFileSync(path.join(root, 'backend-whatsapp/.env')));
async function run() {
  const report = {
    outbound_token_present: Boolean(laravel.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN && gateway.OUTBOUND_API_TOKEN),
    outbound_tokens_match: Boolean(gateway.OUTBOUND_API_TOKEN && gateway.OUTBOUND_API_TOKEN === laravel.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN),
    bridge_tokens_match: Boolean(gateway.LAUNDRYAKU_BRIDGE_TOKEN && gateway.LAUNDRYAKU_BRIDGE_TOKEN === laravel.LAUNDRYAKU_BRIDGE_TOKEN),
    panel_gateway_url: laravel.LAUNDRYAKU_WHATSAPP_OUTBOUND_URL || 'http://127.0.0.1:3001/send-message',
    gateway_port: gateway.OUTBOUND_PORT || '3001',
    chatbot_url: gateway.LARAVEL_CHATBOT_URL || 'http://127.0.0.1:8000/api/chatbot/reply',
    chatbot_worker_url: gateway.LARAVEL_CHATBOT_WORKER_URL || null,
  };
  const credentials = path.join(root, 'backend-whatsapp/baileys_auth/creds.json');
  const savedSession = fs.existsSync(credentials) ? JSON.parse(fs.readFileSync(credentials)) : {};
  report.session_registered = savedSession.registered === true || Boolean(savedSession.me?.id);
  try {
    const url = report.panel_gateway_url.replace(/\/send-message\/?$/, '/inbox/status');
    const response = await fetch(url, { headers: { Authorization: `Bearer ${laravel.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN}` }, signal: AbortSignal.timeout(4000) });
    report.gateway_http_status = response.status;
    const data = await response.json();
    report.connection_state = data.state;
    report.media_protocol = data.media_protocol || 0;
    report.media_supported = report.media_protocol >= 1;
    report.qr_available = Boolean(data.qr);
    report.qr_is_local_svg = String(data.qr || '').startsWith('data:image/svg+xml;base64,');
  } catch (error) { report.gateway_reachable = false; report.error = error.cause?.code || error.name; }
  for (const [name, suffix, expected] of [['avatar_endpoint', '/inbox/avatar?phone=invalid', 422], ['media_endpoint', '/inbox/media/not-a-uuid', 422]]) {
    try {
      const response = await fetch(report.panel_gateway_url.replace(/\/send-message\/?$/, suffix), {
        headers: { Authorization: `Bearer ${laravel.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN}` }, signal: AbortSignal.timeout(4000) });
      report[name + '_http_status'] = response.status;
      report[name + '_available'] = response.status === expected;
    } catch { report[name + '_available'] = false; }
  }
  try {
    const streamUrl = report.panel_gateway_url.replace(/\/send-message\/?$/, '/inbox/stream');
    const origin = new URL(laravel.APP_URL || 'http://127.0.0.1:8000').origin;
    const payload = Buffer.from(JSON.stringify({ aud: 'whatsapp-inbox', sub: 1, origin,
      exp: Math.floor(Date.now() / 1000) + 60 })).toString('base64url');
    const ticket = `${payload}.${createHmac('sha256', laravel.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN).update(payload).digest('hex')}`;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 4000);
    try {
      const response = await fetch(`${streamUrl}?ticket=${ticket}`, { headers: { Origin: origin }, signal: controller.signal });
      report.realtime_stream_http_status = response.status;
      report.realtime_stream_content_type = response.headers.get('content-type');
      if (response.ok) {
        const first = await response.body.getReader().read();
        report.realtime_ready_received = Buffer.from(first.value || []).toString().includes('event: ready');
      }
    } finally { clearTimeout(timeout); controller.abort(); }
  } catch (error) { report.realtime_reachable = false; report.realtime_error = error.cause?.code || error.name; }
  if (report.chatbot_worker_url) {
    try {
      const response = await fetch(report.chatbot_worker_url.replace(/\/api\/chatbot\/reply\/?$/, '/up'), { signal: AbortSignal.timeout(4000) });
      report.chatbot_worker_http_status = response.status;
    } catch { report.chatbot_worker_reachable = false; }
  }
  console.log(JSON.stringify(report, null, 2));
}
run().catch(error => { console.error(error.name); process.exitCode = 1; });
