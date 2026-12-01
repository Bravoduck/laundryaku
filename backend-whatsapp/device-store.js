const fs = require('node:fs/promises');
const path = require('node:path');

function createDeviceStore(root) {
  const project = path.resolve(root);
  const auth = path.resolve(project, 'baileys_auth');
  const runtime = path.resolve(project, '.runtime');
  const control = path.join(runtime, 'device.json');
  let writes = Promise.resolve();
  return {
    async read() {
      try { return JSON.parse(await fs.readFile(control, 'utf8')); }
      catch (error) { if (error.code === 'ENOENT') return {}; throw error; }
    },
    write(value) {
      const pending = writes.then(async () => {
        await fs.mkdir(runtime, { recursive: true });
        await fs.writeFile(`${control}.tmp`, JSON.stringify(value), { mode: 0o600 });
        await fs.rename(`${control}.tmp`, control);
      });
      writes = pending.catch(() => {});
      return pending;
    },
    async hasAuth() {
      try { return JSON.parse(await fs.readFile(path.join(auth, 'creds.json'), 'utf8')).registered === true; }
      catch (error) { if (error.code === 'ENOENT') return false; throw error; }
    },
    async clearAuth() {
      // Fixed, resolved target strictly inside this gateway, never a client path.
      if (path.dirname(auth) !== project || path.basename(auth) !== 'baileys_auth') throw new Error('Invalid auth directory');
      await fs.rm(auth, { recursive: true, force: true });
    },
  };
}
module.exports = { createDeviceStore };
