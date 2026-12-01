const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { spawn, execFile } = require('node:child_process');
const { promisify } = require('node:util');
const execute = promisify(execFile);
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));

test('Windows launcher reloads outdated project code once and retains linked account', { skip: process.platform !== 'win32' }, async () => {
  // PowerShell expands Windows 8.3 TEMP aliases; launch through the canonical path too.
  const root = await fs.realpath(await fs.mkdtemp(path.join(os.tmpdir(), 'laundry-launcher-')));
  const gateway = path.join(root, 'backend-whatsapp');
  let supervisor, workerPid;
  const readPid = async () => Number(await fs.readFile(path.join(gateway, 'worker.pid'), 'utf8'));
  const waitPid = async previous => {
    for (let attempt = 0; attempt < 100; attempt++) {
      try { const pid = await readPid(); if (pid > 0 && pid !== previous) return pid; } catch {}
      await delay(50);
    }
    throw new Error('Updated worker did not start');
  };
  try {
    await fs.mkdir(gateway, { recursive: true });
    await fs.mkdir(path.join(root, 'scripts'));
    await fs.mkdir(path.join(gateway, 'baileys_auth'));
    await fs.writeFile(path.join(gateway, 'baileys_auth', 'creds.json'), '{"registered":true}');
    await fs.copyFile(path.resolve(__dirname, '../supervisor.js'), path.join(gateway, 'supervisor.js'));
    const script = path.join(root, 'scripts', 'start_whatsapp_service.ps1');
    await fs.copyFile(path.resolve(__dirname, '../../scripts/start_whatsapp_service.ps1'), script);
    const source = "require('node:fs').writeFileSync('worker.pid', String(process.pid)); setInterval(() => {}, 1000);";
    await fs.writeFile(path.join(gateway, 'index.js'), source);
    supervisor = spawn(process.execPath, [path.join(gateway, 'supervisor.js')], { cwd: gateway, windowsHide: true, stdio: 'ignore' });
    workerPid = await waitPid(0);
    await delay(100);
    await fs.writeFile(path.join(gateway, 'index.js'), source + '\n// updated media support\n');
    const args = ['-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', script, '-NodePath', process.execPath];
    const reload = await execute('powershell.exe', args, { windowsHide: true, timeout: 10000 });
    assert.match(reload.stdout, /reloading the worker/);
    workerPid = await waitPid(workerPid);
    const current = await execute('powershell.exe', args, { windowsHide: true, timeout: 10000 });
    assert.match(current.stdout, /active and current/);
    assert.equal(await readPid(), workerPid);
    assert.equal(await fs.readFile(path.join(gateway, 'baileys_auth', 'creds.json'), 'utf8'), '{"registered":true}');
  } finally {
    if (supervisor) {
      supervisor.kill();
      await new Promise(resolve => { if (supervisor.exitCode !== null) resolve(); else supervisor.once('exit', resolve); });
    }
    if (workerPid) { try { process.kill(workerPid); } catch {} }
    assert.equal(path.dirname(path.resolve(root)), await fs.realpath(os.tmpdir()));
    await fs.rm(root, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
  }
});
