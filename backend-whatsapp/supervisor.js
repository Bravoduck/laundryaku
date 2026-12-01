// Detached by the application; a worker crash never requires an operator terminal.
const { spawn } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const runtime = path.join(__dirname, '.runtime');
fs.mkdirSync(runtime, { recursive: true });
const lock = path.join(runtime, 'supervisor.lock');
try { fs.writeFileSync(lock, String(process.pid), { flag: 'wx' }); }
catch (error) {
  if (error.code !== 'EEXIST') throw error;
  let alive = true;
  try { const pid = Number(fs.readFileSync(lock, 'utf8')); if (!Number.isSafeInteger(pid) || pid <= 0) alive = false; else process.kill(pid, 0); }
  catch (failure) { alive = failure.code !== 'ESRCH'; }
  if (alive) process.exit(0);
  fs.unlinkSync(lock);
  try { fs.writeFileSync(lock, String(process.pid), { flag: 'wx' }); } catch { process.exit(0); }
}
let worker, stopping = false, timer, failures = 0;
function start() {
  const started = Date.now();
  worker = spawn(process.execPath, [path.join(__dirname, 'index.js')], {
    cwd: __dirname, windowsHide: true, stdio: ['ignore', 'inherit', 'inherit'],
    env: { ...process.env, WHATSAPP_QR_TERMINAL: 'false' },
  });
  worker.on('error', error => console.error('WhatsApp worker unavailable:', error.code));
  worker.on('exit', code => {
    if (stopping) return;
    if (code === 98 || code === 78) { stop(); return; }
    failures = Date.now() - started > 60000 ? 0 : failures + 1;
    const delay = Math.min(30000, 1000 * 2 ** Math.min(failures, 5));
    console.error(`WhatsApp worker stopped; recovery in ${delay / 1000}s.`);
    timer = setTimeout(start, delay);
  });
}
function stop() {
  stopping = true; clearTimeout(timer); worker?.kill();
  try { if (fs.readFileSync(lock, 'utf8') === String(process.pid)) fs.unlinkSync(lock); } catch {}
}
process.on('SIGTERM', () => { stop(); process.exit(0); });
process.on('SIGINT', () => { stop(); process.exit(0); });
process.on('exit', stop);
start();
