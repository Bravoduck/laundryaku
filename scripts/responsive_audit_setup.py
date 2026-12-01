"""Launch browser QA with a copied SQLite database and the existing mock gateway."""
from pathlib import Path
import os
import subprocess
import json
import socket

root = Path(__file__).resolve().parents[1]
qa = root / '.codex-backups' / 'whatsapp-responsive-20261008'
qa.mkdir(parents=True, exist_ok=True)
database = qa / 'whatsapp-inbox-20261007.sqlite'
for port in (18138, 3012):
    with socket.socket() as connection:
        connection.settimeout(1)
        if connection.connect_ex(('127.0.0.1', port)) == 0:
            raise RuntimeError(f'QA port {port} is already in use. Reuse or stop that QA service before starting another.')
if not database.exists():
    import sqlite3
    with sqlite3.connect(root / '.codex-backups/responsive-save-20261008/qa.sqlite') as source:
        with sqlite3.connect(database) as target:
            source.backup(target)

settings = dict(APP_ENV='testing', APP_URL='http://127.0.0.1:18138',
           DB_CONNECTION='sqlite', DB_DATABASE=database.as_posix(), DB_URL='',
           CACHE_STORE='array', SESSION_DRIVER='file', SESSION_COOKIE='responsive_audit_qa',
           LAUNDRYAKU_WHATSAPP_OUTBOUND_URL='http://127.0.0.1:3012/send-message',
           LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN='qa-local-token',
           LAUNDRYAKU_WHATSAPP_INBOX_ENABLED='true')
env = dict(os.environ, **settings)
backend = root / 'backend-laravel'
subprocess.run(['php', 'artisan', 'migrate', '--force'], cwd=backend, env=env, check=True)
subprocess.run(['php', str(root / 'scripts/whatsapp_inbox_qa_seed.php')], cwd=backend, env=env, check=True)
router = qa / 'router.php'
def php_string(value):
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"

router.write_text("<?php\n" + '\n'.join(
    "putenv(" + php_string(key + '=' + value) + "); $_ENV[" + php_string(key) + "] = $_SERVER[" + php_string(key) + "] = " + php_string(value) + ';'
    for key, value in settings.items()
) + "\nreturn require " + php_string((backend / 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php').as_posix()) + ';\n', encoding='utf-8')
processes = []
for name, command, cwd in [
    ('server', ['php', '-S', '127.0.0.1:18138', str(router)], backend / 'public'),
    ('gateway', ['node', str(root / 'scripts/whatsapp_inbox_mock_gateway.cjs')], root),
]:
    with (qa / f'{name}.log').open('w') as log:
        process = subprocess.Popen(command, cwd=cwd, env=env, stdout=log, stderr=subprocess.STDOUT,
                                   creationflags=subprocess.CREATE_NO_WINDOW)
        processes.append(dict(name=name, pid=process.pid))
(qa / 'processes.json').write_text(json.dumps(processes), encoding='utf-8')
print(json.dumps(processes))
