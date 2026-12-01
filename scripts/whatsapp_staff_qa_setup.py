"""Start a separate SQLite panel and mock gateway for WhatsApp/staff browser checks."""
from pathlib import Path
import json
import os
import subprocess

root = Path(__file__).resolve().parents[1]
qa = root / '.codex-backups/whatsapp-staff-20261010'
qa.mkdir(parents=True, exist_ok=True)
storage = qa / 'storage'
for folder in ['framework/views', 'framework/cache/data', 'framework/sessions', 'app/private/whatsapp-media', 'logs']:
    (storage / folder).mkdir(parents=True, exist_ok=True)
database = qa / 'whatsapp-inbox-20261007-qa.sqlite'
database.touch(exist_ok=True)
env = dict(os.environ, APP_ENV='local', APP_DEBUG='true', APP_URL='http://127.0.0.1:8020',
    DB_CONNECTION='sqlite', DB_DATABASE=database.as_posix(), DB_URL='', CACHE_STORE='file', SESSION_DRIVER='file',
    APP_ROUTES_CACHE=(storage/'framework/cache/qa-routes.php').as_posix(),
    APP_CONFIG_CACHE=(storage/'framework/cache/qa-config.php').as_posix(),
    LARAVEL_STORAGE_PATH=storage.as_posix(), LAUNDRYAKU_BRIDGE_TOKEN='qa-local-token',
    LAUNDRYAKU_WHATSAPP_OUTBOUND_URL='http://127.0.0.1:3020/send-message',
    LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN='qa-local-token', LAUNDRYAKU_WHATSAPP_INBOX_ENABLED='true',
    LAUNDRYAKU_WHATSAPP_AUTOSTART='false')
backend = root / 'backend-laravel'
for command in [['php', 'artisan', 'migrate', '--force'], ['php', str(root/'scripts/whatsapp_staff_qa_seed.php')]]:
    subprocess.run(command, cwd=backend, env=env, check=True)
router = qa / 'router.php'
framework_router = backend / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
router.write_text("<?php\n$_SERVER['LARAVEL_STORAGE_PATH'] = getenv('LARAVEL_STORAGE_PATH');\nrequire "+repr(framework_router.as_posix())+";\n", encoding='utf-8')
pids = {}
for name, command, cwd in [
    ('panel', ['php', '-S', '127.0.0.1:8020', str(router)], backend/'public'),
    ('gateway', ['node', str(root/'scripts/whatsapp_staff_mock_gateway.cjs')], root),
]:
    with (qa/(name+'.log')).open('w') as log:
        process = subprocess.Popen(command, cwd=cwd, env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
        pids[name] = process.pid
(qa/'processes.json').write_text(json.dumps(pids))
print('Isolated QA started: '+json.dumps(pids))
