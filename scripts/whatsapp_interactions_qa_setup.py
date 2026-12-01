"""Isolated interaction QA. All outgoing actions use a mock, never customer WhatsApp."""
from pathlib import Path
import os
import json
import subprocess
import shutil

root = Path(__file__).resolve().parents[1]
qa = root / '.codex-backups/whatsapp-interactions-20261009'
fixtures = qa / 'fixtures'
fixtures.mkdir(parents=True, exist_ok=True)
media_fixtures = root / '.codex-backups/whatsapp-media-20261009/fixtures'
for name in ['photo.jpg', 'avatar.jpg', 'voice.ogg', 'video.mp4', 'nota.pdf']:
    shutil.copy2(media_fixtures / name, fixtures / name)
storage = qa / 'storage'
for folder in ['framework/views', 'framework/cache/data', 'framework/sessions', 'app/private', 'logs']:
    (storage / folder).mkdir(parents=True, exist_ok=True)
database = root / '.codex-backups/whatsapp-inbox-20261007/qa-interactions.sqlite'
database.parent.mkdir(parents=True, exist_ok=True)
database.touch(exist_ok=True)
env = dict(os.environ, APP_ENV='local', APP_DEBUG='true', APP_URL='http://127.0.0.1:8016',
    DB_CONNECTION='sqlite', DB_DATABASE=database.as_posix(), DB_URL='', CACHE_STORE='file', SESSION_DRIVER='file',
    APP_ROUTES_CACHE=(storage/'framework/cache/qa-routes.php').as_posix(),
    APP_CONFIG_CACHE=(storage/'framework/cache/qa-config.php').as_posix(),
    LARAVEL_STORAGE_PATH=storage.as_posix(), LAUNDRYAKU_BRIDGE_TOKEN='qa-local-token',
    LAUNDRYAKU_WHATSAPP_OUTBOUND_URL='http://127.0.0.1:3016/send-message',
    LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN='qa-local-token', LAUNDRYAKU_WHATSAPP_INBOX_ENABLED='true',
    LAUNDRYAKU_WHATSAPP_AUTOSTART='false')
backend = root/'backend-laravel'
for command in [['php','artisan','migrate','--force'], ['php',str(root/'scripts/whatsapp_interactions_qa_seed.php')]]:
    subprocess.run(command, cwd=backend, env=env, check=True)
router = backend/'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
pids = {}
for name, command, cwd in [
    ('panel', ['php','-d','upload_max_filesize=64M','-d','post_max_size=72M','-S','127.0.0.1:8016',str(router)], backend/'public'),
    ('gateway', ['node',str(root/'scripts/whatsapp_interactions_mock_gateway.cjs')], root),
]:
    with (qa/(name+'.log')).open('w') as log:
        process = subprocess.Popen(command, cwd=cwd, env=env, stdout=log, stderr=subprocess.STDOUT, creationflags=subprocess.CREATE_NO_WINDOW)
        pids[name] = process.pid
(qa/'processes.json').write_text(json.dumps(pids))
print('Interaction QA started: '+json.dumps(pids))
