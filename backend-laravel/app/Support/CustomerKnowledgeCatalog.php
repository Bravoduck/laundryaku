<?php

namespace App\Support;

use App\Services\OutletOperatingHours;

/** One canonical FAQ per meaning; aliases are customer wording, not new promises. */
class CustomerKnowledgeCatalog
{
    public static function rows(): array
    {
        $definitions = [
            ['prices', 'harga', 'Berapa harga laundry kiloan dan satuan?', ['brp hrg laundry', 'daftar tarif laundry', 'pricelist', 'harga per kilo', 'biaya cuci baju'], 'prices', 'Harga mengikuti layanan aktif yang tercatat di outlet.'],
            ['ironing-price', 'harga', 'Berapa harga setrika saja?', ['tarif gosok baju', 'biaya nyetrika per kg', 'harga setrika kiloan'], 'prices', 'Tarif setrika mengikuti daftar layanan aktif outlet.'],
            ['express-price', 'harga', 'Berapa tarif laundry express?', ['harga kilat', 'biaya cuci cepat', 'express berapa'], 'prices', 'Harga express mengikuti layanan aktif outlet.'],
            ['shoe-price', 'harga', 'Berapa harga cuci sepatu?', ['tarif laundry sneakers', 'biaya bersihkan sepatu'], 'prices', 'Tarif sepatu mengikuti daftar layanan aktif outlet.'],
            ['bedding-price', 'harga', 'Berapa biaya cuci selimut dan bed cover?', ['harga bedcover', 'tarif selimut', 'biaya sprei'], 'prices', 'Harga perlengkapan tidur mengikuti layanan aktif outlet.'],
            ['fees', 'harga', 'Apakah ada biaya tambahan laundry?', ['ongkos tambahan', 'biaya noda berat', 'extra charge', 'tambahan biaya'], 'fees', 'Biaya tambahan perlu dikonfirmasi petugas setelah memeriksa cucian.'],
            ['minimum', 'harga', 'Apakah laundry memiliki minimum berat?', ['minimal berapa kg', 'minimum kiloan', 'cuci satu kilo bisa', 'minimal 3 kg'], null, 'Ketentuan minimum berat perlu dikonfirmasi ke kasir. Bot tidak menetapkan minimum berat atau membulatkan tagihan.'],
            ['services', 'layanan', 'Layanan laundry apa saja yang tersedia?', ['jenis layanan', 'bisa cuci apa', 'pilihan laundry', 'layanan aktif'], 'services', 'Layanan tersedia mengikuti daftar aktif outlet.'],
            ['special-services', 'layanan', 'Apakah menerima dry cleaning, karpet, helm, tas atau stroller?', ['dry clean jas', 'cuci karpet', 'laundry helm', 'cuci tas', 'cuci boneka', 'cuci stroller'], 'services', 'Ketersediaan layanan khusus mengikuti daftar layanan aktif. Jenis bahan dan penanganan dikonfirmasi ke kasir.'],
            ['regular-time', 'layanan', 'Berapa lama laundry reguler selesai?', ['durasi kiloan', 'estimasi cuci biasa', 'reguler berapa hari'], 'regular_time', 'Waktu selesai merupakan estimasi dan dipengaruhi antrean serta kondisi cucian.'],
            ['express-time', 'layanan', 'Berapa lama laundry express selesai?', ['kilat berapa jam', 'cuci cepat selesai kapan', 'express bisa hari ini'], 'express_time', 'Ketersediaan express dan estimasi akhir dikonfirmasi petugas.'],
            ['separate', 'perawatan', 'Apakah cucian pelanggan dicampur?', ['pisah cucian', 'dicampur pelanggan lain', 'cuci terpisah'], null, 'Sampaikan permintaan pemisahan cucian kepada kasir. Petugas akan menjelaskan proses dan ketentuannya; bot tidak menjanjikan proses yang belum dikonfirmasi.'],
            ['no-perfume', 'perawatan', 'Apakah bisa tanpa pewangi atau parfum?', ['jangan pakai pewangi', 'tidak mau parfum', 'tanpa parfum', 'alergi pewangi'], null, 'Bisa saya arahkan: sampaikan permintaan tanpa pewangi atau parfum kepada kasir saat menyerahkan cucian agar dicatat pada order. Bot belum menyimpan instruksi perawatan melalui chat.'],
            ['perfume', 'perawatan', 'Apakah boleh meminta aroma pewangi tertentu?', ['pilihan parfum', 'tambah pewangi', 'mau lebih wangi', 'aroma apa'], null, 'Pilihan pewangi dan ketersediaannya perlu dikonfirmasi ke kasir. Sampaikan preferensi Anda saat menyerahkan cucian.'],
            ['delicate', 'perawatan', 'Bagaimana penanganan pakaian berbahan khusus?', ['bahan sutra', 'batik', 'wol', 'pakaian mudah luntur', 'alergi deterjen', 'baju bayi'], null, 'Sampaikan jenis bahan, label perawatan, dan alergi kepada kasir. Petugas perlu memeriksa cucian sebelum menyetujui penanganan khusus.'],
            ['pet-hair', 'perawatan', 'Apakah menerima selimut yang terkena bulu anjing atau kucing?', ['bulu hewan pada selimut', 'bulu anjing', 'bulu kucing', 'bekas hewan peliharaan'], null, 'Informasikan bulu atau kotoran hewan kepada kasir sebelum menyerahkan cucian. Penerimaan dan penanganannya perlu dikonfirmasi setelah pemeriksaan.'],
            ['stain', 'keluhan', 'Apakah semua noda pasti hilang?', ['noda membandel', 'noda tinta', 'noda minyak', 'jaminan noda hilang'], null, 'Hasil pembersihan bergantung pada jenis noda, bahan, dan usia noda. Tidak semua noda dapat dihilangkan; petugas perlu memeriksa cucian terlebih dahulu.'],
            ['complaint', 'keluhan', 'Bagaimana cara menyampaikan komplain hasil laundry?', ['pakaian rusak', 'baju hilang', 'cucian kurang', 'hasil bau', 'keluhan layanan', 'kecewa hasil laundry'], 'complaint', 'Sampaikan keluhan ke kasir dengan nota atau Order ID dan rincian masalah.'],
            ['guarantee', 'keluhan', 'Apakah ada garansi cuci ulang atau penggantian pakaian?', ['garansi 24 jam', 'cuci ulang gratis', 'ganti rugi', 'klaim kerusakan'], null, 'Ketentuan cuci ulang atau penggantian perlu diperiksa petugas berdasarkan order dan kondisi cucian. Bot tidak menetapkan batas waktu, nilai penggantian, atau menjanjikan garansi.'],
            ['location', 'lokasi', 'Di mana alamat LaundryAku?', ['alamat outlet', 'lokasi laundry', 'dimana laundry', 'patokan toko'], 'location', 'Alamat mengikuti pengaturan outlet.'],
            ['hours', 'lokasi', 'Jam berapa LaundryAku buka dan tutup?', ['jam operasional', 'tutup jam berapa', 'buka hari minggu', 'hari sabtu buka', 'halo tutup jam berapa', 'jadwal hari senin', 'besok buka jam berapa'], 'hours', 'Jam operasional mengikuti jadwal harian dan jadwal khusus pada Pengaturan Outlet.'],
            ['outlet-status', 'lokasi', 'Apakah LaundryAku sedang buka atau libur?', ['laundry buka sekarang', 'hari ini buka', 'hari ini tutup', 'laundry sedang libur', 'libur kapan', 'apakah besok libur', 'toko buka atau tutup'], 'outlet_status', OutletOperatingHours::HOLIDAY_MESSAGE],
            ['contact', 'lokasi', 'Bagaimana menghubungi petugas laundry?', ['nomor admin', 'hubungi kasir', 'bicara manusia', 'minta petugas', 'kontak outlet'], 'contact', 'Silakan hubungi petugas outlet.'],
            ['parking', 'lokasi', 'Apakah ada parkir atau cabang laundry?', ['tempat parkir', 'cabang toko', 'outlet lain'], null, 'Informasi parkir atau cabang perlu dikonfirmasi kepada petugas outlet.'],
            ['payment', 'pembayaran', 'Bagaimana metode pembayaran laundry?', ['bayar pakai apa', 'tunai', 'qris', 'transfer bank', 'cash', 'pembayaran di kasir'], 'payment', 'Pembayaran dilakukan di kasir: tunai, QRIS, atau transfer di kasir. Bot tidak menerima pembayaran online.'],
            ['payment-time', 'pembayaran', 'Kapan pembayaran laundry dilakukan?', ['bayar saat ambil', 'bayar dulu', 'uang muka', 'kapan harus bayar'], 'payment', 'Waktu pembayaran dikonfirmasi petugas kasir sesuai order.'],
            ['payment-proof', 'pembayaran', 'Apakah bisa mengirim bukti transfer atau bayar melalui chatbot?', ['kirim bukti bayar', 'link pembayaran', 'rekening transfer', 'bayar online', 'nomor rekening'], 'payment', 'Bot tidak memproses pembayaran atau memverifikasi bukti transfer. Pembayaran dan pencatatan lunas dilakukan di kasir.'],
            ['promos', 'promo', 'Apakah ada promo atau diskon laundry aktif?', ['promo sekarang', 'diskon hari ini', 'syarat promo', 'voucher laundry', 'jumat berkah'], 'promos', 'Promo mengikuti data aktif dan masa berlaku di outlet.'],
            ['loyalty', 'promo', 'Apakah tersedia kartu stempel atau program member?', ['kartu stempel', 'poin pelanggan', 'membership', 'langganan bulanan', 'paket berlangganan'], null, 'Saat ini LaundryAku belum memiliki program kartu stempel. Informasi promo yang tersedia mengikuti promo aktif outlet.'],
            ['new-order', 'order', 'Bagaimana cara membuat order laundry?', ['cara laundry', 'daftar cucian', 'booking order', 'pesan lewat whatsapp', 'order baru'], null, 'Bawa cucian ke outlet agar petugas memeriksa dan menimbangnya, lalu membuat order dan nota. Chatbot membantu informasi dan pengecekan status.'],
            ['pickup', 'order', 'Apakah tersedia antar jemput laundry?', ['pickup delivery', 'jemput cucian', 'antar cucian', 'pengantaran'], null, 'Ketersediaan antar jemput, wilayah, dan biayanya perlu dikonfirmasi ke petugas. Bot tidak membuat pesanan antar jemput melalui chat.'],
            ['status-help', 'status', 'Bagaimana cara mengecek status order saya?', ['cek cucian', 'status laundry', 'cek order', 'order id', 'nomor nota'], null, 'Kirim Order ID dari nomor WhatsApp yang dicatat pada order. Bot hanya menampilkan order milik nomor pengirim. Jika nomor berbeda, hubungi kasir.'],
            ['queue-help', 'status', 'Bagaimana antrean laundry ditentukan?', ['urutan antrean', 'nomor antrean', 'prioritas express'], null, 'Antrean mengikuti order yang sudah didata petugas dan prioritas layanan. Posisi antrean dapat berubah saat order diproses.'],
            ['pending-status', 'status', 'Apa arti status menunggu atau pending?', ['masih menunggu', 'pending artinya', 'belum mulai proses'], null, 'Status menunggu berarti order sudah tercatat dan menunggu proses sesuai antrean. Gunakan Order ID untuk melihat status order Anda.'],
            ['processing-status', 'status', 'Apa arti status washing, drying dan ironing?', ['arti sedang dicuci', 'pengeringan artinya', 'sedang disetrika', 'proses laundry'], null, 'Washing berarti pencucian, drying berarti pengeringan, dan ironing berarti penyetrikaan. Tahap yang ditampilkan mengikuti pembaruan petugas.'],
            ['ready-status', 'status', 'Apa arti status ready atau siap diambil?', ['sudah ready', 'siap ambil artinya', 'cucian sudah selesai'], null, 'Ready berarti cucian siap diambil. Bawa nota atau Order ID dan selesaikan administrasi di kasir.'],
            ['late', 'status', 'Mengapa cucian terlambat atau belum selesai?', ['lewat estimasi', 'cucian lama sekali', 'molor', 'estimasi berubah'], null, 'Maaf jika Anda menunggu lebih lama. Estimasi dapat berubah sesuai antrean dan kondisi proses. Kirim Order ID untuk mengecek status terbaru atau hubungi petugas untuk kepastian.'],
            ['collection', 'order', 'Bagaimana cara mengambil cucian dan berapa lama boleh disimpan?', ['ambil laundry', 'titip cucian', 'batas penyimpanan', 'nota hilang', 'diwakilkan'], null, 'Bawa nota atau Order ID saat mengambil cucian. Pengambilan dengan perwakilan, nota hilang, dan batas penyimpanan perlu dikonfirmasi ke kasir.'],
            ['machines', 'mesin', 'Bagaimana proses dan ketersediaan mesin laundry?', ['mesin tersedia', 'kapasitas mesin', 'dryer laundry', 'suhu pengering', 'pengering panas'], null, 'Penggunaan mesin dan suhu mengikuti penanganan petugas serta jenis bahan. Bot tidak menampilkan rincian mesin internal atau menjamin waktu selesai berdasarkan mesin. Gunakan Order ID untuk mengecek progres cucian.'],
        ];

        return array_map(function (array $row): array {
            [$key, $category, $question, $aliases, $response, $answer] = $row;

            return [
                'canonical_key' => $key, 'question' => $question, 'answer' => $answer,
                'category' => $category, 'aliases' => $aliases, 'keywords' => [],
                'response_key' => $response, 'is_active' => true, 'is_public' => true, 'needs_review' => false,
            ];
        }, $definitions);
    }
}
