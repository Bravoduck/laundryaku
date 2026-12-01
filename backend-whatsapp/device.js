// One socket, one recovery timer, and durable user intent per outlet.
function createDeviceManager({ openSocket, store, reasons, encodeQr, publish = () => {},
  schedule = setTimeout, cancel = clearTimeout, now = Date.now }) {
  let socket = null, generation = 0, timer = null, qrTimer = null, busy = false;
  let attempts = 0, writes = Promise.resolve(), paused = false, needsPairing = false, phoneMode = false, socketReady = false;
  let status = { state: 'idle', phone: null, qr: null, retry_at: null, last_disconnect: null, session_present: false,
    pairing_code: null, pairing_phone: null, pairing_expires_at: null };
  const update = patch => { status = { ...status, ...patch }; publish('connection'); };
  const clearTimers = () => { cancel(timer); cancel(qrTimer); timer = qrTimer = null; };
  const current = (sock, id) => socket === sock && generation === id;
  async function detach() {
    generation++;
    const old = socket;
    socket = null;
    clearTimers();
    old?.end(new Error('Device connection replaced by panel'));
    await writes;
  }
  function retry(immediate = false) {
    if (paused || timer) return;
    const delay = immediate ? 1000 : Math.min(60000, 2000 * 2 ** Math.min(attempts++, 5));
    update({ state: 'reconnecting', qr: null, retry_at: now() + delay });
    timer = schedule(() => {
      timer = null;
      run('recover').catch(() => {});
    }, delay);
  }
  async function start() {
    await detach();
    socketReady = false;
    update({ state: 'connecting', qr: null, retry_at: null, pairing_code: null, pairing_expires_at: null });
    const id = generation;
    const opened = await openSocket();
    if (id !== generation || paused) { opened.socket.end(new Error('Stale socket')); return; }
    const sock = socket = opened.socket;
    update({ session_present: opened.registered, phone: opened.phone || null });
    sock.ev.on('creds.update', () => {
      if (!current(sock, id)) return;
      writes = writes.then(() => opened.saveCreds()).catch(() => {
        update({ state: 'error', qr: null });
      });
    });
    sock.ev.on('connection.update', event => {
      if (!current(sock, id) || paused) return;
      if (event.qr || event.connection === 'connecting') socketReady = true;
      if (event.qr) {
        if (phoneMode) return;
        cancel(qrTimer);
        update({ state: 'pairing', phone: null, session_present: false, qr: encodeQr(event.qr), retry_at: null });
        qrTimer = schedule(() => {
          if (current(sock, id) && status.state === 'pairing') {
            update({ state: 'qr_expired', qr: null });
            sock.end(new Error('Pairing code expired'));
          }
        }, 60000);
      }
      if (event.connection === 'open') {
        cancel(qrTimer); qrTimer = null; attempts = 0;
        update({ state: 'connected', qr: null, retry_at: null, last_disconnect: null,
          pairing_code: null, pairing_phone: null, pairing_expires_at: null,
          session_present: true, phone: String(sock.user?.id || '').split(':')[0].split('@')[0] || null });
      }
      if (event.connection === 'close') {
        // A closed socket is terminal; late events must not revive it.
        generation++; socket = null;
        cancel(qrTimer); qrTimer = null;
        const reason = event.lastDisconnect?.error?.output?.statusCode;
        update({ qr: null, pairing_code: null, pairing_expires_at: null, last_disconnect: reason || null });
        if (reason === reasons.loggedOut) {
          paused = true; needsPairing = true;
          update({ state: 'logged_out', session_present: false, phone: null });
          store.write({ paused: true, needsPairing: true }).catch(() => update({ state: 'error' }));
        } else if ([reasons.badSession, reasons.multideviceMismatch].includes(reason)) {
          paused = true; needsPairing = true;
          update({ state: 'session_invalid' });
          store.write({ paused: true, needsPairing: true }).catch(() => update({ state: 'error' }));
        } else if ([reasons.connectionReplaced, reasons.forbidden].includes(reason)) {
          paused = true;
          update({ state: reason === reasons.connectionReplaced ? 'conflict' : 'blocked' });
          store.write({ paused: true, needsPairing: false }).catch(() => update({ state: 'error' }));
        } else if (!['qr_expired', 'code_expired'].includes(status.state)) retry(reason === reasons.restartRequired);
      }
    });
    opened.attach?.(sock, () => current(sock, id) && !paused);
  }
  async function run(action, options = {}) {
    if (!['connect', 'reconnect', 'logout', 'recover', 'pair'].includes(action)) throw Object.assign(new Error('invalid_action'), { status: 422 });
    if (busy) throw Object.assign(new Error('device_busy'), { status: 409 });
    busy = true;
    try {
      if (action === 'pair') {
        if (!/^[1-9]\d{8,14}$/.test(options.phone || '')) throw Object.assign(new Error('invalid_phone'), { status: 422 });
        if (status.session_present || status.state === 'connected') throw Object.assign(new Error('pairing_requires_logout'), { status: 409 });
        if (status.pairing_code && status.pairing_phone === options.phone && status.pairing_expires_at > now()) return { ...status };
        phoneMode = true;
        if (needsPairing) { await detach(); await store.clearAuth(); needsPairing = false; }
        paused = false;
        await store.write({ paused: false, needsPairing: false });
        if (!socket || !socketReady) await start();
        const sock = socket, id = generation;
        if (!sock) throw Object.assign(new Error('pairing_unavailable'), { status: 503 });
        if (!socketReady) {
          await new Promise((resolve, reject) => {
            const timeout = schedule(() => { sock.ev.off('connection.update', ready); reject(Object.assign(new Error('pairing_timeout'), { status: 503 })); }, 12000);
            const ready = event => {
              if (event.qr || event.connection === 'connecting' || event.connection === 'close') {
                cancel(timeout); sock.ev.off('connection.update', ready);
                event.connection === 'close' ? reject(Object.assign(new Error('pairing_unavailable'), { status: 503 })) : resolve();
              }
            };
            sock.ev.on('connection.update', ready);
          });
        }
        if (!current(sock, id) || paused) throw Object.assign(new Error('pairing_unavailable'), { status: 503 });
        cancel(qrTimer); qrTimer = null;
        let pairingTimeout;
        let code;
        try {
          code = await Promise.race([sock.requestPairingCode(options.phone), new Promise((_, reject) => {
            pairingTimeout = schedule(() => reject(Object.assign(new Error('pairing_timeout'), { status: 503 })), 10000);
          })]);
        } finally { cancel(pairingTimeout); }
        if (!current(sock, id) || paused) throw Object.assign(new Error('pairing_unavailable'), { status: 503 });
        if (!/^[A-Z0-9]{8}$/i.test(code || '')) throw Object.assign(new Error('pairing_unavailable'), { status: 503 });
        update({ state: 'pairing_code', qr: null, pairing_code: code.toUpperCase(), pairing_phone: options.phone, pairing_expires_at: now() + 180000, retry_at: null });
        qrTimer = schedule(() => {
          if (current(sock, id) && status.state === 'pairing_code') {
            update({ state: 'code_expired', pairing_code: null, pairing_expires_at: null });
            sock.end(new Error('Pairing code expired'));
          }
        }, 180000);
      } else if (action === 'logout') {
        phoneMode = false;
        if ('expectedPhone' in options && status.phone !== options.expectedPhone) {
          throw Object.assign(new Error('device_changed'), { status: 409 });
        }
        // Do not claim the remote device is unlinked if WhatsApp is unreachable.
        if (status.session_present && status.state !== 'connected') {
          throw Object.assign(new Error('logout_requires_connection'), { status: 409 });
        }
        paused = true;
        await store.write({ paused: true, needsPairing: true });
        update({ state: 'logging_out', qr: null, pairing_code: null, pairing_phone: null, pairing_expires_at: null, retry_at: null });
        clearTimers();
        if (socket && status.session_present) {
          try {
            await Promise.race([socket.logout(), new Promise((_, reject) => {
              timer = schedule(() => reject(new Error('logout_timeout')), 8000);
            })]);
          } catch {
            paused = false;
            await store.write({ paused: false, needsPairing: false });
            await detach(); retry();
            throw Object.assign(new Error('logout_failed'), { status: 503 });
          }
        }
        await detach();
        await store.clearAuth();
        needsPairing = false;
        await store.write({ paused: true, needsPairing: false });
        update({ state: 'logged_out', phone: null, qr: null, session_present: false });
      } else {
        if (action !== 'recover') phoneMode = false;
        if (action === 'connect' && ['connected', 'pairing', 'connecting', 'reconnecting'].includes(status.state)) return { ...status };
        if (action === 'recover' && paused) return { ...status };
        if (needsPairing) { await detach(); await store.clearAuth(); needsPairing = false; }
        paused = false;
        await store.write({ paused: false, needsPairing: false });
        await start();
      }
      return { ...status };
    } catch (error) {
      if (!error.status) { update({ state: 'error', qr: null }); if (!paused) retry(); }
      throw error;
    } finally { busy = false; }
  }
  return {
    get socket() { return socket; },
    get connected() { return status.state === 'connected' && !paused; },
    status: () => ({ ...status, busy }),
    run,
    async initialize() {
      let saved;
      try {
        saved = await store.read();
        if (typeof saved !== 'object' || saved === null) throw new Error('Invalid device control');
      } catch {
        paused = true; needsPairing = true;
        update({ state: 'session_invalid' });
        return;
      }
      paused = saved.paused === true; needsPairing = saved.needsPairing === true;
      if (paused) { update({ state: needsPairing ? 'logged_out' : 'idle' }); return; }
      // New installs wait for a user action. Existing sessions resume unattended.
      let hasAuth;
      try { hasAuth = await store.hasAuth(); }
      catch { paused = true; needsPairing = true; update({ state: 'session_invalid' }); return; }
      if (saved.paused === false || hasAuth) await run('recover');
    },
    async close() { paused = true; await detach(); },
  };
}
module.exports = { createDeviceManager };
