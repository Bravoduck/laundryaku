import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from fastapi.testclient import TestClient
import main


class ApiContractTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.snapshot = patch.object(main, 'snapshot_path', Path(self.temp.name) / 'snapshot.json')
        self.token = patch.object(main, 'INTERNAL_API_TOKEN', 'test-secret')
        self.snapshot.start()
        self.token.start()
        self.client = TestClient(main.app)
        self.headers = {'Authorization': 'Bearer test-secret'}
        main.rebuild_knowledge_base_state([], source='contract_test')

    def tearDown(self):
        self.snapshot.stop()
        self.token.stop()
        self.temp.cleanup()
        main.rebuild_knowledge_base_state([], source='contract_cleanup')

    def sync(self, rows):
        return self.client.post('/knowledge-base/sync', json={'data': rows}, headers=self.headers)

    @staticmethod
    def row(question='Apakah bisa tanpa pewangi?', **extras):
        return dict(question=question, answer='Sampaikan tanpa pewangi ke kasir.', keywords=['pewangi', 'parfum'], category='perawatan', **extras)

    def test_internal_endpoints_require_token(self):
        for method, endpoint, body in [('get', '/knowledge-base/status', None), ('post', '/knowledge-base/sync', {'data': []}), ('post', '/cosine-similarity', {'message': 'harga'})]:
            self.assertEqual(getattr(self.client, method)(endpoint, **({'json': body} if body else {})).status_code, 401)
        with patch.object(main, 'INTERNAL_API_TOKEN', ''):
            self.assertEqual(self.client.get('/knowledge-base/status', headers=self.headers).status_code, 503)

    def test_private_inactive_rows_never_enter_index_and_empty_sync_clears_index(self):
        response = self.sync([self.row(), self.row('FAQ internal', is_public=False), self.row('FAQ lama', is_active=False)])
        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()['data_count'], 1)
        self.assertEqual(self.sync([]).json()['data_count'], 0)
        self.assertFalse(self.client.post('/cosine-similarity', json={'message': 'harga laundry'}, headers=self.headers).json()['is_confident'])

    def test_failed_write_retains_previous_index_and_snapshot(self):
        self.assertEqual(self.sync([self.row()]).status_code, 200)
        previous = main.snapshot_path.read_text(encoding='utf-8')
        with patch.object(main.os, 'replace', side_effect=OSError('disk unavailable')):
            self.assertEqual(self.sync([self.row('Berapa tarif laundry?')]).status_code, 503)
        self.assertEqual(main.knowledge_base[0]['question'], 'Apakah bisa tanpa pewangi?')
        self.assertEqual(main.snapshot_path.read_text(encoding='utf-8'), previous)

    def test_conflicting_questions_are_rejected_without_replacing_model(self):
        self.sync([self.row()])
        duplicate = self.row()
        duplicate['answer'] = 'Jawaban bertentangan'
        self.assertEqual(self.sync([self.row(), duplicate]).status_code, 422)
        self.assertEqual(len(main.knowledge_base), 1)

    def test_negation_and_score_are_explainable(self):
        self.sync([self.row(canonical_key='without'), self.row('Apakah bisa memakai pewangi?', canonical_key='with')])
        result = self.client.post('/cosine-similarity', json={'message': 'jangan pakai pewangi'}, headers=self.headers).json()
        self.assertEqual(result['canonical_key'], 'without')
        self.assertEqual(result['method'], 'cosine')
        self.assertIn('word_cosine', result['score_components'])
        self.assertIn('score_margin', result)

    def test_outside_laundry_requests_and_invalid_input_are_rejected(self):
        self.sync([self.row('Di mana lokasi laundry?')])
        for message in ['buka file PDF', 'transfer file', 'harga tiket bioskop', 'resep nasi goreng']:
            response = self.client.post('/cosine-similarity', json={'message': message}, headers=self.headers)
            self.assertFalse(response.json()['is_confident'], message)
        self.assertEqual(self.client.post('/cosine-similarity', json={'message': 'x' * 2001}, headers=self.headers).status_code, 422)

    def test_status_glossary_does_not_match_order_creation_with_common_order_words(self):
        self.sync([
            dict(question='Bagaimana membuat order laundry baru?', answer='Datang ke kasir.', category='order', canonical_key='new-order', aliases=['order laundry', 'pesan laundry']),
            dict(question='Apa arti status ready pada cucian?', answer='Cucian siap diambil.', category='status', canonical_key='ready'),
            dict(question='Apa arti pending pada laundry?', answer='Menunggu proses.', category='status', canonical_key='pending'),
        ])
        result = self.client.post('/cosine-similarity', json={'message': 'apa maksud ready di order laundry'}, headers=self.headers).json()
        self.assertEqual(result['canonical_key'], 'ready')
        self.assertNotEqual(result['canonical_key'], 'new-order')

    def test_public_alias_without_domain_keywords_can_retrieve_faq(self):
        self.sync([dict(question='Bagaimana menghubungi petugas laundry?', answer='Hubungi kasir.',
                        aliases=['nomor admin', 'bicara manusia'], category='lokasi', canonical_key='contact')])
        for message in ['nomor admin', 'bicara manusia']:
            result = self.client.post('/cosine-similarity', json={'message': message}, headers=self.headers).json()
            self.assertTrue(result['is_confident'], result)
            self.assertEqual(result['canonical_key'], 'contact')

    def test_exact_short_alias_remains_confident_in_a_large_document(self):
        self.sync([dict(question='Bagaimana menghubungi petugas laundry?', answer='Hubungi kasir.',
                        aliases=['nomor admin', 'kontak outlet', 'bicara manusia', 'hubungi kasir', 'minta petugas'], category='lokasi', canonical_key='contact'),
                   dict(question='Apa nomor order pada struk?', answer='ID di struk.', category='status', canonical_key='order-id')])
        result = self.client.post('/cosine-similarity', json={'message': 'nomor admin'}, headers=self.headers).json()
        self.assertTrue(result['is_confident'])
        self.assertEqual(result['canonical_key'], 'contact')
        self.assertEqual(result['score_components']['variant_index'], 1)
        self.assertAlmostEqual(result['score_components']['raw_cosine'], 1.0)

    def test_conflicting_exact_aliases_need_clarification_instead_of_arbitrary_answer(self):
        self.sync([dict(question='Bagaimana menghubungi petugas laundry?', answer='Hubungi kasir.',
                        aliases=['nomor admin'], canonical_key='contact'),
                   dict(question='Bagaimana melihat nomor antrean laundry?', answer='Lihat struk.',
                        aliases=['nomor admin'], canonical_key='queue')])
        result = self.client.post('/cosine-similarity', json={'message': 'nomor admin'}, headers=self.headers).json()
        self.assertFalse(result['is_confident'])
        self.assertEqual(result['resolution_path'], 'ambiguous')

    def test_business_suffixes_and_location_paraphrases_retrieve_the_right_source(self):
        self.sync([
            dict(question='Di mana alamat LaundryAku?', answer='Dari outlet.', category='lokasi',
                 aliases=['alamat outlet', 'lokasi laundry', 'dimana laundry', 'patokan toko'], canonical_key='location', response_key='location'),
            dict(question='Jam berapa LaundryAku buka dan tutup?', answer='Dari outlet.', category='lokasi',
                 aliases=['jam operasional', 'tutup jam berapa'], canonical_key='hours', response_key='hours'),
            dict(question='Berapa harga laundry kiloan dan satuan?', answer='Dari layanan.', category='harga',
                 aliases=['daftar tarif laundry', 'harga per kilo'], canonical_key='prices', response_key='prices'),
            dict(question='Apakah ada biaya tambahan laundry?', answer='Dari biaya.', category='harga',
                 aliases=['ongkos tambahan', 'tambahan biaya'], canonical_key='fees', response_key='fees'),
            dict(question='Apakah ada promo atau diskon laundry aktif?', answer='Dari promo.', category='promo',
                 aliases=['promo sekarang', 'diskon hari ini'], canonical_key='promos', response_key='promos'),
        ])
        for message, source in [
            ('Alamat', 'location'), ('alamatnya di mana?', 'location'), ('lokasinya dimana', 'location'),
            ('halo alamatnya di mana?', 'location'), ('harganya berapa', 'prices'),
            ('biaya tambahan', 'fees'), ('biayanya berapa', 'fees'),
            ('promonya apa', 'promos'), ('diskonnya berapa', 'promos'), ('bukanya jam berapa', 'hours'),
        ]:
            with self.subTest(message=message):
                result = self.client.post('/cosine-similarity', json={'message': message}, headers=self.headers).json()
                self.assertTrue(result['is_confident'], result)
                self.assertEqual(result['response_key'], source)
        for message in ['harganya tiket bioskop', 'bukanya file pdf', 'transfer file']:
            with self.subTest(message=message):
                result = self.client.post('/cosine-similarity', json={'message': message}, headers=self.headers).json()
                self.assertFalse(result['is_confident'])
                self.assertEqual(result['resolution_path'], 'out_of_domain')

