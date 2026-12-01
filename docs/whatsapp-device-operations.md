# Operasional perangkat WhatsApp outlet

## Keputusan bisnis

Satu nomor WhatsApp adalah aset outlet yang dipakai bersama owner dan staff. Keduanya dapat menghubungkan, memulihkan, dan logout lewat panel sesuai kebutuhan operasional. Logout membutuhkan konfirmasi karena pesan masuk dan balasan otomatis berhenti sampai perangkat ditautkan lagi. Nomor yang baru harus sesuai nomor kontak outlet yang diberitahukan kepada pelanggan.

Pemulihan biasa menggunakan sesi tersimpan, sehingga gangguan internet tidak memaksa petugas memindai QR berulang kali. Logout adalah tindakan berbeda: perangkat dilepas dari WhatsApp dan sesi lokal dibersihkan. Chat dan order di database tidak dihapus. Setelah pergantian nomor, riwayat panel tetap merupakan riwayat outlet; riwayat lama tidak otomatis disalin ke aplikasi WhatsApp pada nomor baru.

## Panduan pengguna

| Kondisi | Tindakan dari panel |
| --- | --- |
| Nomor belum ditautkan | WhatsApp → Hubungkan → Hubungkan WhatsApp, lalu pindai QR dengan ponsel outlet. |
| Internet terputus sementara | Tunggu pemulihan otomatis; pastikan internet aktif. |
| Pesan bermasalah meskipun status terhubung | Perangkat → Pulihkan koneksi. Sesi tetap dipertahankan. |
| Ingin mengganti atau melepas nomor | Perangkat → Logout perangkat → Ya, logout. Setelah itu hubungkan dan pindai QR baru. |
| QR kedaluwarsa atau sesi dicabut dari ponsel | Hubungkan WhatsApp untuk menautkan lagi. |
| Logout saat nomor tidak bisa dijangkau | Pulihkan koneksi dahulu, atau lepas perangkat dari menu Perangkat tertaut di ponsel. Panel tidak menyatakan logout berhasil jika tidak terkonfirmasi. |
| Nomor aktif di layanan lain | Hentikan penggunaan layanan lain yang memakai sesi sama, lalu Pulihkan koneksi. |
| Konfigurasi tidak sesuai atau WhatsApp menolak akun | Hubungi pengelola aplikasi; petugas tidak perlu menjalankan perintah. |

## Pemasangan layanan oleh pengelola aplikasi

Pengguna operasional hanya memakai panel. Pemasangan dependensi dan pengaturan awal tetap menjadi pekerjaan pengelola aplikasi.

- Node.js, dependensi gateway, PHP, database, dan token internal harus tersedia sebelum aplikasi digunakan. Laravel dan gateway memakai token outbound yang sama; token bridge juga harus sesuai.
- `scripts/start_local_services.ps1` sekarang menyalakan `backend-whatsapp/supervisor.js` secara tersembunyi. `run-all.bat` tidak lagi menanyakan apakah WhatsApp perlu dinyalakan. `start-whatsapp.bat` tetap kompatibel untuk pengelola aplikasi dan mengarah ke proses latar belakang yang sama.
- Jika gateway lokal mati, membuka halaman WhatsApp menyiapkan supervisor otomatis. Supervisor mengulang worker yang crash, dengan jeda maksimal 30 detik. File kunci mencegah supervisor ganda; konflik port menghentikan worker tambahan.
- `LAUNDRYAKU_WHATSAPP_AUTOSTART=true` mengaktifkan pemulihan layanan lokal dari Laravel. Target harus `localhost`, `127.0.0.1`, atau `::1`; server gateway jarak jauh harus dikelola di host gateway tersebut. `LAUNDRYAKU_WHATSAPP_NODE_BINARY` dapat diarahkan ke lokasi executable Node jika PATH proses web tidak memuat Node.
- Di Linux dengan systemd, jalankan `supervisor.js` sebagai service dengan `Restart=always` dan aktifkan saat boot; nonaktifkan autostart Laravel jika service dikelola sistem. Di Windows produksi, daftarkan supervisor sebagai service atau task startup oleh pengelola aplikasi. Ini menyalakan kembali layanan sesudah reboot tanpa membuka panel.
- Semua layanan aplikasi dan database harus dikonfigurasi untuk hidup saat boot pada mesin produksi. Otomatisasi perangkat tidak dapat bekerja ketika mesin/server dimatikan atau internet tidak tersedia.
- `.runtime/device.json` menyimpan pilihan berhenti/aktif tanpa token maupun QR. File ini dan `baileys_auth` harus berada pada penyimpanan yang bertahan antar restart. Jangan memasukkan keduanya ke repositori, image publik, atau artifact QA. Batasi izin akses ke akun service.
- Log layanan berada di `backend-whatsapp/.runtime/service.out.log` dan `service.err.log`; tindakan petugas dicatat sebagai `whatsapp.device.action` pada log Laravel. Pantau/rotasi log serta status layanan di produksi.
- Pada HTTPS gunakan reverse proxy untuk SSE seperti dijelaskan di [panduan inbox](whatsapp-inbox.md). Endpoint kontrol hanya dipanggil server Laravel dengan token; browser memakai autentikasi panel, pemeriksaan role, dan CSRF Livewire.

## Batas teknologi dan pengembangan bisnis

Implementasi ini meneruskan gateway Baileys yang sudah digunakan proyek. Dokumentasi Baileys menjelaskan bahwa kredensial yang disimpan dapat dipakai untuk reconnect, sedangkan sesi yang logout memerlukan penautan baru. Dokumentasi juga menyarankan penyimpanan auth berbasis database untuk deployment produksi, menggantikan utilitas multi-file yang sekarang digunakan proyek. [Dokumentasi resmi Baileys](https://github.com/WhiskeySockets/docs/blob/main/authentication/session-management.mdx).

Untuk produk yang akan dijual atau dioperasikan sebagai layanan bisnis jangka panjang, rekomendasi saya adalah mengevaluasi WhatsApp Business Platform Cloud API sebagai integrasi resmi yang di-host oleh Meta. Alur onboarding dan pengiriman pesannya perlu dirancang tersendiri; perubahan ini tidak memigrasikan gateway atau menjamin layanan pihak WhatsApp selalu tersedia. [Koleksi resmi Meta](https://www.postman.com/meta/whatsapp-business-platform/documentation/wlk6lh4/whatsapp-cloud-api?entity=request-13382743-d0e227d1-e520-4b12-a8f6-32657a52d26e).

## Verifikasi

Pengujian PHP meliputi role owner/staff, aksi dari panel, konfirmasi/batal logout, nomor berubah, kegagalan gateway, kunci tindakan bersamaan, pelestarian data/draf, dan pemulihan layanan. Pengujian Node mencakup siklus socket, retry, logout, QR kedaluwarsa, persistensi pilihan pengguna, endpoint terautentikasi, dan pembatasan pembersihan auth. QA browser menggunakan database salinan serta socket WhatsApp simulasi; tidak mengirim pesan pelanggan atau melepas nomor nyata.
