"""Verify local Laravel/FastAPI integration without connecting WhatsApp or changing orders."""
import json
import subprocess
import time
from pathlib import Path

import httpx
from dotenv import dotenv_values

ROOT = Path(__file__).resolve().parents[1]


def run():
    env = dotenv_values(ROOT / 'backend-laravel' / '.env')
    headers = {'Authorization': 'Bearer ' + str(env['LAUNDRYAKU_BRIDGE_TOKEN'])}
    client = httpx.Client(base_url='http://127.0.0.1:8000', timeout=45)
    assert client.post('/api/chatbot/reply', json={'message': 'halo'}).status_code == 401
    debug_status = client.post('/api/chatbot/debug', json={'message': 'halo'}).status_code
    # This owner-only endpoint uses the web stack; missing CSRF may reject before authentication.
    assert debug_status in (401, 419)
    cases = [
        ('harga setrika saja', 'matched', 'Harga layanan saat ini:'),
        ('halo tutup jam berapa?', 'matched', 'Jam operasional'),
        ('jangan pakai pewangi', 'matched', 'tanpa pewangi'),
        ('selimut kena bulu anjing', 'matched', 'bulu atau kotoran hewan'),
        ('bayar qris', 'matched', 'di kasir'),
        ('kartu stempel', 'matched', 'belum memiliki program kartu stempel'),
        ('apa maksud ready di order laundry', 'matched', 'siap diambil'),
        ('buka file PDF', 'out_of_domain', 'Laundryaku'),
        ('g0bl0k', 'moderation', 'bahasa yang sopan'),
        ('nomor admin', 'matched', 'dihubungi'),
        ('bicara manusia', 'matched', 'dihubungi'),
        ('selimut bau, dasar anjing', 'moderation', 'bahasa yang sopan'),
        ('g*bl*k', 'moderation', 'bahasa yang sopan'),
    ]
    # Compare the final HTTP answer with the current public database resolver.
    # No seeded nominal or address is hardcoded, and no business data is changed.
    public_sources = subprocess.run([
        'php', '-r',
        "require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; "
        "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); "
        "$answers = app(App\\Services\\CustomerAnswerService::class); $data = []; "
        "foreach (['location', 'prices', 'fees', 'promos', 'hours'] as $key) "
        "{ $data[$key] = $answers->resolve($key, '', ''); } "
        "echo json_encode($data, JSON_UNESCAPED_UNICODE);",
    ], cwd=ROOT / 'backend-laravel', capture_output=True, text=True, encoding='utf-8', check=True)
    expected_answers = json.loads(public_sources.stdout)
    source_cases = [
        ('Alamat', 'location'), ('alamatnya di mana?', 'location'), ('lokasinya dimana', 'location'),
        ('halo alamatnya di mana?', 'location'), ('harganya berapa', 'prices'),
        ('biaya tambahan', 'fees'), ('biayanya berapa', 'fees'),
        ('promonya apa', 'promos'), ('diskonnya berapa', 'promos'), ('bukanya jam berapa', 'hours'),
    ]
    cases.extend((message, 'matched', expected_answers[source]) for message, source in source_cases)
    cases.append(('harganya tiket bioskop', 'out_of_domain', 'Laundryaku'))
    source_by_message = dict(source_cases)
    results = []
    for message, response_type, fragment in cases:
        started = time.perf_counter()
        response = client.post('/api/chatbot/reply', headers=headers, json={'message': message, 'channel': 'local-http-qa', 'debug': True})
        elapsed = round((time.perf_counter() - started) * 1000, 2)
        response.raise_for_status()
        body = response.json()
        assert body['response_type'] == response_type, (message, body['response_type'])
        assert fragment.lower() in body['answer'].lower(), message
        if message in source_by_message:
            assert body['answer'] == expected_answers[source_by_message[message]], 'Answer differs from current database source: ' + message
        assert 'similarity_debug' not in body, 'Customer API must not expose internal debug data'
        results.append({'message': message, 'response_type': body['response_type'], 'score': body['score'], 'latency_ms': elapsed,
                        'database_source': source_by_message.get(message), 'passed': True})
    fast = httpx.get('http://127.0.0.1:8001/knowledge-base/status', headers={'Authorization': 'Bearer ' + str(env['LAUNDRYAKU_FASTAPI_TOKEN'])}, timeout=10)
    fast.raise_for_status()
    report = {'kind': 'local_integration_no_whatsapp_messages', 'unauthorized_endpoints_rejected': True, 'unauthenticated_debug_status': debug_status,
              'fastapi_customer_faq_count': fast.json()['data_count'], 'results': results}
    output = ROOT / 'docs' / 'verification' / 'chatbot-http.json'
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding='utf-8')
    print(f'Local HTTP integration: {len(results)} scenarios passed; FastAPI FAQs: {report["fastapi_customer_faq_count"]}.')


if __name__ == '__main__':
    run()
