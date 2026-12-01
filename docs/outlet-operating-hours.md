# Jadwal operasional dan status outlet

Menu **Pengaturan Outlet** langsung membuka formulir outlet tunggal, tanpa tabel atau pemilihan outlet. Pemilik dapat mengedit; staff dapat melihat semua bagian dengan akses hanya baca.

Untuk pemilik, tombol **Simpan perubahan** dan **Batalkan perubahan** tersedia pada bilah yang tetap terlihat saat menggulir. Tombol aktif saat ada perubahan. Menyimpan menampilkan notifikasi tanggal dan menit dan tetap berada di halaman ini. Membatalkan meminta konfirmasi sebelum mengembalikan isian ke data terbaru yang tersimpan. Peringatan muncul ketika meninggalkan halaman dengan perubahan yang belum disimpan. Perubahan dari sesi lain dilindungi agar tidak tertimpa.

Pengaturan jadwal:

- Seluruh jam menggunakan format 24 jam dengan pemisah titik dua: `08:00`, `13:05`, `20:30`. Pemilih jam tidak mengikuti pengaturan AM/PM perangkat. Timestamp perubahan menggunakan format `dd/mm/yyyy HH:mm`, misalnya `08/10/2026 20:14`, tanpa label zona waktu. Perhitungan waktu tetap mengikuti Jakarta.
- Atur jam buka dan tutup Senin–Minggu secara terpisah. Aktifkan **Libur / Tutup** pada hari yang tidak beroperasi. Jam tutup harus lebih akhir dari jam buka pada hari yang sama.
- Tambahkan **Tanggal khusus** untuk libur satu tanggal atau perubahan jam sementara. Setelah tanggal tersebut lewat, jadwal mingguan otomatis berlaku kembali.
- Pilih **Libur / Tutup sementara** pada **Status Outlet** dan simpan untuk menutup outlet sampai status diubah kembali. Pilih **Buka — mengikuti jadwal** dan simpan untuk menggunakan kembali jadwal harian.

Prioritas status: penutupan sementara → jadwal khusus tanggal tersebut → jadwal mingguan → jam saat ini. Waktu mengikuti zona aplikasi, secara default **Asia/Jakarta**. Tepat pada jam buka status menjadi Buka, dan tepat pada jam tutup status menjadi Tutup. Di luar jam operasional berbeda dari hari libur.

Chatbot membaca jadwal dan status terbaru dari Pengaturan Outlet. Saat outlet libur/tutup sementara, balasan menyertakan pemberitahuan profesional; informasi lainnya dan pengecekan status order tetap dapat digunakan. Pertanyaan jam operasional mendukung nama hari, “hari ini”, “besok”, dan tanggal `YYYY-MM-DD`.

FAQ **Apakah LaundryAku sedang buka atau libur?** di Knowledge Base memakai sumber **Status buka / libur outlet**. Teksnya dapat disesuaikan; `{nama_outlet}` otomatis diganti dengan nama outlet. Jawaban yang menyatakan libur hanya digunakan saat status outlet memang libur/tutup.

Untuk instalasi lain, jalankan dari direktori `backend-laravel`:

```powershell
php artisan migrate --force
php artisan db:seed --class=CustomerKnowledgeSeeder --force
```

Migration mengubah jam hari kerja dan akhir pekan yang ada menjadi jadwal per hari. Seeder menambahkan FAQ yang belum ada dan mempertahankan perubahan FAQ pemilik. Pengaturan yang tersimpan otomatis menandai sinkronisasi Knowledge Base untuk diperbarui pada permintaan chatbot berikutnya. FastAPI perlu dimuat ulang setelah perubahan `main.py` jika dijalankan tanpa `--reload`.
