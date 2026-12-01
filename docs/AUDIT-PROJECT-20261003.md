# Audit LaundryAku — 3 Oktober 2026

Perbaikan lanjutan untuk publikasi Knowledge Base, backup/restore, dan urutan Pantauan Mesin tersedia di [PERBAIKAN-KB-BACKUP-MESIN-20261003.md](PERBAIKAN-KB-BACKUP-MESIN-20261003.md). Sebutan verifikasi pemilik di hasil audit historis berikut kini ditampilkan sebagai draf.

Perbaikan UX nominal setelah audit tersedia di [PERBAIKAN-KNOWLEDGE-NOMINAL-20261003.md](PERBAIKAN-KNOWLEDGE-NOMINAL-20261003.md).

Kasus baru `alamatnya di mana`, penjelasan Knowledge Base, dan pengujian perubahan nominal ditangani dalam [PERBAIKAN-CHATBOT-LANJUTAN-20261003.md](PERBAIKAN-CHATBOT-LANJUTAN-20261003.md). Hasil audit di bawah tetap mencatat keadaan pada audit awal.

Audit ini mencakup kode Laravel, FastAPI dan gateway WhatsApp, database MySQL lokal, formulir Livewire, serta navigasi Chrome lokal. Dasarnya adalah `IMPLEMENTASI-CHATBOT.md`. Masalah yang ditemukan telah diperbaiki; hasil berikut menjelaskan cakupan yang benar-benar diuji, bukan jaminan bebas kesalahan untuk semua input, perangkat, dan kondisi produksi.

## 1. Knowledge Base, cosine similarity, dan moderasi

- Laravel dan FastAPI memakai 38 FAQ pelanggan yang sama. Sebanyak 165 FAQ lama masih perlu verifikasi pemilik dan tidak dipublikasikan. Semua migrasi lokal sudah diterapkan.
- TF-IDF kata dan karakter serta bobot 0,7/0,3, threshold 0,24, margin 0,015, negasi dan pemeriksaan konsistensi tetap digunakan.
- Variasi pendek yang disetujui pemilik, seperti `nomor admin`, sebelumnya bisa ditolak oleh pemeriksaan cakupan atau memiliki skor rendah akibat digabung dengan banyak alias. Sekarang frasa yang sama setelah normalisasi dibandingkan dengan vektor frasanya sendiri menggunakan vectorizer yang sama. Pencarian pertanyaan lain tetap memakai dokumen FAQ. `variant_index` pada diagnostik bernilai -1 untuk dokumen gabungan, 0 untuk pertanyaan utama, dan 1 atau lebih untuk alias. Alias yang sama pada dua FAQ berbeda tetap meminta klarifikasi.
- FAQ yang dihapus, dinonaktifkan, dijadikan privat atau belum diverifikasi diperiksa kembali di Laravel sehingga snapshot lama tidak membocorkan jawaban. Penyimpanan memakai revisi sebelum dan sesudah commit untuk mencegah sinkronisasi pada data yang belum selesai tersimpan.
- Moderasi mendeteksi angka pengganti huruf, pemisah, pengulangan dua atau lebih huruf dan sensor vokal (`g*bl*k`, `k*nt*l`). Pengecualian referensi bulu/kotoran hewan berlaku pada kemunculan kata tersebut; menyebut selimut atau bau tidak lagi membebaskan seluruh pesan dari moderasi.
- Status order dari database kini berskor 0, sesuai dokumentasi bahwa respons lokal tidak dihitung sebagai skor cosine.

Evaluasi ulang 88 contoh pengembangan pada dataset yang sama menghasilkan akurasi kandidat FAQ **96,05%**, precision jawaban yang diterima **98,53%**, dan cakupan jawaban benar yang diterima **88,16%**. Tidak ada penerimaan keliru pada 12 contoh di luar cakupan. Dataset tidak diubah untuk menaikkan angka; ini tetap diagnosis sintetis, bukan validasi pelanggan nyata atau hasil final skripsi. Laporan tersimpan di `backend-fastapi/evaluation/report-audit-20261003.json`.

## 2. Integrasi data dashboard dengan chatbot

Owner dan Staff memakai database yang sama. Perubahan operasional tidak perlu disalin ke Knowledge Base. Harga/layanan aktif, promo yang berlaku, biaya tambahan, alamat/patokan, jam buka, kontak, metode pembayaran, serta status/tagihan order milik pengirim diambil dari data aplikasi.

Tes memastikan penyimpanan formulir master mengubah sumber jawaban pelanggan, layanan/promo/fee nonaktif tidak ditampilkan, dan alur mesin sampai siap diambil terbaca oleh chatbot. Identitas nomor WhatsApp tetap wajib cocok untuk rincian order; mengetahui Order ID atau mengetik nomor orang lain tidak memberikan akses. Rekening, data pelanggan lain, akun pengguna, audit pembayaran dan rincian mesin internal tidak dipublikasikan.

## 3. Operasional dan Master Laundry

Perbaikan mencakup:

- Batas tarif/biaya/berat/item/kapasitas, diskon 0–100%, jumlah bulat dan urutan tanggal promo. Promo tanpa tanggal mulai tetap bisa disimpan. Namespace tipe tanggal promo juga diperbaiki.
- Pilihan kategori layanan Reguler, Express dan Satuan. Order baru menawarkan layanan aktif; layanan lama yang dipilih tetap tersedia pada formulir edit.
- Transaksi database untuk penyimpanan dashboard. Data order dan snapshot biaya tersimpan bersama. Formulir lama tidak mengembalikan status order, Order ID, tipe atau status mesin ke keadaan lama setelah proses berubah.
- Transisi operasional diperiksa kembali di server di dalam transaksi, dengan penguncian order dan mesin. Mesin yang sudah terpakai tidak dapat diberikan ke order kedua.
- Layanan Setrika Saja dapat langsung masuk tahap setrika, kemudian siap diambil. Order baru dibuat pada tahap pending/sudah diterima; tahap berikutnya lewat aksi operasional.
- Penyuntingan catatan/kontak mempertahankan tagihan yang disepakati setelah tarif master berubah. Perubahan rincian transaksi yang sudah lunas memerlukan koreksi pembayaran oleh pemilik. Promo kedaluwarsa tidak berlaku untuk order baru.
- Snapshot biaya tambahan lama tetap bisa disimpan dan diedit lagi meskipun tidak memiliki ID master biaya.
- Mesin dengan proses/riwayat order tidak dapat dihapus. Petugas dapat menonaktifkannya setelah selesai. Mesin manual tanpa order dapat diselesaikan melalui aksi mesin yang memeriksa keadaan terbaru.
- Pemeriksaan tampilan menggunakan relasi yang sudah dimuat, sehingga pengecekan aksi operasional tidak menambah query per tombol/per baris.

Pemeriksaan database lokal tidak menemukan tarif negatif, diskon tidak valid, tanggal promo terbalik, total order negatif, penugasan aktif ganda atau ketidaksesuaian penugasan dengan mesin/order. Ada **satu mesin manual berstatus proses tanpa order**. Status fisiknya tidak ditebak atau diubah oleh audit; aksi Selesaikan Proses tersedia untuk petugas setelah pemeriksaan mesin. Lihat `verification/data-integrity-20261003.json`.

## 4. Pengaturan Outlet

Profil outlet sudah terhubung untuk nama pada informasi alamat, alamat, patokan, kontak, jam hari kerja/akhir pekan dan metode pembayaran. Tes menghangatkan cache, menyimpan lewat formulir outlet, lalu memeriksa bahwa sumber jawaban menggunakan nilai baru. Cache dihapus lagi setelah commit agar pembacaan bersamaan tidak menyimpan profil lama.

Tulisan **Ubah Profil Toko** sebelumnya adalah label tautan edit. Kini baris profil langsung membuka formulir edit, disertai ikon dengan nama aksesibel dan tooltip **Ubah profil outlet**. Nama halaman diseragamkan menjadi Pengaturan Outlet.

Tidak semua kolom outlet otomatis menjadi jawaban pelanggan. Rekening tetap untuk petugas, slogan bukan sumber FAQ khusus, dan radius jemput adalah data perencanaan. Ketersediaan antar jemput tetap dikonfirmasi ke petugas; bot tidak membuat order jemput atau menjanjikan layanan dari radius saja.

## 5. Navigasi Owner dan Staff

Navigasi sidebar, riwayat mundur/maju browser dan Aksi Cepat diuji pada desktop 1440×980 dan ponsel 390×844. Menu master/Knowledge Base/Uji Chatbot tidak tampil bagi Staff dan rutenya ditolak pada tes otorisasi.

Tautan Aksi Cepat dan kartu perhatian kini memakai navigasi SPA. Widget mesin dimuat langsung untuk menghindari error komponen Livewire saat navigasi riwayat pada ponsel; polling tetap 30 detik. Error tersebut sempat tertangkap dalam audit dan tidak muncul pada pengujian ulang setelah perubahan.

24 perpindahan menu yang diukur pada pemeriksaan akhir berlangsung **338–1.098 ms**, seluruhnya tanpa pemuatan ulang dokumen. Hasil akhir tidak mencatat error JavaScript atau permintaan gagal. Formulir edit yang tersedia pada data lokal juga berhasil dibuka. Database lokal tidak memiliki order, sehingga formulir dan operasi order diuji pada SQLite terisolasi melalui Livewire, bukan dengan menambahkan order ke database usaha. Angka latency bukan jaminan untuk semua perangkat atau beban server.

## Hasil dan cara mengulang

- Laravel: **84 tes, 496 assertions**, suite penuh lulus; termasuk 21 tes audit baru.
- Python: **16 tes**, lulus.
- Gateway WhatsApp: **5 tes**, lulus.
- Build frontend Vite: berhasil.
- Integrasi HTTP lokal dan simulasi dashboard: berhasil.
- Database lokal: pemeriksaan integritas lulus dengan satu proses manual tanpa order yang dijelaskan di atas.

```powershell
cd backend-laravel
php artisan test --compact
php artisan chatbot:diagnose
npm run build
cd ../backend-fastapi
.\venv\Scripts\python.exe -m unittest discover -s tests -q
.\venv\Scripts\python.exe evaluate.py --output evaluation/report-audit-20261003.json
cd ../backend-whatsapp
npm test
cd ..
.\backend-fastapi\venv\Scripts\python.exe scripts/chatbot_http_qa.py
php scripts/audit_data_integrity.php
node scripts/dashboard_audit_qa.cjs
```

Script browser menggunakan instalasi Playwright QA lokal di `.codex-backups/local-qa/node_modules` dan Chrome. Kredensial penguji dapat diberikan lewat `QA_EMAIL`, `QA_STAFF_EMAIL` dan `QA_PASSWORD`. Pengujian formulir/operasional memakai database tes terisolasi; script browser/HTTP/integritas tidak membuat atau mengubah order usaha. Hasil browser tersedia di `verification/dashboard-audit-20261003.json`.

Cadangan sumber sebelum audit ada di `.codex-backups/audit-20261003`. Laravel/FastAPI lokal telah disiapkan ulang; FastAPI menggunakan kode terbaru.

## Batas verifikasi yang tersisa

Koneksi dan pengiriman pesan WhatsApp nyata tidak dijalankan. Deduplikasi, urutan pesan, LID dan token diuji pada gateway; hal ini belum membuktikan seluruh alur pada akun/perangkat WhatsApp nyata. Pemilik tetap perlu memverifikasi 165 FAQ lama serta kebenaran kebijakan/alamat/jam pada data usaha. Moderasi berbasis aturan tidak dapat menjamin mengenali semua bahasa kasar baru, dan cosine belum memiliki akurasi 100%. Uji pelanggan nyata dan validasi threshold tetap diperlukan untuk penilaian produksi/skripsi.
