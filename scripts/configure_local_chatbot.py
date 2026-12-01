"""Provision matching local service credentials without printing or overwriting secrets."""
from pathlib import Path
import argparse
import re
import secrets

ROOT = Path(__file__).resolve().parents[1]
EXAMPLE_TOKENS = {'laundryaku-local-token', 'change-me', 'changeme', 'your-token-here'}


def read(path):
    text = path.read_text(encoding='utf-8-sig') if path.exists() else ''
    values = {}
    for line in text.splitlines():
        if '=' in line and not line.lstrip().startswith('#'):
            key, value = line.split('=', 1)
            values[key.strip()] = value.strip().strip('\"\'')
    return text, values


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--chatbot-worker-port', type=int)
    args = parser.parse_args()
    paths = {name: ROOT / name / '.env' for name in ['backend-laravel', 'backend-fastapi', 'backend-whatsapp']}
    original = {name: read(path) for name, path in paths.items()}
    groups = [
        [('backend-laravel', 'LAUNDRYAKU_FASTAPI_TOKEN'), ('backend-fastapi', 'LAUNDRYAKU_FASTAPI_TOKEN')],
        [('backend-laravel', 'LAUNDRYAKU_BRIDGE_TOKEN'), ('backend-whatsapp', 'LAUNDRYAKU_BRIDGE_TOKEN')],
        [('backend-laravel', 'LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN'), ('backend-whatsapp', 'OUTBOUND_API_TOKEN')],
    ]
    updates = {name: {} for name in paths}
    if args.chatbot_worker_port:
        if not 1 <= args.chatbot_worker_port <= 65535:
            raise SystemExit('Invalid local chatbot worker port.')
        updates['backend-whatsapp']['LARAVEL_CHATBOT_WORKER_URL'] = (
            f'http://127.0.0.1:{args.chatbot_worker_port}/api/chatbot/reply'
        )
    for group in groups:
        existing = {original[name][1].get(key) for name, key in group} - {None, ''}
        existing -= EXAMPLE_TOKENS
        if len(existing) > 1:
            raise SystemExit('Existing service tokens disagree. Resolve the matching keys locally; no secrets changed.')
        value = next(iter(existing), secrets.token_hex(32))
        for name, key in group:
            updates[name][key] = value
    for name, values in updates.items():
        text = original[name][0]
        for key, value in values.items():
            pattern = r'^' + re.escape(key) + r'=.*$'
            if re.search(pattern, text, re.MULTILINE):
                text = re.sub(pattern, key + '=' + value, text, flags=re.MULTILINE)
            else:
                text = text.rstrip() + '\n' + key + '=' + value + '\n'
        paths[name].write_text(text, encoding='utf-8')
    print('Local service tokens configured in all three .env files. Secret values are not displayed.')


if __name__ == '__main__':
    main()
