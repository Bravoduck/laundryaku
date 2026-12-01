const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { spawn } = require('node:child_process');
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));

test('background supervisor restarts a crashed worker and refuses a duplicate supervisor', async () => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'laundry-supervisor-'));
  let supervisor, workerPid;
  try {
    await fs.copyFile(path.resolve(__dirname, '../supervisor.js'), path.join(root, 'supervisor.js'));
    await fs.writeFile(path.join(root, 'index.js'), `
      const fs = require('node:fs');
      let count = 0; try { count = Number(fs.readFileSync('count', 'utf8')); } catch {}
      fs.writeFileSync('count', String(++count)); fs.writeFileSync('worker.pid', String(process.pid));
      if (count === 1) setTimeout(() => process.exit(1), 50); else setInterval(() => {}, 1000);
    `);
    supervisor = spawn(process.execPath, [path.join(root, 'supervisor.js')], { cwd: root, windowsHide: true, stdio: 'ignore' });
    let count = 0;
    for (let attempt = 0; attempt < 100 && count < 2; attempt++) {
      await delay(50); try { count = Number(await fs.readFile(path.join(root, 'count'), 'utf8')); } catch {}
    }
    assert.equal(count, 2);
    workerPid = Number(await fs.readFile(path.join(root, 'worker.pid'), 'utf8'));
    assert.ok(Number.isSafeInteger(workerPid) && workerPid > 0);
    const duplicate = spawn(process.execPath, [path.join(root, 'supervisor.js')], { cwd: root, windowsHide: true, stdio: 'ignore' });
    assert.equal(await new Promise(resolve => duplicate.on('exit', resolve)), 0);
    assert.equal(Number(await fs.readFile(path.join(root, 'count'), 'utf8')), 2);
  } finally {
    if (supervisor) { supervisor.kill(); await new Promise(resolve => { if (supervisor.exitCode !== null) resolve(); else supervisor.once('exit', resolve); }); }
    if (workerPid) { try { process.kill(workerPid); } catch {} }
    // Explicitly generated test directory, never the application's auth directory.
    assert.equal(path.dirname(path.resolve(root)), path.resolve(os.tmpdir()));
    await fs.rm(root, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
  }
});
