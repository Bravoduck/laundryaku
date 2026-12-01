import unittest

import test_api_contract as contract


class OutletStatusTest(unittest.TestCase):
    setUp = contract.ApiContractTest.setUp
    tearDown = contract.ApiContractTest.tearDown
    sync = contract.ApiContractTest.sync

    def test_holiday_questions_are_in_domain_and_resolve_dynamic_outlet_status(self):
        self.sync([
            dict(question='Apakah LaundryAku sedang buka atau libur?',
                 answer='Mohon maaf, outlet sedang libur. Terima kasih atas pengertian Anda.',
                 category='lokasi', canonical_key='outlet-status', response_key='outlet_status',
                 aliases=['laundry sedang libur', 'libur kapan', 'apakah besok libur', 'hari ini tutup']),
            dict(question='Jam berapa LaundryAku buka dan tutup?', answer='Jadwal mengikuti pengaturan outlet.',
                 category='lokasi', canonical_key='hours', response_key='hours', aliases=['jam operasional']),
        ])
        for message in ['libur kapan', 'apakah besok libur', 'laundry sedang libur', 'hari ini tutup']:
            with self.subTest(message=message):
                result = self.client.post('/cosine-similarity', json={'message': message}, headers=self.headers).json()
                self.assertTrue(result['is_confident'], result)
                self.assertEqual('outlet_status', result['response_key'])
                self.assertNotEqual('out_of_domain', result['resolution_path'])


if __name__ == '__main__':
    unittest.main()
