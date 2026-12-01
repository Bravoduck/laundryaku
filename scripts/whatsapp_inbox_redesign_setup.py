"""Launch isolated local QA. Never reads or changes the operational database."""
from pathlib import Path
import os
import subprocess

root = Path(__file__).resolve().parents[1]
qa = root / '.codex-backups' / 'whatsapp-inbox-20261007'
qa.mkdir(parents=True, exist_ok=True)
database = qa / 'qa-redesign.sqlite'
database.touch(exist_ok=True)
env = dict(os.environ, APP_ENV='testing', APP_URL='http://127.0.0.1:8011',
           DB_CONNECTION='sqlite', DB_DATABASE=database.as_posix(), DB_URL='',
           CACHE_STORE='array', SESSION_DRIVER='file',
           LAUNDRYAKU_WHATSAPP_OUTBOUND_URL='http://127.0.0.1:3012/send-message',
           LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN='qa-local-token',
           LAUNDRYAKU_WHATSAPP_INBOX_ENABLED='true')
backend = root / 'backend-laravel'
subprocess.run(['php', 'artisan', 'migrate', '--force'], cwd=backend, env=env, check=True)
subprocess.run(['php', str(root / 'scripts' / 'whatsapp_inbox_qa_seed.php')], cwd=backend, env=env, check=True)
processes = []
for name, command, cwd in [
    ('server', ['php', 'artisan', 'serve', '--host=127.0.0.1', '--port=8011', '--no-reload'], backend),
    ('gateway', ['node', str(root / 'scripts' / 'whatsapp_inbox_mock_gateway.cjs')], root),
    ('busy-worker', ['php', '-S', '127.0.0.1:8012', str(root / 'scripts' / 'whatsapp_inbox_qa_busy_worker.php')], backend / 'public'),
]:
    with (qa / f'qa-redesign-{name}.log').open('w') as log:
        process = subprocess.Popen(command, cwd=cwd, env=env, stdout=log, stderr=subprocess.STDOUT,
                                   creationflags=subprocess.CREATE_NO_WINDOW)
        processes.append(f'{name}: {process.pid}')
print('Isolated QA processes: ' + ', '.join(processes))
