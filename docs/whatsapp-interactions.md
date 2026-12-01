# Interaksi pesan WhatsApp

Pembaruan 9 Oktober 2026 tersedia untuk owner dan staff di `/admin/whatsapp`.

## Penggunaan

- Klik foto profil pada header atau **Kontak & order** untuk membukanya dalam ukuran penuh. Foto WhatsApp tetap digunakan ketika penanda kontak ditambahkan atau diubah. Kontak tanpa foto yang dapat diakses menampilkan ikon atau inisial.
- Header menampilkan **online**, **sedang mengetik**, atau **sedang merekam suara** berdasarkan event WhatsApp. Status yang belum diketahui tidak ditampilkan. Status mengetik kedaluwarsa setelah 10 detik; status online kedaluwarsa setelah 30 detik tanpa pembaruan. Koneksi putus membersihkan status. Ketersediaannya mengikuti informasi yang diberikan WhatsApp dan pengaturan privasi kontak.
- Klik kanan bubble, atau gunakan tombol panah kecil pada pesan, untuk membuka tindakan. Menu dapat digunakan dengan keyboard, Escape, dan layar sentuh.
- **Balas** menampilkan pesan yang dikutip di atas composer. Chat otomatis diambil alih ketika belum ditangani petugas; chat milik petugas lain tetap terlindungi. Kutipan berlaku untuk pesan teks maupun lampiran, dan dikirim sebagai reply WhatsApp. Klik kutipan untuk menuju pesan asal; silang pada composer membatalkan reply. Berpindah kontak membersihkan target reply.
- Gunakan enam emoji cepat atau **Emoji lainnya**. Klik reaksi outlet yang sama untuk menghapusnya. Reaksi pelanggan dan outlet disimpan terpisah; pesan reaction tidak masuk ke chatbot sebagai pesan biasa. Event lama tidak dapat mengembalikan reaksi yang sudah dihapus.
- **Unduh lampiran** muncul ketika berkas tersedia. Lampiran tetap memerlukan login owner/staff.
- **Teruskan** menerima kontak yang ada atau nomor tujuan baru. Percakapan tujuan otomatis diambil alih untuk pengiriman. Percakapan milik petugas lain tidak dapat digunakan. Isi dan berkas asli diteruskan dengan penanda forwarding WhatsApp; pengiriman yang belum terkonfirmasi tidak diulang otomatis.
- **Sematkan pesan** menyematkan pesan di WhatsApp selama tujuh hari dan menampilkannya di atas percakapan. Maksimal tiga pesan; **Lepas sematan** menghapus sematan. Klik ringkasan sematan untuk menuju pesan asal.
- **Hapus pesan** hanya tersedia untuk owner, termasuk pemeriksaan izin pada server. Hapus dari panel menampilkan penanda **Pesan dihapus** untuk seluruh tim; pesan pelanggan di WhatsApp tetap ada. Untuk pesan keluar yang sudah terkirim, owner dapat memilih **Hapus juga untuk semua orang di WhatsApp**. Ketersediaan penghapusan ini mengikuti aturan WhatsApp. Riwayat internal tetap disimpan untuk audit; isi dan berkas pesan yang dihapus tidak ditampilkan melalui panel.
- Tombol kaca pembesar pada header mencari isi pesan dan nama lampiran di seluruh riwayat kontak. Hasil mencakup pesan di luar 1.000 pesan yang dimuat biasa. Pilih hasil untuk membuka bagian arsipnya, lalu gunakan **Kembali ke pesan terbaru**. Maksimal 100 hasil terbaru per pencarian; persempit kata pencarian bila perlu.
- Pada **Balasan cepat → Edit**, owner/staff dapat menambah, mengedit, atau menghapus template bersama tim outlet. Nama maksimal 80 karakter, pintasan unik maksimal 40 karakter, pesan maksimal 4.000 karakter, dan maksimal 50 template. Ketik `/` pada composer untuk memilih pintasan. Pemilihan mengisi draf; pengguna menyesuaikan dan mengirimnya sendiri. Balasan status order tetap mengikuti order yang dipilih.

## Instalasi dan penyimpanan

Jalankan migrasi `2026_10_09_150000_add_whatsapp_message_interactions.php`, bersihkan view yang dikompilasi, dan muat ulang gateway serta worker inbox. Migrasi menambah metadata interaksi pada `whatsapp_messages` dan tabel `whatsapp_quick_replies`, tanpa menghapus riwayat, order, sesi, atau penanda kontak.

```powershell
cd backend-laravel
php artisan migrate
php artisan view:clear
```

Gateway melaporkan `interaction_protocol: 1`. Launcher lokal dapat memuat ulang proses lama; sesi perangkat tetap dipakai. Konteks pesan baru tersimpan secara privat pada `backend-whatsapp/.runtime/message-context/` agar kutipan lampiran dan key LID tetap tersedia setelah proses dimulai ulang. Jangan publikasikan folder runtime atau autentikasi. Kutipan pesan lama yang belum memiliki konteks gateway tetap memakai ID WhatsApp dan ringkasan yang tercatat.

## Verifikasi

Backend: `php artisan test --filter=WhatsApp` mencakup 97 tes dan 536 assertions. Gateway: `node --test tests/*.test.js` mencakup 38 tes. Pengujian baru mencakup kutipan teks/media, referensi lintas kontak, reaction masuk/keluar dan event lama, pin yang gagal, hak owner/staff, penghapusan saat pengiriman masih berlangsung, forward lampiran asli, template, pencarian lebih dari 1.000 pesan, serta presence yang kedaluwarsa.

Pengujian browser: `python scripts/whatsapp_interactions_qa_setup.py`, lalu `node scripts/whatsapp_interactions_browser_qa.cjs`. Proses ini memakai SQLite, penyimpanan, dan gateway simulasi terpisah pada port 8016/3016. Fixture media berasal dari pengaturan media QA yang sudah ada. Pesan uji tidak dikirim ke pelanggan. Bukti tampilan dan hasil berada di [verification/whatsapp-interactions-20261009](verification/whatsapp-interactions-20261009/results.json).

API Baileys yang digunakan mengikuti [dokumentasi proyek](https://github.com/WhiskeySockets/Baileys/blob/master/README.md): quoted messages, reactions, pins, revocation, presence subscription, dan forwarding metadata.
