# Laporan Perancangan Sistem

## Identitas

- **Nama sistem:** Sistem Informasi Pencatatan dan Pelaporan Penjualan
- **Objek:** UMK Es Teler Khalisa, Kota Gorontalo
- **Teknologi:** PHP native, PDO, MySQL, HTML, CSS, dan JavaScript

## 1. Analisis sistem berjalan

Pelanggan memesan kepada kasir. Kasir mencatat nama menu, jumlah, dan harga dalam buku, menghitung total dan kembalian secara manual, lalu menerima pembayaran. Pada akhir hari catatan dijumlahkan untuk dilaporkan kepada pemilik. Pemilik mengumpulkan catatan untuk membuat rekap bulanan.

Cara tersebut rawan kesalahan hitung, catatan dan nota dapat hilang, rekap membutuhkan waktu, pemilik tidak mudah memantau dari luar lokasi, dan tidak ada ringkasan menu terlaris untuk keputusan stok atau promosi.

## 2. Sistem usulan

Aplikasi web menyimpan akun, menu, transaksi, dan detail transaksi dalam MySQL. Kasir masuk ke aplikasi, memilih menu aktif dan jumlah, kemudian server memvalidasi data, mengambil harga terkini, menghitung total serta kembalian dan menyimpan transaksi beserta detailnya secara atomik. Nota menampilkan identitas transaksi dan rincian harga saat transaksi.

Owner mengelola dan mencari menu serta akun, melihat daftar transaksi, mengubah atau menghapus transaksi, membatalkan transaksi dengan alasan, serta memfilter dan mencetak laporan. Saat transaksi valid diubah, item yang tidak diganti tetap memakai nama dan harga snapshot saat transaksi; item baru atau menu yang diganti memakai harga menu yang aktif saat ini. Nomor transaksi, tanggal, dan kasir tetap. Server menghitung ulang subtotal, total, dan kembalian serta menolak pembayaran yang kurang. Perubahan rincian transaksi dan penghapusan transaksi dilakukan secara atomik. Laporan Harian secara bawaan menampilkan tanggal hari ini; laporan bulanan dan menu terlaris tetap memakai perilaku filter yang tersedia. Laporan mengecualikan transaksi yang dibatalkan. Koreksi dapat dilakukan langsung dengan mengubah transaksi valid; pembatalan tetap tersedia untuk mempertahankan riwayat, sedangkan penghapusan menghapus rincian kemudian header secara permanen.

### Hak akses

| Fitur | Owner | Kasir |
|---|---:|---:|
| Kelola dan cari menu serta akun | Ya | Tidak |
| Input transaksi | Tidak | Ya |
| Lihat transaksi | Semua | Miliknya, hari ini |
| Cetak nota | Semua transaksi | Miliknya, hari ini |
| Ubah transaksi valid | Ya | Tidak |
| Hapus transaksi | Ya | Tidak |
| Batalkan transaksi | Ya, dengan alasan | Tidak |
| Laporan dan menu terlaris | Ya | Tidak |

### Diagram alur transaksi

Alur untuk digambar ulang: Kasir login → memilih menu aktif dan jumlah → server memvalidasi menu dan jumlah → server menghitung subtotal dan total → kasir memasukkan pembayaran → sistem memeriksa pembayaran cukup. Jika tidak cukup, kasir mengoreksi pembayaran. Jika cukup, sistem menyimpan transaksi dan detail dalam satu transaksi database. Jika gagal, rollback; jika berhasil, tampilkan nomor dan kembalian lalu cetak nota.

### Diagram relasi

Relasi ER: USERS (1) ke (banyak) PENJUALAN sebagai kasir; USERS (0..1) ke (banyak) PENJUALAN sebagai owner pembatal; PENJUALAN (1) ke (banyak) DETAIL_PENJUALAN; MENU (1) ke (banyak) DETAIL_PENJUALAN.

## 3. Rancangan basis data

Tabel menggunakan InnoDB dan foreign key. DECIMAL(12,2) digunakan untuk nominal uang. Harga dan nama menu pada detail transaksi adalah snapshot agar perubahan katalog tidak mengubah riwayat. Menu yang pernah dipakai tidak dapat dihapus. Nomor transaksi berbentuk TRX-YYYYMMDD-NNN; urutan harian disimpan di daily_sequence.

| Tabel | Kolom | Fungsi |
|---|---|---|
| users | id INT PK, nama VARCHAR(100), username VARCHAR(50) UNIQUE, password_hash VARCHAR(255), role ENUM(owner/kasir), aktif TINYINT, created_at DATETIME | Akun dan hak akses; owner pertama dibuat melalui CLI. |
| menu | id INT PK, nama VARCHAR(100), kategori VARCHAR(50), harga DECIMAL(12,2), aktif TINYINT, created_at, updated_at DATETIME | Katalog menu; menu nonaktif tidak dapat dipesan. |
| penjualan | id BIGINT PK, nomor_transaksi VARCHAR(30) UNIQUE, tanggal DATETIME, kasir_id INT FK, total, bayar, kembalian DECIMAL(12,2), status ENUM(valid/dibatalkan), dibatalkan_oleh INT NULL FK, alasan_batal VARCHAR(255) NULL | Header transaksi, pembayaran dan status audit. |
| detail_penjualan | id BIGINT PK, penjualan_id BIGINT FK, menu_id INT FK, nama_menu_snapshot VARCHAR(100), jumlah INT, harga_saat_transaksi, subtotal DECIMAL(12,2) | Rincian item transaksi dan snapshot harga. |
| daily_sequence | tanggal CHAR(8) PK, urutan INT | Penghasil nomor transaksi berurutan per hari. |

## 4. Struktur aplikasi

- index.php: halaman dan pengendali fitur.
- database.sql: skema dan data awal menu.
- config/database.php: koneksi PDO, akses web diblokir.
- includes/bootstrap.php: sesi, CSRF, otorisasi, helper.
- cli/buat-owner.php: pembuatan akun owner melalui CLI.
- assets/css/style.css: tampilan responsif dan cetak.
- assets/js/app.js: total estimasi dan baris transaksi.
- README.md: instalasi dan penggunaan.

Semua perubahan menggunakan POST dengan token CSRF; query menggunakan prepared statement; output HTML di-escape; validasi serta perhitungan transaksi dilakukan kembali di server. Otorisasi peran ditegakkan pada server.
