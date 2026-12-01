# WhatsApp: foto profil, lampiran, dan pesan suara

Pembaruan 9 Oktober 2026 menambahkan media langsung ke inbox admin, dengan form satu baris, menu lampiran di kiri, panel perangkat yang lebih ringkas, dan animasi halus di seluruh panel admin. Mode terang/gelap, tampilan ponsel/tablet/desktop, navigasi kembali, serta preferensi pengurangan gerakan tetap didukung.

## Penggunaan

- Ambil alih chat, lalu tekan **+** di kiri kolom pesan. Pilih **Dokumen**, **Foto & video**, atau **Audio**. Satu berkas dapat dipratinjau, diberi keterangan, dibatalkan, lalu dikirim. Foto dari clipboard serta berkas yang diseret ke composer juga didukung.
- Foto dan video memakai berkas asli tanpa resize atau re-encode oleh aplikasi. Menu dan pratinjau menunjukkan kualitas asli. Resolusi yang diterima mengikuti berkas sumber dan pemrosesan WhatsApp. Mengirim gambar/video melalui **Dokumen** juga mempertahankan berkasnya.
- Ukuran maksimal **64 MB per berkas**. Berkas tidak diperkecil diam-diam ketika melewati batas. Untuk instalasi lokal, launcher menyediakan `upload_max_filesize=64M`, `post_max_size=72M`, dan waktu proses 180 detik. Pada PHP-FPM/CGI, `.user.ini` menyediakan pengaturan yang sama; sesuaikan pula batas reverse proxy/server produksi.
- Tekan mikrofon ketika kolom pesan kosong untuk merekam. Hentikan rekaman untuk mendengarkan pratinjau, lalu kirim; tombol tempat sampah membatalkan rekaman. Batas rekaman 10 menit. Browser perlu izin mikrofon dan HTTPS atau localhost. Mikrofon dilepas saat dibatalkan, berpindah chat, penanganan berakhir, atau meninggalkan halaman.
- Pesan suara masuk memiliki tombol putar/jeda, penggeser posisi, durasi, dan kecepatan 1×/1,5×/2×. Waveform berasal dari data WhatsApp ketika tersedia. Rekaman browser dikonversi oleh `ffmpeg-static` menjadi Ogg/Opus dan dikirim dengan `ptt: true`.
- Foto profil diminta dengan `profilePictureUrl(jid, 'image')`, bukan thumbnail `preview`. Jika WhatsApp tidak menyediakan foto (termasuk karena privasi), panel memakai inisial/ikon kontak. Resolusi maksimum mengikuti WhatsApp; gambar tidak diperbesar secara artifisial. Permintaan foto diproses di belakang layar dan di-cache agar tidak menahan pesan.

## Penyimpanan dan pengiriman

Migrasi `2026_10_09_120000_add_media_to_whatsapp_messages.php` menambahkan kolom JSON nullable, tanpa mengubah riwayat chat atau order. Migrasi ini sudah diterapkan pada database lokal workspace.

Gateway menyimpan media masuk di `backend-whatsapp/.runtime/media/` dengan ID UUID. Pesan dicatat dahulu, kemudian file asli diunduh melalui `downloadMediaMessage` dengan dukungan re-upload WhatsApp. Metadata tersedia diperbarui sebagai pengayaan pesan yang sama, tanpa menambah jumlah belum dibaca, memperpanjang timer, atau memicu balasan bot kedua. Antrean media yang tertunda dipulihkan saat gateway terhubung kembali; pengayaan media juga tetap disimpan ketika bridge Laravel sedang offline.

Laravel menyimpan/meng-cache file di disk privat `storage/app/private/whatsapp-media/`. Browser mengambilnya melalui route berautentikasi `admin/whatsapp/media/{message}` dan `admin/whatsapp/avatar/{conversation}`. Hanya owner/staff dengan fitur inbox aktif yang dapat mengakses. Range request didukung untuk pemutaran audio/video; dokumen diunduh sebagai attachment. Token gateway, path lokal, dan kredensial WhatsApp tidak dikirim ke browser. Sertakan kedua penyimpanan privat tersebut dalam backup server dan kelola kapasitas penyimpanan sesuai retensi outlet.

Pengiriman berkas memakai `/send-media`, autentikasi server, validasi metadata/ukuran, serta ID pengiriman yang sama pada percobaan ulang. Hasil kirim yang tidak terkonfirmasi tetap ditandai **unknown** dan tidak diulang otomatis. Penanganan chat dilindungi hingga 180 detik saat pengiriman media masih berlangsung. Berpindah chat membatalkan pratinjau/unggahan; upload yang terlambat selesai tidak dapat dikirim ke nomor baru.

Lampiran lama yang dahulu hanya direkam sebagai label tidak memiliki berkas/metadata unduhan untuk dipulihkan. Media baru setelah gateway diperbarui dapat dibuka di panel. Instalasi ini tidak mengimpor ulang seluruh riwayat WhatsApp.

## Menjalankan versi baru

Dependensi `ffmpeg-static` sudah terpasang dalam workspace dan tercatat di `package-lock.json`. Untuk instalasi lain, jalankan `npm ci` di `backend-whatsapp`, migrasi Laravel, dan mulai ulang gateway/worker/server PHP. Launcher lokal memakai batas unggahan baru; sesi WhatsApp tersimpan tetap dipakai. Tidak perlu logout atau mengganti nomor.

### Perbaikan proses lama yang masih aktif

Pada pemeriksaan langsung 9 Oktober 2026, server panel sudah memuat UI baru tetapi worker gateway masih berjalan sejak 17.15 dengan kode sebelum media ditambahkan. `/inbox/status` tetap menunjukkan `connected`, sementara endpoint avatar/media mengembalikan 404. Akibatnya foto profil gagal dimuat, pengiriman lampiran berstatus gagal, dan media masuk hanya disimpan sebagai label tanpa metadata unduhan. Tombol reconnect hanya membuka ulang socket di dalam worker lama; tombol itu tidak memuat ulang modul Node.

Launcher sekarang membandingkan waktu mulai worker dengan berkas sumber/dependensi. Ketika kode berubah, launcher mengganti hanya worker milik project ini dan mempertahankan sesi yang tertaut. `scripts/start_whatsapp_service.ps1 -Restart` juga tersedia untuk memuat ulang runtime secara eksplisit. Status gateway baru menyertakan `media_protocol: 1`; panel memeriksa kemampuan media, mencoba memuat ulang gateway lokal yang lama, atau menampilkan keterangan yang jelas ketika gateway eksternal belum diperbarui. Launcher PHP juga memuat ulang proses project yang masih memakai batas unggahan lama, serta worker timer yang belum memuat perlindungan penanganan selama kirim media berlangsung.

Cache avatar memakai versi baru. Respons gateway sementara seperti 404/timeout tidak lagi dianggap sebagai foto yang tidak tersedia; panel mencoba lagi setelah gateway pulih. Hanya respons 204 yang disimpan sebagai foto tidak tersedia. Setelah runtime diperbarui, pengambilan foto profil nyata berhasil pada resolusi 640 × 640 dari WhatsApp. Pengguna mengonfirmasi foto profil tampil, media baru masuk bisa dibuka, serta voice/foto/video/dokumen keluar berhasil terkirim. Lampiran keluar yang gagal sebelumnya tetap tersimpan untuk tindakan **Coba lagi**; media masuk dari worker lama yang tidak menyimpan payload perlu dikirim ulang.

## Verifikasi

- PHP: `php artisan test --filter=WhatsApp` mencakup inbox, perangkat, realtime, handoff, dan media. Media diuji untuk kualitas asli, akses privat/range, dokumen aktif, upload yang selesai terlambat, deduplikasi, dan durasi pengiriman.
- Node: `npm test` di `backend-whatsapp` menguji lifecycle, streaming, pengiriman, unduhan asli, konversi Opus, pemulihan antrean media, dan autentikasi.
- Browser: `python scripts/whatsapp_media_qa_setup.py`, lalu `node scripts/whatsapp_media_browser_qa.cjs` serta `node scripts/admin_motion_browser_qa.cjs`. Setup memakai SQLite, private storage, port 8015 dan gateway simulasi port 3015. Tidak terhubung ke WhatsApp dan tidak mengirim pesan pelanggan. Hentikan proses QA sebelum mengulangi setup.

Hasil dan screenshot: `docs/verification/whatsapp-media-20261009/`.

API media mengikuti [dokumentasi resmi Baileys](https://github.com/WhiskeySockets/docs/blob/main/messaging/media-messages.mdx). Batas format dan resolusi tetap mengikuti layanan WhatsApp serta file sumber.
