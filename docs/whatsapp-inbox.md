# WhatsApp di dalam panel Laundryaku

Menu **WhatsApp** berada tepat di bawah **Dasbor** untuk owner dan staff. Percakapan tetap berada di panel; tidak membuka tab WhatsApp Web.

Klik **No. WhatsApp** pada **Data Order Laundry** untuk langsung membuka percakapan nomor tersebut di panel pada tab yang sama. Nomor berawalan `08`, `8`, atau `+62` diarahkan ke kontak yang sama. Chat yang sudah ada digunakan kembali beserta riwayat dan penandanya; nomor baru membuat percakapan kosong. Klik nomor tidak mengirim pesan atau mengambil alih chat. Gunakan **Ambil alih chat** untuk mulai membalas. Nomor yang tidak valid tidak memiliki tautan chat, dan tautan dengan parameter nomor tidak valid menampilkan pemberitahuan tanpa membuat kontak.

## Penggunaan

1. Buka **WhatsApp → Hubungkan → Hubungkan WhatsApp**. Owner dan staff dapat memindai QR dari ponsel outlet. Layanan dijalankan otomatis di latar belakang.
2. Pilih percakapan pelanggan atau buat percakapan baru melalui tombol di atas daftar chat.
3. Klik **Ambil alih chat** untuk membalas. Chatbot dijeda untuk pelanggan tersebut; petugas lain melihat siapa yang menangani chat.
4. Gunakan balasan cepat sebagai draf, sesuaikan pesannya, lalu kirim. Enter mengirim di desktop; Shift + Enter menambah baris. Pada ponsel, Enter tetap menambah baris.
5. Buka **Kontak & order** untuk melihat maksimal lima order terakhir dari nomor yang sama. Nama pemesan ditampilkan pada masing-masing order. Tombol balasan di kartu order menyiapkan draf status untuk order yang dipilih.
6. **Kembalikan ke otomatis** mengembalikan percakapan ke bot. **Tandai selesai** menutup percakapan. Pesan pelanggan berikutnya membukanya lagi.

## Identitas kontak dan nama penanda

- Nomor WhatsApp adalah identitas utama kontak. Satu nomor mempunyai satu percakapan meskipun digunakan oleh beberapa anggota keluarga.
- Nama profil WhatsApp dan nama pada order tidak lagi digunakan otomatis sebagai nama kontak. Nama yang dahulu tersimpan tetap ada, tetapi tidak ditampilkan sebagai identitas kontak.
- **Nama penanda** bersifat opsional, maksimal 100 karakter, dan hanya digunakan di panel admin. Contoh: `Keluarga Bu Sari` atau `Kantor sebelah`. Nomor tetap ditampilkan saat kontak mempunyai penanda.
- Owner dan staff dapat menambah atau mengedit penanda melalui **Kontak & order → Tambah penanda / Edit penanda**. Kosongkan lalu simpan untuk kembali menampilkan nomor; **Batal** tidak menyimpan perubahan.
- Percakapan baru cukup diisi nomor. Jika nomor sudah tercatat, chat yang sama dibuka. Mengisi penanda pada form tersebut memperbarui penanda; membiarkannya kosong mempertahankan penanda yang sudah ada.
- Pencarian menerima nomor dengan awalan `08` atau `+62`, spasi, dan tanda hubung, serta nama penanda.
- Penanda tidak dikirim ke WhatsApp, tidak mengubah nama pada order, dan tidak dipakai sebagai sapaan dalam balasan cepat. Balasan cepat menggunakan sapaan netral dan menyebut nomor order.

Migrasi `2026_10_07_140000_add_custom_name_to_whatsapp_conversations.php` menambahkan kolom `custom_name` tanpa mengubah riwayat pesan maupun data order. Untuk instalasi lain, jalankan `php artisan migrate` sebelum memakai halaman yang diperbarui.

## Pengelolaan perangkat

Owner dan staff mengelola satu nomor outlet bersama melalui **Perangkat / Hubungkan**:

- **Hubungkan WhatsApp** menyiapkan layanan dan QR otomatis. Pindai dari WhatsApp pada ponsel outlet melalui **Perangkat tertaut → Tautkan perangkat**.
- **Pulihkan koneksi** membuka ulang koneksi dengan sesi tersimpan. Gangguan jaringan biasa juga dipulihkan otomatis dengan jeda bertahap, maksimal 60 detik.
- **Logout perangkat** meminta konfirmasi, melepas perangkat dari WhatsApp, lalu membersihkan sesi autentikasi lokal. Riwayat chat, penanda, draf, dan data order di panel tetap ada. Setelah logout, klik **Hubungkan WhatsApp** untuk memakai nomor yang sama atau nomor outlet lain.
- Logout disengaja menghentikan koneksi sampai ada tindakan pengguna, termasuk setelah proses layanan dimulai ulang. Jika internet putus saat logout, panel tidak mengklaim berhasil atau menghapus sesi yang masih aktif. Pulihkan koneksi dahulu; alternatifnya lepas perangkat melalui ponsel outlet.
- QR kedaluwarsa tidak terus ditampilkan. Klik **Hubungkan WhatsApp** untuk kode baru. Jika sesi dicabut dari ponsel, panel meminta penautan ulang. Koneksi yang digantikan layanan lain atau ditolak WhatsApp menghentikan percobaan otomatis agar tidak saling berebut sesi.
- Tindakan owner/staff dicatat dengan identitas akun di log aplikasi; token dan QR tidak dicatat. Permintaan bersamaan dikunci, dan konfirmasi logout ditolak jika nomor telah berubah.

Tombol silang dan **Tutup** tidak mengikuti loading pemeriksaan status. Popup tetap bisa ditutup saat koneksi diproses. QR hanya dimuat ketika popup dibuka, dan dibersihkan dari state panel saat ditutup.

Pengguna tidak perlu menjalankan `.bat`, terminal, atau perintah apa pun untuk mengelola nomor. Infrastruktur aplikasi dan internet harus aktif. Panduan pemasangan layanan dan pertimbangan bisnis ada di [Operasional perangkat WhatsApp](whatsapp-device-operations.md).

## Pembaruan langsung

Pesan baru, status terkirim/dibaca, penanda kontak, penugasan petugas, dan penanda belum dibaca sekarang memicu pembaruan langsung melalui Server-Sent Events (SSE). Gateway mengirim sinyal setelah transaksi data tersimpan; panel kemudian mengambil pesan terbaru tanpa menunggu interval lima detik. Pencatatan pesan masuk juga terpisah dari antrean balasan chatbot, sehingga balasan yang lambat tidak menahan pencatatan pesan berikutnya dari pelanggan yang sama.

Panel menampilkan **Pembaruan langsung aktif** saat aliran SSE tersambung. Jika terputus, panel mencoba menyambung ulang dan sementara menyinkronkan setiap dua detik. Saat tab kembali aktif atau koneksi pulih, panel mengambil ulang pesan yang mungkin terlewat. Pembaruan menjaga draf, posisi baca, dan form yang sedang diisi. Status perangkat diperiksa berkala setiap 15 detik serta saat gateway memberitahukan perubahan koneksi.

Langganan memakai tiket yang berlaku lima menit, terikat pada akun petugas dan origin panel, serta diperbarui otomatis. Token outbound tidak dikirim ke browser. Aliran hanya berisi sinyal perubahan; isi pesan tetap diambil melalui Livewire yang memeriksa akses owner/staff. Pesan yang sama tetap dideduplikasi.

Pada instalasi lokal, layanan gateway dipantau oleh proses latar belakang dan dipulihkan otomatis jika prosesnya berhenti. Membuka halaman WhatsApp juga menyiapkan layanan lokal yang belum aktif. Sesi tersimpan dipertahankan saat pemulihan. Jika panel diakses melalui jaringan, gateway harus dapat dijangkau melalui hostname panel dan `OUTBOUND_HOST` yang sesuai. Pada instalasi HTTPS, arahkan reverse proxy SSE ke gateway dan atur URL publik, misalnya:

```dotenv
LAUNDRYAKU_WHATSAPP_INBOX_STREAM_URL=https://laundry.example/inbox/stream
```

Reverse proxy SSE harus menonaktifkan buffering. Gunakan `LAUNDRYAKU_WHATSAPP_INBOX_REALTIME_ENABLED=false` jika perlu memakai sinkronisasi berkala saja. SSE menghilangkan waktu tunggu polling; waktu pengiriman WhatsApp dan pemrosesan server tetap mengikuti kondisi jaringan dan beban server.

Pada Windows, launcher `scripts/start_local_services.ps1` juga menjalankan proses Laravel khusus chatbot pada port **8002**. Gateway mengecek health proses tersebut saat mulai, lalu memakai `LARAVEL_CHATBOT_WORKER_URL` untuk balasan bot. Pencatatan inbox dan pemeriksaan penugasan tetap melalui server panel port 8000, sehingga permintaan NLP yang lambat tidak menahan pembaruan pesan. Jika proses khusus belum tersedia, gateway menggunakan `LARAVEL_CHATBOT_URL` semula. Jalankan launcher sebelum `start-whatsapp.bat`. `stop-all.bat` turut menghentikan worker lokal. Di produksi, gunakan server PHP dengan beberapa worker; proses tambahan lokal ini tidak diperlukan.

Form memakai border/fokus abu-abu pada tema terang dan gelap. Panel kontak menampilkan penanda (jika ada), nomor, tombol edit/tambah penanda, dan salin nomor. Tanpa penanda, header hanya menampilkan nomor.

Verifikasi tambahan: `node scripts/whatsapp_inbox_realtime_qa.cjs`. Hasil, pengukuran jeda, serta gambar form terang/gelap ada di `docs/verification/whatsapp-inbox-realtime-20261007/`. Pengujian gateway juga mencakup validasi tiket, streaming, dan pesan masuk saat chatbot masih sibuk.

## Batas fungsi saat ini

- Pesan teks masuk dan keluar yang melewati gateway direkam sejak integrasi ini aktif. Riwayat lama WhatsApp dan pesan yang dikirim langsung dari ponsel/perangkat lain belum diimpor.
- Foto, audio, video, dokumen, dan stiker baru dapat dibuka langsung di panel; foto profil, unggah lampiran berkualitas asli, serta rekaman suara juga tersedia. Lampiran lama yang hanya tercatat sebagai label tetap dibuka dari perangkat outlet. Detail penggunaan, penyimpanan, dan verifikasi ada di [panduan media WhatsApp](whatsapp-media.md).
- Daftar menampilkan maksimal 100 percakapan per filter. Riwayat memuat 60 pesan awal dan dapat diperluas hingga 1.000 pesan per percakapan. Pencarian pesan dapat membuka bagian arsip di luar batas tersebut.
- Foto profil ukuran penuh, status online/mengetik, reply, reaction, menu pesan, forward, pin, penghapusan khusus owner, dan editor balasan cepat tersedia. Detail penggunaan dan verifikasi ada di [panduan interaksi pesan](whatsapp-interactions.md).
- Status diterima/dibaca mengikuti pembaruan yang diberikan WhatsApp. Pesan yang belum jelas hasil pengirimannya ditandai khusus dan tidak menyediakan pengiriman ulang otomatis.
- Penanda belum dibaca digunakan bersama oleh tim. Draf terjaga saat berpindah percakapan selama halaman masih terbuka.
- Gateway memakai integrasi Baileys yang sudah ada dalam proyek. Halaman ini bukan salinan situs WhatsApp Web resmi.

## Struktur dan penghapusan

Fitur mempunyai tabel tersendiri (`whatsapp_conversations`, `whatsapp_messages`, `whatsapp_quick_replies`), model, service inbox/realtime/media/interaksi, page dan controller yang memeriksa akses, view terpisah, serta modul gateway `inbox.js`, `realtime.js`, `media.js`, dan `interactions.js`. Tidak ada perubahan struktur tabel order, mesin, atau pembayaran.

Nonaktifkan terlebih dahulu tanpa menghapus riwayat:

```dotenv
LAUNDRYAKU_WHATSAPP_INBOX_ENABLED=false
```

Jalankan `php artisan config:clear` dari `backend-laravel`. Menu disembunyikan, halaman tidak dapat diakses, dan gateway kembali mengizinkan chatbot membalas pelanggan. Riwayat percakapan dan data operasional tetap tersimpan.

Untuk penghapusan penuh, cocokkan berkas dengan manifest sebelum memulihkan tiga berkas lama dari:

```text
.codex-backups/whatsapp-inbox-20261007/originals/
```

Manifest memuat daftar berkas baru dan checksum berkas yang diubah. Jika checksum berbeda, gabungkan perubahan terbaru; jangan menimpa pekerjaan yang dilakukan setelah fitur ini dibuat. Hapus hanya berkas fitur yang tercantum, bersihkan cache route/view/komponen Filament, dan mulai ulang gateway. Dua tabel inbox hanya dihapus setelah riwayat percakapan tidak lagi diperlukan; jangan menjalankan reset atau rollback seluruh database.

## Pengambilalihan admin: aturan 8–6–4

- Admin mengambil alih chat selama **8 menit tanpa aktivitas pesan**. Pesan masuk pelanggan dan balasan admin yang berhasil dikirim memperbarui waktu. Membaca chat, draf, polling, tanda dibaca, notifikasi order, dan pesan duplikat tidak memperpanjang waktu.
- Pelanggan yang menunggu balasan selama **4 menit** mendapat penanda pengingat **di panel admin**. Pesan pelanggan berikutnya tidak mengulang waktu tunggu pertama. Batas tunggu 8 menit tetap berlaku walaupun pelanggan terus mengirim pesan.
- Pada **2 menit sebelum batas waktu**, hitungan mundur berubah menjadi peringatan. Penanda di daftar percakapan membantu admin melihat chat lain yang perlu diperhatikan.
- **Tambah 8 menit** menambahkan delapan menit pada batas waktu yang sedang berlaku. **Tangani khusus 30 menit** memberi waktu 30 menit sejak tombol ditekan serta mencatat kasus sebagai **Perlu admin**. Pilihan ini memperpanjang batas tunggu pelanggan juga.
- Ketika waktu habis atau admin memilih **Kembalikan ke otomatis**, bot kembali bekerja normal dan penanda tindak lanjut admin sebelumnya dibersihkan. Draf tetap tersimpan; admin harus mengambil alih kembali sebelum mengirim draf. Percakapan tidak otomatis ditandai selesai.
- Jika tidak ada pesan menunggu, pergantian berlangsung tanpa pesan WhatsApp tambahan. Jika ada pesan yang belum dijawab saat waktu habis, worker meneruskan **pesan teks terbaru** ke alur chatbot biasa satu kali. Ini mencakup cek order, antrean, nomor telepon, nomor order, sapaan, dan pesan lanjutan tanpa pembatasan daftar kata. Pengenalan asisten otomatis tampil saat bot kembali merespons. Lampiran yang belum didukung mendapat arahan untuk mengirim teks atau menghubungi admin.
- Penanda **Perlu admin** hanya membantu tim melihat permintaan baru atau kegagalan pemrosesan/pengiriman. Penanda ini tidak mengganti balasan chatbot dan tidak menghalangi pesan berikutnya. Banner **Masih perlu tindak lanjut admin** dihapus. Pelanggan tidak perlu menunggu admin menekan **Tandai selesai** untuk memakai chatbot lagi.
- Izin membalas diperiksa kembali menggunakan ID pesan dan versi pengambilalihan. Balasan yang sedang disiapkan dibatalkan ketika admin mengambil alih atau ada pesan yang lebih baru. Pengiriman teks bot melewati server yang mengunci percakapan sampai hasil pengiriman tercatat, sehingga pengambilalihan admin dan pengiriman teks bot berjalan berurutan. Pengiriman yang belum jelas hasilnya tidak diulang otomatis.

Migrasi `2026_10_07_160000_add_handoff_deadlines_to_whatsapp_conversations.php` menambahkan kolom waktu dan tindak lanjut tanpa mengubah riwayat pesan atau order. Pengambilalihan yang sudah ada mendapat masa awal delapan menit setelah migrasi; riwayat lama tidak dikirim ulang.

Migrasi `2026_10_08_120000_clear_stale_whatsapp_admin_followup.php` membersihkan penanda tindak lanjut lama pada percakapan yang sudah berada dalam mode otomatis. Jalankan `php artisan migrate` lalu `php artisan view:clear`, dan mulai ulang worker `whatsapp:maintain-inbox --watch` agar menggunakan alur baru. Riwayat pesan dan order tetap tersimpan; chat yang sedang diambil alih admin tetap ditangani seperti biasa.

Pada Windows, `scripts/start_local_services.ps1` dan `start-whatsapp.bat` menjalankan **`php artisan whatsapp:maintain-inbox --watch`** di belakang layar melalui `scripts/start_whatsapp_inbox_worker.ps1`, tanpa membuat worker ganda. Worker memeriksa setiap dua detik dan terus bekerja ketika panel ditutup. `stop-all.bat` menghentikannya. Di produksi jalankan Laravel scheduler (`php artisan schedule:run` tiap menit), atau kelola worker `--watch` melalui supervisor. Scheduler dan worker memakai kunci maintenance yang sama; gunakan cache bersama antarproses. Pemeriksaan pesan masuk dan izin bot juga menerapkan batas waktu sehingga balasan berikutnya tidak tergantung pada panel terbuka. Mulai ulang worker setelah mengubah pengaturan `.env` atau cache konfigurasi.

Perubahan gateway memerlukan mulai ulang layanan WhatsApp. Sesi autentikasi yang ada tetap dipakai. Aktivitas admin yang dikirim langsung dari ponsel masih mengikuti batas integrasi sebelumnya: gunakan panel untuk pengambilalihan dan perpanjangan yang tercatat.

Verifikasi waktu menggunakan `WhatsAppHandoffTest` (jam disimulasikan), tanpa mengirim ke pelanggan. `node scripts/whatsapp_handoff_browser_qa.cjs` menguji countdown, perpanjangan, peringatan, draf, serta tampilan desktop dan ponsel pada SQLite terpisah dan gateway simulasi. Bukti ada di `docs/verification/whatsapp-handoff-20261007/`.

## Verifikasi inbox

Pengujian browser menggunakan SQLite terpisah dan gateway simulasi pada port 3012. Tidak ada pesan uji yang dikirim ke pelanggan. Skrip seed menolak berjalan pada database operasional. Bukti awal ada di `docs/verification/whatsapp-inbox-20261007/`; hasil dan tangkapan layar setelah pembaruan identitas kontak dan UI ada di `docs/verification/whatsapp-inbox-redesign-20261007/`.

Pada Windows, `python scripts/whatsapp_inbox_redesign_setup.py` menyiapkan database QA dan server terpisah pada port 8011. Jalankan `node scripts/whatsapp_inbox_browser_qa.cjs` untuk memverifikasi penanda, nomor bersama, order, draf, balasan, pencarian, dan tampilan terang/gelap. `node scripts/whatsapp_inbox_layout_qa.cjs` memeriksa tambahan layar 1366×768, 1024×768, dan 320×640 serta modal perangkat. Pengujian backend berada dalam `WhatsAppInboxTest`.
