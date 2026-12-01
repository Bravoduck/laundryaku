# Implementasi chatbot LaundryAku

Alur Knowledge Base terbaru menggunakan Draf/Dipublikasikan/Privat/Nonaktif, dengan Export/Import dan urutan mesin bersama. Lihat [PERBAIKAN-KB-BACKUP-MESIN-20261003.md](PERBAIKAN-KB-BACKUP-MESIN-20261003.md); uraian verifikasi pemilik pada riwayat di bawah memakai istilah lama.

UX terbaru untuk FAQ harga, biaya, dan diskon tersedia di [PERBAIKAN-KNOWLEDGE-NOMINAL-20261003.md](PERBAIKAN-KNOWLEDGE-NOMINAL-20261003.md): sumber master tanpa input nominal manual, pratinjau database, dan pemisahan arsip.

Perbaikan lanjutan untuk variasi `alamatnya di mana`, penjelasan kolom Knowledge Base, serta pengujian nominal database tersedia di [PERBAIKAN-CHATBOT-LANJUTAN-20261003.md](PERBAIKAN-CHATBOT-LANJUTAN-20261003.md).

Audit ulang tanggal **3 Oktober 2026**, perbaikan tambahan, dan bukti pengujiannya tersedia di [AUDIT-PROJECT-20261003.md](AUDIT-PROJECT-20261003.md). Bagian hasil di bawah mencatat implementasi sebelumnya; gunakan laporan audit untuk keadaan terbaru.

Perubahan ini berfokus pada chatbot WhatsApp berbasis cosine similarity dan panel admin. Tidak ada model generatif/LLM tambahan. Dashboard menyimpan data laundry; chatbot mengambil hanya informasi pelanggan yang diizinkan.

## Alur dan peran cosine similarity

1. Gateway memeriksa pesan pribadi WhatsApp, mengabaikan pesan grup/status/riwayat, menghindari pemrosesan ganda, dan menjaga urutan pesan setiap percakapan.
2. Laravel menangani moderasi, sapaan, arahan order di outlet, dan pengecekan status order yang membutuhkan kepemilikan nomor.
3. Pertanyaan FAQ masuk ke FastAPI: normalisasi bahasa, stopword dengan negasi yang dipertahankan, stemming Sastrawi, TF-IDF kata unigram/bigram dan karakter 3–5 gram, lalu cosine similarity.
4. Mode standar menggunakan `0,7 × cosine kata + 0,3 × cosine karakter`. Pemeriksaan konsistensi preferensi pewangi, jenis layanan, dan istilah status diterapkan setelah menghitung cosine. Skor mentah dan faktor konsistensinya ditampilkan terpisah di Uji Chatbot.
5. Confidence membutuhkan skor minimal 0,24, selisih kandidat FAQ berbeda minimal 0,015, dan pertanyaan yang berada dalam cakupan laundry. Angka ini adalah konfigurasi operasional sementara; belum merupakan threshold yang divalidasi menggunakan pelanggan nyata.
6. Laravel memeriksa lagi apakah FAQ terpilih masih aktif, publik, dan tidak memerlukan verifikasi. Jawaban dinamis mengambil data admin saat permintaan berlangsung, bukan harga lama dalam teks KB.

Sapaan, moderasi, dan pencarian status dari database tidak dihitung sebagai keberhasilan cosine. Respons lokal memakai skor 0, dan diagnostiknya menunjukkan bahwa FastAPI tidak digunakan.

## Knowledge base dan data yang dibaca

Terdapat 38 FAQ utama dengan variasi pertanyaan. Sebanyak 165 jawaban bawaan lama yang masih sama dengan snapshot awal ditandai `needs_review=true` dan `is_public=false`; teks dan ID lamanya tetap tersimpan. FAQ yang telah diedit pemilik tidak diarsipkan berdasarkan pencocokan pertanyaan dan jawaban yang sama.

Pemilik dapat mengatur pertanyaan, variasi pertanyaan, kata kunci, ID FAQ, sumber jawaban, status aktif/publik, dan kebutuhan verifikasi di Knowledge Base. Harga, layanan aktif, promo yang sedang berlaku, biaya tambahan, alamat, jam operasional, kontak, dan metode pembayaran memiliki sumber jawaban khusus. Data rekening, rincian mesin internal, histori pendapatan, dan data pelanggan lain tidak dipublikasikan.

Status order hanya dapat dicari dari nomor WhatsApp yang tercatat pada order. Mengetik nomor orang lain atau mengetahui Order ID saja tidak memberi akses. Identitas `@lid` harus dipetakan ke nomor WhatsApp oleh gateway; LID yang belum terpetakan hanya dapat menggunakan informasi umum.

Pembayaran dilakukan di kasir dengan tunai, QRIS, atau transfer di kasir. Bot tidak memberikan rekening, menyediakan link pembayaran, menerima bukti transfer, atau menandai order lunas. Pencatatan lunas tetap dilakukan petugas.

Kartu stempel belum tersedia. FAQ tidak menjanjikan garansi 24 jam, minimum 3 kg, layanan khusus, sterilisasi, atau kebijakan lain yang belum disetujui pemilik. Permintaan perawatan dan komplain diarahkan ke petugas; bot belum menyimpan atau meneruskan laporan tersebut.

Menyimpan FAQ menandai revisi untuk disinkronkan, sehingga halaman admin tidak menunggu rebuild NLP. Sinkronisasi dicoba pada pertanyaan berikutnya dengan pembatasan percobaan ketika FastAPI tidak tersedia. Pemilik dapat memakai tombol **Sinkronkan FAQ** atau perintah CLI. Snapshot disimpan secara atomik sebelum model baru dipakai; kegagalan penulisan tidak mengganti model lama.

## Menjalankan aplikasi

Aktifkan MySQL XAMPP. Dependensi Laravel dan virtual environment Python harus tersedia. Dari direktori proyek:

```powershell
.\scripts\start_local_services.ps1
```

Script menyiapkan token internal yang sama di tiga `.env` tanpa menampilkan nilainya, mengoptimalkan cache route/tampilan/komponen/ikon, dan menjalankan Laravel serta FastAPI pada loopback. OPcache diaktifkan untuk proses PHP ini jika tersedia, tanpa mengubah `php.ini` global. Port yang sudah dipakai tidak dihentikan. Setelah mengubah route atau komponen Filament, jalankan script lagi agar cache diperbarui. Setelah mengubah Python, restart proses FastAPI milik proyek.

Dashboard: <http://127.0.0.1:8000/admin>. Pemilik dapat membuka **Chatbot → Uji Chatbot** untuk melihat jawaban, skor, preprocessing, dan tiga kandidat teratas tanpa mengirim pesan WhatsApp.

Untuk instalasi yang belum menerapkan migrasi baru:

```powershell
cd backend-laravel
php artisan migrate --path=database/migrations/2026_10_02_120000_add_customer_knowledge_metadata.php
php artisan chatbot:curate-knowledge --archive-legacy
php artisan chatbot:sync-knowledge-base
php artisan chatbot:diagnose
```

Migrasi dan kurasi tersebut sudah diterapkan pada database lokal proyek saat implementasi ini. Perintah kurasi membuat cadangan KB di `storage/app/private/chatbot-backups`. Seeder customer mempertahankan FAQ yang sudah ada berdasarkan ID FAQ; perintah ini tidak mengubah order, pembayaran, harga layanan, akun pengguna, atau keadaan mesin. Jangan memakai `migrate:fresh`/seluruh DatabaseSeeder untuk memperbarui database yang sudah berisi data.

WhatsApp dijalankan terpisah menggunakan `start-whatsapp.bat` atau `npm start` di `backend-whatsapp`. Pengujian implementasi ini tidak menjalankan koneksi WhatsApp nyata atau mengirim pesan pelanggan. Nomor pelanggan harus dicatat dengan benar oleh kasir agar pengecekan status berhasil.

## Hasil verifikasi

- Laravel: 63 pengujian lulus pada suite penuh; pemeriksaan tambahan terhadap pengalihan login tamu juga lulus.
- Python: 13 pengujian lulus, termasuk otorisasi internal, negasi, pembatasan KB, snapshot atomik, dan pemilihan FAQ status.
- Gateway: 5 pengujian lulus untuk urutan pesan, deduplikasi, penyaringan jenis pesan, identitas LID, dan token.
- Build frontend berhasil. Chrome lokal berhasil melakukan navigasi SPA serta simulasi harga dari database, tanpa error JavaScript.
- Sampel navigasi setelah pemanasan cache mencapai Knowledge Base 692 ms dan Uji Chatbot 320 ms. Pengulangan setelah pengujian lain mencatat 1.710 ms dan 1.466 ms; performa masih dipengaruhi cache dan beban mesin. Ini bukan jaminan seluruh halaman atau perangkat memiliki waktu yang sama. Data pengukuran terakhir tersimpan di `docs/verification/dashboard-browser.json`.
- Pengujian API lokal tersedia melalui `scripts/chatbot_http_qa.py`; hasilnya ditulis ke `docs/verification/chatbot-http.json`.

Optimasi dashboard mencakup SPA, penghapusan indikator dengan waktu tampil buatan, penundaan pemuatan widget mesin, interval polling 30 detik, penggabungan query statistik, serta perhitungan posisi antrean dalam query daftar order. Pengujian memastikan daftar posisi antrean tidak melakukan satu query tambahan untuk setiap order.

## Evaluasi untuk skripsi dan pekerjaan berikutnya

`backend-fastapi/evaluate.py` membandingkan tiga mode skor pada indeks dan dataset pengembangan yang sama. Dataset berisi 76 pertanyaan laundry dan 12 pertanyaan di luar cakupan/kurang jelas. Dataset ini dibuat untuk diagnosis pengembangan, bukan sampel pelanggan nyata atau validasi skripsi. Mode `word_cosine` dan `hybrid` memakai pemeriksaan konsistensi yang sama; mode hybrid hanya memiliki komponen overlap apabila keywords diisi. Ini bukan perbandingan lengkap terhadap versi lama aplikasi.

Hasil pengembangan terakhir untuk mode cosine kata+karakter: kandidat FAQ teratas benar pada 96,05% pertanyaan laundry, precision jawaban yang diterima 98,53%, dan cakupan jawaban benar yang diterima 88,16%. Tidak ada pertanyaan dari 12 contoh di luar cakupan yang diterima. Beberapa pertanyaan tetap membutuhkan klarifikasi, dan masih ada kesalahan pemilihan FAQ. Laporan lengkap, fingerprint kode, dan fingerprint dataset tersimpan di `backend-fastapi/evaluation/report.json`.

Urutan pekerjaan lanjutan yang paling penting:

1. Pemilik memverifikasi alamat, jam, layanan aktif, promo, serta FAQ lama sebelum dipublikasikan. Jumlah FAQ atau kategori terisi tidak membuktikan kebenaran kebijakan usaha.
2. Uji alur WhatsApp nyata dengan nomor milik penguji: nomor biasa/LID, Order ID milik sendiri dan orang lain, pesan ganda, koneksi putus, serta pergantian topik. Integrasi HTTP dan pengujian gateway terpisah belum membuktikan seluruh perilaku Baileys di akun WhatsApp nyata.
3. Kumpulkan pertanyaan pelanggan yang telah disamarkan dan beri label bersama pemilik/pembimbing. Pisahkan data pengembangan, validasi threshold, dan pengujian akhir. Jangan menambahkan pertanyaan pengujian akhir ke aliases untuk menaikkan hasil.
4. Laporkan hasil pencarian FAQ, moderasi, respons lokal, akses data order, latency seluruh alur, serta kepuasan pengguna secara terpisah. Catat threshold, bobot cosine, aturan konsistensi, versi KB, dan konfigurasi pengujian.
5. Perluas FAQ dari kesalahan atau kebutuhan pelanggan nyata. Prioritaskan maksud pertanyaan yang belum terwakili dan variasi bahasa yang relevan; penambahan jawaban generik yang tumpang tindih dapat memperburuk pemilihan kandidat.

Cadangan sumber backend sebelum perubahan tersedia di `.codex-backups/chatbot-dashboard-20261002-182928`. Isi cadangan dan file `.env` tidak dimaksudkan untuk dipublikasikan.
