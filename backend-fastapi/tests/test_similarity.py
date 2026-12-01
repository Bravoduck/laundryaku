import time
import unittest

from main import Query, get_best_answer, knowledge_base_status, preprocess, rebuild_knowledge_base_state


class FastApiSimilarityTest(unittest.TestCase):
    def setUp(self) -> None:
        self.rows = [
            {
                "question": "Berapa harga laundry per kilo?",
                "answer": "Harga laundry kiloan mulai dari Rp 8.000 per kg.",
                "category": "harga",
                "keywords": ["harga", "tarif", "kiloan"],
            },
            {
                "question": "Apakah ada promo laundry sekarang?",
                "answer": "Promo aktif mengikuti data terbaru dari panel admin.",
                "category": "promo",
                "keywords": ["promo", "diskon", "potongan"],
            },
            {
                "question": "Bagaimana cara cek status laundry?",
                "answer": "Kirim Order ID atau nomor WhatsApp yang dipakai saat pendataan order.",
                "category": "status",
                "keywords": ["status", "order id", "antrean", "nomor whatsapp"],
            },
        ]
        rebuild_knowledge_base_state(self.rows, source="unit_test", synced_at=time.time())

    def tearDown(self) -> None:
        rebuild_knowledge_base_state([], source="unit_test_cleanup", synced_at=time.time())

    def post_similarity(self, message: str) -> dict:
        return get_best_answer(Query(message=message))

    def test_price_query_with_abbreviation_matches_price_knowledge(self) -> None:
        payload = self.post_similarity("brp hrg laundry kiloan?")

        self.assertTrue(payload["is_confident"])
        self.assertEqual(payload["matched_question"], "Berapa harga laundry per kilo?")
        self.assertEqual(payload["category"], "harga")
        self.assertEqual(payload["data_count"], 3)
        self.assertEqual(payload["threshold"], 0.24)
        self.assertEqual(payload["top_matches"][0]["question"], "Berapa harga laundry per kilo?")

    def test_promo_query_matches_promo_knowledge(self) -> None:
        payload = self.post_similarity("ada diskon atau promo sekarang?")

        self.assertTrue(payload["is_confident"])
        self.assertEqual(payload["matched_question"], "Apakah ada promo laundry sekarang?")
        self.assertEqual(payload["category"], "promo")

    def test_status_query_matches_status_knowledge(self) -> None:
        payload = self.post_similarity("cek antrean pakai nomor whatsapp")

        self.assertTrue(payload["is_confident"])
        self.assertEqual(payload["matched_question"], "Bagaimana cara cek status laundry?")
        self.assertEqual(payload["category"], "status")

    def test_unrelated_query_is_low_confidence_but_still_debuggable(self) -> None:
        payload = self.post_similarity("resep nasi goreng pedas")

        self.assertFalse(payload["is_confident"])
        self.assertLess(payload["score"], payload["threshold"])
        self.assertEqual(payload["data_count"], 3)
        self.assertEqual(len(payload["top_matches"]), 3)

    def test_status_endpoint_exposes_sync_metadata(self) -> None:
        payload = knowledge_base_status()

        self.assertEqual(payload["status"], "success")
        self.assertEqual(payload["knowledge_base_status"], "ready")
        self.assertEqual(payload["data_count"], 3)
        self.assertEqual(payload["last_sync_source"], "unit_test")
        self.assertFalse(payload["is_stale"])

    def test_preprocessing_preserves_negation_tokens(self) -> None:
        self.assertIn("tanpa", preprocess("Apakah bisa tanpa pewangi?"))
        self.assertIn("belum", preprocess("Status laundry belum berubah"))


if __name__ == "__main__":
    unittest.main()
