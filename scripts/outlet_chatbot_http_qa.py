"""Read-only verification of the current outlet's operational answers over HTTP."""
import json
from pathlib import Path

import httpx
from dotenv import dotenv_values

ROOT = Path(__file__).resolve().parents[1]
env = dotenv_values(ROOT / 'backend-laravel' / '.env')
headers = {'Authorization': 'Bearer ' + str(env['LAUNDRYAKU_BRIDGE_TOKEN'])}
results = []
with httpx.Client(base_url='http://127.0.0.1:8000', headers=headers, timeout=30) as client:
    for message in [
        'laundry buka sekarang', 'hari ini buka', 'besok buka jam berapa',
        'jam operasional hari senin', 'hari minggu tutup', 'laundry sedang libur',
        'libur kapan', 'apakah besok libur', 'apakah tanggal 2026-10-06 buka',
    ]:
        response = client.post('/api/chatbot/reply', json={'message': message, 'channel': 'outlet-http-qa'})
        response.raise_for_status()
        data = response.json()
        results.append({'message': message, 'type': data['response_type'], 'answer': data['answer']})
        print(message, '=>', data['response_type'], data.get('matched_question'))
        assert data['response_type'] == 'matched', data
        assert any(text in data['answer'] for text in ['sedang buka', 'di luar jam operasional', 'sedang libur/tutup']), data
output = ROOT / 'docs' / 'verification' / 'outlet-chatbot-http-20261003.json'
output.write_text(json.dumps(results, ensure_ascii=False, indent=2), encoding='utf-8')
print(f'Outlet HTTP integration: {len(results)} scenarios passed.')
