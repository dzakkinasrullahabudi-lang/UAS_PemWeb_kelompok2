# Sistem Informasi Penjualan — Es Teler Khalisa

Aplikasi PHP native + PDO untuk pencatatan transaksi dan laporan UMK Es Teler Khalisa, Kota Gorontalo.

## Instalasi XAMPP

1. Aplikasi ditempatkan langsung di C:\xampp\htdocs. File index.php aplikasi menggantikan halaman awal XAMPP; salinan halaman lama disimpan sebagai index-xampp-backup.php.
2. Jalankan Apache dan MySQL dari XAMPP Control Panel.
3. Buka phpMyAdmin, pilih Import, lalu impor file database.sql.
4. Pastikan pengaturan koneksi pada config/database.php sesuai MySQL XAMPP. Bawaan: host 127.0.0.1, database penjualan_khalisa, user root, password kosong.
5. Buka Command Prompt, masuk ke folder proyek lalu buat owner melalui CLI:

   cd C:\xampp\htdocs
   C:\xampp\php\php.exe cli\buat-owner.php "Owner Khalisa" owner

   Masukkan password minimal 8 karakter saat diminta. Akun tidak dibuat dari halaman web. Setelah login sebagai owner, buat akun kasir dari halaman Pengguna.
6. Buka http://localhost/ dan masuk menggunakan akun owner.

## Fitur dan hak akses

- Owner: kelola dan cari menu/pengguna, lihat transaksi, mengubah atau menghapus transaksi, membatalkan transaksi dengan alasan, serta melihat laporan penjualan dan menu terlaris.
- Kasir: input transaksi, lihat transaksi miliknya pada hari ini, cetak nota.
- Total, harga snapshot, dan kembalian dihitung atau diverifikasi server; transaksi disimpan atomik.
- Saat mengubah transaksi, rincian lama tetap memakai nama dan harga saat transaksi; item baru memakai harga menu aktif saat ini. Nomor transaksi, tanggal, dan kasir tidak berubah.
- Laporan mengecualikan transaksi yang dibatalkan. Filter laporan memakai rentang tanggal dan kasir. Laporan Harian secara bawaan menampilkan tanggal hari ini.
- Hapus menu hanya diizinkan bila menu belum pernah dipakai pada transaksi; selain itu nonaktifkan menu.
- Koreksi transaksi valid dapat dilakukan langsung oleh owner. Transaksi yang dibatalkan tetap tersimpan sebagai riwayat; penghapusan transaksi menghapus rincian dan header secara permanen.

## Catatan teknis

Aktifkan ekstensi pdo_mysql di PHP XAMPP. Aplikasi menggunakan session cookie HttpOnly/SameSite, token CSRF untuk seluruh POST, prepared statement PDO, escaping HTML, dan pembatasan login lima percobaan per sesi dalam 15 menit. Untuk deployment di luar localhost, gunakan HTTPS dan konfigurasi web server yang membatasi akses ke config/, includes/, dan cli/.

Nomor transaksi memakai urutan harian tersimpan di daily_sequence; tabel ini ditambahkan lewat skrip database.sql.
