<?php

namespace App\Support;

class StaffPermissions
{
    public static function groups(): array
    {
        return [
            'WhatsApp' => [
                'whatsapp.view' => ['Lihat percakapan', 'Membaca riwayat chat dan lampiran pelanggan.', true],
                'whatsapp.reply' => ['Balas dan tangani chat', 'Ambil alih, balas, perpanjang waktu, dan selesaikan percakapan.', true],
                'whatsapp.media' => ['Kirim lampiran dan pesan suara', 'Mengirim foto, video, dokumen, audio, GIF, dan stiker.', true],
                'whatsapp.contacts' => ['Kelola penanda kontak', 'Membuat percakapan dan mengubah nama penanda pelanggan.', true],
                'whatsapp.interact' => ['Reaksi dan sematkan pesan', 'Memberi reaksi dan mengelola sematan pesan.', true],
                'whatsapp.forward' => ['Teruskan pesan', 'Meneruskan pesan ke percakapan pelanggan lain.', true],
                'whatsapp.delete' => ['Hapus pesan dari panel', 'Pesan diberi tanda dihapus. Isi aslinya tetap dapat diperiksa owner.', true],
                'whatsapp.quick_replies' => ['Kelola balasan cepat', 'Membuat, mengubah, dan menghapus templat balasan tim.', true],
                'whatsapp.device' => ['Kelola perangkat WhatsApp', 'Menautkan nomor, memulihkan koneksi, dan logout perangkat outlet.', false],
            ],
            'Order & pembayaran' => [
                'orders.view' => ['Lihat order', 'Melihat daftar, detail, dan riwayat order pelanggan.', true],
                'orders.create' => ['Terima order baru', 'Mencatat pelanggan dan cucian masuk.', true],
                'orders.correct' => ['Koreksi penerimaan', 'Mengoreksi data cucian sebelum diproses sesuai batasan transaksi.', true],
                'orders.process' => ['Proses cucian', 'Menjalankan tahapan cuci, kering, setrika, dan pengambilan.', true],
                'orders.notes' => ['Tambah catatan order', 'Menambahkan catatan operasional pada order aktif.', true],
                'orders.estimate' => ['Ubah estimasi selesai', 'Memperbarui waktu perkiraan penyelesaian order.', true],
                'orders.payments' => ['Catat pembayaran', 'Mencatat pembayaran pelanggan. Koreksi transaksi lunas tetap dilakukan owner.', false],
            ],
            'Mesin' => [
                'machines.view' => ['Lihat mesin laundry', 'Memeriksa status, kapasitas, dan antrean mesin.', true],
                'machines.manage' => ['Kelola operasional mesin', 'Mengubah status operasional dan menyelesaikan proses mesin.', true],
            ],
            'Dasbor' => [
                'dashboard.view' => ['Lihat dasbor', 'Melihat ringkasan operasional pada halaman utama.', true],
            ],
            'Chatbot' => [
                'chatbot.test' => ['Uji chatbot', 'Membuka Lab Chatbot untuk menguji jawaban.', true],
                'knowledge.view' => ['Lihat knowledge base', 'Membaca daftar pengetahuan chatbot.', true],
                'knowledge.manage' => ['Kelola knowledge base', 'Menambah, mengubah, dan menonaktifkan pengetahuan chatbot.', false],
            ],
            'Master laundry' => [
                'services.view' => ['Lihat layanan & harga', 'Membaca daftar layanan dan tarif laundry.', true],
                'services.manage' => ['Kelola layanan & harga', 'Menambah, mengubah, dan menonaktifkan layanan serta tarif.', false],
                'fees.view' => ['Lihat biaya tambahan', 'Membaca daftar biaya tambahan.', true],
                'fees.manage' => ['Kelola biaya tambahan', 'Menambah, mengubah, dan menonaktifkan biaya tambahan.', false],
                'promos.view' => ['Lihat promo', 'Membaca daftar promo yang aktif.', true],
                'promos.manage' => ['Kelola promo', 'Menambah, mengubah, dan menonaktifkan promo.', false],
                'outlet.view' => ['Lihat pengaturan outlet', 'Membaca profil, jam operasional, dan pengaturan outlet.', true],
                'outlet.manage' => ['Kelola pengaturan outlet', 'Mengubah profil, jam operasional, dan pengaturan outlet.', false],
            ],
        ];
    }

    public static function defaults(): array
    {
        $defaults = [];
        foreach (static::groups() as $permissions) {
            foreach ($permissions as $key => $definition) {
                $defaults[$key] = $definition[2];
            }
        }

        return $defaults;
    }

    public static function normalize(array $input): array
    {
        $result = [];
        foreach (static::defaults() as $key => $default) {
            $result[$key] = filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        foreach (['whatsapp' => 'whatsapp.view', 'orders' => 'orders.view', 'machines' => 'machines.view', 'knowledge' => 'knowledge.view', 'services' => 'services.view', 'fees' => 'fees.view', 'promos' => 'promos.view', 'outlet' => 'outlet.view'] as $prefix => $parent) {
            if (! $result[$parent]) {
                foreach ($result as $key => $enabled) {
                    if (str_starts_with($key, $prefix.'.')) {
                        $result[$key] = false;
                    }
                }
            }
        }
        if (! $result['whatsapp.reply']) {
            $result['whatsapp.media'] = $result['whatsapp.forward'] = false;
        }

        return $result;
    }
}
