# Checkbox, hapus massal, dan tata letak Knowledge Base

Tanggal: 7 Oktober 2026.

## Cara menggunakan

1. Buka **Chatbot → Knowledge Base**.
2. Pilih checkbox di kiri pertanyaan. Checkbox pada kepala tabel memilih seluruh FAQ di halaman tersebut.
3. Gunakan **Pilih semua (jumlah)** untuk memilih seluruh hasil pencarian/filter, termasuk halaman lain. Pilihan per baris tetap tersimpan saat berpindah halaman.
4. Pilih **Tindakan → Hapus terpilih**, periksa jumlah FAQ pada dialog, lalu pilih **Ya, hapus FAQ**. **Batal** menutup dialog tanpa menghapus data.

Mengubah pencarian atau filter membatalkan pilihan sebelumnya. Tombol **Batalkan semua pilihan** juga tersedia. Penghapusan hanya tersedia bagi pemilik, memakai transaksi database, dan tetap menjalankan pembaruan revisi serta cache chatbot. Setelah berhasil, tabel kembali ke halaman pertama dengan pencarian dan filter yang sama.

## Perbaikan tampilan

- Halaman daftar memakai lebar konten yang tersedia. Pertanyaan dan jawaban mendapatkan ruang lebih besar; kategori, sumber, status, dan checkbox memakai lebar terukur.
- Padding kepala kolom dan isi sejajar. Pertanyaan/jawaban panjang dibatasi tiga baris; pertanyaan lengkap tersedia melalui tooltip dan halaman edit.
- Pada layar di bawah 1280 piksel, tabel menampilkan pertanyaan, sumber jawaban, serta status dalam satu kolom ringkas.
- Area klik checkbox berukuran 44 × 44 piksel. Baris yang dipilih ditandai, jumlah pilihan terlihat, dan label **Tindakan** tetap muncul di ponsel.
- Judul dan tombol halaman disusun vertikal pada tablet serta desktop kecil; toolbar pencarian menyesuaikan ruang di ponsel.

## Verifikasi

`php artisan test --filter=KnowledgeBase --no-ansi`: **31 tes, 416 assertion lulus**, mencakup backup, status, jawaban nominal, sinkronisasi, serta penghapusan massal. Setelah penyempurnaan tampilan, tujuh tes penghapusan massal (69 assertion) dijalankan ulang dan lulus. Pemeriksaan format PHP menggunakan Laravel Pint juga lulus.

Pengujian transaksi mencakup kegagalan saat menghapus FAQ kedua: seluruh penghapusan dibatalkan. Pengujian lain memastikan FAQ yang tidak dipilih tetap tersimpan, pembatalan tidak menghapus data, filter/pencarian membatasi data yang dapat dihapus, pilihan lintas halaman bekerja, dan staf tidak dapat mengakses tindakan ini.

`node scripts/knowledge_bulk_qa.cjs` memeriksa enam viewport: 1856, 1440, 1280, 1024, 390, dan 360 piksel, dengan tema terang/gelap. Pengujian UI membuka lalu membatalkan dialog hapus; tidak menghapus FAQ aplikasi. Hasil terstruktur dan screenshot disimpan di `docs/verification/knowledge-bulk-*`.
