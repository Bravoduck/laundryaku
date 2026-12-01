# Perbaikan chatbot lanjutan — 3 Oktober 2026

Istilah dan formulir publikasi terbaru, Export/Import, serta kesesuaian urutan mesin dijelaskan di [PERBAIKAN-KB-BACKUP-MESIN-20261003.md](PERBAIKAN-KB-BACKUP-MESIN-20261003.md). Tiga sakelar pada tabel penjelasan historis di bawah kini diganti satu Status publikasi; kebutuhan verifikasi lama ditampilkan sebagai Draf.

Perbaikan berikutnya khusus UX dan penyimpanan nominal tersedia di [PERBAIKAN-KNOWLEDGE-NOMINAL-20261003.md](PERBAIKAN-KNOWLEDGE-NOMINAL-20261003.md). Formulir sumber harga/biaya/promo kini tidak memerlukan teks jawaban manual dan daftar awal memisahkan FAQ pelanggan dari arsip.

Laporan ini melanjutkan [IMPLEMENTASI-CHATBOT.md](IMPLEMENTASI-CHATBOT.md) dan [AUDIT-PROJECT-20261003.md](AUDIT-PROJECT-20261003.md), berdasarkan kasus pertanyaan `Alamat` berhasil tetapi `alamatnya di mana` ditolak.

## Arti Knowledge Base dan FAQ

Knowledge Base adalah kumpulan pengetahuan chatbot; pada aplikasi ini isinya berupa FAQ. Satu baris FAQ menyimpan satu maksud pertanyaan, jawaban, variasi bahasa, serta sumber jawaban. Contoh: FAQ alamat dapat mengenali pertanyaan utama dan beberapa variasi yang bermaksud sama. `ID FAQ` adalah identitas FAQ, bukan modul pengetahuan terpisah.

| Kolom | Fungsi |
| --- | --- |
| Aktif | Mengaktifkan atau menonaktifkan entri tanpa menghapusnya. |
| Publik | Mengizinkan entri dipakai sebagai jawaban pelanggan. Entri privat tetap tersimpan untuk pemilik. |
| Perlu verifikasi | Menahan entri dari chatbot sampai pemilik memeriksa isinya. Tanda aktif pada kolom ini berarti belum boleh digunakan. |
| Sumber data | Menentukan sumber jawaban. Harga, biaya, promo, dan profil outlet memakai data aplikasi terbaru. Tanpa sumber, chatbot memakai teks jawaban FAQ. Beberapa pilihan lain memakai aturan/config aplikasi. |

FAQ hanya dipakai jika **Aktif = ya, Publik = ya, Perlu verifikasi = tidak**. Pemeriksaan dilakukan saat sinkronisasi dan kembali saat menjawab agar indeks lama tidak menampilkan entri yang sudah dicabut. Database lokal masih memiliki 38 FAQ pelanggan dan 165 entri lama yang menunggu verifikasi; perbaikan ini tidak otomatis menyetujui entri lama.

Panel sekarang memiliki penjelasan di atas tabel, keterangan formulir dan tooltip kolom, serta nama sumber yang mudah dibaca. Sumber kosong ditampilkan sebagai `Teks Knowledge Base`.

## Sumber nominal yang disarankan

Alur yang dipakai tetap: **pertanyaan → normalisasi dan cosine FAQ → sumber jawaban → data database saat permintaan berlangsung → jawaban pelanggan**.

Knowledge Base membantu mengenali maksud pertanyaan. Nominal berasal dari master Layanan & Harga, Biaya Tambahan, dan Promo. Alamat/jam/kontak berasal dari Pengaturan Outlet. FAQ dengan sumber tersebut tidak menggunakan nominal lama di kolom jawaban. Perubahan nominal tidak perlu disalin ke FAQ dan tidak membutuhkan rebuild indeks. Tombol Sinkronkan FAQ memperbarui indeks pengenalan pertanyaan jika FAQ/alias/statusnya berubah.

Pemilik perlu memilih sumber yang benar ketika membuat FAQ baru tentang nominal; FAQ dengan sumber kosong masih menggunakan teks manual. FAQ kebijakan seperti minimum berat atau penanganan noda dapat memakai teks yang sudah disetujui, tanpa mengarang tarif atau kebijakan.

Perubahan master harga tidak berarti mengubah tagihan order yang sudah disepakati. Snapshot transaksi tetap mengikuti aturan operasional hasil audit sebelumnya.

## Penyebab dan perbaikan

1. Sebelum perubahan, `alamatnya di mana` sudah menemukan kandidat `location` dengan skor **0,6069**, tetapi pemeriksaan cakupan hanya mengenali kata mentah `alamat`. Stemming dilakukan untuk pencarian, sementara kata `alamatnya` tetap gagal melewati pemeriksaan cakupan. Normalisasi kini menghapus akhiran `-nya` khusus pada kosakata bisnis sebelum pemeriksaan cakupan, serta menyamakan `dimana` dengan `di mana`. Laravel juga menormalisasi variasi ini sebelum aturan sapaan sehingga `halo alamatnya di mana?` tetap diproses sebagai pertanyaan bisnis.
2. Kata `biaya`, `tambahan`, dan `kontak` ditambahkan pada kosakata cakupan. Sebelumnya `biaya tambahan` memiliki kandidat `fees` dengan skor **0,7119**, tetapi ditolak sebagai di luar topik karena tidak ada kata cakupan yang cocok.
3. Diagnostik respons `out_of_domain` kini menyimpan hasil FastAPI yang sebenarnya. Sebelumnya panel menganggap respons ini melewati aturan lokal tanpa FastAPI, meskipun cosine sudah dihitung.
4. Jawaban biaya tambahan tipe `per_kg` dan `per_item` kini mencantumkan `/kg` dan `/item`; tipe tetap dan gabungan mempertahankan format yang sesuai.

Bobot 0,7/0,3, threshold 0,24, margin 0,015, negasi, pemeriksaan atribut, serta pembatasan data pelanggan tetap digunakan. Perbaikan bahasa tidak menambahkan alias kasus pengujian ke database atau mengubah dataset evaluasi lama.

## Bukti pengujian

- Laravel: **88 tes, 524 assertions**, seluruh suite lulus. Tes tambahan memeriksa alamat yang berubah, sapaan dengan akhiran, perubahan biaya dan satuannya, perubahan diskon, promo mendatang/kedaluwarsa, serta diagnostik penolakan cakupan. Perubahan nominal diuji pada SQLite terisolasi; harga/order usaha tidak diubah.
- Python: **17 tes**, lulus. Regresi mencakup variasi alamat/harga/biaya/promo/jam dan memastikan `harganya tiket bioskop`, `bukanya file pdf`, serta `transfer file` tetap ditolak.
- HTTP Laravel–FastAPI lokal: **24 skenario** lulus. Sepuluh pertanyaan dibandingkan dengan resolver database yang membaca data publik aplikasi saat pengujian. Respons pelanggan tidak membocorkan diagnostik internal.
- FastAPI lokal sudah dimuat ulang dengan kode terbaru; cache tampilan dan komponen panel sudah diperbarui. Diagnostik memastikan jumlah FAQ Laravel dan FastAPI sama, yaitu 38.
- Chrome lokal: keterangan Knowledge Base, nama sumber alamat, serta tiga variasi pertanyaan alamat diperiksa pada desktop 1440×980 dan ponsel 390×844. Jawaban ketiganya sama; tidak ada error JavaScript. Bukti ada di `verification/chatbot-followup-browser-20261003.json` dan PNG `knowledge-followup-*`/`chatbot-followup-*`. Browser terintegrasi sesi tidak memiliki tool eksekusi yang tersedia, sehingga pemeriksaan memakai Playwright QA/Chrome lokal yang sudah terpasang. Script menutup sidebar ponsel sebelum menguji formulir.

Hasil HTTP terbaru:

| Pertanyaan | Sumber | Respons | Skor |
| --- | --- | --- | --- |
| Alamat | Alamat outlet | matched | 0,5026 |
| alamatnya di mana? | Alamat outlet | matched | 0,6642 |
| lokasinya dimana | Alamat outlet | matched | 0,4973 |
| halo alamatnya di mana? | Alamat outlet | matched | 0,5438 |
| harganya berapa | Harga layanan | matched | 0,5128 |
| biaya tambahan | Biaya tambahan | matched | 0,7119 |
| biayanya berapa | Biaya tambahan | matched | 0,3222 |
| promonya apa | Promo berlaku | matched | 0,4753 |
| diskonnya berapa | Promo berlaku | matched | 0,3598 |
| bukanya jam berapa | Jam outlet | matched | 0,6736 |

Evaluasi ulang pada **88 contoh pengembangan yang sama** tetap menghasilkan akurasi kandidat 96,05%, precision jawaban diterima 98,53%, cakupan jawaban benar 88,16%, dan nol penerimaan keliru dari 12 contoh di luar cakupan. Ini dataset sintetis pengembangan, belum penilaian pelanggan nyata atau hasil final skripsi. Skor cosine mengukur kesamaan vektor teks, bukan persentase kebenaran jawaban; lihat [dokumentasi scikit-learn](https://scikit-learn.org/stable/modules/metrics.html#cosine-similarity).

Artefak: `verification/chatbot-http.json`, `verification/chatbot-followup-browser-20261003.json`, dan `../backend-fastapi/evaluation/report-chatbot-followup-20261003.json`. Pengiriman pesan WhatsApp nyata tidak diuji.

## Mengulang pengujian

```powershell
cd backend-laravel
php artisan test --compact
php artisan chatbot:diagnose
cd ../backend-fastapi
.\venv\Scripts\python.exe -m unittest discover -s tests -q
.\venv\Scripts\python.exe evaluate.py --output evaluation/report-chatbot-followup-20261003.json
cd ..
.\backend-fastapi\venv\Scripts\python.exe scripts/chatbot_http_qa.py
node scripts/chatbot_followup_qa.cjs
```

Tahap berikutnya untuk meningkatkan kualitas adalah mengumpulkan pertanyaan pelanggan yang disamarkan dan dilabeli pemilik, memisahkan data pengembangan/validasi/pengujian akhir, memeriksa FAQ yang belum disetujui, dan menguji alur WhatsApp dengan nomor penguji. Menambah banyak FAQ yang tumpang tindih atau menurunkan threshold tanpa evaluasi dapat menghasilkan jawaban yang semakin sering diterima tetapi salah.
