# UX Knowledge Base untuk nominal — 3 Oktober 2026

Pembaruan terbaru untuk status publikasi owner, Export/Import Knowledge Base, dan urutan Pantauan Mesin tersedia di [PERBAIKAN-KB-BACKUP-MESIN-20261003.md](PERBAIKAN-KB-BACKUP-MESIN-20261003.md). Istilah “Perlu verifikasi / arsip” pada laporan berikut kini menjadi “Draf / arsip”; tiga sakelar publikasi diganti satu pilihan status.

Melanjutkan [perbaikan chatbot lanjutan](PERBAIKAN-CHATBOT-LANJUTAN-20261003.md). Fokusnya adalah mencegah harga, biaya tambahan, dan diskon menjadi dua daftar angka yang harus diperbarui pemilik.

## Perilaku baru

- Daftar awal membuka tab **Digunakan chatbot**, yaitu FAQ aktif, publik, dan tidak perlu verifikasi. Tab **Perlu verifikasi / arsip** dan **Semua FAQ** tetap tersedia. Sebanyak 165 FAQ lama tetap tersimpan dan belum disetujui; angka lama tidak ditampilkan di daftar sebagai jawaban pelanggan.
- Tabel menjelaskan sumber jawaban dan menampilkan satu **Status penggunaan**. Untuk sumber Harga, Biaya Tambahan, dan Promo, kolom jawaban menjelaskan pengambilan data master, tanpa menampilkan salinan nominal.
- Pada ponsel, pertanyaan, sumber jawaban, dan status ditampilkan bersama dalam satu kolom sehingga sumber nominal terbaca tanpa menggeser tabel ke samping.
- Formulir menempatkan **Sumber jawaban** sebelum **Teks jawaban FAQ**. Memilih sumber `prices`, `fees`, atau `promos` menyembunyikan kolom teks manual dan menghilangkan kewajiban mengisi jawaban manual.
- Panel sumber nominal memberi tautan **Kelola Layanan & Harga**, **Kelola Biaya Tambahan**, atau **Kelola Promo**, serta pratinjau yang dapat dibuka. Pratinjau mengambil data saat formulir dimuat/diperbarui dan tidak disimpan ke FAQ. Pelanggan tetap mendapatkan data saat permintaan chatbot berlangsung.
- Beralih dari sumber nominal ke teks manual mengosongkan teks jawaban sehingga pemilik harus menulis jawaban yang memang ingin diterbitkan.
- Validasi formulir di server menolak format nominal manual seperti `Rp 8.000`, `IDR 8000`, `8000/kg`, `8 ribu`, `10%`, dan `10 persen` jika sumber kosong. Angka kebijakan seperti `3 kg` dan `24 jam` tetap dapat ditulis. Kategori Harga tidak otomatis dipaksa menjadi daftar tarif karena FAQ minimum berat juga memakai kategori tersebut.

## Penyimpanan dan jawaban chatbot

Penyimpanan model untuk ketiga sumber nominal selalu menghasilkan keterangan sumber tanpa angka, termasuk jika nilai harga disisipkan ke kolom tersembunyi. Payload sinkronisasi juga memakai keterangan sumber ini untuk entri dinamis yang sudah tersimpan sebelumnya. Kontrak FastAPI tetap menerima teks jawaban nonkosong; nominal tidak ikut menjadi dokumen TF-IDF.

Resolver tetap membaca layanan/biaya aktif dan promo yang sedang berlaku. Sumber dinamis yang kosong tidak memakai tarif lama. Teks FAQ manual yang mengandung format nominal juga ditahan oleh resolver dan diarahkan ke kasir, sebagai perlindungan untuk entri lama yang mungkin dipublikasikan di luar formulir.

FAQ arsip asli tidak dihapus atau otomatis dipublikasikan. Pemilik dapat meninjau teks asli melalui formulir, memilih sumber master yang benar, lalu menentukan status publik/verifikasinya. Tidak ada migrasi skema, perubahan tarif master, promo, biaya tambahan, atau tagihan order usaha. Snapshot transaksi tetap mengikuti aturan audit sebelumnya.

## Verifikasi

- Laravel: **95 tes, 607 assertions**, suite penuh lulus. Tujuh tes baru mencakup pembuatan ketiga sumber tanpa jawaban manual, penyimpanan/sinkronisasi teks dinamis tanpa nominal, validasi teks manual, perpindahan ke sumber teks, pemisahan arsip, dan pratinjau perubahan master.
- Integrasi HTTP Laravel–FastAPI: **24 skenario lulus**. Sinkronisasi dan diagnostik menunjukkan **38 FAQ pelanggan** di kedua layanan, dengan **165 entri perlu verifikasi** di Laravel.
- Pemeriksaan browser desktop **1440×980 (tema gelap)** dan ponsel **390×844 (tema terang)** lulus melalui `scripts/knowledge_nominal_qa.cjs`, tanpa error JavaScript pada pemeriksaan akhir. Ketiga sumber nominal, pratinjau, tautan master, perpindahan ke teks manual, serta tampilan arsip diperiksa. Hasil dan screenshot tersedia di `docs/verification/knowledge-nominal-*`. Pemeriksaan tidak menyimpan FAQ atau nominal ke database usaha.
- Regresi browser untuk informasi alamat juga lulus pada desktop/ponsel melalui `scripts/chatbot_followup_qa.cjs`, dengan label tabel diperbarui mengikuti UX baru.
- Setelah perapian tabel ponsel, tujuh tes UX nominal diulang dan tetap lulus (**83 assertions**).

Pengiriman WhatsApp nyata tidak termasuk pengujian ini. Bobot/threshold cosine dan aturan transaksi tidak diubah.

```powershell
cd backend-laravel
php artisan test --compact
php artisan chatbot:sync-knowledge-base
php artisan chatbot:diagnose
php artisan view:cache
php artisan filament:cache-components
cd ..
.\backend-fastapi\venv\Scripts\python.exe scripts/chatbot_http_qa.py
node scripts/knowledge_nominal_qa.cjs
node scripts/chatbot_followup_qa.cjs
```

Cadangan sumber sebelum perubahan ada di `.codex-backups/knowledge-nominal-ux-20261003`.
