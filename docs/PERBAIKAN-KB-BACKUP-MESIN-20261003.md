# Knowledge Base, backup/restore, dan urutan mesin — 3 Oktober 2026

Melanjutkan empat laporan sebelumnya: [implementasi chatbot](IMPLEMENTASI-CHATBOT.md), [audit proyek](AUDIT-PROJECT-20261003.md), [perbaikan chatbot](PERBAIKAN-CHATBOT-LANJUTAN-20261003.md), dan [UX nominal](PERBAIKAN-KNOWLEDGE-NOMINAL-20261003.md). Istilah verifikasi serta tiga sakelar publikasi dalam laporan lama digantikan oleh alur di bawah.

## Role dan publikasi FAQ

Knowledge Base tetap khusus **owner**. Staff mengoperasikan order dan mesin; staff tidak perlu mengelola atau menyetujui pengetahuan chatbot. Istilah lama “Perlu verifikasi pemilik” sebenarnya menandai konten bawaan/arsip yang belum diperiksa, bukan permintaan persetujuan dari role lain.

Formulir sekarang memiliki satu **Status publikasi**:

| Status | Pemakaian |
| --- | --- |
| Draf | Belum ditinjau atau belum siap; tidak digunakan chatbot. FAQ baru memakai status ini secara default. |
| Dipublikasikan | Owner telah meninjau isi FAQ; digunakan chatbot setelah disimpan. |
| Privat | Catatan internal yang tidak digunakan chatbot. |
| Nonaktif | FAQ dihentikan sementara tanpa dihapus. |

Alurnya: tulis pertanyaan/variasi → pilih sumber jawaban → tinjau kebijakan outlet → pilih **Dipublikasikan** → simpan. Penjelasan formulir menyebut owner meninjau sendiri; tidak ada persetujuan dari akun/role lain.

Tab **Digunakan chatbot**, **Draf / arsip**, **Semua FAQ**, dan **Privat / nonaktif** memisahkan konten dengan jelas. Footer Kesiapan Chatbot pada dashboard menggunakan istilah draf. Data lama dan ID tetap tersimpan; tidak ada migrasi skema atau publikasi otomatis atas 165 arsip. Status lama masih dipakai di database agar kontrak sinkronisasi dan pemeriksaan akses pelanggan tetap kompatibel.

Regresi browser menemukan komponen TagsInput yang belum selesai dimuat ketika sumber jawaban diganti cepat. Dua input Keywords/Variasi pertanyaan memakai view lokal berbasis Filament 3 dengan pemuatan eager. Fitur tag, penghapusan, dan binding array tetap mengikuti komponen Filament; file vendor tidak diubah. Saat meningkatkan versi Filament, cocokkan kembali view lokal `knowledge-tags-input.blade.php` dengan template vendor.

## Export: backup seluruh Knowledge Base

Klik **Export** di halaman Knowledge Base. File `laundryaku-knowledge-base-YYYYMMDD-HHmmss.json` mencakup semua FAQ, terlepas dari tab, filter, pencarian, atau halaman tabel yang sedang terbuka.

Isi backup mencakup ID baris, ID FAQ, pertanyaan, jawaban, kategori, keywords, aliases, sumber jawaban, ketiga flag publikasi, serta waktu pembuatan/perubahan. Metadata format `laundryaku.knowledge-base`, versi 1, jumlah FAQ, dan waktu export membantu pemeriksaan file saat import. Draf, privat, nonaktif, dan arsip ikut dicadangkan.

**Backup ini khusus Knowledge Base.** Data master layanan/harga, biaya, promo, pengaturan outlet, order, pembayaran, akun, dan mesin tidak ikut dicadangkan. Setelah FAQ sumber dinamis dipulihkan, jawaban tetap membaca data master yang berlaku saat pelanggan bertanya, bukan harga pada tanggal backup. Untuk pemulihan seluruh aplikasi, diperlukan backup database aplikasi terpisah.

## Import: gabungkan atau pulihkan penuh

Tombol **Import** menampilkan tooltip saat diarahkan kursor, sama seperti **Export**: “Pulihkan FAQ beserta statusnya dari file JSON hasil Export. Cadangan otomatis dibuat sebelum import.”

1. Klik **Import**, lalu unggah JSON hasil Export.
2. Pilih **Gabungkan FAQ** atau **Pulihkan penuh**.
3. Baca ringkasan jumlah FAQ yang ditambah, diperbarui, tetap, dihapus, dan dialihkan ke draf.
4. Centang pernyataan pemahaman, kemudian klik **Terapkan import**.

| Mode | Perilaku |
| --- | --- |
| Gabungkan FAQ | Cocokkan ID FAQ (`canonical_key`); jika kosong, cocokkan pertanyaan setelah normalisasi spasi/huruf. FAQ yang cocok diperbarui, FAQ baru mendapat ID baris lokal baru, dan FAQ lain tidak dihapus. ID numerik dari database lain tidak dipakai untuk menimpa FAQ lokal. |
| Pulihkan penuh | Ganti seluruh FAQ dengan isi backup; ID baris dan timestamp ikut dipulihkan. FAQ yang tidak ada dalam backup akan hilang. File kosong yang valid dapat mengosongkan KB, dengan peringatan mode dan konfirmasi yang sama. |

Konfirmasi direset ketika file atau mode berubah. Status publikasi dalam backup berlaku setelah restore; FAQ publik dapat langsung digunakan chatbot. Tidak ada persetujuan massal otomatis terhadap draf/arsip.

Sebelum menulis data, aplikasi memeriksa JSON, format/versi, jumlah data, panjang teks, tipe status, array keywords/aliases, ID duplikat, identitas FAQ duplikat, dan allowlist sumber jawaban. Batas aplikasi 10 MB / 10.000 FAQ; batas upload efektif juga mengikuti konfigurasi PHP/Livewire pada server. File rusak atau sumber tidak dikenal ditolak sebelum perubahan database.

Aturan nominal tetap berlaku saat restore: teks sumber harga/biaya/promo diseragamkan menjadi keterangan pengambilan data tanpa nominal. Teks manual dengan nominal yang belum ditandai draf dialihkan ke draf/privat dan tetap disimpan untuk ditinjau. Arsip yang sudah draf mempertahankan teks aslinya. Jumlah pengalihan tampil dalam pratinjau.

Pada data lokal 203 FAQ, pratinjau backup yang baru diekspor menunjukkan **7 pembaruan teks routing dinamis** dan **196 FAQ tetap** dalam mode gabungkan. Ini normalisasi keterangan sumber yang sudah diatur pada perbaikan nominal sebelumnya, bukan perubahan tarif atau persetujuan arsip. Pemeriksaan browser tidak menerapkan import tersebut.

## Cadangan otomatis dan konsistensi chatbot

Sebelum import, aplikasi mencadangkan seluruh keadaan KB ke penyimpanan privat `storage/app/private/chatbot-backups/before-import-*.json`. Jika penyimpanan cadangan gagal, import tidak berjalan. Pemulihan dilakukan dalam transaksi database dengan penguncian; kegagalan penulisan membatalkan perubahan. Restore penuh memakai DELETE transaksional, bukan TRUNCATE yang melakukan commit implisit pada MySQL.

Untuk mengembalikan keadaan sebelum import:

1. Buka **Lainnya → Data cadangan**.
2. Pilih waktu cadangan, kemudian unduh.
3. Unggah file tersebut lewat **Import → Pulihkan penuh**.

Riwayat cadangan memakai label tanggal/jam, dan akses file diperiksa kembali di server. Staff/tamu tidak dapat mengekspor, mempratinjau, memulihkan, atau membaca cadangan. Path download dibatasi ke file cadangan otomatis; tidak dapat dipakai membaca berkas penyimpanan lain.

Menu **Lainnya** berisi **Sinkronkan FAQ** dan **Data cadangan**. Tautan **Uji Chatbot** di menu ini dihapus; halaman pengujian tetap dapat diakses melalui sidebar. Notifikasi import juga mengarahkan pemilik ke label **Data cadangan**.

Restore menandai revisi indeks FAQ sebelum dan sesudah commit. Sinkronisasi dicoba pada pertanyaan berikutnya, atau melalui **Lainnya → Sinkronkan FAQ**. NLP yang masih menyimpan snapshot lama tidak boleh menggunakan ID yang sudah menjadi FAQ lain: Laravel sekarang mencocokkan pertanyaan dan ID FAQ kandidat dengan data terbaru sebelum mengambil jawaban. Bila berbeda, pelanggan menerima informasi bahwa data sedang diperbarui.

## Pantauan Mesin owner dan staff

Dashboard dan daftar Mesin Laundry memakai urutan bawaan bersama: **mesin cuci dahulu, kemudian pengering, dengan urutan alami pada nama/nomor**. Contoh: Cuci 1, Cuci 2, Cuci 3, Cuci 10; kemudian Pengering 1, Pengering 2, dan seterusnya. Nomor tidak diubah atau dibuat ulang dari posisi tabel. Nama khusus tetap mengikuti pengurutan alami nama dalam jenisnya.

Status maintenance, proses, atau estimasi terlambat tidak memindahkan posisi mesin. Indikator status/estimasi dan kartu perhatian tetap tersedia. Daftar master masih dapat diurutkan manual melalui kolom; Pantauan Mesin selalu memakai urutan struktur bawaan. Mesin nonaktif tetap berada di daftar master tetapi tidak muncul dalam pantauan aktif.

Batas keras enam mesin dihapus. Pantauan menyediakan pagination 10/25/50, pencarian, tautan edit, dan polling 30 detik. Pengujian memastikan mesin ke-11/12 tetap dapat diakses dan dicari, serta nomor 2 mendahului 10. Implementasi memakai satu query katalog kecil untuk menentukan urutan alami yang konsisten pada MySQL dan SQLite.

## Verifikasi

Perapian menu dan tooltip pada 3 Oktober 2026: **15 tes terkait backup dan status Knowledge Base lulus (248 assertions)**. Chrome desktop **1440×980** dan ponsel **390×844** berhasil memeriksa isi menu, dialog Data cadangan, tooltip Export/Import, serta dialog Import tanpa error JavaScript atau HTTP 5xx. Pemeriksaan browser hanya membuka dialog, tanpa menerapkan import. Hasil tersedia di [verification/knowledge-menu-20261003.json](verification/knowledge-menu-20261003.json), dengan screenshot `knowledge-menu-*` dan `knowledge-import-tooltip-*`. Cache view dan komponen Filament telah diperbarui.

- Laravel: **110 tes, 768 assertions**, suite penuh lulus. Tes baru mencakup round-trip backup, status/arsip, merge idempoten, benturan ID numerik, JSON rusak, otorisasi, download cadangan, konfirmasi, kegagalan penyimpanan, rollback penulisan, pengamanan nominal, indeks lama setelah restore, urutan kedua role, pagination dan pencarian mesin.
- Build frontend Vite berhasil.
- Integrasi HTTP Laravel–FastAPI: **24 skenario lulus**, 38 FAQ pelanggan di FastAPI.
- Database lokal: pemeriksaan integritas lulus. Satu mesin manual berproses tanpa order tetap dicatat sesuai audit sebelumnya; kondisi fisiknya tidak ditebak atau diubah.
- Chrome lokal: owner/staff pada desktop **1440×980 (gelap)** dan ponsel **390×844 (terang)** lulus untuk kesamaan urutan mesin. Owner juga mengunduh 203 FAQ, memeriksa pratinjau kedua mode, reset konfirmasi, dan default draf. Tidak ada error JavaScript/HTTP 5xx pada pemeriksaan akhir.
- Regresi sumber nominal pada desktop/ponsel juga lulus setelah perbaikan pemuatan TagsInput: ketiga sumber master, pratinjau, pergantian kembali ke teks manual, dan arsip diperiksa tanpa error JavaScript. Hasil ada di `verification/knowledge-nominal-ux-20261003.json`.
- Perbandingan isi database dengan export pertama memastikan **seluruh 203 FAQ usaha tetap identik**, termasuk timestamp dan status. Lihat `verification/knowledge-business-unchanged-20261003.json`.
- Restore dan publikasi nyata diuji lewat Livewire/SQLite terisolasi, bukan dengan mengganti Knowledge Base usaha. Browser hanya export, upload untuk pratinjau, dan membuka formulir tanpa menyimpannya. WhatsApp nyata tidak dijalankan.

Artefak utama: [hasil browser](verification/knowledge-backup-machine-20261003.json), [daftar KB desktop](verification/knowledge-backup-list-desktop.png), [pratinjau import ponsel](verification/knowledge-import-preview-mobile.png), dan [pantauan mesin staff](verification/machine-structure-staff-desktop.png). Backup sumber dan unduhan QA disimpan lokal di `.codex-backups/knowledge-backup-machine-20261003`.

```powershell
cd backend-laravel
php artisan test --compact
npm run build
php artisan view:cache
php artisan filament:cache-components
cd ..
node scripts/knowledge_backup_machine_qa.cjs
node scripts/knowledge_nominal_qa.cjs
.\backend-fastapi\venv\Scripts\python.exe scripts/chatbot_http_qa.py
php scripts/audit_data_integrity.php
```
